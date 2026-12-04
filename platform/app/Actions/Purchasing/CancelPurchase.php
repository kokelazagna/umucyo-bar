<?php

namespace App\Actions\Purchasing;

use App\Enums\StockMovementType;
use App\Models\Purchase;
use App\Services\AuditLogger;
use App\Services\CostingService;
use App\Services\StockLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * W7: cancel a purchase (legacy purchase_service.php cancel_purchase). The
 * record is kept (status cancelled), never deleted. ONE transaction: purchase
 * FOR UPDATE, not already cancelled; when it was confirmed, each line in
 * id DESC order: product FOR UPDATE, refuse when less stock remains than the
 * line added (some was sold), reverse the stock and the weighted-average
 * cost, a `purchase_cancel` movement; then status cancelled and the
 * `purchase_cancel` audit. Amounts already paid are not reversed (legacy).
 */
class CancelPurchase
{
    use LocksPurchase;

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly CostingService $costing,
        private readonly AuditLogger $audit,
    ) {}

    /** $reason: already checked (3–255 characters, CancelPurchaseRequest). */
    public function __invoke(int $purchaseId, string $reason, int $userId): Purchase
    {
        return DB::transaction(function () use ($purchaseId, $reason, $userId): Purchase {
            $purchase = $this->lockPurchase($purchaseId);
            if ($purchase->status->value === 'cancelled') {
                throw ValidationException::withMessages(['purchase' => 'This purchase is already cancelled.']);
            }

            if ($purchase->status->value === 'confirmed') {
                foreach ($this->items($purchase, 'desc') as $item) {
                    $product = $this->lockProduct($this->ledger, (int) $item->product_id);
                    $qty = (int) $product->quantity_in_stock;
                    $avg = (string) $product->getRawOriginal('avg_cost');
                    $remove = (int) $item->base_quantity;
                    $cost = (string) $item->getRawOriginal('cost_per_base_unit');

                    if ($qty < $remove) {
                        throw ValidationException::withMessages(['purchase' => 'Cannot cancel: only '.$qty.' of "'.$product->name
                            .'" remain in stock but this purchase added '.$remove.'. Some of it was already sold. Use a stock adjustment instead.']);
                    }
                    $this->ledger->move($product, StockMovementType::PurchaseCancel, -$remove, $cost, 'purchase', $purchase->id,
                        'Purchase '.$purchase->reference_no.' cancelled: '.$reason, $userId, [
                            'avg_cost' => $this->costing->reversalAverage($qty, $avg, $remove, $cost),
                        ]);
                }
            }

            Purchase::query()->whereKey($purchase->id)->update([
                'status' => 'cancelled', 'cancelled_by' => $userId, 'cancelled_at' => DB::raw('NOW()'), 'cancel_reason' => $reason,
            ]);
            $this->audit->record('purchase_cancel', $userId, 'purchase', $purchase->id, $reason);

            return $purchase->refresh();
        });
    }
}
