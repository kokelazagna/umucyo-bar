<?php

namespace Tests\Feature\Tables;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Auth\AuthFixtures;
use Tests\TestCase;

/**
 * B8 parity: replays tests/parity/tables_scenario.json through /api/v1 and
 * compares every step's outcome and the organization's end state (areas,
 * tables, table sessions, rounds and draft lines, sales, lines, payments,
 * stock movements, products, cash, customers, debts, audit trail) with the
 * legacy reference run (tests/reference/legacy_tables_fingerprint.json,
 * written on PHP 8.2 by tests/legacy_tables_reference.php through the real
 * legacy controllers).
 *
 * A settle key is sent as client_id "{run}-key" (P-033). A resent key is a
 * 409 on the API and the legacy "already submitted" form token on legacy:
 * both are "conflict". fixture writes the same rows as the reference
 * (tables_fixture).
 */
class TablesParityTest extends TestCase
{
    use AuthFixtures, DatabaseTransactions;

    private const SCENARIO = '/tests/parity/tables_scenario.json';

    private const FINGERPRINT = '/tests/reference/legacy_tables_fingerprint.json';

    private const PLURAL = ['category' => 'categories', 'product' => 'products', 'supplier' => 'suppliers', 'customer' => 'customers'];

    private int $org;

    private string $run;

    private string $today;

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
        require_once self::repo('/tests/parity/tables_snapshot.php');
    }

    public function test_the_api_matches_the_legacy_reference_step_by_step_and_in_the_end_state(): void
    {
        $fingerprint = json_decode((string) file_get_contents(self::repo(self::FINGERPRINT)), true);
        $this->assertSame(sha1_file(self::repo(self::SCENARIO)), $fingerprint['scenario_sha1'],
            'The legacy fingerprint is stale: re-run tests/legacy_tables_reference.php.');

        $organization = $this->organization();
        $this->org = $organization->id;
        $this->run = 'p'.substr(bin2hex(random_bytes(4)), 0, 7);
        foreach (['owner', 'manager', 'cashier', 'stock_manager'] as $role) {
            $user = $this->legacyUser($organization, $role);
            $this->members[$role] = [$user, $this->membership($user, $organization, $role)];
        }
        $this->today = now()->format('Y-m-d');
        $tomorrow = now()->addDay()->format('Y-m-d');

        $scenario = json_decode((string) file_get_contents(self::repo(self::SCENARIO)), true);
        $outcomes = [];
        foreach ($scenario['steps'] as $i => $step) {
            $step = inventory_purchasing_fill($step, $this->run, $this->today, $tomorrow);
            if ($step['op'] === 'fixture') {
                tables_fixture(fn (string $sql, array $p) => DB::update($sql, $p), $this->org, $step['input']['what'], $step['input']['name']);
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
        $snapshot = tables_snapshot($this->select(), $this->org, $this->run, $this->today, $roles);
        foreach ($fingerprint['snapshot'] as $table => $rows) {
            $this->assertSame($rows, $snapshot[$table], "End state of {$table} differs from legacy.");
        }
    }

    /** @return callable(string, array): list<array<string, mixed>> */
    private function select(): callable
    {
        return fn (string $sql, array $params) => array_map(fn ($row) => (array) $row, DB::select($sql, $params));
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
        Cache::flush(); // 127 steps: keep the per-user API limit (60/min, ApiHardeningTest) out of the replay
        $this->actAs($step['as']);
        $client = $this->nextRequest()->spa();

        switch ($entity) {
            case 'tab':
                $base = $verb === 'open' ? '/api/v1/table-sessions' : '/api/v1/table-sessions/'.$this->tabId($step['tab']);

                return match ($verb) {
                    'open' => $client->postJson($base, ['table_id' => $this->tableId($in['table']), 'waiter_id' => $this->waiterId($in['waiter'])]),
                    'add' => $client->postJson("{$base}/items", ['product_id' => $this->id('product', $in['product']),
                        'unit_id' => $this->unitId($in['unit_of'] ?? $in['product'], $in['unit']), 'quantity' => $in['quantity']]),
                    'update' => $client->putJson("{$base}/items/{$this->itemId($step['tab'], $step['item'])}", ['quantity' => $in['quantity']]),
                    'remove' => $client->deleteJson("{$base}/items/{$this->itemId($step['tab'], $step['item'])}"),
                    'clear' => $client->deleteJson("{$base}/items"),
                    'serve' => $client->postJson("{$base}/serve"),
                    'close' => $client->postJson("{$base}/close"),
                    'void' => $client->postJson("{$base}/void", ['sale_item_id' => $this->lineId($in['line']), 'reason' => $in['reason']]),
                    'transfer' => $client->postJson("{$base}/transfer", ['target_table_id' => $this->tableId($in['table']), 'reason' => $in['reason']]),
                    'merge' => $client->postJson("{$base}/merge", ['source_session_id' => $this->tabId($in['source']), 'reason' => $in['reason']]),
                    'settle' => $client->postJson("{$base}/settle", array_filter([
                        'client_id' => $this->run.'-'.$in['key'],
                        'payments' => $in['payments'],
                        'discount' => $in['discount'] ?? null,
                        'customer_id' => match ($in['customer'] ?? '') {
                            '' => '0', '__other__' => '__other__', default => (string) $this->id('customer', $in['customer'])
                        },
                        'customer_other' => $in['customer_other'] ?? '',
                        'override_limit' => ! empty($in['override']),
                    ], fn ($value) => $value !== null)),
                };
            case 'area':
                return $verb === 'store'
                    ? $client->postJson('/api/v1/areas', $in)
                    : $client->putJson('/api/v1/areas/'.$this->areaId($step['area']), $in);
            case 'tablecfg':
                $in['area_id'] = $this->areaId($in['area']);
                unset($in['area']);

                return $verb === 'store'
                    ? $client->postJson('/api/v1/tables', $in)
                    : $client->putJson('/api/v1/tables/'.$this->tableId($step['table']), $in);
            case 'cash':
                if ($verb === 'open') {
                    return $client->postJson('/api/v1/cash/sessions', $in);
                }
                $session = (int) DB::table('cash_sessions')->where('organization_id', $this->org)->max('id');

                return $client->postJson("/api/v1/cash/sessions/{$session}/{$verb}", $in);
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
            $maps = tables_ordinals($this->select(), $this->org);
            $messages = array_map(fn ($m) => tables_norm_text($m, $maps, $this->run, $this->today), $messages);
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

    private function tabId(int $n): int
    {
        return $this->ordinal('table_sessions', $n);
    }

    private function itemId(int $tab, int $n): int
    {
        return (int) DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.organization_id', $this->org)->where('o.table_session_id', $this->tabId($tab))
            ->orderBy('oi.id')->skip($n - 1)->value('oi.id');
    }

    private function lineId(int $n): int
    {
        return (int) DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')
            ->where('s.organization_id', $this->org)->orderBy('i.id')->skip($n - 1)->value('i.id');
    }

    private function areaId(string $name): int
    {
        return (int) DB::table('bar_areas')->where('organization_id', $this->org)->where('name', $name)->value('id');
    }

    private function tableId(string $code): int
    {
        return (int) DB::table('bar_tables as t')->join('bar_areas as a', 'a.id', '=', 't.area_id')
            ->where('a.organization_id', $this->org)->where('t.code', $code)->value('t.id');
    }

    private function waiterId(string $waiter): int
    {
        return match ($waiter) {
            '' => 0, 'ghost' => 2147483000, default => $this->members[$waiter][0]->id,
        };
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
