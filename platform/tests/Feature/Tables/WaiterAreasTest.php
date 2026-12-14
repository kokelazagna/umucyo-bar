<?php

namespace Tests\Feature\Tables;

use App\Actions\Tables\PlaceTableOrder;
use App\Support\Tables\WaiterTables;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Sync\SyncFixtures;
use Tests\TestCase;

/**
 * D-105 waiter areas (WAITER_AREAS_PROPOSAL.md): the manager puts waiters on areas or single tables
 * (several per area); a waiter sees, opens and orders only on their tables (or a tab assigned to them);
 * an area with nobody is for the manager and cashier; POST tables/orders opens, adds and serves in one
 * transaction with a key; the manager can change a tab's waiter; nothing crosses organizations.
 */
class WaiterAreasTest extends TestCase
{
    use DatabaseTransactions, SyncFixtures, TablesFixtures;

    private function assign(array $body)
    {
        return $this->api('waiter-assignments', $body);
    }

    private function order(int $table, int $product, int $unit, int $quantity, ?string $key = null)
    {
        return $this->api('tables/orders', ['table_id' => $table, 'client_id' => $key ?? $this->key(),
            'items' => [['product_id' => $product, 'unit_id' => $unit, 'quantity' => $quantity]]]);
    }

    /** The 422 errors keyed by field (errorsOf keeps only the messages). */
    private function fieldErrors($response): array
    {
        return $response->assertStatus(422)->json('errors');
    }

    private function stock(int $product): int
    {
        return (int) DB::table('products')->where('id', $product)->value('quantity_in_stock');
    }

    public function test_the_manager_assigns_waiters_to_areas_and_tables(): void
    {
        [$manager] = $this->actingMember('manager');
        $area = $this->newArea();
        $table = $this->newTable($area);
        $waiterA = $this->colleague('waiter', $manager);
        $waiterB = $this->colleague('waiter', $manager);
        $cashier = $this->colleague('cashier', $manager);

        // Only owner and manager, role before validation.
        $this->assertSame(403, $this->assign([])->status(), 'cashier');
        $this->loginAs($waiterA);
        $this->assertSame(403, $this->assign([])->status(), 'waiter');
        $this->assertSame(403, $this->nextRequest()->spa()->getJson('/api/v1/waiter-assignments')->status(), 'waiter list');

        $this->loginAs($manager);
        $this->assign(['user_id' => $waiterA->id, 'area_id' => $area])->assertCreated();
        $this->assign(['user_id' => $waiterB->id, 'area_id' => $area])->assertCreated(); // Q1: several per area
        $this->assign(['user_id' => $waiterB->id, 'table_id' => $table])->assertCreated();
        $this->assertSame(['user_id' => ['Choose an active waiter.']], $this->fieldErrors($this->assign(['user_id' => $cashier->id, 'area_id' => $area])));
        $this->assertSame(['area_id' => ['Choose either an area or a single table.']],
            $this->fieldErrors($this->assign(['user_id' => $waiterA->id, 'area_id' => $area, 'table_id' => $table])));
        $this->assertSame(['area_id' => ['This waiter is already assigned there.']], $this->fieldErrors($this->assign(['user_id' => $waiterA->id, 'area_id' => $area])));

        $list = $this->nextRequest()->spa()->getJson('/api/v1/waiter-assignments')->assertOk();
        $this->assertCount(3, $list->json('data'));
        $this->assertEqualsCanonicalizing([$waiterA->id, $waiterB->id], array_column($list->json('waiters'), 'id')); // sorted by name
        $this->assertSame(3, DB::table('audit_logs')->where('action', 'waiter_assign')->whereIn('entity_id', array_column($list->json('data'), 'id'))->count());

        $id = (int) collect($list->json('data'))->firstWhere('table_id', $table)['id'];
        $this->nextRequest()->spa()->deleteJson("/api/v1/waiter-assignments/{$id}")->assertOk()->assertJsonCount(2, 'data');
        $this->nextRequest()->spa()->deleteJson("/api/v1/waiter-assignments/{$id}")->assertNotFound();
        $this->assertTrue(DB::table('audit_logs')->where('action', 'waiter_unassign')->where('entity_id', $id)->exists());
    }

    public function test_a_waiter_works_only_on_their_tables(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(40);
        $mine = $this->newArea();
        $other = $this->newArea();
        $tableMine = $this->newTable($mine);
        $tableSingle = $this->newTable($other);
        $tableOther = $this->newTable($other);
        [$otherTab] = $this->servedTab($tableOther, $product, $units['bottle'], 1);
        $waiter = $this->colleague('waiter', $manager);

        // Nothing given yet: an empty floor, and no tab can be opened (Q3: unassigned areas are not theirs).
        $this->assertSame([], $this->nextRequest()->spa()->getJson('/api/v1/tables')->assertOk()->json('data'));
        $this->api('table-sessions', ['table_id' => $tableMine])->assertForbidden();

        $this->giveWaiter($waiter, $mine);
        $this->giveWaiter($waiter, null, $tableSingle);
        $floor = $this->nextRequest()->spa()->getJson('/api/v1/tables')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$tableMine, $tableSingle], array_column($floor, 'id'));

        // Opening their table assigns the tab to them, whoever they name.
        $tab = (int) $this->api('table-sessions', ['table_id' => $tableMine, 'waiter_id' => $manager->id])->assertCreated()->json('data.id');
        $this->assertSame($waiter->id, (int) DB::table('table_sessions')->where('id', $tab)->value('assigned_waiter_id'));
        $this->addItem($tab, $product, $units['bottle'], 1)->assertCreated();

        // Another table and another tab: 403, nothing written.
        $this->api('table-sessions', ['table_id' => $tableOther])->assertForbidden();
        $this->nextRequest()->spa()->getJson("/api/v1/table-sessions/{$otherTab}")->assertForbidden();
        $this->addItem($otherTab, $product, $units['bottle'], 1)->assertForbidden();
        $this->api("table-sessions/{$otherTab}/serve")->assertForbidden();
        $this->assertSame([$tab], array_column($this->nextRequest()->spa()->getJson('/api/v1/table-sessions')->json('data'), 'session_id'));
        $this->assertSame(0, DB::table('orders')->where('table_session_id', $otherTab)->where('state', 'draft')->count());

        // A tab assigned to them stays theirs after the manager takes them off the area.
        DB::table('waiter_assignments')->where('user_id', $waiter->id)->where('area_id', $mine)->delete();
        $this->nextRequest()->spa()->getJson("/api/v1/table-sessions/{$tab}")->assertOk();
        $this->api("table-sessions/{$tab}/serve")->assertOk();
        $this->api('table-sessions', ['table_id' => $tableMine])->assertForbidden(); // still occupied, but no longer theirs
    }

    public function test_the_tab_gets_the_only_waiter_of_its_table(): void
    {
        [$manager] = $this->actingMember('manager');
        $area = $this->newArea();
        $one = $this->newTable($area);
        $two = $this->newTable($area);
        $alone = $this->newTable($this->newArea());
        $waiterA = $this->colleague('waiter', $manager);
        $waiterB = $this->colleague('waiter', $manager);
        $this->giveWaiter($waiterA, $area);
        $this->loginAs($manager);

        $waiterOf = fn (int $tab) => DB::table('table_sessions')->where('id', $tab)->value('assigned_waiter_id');
        $this->assertSame($waiterA->id, (int) $waiterOf($this->openTab($one)));
        $this->giveWaiter($waiterB, null, $two);
        $this->assertNull($waiterOf($this->openTab($two)), 'Two waiters cover table two: nobody is chosen for the manager.');
        $this->assertNull($waiterOf($this->openTab($alone)), 'Nobody on that area.');
    }

    public function test_one_step_order_opens_adds_and_serves_once(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(40);
        $area = $this->newArea();
        $free = $this->newTable($area);
        $busy = $this->newTable($area);
        $foreignArea = $this->newTable($this->newArea());
        $waiter = $this->colleague('waiter', $manager);
        $this->giveWaiter($waiter, $area);
        $before = $this->stock($product);

        $key = $this->key();
        $response = $this->order($free, $product, $units['bottle'], 3, $key)->assertCreated();
        $this->assertTrue($response->json('data.opened'));
        $this->assertSame(1, $response->json('data.served'));
        $session = $response->json('data.session_id');
        $this->assertSame($waiter->id, (int) DB::table('table_sessions')->where('id', $session)->value('assigned_waiter_id'));
        $this->assertSame($before - 3, $this->stock($product));
        $this->assertSame(3, (int) DB::table('sale_items')->where('sale_id', $response->json('data.sale_id'))->sum('quantity'));

        // The same key again: 409, nothing more.
        $this->order($free, $product, $units['bottle'], 3, $key)->assertStatus(409)->assertJsonPath('ref_id', $response->json('data.sale_id'));
        $this->assertSame($before - 3, $this->stock($product));

        // A second round on the open tab goes onto the same bill.
        $again = $this->order($free, $product, $units['bottle'], 2)->assertCreated();
        $this->assertFalse($again->json('data.opened'));
        $this->assertSame($response->json('data.sale_id'), $again->json('data.sale_id'));

        // Not their table: 403 before anything.
        $this->order($foreignArea, $product, $units['bottle'], 1)->assertForbidden();

        // A tab with a round being taken is refused, and the whole order rolls back.
        $busyTab = $this->openTab($busy);
        $this->addItem($busyTab, $product, $units['bottle'], 1)->assertCreated();
        $stock = $this->stock($product);
        $this->assertSame(['table_id' => [sprintf(PlaceTableOrder::BUSY, DB::table('bar_tables')->where('id', $busy)->value('code'))]],
            $this->fieldErrors($this->order($busy, $product, $units['bottle'], 1)));
        $this->assertSame($stock, $this->stock($product));

        // A bad line rolls back the tab it would have opened, and frees the key for a retry.
        $other = $this->newTableAs($manager, $area);
        $this->loginAs($waiter);
        $badKey = $this->key();
        $this->api('tables/orders', ['table_id' => $other, 'client_id' => $badKey,
            'items' => [['product_id' => $product, 'unit_id' => $units['bottle'], 'quantity' => 1], ['product_id' => $product, 'unit_id' => 999999, 'quantity' => 1]]])
            ->assertStatus(422);
        $this->assertFalse(DB::table('table_sessions')->where('table_id', $other)->exists());
        $this->assertFalse(DB::table('sync_log')->where('client_id', $badKey)->exists());
        $this->assertSame('available', DB::table('bar_tables')->where('id', $other)->value('status'));

        // Input checks.
        $this->assertSame(['client_id' => ['Invalid idempotency key (this action cannot be accepted).']],
            $this->fieldErrors($this->api('tables/orders', ['table_id' => $free, 'items' => [['product_id' => $product, 'unit_id' => $units['bottle'], 'quantity' => 1]]])));
        $this->assertSame(['items' => ['Add 1 to 50 products to the order.']],
            $this->fieldErrors($this->api('tables/orders', ['table_id' => $free, 'client_id' => $this->key(), 'items' => []])));

        // The manager orders on any table; a stock manager may not order at all.
        $this->loginAs($manager);
        $this->order($foreignArea, $product, $units['bottle'], 1)->assertCreated();
        $this->colleague('stock_manager', $manager);
        $this->assertSame(403, $this->api('tables/orders', [])->status());
    }

    public function test_the_manager_changes_the_waiter_of_a_tab(): void
    {
        [$manager] = $this->actingMember('manager');
        $table = $this->newTable($this->newArea());
        $tab = $this->openTab($table);
        $waiter = $this->colleague('waiter', $manager);
        $this->assertSame(403, $this->nextRequest()->spa()->putJson("/api/v1/table-sessions/{$tab}/waiter", ['waiter_id' => $waiter->id])->status());
        $this->colleague('cashier', $manager);
        $this->assertSame(403, $this->nextRequest()->spa()->putJson("/api/v1/table-sessions/{$tab}/waiter", ['waiter_id' => $waiter->id])->status());

        $this->loginAs($manager);
        $this->nextRequest()->spa()->putJson("/api/v1/table-sessions/{$tab}/waiter", ['waiter_id' => $waiter->id])->assertOk()
            ->assertJsonPath('data.waiter_name', $waiter->full_name);
        $this->assertTrue(DB::table('audit_logs')->where('action', 'table_session_waiter')->where('entity_id', $tab)->exists());
        $this->assertSame(['waiter_id' => ['Choose an active waiter.']],
            $this->fieldErrors($this->nextRequest()->spa()->putJson("/api/v1/table-sessions/{$tab}/waiter", ['waiter_id' => 999999])));
        $this->nextRequest()->spa()->putJson("/api/v1/table-sessions/{$tab}/waiter", ['waiter_id' => 0])->assertOk();
        $this->assertNull(DB::table('table_sessions')->where('id', $tab)->value('assigned_waiter_id'));

        // The waiter now reaches the tab only once it is theirs.
        $this->nextRequest()->spa()->putJson("/api/v1/table-sessions/{$tab}/waiter", ['waiter_id' => $waiter->id])->assertOk();
        $this->loginAs($waiter);
        $this->nextRequest()->spa()->getJson("/api/v1/table-sessions/{$tab}")->assertOk();
    }

    public function test_a_queued_round_on_another_table_is_rejected(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(10);
        $area = $this->newArea();
        $tab = $this->openTab($this->newTable($area));
        $this->addItem($tab, $product, $units['bottle'], 1)->assertCreated();
        $waiter = $this->colleague('waiter', $manager);

        $this->assertSame(WaiterTables::NOT_YOURS, $this->pushResult('table_serve', ['session_id' => $tab])['message']);
        $this->giveWaiter($waiter, $area);
        $this->assertSame('accepted', $this->pushResult('table_serve', ['session_id' => $tab])['status']);
    }

    public function test_assignments_never_cross_organizations(): void
    {
        // Organization B: an area, a table and a waiter.
        [$managerB] = $this->actingMember('manager');
        $areaB = $this->newArea();
        $tableB = $this->newTable($areaB);
        $waiterB = $this->colleague('waiter', $managerB);
        $this->loginAs($managerB);
        $this->assign(['user_id' => $waiterB->id, 'area_id' => $areaB])->assertCreated();
        $idB = (int) DB::table('waiter_assignments')->where('user_id', $waiterB->id)->value('id');

        // Organization A cannot see, use or remove them.
        [$managerA] = $this->actingMember('manager');
        $areaA = $this->newArea();
        $waiterA = $this->colleague('waiter', $managerA);
        $this->loginAs($managerA);
        $this->assertSame([], $this->nextRequest()->spa()->getJson('/api/v1/waiter-assignments')->assertOk()->json('data'));
        $this->assertSame(['user_id' => ['Choose an active waiter.']], $this->fieldErrors($this->assign(['user_id' => $waiterB->id, 'area_id' => $areaA])));
        $this->assertSame(['area_id' => ['Area not found or not active.']], $this->fieldErrors($this->assign(['user_id' => $waiterA->id, 'area_id' => $areaB])));
        $this->assertSame(['table_id' => ['Table not found or not active.']], $this->fieldErrors($this->assign(['user_id' => $waiterA->id, 'table_id' => $tableB])));
        $this->assign(['user_id' => $waiterA->id, 'area_id' => $areaA, 'organization_id' => $managerB->organization_id])->assertCreated();
        $this->assertSame((int) $managerA->organization_id, (int) DB::table('waiter_assignments')->where('user_id', $waiterA->id)->value('organization_id'));
        $this->nextRequest()->spa()->deleteJson("/api/v1/waiter-assignments/{$idB}")->assertNotFound();
        $this->assertTrue(DB::table('waiter_assignments')->where('id', $idB)->exists());

        // A's waiter never reaches B's table, even by id.
        $this->loginAs($waiterA);
        $this->api('table-sessions', ['table_id' => $tableB])->assertForbidden();
        $this->assertSame(403, $this->order($tableB, 1, 1, 1)->status());
    }

    public function test_floor_setup_and_take_an_order_pages_follow_the_role(): void
    {
        [$manager] = $this->actingMember('manager');
        $page = fn (string $path) => $this->nextRequest()->withHeaders(['Accept' => 'text/html'])->get($path);
        $page('/tables/setup')->assertOk()->assertSee('data-ub-floor-setup', false);
        $page('/tables/order')->assertOk()->assertSee('data-ub-table-order', false);
        foreach (['cashier' => [403, 200], 'waiter' => [403, 200], 'stock_manager' => [403, 403]] as $role => [$setup, $order]) {
            $this->colleague($role, $manager);
            $this->assertSame($setup, $page('/tables/setup')->status(), "{$role} setup");
            $this->assertSame($order, $page('/tables/order')->status(), "{$role} order");
        }
    }

    /** A table created by $manager (the API needs `settings.manage`), the session switched back afterwards by the caller. */
    private function newTableAs($manager, int $area): int
    {
        $this->loginAs($manager);

        return $this->newTable($area);
    }
}
