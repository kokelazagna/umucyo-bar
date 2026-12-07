<?php

namespace App\Actions\Tables;

use App\Models\BarTable;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\TableSession;
use App\Services\AuditLogger;
use App\Services\CashLedger;
use App\Services\Money;
use App\Support\Tables\Floor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * W17: merge the SOURCE tab into the TARGET tab (manager; legacy
 * merge_table_sessions, :624-689). Orders follow the target; when both have
 * an open bill, the lines and payments move and the source sale is marked
 * cancelled "Merged into receipt …" (never deleted). The source session is
 * closed and its table freed.
 *
 * U2: both sessions, then both open sales, are locked in ascending session id
 * order, so A→B and B→A at the same time cannot deadlock.
 * P-035 T7: the merged bill keeps both discounts.
 */
class MergeTabs
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{target: TableSession, receipt: ?string} */
    public function __invoke(int $sourceId, int $targetId, string $reason, int $userId): array
    {
        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['reason' => 'A reason of at least 3 characters is required to merge tables.']);
        }

        return DB::transaction(function () use ($sourceId, $targetId, $reason, $userId): array {
            $ids = array_values(array_unique([$sourceId, $targetId]));
            sort($ids);
            $locked = [];
            foreach ($ids as $id) {
                $locked[$id] = Floor::lockSession($id);
            }
            $source = $locked[$sourceId] ?? null;
            $target = $locked[$targetId] ?? null;
            if ($source === null || $source->getRawOriginal('status') !== 'open') {
                throw ValidationException::withMessages(['source_session_id' => 'The source table has no open session.']);
            }
            if ($target === null || $target->getRawOriginal('status') !== 'open') {
                throw ValidationException::withMessages(['session' => 'The target table has no open session.']);
            }
            if ($source->id === $target->id) {
                throw ValidationException::withMessages(['source_session_id' => 'Choose two different tables.']);
            }
            $sales = [];
            foreach ($ids as $id) {
                $sales[$id] = Floor::lockOpenSale($id);
            }
            $sourceSale = $sales[$sourceId];
            $targetSale = $sales[$targetId];
            $sourceCode = (string) BarTable::query()->whereKey($source->table_id)->value('code');
            $targetCode = (string) BarTable::query()->whereKey($target->table_id)->value('code');

            // 1. Orders (draft + history) follow the target session.
            Order::query()->where('table_session_id', $source->id)->update(['table_session_id' => $target->id]);

            $keptReceipt = null;
            $carriedOver = '';
            if ($sourceSale !== null && $targetSale === null) {
                Sale::query()->whereKey($sourceSale->id)->update(['table_session_id' => $target->id]);
                $keptReceipt = $sourceSale->receipt_no;
            } elseif ($sourceSale !== null && $targetSale !== null) {
                SaleItem::query()->where('sale_id', $sourceSale->id)->update(['sale_id' => $targetSale->id]);
                Payment::query()->where('sale_id', $sourceSale->id)->update(['sale_id' => $targetSale->id]);
                $subtotal = Floor::activeSubtotal($targetSale->id);
                $sourceDiscount = Money::round((string) $sourceSale->getRawOriginal('discount'), 2);
                $discount = Money::round(Money::add((string) $targetSale->getRawOriginal('discount'), $sourceDiscount), 2);
                Sale::query()->whereKey($targetSale->id)->update([
                    'subtotal' => $subtotal,
                    'total_amount' => Money::round(Money::sub($subtotal, $discount), 2),
                    'amount_paid' => Floor::paymentsTotal($targetSale->id),
                    'discount' => $discount,
                    'discount_by' => $targetSale->discount_by ?? $sourceSale->discount_by,
                ]);
                Sale::query()->whereKey($sourceSale->id)->update(['status' => 'cancelled', 'cancelled_by' => $userId,
                    'cancelled_at' => DB::raw('NOW()'), 'cancel_reason' => mb_substr('Merged into receipt '.$targetSale->receipt_no.': '.$reason, 0, 255)]);
                $keptReceipt = $targetSale->receipt_no;
                if (Money::cmp($sourceDiscount, '0') > 0) {
                    $carriedOver = ' (discount of '.CashLedger::rwf0($sourceDiscount).' RWF carried over)';
                }
            }

            TableSession::query()->whereKey($source->id)->update(['status' => 'closed', 'closed_at' => DB::raw('NOW()'), 'closed_by' => $userId,
                'notes' => mb_substr('Merged into session #'.$target->id.' ('.$targetCode.'): '.$reason, 0, 255)]);
            Floor::setTableStatus((int) $source->table_id, 'available');
            $this->audit->record('table_merge', $userId, 'table_session', $target->id,
                'Session #'.$source->id.' (table '.$sourceCode.') merged into session #'.$target->id.' (table '.$targetCode.'): '.$reason.$carriedOver);

            return ['target' => $target->refresh(), 'receipt' => $keptReceipt];
        });
    }
}
