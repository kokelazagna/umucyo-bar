<?php

namespace Tests\Feature\Purchasing;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Auth\AuthFixtures;
use Tests\TestCase;

/**
 * B5 parity: replays tests/parity/inventory_purchasing_scenario.json through
 * /api/v1 and compares every step's outcome, the organization's end state
 * (stock, weighted-average cost to 4 decimals, movements, adjustments,
 * purchases, lines, audit trail) and each supplier's history with the legacy
 * reference run (tests/reference/legacy_inventory_purchasing_fingerprint.json,
 * written by tests/legacy_inventory_purchasing_reference.php through the real
 * legacy controllers).
 */
class InventoryPurchasingParityTest extends TestCase
{
    use AuthFixtures, DatabaseTransactions;

    private const SCENARIO = '/tests/parity/inventory_purchasing_scenario.json';

    private const FINGERPRINT = '/tests/reference/legacy_inventory_purchasing_fingerprint.json';

    private const PLURAL = ['category' => 'categories', 'product' => 'products', 'supplier' => 'suppliers'];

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
        require_once self::repo('/tests/parity/inventory_purchasing_snapshot.php');
    }

    public function test_the_api_matches_the_legacy_reference_step_by_step_and_in_the_end_state(): void
    {
        $fingerprint = json_decode((string) file_get_contents(self::repo(self::FINGERPRINT)), true);
        $this->assertSame(sha1_file(self::repo(self::SCENARIO)), $fingerprint['scenario_sha1'],
            'The legacy fingerprint is stale: re-run tests/legacy_inventory_purchasing_reference.php.');

        $organization = $this->organization();
        $this->org = $organization->id;
        $this->run = 'p'.substr(bin2hex(random_bytes(4)), 0, 7);
        foreach (['owner', 'manager', 'cashier', 'stock_manager'] as $role) {
            $user = $this->legacyUser($organization, $role);
            $this->members[$role] = [$user, $this->membership($user, $organization, $role)];
        }
        $today = now()->format('Y-m-d');
        $tomorrow = now()->addDay()->format('Y-m-d');

        $scenario = json_decode((string) file_get_contents(self::repo(self::SCENARIO)), true);
        $outcomes = [];
        foreach ($scenario['steps'] as $i => $step) {
            $step = inventory_purchasing_fill($step, $this->run, $today, $tomorrow);
            $outcomes[] = $this->outcome($i, $step, $this->send($step));
        }

        foreach ($fingerprint['steps'] as $i => $expected) {
            $this->assertSame($expected, $outcomes[$i], "Step {$i} ({$expected[1]} {$expected[2]}) differs from legacy.");
        }
        $this->assertCount(count($fingerprint['steps']), $outcomes);

        $roles = [];
        foreach ($this->members as $role => [$user]) {
            $roles[$user->id] = $role;
        }
        $snapshot = inventory_purchasing_snapshot(
            fn (string $sql, array $params) => array_map(fn ($row) => (array) $row, DB::select($sql, $params)),
            $this->org, $this->run, $today, $roles
        );
        foreach ($fingerprint['snapshot'] as $table => $rows) {
            $this->assertSame($rows, $snapshot[$table], "End state of {$table} differs from legacy.");
        }

        // Supplier history (B4 endpoint) re-checked with real purchases.
        $this->actAs('manager');
        $ordinal = [];
        foreach (DB::table('purchases')->where('organization_id', $this->org)->orderBy('id')->pluck('reference_no') as $n => $ref) {
            $ordinal[$ref] = 'purchase #'.($n + 1);
        }
        foreach ($fingerprint['supplier_history'] as $name => $expected) {
            $json = $this->nextRequest()->spa()
                ->getJson('/api/v1/suppliers/'.$this->id('supplier', str_replace('{run}', $this->run, $name)).'/history?per_page=100')
                ->assertOk()->json();
            $this->assertSame($expected, [
                'summary' => [(string) $json['summary']['purchase_count'], $json['summary']['total_purchased'], $json['summary']['total_paid'], $json['summary']['outstanding']],
                'purchases' => array_map(fn ($p) => [$ordinal[$p['reference_no']], $p['total_cost'], $p['amount_paid'], $p['balance'], $p['status']], $json['purchases']),
            ], "Supplier history of {$name} differs from legacy.");
        }
    }

    private function actAs(string $role): void
    {
        if ($this->actingRole !== $role) {
            // A real session login (B3) for every change of user, like the legacy app.
            $this->nextRequest()->login($this->members[$role][0]->username)->assertOk();
            $this->actingRole = $role;
        }
    }

    private function send(array $step): TestResponse
    {
        [$entity, $verb] = explode('.', $step['op']);
        $in = $step['input'] ?? [];
        $this->actAs($step['as']);
        $client = $this->nextRequest()->spa();

        if ($entity === 'stock') {
            return $client->postJson('/api/v1/stock/adjustments', [
                'product_id' => $this->productId($in['product']),
                'unit_id' => $this->unitId($in['unit_of'] ?? $in['product'], $in['unit']),
                'quantity' => $in['quantity'], 'type' => $in['type'], 'direction' => $in['direction'], 'reason' => $in['reason'],
            ]);
        }
        if ($entity === 'purchase') {
            if ($verb === 'store') {
                return $client->postJson('/api/v1/purchases', [
                    'supplier_id' => $in['supplier'] === '__other__' ? '__other__' : $this->id('supplier', $in['supplier']),
                    'supplier_other' => $in['supplier_other'] ?? '',
                    'purchase_date' => $in['purchase_date'], 'notes' => $in['notes'],
                    'amount_paid' => $in['amount_paid'], 'payment_method' => $in['payment_method'],
                    'items' => array_map(fn (array $line) => [
                        'product_id' => $this->productId($line['product']),
                        'unit_id' => $this->unitId($line['unit_of'] ?? $line['product'], $line['unit']),
                        'quantity' => $line['quantity'], 'unit_cost' => $line['unit_cost'],
                    ], $in['items']),
                ]);
            }
            $id = (int) DB::table('purchases')->where('organization_id', $this->org)->orderBy('id')->skip($step['purchase'] - 1)->value('id');

            return $client->postJson("/api/v1/purchases/{$id}/{$verb}", $in);
        }

        $base = '/api/v1/'.self::PLURAL[$entity];
        if ($verb === 'toggle') {
            return $client->postJson($base.'/'.$this->id($entity, $step['target']).'/toggle');
        }
        if ($entity === 'product') {
            $in['category_id'] = $this->id('category', $in['category']);
            unset($in['category']);
            $in['units'] = array_map(fn (array $u) => ['name' => $u['name'], 'factor' => $u['factor'], 'price' => $u['price'], 'remove' => false], $in['units']);
        }

        return $client->postJson($base, $in);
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
        return (int) DB::table(self::PLURAL[$entity])->where('organization_id', $this->org)->where('name', $name)->value('id');
    }

    private function productId(string $name): int
    {
        return $name === '' ? 0 : $this->id('product', $name);
    }

    private function unitId(string $product, string $unit): int
    {
        return $unit === '' ? 0
            : (int) DB::table('product_units')->where('product_id', $this->productId($product))->where('unit_name', $unit)->value('id');
    }
}
