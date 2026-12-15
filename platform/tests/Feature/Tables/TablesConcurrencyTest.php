<?php

namespace Tests\Feature\Tables;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B8 concurrency (P-033, U2, U3): several real PHP processes
 * (tests/Concurrency/table_worker.php) open, serve, settle and merge at the
 * same moment on umucyo_laravel_test.
 *
 * The workers can only see COMMITTED rows, so this test does not use
 * DatabaseTransactions: each run leaves one disposable test organization
 * (about 60 rows; sales are never deleted). It therefore runs only on demand:
 *   $env:RUN_CONCURRENCY='1'; C:\xamp84\php\php.exe artisan test --filter=TablesConcurrencyTest
 */
class TablesConcurrencyTest extends TestCase
{
    use TablesFixtures;

    private const WORKERS = 4;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_CONCURRENCY') !== '1') {
            $this->markTestSkipped('On demand only (commits a test organization): set RUN_CONCURRENCY=1.');
        }
    }

    public function test_simultaneous_table_actions_take_effect_once_and_never_deadlock(): void
    {
        [$manager] = $this->actingMember('manager');
        $org = (int) $manager->organization_id;
        [$beer, $units] = $this->stockedProduct(48, '800');
        $this->openSession('0');
        $area = $this->newArea();
        [$t1, $t2, $t3] = [$this->newTable($area), $this->newTable($area), $this->newTable($area)];

        // 1. Four opens of one table at once: one session (the table row is locked, U2).
        $results = $this->race($manager, $org, array_fill(0, self::WORKERS, ['op' => 'open', 'payload' => ['table_id' => $t1]]));
        $this->assertSame([201 => 1, 422 => self::WORKERS - 1], $this->sorted(array_count_values(array_column($results, 'status'))), json_encode($results));
        $this->assertSame(1, DB::table('table_sessions')->where('table_id', $t1)->where('status', 'open')->count());
        $session = (int) collect($results)->firstWhere('status', 201)['detail'];

        // 2. Four serves of one draft round at once: stock deducted once, one bill line.
        $this->addItem($session, $beer, $units['bottle'], 3)->assertCreated();
        $results = $this->race($manager, $org, array_fill(0, self::WORKERS, ['op' => 'serve', 'payload' => ['session_id' => $session]]));
        $this->assertSame([201 => 1, 422 => self::WORKERS - 1], $this->sorted(array_count_values(array_column($results, 'status'))), json_encode($results));
        foreach ($results as $r) {
            if ($r['status'] === 422) {
                $this->assertSame(['session' => ['There are no unserved draft items to serve.']], $r['detail']);
            }
        }
        $sale = (int) collect($results)->firstWhere('status', 201)['detail'];
        $this->assertSame(45, (int) DB::table('products')->where('id', $beer)->value('quantity_in_stock'));
        $this->assertSame(1, DB::table('sale_items')->where('sale_id', $sale)->count());
        $this->assertSame(1, DB::table('stock_movements')->where('reference_type', 'sale')->where('reference_id', $sale)->count());

        // 3. The same settle key from four processes: one payment, one cash movement (P-033).
        $key = $this->key();
        $pay = ['client_id' => $key, 'session_id' => $session, 'payments' => [['method' => 'cash', 'amount' => '1200', 'reference' => '']]];
        $results = $this->race($manager, $org, array_fill(0, self::WORKERS, ['op' => 'settle', 'payload' => $pay]));
        $this->assertSame([201 => 1, 409 => self::WORKERS - 1], $this->sorted(array_count_values(array_column($results, 'status'))), json_encode($results));
        $this->assertSame(1, DB::table('sync_log')->where('client_id', $key)->count());
        $this->assertSame(1, DB::table('payments')->where('sale_id', $sale)->count());
        $this->assertSame(1, DB::table('cash_transactions')->where('reference_type', 'sale')->where('reference_id', $sale)->count());
        $this->assertSame('1200.00', DB::table('sales')->where('id', $sale)->value('amount_paid'));

        // 4. Negative control: two DIFFERENT keys that each pay the whole rest. Keys do not
        //    merge them, the session lock does: one closes the bill, the other is refused.
        $rest = ['session_id' => $session, 'payments' => [['method' => 'cash', 'amount' => '2400', 'reference' => '']]];
        $results = $this->race($manager, $org, [
            ['op' => 'settle', 'payload' => [...$rest, 'client_id' => $this->key()]],
            ['op' => 'settle', 'payload' => [...$rest, 'client_id' => $this->key()]],
        ]);
        $this->assertSame([201 => 1, 422 => 1], $this->sorted(array_count_values(array_column($results, 'status'))), json_encode($results));
        $this->assertSame(['completed', '3600.00'], [DB::table('sales')->where('id', $sale)->value('status'), DB::table('sales')->where('id', $sale)->value('amount_paid')]);
        $this->assertSame(2, DB::table('payments')->where('sale_id', $sale)->count());

        // 5. A into B and B into A at the same moment: one merge wins, the other finds its
        //    tab closed; both sessions are locked in ascending id order (U2), so no deadlock.
        [$a] = $this->servedTab($t2, $beer, $units['bottle'], 1);
        [$b] = $this->servedTab($t3, $beer, $units['bottle'], 1);
        $results = $this->race($manager, $org, [
            ['op' => 'merge', 'payload' => ['source_id' => $a, 'target_id' => $b]],
            ['op' => 'merge', 'payload' => ['source_id' => $b, 'target_id' => $a]],
        ]);
        $this->assertSame([201 => 1, 422 => 1], $this->sorted(array_count_values(array_column($results, 'status'))), json_encode($results));
        $this->assertSame(1, DB::table('table_sessions')->whereIn('id', [$a, $b])->where('status', 'open')->count());
        $this->assertSame(1, DB::table('sales')->whereIn('table_session_id', [$a, $b])->where('status', 'open')->count());
        $this->assertSame(1, DB::table('sales')->whereIn('table_session_id', [$a, $b])->where('status', 'cancelled')->count());
        $this->assertSame(43, (int) DB::table('products')->where('id', $beer)->value('quantity_in_stock'));
    }

    /** D-126: the index is per area, so only the lock on the organization stops one code in four areas at once. */
    public function test_one_table_code_added_in_four_areas_at_once_exists_once(): void
    {
        [$manager] = $this->actingMember('manager');
        $code = 'R'.strtoupper($this->token());
        $jobs = array_map(fn () => ['op' => 'table', 'payload' => ['code' => $code, 'area_id' => $this->newArea(), 'capacity' => 4]], range(1, self::WORKERS));
        $results = $this->race($manager, (int) $manager->organization_id, $jobs);
        $this->assertSame([201 => 1, 422 => self::WORKERS - 1], $this->sorted(array_count_values(array_column($results, 'status'))), json_encode($results));
        $this->assertSame(1, DB::table('bar_tables')->where('code', $code)->count());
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
        $pipes = [];
        foreach ($jobs as $i => $job) {
            $files[$i] = tempnam(sys_get_temp_dir(), 'race');
            file_put_contents($files[$i], json_encode([...$job, 'user_id' => $user->id, 'organization_id' => $org, 'start' => $start]));
            $procs[$i] = proc_open([PHP_BINARY, base_path('tests/Concurrency/table_worker.php'), $files[$i]],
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
