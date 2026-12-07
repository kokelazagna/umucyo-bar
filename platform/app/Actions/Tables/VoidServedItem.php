<?php

namespace App\Actions\Tables;

use App\Enums\StockMovementType;
use App\Models\OrderItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\AuditLogger;
use App\Services\CashLedger;
use App\Services\Money;
use App\Services\StockLedger;
use App\Support\Tables\Floor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * W15: void a served line of an OPEN bill (manager; legacy void_served_item,
 * :308-356). An audited compensating event: the line stays as 'void', the
 * stock comes back at the frozen cost, the tab totals are recomputed.
 * P-035 T4: a void that would make the total lower than what the bill has
 * already received is refused.
 */
class VoidServedItem
{
    public function __construct(
        private readonly StockLedger $stock,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(int $sessionId, int $saleItemId, string $reason, int $userId): Sale
    {
        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['reason' => 'A reason of at least 3 characters is required to void a served item.']);
        }

        return DB::transaction(function () use ($sessionId, $saleItemId, $reason, $userId): Sale {
            Floor::lockSession($sessionId); // U2: one lock order with serve/settle/merge
            $sale = Floor::lockOpenSale($sessionId)
                ?? throw ValidationException::withMessages(['session' => 'This table has no open bill to void from.']);
            $line = SaleItem::query()->whereKey($saleItemId)->where('sale_id', $sale->id)->lockForUpdate()->first();
            if ($line === null || $line->getRawOriginal('line_status') !== 'active') {
                throw ValidationException::withMessages(['sale_item_id' => 'This line is not an active served item.']);
            }

            $subtotalAfter = Money::round(Money::sub(Floor::activeSubtotal($sale->id), (string) $line->getRawOriginal('subtotal')), 2);
            $totalAfter = Money::round(Money::sub($subtotalAfter, (string) $sale->getRawOriginal('discount')), 2);
            $paid = Money::round((string) $sale->getRawOriginal('amount_paid'), 2);
            if (Money::cmp($paid, Money::add($totalAfter, '0.009')) > 0) {
                throw ValidationException::withMessages(['sale_item_id' => 'Voiding this line would make the bill total ('
                    .CashLedger::rwf0($totalAfter).' RWF) lower than what was already paid ('.CashLedger::rwf0($paid).' RWF).']);
            }

            SaleItem::query()->whereKey($line->id)->update(['line_status' => 'void']);
            if ($line->order_item_id !== null) {
                OrderItem::query()->whereKey($line->order_item_id)->update(['state' => 'void']);
            }
            $product = $this->stock->lock((int) $line->product_id)
                ?? throw ValidationException::withMessages(['sale_item_id' => 'The product of this line no longer exists.']);
            $this->stock->move($product, StockMovementType::SaleCancel, (int) $line->base_quantity, (string) $line->getRawOriginal('unit_cost'),
                'sale', $sale->id, 'Void served item ('.$line->quantity.' x) from bill '.$sale->receipt_no.': '.$reason, $userId);

            $subtotal = Floor::activeSubtotal($sale->id);
            Sale::query()->whereKey($sale->id)->update([
                'subtotal' => $subtotal,
                'total_amount' => Money::round(Money::sub($subtotal, (string) $sale->getRawOriginal('discount')), 2),
            ]);
            $this->audit->record('table_item_void', $userId, 'sale', $sale->id,
                $sale->receipt_no.': voided line #'.$line->id.' ('.(int) $line->quantity.' x): '.$reason);

            return $sale->refresh();
        });
    }
}
