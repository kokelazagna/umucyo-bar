<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Auth\AuthFixtures;
use Tests\TestCase;

/**
 * B11 parity: replays tests/parity/admin_scenario.json through /api/v1 and
 * compares every step's outcome, which passwords verify, the users and audit
 * rows, and every audit search (all pages put together) with the legacy
 * reference run (tests/reference/legacy_admin_fingerprint.json, written by
 * tests/legacy_admin_reference.php through the real legacy user controller).
 */
class AdminParityTest extends TestCase
{
    use AuthFixtures, DatabaseTransactions;

    private const SCENARIO = '/tests/parity/admin_scenario.json';

    private const FINGERPRINT = '/tests/reference/legacy_admin_fingerprint.json';

    private int $org;

    private string $run;

    private ?string $actingRole = null;

    /** @var array<string, User> */
    private array $members = [];

    /** @var array<string, string> */
    private array $fixtureUsernames = [];

    public static function repo(string $path): string
    {
        return dirname(base_path()).$path;
    }

    protected function setUp(): void
    {
        parent::setUp();
        require_once self::repo('/tests/parity/admin_snapshot.php');
    }

    public function test_users_and_the_audit_viewer_match_the_legacy_reference(): void
    {
        $fingerprint = json_decode((string) file_get_contents(self::repo(self::FINGERPRINT)), true);
        $this->assertSame(sha1_file(self::repo(self::SCENARIO)), $fingerprint['scenario_sha1'],
            'The legacy fingerprint is stale: re-run tests/legacy_admin_reference.php.');

        $organization = $this->organization();
        $this->org = $organization->id;
        $this->run = 'p'.substr(bin2hex(random_bytes(4)), 0, 7);
        foreach (['owner', 'manager', 'cashier', 'stock_manager'] as $role) {
            $this->fixtureUsernames[$role] = "par_{$role}_{$this->run}";
            $user = $this->legacyUser($organization, $role, ['full_name' => "Parity {$role}",
                'username' => $this->fixtureUsernames[$role], 'email' => "par_{$role}_{$this->run}@example.test"]);
            $this->membership($user, $organization, $role);
            $this->members[$role] = $user;
        }

        $scenario = json_decode((string) file_get_contents(self::repo(self::SCENARIO)), true);
        $outcomes = [];
        foreach ($scenario['steps'] as $i => $step) {
            $step = admin_fill($step, $this->run, $this->fixtureUsernames);
            $outcomes[] = $this->outcome($i, $step, $this->send($step));
        }
        foreach ($fingerprint['steps'] as $i => $expected) {
            $this->assertSame($expected, $outcomes[$i], "Step {$i} ({$expected[1]} {$expected[2]}) differs from legacy.");
        }
        $this->assertCount(count($fingerprint['steps']), $outcomes);

        // Passwords: the same ones verify (both apps use bcrypt password_hash).
        $passwords = [];
        foreach ($scenario['passwords'] as [$username, $password]) {
            $username = admin_fill($username, $this->run, $this->fixtureUsernames);
            $hash = (string) DB::table('users')->where('username', $username)->value('password_hash');
            $passwords[] = [admin_norm($username, $this->run), $password, password_verify($password, $hash)];
        }
        $this->assertSame($fingerprint['passwords'], $passwords);

        // End state: users and audit rows.
        $roles = [];
        foreach ($this->members as $role => $user) {
            $roles[$user->id] = $role;
        }
        $snapshot = admin_snapshot(fn (string $sql, array $p) => array_map(fn ($r) => (array) $r, DB::select($sql, $p)), $this->org, $this->run, $roles);
        $this->assertSame($fingerprint['snapshot']['users'], $snapshot['users'], 'users differ from legacy.');
        $this->assertSame($fingerprint['snapshot']['audit_logs'], $snapshot['audit_logs'], 'audit rows differ from legacy.');

        // Memberships follow the users rows in the home organization (design §5.2).
        $mismatch = DB::table('organization_user as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.organization_id', $this->org)
            ->whereRaw("(m.role_id <> u.role_id OR (m.status = 'active') <> (u.status = 'active'))")->count();
        $this->assertSame(0, $mismatch, 'membership role/status differ from the users rows');
        $this->assertSame(count($snapshot['users']), DB::table('organization_user')->where('organization_id', $this->org)->count());

        // Audit searches through the API, all pages put together.
        $this->loginAs('owner');
        $usernames = DB::table('users')->where('organization_id', $this->org)->pluck('username', 'id')
            ->map(fn ($u) => admin_norm($u, $this->run))->all();
        foreach ($scenario['audit_searches'] as $i => $filter) {
            $filter = admin_fill($filter, $this->run, $this->fixtureUsernames);
            if (isset($filter['user'])) {
                $filter['user'] = DB::table('users')->where('username', $filter['user'])->value('id');
            }
            $rows = [];
            $page = 1;
            do {
                Cache::flush();
                $response = $this->nextRequest()->spa()->getJson('/api/v1/audit-logs?'.http_build_query([...$filter, 'page' => $page, 'per_page' => 5]))->assertOk();
                $rows = [...$rows, ...$response->json('data')];
            } while ($page++ < $response->json('meta.last_page'));
            $this->assertSame($fingerprint['audit_searches'][$i], admin_audit_result($rows, $this->run, $usernames), "Audit search {$i} differs from legacy.");
        }
        Cache::flush();
        $actions = array_values(array_filter($this->nextRequest()->spa()->getJson('/api/v1/audit-logs/actions')->assertOk()->json('data'),
            fn ($a) => ! in_array($a, ADMIN_SESSION_EVENTS, true)));
        $this->assertSame($fingerprint['audit_actions'], $actions);
    }

    private function loginAs(string $role): void
    {
        if ($this->actingRole !== $role) {
            Cache::flush();
            $this->nextRequest()->login($this->members[$role]->username)->assertOk();
            $this->actingRole = $role;
        }
    }

    private function send(array $step): TestResponse
    {
        [, $verb] = explode('.', $step['op']);
        $this->loginAs($step['as']);
        Cache::flush();
        $client = $this->nextRequest()->spa();
        if ($verb === 'toggle') {
            return $client->postJson('/api/v1/users/'.$this->userId($step['target']).'/toggle');
        }
        $in = $step['input'];
        $roleId = DB::table('roles')->where('name', $in['role'])->value('id');
        $body = [...$in, 'role_id' => $roleId ?? 999, 'password_confirmation' => $in['password2']];
        unset($body['role'], $body['password2']);

        return $verb === 'update'
            ? $client->putJson('/api/v1/users/'.$this->userId($step['target']), $body)
            : $client->postJson('/api/v1/users', $body);
    }

    private function outcome(int $i, array $step, TestResponse $response): array
    {
        $status = $response->status();
        $messages = [];
        if ($status === 422) {
            $messages = array_values(array_unique(array_merge(...array_values($response->json('errors')))));
            sort($messages);
            $messages = array_map(fn ($m) => admin_norm($m, $this->run), $messages);
        }
        $outcome = match (true) {
            $status === 403 => 'forbidden',
            $status === 422 => 'rejected',
            $status >= 200 && $status < 300 => 'accepted',
            default => 'unknown '.$status.' '.$response->getContent(),
        };

        return [$i, $step['as'], $step['op'], $outcome, $messages];
    }

    private function userId(string $username): int
    {
        return (int) DB::table('users')->where('organization_id', $this->org)->where('username', $username)->value('id');
    }
}
