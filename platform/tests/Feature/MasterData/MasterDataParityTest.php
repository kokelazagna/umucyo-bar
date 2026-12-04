<?php

namespace Tests\Feature\MasterData;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Auth\AuthFixtures;
use Tests\TestCase;

/**
 * B4 parity: replays tests/parity/master_data_scenario.json through /api/v1
 * and compares every step's outcome and the organization's end state with
 * the legacy reference run (tests/reference/legacy_master_data_fingerprint.json,
 * written by tests/legacy_master_data_reference.php through the real legacy
 * controllers).
 */
class MasterDataParityTest extends TestCase
{
    use AuthFixtures, DatabaseTransactions;

    private const SCENARIO = '/tests/parity/master_data_scenario.json';

    private const FINGERPRINT = '/tests/reference/legacy_master_data_fingerprint.json';

    private const PLURAL = ['category' => 'categories', 'product' => 'products', 'supplier' => 'suppliers', 'customer' => 'customers'];

    private int $org;

    private string $run;

    private ?string $actingRole = null;

    /** @var array<string, array{0: User, 1: Membership}> */
    private array $members = [];

    public static function repo(string $path): string
    {
        return dirname(base_path()).$path;
    }

    protected function setUp(): void
    {
        parent::setUp();
        require_once self::repo('/tests/parity/master_data_snapshot.php');
    }

    public function test_the_api_matches_the_legacy_reference_step_by_step_and_in_the_end_state(): void
    {
        $fingerprint = json_decode((string) file_get_contents(self::repo(self::FINGERPRINT)), true);
        $this->assertSame(sha1_file(self::repo(self::SCENARIO)), $fingerprint['scenario_sha1'],
            'The legacy fingerprint is stale: re-run tests/legacy_master_data_reference.php.');

        $organization = $this->organization();
        $this->org = $organization->id;
        $this->run = 'p'.substr(bin2hex(random_bytes(4)), 0, 7);
        foreach (['owner', 'manager', 'cashier', 'stock_manager'] as $role) {
            $user = $this->legacyUser($organization, $role);
            $this->members[$role] = [$user, $this->membership($user, $organization, $role)];
        }

        $scenario = json_decode((string) file_get_contents(self::repo(self::SCENARIO)), true);
        $outcomes = [];
        foreach ($scenario['steps'] as $i => $step) {
            $step = master_data_fill($step, $this->run);
            $response = $this->send($step);
            $outcomes[] = $this->outcome($i, $step, $response);
        }

        // Step by step: accepted / rejected (same messages) / forbidden.
        foreach ($fingerprint['steps'] as $i => $expected) {
            $this->assertSame($expected, $outcomes[$i], "Step {$i} ({$expected[1]} {$expected[2]}) differs from legacy.");
        }
        $this->assertCount(count($fingerprint['steps']), $outcomes);

        // End state: the same rows in every master data table and the same audit trail.
        $roles = [];
        foreach ($this->members as $role => [$user]) {
            $roles[$user->id] = $role;
        }
        $snapshot = master_data_snapshot(
            fn (string $sql, array $params) => array_map(fn ($row) => (array) $row, DB::select($sql, $params)),
            $this->org, $this->run, $roles
        );
        foreach ($fingerprint['snapshot'] as $table => $rows) {
            $this->assertSame($rows, $snapshot[$table], "End state of {$table} differs from legacy.");
        }
    }

    private function send(array $step): TestResponse
    {
        [$entity, $verb] = explode('.', $step['op']);
        $in = $step['input'] ?? [];
        [$user] = $this->members[$step['as']];
        if ($this->actingRole !== $step['as']) {
            // A real session login (B3) for every change of user, like the legacy app.
            $this->nextRequest()->login($user->username)->assertOk();
            $this->actingRole = $step['as'];
        }
        $client = $this->nextRequest()->spa();

        if ($entity === 'unit') {
            $unit = $this->unitId($this->id('product', $step['target']), $step['unit']);

            return $client->putJson("/api/v1/product-units/{$unit}/conversion", $in);
        }
        $base = '/api/v1/'.self::PLURAL[$entity];
        if ($verb === 'toggle') {
            return $client->postJson($base.'/'.$this->id($entity, $step['target']).'/toggle');
        }
        if ($entity === 'product') {
            $productId = $verb === 'update' ? $this->id('product', $step['target']) : 0;
            $in['category_id'] = $this->id('category', $in['category']);
            unset($in['category']);
            $in['units'] = array_map(function (array $u) use ($productId) {
                $row = ['name' => $u['name'], 'factor' => $u['factor'], 'price' => $u['price'], 'remove' => $u['remove'] ?? false];
                if (isset($u['existing'])) {
                    $row['id'] = $this->unitId($productId, $u['existing']);
                }

                return $row;
            }, $in['units']);
        }

        return $verb === 'update'
            ? $client->putJson($base.'/'.$this->id($entity, $step['target']), $in)
            : $client->postJson($base, $in);
    }

    private function outcome(int $i, array $step, TestResponse $response): array
    {
        $status = $response->status();
        $messages = [];
        if ($status === 422) {
            $messages = array_values(array_unique(array_merge(...array_values($response->json('errors')))));
            sort($messages);
            $messages = array_map(fn ($m) => str_replace($this->run, '{run}', $m), $messages);
        }
        $outcome = match (true) {
            $status === 403 => 'forbidden',
            $status === 422 => 'rejected',
            $status >= 200 && $status < 300 => 'accepted',
            default => 'unknown '.$status.' '.$response->getContent(),
        };

        return [$i, $step['as'], $step['op'], $outcome, $messages];
    }

    private function id(string $entity, string $name): int
    {
        $table = self::PLURAL[$entity];
        $column = $entity === 'customer' ? 'full_name' : 'name';

        return (int) DB::table($table)->where('organization_id', $this->org)->where($column, $name)->value('id');
    }

    private function unitId(int $productId, string $unitName): int
    {
        return (int) DB::table('product_units')->where('product_id', $productId)->where('unit_name', $unitName)->value('id');
    }
}
