<?php

namespace Tests\Feature\Admin;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B11 concurrency (K3/V2): two owners deactivate each other at the same moment
 * in real PHP processes (tests/Concurrency/admin_worker.php). With the owner
 * rows locked, exactly one change passes and one active owner remains.
 *
 * The workers only see COMMITTED rows, so this test does not use
 * DatabaseTransactions: each run leaves one disposable test organization.
 * On demand only:
 *   $env:RUN_CONCURRENCY='1'; C:\xamp84\php\php.exe artisan test --filter=AdminConcurrencyTest
 */
class AdminConcurrencyTest extends TestCase
{
    use AdminFixtures;

    private const ROUNDS = 3;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_CONCURRENCY') !== '1') {
            $this->markTestSkipped('On demand only (commits a test organization): set RUN_CONCURRENCY=1.');
        }
    }

    public function test_two_owners_deactivating_each_other_at_once_keep_one_active_owner(): void
    {
        [$a, , $org] = $this->member('owner');
        [$b] = $this->member('owner', $org);

        for ($round = 1; $round <= self::ROUNDS; $round++) {
            DB::table('users')->whereIn('id', [$a->id, $b->id])->update(['status' => 'active']);
            DB::table('organization_user')->whereIn('user_id', [$a->id, $b->id])->update(['status' => 'active']);

            $results = $this->race($org->id, [[$a->id, $b->id], [$b->id, $a->id]]);
            $statuses = array_column($results, 'status');
            sort($statuses);
            $this->assertSame(['accepted', 'rejected'], $statuses, "round {$round}: ".json_encode($results));
            $this->assertContains('You cannot deactivate the last active owner.', array_column($results, 'message'));
            $this->assertSame(1, DB::table('users')->whereIn('id', [$a->id, $b->id])->where('status', 'active')->count(), "round {$round}");
            $this->assertSame(1, DB::table('organization_user')->whereIn('user_id', [$a->id, $b->id])->where('status', 'active')->count(), "round {$round}");
        }
    }

    /** @param  list<array{0: int, 1: int}>  $pairs  [actor, target] @return list<array<string, string>> */
    private function race(int $org, array $pairs): array
    {
        $start = microtime(true) + 2.5; // time for every process to boot and connect
        $env = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mariadb', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3307', 'DB_DATABASE' => 'umucyo_laravel_test',
            'SystemRoot' => getenv('SystemRoot') ?: 'C:\\Windows', 'PATH' => getenv('PATH') ?: ''];
        $procs = $files = $pipes = [];
        foreach ($pairs as $i => [$actor, $target]) {
            $files[$i] = tempnam(sys_get_temp_dir(), 'admin');
            file_put_contents($files[$i], json_encode(['actor_id' => $actor, 'target_id' => $target, 'organization_id' => $org, 'start' => $start]));
            $procs[$i] = proc_open([PHP_BINARY, base_path('tests/Concurrency/admin_worker.php'), $files[$i]],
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
}
