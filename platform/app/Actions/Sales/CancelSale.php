<?php

namespace App\Actions\Sales;

use App\Enums\CashTransactionType;
use App\Enums\StockMovementType;
use App\Models\BarTable;
use App\Models\Customer;
use App\Models\CustomerDebt;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\TableSession;
use App\Services\AuditLogger;
use App\Services\CashLedger;
use App\Services\Money;
use App\Services\StockLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * W11: cancel a completed sale (legacy sale_service.php `cancel_sale`,
 * :214-294). Sales are never deleted: the debt is reversed, the cash part is
 * refunded and the stock comes back with `sale_cancel` movements at the
 * FROZEN unit_cost (avg_cost is not touched).
 *
 * ONE transaction. Locks: the sale FIRST (S2: no double cancel, legacy F4),
 * its debt, the customer, the products (ascending id; movements in line
 * order), the table session, then the open cash session LAST (S4). The
 * checks keep the legacy order and wording. Refund: no "enough cash" check,
 * into the current open session (P-029). A cancelled table bill reopens its
 * closed table session and sets the table occupied (P-030).
 */
class CancelSale
{
    public function __construct(
        private readonly StockLedger $stock,
        private readonly CashLedger $cash,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(int $saleId, string $reason, int $userId): Sale
    {
        return DB::transaction(function () use ($saleId, $reason, $userId): Sale {
            $sale = Sale::query()->whereKey($saleId)->lockForUpdate()->first()
                ?? throw new NotFoundHttpException('Sale not found.');
            $status = $sale->getRawOriginal('status');
            if ($status === 'open') {
                throw ValidationException::withMessages(['sale' => 'This is still an OPEN table bill. Void the served items (with a reason) or close the table session instead of cancelling.']);
            }
            if ($status !== 'completed') {
                throw ValidationException::withMessages(['sale' => 'This sale is already cancelled.']);
            }
            $receipt = $sale->receipt_no;

            // Credit part: only possible when nothing was repaid yet (:230-244)
            $debt = CustomerDebt::query()->where('sale_id', $sale->id)->lockForUpdate()->first();
            if ($debt !== null) {
                if (Money::cmp((string) $debt->getRawOriginal('paid_amount'), '0') > 0) {
                    throw ValidationException::withMessages(['sale' => 'This credit sale already has debt repayments, so it cannot be cancelled.']);
                }
                $customer = Customer::query()->whereKey($debt->customer_id)->lockForUpdate()->first();
                if ($customer !== null) {
                    $customer->update(['current_debt' => Money::round(Money::max('0', Money::round(Money::sub(
                        (string) $customer->getRawOriginal('current_debt'), (string) $debt->getRawOriginal('original_amount')), 2)), 2)]);
                }
                $debt->update(['status' => 'cancelled', 'balance' => '0']);
            }

            // Cash refund needs an open session (:246-255); written after the stock, with the session locked last.
            $cashPaid = '0';
            foreach (Payment::query()->where('sale_id', $sale->id)->where('method', 'cash')->pluck('amount') as $amount) {
                $cashPaid = Money::add($cashPaid, (string) $amount);
            }
            $cashPaid = Money::round($cashPaid, 2);
            $refund = Money::cmp($cashPaid, '0') > 0;
            if ($refund && $this->cash->openSession() === null) {
                throw ValidationException::withMessages(['cash_session' => 'Open a cash session first: this sale was paid with cash, which must be refunded from the till.']);
            }

            // Stock back at the frozen cost, ACTIVE lines only (:257-271)
            $items = SaleItem::query()->where('sale_id', $sale->id)->where('line_status', 'active')->orderBy('id')->get();
            $products = Product::query()->whereKey($items->pluck('product_id')->unique()->all())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($items as $item) {
                $product = $products->get($item->product_id) ?? throw ValidationException::withMessages(['sale' => 'A product of this sale no longer exists.']);
                $this->stock->move($product, StockMovementType::SaleCancel, (int) $item->base_quantity, (string) $item->getRawOriginal('unit_cost'),
                    'sale', $sale->id, 'Sale '.$receipt.' cancelled: '.$reason, $userId);
            }

            Sale::query()->whereKey($sale->id)->update(['status' => 'cancelled', 'cancelled_by' => $userId,
                'cancelled_at' => DB::raw('NOW()'), 'cancel_reason' => $reason]);

            // A cancelled table bill reopens its table session (:275-286)
            if ($sale->table_session_id !== null) {
                $tableSession = TableSession::query()->whereKey($sale->table_session_id)->lockForUpdate()->first();
                if ($tableSession !== null && $tableSession->getRawOriginal('status') === 'closed') {
                    TableSession::query()->whereKey($tableSession->id)->update(['status' => 'open', 'closed_at' => null, 'closed_by' => null,
                        'notes' => 'Reopened after bill cancellation']);
                    BarTable::query()->whereKey($tableSession->table_id)
                        ->whereExists(fn ($q) => $q->selectRaw('1')->from('bar_areas as a')->whereColumn('a.id', 'bar_tables.area_id')
                            ->where('a.organization_id', $sale->organization_id))
                        ->update(['status' => 'occupied']);
                    $this->audit->record('table_session_reopen', $userId, 'table_session', $tableSession->id, 'Reopened after cancelling bill '.$receipt);
                }
            }

            if ($refund) {
                $session = $this->cash->lockOpenSession()
                    ?? throw ValidationException::withMessages(['cash_session' => 'Open a cash session first: this sale was paid with cash, which must be refunded from the till.']);
                $this->cash->record($session, CashTransactionType::Refund, $cashPaid, 'sale', $sale->id, 'Refund for cancelled sale '.$receipt, $userId);
            }

            $this->audit->record('sale_cancel', $userId, 'sale', $sale->id, $receipt.': '.$reason);

            return $sale->refresh() ?? throw new LogicException('Sale disappeared.');
        });
    }
}
