<?php

namespace Tests\Feature\Purchasing;

use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Support\Purchasing\PurchaseInput;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\AssertionFailedError;
use Tests\TestCase;

/**
 * B5 behaviour beyond the parity scenario: the payment boundary, deliberate
 * differences, atomic rollback, lock order, duplicate submissions, read
 * endpoints and the append-only ledgers.
 */
class InventoryPurchasingApiTest extends TestCase
{
    use DatabaseTransactions, PurchasingFixtures;

    public function test_a_purchase_paid_at_creation_is_refused_until_b6_and_nothing_is_written(): void
    {
        [, $org] = $this->actingMember('manager');
        $supplier = $this->newSupplier();
        [$product, $units] = $this->stockProduct();
        $before = [DB::table('purchases')->count(), DB::table('cash_transactions')->count(), DB::table('audit_logs')->count()];

        foreach (['cash', 'mobile_money', 'bank'] as $method) {
            $this->nextRequest()->spa()->postJson('/api/v1/purchases', $this->purchasePayload($supplier, [[$product, $units['bottle'], 2, '1000']],
                ['amount_paid' => '500', 'payment_method' => $method]))
                ->assertStatus(422)->assertJsonPath('errors.amount_paid.0', PurchaseInput::PAYMENT_DEFERRED);
        }
        $this->assertSame($before, [DB::table('purchases')->count(), DB::table('cash_transactions')->count(), DB::table('audit_logs')->count()]);
        // No payment route exists in B5.
        $id = $this->newPurchase($supplier, [[$product, $units['bottle'], 2, '1000']]);
        $this->nextRequest()->spa()->postJson("/api/v1/purchases/{$id}/pay", ['amount' => '100', 'payment_method' => 'bank'])->assertNotFound();
        $this->assertDatabaseHas('purchases', ['id' => $id, 'organization_id' => $org->id, 'amount_paid' => '0.00', 'balance' => '2000.00', 'status' => 'pending']);
    }

    public function test_a_purchase_is_saved_pending_without_touching_stock_and_confirm_adds_stock_once(): void
    {
        $this->actingMember('stock_manager');
        $supplier = $this->newSupplier();
        [$product, $units] = $this->stockProduct();
        $id = $this->newPurchase($supplier, [[$product, $units['crate'], 2, '27000'], [$product, $units['bottle'], 6, '1200']]);

        $this->assertSame([0, '0.0000'], $this->stockOf($product));
        $this->assertSame(0, DB::table('stock_movements')->where('product_id', $product)->count());
        $show = $this->nextRequest()->spa()->getJson("/api/v1/purchases/{$id}")->assertOk();
        $this->assertMatchesRegularExpression('/^PUR-\d{8}-\d{4}$/', $show->json('data.reference_no'));
        $this->assertSame('61200.00', $show->json('data.total_cost'));
        $this->assertCount(2, $show->json('data.items'));
        $this->assertSame(['crate', 'bottle'], array_column($show->json('data.items'), 'unit_name'));
        $this->assertArrayNotHasKey('organization_id', $show->json('data'));

        $this->confirm($id);
        // (48 × 1125 + 6 × 1200) / 54 = 1133.3333…
        $this->assertSame([54, '1133.3333'], $this->stockOf($product));
        $this->assertSame('1200.00', (string) DB::table('products')->where('id', $product)->value('purchase_price'));
        // A second confirm (double click, retry) is refused and adds nothing.
        $this->nextRequest()->spa()->postJson("/api/v1/purchases/{$id}/confirm")
            ->assertStatus(422)->assertJsonPath('errors.purchase.0', 'Only pending purchases can be confirmed.');
        $this->assertSame([54, '1133.3333'], $this->stockOf($product));
        $this->assertSame([48, 54], DB::table('stock_movements')->where('product_id', $product)->orderBy('id')->pluck('balance_after')->map(fn ($v) => (int) $v)->all());
    }

    public function test_a_failed_cancel_rolls_back_every_line_already_reversed(): void
    {
        $this->actingMember('manager');
        $supplier = $this->newSupplier();
        [$a, $unitsA] = $this->stockProduct();
        [$b, $unitsB] = $this->stockProduct();
        $id = $this->newPurchase($supplier, [[$a, $unitsA['bottle'], 10, '100'], [$b, $unitsB['bottle'], 5, '200']]);
        $this->confirm($id);
        // Sell-off of product A (line 1): cancel reverses line 2 (B) first (id DESC), then fails on A.
        $this->nextRequest()->spa()->postJson('/api/v1/stock/adjustments', ['product_id' => $a, 'unit_id' => $unitsA['bottle'], 'quantity' => '4',
            'type' => 'missing', 'reason' => 'Gone'])->assertCreated();
        $movements = DB::table('stock_movements')->count();

        $this->nextRequest()->spa()->postJson("/api/v1/purchases/{$id}/cancel", ['reason' => 'Supplier error'])
            ->assertStatus(422)->assertJsonPath('errors.purchase.0', fn ($m) => str_starts_with($m, 'Cannot cancel: only 6 of "'));

        $this->assertSame([5, '200.0000'], $this->stockOf($b), 'Line 2 must be restored by the rollback.');
        $this->assertSame([6, '100.0000'], $this->stockOf($a));
        $this->assertSame($movements, DB::table('stock_movements')->count());
        $this->assertDatabaseHas('purchases', ['id' => $id, 'status' => 'confirmed', 'cancel_reason' => null]);
    }

    public function test_confirm_and_cancel_lock_the_purchase_then_the_products_in_the_legacy_order(): void
    {
        $this->actingMember('manager');
        $supplier = $this->newSupplier();
        [$a, $unitsA] = $this->stockProduct();
        [$b, $unitsB] = $this->stockProduct();
        $id = $this->newPurchase($supplier, [[$a, $unitsA['bottle'], 1, '100'], [$b, $unitsB['bottle'], 1, '100']]);

        $locks = function (callable $call): array {
            $seen = [];
            DB::listen(function ($q) use (&$seen): void {
                if (str_contains($q->sql, 'for update')) {
                    $seen[] = [preg_match('/from `(\w+)`/', $q->sql, $m) ? $m[1] : '?', $q->bindings[0] ?? null];
                }
            });
            $call();

            return $seen;
        };
        $confirm = $locks(fn () => $this->confirm($id));
        $this->assertSame([['purchases', $id], ['products', $a], ['products', $b]], array_slice($confirm, 0, 3));

        $cancel = $locks(fn () => $this->nextRequest()->spa()->postJson("/api/v1/purchases/{$id}/cancel", ['reason' => 'Wrong order'])->assertOk());
        $this->assertSame([['purchases', $id], ['products', $b], ['products', $a]], array_slice($cancel, 0, 3));
    }

    public function test_a_returned_adjustment_records_the_direction_actually_applied(): void
    {
        $this->actingMember('stock_manager');
        [$product, $units] = $this->stockProduct();
        // Legacy stores the posted "decrease" here although stock goes up (B5 report §3).
        $this->nextRequest()->spa()->postJson('/api/v1/stock/adjustments', ['product_id' => $product, 'unit_id' => $units['crate'], 'quantity' => 1,
            'type' => 'returned', 'direction' => 'decrease', 'reason' => 'Back from event'])->assertCreated()
            ->assertJsonPath('data.direction', 'increase')->assertJsonPath('data.base_quantity', 24);
        $this->assertSame([24, '0.0000'], $this->stockOf($product));
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product, 'movement_type' => 'returned', 'quantity_change' => 24,
            'balance_after' => 24, 'reference_type' => 'adjustment']);
    }

    public function test_a_supplier_typed_on_the_form_is_only_created_when_the_purchase_is_saved(): void
    {
        $this->actingMember('manager');
        [$product, $units] = $this->stockProduct();
        $name = 'Typed '.$this->token();
        $payload = $this->purchasePayload(0, [[$product, $units['bottle'], 0, '10']], ['supplier_id' => '__other__', 'supplier_other' => $name]);

        $this->nextRequest()->spa()->postJson('/api/v1/purchases', $payload)->assertStatus(422);
        $this->assertDatabaseMissing('suppliers', ['name' => $name]); // legacy keeps it (B5 report §3)

        $payload['items'][0]['quantity'] = '1';
        $this->nextRequest()->spa()->postJson('/api/v1/purchases', $payload)->assertCreated()->assertJsonPath('data.supplier_name', $name);
        $this->assertDatabaseHas('suppliers', ['name' => $name, 'status' => 'active']);
    }

    public function test_the_read_endpoints_filter_like_legacy(): void
    {
        $this->actingMember('manager');
        $supplier = $this->newSupplier();
        [$product, $units] = $this->stockProduct();
        $id = $this->newPurchase($supplier, [[$product, $units['bottle'], 10, '150.5']]);
        $this->confirm($id);
        $this->nextRequest()->spa()->postJson('/api/v1/stock/adjustments', ['product_id' => $product, 'unit_id' => $units['bottle'], 'quantity' => '3',
            'type' => 'damaged', 'reason' => 'Broken'])->assertCreated();

        $movements = $this->nextRequest()->spa()->getJson("/api/v1/stock/movements?product={$product}")->assertOk()->json('data');
        $this->assertSame(['damaged', 'purchase'], array_column($movements, 'movement_type'));
        $this->assertSame(['7', '10'], array_map('strval', array_column($movements, 'balance_after')));
        $this->assertCount(1, $this->nextRequest()->spa()->getJson("/api/v1/stock/movements?product={$product}&type=purchase")->json('data'));

        $adjustments = $this->nextRequest()->spa()->getJson('/api/v1/stock/adjustments?type=damaged')->assertOk()->json('data');
        $this->assertSame('451.50', $adjustments[0]['value']); // 3 × 150.5000
        $this->assertSame('150.5000', $adjustments[0]['unit_cost']);

        $this->assertCount(1, $this->nextRequest()->spa()->getJson('/api/v1/purchases?status=confirmed&supplier='.$supplier)->json('data'));
        $this->assertCount(0, $this->nextRequest()->spa()->getJson('/api/v1/purchases?status=cancelled&supplier='.$supplier)->json('data'));
        $this->assertCount(0, $this->nextRequest()->spa()->getJson('/api/v1/purchases?from='.now()->addDay()->format('Y-m-d'))->json('data'));
    }

    public function test_stock_movements_and_adjustments_stay_append_only(): void
    {
        $this->actingMember('manager');
        [$product, $units] = $this->stockProduct();
        $this->nextRequest()->spa()->postJson('/api/v1/stock/adjustments', ['product_id' => $product, 'unit_id' => $units['bottle'], 'quantity' => '2',
            'type' => 'correction', 'direction' => 'increase', 'reason' => 'Count'])->assertCreated();
        $movement = StockMovement::query()->where('product_id', $product)->firstOrFail();
        $adjustment = StockAdjustment::query()->where('product_id', $product)->firstOrFail();

        foreach ([fn () => $movement->update(['quantity_change' => 99]), fn () => $movement->delete(),
            fn () => $adjustment->update(['base_quantity' => 99]), fn () => $adjustment->delete()] as $write) {
            try {
                $write();
                $this->fail('A ledger row was changed.');
            } catch (\Throwable $e) {
                $this->assertNotInstanceOf(AssertionFailedError::class, $e);
            }
        }
        $this->assertSame(2, (int) DB::table('stock_movements')->where('product_id', $product)->value('quantity_change'));
    }
}
