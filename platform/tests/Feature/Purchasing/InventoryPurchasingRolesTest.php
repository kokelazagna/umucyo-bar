<?php

namespace Tests\Feature\Purchasing;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Role matrix on all 8 B5 endpoints (legacy stock_controller.php:12 and
 * purchase_controller.php:16: manager + stock_manager, owner always). The role
 * is checked before validation, like legacy require_role().
 */
class InventoryPurchasingRolesTest extends TestCase
{
    use DatabaseTransactions, PurchasingFixtures;

    /** @return list<array{0: string, 1: string}> */
    private function endpoints(int $purchase): array
    {
        return [
            ['GET', '/api/v1/stock/movements'], ['GET', '/api/v1/stock/adjustments'], ['POST', '/api/v1/stock/adjustments'],
            ['GET', '/api/v1/purchases'], ['POST', '/api/v1/purchases'], ['GET', "/api/v1/purchases/{$purchase}"],
            ['POST', "/api/v1/purchases/{$purchase}/confirm"], ['POST', "/api/v1/purchases/{$purchase}/cancel"],
        ];
    }

    public function test_the_cashier_is_refused_everywhere_before_validation_and_nothing_changes(): void
    {
        [, $org] = $this->actingMember('manager');
        $supplier = $this->newSupplier();
        [$product, $units] = $this->stockProduct();
        $purchase = $this->newPurchase($supplier, [[$product, $units['bottle'], 1, '100']]);
        [$cashier] = $this->member('cashier', $org);
        $this->loginAs($cashier);

        foreach ($this->endpoints($purchase) as [$method, $uri]) {
            // an empty (invalid) body still answers 403: the role check comes first
            $this->nextRequest()->spa()->json($method, $uri, [])->assertForbidden();
        }
        $this->assertDatabaseHas('purchases', ['id' => $purchase, 'status' => 'pending']);
        $this->assertSame([0, '0.0000'], $this->stockOf($product));
    }

    public function test_owner_manager_and_stock_manager_may_use_every_endpoint(): void
    {
        [, $org] = $this->actingMember('manager');
        $supplier = $this->newSupplier();
        [$product, $units] = $this->stockProduct();

        foreach (['owner', 'manager', 'stock_manager'] as $role) {
            [$user] = $this->member($role, $org);
            $this->loginAs($user);
            $purchase = $this->newPurchase($supplier, [[$product, $units['bottle'], 2, '100']]);
            $this->nextRequest()->spa()->getJson('/api/v1/purchases')->assertOk();
            $this->nextRequest()->spa()->getJson("/api/v1/purchases/{$purchase}")->assertOk();
            $this->confirm($purchase);
            $this->nextRequest()->spa()->postJson('/api/v1/stock/adjustments', ['product_id' => $product, 'unit_id' => $units['bottle'],
                'quantity' => '1', 'type' => 'returned', 'reason' => 'Test '.$role])->assertCreated();
            $this->nextRequest()->spa()->getJson('/api/v1/stock/movements')->assertOk();
            $this->nextRequest()->spa()->getJson('/api/v1/stock/adjustments')->assertOk();
            $this->nextRequest()->spa()->postJson("/api/v1/purchases/{$purchase}/cancel", ['reason' => 'Test '.$role])->assertOk();
        }
    }

    public function test_guests_get_401(): void
    {
        foreach ($this->endpoints(1) as [$method, $uri]) {
            $this->nextRequest()->spa()->json($method, $uri, [])->assertUnauthorized();
        }
    }
}
