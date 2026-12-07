<?php

namespace Tests\Feature\Sync;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B10 concurrency (P-047, Y2): several real PHP processes
 * (tests/Concurrency/sync_worker.php) push the same queued item at the same
 * moment on umucyo_laravel_test.
 *
 * The workers can only see COMMITTED rows, so this test does not use
 * DatabaseTransactions: each run leaves one disposable test organization.
 * It therefore runs only on demand:
 *   $env:RUN_CONCURRENCY='1'; C:\xamp84\php\php.exe artisan test --filter=SyncConcurrencyTest
 */
class SyncConcurrencyTest extends TestCase
{
    use SyncFixtures;

    private const WORKERS = 4;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_CONCURRENCY') !== '1') {
            $this->markTestSkipped('On demand only (commits a test organization): set RUN_CONCURRENCY=1.');
        }
    }

    public function test_the_same_key_pushed_at_once_runs_once_also_when_a_rejected_key_is_retried(): void
    {
        [$cashier] = $this->actingMember('cashier');
        $this->colleague('manager', $cashier);
        [$product, $units] = $this->stockedProduct(48, '800');
        $this->openSession('0');
        $this->colleague('cashier', $cashier);
        $org = (int) $cashier->organization_id;
        $sale = ['items' => [['product_id' => $product, 'unit_id' => $units['bottle'], 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 2400, 'reference' => '']], 'discount' => 0, 'customer_id' => 0];

        // 1. a new key from 4 processes at once: one sale, the others duplicates
        $key = $this->key();
        $results = $this->race($cashier, $org, ['client_id' => $key, 'type' => 'pos_sale', 'payload' => $sale]);
        $this->assertSame(['accepted' => 1, 'duplicate' => self::WORKERS - 1], $this->statuses($results), json_encode($results));
        $this->assertSame(1, DB::table('sync_log')->where('client_id', $key)->count());
        $this->assertSame(46, (int) DB::table('products')->where('id', $product)->value('quantity_in_stock'));
        $this->assertSame(1, DB::table('sales')->where('organization_id', $org)->count());

        // 2. a rejected key retried from 4 processes at once (Y2): it runs again exactly once
        $key = $this->key();
        $this->assertSame('rejected', $this->pushResult('pos_sale', ['items' => []], $key)['status']);
        $results = $this->race($cashier, $org, ['client_id' => $key, 'type' => 'pos_sale', 'payload' => $sale]);
        $this->assertSame(['accepted' => 1, 'duplicate' => self::WORKERS - 1], $this->statuses($results), json_encode($results));
        $this->assertSame('accepted', DB::table('sync_log')->where('client_id', $key)->value('status'));
        $this->assertSame(44, (int) DB::table('products')->where('id', $product)->value('quantity_in_stock'));
        $this->assertSame(2, DB::table('sales')->where('organization_id', $org)->count());
        $this->assertSame(2, DB::table('audit_logs')->where('organization_id', $org)->where('action', 'sync_pos_sale')->count());
    }

    /** @return list<array<string, mixed>> */
    private function race(User $user, int $org, array $item): array
    {
        $start = microtime(true) + 2.5; // time for every process to boot and connect
        $env = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mariadb', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3307', 'DB_DATABASE' => 'umucyo_laravel_test',
            'SystemRoot' => getenv('SystemRoot') ?: 'C:\\Windows', 'PATH' => getenv('PATH') ?: ''];
        $procs = $files = $pipes = [];
        for ($i = 0; $i < self::WORKERS; $i++) {
            $files[$i] = tempnam(sys_get_temp_dir(), 'sync');
            file_put_contents($files[$i], json_encode(['item' => $item + ['created_at' => '2026-12-07T08:00:00.000Z'], 'user_id' => $user->id,
                'organization_id' => $org, 'start' => $start]));
            $procs[$i] = proc_open([PHP_BINARY, base_path('tests/Concurrency/sync_worker.php'), $files[$i]],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], base_path(), $env);
        }
        $results = [];
        foreach ($procs as $i => $proc) {
            $out = stream_get_contents($pipes[$i][1]);
            $err = stream_get_contents($pipes[$i][2]);
            proc_close($proc);
            @unlink($files[$i]);
            $lines = array_values(array_filter(explode("\n", trim((string) $out)), 'strlen'));
            $results[$i] = json_decode((string) end($lines), true) ?? ['status' => 'error', 'message' => $out.$err];
        }

        return $results;
    }

    /** @return array<string, int> */
    private function statuses(array $results): array
    {
        $counts = array_count_values(array_column($results, 'status'));
        ksort($counts);

        return $counts;
    }
}
