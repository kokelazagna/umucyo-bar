<?php

namespace Tests\Feature\Sync;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B10 parity (P-051): writes the shared fixture of tests/parity/sync_snapshot.php
 * in a fresh organization with one member per role, takes the sync/data
 * snapshot of every role, pushes every queued item alone through
 * /api/v1/sync/push as its role, takes the snapshots again and compares the
 * normalized results, snapshots and end state with
 * tests/reference/legacy_sync_fingerprint.json, written on PHP 8.2 by
 * tests/legacy_sync_reference.php with the real legacy sync_process_batch
 * (after the fixes Y1-Y3, P-049).
 */
class SyncParityTest extends TestCase
{
    use DatabaseTransactions, SyncFixtures;

    private const FIXTURE = '/tests/parity/sync_snapshot.php';

    private const FINGERPRINT = '/tests/reference/legacy_sync_fingerprint.json';

    private static function repo(string $path): string
    {
        return dirname(base_path()).$path;
    }

    protected function setUp(): void
    {
        parent::setUp();
        require_once self::repo(self::FIXTURE);
    }

    public function test_every_queued_item_snapshot_and_the_end_state_match_the_legacy_reference(): void
    {
        $fingerprint = json_decode((string) file_get_contents(self::repo(self::FINGERPRINT)), true);
        $this->assertSame(sha1_file(self::repo(self::FIXTURE)), $fingerprint['fixture_sha1'], 'fixture changed: regenerate the legacy reference');

        $organization = $this->organization();
        $org = (int) $organization->id;
        $run = 'r'.substr(bin2hex(random_bytes(4)), 0, 7);
        $today = now()->format('Y-m-d');
        /** @var array<string, User> $members */
        $members = [];
        foreach (['owner', 'manager', 'cashier', 'stock_manager'] as $role) {
            [$members[$role]] = $this->member($role, Organization::query()->findOrFail($org));
        }
        $users = array_map(fn (User $u) => (int) $u->id, $members);
        $rows = fn (string $sql, array $p) => array_map(fn ($r) => (array) $r, DB::select($sql, $p));
        sync_fixture(fn (string $table, array $row) => (int) DB::table($table)->insertGetId($row), $org, $run, $users);

        $snapshots = function () use ($members, $run): array {
            $out = [];
            foreach ($members as $role => $user) {
                $this->loginAs($user);
                $out[$role] = sync_norm_snapshot($this->snapshot()['snapshot'], $run);
            }

            return $out;
        };
        $this->assertSame($fingerprint['snapshots_before'], $snapshots(), 'snapshots before');

        $raw = [];
        $current = null;
        foreach (sync_items() as $i => [$role, $label, $type, $payload]) {
            if ($current !== $role) {
                $this->loginAs($members[$role]);
                $current = $role;
            }
            $raw[$i] = $this->pushResult($type, sync_resolve($payload, $rows, $org, $run, $today), sync_client_id($label, $run));
        }
        $after = $snapshots();

        $maps = sync_maps($rows, $org, $users);
        $seen = [];
        foreach ($raw as $i => $result) {
            $this->assertSame($fingerprint['results'][$i], sync_norm_result($result, $run, $maps, $seen), 'item '.($i + 1).': '.json_encode(sync_items()[$i]));
        }
        $this->assertCount(count($fingerprint['results']), $raw);
        $this->assertSame($fingerprint['snapshots_after'], $after, 'snapshots after');

        $state = sync_state($rows, $org, $run, $today, $maps);
        foreach ($fingerprint['state'] as $table => $expected) {
            $this->assertSame($expected, $state[$table] ?? null, "state: {$table}");
        }
        $this->assertSame(array_keys($fingerprint['state']), array_keys($state));
    }
}
