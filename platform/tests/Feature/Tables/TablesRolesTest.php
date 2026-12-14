<?php

namespace Tests\Feature\Tables;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * B8 roles (legacy table_controller.php:42 and :61-69, settings_controller.php:13):
 * owner, manager and cashier run the floor; only owner and manager void,
 * transfer, merge and manage areas/tables; a stock manager gets 403
 * everywhere, before validation. Cost columns only for owner and manager.
 * D-102: a waiter reads the floor, opens tabs, drafts and serves (sends) rounds,
 * but settling and closing answer 403, before validation.
 */
class TablesRolesTest extends TestCase
{
    use DatabaseTransactions, TablesFixtures;

    public function test_every_role_on_every_table_endpoint(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(100);
        $this->openSession('0');
        $area = $this->newArea();
        $expected = [
            //               read  admin floor manage cost   pay
            'owner' => [200, 201, true, 200, true, true],
            'manager' => [200, 201, true, 200, true, true],
            'cashier' => [200, 403, true, 403, false, true],
            'waiter' => [200, 403, true, 403, false, false],
            'stock_manager' => [403, 403, false, 403, null, false],
        ];

        foreach ($expected as $role => [$read, $admin, $floor, $manage, $seesCost, $pay]) {
            $this->colleague('manager', $manager);
            $table = $this->newTable($area);
            $other = $this->newTable($area);
            [$session] = $this->servedTab($table, $product, $units['bottle'], 2);
            $source = $this->openTab($other);
            $this->addItem($session, $product, $units['bottle'], 1)->assertCreated();
            $line = (int) \DB::table('sale_items as si')->join('sales as s', 's.id', '=', 'si.sale_id')->where('s.table_session_id', $session)->value('si.id');
            $member = $this->colleague($role, $manager);
            if ($role === 'waiter') {
                $this->giveWaiter($member, $area); // D-105: a waiter works only on the tables given to them
            }

            foreach (['areas', 'tables', 'table-sessions', "table-sessions/{$session}"] as $uri) {
                $this->assertSame($read, $this->nextRequest()->spa()->getJson('/api/v1/'.$uri)->status(), "{$role} GET {$uri}");
            }
            $this->assertSame($admin, $this->api('areas', ['name' => 'Area '.$this->token()])->status(), "{$role} area");
            $this->assertSame($admin === 201 ? 422 : 403, $this->api('tables', ['code' => ''])->status(), "{$role} table (invalid)");

            $detail = $this->nextRequest()->spa()->getJson("/api/v1/table-sessions/{$session}");
            if ($read === 200) {
                $this->assertSame($seesCost, array_key_exists('unit_cost', $detail->json('data.sale.items.0')), "{$role} cost on lines");
                $this->assertSame($seesCost, array_key_exists('unit_cost_snapshot', $detail->json('data.draft_items.0')), "{$role} cost on drafts");
            }

            $floorStatus = fn (int $ok) => $floor ? $ok : 403;
            $this->assertSame($floorStatus(201), $this->addItem($session, $product, $units['bottle'], 1)->status(), "{$role} add");
            $this->assertSame($floorStatus(200), $this->api("table-sessions/{$session}/serve")->status(), "{$role} serve");
            $payStatus = fn (int $ok) => $pay ? $ok : 403;
            // Role before validation: an invalid settlement still answers 403 without the payment ability.
            $this->assertSame($payStatus(422), $this->settle($session, [['cash', '100']], ['client_id' => ''])->status(), "{$role} settle (invalid)");
            $this->assertSame($payStatus(200), $this->settle($session, [['cash', '100']])->status(), "{$role} settle");
            $this->assertSame($payStatus(422), $this->api("table-sessions/{$session}/close")->status(), "{$role} close (has a bill)");
            $this->assertSame($floorStatus(422), $this->api('table-sessions', ['table_id' => $table])->status(), "{$role} open (occupied)");

            // Role before validation: an invalid reason still answers 403 for a non-manager.
            $this->assertSame($manage === 200 ? 422 : 403, $this->api("table-sessions/{$session}/void", ['sale_item_id' => $line, 'reason' => ''])->status(), "{$role} void (no reason)");
            $this->assertSame($manage, $this->api("table-sessions/{$session}/void", ['sale_item_id' => $line, 'reason' => 'Role test'])->status(), "{$role} void");
            $this->assertSame($manage, $this->api("table-sessions/{$session}/merge", ['source_session_id' => $source, 'reason' => 'Role test'])->status(), "{$role} merge");
            $this->assertSame($manage === 200 ? 200 : 403,
                $this->api("table-sessions/{$session}/transfer", ['target_table_id' => $other, 'reason' => 'Role test'])->status(), "{$role} transfer");
        }
    }

    public function test_guests_get_401(): void
    {
        $this->spa()->getJson('/api/v1/tables')->assertUnauthorized();
        $this->nextRequest()->spa()->postJson('/api/v1/table-sessions', [])->assertUnauthorized();
        $this->nextRequest()->spa()->postJson('/api/v1/table-sessions/1/settle', [])->assertUnauthorized();
        $this->nextRequest()->spa()->postJson('/api/v1/table-sessions/1/void', [])->assertUnauthorized();
    }
}
