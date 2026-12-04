<?php

namespace Tests\Feature\Money;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Auth\AuthFixtures;
use Tests\TestCase;

/**
 * B6 parity: replays tests/parity/money_scenario.json through /api/v1 and
 * compares every step's outcome and the organization's end state (sessions,
 * cash movements, expenses, categories, customers, debts, payments, purchase
 * payments, audit trail) with the legacy reference run
 * (tests/reference/legacy_money_fingerprint.json, written on PHP 8.2 by
 * tests/legacy_money_reference.php through the real legacy controllers).
 *
 * credit.sale steps: legacy runs the real create_sale (no payment); here the
 * same rows are written as a fixture (sale, open debt = total, current debt),
 * because the sale endpoints are B7 (P-026 / O-11). Products and stock are
 * not compared (the fixture does not move stock).
 */
class MoneyParityTest extends TestCase
{
    use AuthFixtures, DatabaseTransactions;

    private const SCENARIO = '/tests/parity/money_scenario.json';

    private const FINGERPRINT = '/tests/reference/legacy_money_fingerprint.json';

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
        require_once self::repo('/tests/parity/money_snapshot.php');
    }

    public function test_the_api_matches_the_legacy_reference_step_by_step_and_in_the_end_state(): void
    {
        $fingerprint = json_decode((string) file_get_contents(self::repo(self::FINGERPRINT)), true);
        $this->assertSame(sha1_file(self::repo(self::SCENARIO)), $fingerprint['scenario_sha1'],
            'The legacy fingerprint is stale: re-run tests/legacy_money_reference.php.');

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
            $outcomes[] = $step['op'] === 'credit.sale' ? $this->creditSale($i, $step) : $this->outcome($i, $step, $this->send($step));
        }
        foreach ($fingerprint['steps'] as $i => $expected) {
            $this->assertSame($expected, $outcomes[$i], "Step {$i} ({$expected[1]} {$expected[2]}) differs from legacy.");
        }
        $this->assertCount(count($fingerprint['steps']), $outcomes);

        $roles = [];
        foreach ($this->members as $role => [$user]) {
            $roles[$user->id] = $role;
        }
        $snapshot = money_snapshot(fn (string $sql, array $params) => array_map(fn ($row) => (array) $row, DB::select($sql, $params)),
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
            case 'cash':
                if ($verb === 'open') {
                    return $client->postJson('/api/v1/cash/sessions', $in);
                }
                $session = (int) DB::table('cash_sessions')->where('organization_id', $this->org)->max('id');
                $path = ['close' => 'close', 'deposit' => 'deposits', 'withdraw' => 'withdrawals'][$verb];

                return $client->postJson("/api/v1/cash/sessions/{$session}/{$path}", $in);
            case 'expense':
                $category = $in['category'];
                unset($in['category']);

                return $client->postJson('/api/v1/expenses', ['category_id' => in_array($category, ['__other__', '0'], true) ? $category
                    : (string) DB::table('expense_categories')->where('organization_id', $this->org)->where('name', $category)->value('id')] + $in);
            case 'debt':
                $customer = $this->id('customer', $in['customer']);
                unset($in['customer']);

                return $client->postJson("/api/v1/customers/{$customer}/payments", $in);
            case 'stock':
                return $client->postJson('/api/v1/stock/adjustments', [
                    'product_id' => $this->id('product', $in['product']), 'unit_id' => $this->unitId($in['product'], $in['unit']),
                    'quantity' => $in['quantity'], 'type' => $in['type'], 'direction' => $in['direction'], 'reason' => $in['reason'],
                ]);
            case 'purchase':
                if ($verb === 'store') {
                    return $client->postJson('/api/v1/purchases', [
                        'supplier_id' => $this->id('supplier', $in['supplier']), 'purchase_date' => $in['purchase_date'], 'notes' => $in['notes'],
                        'amount_paid' => $in['amount_paid'], 'payment_method' => $in['payment_method'],
                        'items' => array_map(fn (array $line) => ['product_id' => $this->id('product', $line['product']),
                            'unit_id' => $this->unitId($line['product'], $line['unit']), 'quantity' => $line['quantity'], 'unit_cost' => $line['unit_cost']], $in['items']),
                    ]);
                }
                $id = (int) DB::table('purchases')->where('organization_id', $this->org)->orderBy('id')->skip($step['purchase'] - 1)->value('id');

                return $client->postJson("/api/v1/purchases/{$id}/{$verb}", $in);
        }

        if ($entity === 'product') {
            $in['category_id'] = $this->id('category', $in['category']);
            unset($in['category']);
            $in['units'] = array_map(fn (array $u) => ['name' => $u['name'], 'factor' => $u['factor'], 'price' => $u['price'], 'remove' => false], $in['units']);
        }

        return $client->postJson('/api/v1/'.self::PLURAL[$entity], $in);
    }

    /** The rows legacy create_sale writes for a credit sale with no payment (sale_model.php insert_customer_debt, update_customer_debt). */
    private function creditSale(int $i, array $step): array
    {
        $in = $step['input'];
        $customer = $this->id('customer', $in['customer']);
        $price = (string) DB::table('product_units')->where('id', $this->unitId($in['product'], $in['unit']))->value('selling_price');
        $credit = bcmul($price, (string) $in['quantity'], 2);
        $saleId = DB::table('sales')->insertGetId([
            'organization_id' => $this->org, 'receipt_no' => 'REC-'.now()->format('Ymd').'-'.$this->run.$i, 'customer_id' => $customer,
            'cash_session_id' => DB::table('cash_sessions')->where('organization_id', $this->org)->where('status', 'open')->value('id'),
            'subtotal' => $credit, 'total_amount' => $credit, 'amount_paid' => 0, 'credit_amount' => $credit, 'status' => 'completed',
            'sold_by' => $this->members[$step['as']][0]->id,
        ]);
        DB::table('customer_debts')->insert(['organization_id' => $this->org, 'customer_id' => $customer, 'sale_id' => $saleId,
            'original_amount' => $credit, 'paid_amount' => 0, 'balance' => $credit, 'status' => 'open']);
        $current = (string) DB::table('customers')->where('id', $customer)->value('current_debt');
        DB::table('customers')->where('id', $customer)->update(['current_debt' => bcadd($current, $credit, 2)]);

        return [$i, $step['as'], $step['op'], 'accepted', []];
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
        $column = $entity === 'customer' ? 'full_name' : 'name';

        return (int) DB::table(self::PLURAL[$entity])->where('organization_id', $this->org)->where($column, $name)->value('id');
    }

    private function unitId(string $product, string $unit): int
    {
        return (int) DB::table('product_units')->where('product_id', $this->id('product', $product))->where('unit_name', $unit)->value('id');
    }
}
