<?php

namespace Tests\Feature\Purchasing;

use Illuminate\Support\Facades\DB;
use Tests\Feature\MasterData\MasterDataFixtures;

/** B5 helpers on top of the B4 fixtures (master data created through the B4 API). */
trait PurchasingFixtures
{
    use MasterDataFixtures;

    protected function newSupplier(): int
    {
        return (int) $this->nextRequest()->spa()->postJson('/api/v1/suppliers', ['name' => 'Sup '.$this->token()])
            ->assertCreated()->json('data.id');
    }

    /** A product (base unit bottle + crate of 24) through the B4 API; returns [product id, unit name => id]. */
    protected function stockProduct(?int $category = null): array
    {
        $product = $this->nextRequest()->spa()->postJson('/api/v1/products', $this->productPayload($category ?? $this->newCategory()))
            ->assertCreated()->json('data');

        return [$product['id'], $this->unitIds($product)];
    }

    /** @param list<array{0: int, 1: int, 2: string|int, 3: string}> $lines [product, unit, quantity, unit cost] */
    protected function purchasePayload(int $supplier, array $lines, array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $supplier,
            'purchase_date' => now()->format('Y-m-d'),
            'notes' => '',
            'amount_paid' => '0',
            'payment_method' => 'cash',
            'items' => array_map(fn ($l) => ['product_id' => $l[0], 'unit_id' => $l[1], 'quantity' => (string) $l[2], 'unit_cost' => $l[3]], $lines),
        ], $overrides);
    }

    protected function newPurchase(int $supplier, array $lines): int
    {
        return (int) $this->nextRequest()->spa()->postJson('/api/v1/purchases', $this->purchasePayload($supplier, $lines))
            ->assertCreated()->json('data.id');
    }

    protected function confirm(int $purchase): void
    {
        $this->nextRequest()->spa()->postJson("/api/v1/purchases/{$purchase}/confirm")->assertOk();
    }

    /** @return array{0: int, 1: string} stock, avg_cost */
    protected function stockOf(int $product): array
    {
        $row = DB::table('products')->where('id', $product)->first(['quantity_in_stock', 'avg_cost']);

        return [(int) $row->quantity_in_stock, (string) $row->avg_cost];
    }
}
