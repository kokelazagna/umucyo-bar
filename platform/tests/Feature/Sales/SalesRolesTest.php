<?php

namespace Tests\Feature\Sales;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B7 roles (legacy pos_controller.php:14, sale_controller.php:11,18): the
 * owner, manager and cashier sell and read sales; only the owner and the
 * manager cancel; a stock manager gets 403 everywhere, before validation.
 * Cost columns only for owner and manager (P-030).
 */
class SalesRolesTest extends TestCase
{
    use DatabaseTransactions, SalesFixtures;

    public function test_every_role_on_every_sales_endpoint(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(48);
        $this->openSession('0');
        $expected = [
            'owner' => [201, 200, 200, 200, true],
            'manager' => [201, 200, 200, 200, true],
            'cashier' => [201, 200, 200, 403, false],
            'stock_manager' => [403, 403, 403, 403, null],
        ];

        foreach ($expected as $role => [$store, $index, $show, $cancel, $seesCost]) {
            $this->colleague('manager', $manager);
            $sale = $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 1]], [['mobile_money', '1200']]))->assertCreated()->json('data.id');
            $this->colleague($role, $manager);

            $response = $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 1]], [['mobile_money', '1200']]));
            $this->assertSame($store, $response->status(), "{$role} checkout");
            if ($store === 201) {
                $this->assertSame($seesCost, array_key_exists('unit_cost', $response->json('data.items.0')), "{$role} cost in checkout");
            }
            $this->assertSame($index, $this->nextRequest()->spa()->getJson('/api/v1/sales')->status(), "{$role} list");
            $detail = $this->nextRequest()->spa()->getJson("/api/v1/sales/{$sale}");
            $this->assertSame($show, $detail->status(), "{$role} detail");
            if ($show === 200) {
                $this->assertSame($seesCost, array_key_exists('cost_total', $detail->json('data.items.0')), "{$role} cost in detail");
            }
            // Role before validation: an invalid reason still answers 403 for a non-manager.
            $this->assertSame($cancel === 200 ? 422 : 403, $this->nextRequest()->spa()->postJson("/api/v1/sales/{$sale}/cancel", ['reason' => ''])->status(), "{$role} cancel (no reason)");
            $this->assertSame($cancel, $this->nextRequest()->spa()->postJson("/api/v1/sales/{$sale}/cancel", ['reason' => 'Role test'])->status(), "{$role} cancel");
        }
        $this->assertSame(2, DB::table('sales')->where('cancel_reason', 'Role test')->count());
    }

    public function test_guests_get_401(): void
    {
        $this->spa()->postJson('/api/v1/sales', [])->assertUnauthorized();
        $this->nextRequest()->spa()->getJson('/api/v1/sales')->assertUnauthorized();
        $this->nextRequest()->spa()->postJson('/api/v1/sales/1/cancel', [])->assertUnauthorized();
    }
}
