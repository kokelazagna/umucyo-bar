<?php

namespace Tests\Feature\Tables;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * D-102 My orders (GET tables/my-orders, read only): a waiter sees only the orders they started,
 * with status and value; value_sent counts served, not voided lines; paid_on_tabs counts the
 * payments on the tabs assigned to them. A manager may ask for another member or everyone; a
 * waiter's waiter_id is ignored. Another organization's orders never appear. A stock manager and
 * guests are refused; a bad period answers 422.
 */
class MyOrdersApiTest extends TestCase
{
    use DatabaseTransactions, TablesFixtures;

    private function myOrders(array $query = [])
    {
        return $this->nextRequest()->spa()->getJson('/api/v1/tables/my-orders'.($query ? '?'.http_build_query($query) : ''));
    }

    private function price(int $unit): string
    {
        return (string) DB::table('product_units')->where('id', $unit)->value('selling_price');
    }

    public function test_a_waiter_sees_their_own_orders_status_and_money(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(40);
        $this->openSession('0');
        $area = $this->newArea();
        $tableA = $this->newTable($area);
        $tableB = $this->newTable($area);
        $tableC = $this->newTable($area);
        $price = $this->price($units['bottle']);

        // Another member's order (must not be counted for the waiter).
        $this->servedTab($tableC, $product, $units['bottle'], 5);

        // The waiter: tab A assigned to them, two rounds sent; tab B a round still being taken.
        $waiter = $this->colleague('waiter', $manager);
        $this->giveWaiter($waiter, $area);
        $tabA = $this->openTab($tableA, (int) $waiter->id);
        $this->addItem($tabA, $product, $units['bottle'], 2)->assertCreated();
        $this->api("table-sessions/{$tabA}/serve")->assertOk();
        $this->addItem($tabA, $product, $units['bottle'], 1)->assertCreated();
        $this->api("table-sessions/{$tabA}/serve")->assertOk();
        $tabB = $this->openTab($tableB, (int) $waiter->id);
        $this->addItem($tabB, $product, $units['bottle'], 4)->assertCreated();

        // The waiter cannot take the payment; the cashier settles tab A in full.
        $this->settle($tabA, [['cash', bcmul($price, '3', 2)]])->assertForbidden();
        $this->colleague('cashier', $manager);
        $this->settle($tabA, [['cash', bcmul($price, '3', 2)]])->assertOk();

        $this->loginAs($waiter);
        $response = $this->myOrders()->assertOk();
        $this->assertSame(2, $response->json('summary.orders_sent'));
        $this->assertSame(1, $response->json('summary.preparing'));
        $this->assertSame(bcmul($price, '3', 2), $response->json('summary.value_sent'));
        $this->assertSame(bcmul($price, '3', 2), $response->json('summary.paid_on_tabs'));
        $this->assertSame((int) $waiter->id, $response->json('waiter_id'));
        $this->assertSame(3, $response->json('meta.total'));
        $statuses = collect($response->json('data'))->pluck('status')->sort()->values()->all();
        $this->assertSame(['preparing', 'tab_closed', 'tab_closed'], $statuses);
        $draft = collect($response->json('data'))->firstWhere('status', 'preparing');
        $this->assertSame(bcmul($price, '4', 2), $draft['draft_value']);
        $this->assertSame('0.00', $draft['value']);
        $this->assertSame(4, $draft['items'][0]['quantity']);
        $this->assertArrayNotHasKey('unit_cost_snapshot', $draft['items'][0], 'No cost on My orders.');

        // A waiter asking for everyone still gets only their own orders.
        $this->assertSame((int) $waiter->id, $this->myOrders(['waiter_id' => 0])->assertOk()->json('waiter_id'));

        // A manager may see everyone (the other member's order included) or one member.
        $this->loginAs($manager);
        $all = $this->myOrders(['waiter_id' => 0])->assertOk();
        $this->assertSame(0, $all->json('waiter_id'));
        $this->assertSame(3, $all->json('summary.orders_sent'));
        $this->assertSame(2, $this->myOrders(['waiter_id' => $waiter->id])->assertOk()->json('summary.orders_sent'));
        $this->myOrders(['waiter_id' => 'x'])->assertStatus(422);
    }

    public function test_voided_lines_leave_the_value_and_the_period_is_checked(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(20);
        $area = $this->newArea();
        $table = $this->newTable($area);
        $price = $this->price($units['bottle']);
        $waiter = $this->colleague('waiter', $manager);
        $this->giveWaiter($waiter, $area);
        $tab = $this->openTab($table, (int) $waiter->id);
        $this->addItem($tab, $product, $units['bottle'], 3)->assertCreated();
        $sale = (int) $this->api("table-sessions/{$tab}/serve")->assertOk()->json('sale_id');

        $this->loginAs($manager);
        $line = (int) DB::table('sale_items')->where('sale_id', $sale)->value('id');
        $this->api("table-sessions/{$tab}/void", ['sale_item_id' => $line, 'reason' => 'Wrong drink'])->assertOk();

        $this->loginAs($waiter);
        $response = $this->myOrders()->assertOk();
        $value = $response->json('summary.value_sent');
        $this->assertTrue(bccomp($value, bcmul($price, '3', 2), 2) < 0, 'A voided line is not counted.');
        $this->assertSame('sent', $response->json('data.0.status'));

        $today = DB::scalar('SELECT CURDATE()');
        $this->myOrders(['from' => $today, 'to' => $today])->assertOk();
        $this->myOrders(['from' => 'yesterday'])->assertStatus(422);
        $this->myOrders(['from' => $today, 'to' => '2099-01-01'])->assertStatus(422);
        $this->assertSame(0, $this->myOrders(['from' => '2020-01-01', 'to' => '2020-01-31'])->assertOk()->json('meta.total'));
    }

    public function test_another_organizations_orders_never_appear(): void
    {
        // Organization B: a waiter with a served order and a paid tab.
        [$managerB] = $this->actingMember('manager');
        [$productB, $unitsB] = $this->stockedProduct(10);
        $this->openSession('0');
        $areaB = $this->newArea();
        $tableB = $this->newTable($areaB);
        $waiterB = $this->colleague('waiter', $managerB);
        $this->giveWaiter($waiterB, $areaB);
        $tabB = $this->openTab($tableB, (int) $waiterB->id);
        $this->addItem($tabB, $productB, $unitsB['bottle'], 2)->assertCreated();
        $this->api("table-sessions/{$tabB}/serve")->assertOk();
        $this->loginAs($managerB);
        $this->settle($tabB, [['cash', bcmul($this->price($unitsB['bottle']), '2', 2)]])->assertOk();

        // Organization A: its manager asks for everyone, then for B's waiter by id.
        [$managerA] = $this->actingMember('manager');
        $everyone = $this->myOrders(['waiter_id' => 0])->assertOk();
        $this->assertSame(0, $everyone->json('meta.total'));
        $this->assertSame('0.00', $everyone->json('summary.value_sent'));
        $this->assertSame('0.00', $everyone->json('summary.paid_on_tabs'));
        $byId = $this->myOrders(['waiter_id' => $waiterB->id])->assertOk();
        $this->assertSame(0, $byId->json('meta.total'));
        $this->assertSame('0.00', $byId->json('summary.paid_on_tabs'));
    }

    public function test_roles_and_guests(): void
    {
        [$manager] = $this->actingMember('manager');
        foreach (['owner' => 200, 'manager' => 200, 'cashier' => 200, 'waiter' => 200, 'stock_manager' => 403] as $role => $status) {
            $this->colleague($role, $manager);
            $this->assertSame($status, $this->myOrders()->status(), $role);
        }
    }

    public function test_guests_get_401(): void
    {
        $this->spa()->getJson('/api/v1/tables/my-orders')->assertUnauthorized();
    }
}
