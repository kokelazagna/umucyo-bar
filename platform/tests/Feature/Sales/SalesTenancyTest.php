<?php

namespace Tests\Feature\Sales;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B7 cross-tenant isolation: another organization's sale is a 404 (detail,
 * cancel, before validation); its products, units and customers in a cart get
 * the legacy 422 messages and nothing is written; an organization_id in the
 * request is ignored; another organization's idempotency key answers 409
 * without revealing anything (P-027); lists only show the own sales.
 */
class SalesTenancyTest extends TestCase
{
    use DatabaseTransactions, SalesFixtures;

    public function test_another_organizations_sales_products_customers_and_keys_are_out_of_reach(): void
    {
        // Organization B: a product, a customer, a sale with a known key.
        [$managerB] = $this->actingMember('manager');
        $orgB = (int) $managerB->organization_id;
        [$productB, $unitsB] = $this->stockedProduct(10);
        $customerB = $this->newCustomer('50000');
        $this->openSession('0');
        $keyB = $this->key();
        $saleB = $this->checkout($this->checkoutPayload([[$productB, $unitsB['bottle'], 1]], [['cash', '1200']], ['client_id' => $keyB]))
            ->assertCreated()->json('data');

        // Organization A.
        [$managerA] = $this->actingMember('manager');
        $orgA = (int) $managerA->organization_id;
        [$productA, $unitsA] = $this->stockedProduct(10);
        $this->openSession('0');
        $before = $this->rowCounts();

        $this->nextRequest()->spa()->getJson("/api/v1/sales/{$saleB['id']}")->assertNotFound();
        $this->nextRequest()->spa()->postJson("/api/v1/sales/{$saleB['id']}/cancel", ['reason' => ''])->assertNotFound();
        $this->nextRequest()->spa()->postJson("/api/v1/sales/{$saleB['id']}/cancel", ['reason' => 'Steal'])->assertNotFound();
        $this->assertNotContains($saleB['id'], array_column($this->nextRequest()->spa()->getJson('/api/v1/sales?per_page=100')->json('data'), 'id'));

        $this->checkout($this->checkoutPayload([[$productB, $unitsB['bottle'], 1]], [['cash', '1200']]))
            ->assertStatus(422)->assertJsonPath('errors', ['items.0.product_id' => ['Line 1: this product is not available for sale.']]);
        $this->checkout($this->checkoutPayload([[$productA, $unitsB['bottle'], 1]], [['cash', '1200']]))
            ->assertStatus(422)->assertJsonPath('errors', ['items.0.unit_id' => ['Line 1: invalid unit for this product.']]);
        $this->checkout($this->checkoutPayload([[$productA, $unitsA['bottle'], 1]], [], ['customer_id' => (string) $customerB]))
            ->assertStatus(422)->assertJsonPath('errors', ['customer_id' => ['The selected customer is not active.']]);
        $this->checkout($this->checkoutPayload([[$productA, $unitsA['bottle'], 1]], [['cash', '1200']], ['client_id' => $keyB]))
            ->assertStatus(409)->assertExactJson(['message' => 'This sale form is out of date or was already submitted. Check Sales History, then reload the POS page.']);
        $this->assertSame($before, $this->rowCounts(), 'Nothing written by the refused requests.');

        $own = $this->checkout($this->checkoutPayload([[$productA, $unitsA['bottle'], 1]], [['cash', '1200']], ['organization_id' => $orgB]))
            ->assertCreated()->json('data.id');
        $this->assertSame($orgA, (int) DB::table('sales')->where('id', $own)->value('organization_id'));
        $this->assertSame($orgA, (int) DB::table('sync_log')->where('result_ref_id', $own)->where('action_type', 'pos_checkout')->value('organization_id'));
        $this->assertSame([9, 9], [(int) DB::table('products')->where('id', $productB)->value('quantity_in_stock'),
            (int) DB::table('products')->where('id', $productA)->value('quantity_in_stock')]);
        $this->assertDatabaseHas('sales', ['id' => $saleB['id'], 'status' => 'completed', 'organization_id' => $orgB]);
    }

    /** @return array<string, int> */
    private function rowCounts(): array
    {
        return collect(['sales', 'sale_items', 'payments', 'stock_movements', 'cash_transactions', 'customer_debts', 'sync_log', 'audit_logs'])
            ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    }
}
