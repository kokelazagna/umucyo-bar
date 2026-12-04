<?php

namespace App\Actions\Purchasing;

use App\Enums\StockMovementType;
use App\Models\Purchase;
use App\Services\AuditLogger;
use App\Services\CostingService;
use App\Services\Money;
use App\Services\StockLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * W6: the goods arrived (legacy purchase_service.php confirm_purchase). The
 * ONLY place where a purchase increases stock. ONE transaction: purchase
 * FOR UPDATE, must be pending; for each line in id ASC order: product FOR
 * UPDATE, new stock, weighted-average cost (CostingService, 4 decimals),
 * purchase_price = cost per base unit (2 decimals), a `purchase` movement;
 * then status confirmed and the `purchase_confirm` audit.
 */
class ConfirmPurchase
{
    use LocksPurchase;

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly CostingService $costing,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(int $purchaseId, int $userId): Purchase
    {
        return DB::transaction(function () use ($purchaseId, $userId): Purchase {
            $purchase = $this->lockPurchase($purchaseId);
            if ($purchase->status->value !== 'pending') {
                throw ValidationException::withMessages(['purchase' => 'Only pending purchases can be confirmed.']);
            }

            foreach ($this->items($purchase, 'asc') as $item) {
                $product = $this->lockProduct($this->ledger, (int) $item->product_id);
                $oldQty = (int) $product->quantity_in_stock;
                $oldAvg = (string) $product->getRawOriginal('avg_cost');
                $addQty = (int) $item->base_quantity;
                $cost = (string) $item->getRawOriginal('cost_per_base_unit');

                $this->ledger->move($product, StockMovementType::Purchase, $addQty, $cost, 'purchase', $purchase->id,
                    'Purchase '.$purchase->reference_no.' received', $userId, [
                        'avg_cost' => $this->costing->receiptAverage($oldQty, $oldAvg, $addQty, $cost),
                        'purchase_price' => Money::round($cost, 2),
                    ]);
            }

            Purchase::query()->whereKey($purchase->id)->update([
                'status' => 'confirmed', 'confirmed_by' => $userId, 'confirmed_at' => DB::raw('NOW()'),
            ]);
            $this->audit->record('purchase_confirm', $userId, 'purchase', $purchase->id);

            return $purchase->refresh();
        });
    }
}
