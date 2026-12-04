<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B7 concurrency (P-027, S2, S3): several real PHP processes
 * (tests/Concurrency/sale_worker.php) run checkouts / cancels at the same
 * moment on umucyo_laravel_test.
 *
 * The workers can only see COMMITTED rows, so this test does not use
 * DatabaseTransactions: each run leaves one disposable test organization
 * (about 40 rows; sales are never deleted). It therefore runs only on demand:
 *   $env:RUN_CONCURRENCY='1'; C:\xamp84\php\php.exe artisan test --filter=SalesConcurrencyTest
 */
class SalesConcurrencyTest extends TestCase
{
    use SalesFixtures;

    private const WORKERS = 4;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_CONCURRENCY') !== '1') {
            $this->markTestSkipped('On demand only (commits a test organization): set RUN_CONCURRENCY=1.');
        }
    }

    public function test_simultaneous_duplicates_create_one_sale_and_simultaneous_cancels_reverse_once(): void
    {
        [$manager] = $this->actingMember('manager');
        [$a, $unitsA] = $this->stockedProduct(48, '800');
        [$b, $unitsB] = $this->stockedProduct(48, '500');
        $session = $this->openSession('100000');
        $org = (int) $manager->organization_id;

        // 1. The same key from 4 processes at once: exactly one sale, one stock deduction.
        $key = $this->key();
        $payload = ['client_id' => $key, 'items' => [['product_id' => $a, 'unit_id' => $unitsA['bottle'], 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => '2400', 'reference' => '']], 'discount' => '0', 'customer_id' => 0];
        $results = $this->race($manager, $org, array_fill(0, self::WORKERS, ['op' => 'checkout', 'payload' => $payload]));
        $statuses = array_count_values(array_column($results, 'status'));
        $this->assertSame([201 => 1, 409 => self::WORKERS - 1], $this->sorted($statuses), json_encode($results));
        $saleId = (int) collect($results)->firstWhere('status', 201)['detail'];
        foreach ($results as $r) {
            if ($r['status'] === 409) {
                $this->assertSame($saleId, $r['detail']['sale_id']);
            }
        }
        $this->assertSame(1, DB::table('sync_log')->where('client_id', $key)->count());
        $this->assertSame(46, (int) DB::table('products')->where('id', $a)->value('quantity_in_stock'));
        $this->assertSame(1, DB::table('cash_transactions')->where('reference_type', 'sale')->where('reference_id', $saleId)->count());

        // 2. Two carts locking the same products in opposite cart order: both succeed (ascending lock order, S3).
        $results = $this->race($manager, $org, [
            ['op' => 'checkout', 'payload' => [...$payload, 'client_id' => $this->key(), 'items' => [
                ['product_id' => $a, 'unit_id' => $unitsA['bottle'], 'quantity' => 1], ['product_id' => $b, 'unit_id' => $unitsB['bottle'], 'quantity' => 1]],
                'payments' => [['method' => 'cash', 'amount' => '2400', 'reference' => '']]]],
            ['op' => 'checkout', 'payload' => [...$payload, 'client_id' => $this->key(), 'items' => [
                ['product_id' => $b, 'unit_id' => $unitsB['bottle'], 'quantity' => 1], ['product_id' => $a, 'unit_id' => $unitsA['bottle'], 'quantity' => 1]],
                'payments' => [['method' => 'cash', 'amount' => '2400', 'reference' => '']]]],
        ]);
        $this->assertSame([201, 201], array_column($results, 'status'), json_encode($results));
        $this->assertSame([44, 46], [(int) DB::table('products')->where('id', $a)->value('quantity_in_stock'), (int) DB::table('products')->where('id', $b)->value('quantity_in_stock')]);

        // 3. Four simultaneous cancels of one sale: one reversal, one refund (S2).
        $results = $this->race($manager, $org, array_fill(0, self::WORKERS, ['op' => 'cancel', 'payload' => ['sale_id' => $saleId, 'reason' => 'Race test']]));
        $this->assertSame([201 => 1, 422 => self::WORKERS - 1], $this->sorted(array_count_values(array_column($results, 'status'))), json_encode($results));
        foreach ($results as $r) {
            if ($r['status'] === 422) {
                $this->assertSame(['sale' => ['This sale is already cancelled.']], $r['detail']);
            }
        }
        $this->assertSame(46, (int) DB::table('products')->where('id', $a)->value('quantity_in_stock'));
        $this->assertSame(1, DB::table('cash_transactions')->where('txn_type', 'refund')->where('reference_id', $saleId)->count());
        $this->assertSame(1, DB::table('stock_movements')->where('movement_type', 'sale_cancel')->where('reference_id', $saleId)->count());
        $this->assertSame(1, DB::table('cash_sessions')->where('id', $session)->where('status', 'open')->count());
    }

    /**
     * Starts one worker per job, all released at the same instant; returns their results in job order.
     *
     * @param  list<array{op: string, payload: array}>  $jobs
     * @return list<array{status: int, detail: mixed}>
     */
    private function race(User $user, int $org, array $jobs): array
    {
        $start = microtime(true) + 2.5; // time for every process to boot and connect
        $env = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mariadb', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3307', 'DB_DATABASE' => 'umucyo_laravel_test',
            'SystemRoot' => getenv('SystemRoot') ?: 'C:\\Windows', 'PATH' => getenv('PATH') ?: ''];
        $procs = [];
        $files = [];
        foreach ($jobs as $i => $job) {
            $files[$i] = tempnam(sys_get_temp_dir(), 'race');
            file_put_contents($files[$i], json_encode([...$job, 'user_id' => $user->id, 'organization_id' => $org, 'start' => $start]));
            $procs[$i] = proc_open([PHP_BINARY, base_path('tests/Concurrency/sale_worker.php'), $files[$i]],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], base_path(), $env);
        }
        $results = [];
        foreach ($procs as $i => $proc) {
            $out = stream_get_contents($pipes[$i][1]);
            $err = stream_get_contents($pipes[$i][2]);
            proc_close($proc);
            @unlink($files[$i]);
            $lines = array_values(array_filter(explode("\n", trim((string) $out)), 'strlen'));
            $results[$i] = json_decode((string) end($lines), true) ?? ['status' => 0, 'detail' => $out.$err];
        }

        return $results;
    }

    /** @param array<int, int> $counts */
    private function sorted(array $counts): array
    {
        ksort($counts);

        return $counts;
    }
}
