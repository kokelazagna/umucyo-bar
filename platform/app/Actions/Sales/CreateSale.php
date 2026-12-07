<?php

namespace App\Actions\Sales;

use App\Enums\CashTransactionType;
use App\Enums\StockMovementType;
use App\Enums\SyncStatus;
use App\Models\Customer;
use App\Models\CustomerDebt;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SyncLog;
use App\Services\AuditLogger;
use App\Services\CashLedger;
use App\Services\Money;
use App\Services\StockLedger;
use App\Support\Catalog\LegacyCodes;
use App\Support\Sales\CheckoutInput;
use App\Support\Sales\ReceiptNumbers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * W9/W10: a POS sale (legacy sale_service.php `create_sale`, :22-210).
 *
 * ONE transaction. Its first statement records the idempotency key in
 * sync_log (P-027): the global UNIQUE key uq_sync_client makes a duplicate
 * (also a concurrent one) fail there, and a failed checkout rolls the key
 * back so it can be retried. Every check keeps the legacy order and wording.
 *
 * Locks: the distinct products in ascending id (S3; the lines are still
 * checked in cart order with a running stock per product), the customer, then
 * the open cash session LAST and re-checked (S4). Writes: the sale, its lines
 * and `sale` stock movements (StockLedger, frozen unit_cost = avg_cost), the
 * payments, cash payments as `sale`/in (CashLedger), the credit debt and
 * customers.current_debt, audit `credit_limit_override`, `discount`,
 * `sale_create`. A typed "Other" customer is created inside the transaction
 * (S6). A receipt-number collision is retried up to 3 times (S5).
 */
class CreateSale
{
    public const METHODS = ['cash', 'mobile_money', 'bank', 'card']; // B13 G5: card counted like bank;

    public const DUPLICATE = 'This sale form is out of date or was already submitted. Check Sales History, then reload the POS page.';

    public const KEY_REUSED = 'This checkout key was already used for a different sale.';

    public const NOT_SAVED = 'The sale could not be saved. Please try again.';

    public const NO_SESSION = 'No cash session is open. Open one in Cash Management first.';

    public function __construct(
        private readonly StockLedger $stock,
        private readonly CashLedger $cash,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(CheckoutInput $in, int $userId, bool $isManager): Sale
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn (): Sale => $this->sell($in, $userId, $isManager));
            } catch (UniqueConstraintViolationException $e) {
                if ($in->clientId !== null && str_contains($e->getMessage(), "for key 'uq_sync_client'")) {
                    throw $this->duplicate($in);
                }
                if (preg_match("/for key '(receipt_no|uq_sales_receipt_org)'/", $e->getMessage()) !== 1) {
                    throw $e;
                }
                if ($attempt >= 3) {
                    throw ValidationException::withMessages(['sale' => self::NOT_SAVED]);
                }
            }
        }
    }

    private function sell(CheckoutInput $in, int $userId, bool $isManager): Sale
    {
        // P-047: no key when the caller (offline sync) already claimed one in this transaction.
        $key = $in->clientId === null ? null : SyncLog::create([
            'client_id' => $in->clientId,
            'user_id' => $userId,
            'action_type' => 'pos_checkout',
            'payload' => json_encode(['hash' => $in->hash(), 'request' => $in->request()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'status' => SyncStatus::Accepted,
        ]);

        // ---- legacy checks before the transaction (:24-56), same order ----
        if ($this->cash->openSession() === null) {
            throw ValidationException::withMessages(['cash_session' => self::NO_SESSION]);
        }
        if ($in->items === []) {
            throw ValidationException::withMessages(['items' => 'The cart is empty.']);
        }
        $discount = Money::round($in->discount, 2);
        if (Money::cmp($discount, '0') < 0) {
            throw ValidationException::withMessages(['discount' => 'Discount cannot be negative.']);
        }
        if (Money::cmp($discount, '0') > 0 && ! $isManager) {
            throw ValidationException::withMessages(['discount' => 'Only a manager or the owner can give a discount.']);
        }
        $payments = [];
        foreach ($in->payments as $payment) {
            if (! in_array($payment['method'], self::METHODS, true)) {
                throw ValidationException::withMessages(['payments' => 'Invalid payment method.']);
            }
            $amount = Money::round($payment['amount'], 2);
            if (Money::cmp($amount, '0') > 0) {
                $payments[] = ['method' => $payment['method'], 'amount' => $amount, 'reference' => $payment['reference']];
            }
        }

        // ---- 1. lines: lock the products (ascending id), check in cart order (:62-104) ----
        $products = Product::query()->whereKey(array_unique(array_column($in->items, 'product_id')))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $running = [];
        $lines = [];
        $subtotal = '0';
        foreach ($in->items as $n => $item) {
            $lineNo = $n + 1;
            $qty = $item['quantity'];
            if ($qty < 1 || $qty > 100000) {
                throw ValidationException::withMessages(["items.{$n}.quantity" => "Line {$lineNo}: quantity must be a whole number from 1 to 100000."]);
            }
            $unit = ProductUnit::query()->whereKey($item['unit_id'])->where('product_id', $item['product_id'])->first();
            if ($unit === null) {
                throw ValidationException::withMessages(["items.{$n}.unit_id" => "Line {$lineNo}: invalid unit for this product."]);
            }
            /** @var Product|null $product */
            $product = $products->get($item['product_id']);
            if ($product === null || $product->getRawOriginal('status') !== 'active') {
                throw ValidationException::withMessages(["items.{$n}.product_id" => "Line {$lineNo}: this product is not available for sale."]);
            }
            $base = $qty * (int) $unit->conversion_factor;
            $stock = $running[$product->id] ?? (int) $product->quantity_in_stock;
            if ($stock < $base) {
                throw ValidationException::withMessages(["items.{$n}.quantity" => 'Not enough stock for "'.$product->name.'": '.$stock.' '
                    .$product->base_unit.'(s) available, '.$base.' requested.']);
            }
            $price = (string) $unit->getRawOriginal('selling_price');
            if (Money::cmp($price, '0') <= 0) {
                throw ValidationException::withMessages(["items.{$n}.unit_id" => '"'.$product->name.'" has no selling price for '.$unit->unit_name.'.']);
            }
            $running[$product->id] = $stock - $base;
            $avg = (string) $product->getRawOriginal('avg_cost');
            $lineTotal = Money::round(Money::mul($qty, $price), 2);
            $subtotal = Money::add($subtotal, $lineTotal);
            $lines[] = ['product' => $product, 'unit_id' => (int) $unit->id, 'quantity' => $qty, 'base' => $base, 'unit_price' => $price,
                'unit_cost' => $avg, 'subtotal' => $lineTotal, 'cost_total' => Money::round(Money::mul($base, $avg), 2)];
        }

        // ---- 2. totals, payments, credit (:106-157) ----
        $subtotal = Money::round($subtotal, 2);
        if (Money::cmp($discount, Money::add($subtotal, '0.009')) > 0) {
            throw ValidationException::withMessages(['discount' => 'Discount cannot be more than the subtotal.']);
        }
        $total = Money::round(Money::sub($subtotal, $discount), 2);
        if (Money::cmp($total, '0') <= 0) {
            throw ValidationException::withMessages(['discount' => 'The sale total must be greater than 0.']);
        }
        $paid = '0';
        foreach ($payments as $payment) {
            $paid = Money::add($paid, $payment['amount']);
        }
        $paid = Money::round($paid, 2);
        if (Money::cmp($paid, Money::add($total, '0.009')) > 0) {
            throw ValidationException::withMessages(['payments' => 'Payments ('.CashLedger::rwf0($paid).' RWF) are more than the total ('
                .CashLedger::rwf0($total).' RWF).']);
        }
        $credit = Money::round(Money::max(Money::sub($total, $paid), '0'), 2);
        if (Money::cmp($credit, '0.01') < 0) {
            $credit = '0.00';
        }

        $customer = null;
        $customerId = $in->customerOther !== null ? $this->otherCustomer($in->customerOther, $userId) : $in->customerId;
        if ($customerId > 0) {
            $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->first();
            if ($customer === null || $customer->getRawOriginal('status') !== 'active') {
                throw ValidationException::withMessages(['customer_id' => 'The selected customer is not active.']);
            }
        }
        $overLimit = false;
        if (Money::cmp($credit, '0') > 0) {
            if ($customer === null) {
                throw ValidationException::withMessages(['customer_id' => 'Select a customer to sell on credit, or record payments that cover the total.']);
            }
            $limit = (string) $customer->getRawOriginal('credit_limit');
            $current = (string) $customer->getRawOriginal('current_debt');
            if (Money::cmp($limit, '0') <= 0) {
                throw ValidationException::withMessages(['customer_id' => $customer->full_name.' is not authorized for credit (credit limit is 0).']);
            }
            $overLimit = Money::cmp(Money::round(Money::add($current, $credit), 2), Money::add($limit, '0.009')) > 0;
            if ($overLimit && ! $in->overrideLimit) {
                throw ValidationException::withMessages(['customer_id' => 'Credit limit exceeded for '.$customer->full_name.': limit '
                    .CashLedger::rwf0($limit).' RWF, current debt '.CashLedger::rwf0($current).' RWF, this sale adds '.CashLedger::rwf0($credit).' RWF.'
                    .($isManager ? ' Tick "Authorize over limit" to allow it.' : ' Ask a manager to authorize it.')]);
            }
            if ($overLimit && ! $isManager) {
                throw ValidationException::withMessages(['override_limit' => 'Only a manager or the owner can authorize a sale over the credit limit.']);
            }
        }

        // The session is locked last (S4): it may have been closed since the first check.
        $session = $this->cash->lockOpenSession()
            ?? throw ValidationException::withMessages(['cash_session' => self::NO_SESSION]);

        // ---- 3. save (:159-198) ----
        $receipt = ReceiptNumbers::next();
        $sale = Sale::create([
            'receipt_no' => $receipt,
            'customer_id' => $customer?->id,
            'cash_session_id' => $session->id,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total_amount' => $total,
            'amount_paid' => $paid,
            'credit_amount' => $credit,
            'status' => 'completed',
            'sold_by' => $userId,
            'discount_by' => Money::cmp($discount, '0') > 0 ? $userId : null,
        ]);
        foreach ($lines as $line) {
            SaleItem::create([
                'sale_id' => $sale->id,
                'product_id' => $line['product']->id,
                'unit_id' => $line['unit_id'],
                'quantity' => $line['quantity'],
                'base_quantity' => $line['base'],
                'unit_price' => $line['unit_price'],
                'unit_cost' => $line['unit_cost'],
                'subtotal' => $line['subtotal'],
                'cost_total' => $line['cost_total'],
            ]);
            $this->stock->move($line['product'], StockMovementType::Sale, -$line['base'], $line['unit_cost'], 'sale', $sale->id, 'Sale '.$receipt, $userId);
        }
        foreach ($payments as $payment) {
            Payment::create([
                'sale_id' => $sale->id,
                'method' => $payment['method'],
                'amount' => $payment['amount'],
                'reference' => $payment['reference'] !== '' ? $payment['reference'] : null,
                'received_by' => $userId,
            ]);
            if ($payment['method'] === 'cash') {
                $this->cash->record($session, CashTransactionType::Sale, $payment['amount'], 'sale', $sale->id, 'Sale '.$receipt, $userId);
            }
        }
        if (Money::cmp($credit, '0') > 0) {
            CustomerDebt::create([
                'customer_id' => $customer->id,
                'sale_id' => $sale->id,
                'original_amount' => $credit,
                'paid_amount' => '0',
                'balance' => $credit,
                'status' => 'open',
            ]);
            $customer->update(['current_debt' => Money::round(Money::add((string) $customer->getRawOriginal('current_debt'), $credit), 2)]);
            if ($overLimit && $in->overrideLimit) {
                $this->audit->record('credit_limit_override', $userId, 'sale', $sale->id, $receipt.' for '.$customer->full_name);
            }
        }
        if (Money::cmp($discount, '0') > 0) {
            $this->audit->record('discount', $userId, 'sale', $sale->id, $receipt.': '.CashLedger::rwf0($discount).' RWF off '.CashLedger::rwf0($subtotal));
        }
        $this->audit->record('sale_create', $userId, 'sale', $sale->id, $receipt.' total '.CashLedger::rwf0($total).' RWF');

        $key?->update(['message' => 'Sale '.$receipt, 'result_ref_type' => 'sale', 'result_ref_id' => $sale->id]);

        return $sale;
    }

    /** Legacy customer_service.php resolve_or_create_customer (inside the sale transaction: S6). */
    private function otherCustomer(string $name, int $userId): int
    {
        $found = Customer::query()->whereRaw('LOWER(full_name) = ?', [mb_strtolower($name)])->value('id');
        if ($found !== null) {
            return (int) $found;
        }
        $customer = Customer::create(['full_name' => $name, 'phone' => null, 'address' => null, 'credit_limit' => '0', 'status' => 'active',
            'customer_code' => LegacyCodes::nextCustomerCode()]);
        $this->audit->record('customer_create', $userId, 'customer', $customer->id, $name.' (added from the bill form)');

        return (int) $customer->id;
    }

    /** P-027: 409; the original sale only for the same organization and the same request. */
    private function duplicate(CheckoutInput $in): HttpResponseException
    {
        $row = SyncLog::query()->where('client_id', $in->clientId)->first();
        if ($row === null) {
            return new HttpResponseException(response()->json(['message' => self::DUPLICATE], 409));
        }
        $payload = json_decode((string) $row->getRawOriginal('payload'), true);
        if (($payload['hash'] ?? null) !== $in->hash() || $row->getRawOriginal('action_type') !== 'pos_checkout') {
            return new HttpResponseException(response()->json(['message' => self::KEY_REUSED], 409));
        }
        $sale = Sale::query()->whereKey((int) $row->result_ref_id)->first(['id', 'receipt_no']);

        return new HttpResponseException(response()->json(['message' => self::DUPLICATE,
            'sale_id' => $sale?->id, 'receipt_no' => $sale?->receipt_no], 409));
    }
}
