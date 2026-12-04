<?php

namespace Tests\Feature\Sales;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Auth\AuthFixtures;
use Tests\TestCase;

/**
 * B7 parity: replays tests/parity/sales_scenario.json through /api/v1 and
 * compares every step's outcome and the organization's end state (sales,
 * lines, payments, stock movements, products, cash, customers, debts, table
 * session, audit trail) with the legacy reference run
 * (tests/reference/legacy_sales_fingerprint.json, written on PHP 8.2 by
 * tests/legacy_sales_reference.php through the real legacy controllers).
 *
 * A checkout key is sent as client_id "{run}-key" (P-027). A duplicate is a
 * 409 on both sides ("conflict"); its message is not compared (S1: a reused
 * key with another cart has its own message). table.bill writes the same
 * fixture rows as the reference (sales_table_bill).
 */
class SalesParityTest extends TestCase
{
    use AuthFixtures, DatabaseTransactions;

    private const SCENARIO = '/tests/parity/sales_scenario.json';

    private const FINGERPRINT = '/tests/reference/legacy_sales_fingerprint.json';

    private const PLURAL = ['category' => 'categories', 'product' => 'products', 'supplier' => 'suppliers', 'customer' => 'customers'];

    private int $org;

    private string $run;

    private ?string $actingRole = null;

    /** @var array<string, array{0: User, 1: Membership}> */
    private array $members = [];

    private static function repo(string $path): string
    {
        return dirname(base_path()).$path;
    }

    protected function setUp(): void
    {
        parent::setUp();
        require_once self::repo('/tests/parity/inventory_purchasing_snapshot.php'); // inventory_purchasing_fill()
        require_once self::repo('/tests/parity/sales_snapshot.php');
    }

    public function test_the_api_matches_the_legacy_reference_step_by_step_and_in_the_end_state(): void
    {
        $fingerprint = json_decode((string) file_get_contents(self::repo(self::FINGERPRINT)), true);
        $this->assertSame(sha1_file(self::repo(self::SCENARIO)), $fingerprint['scenario_sha1'],
            'The legacy fingerprint is stale: re-run tests/legacy_sales_reference.php.');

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
            if ($step['op'] === 'table.bill') {
                sales_table_bill(fn (string $sql, array $p) => array_map(fn ($r) => (array) $r, DB::select($sql, $p)),
                    function (string $sql, array $p): int {
                        DB::insert($sql, $p);

                        return (int) DB::getPdo()->lastInsertId();
                    },
                    fn (string $sql, array $p) => DB::update($sql, $p),
                    $this->org, $this->members[$step['as']][0]->id, $this->run, $step['input']['product']);
                $outcomes[] = [$i, $step['as'], $step['op'], 'accepted', []];

                continue;
            }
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
        $snapshot = sales_snapshot(fn (string $sql, array $params) => array_map(fn ($row) => (array) $row, DB::select($sql, $params)),
            $this->org, $this->run, $today, $roles);
        foreach ($fingerprint['snapshot'] as $table => $rows) {
            $this->assertSame($rows, $snapshot[$table], "End state of {$table} differs from legacy.");
        }
    }

    private function actAs(string $role): void
    {
        if ($this->actingRole !== $role) {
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

        switch ($entity) {
            case 'sale':
                if ($verb === 'checkout') {
                    $customer = $in['customer'] ?? '';

                    return $client->postJson('/api/v1/sales', [
                        'client_id' => $this->run.'-'.$in['key'],
                        'items' => array_map(fn (array $line) => ['product_id' => $this->id('product', $line['product']),
                            'unit_id' => $this->unitId($line['unit_of'] ?? $line['product'], $line['unit']), 'quantity' => $line['quantity']], $in['items']),
                        'payments' => $in['payments'],
                        'discount' => $in['discount'] ?? '0',
                        'customer_id' => match ($customer) {
                            '' => '0', '__other__' => '__other__', default => (string) $this->id('customer', $customer)
                        },
                        'customer_other' => $in['customer_other'] ?? '',
                        'override_limit' => ! empty($in['override']),
                    ]);
                }

                return $client->postJson("/api/v1/sales/{$this->ordinal('sales', $step['sale'])}/cancel", $in);
            case 'cash':
                if ($verb === 'open') {
                    return $client->postJson('/api/v1/cash/sessions', $in);
                }
                $session = (int) DB::table('cash_sessions')->where('organization_id', $this->org)->max('id');

                return $client->postJson("/api/v1/cash/sessions/{$session}/{$verb}", $in);
            case 'debt':
                $customer = $this->id('customer', $in['customer']);
                unset($in['customer']);

                return $client->postJson("/api/v1/customers/{$customer}/payments", $in);
            case 'purchase':
                if ($verb === 'store') {
                    return $client->postJson('/api/v1/purchases', [
                        'supplier_id' => $this->id('supplier', $in['supplier']), 'purchase_date' => $in['purchase_date'], 'notes' => $in['notes'],
                        'amount_paid' => $in['amount_paid'], 'payment_method' => $in['payment_method'],
                        'items' => array_map(fn (array $line) => ['product_id' => $this->id('product', $line['product']),
                            'unit_id' => $this->unitId($line['product'], $line['unit']), 'quantity' => $line['quantity'], 'unit_cost' => $line['unit_cost']], $in['items']),
                    ]);
                }

                return $client->postJson("/api/v1/purchases/{$this->ordinal('purchases', $step['purchase'])}/{$verb}", $in);
        }

        if ($entity === 'product') {
            $in['category_id'] = $this->id('category', $in['category']);
            unset($in['category']);
            $in['units'] = array_map(fn (array $u) => ['name' => $u['name'], 'factor' => $u['factor'], 'price' => $u['price'], 'remove' => false], $in['units']);
        }

        return $client->postJson('/api/v1/'.self::PLURAL[$entity], $in);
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
            $status === 409 => 'conflict',
            $status === 422 => 'rejected',
            $status >= 200 && $status < 300 => 'accepted',
            default => 'unknown '.$status.' '.$response->getContent(),
        };

        return [$i, $step['as'], $step['op'], $outcome, $messages];
    }

    private function ordinal(string $table, int $n): int
    {
        return (int) DB::table($table)->where('organization_id', $this->org)->orderBy('id')->skip($n - 1)->value('id');
    }

    private function id(string $entity, string $name): int
    {
        $column = $entity === 'customer' ? 'full_name' : 'name';

        return (int) DB::table(self::PLURAL[$entity])->where('organization_id', $this->org)->where($column, $name)->value('id');
    }

    private function unitId(string $product, string $unit): int
    {
        return (int) DB::table('product_units')->where('product_id', $this->id('product', $product))->where('unit_name', $unit)->value('id');
    }
}
