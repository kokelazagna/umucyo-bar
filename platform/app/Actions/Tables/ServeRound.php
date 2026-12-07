<?php

namespace App\Actions\Tables;

use App\Enums\StockMovementType;
use App\Models\BarTable;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\AuditLogger;
use App\Services\Money;
use App\Services\StockLedger;
use App\Support\Sales\ReceiptNumbers;
use App\Support\Tables\Floor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * W14: confirm the draft round as SERVED (legacy serve_draft_round, :213-302),
 * the ONLY point where a table deducts stock, exactly once: the draft lines
 * change state in the same transaction, so a retry finds nothing to serve.
 *
 * Locks: session → draft lines → the open sale (the tab) → each product
 * (draft lines are read in product_id order, as legacy). Each line is billed
 * at its price snapshot with the frozen weighted-average cost of the moment
 * of serving. A receipt-number collision is retried up to 3 times.
 *
 * @return array{sale: Sale, served: int}
 */
class ServeRound
{
    public function __construct(
        private readonly StockLedger $stock,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(int $sessionId, int $userId): array
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn (): array => $this->serve($sessionId, $userId));
            } catch (UniqueConstraintViolationException $e) {
                if (preg_match("/for key '(receipt_no|uq_sales_receipt_org)'/", $e->getMessage()) !== 1) {
                    throw $e;
                }
                if ($attempt >= 3) {
                    throw ValidationException::withMessages(['session' => 'The serving round could not be saved. Please try again.']);
                }
            }
        }
    }

    /** @return array{sale: Sale, served: int} */
    private function serve(int $sessionId, int $userId): array
    {
        $session = Floor::lockOpenSession($sessionId);
        $tableCode = (string) BarTable::query()->whereKey($session->table_id)->value('code');

        $drafts = OrderItem::query()->select('order_items.*', 'o.id as round_id')
            ->join('orders as o', 'o.id', '=', 'order_items.order_id')
            ->where('o.table_session_id', $sessionId)->where('o.state', 'draft')->where('order_items.state', 'draft')
            ->orderBy('order_items.product_id')->orderBy('order_items.id')->lockForUpdate()->get();
        if ($drafts->isEmpty()) {
            throw ValidationException::withMessages(['session' => 'There are no unserved draft items to serve.']);
        }

        $sale = Floor::lockOpenSale($sessionId) ?? Sale::create([
            'receipt_no' => ReceiptNumbers::next(),
            'table_session_id' => $sessionId,
            'subtotal' => '0',
            'discount' => '0',
            'total_amount' => '0',
            'amount_paid' => '0',
            'credit_amount' => '0',
            'status' => 'open',
            'sold_by' => $userId,
        ]);

        $delta = '0';
        foreach ($drafts as $item) {
            $product = $this->stock->lock((int) $item->product_id);
            if ($product === null || $product->getRawOriginal('status') !== 'active') {
                throw ValidationException::withMessages(['session' => '"'.($product->name ?? 'Product').'" is no longer available. Remove it from the round.']);
            }
            $stock = (int) $product->quantity_in_stock;
            $base = (int) $item->base_quantity;
            if ($stock < $base) {
                throw ValidationException::withMessages(['session' => 'Not enough stock for "'.$product->name.'": '.$stock.' '
                    .$product->base_unit.'(s) available, '.$base.' requested.']);
            }
            $avg = (string) $product->getRawOriginal('avg_cost');
            $price = (string) $item->getRawOriginal('unit_price_snapshot');
            $lineTotal = Money::round(Money::mul((int) $item->quantity, $price), 2);
            $delta = Money::add($delta, $lineTotal);

            SaleItem::create([
                'sale_id' => $sale->id,
                'product_id' => $item->product_id,
                'unit_id' => $item->unit_id,
                'quantity' => (int) $item->quantity,
                'base_quantity' => $base,
                'unit_price' => $price,
                'unit_cost' => $avg,
                'subtotal' => $lineTotal,
                'cost_total' => Money::round(Money::mul($base, $avg), 2),
                'line_status' => 'active',
                'order_item_id' => $item->id,
            ]);
            $this->stock->move($product, StockMovementType::Sale, -$base, $avg, 'sale', $sale->id,
                'Served at table '.$tableCode.' (round #'.$item->round_id.')', $userId);
            OrderItem::query()->whereKey($item->id)->update(['state' => 'served', 'served_at' => DB::raw('NOW()'), 'served_by' => $userId]);
        }

        // Close the draft round; the next addition starts a new one.
        Order::query()->where('table_session_id', $sessionId)->where('state', 'draft')->update(['state' => 'served']);

        $delta = Money::round($delta, 2);
        $sale->refresh();
        Sale::query()->whereKey($sale->id)->update([
            'subtotal' => Money::round(Money::add((string) $sale->getRawOriginal('subtotal'), $delta), 2),
            'total_amount' => Money::round(Money::add((string) $sale->getRawOriginal('total_amount'), $delta), 2),
        ]);
        $this->audit->record('table_serve', $userId, 'sale', $sale->id,
            $sale->receipt_no.': served '.$drafts->count().' line(s) at table '.$tableCode);

        return ['sale' => $sale->refresh(), 'served' => $drafts->count()];
    }
}
