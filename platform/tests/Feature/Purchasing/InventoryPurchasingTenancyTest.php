<?php

namespace Tests\Feature\Purchasing;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cross-tenant tests for every B5 endpoint (CLAUDE.md §7): organization A
 * never reads, confirms, cancels, adjusts or links to organization B's
 * records, and request input cannot choose the organization.
 */
class InventoryPurchasingTenancyTest extends TestCase
{
    use DatabaseTransactions, PurchasingFixtures;

    /** Organization B with a confirmed purchase, through B's own session. */
    private function organizationB(): array
    {
        [, $orgB] = $this->actingMember('owner');
        $supplier = $this->newSupplier();
        [$product, $units] = $this->stockProduct();
        $purchase = $this->newPurchase($supplier, [[$product, $units['crate'], 1, '24000']]);
        $this->confirm($purchase);
        $pending = $this->newPurchase($supplier, [[$product, $units['bottle'], 1, '1000']]);
        $this->nextRequest()->spa()->postJson('/api/v1/auth/logout')->assertNoContent();

        return compact('orgB', 'supplier', 'product', 'units', 'purchase', 'pending');
    }

    public function test_organization_a_cannot_read_confirm_or_cancel_organization_b_purchases(): void
    {
        $b = $this->organizationB();
        $this->actingMember('owner');

        foreach ([$b['purchase'], $b['pending']] as $id) {
            $this->nextRequest()->spa()->getJson("/api/v1/purchases/{$id}")->assertNotFound();
            $this->nextRequest()->spa()->postJson("/api/v1/purchases/{$id}/confirm")->assertNotFound();
            $this->nextRequest()->spa()->postJson("/api/v1/purchases/{$id}/cancel", ['reason' => 'Hijack'])->assertNotFound();
            // not found comes before validation: an invalid reason still answers 404
            $this->nextRequest()->spa()->postJson("/api/v1/purchases/{$id}/cancel", ['reason' => ''])->assertNotFound();
        }
        $this->assertDatabaseHas('purchases', ['id' => $b['pending'], 'status' => 'pending']);
        $this->assertDatabaseHas('purchases', ['id' => $b['purchase'], 'status' => 'confirmed']);
        $this->assertSame([24, '1000.0000'], $this->stockOf($b['product']));

        foreach (['purchases', 'stock/movements', 'stock/adjustments', "stock/movements?product={$b['product']}", "purchases?supplier={$b['supplier']}"] as $list) {
            $this->assertSame([], $this->nextRequest()->spa()->getJson("/api/v1/{$list}")->assertOk()->json('data'), $list);
        }
    }

    /** D-084: the lines in the purchase list come only from the listed (own) purchases. */
    public function test_the_purchase_list_lines_never_include_organization_b(): void
    {
        $b = $this->organizationB();
        $this->actingMember('owner');
        $supplier = $this->newSupplier();
        [$product, $units] = $this->stockProduct();
        $own = $this->newPurchase($supplier, [[$product, $units['bottle'], 3, '1000']]);

        $rows = $this->nextRequest()->spa()->getJson('/api/v1/purchases?per_page=100')->assertOk()->json('data');
        $this->assertSame([$own], array_column($rows, 'id'));
        $productIds = collect($rows)->flatMap(fn ($row) => array_column($row['items'], 'product_id'))->unique()->values()->all();
        $this->assertSame([$product], $productIds);
        $this->assertNotContains($b['product'], $productIds);
    }

    public function test_organization_a_cannot_adjust_or_buy_organization_b_products_or_use_b_suppliers(): void
    {
        $b = $this->organizationB();
        [, $orgA] = $this->actingMember('manager');
        $supplierA = $this->newSupplier();
        [$productA, $unitsA] = $this->stockProduct();
        $before = [DB::table('stock_movements')->count(), DB::table('stock_adjustments')->count(), DB::table('purchases')->count()];

        $this->nextRequest()->spa()->postJson('/api/v1/stock/adjustments', ['product_id' => $b['product'], 'unit_id' => $b['units']['bottle'],
            'quantity' => '1', 'type' => 'missing', 'reason' => 'Hijack'])
            ->assertStatus(422)->assertJsonPath('errors.unit_id.0', 'Choose a valid unit for this product.');
        // A's product with B's unit
        $this->nextRequest()->spa()->postJson('/api/v1/stock/adjustments', ['product_id' => $productA, 'unit_id' => $b['units']['crate'],
            'quantity' => '1', 'type' => 'returned', 'reason' => 'Hijack'])
            ->assertStatus(422)->assertJsonPath('errors.unit_id.0', 'Choose a valid unit for this product.');

        $this->nextRequest()->spa()->postJson('/api/v1/purchases', $this->purchasePayload($b['supplier'], [[$productA, $unitsA['bottle'], 1, '10']]))
            ->assertStatus(422)->assertJsonPath('errors.supplier_id.0', 'Choose an active supplier.');
        $this->nextRequest()->spa()->postJson('/api/v1/purchases', $this->purchasePayload($supplierA, [[$b['product'], $b['units']['bottle'], 1, '10']]))
            ->assertStatus(422)->assertJsonPath('errors.items.0', 'Line 1: choose an active product.');
        $this->nextRequest()->spa()->postJson('/api/v1/purchases', $this->purchasePayload($supplierA, [[$productA, $b['units']['bottle'], 1, '10']]))
            ->assertStatus(422)->assertJsonPath('errors.items.0', 'Line 1: choose a valid unit for this product.');
        // An organization_id in the input is ignored: the purchase belongs to the session organization.
        $id = (int) $this->nextRequest()->spa()->postJson('/api/v1/purchases',
            $this->purchasePayload($supplierA, [[$productA, $unitsA['bottle'], 1, '10']], ['organization_id' => $b['orgB']->id]))
            ->assertCreated()->json('data.id');
        $this->assertSame($orgA->id, (int) DB::table('purchases')->where('id', $id)->value('organization_id'));

        // A typed supplier name equal to B's supplier creates A's own supplier, never links to B's.
        $nameB = DB::table('suppliers')->where('id', $b['supplier'])->value('name');
        $this->nextRequest()->spa()->postJson('/api/v1/purchases', $this->purchasePayload(0, [[$productA, $unitsA['bottle'], 1, '10']],
            ['supplier_id' => '__other__', 'supplier_other' => $nameB]))->assertCreated();
        $this->assertSame(2, DB::table('suppliers')->where('name', $nameB)->count());
        $this->assertSame(0, DB::table('purchases')->where('supplier_id', $b['supplier'])->where('organization_id', $orgA->id)->count());

        $this->assertSame([24, '1000.0000'], $this->stockOf($b['product']));
        $this->assertSame([$before[0], $before[1], $before[2] + 2],
            [DB::table('stock_movements')->count(), DB::table('stock_adjustments')->count(), DB::table('purchases')->count()]);
    }
}
