<?php

namespace App\Actions\Purchasing;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Services\StockLedger;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Shared steps of confirm and cancel. The purchase row is locked FOR UPDATE
 * first (legacy lock_purchase read it WITHOUT a lock: B5 report §3), then
 * each product in the legacy line order.
 */
trait LocksPurchase
{
    private function lockPurchase(int $id): Purchase
    {
        return Purchase::query()->whereKey($id)->lockForUpdate()->first()
            ?? throw new NotFoundHttpException('Purchase not found.');
    }

    /** @return Collection<int, PurchaseItem> legacy get_purchase_item_rows($id, $conn, $order) */
    private function items(Purchase $purchase, string $order): Collection
    {
        return PurchaseItem::query()->where('purchase_id', $purchase->id)->orderBy('id', $order)->get();
    }

    /** legacy lock_product_row */
    private function lockProduct(StockLedger $ledger, int $productId): Product
    {
        return $ledger->lock($productId)
            ?? throw ValidationException::withMessages(['purchase' => 'A product in this purchase no longer exists.']);
    }
}
