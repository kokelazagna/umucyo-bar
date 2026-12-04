<?php

namespace App\Actions\Inventory;

use App\Enums\StockMovementType;
use App\Models\ProductUnit;
use App\Models\StockAdjustment;
use App\Services\AuditLogger;
use App\Services\StockLedger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * W4: manual stock adjustment (legacy stock_service.php apply_stock_adjustment).
 *
 * Checks in the legacy order, one message at a time: type/direction, reason
 * (3–255), quantity (1–1 000 000); then in ONE transaction: the unit of the
 * product, the product row FOR UPDATE, base quantity = qty × factor, never
 * below zero, product stock, the stock_adjustments row, the movement
 * (type = adjustment type, ± base quantity, balance, unit cost = current
 * avg_cost, reference 'adjustment'/id) and the `stock_adjustment` audit.
 *
 * Deliberate difference (B5 report §3): stock_adjustments.direction records
 * the direction actually applied; legacy stores the posted field.
 */
class AdjustStock
{
    /** Fixed directions (legacy $fixedDirection); `correction` takes the posted one. */
    private const FIXED = ['damaged' => 'decrease', 'expired' => 'decrease', 'missing' => 'decrease', 'returned' => 'increase'];

    public function __construct(private readonly StockLedger $ledger, private readonly AuditLogger $audit) {}

    /**
     * @param  array{product_id: int, unit_id: int, quantity: string, type: string, direction: string, reason: string}  $d
     */
    public function __invoke(array $d, int $userId): StockAdjustment
    {
        $type = $d['type'];
        if ($type === 'correction') {
            if (! in_array($d['direction'], ['increase', 'decrease'], true)) {
                throw ValidationException::withMessages(['direction' => 'Choose whether the correction increases or decreases stock.']);
            }
            $direction = $d['direction'];
        } elseif (isset(self::FIXED[$type])) {
            $direction = self::FIXED[$type];
        } else {
            throw ValidationException::withMessages(['type' => 'Choose a valid adjustment type.']);
        }

        $reason = trim($d['reason']);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => 'A reason is required (3 to 255 characters).']);
        }
        $qty = (int) $d['quantity'];
        if ($qty < 1 || $qty > 1000000) {
            throw ValidationException::withMessages(['quantity' => 'Quantity must be a whole number of 1 or more.']);
        }

        return DB::transaction(function () use ($d, $type, $direction, $reason, $qty, $userId): StockAdjustment {
            // Legacy find_unit_of_product; here the product must also belong to the current organization.
            $unit = ProductUnit::query()
                ->select('product_units.*')
                ->join('products', 'products.id', '=', 'product_units.product_id')
                ->where('products.organization_id', TenantContext::current()->require())
                ->where('product_units.product_id', $d['product_id'])
                ->whereKey($d['unit_id'])
                ->first();
            if ($unit === null) {
                throw ValidationException::withMessages(['unit_id' => 'Choose a valid unit for this product.']);
            }
            $product = $this->ledger->lock($d['product_id'])
                ?? throw ValidationException::withMessages(['product_id' => 'Product not found.']);

            $baseQty = $qty * (int) $unit->conversion_factor;
            $stock = (int) $product->quantity_in_stock;
            if ($direction === 'decrease' && $baseQty > $stock) {
                throw ValidationException::withMessages(['quantity' => 'Cannot remove '.$baseQty.' '.$product->base_unit.'(s) of "'.$product->name
                    .'": only '.$stock.' in stock. Stock can never go below zero.']);
            }
            $cost = (string) $product->getRawOriginal('avg_cost'); // stock is valued at the current weighted average cost

            $adjustment = StockAdjustment::create([
                'product_id' => $product->getKey(),
                'adjustment_type' => $type,
                'direction' => $direction,
                'base_quantity' => $baseQty,
                'reason' => $reason,
                'adjusted_by' => $userId,
            ]);
            $change = $direction === 'increase' ? $baseQty : -$baseQty;
            $this->ledger->move($product, StockMovementType::from($type), $change, $cost, 'adjustment', $adjustment->id, $reason, $userId);

            $this->audit->record('stock_adjustment', $userId, 'product', (int) $product->getKey(),
                $product->name.': '.$type.' '.($direction === 'increase' ? '+' : '-').$baseQty.' '.$product->base_unit.'(s): '.$reason);

            return $adjustment;
        });
    }
}
