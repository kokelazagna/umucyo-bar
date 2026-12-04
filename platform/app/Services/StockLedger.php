<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockMovement;
use LogicException;

/**
 * The only writer of product stock (CLAUDE.md §9): stock is held in the base
 * unit, never goes below zero, and every change appends a stock_movements
 * row with the resulting balance (legacy insert_stock_movement /
 * insert_adjustment_movement, stock_model.php:94-119).
 *
 * Must run inside the caller's DB transaction, on a product locked with
 * lock(). Product reads are tenant-scoped (BelongsToOrganization), so a
 * product of another organization is never found.
 */
final class StockLedger
{
    /** SELECT … FOR UPDATE on one product of the current organization (legacy find_product_stock_row / lock_product_row). */
    public function lock(int $productId): ?Product
    {
        return Product::query()->whereKey($productId)->lockForUpdate()->first();
    }

    /**
     * Applies $change (base units, signed) to a locked product, writes the
     * extra product columns (avg_cost, purchase_price) in the same UPDATE,
     * appends the movement and returns the new balance.
     *
     * @param  array<string, string>  $productColumns
     */
    public function move(
        Product $product,
        StockMovementType $type,
        int $change,
        string $unitCost,
        string $referenceType,
        ?int $referenceId,
        string $reason,
        int $userId,
        array $productColumns = [],
    ): int {
        $balance = (int) $product->quantity_in_stock + $change;
        if ($balance < 0) {
            // The workflows check this first with their own legacy message; this is the last guard.
            throw new LogicException('Stock can never go below zero.');
        }

        Product::query()->whereKey($product->getKey())->update(['quantity_in_stock' => $balance, ...$productColumns]);

        StockMovement::create([
            'product_id' => $product->getKey(),
            'movement_type' => $type,
            'quantity_change' => $change,
            'balance_after' => $balance,
            'unit_cost' => $unitCost,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'reason' => $reason,
            'created_by' => $userId,
        ]);

        $product->forceFill(['quantity_in_stock' => $balance, ...$productColumns])->syncOriginal();

        return $balance;
    }
}
