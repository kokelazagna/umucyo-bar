<?php

namespace App\Actions\Tables;

use App\Enums\CashTransactionType;
use App\Models\BarTable;
use App\Models\Customer;
use App\Models\CustomerDebt;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\TableSession;
use App\Services\AuditLogger;
use App\Services\CashLedger;
use App\Services\Money;
use App\Support\Catalog\LegacyCodes;
use App\Support\Tables\Floor;
use App\Support\Tables\SettleInput;
use App\Support\Tables\TabKeys;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * W16: one settlement of a table tab (legacy settle_table_session, :370-562):
 * split and partial payments, the manager discount, credit for the remaining
 * balance (registered customer, credit-limit rules as POS). When the bill is
 * fully covered the sale is completed, the session closed and the table freed.
 *
 * ONE transaction; its first statement records the idempotency key (P-033).
 * Locks: session → sale → customer → the open cash session LAST, re-checked
 * (U3). A typed "Other" customer is created inside the transaction (U4).
 * P-035: T1 negative discount refused, T2 no overpayment, T3 a non-manager
 * keeps the stored discount.
 *
 * @return array{sale: Sale, total: string, paid: string, credit: string, outstanding: string, closed: bool}
 */
class SettleTab
{
    public const ACTION = 'table_settle_online';

    public const METHODS = ['cash', 'mobile_money', 'bank', 'card']; // B13 G5: card counted like bank;

    public const NO_CASH_SESSION = 'Open a cash session first: cash payments must be recorded in the till.';

    public function __construct(
        private readonly CashLedger $cash,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(SettleInput $in, int $sessionId, int $userId, bool $isManager): array
    {
        try {
            return DB::transaction(fn (): array => $this->settle($in, $sessionId, $userId, $isManager));
        } catch (UniqueConstraintViolationException $e) {
            throw $in->clientId !== null && TabKeys::isDuplicate($e) ? TabKeys::duplicate($in->clientId, self::ACTION, $in->request($sessionId)) : $e;
        }
    }

    private function settle(SettleInput $in, int $sessionId, int $userId, bool $isManager): array
    {
        // P-047: no key when the caller (offline sync) already claimed one in this transaction.
        $key = $in->clientId === null ? null : TabKeys::claim($in->clientId, self::ACTION, $in->request($sessionId), $userId);
        $customerId = $in->customerOther !== null ? $this->otherCustomer($in->customerOther, $userId) : $in->customerId;

        $session = Floor::lockOpenSession($sessionId);
        $tableCode = (string) BarTable::query()->whereKey($session->table_id)->value('code');
        $sale = Floor::lockOpenSale($sessionId)
            ?? throw ValidationException::withMessages(['session' => 'Nothing has been served on this table yet, so there is nothing to settle.']);
        if (Floor::activeLineCount($sale->id) === 0) {
            throw ValidationException::withMessages(['session' => 'This bill has no active served items. Void history is kept; open a new round to sell more.']);
        }
        $receipt = $sale->receipt_no;
        $subtotal = Money::round((string) $sale->getRawOriginal('subtotal'), 2);

        // ---- discount (manager authorises it; audited) ----
        $discountGiven = $in->discount !== null;
        $discount = Money::round($discountGiven ? $in->discount : (string) $sale->getRawOriginal('discount'), 2);
        if (Money::cmp($discount, '0') < 0) {
            throw ValidationException::withMessages(['discount' => 'Discount cannot be negative.']);
        }
        if (Money::cmp($discount, Money::add($subtotal, '0.009')) > 0) {
            throw ValidationException::withMessages(['discount' => 'Discount cannot be more than the subtotal.']);
        }
        $total = Money::round(Money::max(Money::round(Money::sub($subtotal, $discount), 2), '0'), 2);
        $alreadyPaid = Money::round((string) $sale->getRawOriginal('amount_paid'), 2);
        if (Money::cmp($alreadyPaid, Money::add($total, '0.009')) > 0) {
            throw ValidationException::withMessages(['discount' => 'The discount would make the total ('.CashLedger::rwf0($total)
                .' RWF) less than what was already paid ('.CashLedger::rwf0($alreadyPaid).' RWF). Use a smaller discount.']);
        }

        // ---- payments ----
        $payments = [];
        $paidNow = '0';
        $cashNeeded = '0';
        foreach ($in->payments as $n => $payment) {
            $lineNo = $n + 1;
            $amount = Money::round($payment['amount'], 2);
            $method = $payment['method'];
            if (Money::cmp($amount, '0') <= 0) {
                throw ValidationException::withMessages(['payments' => "Payment line {$lineNo}: amount must be greater than 0."]);
            }
            if (! in_array($method, self::METHODS, true)) {
                throw ValidationException::withMessages(['payments' => "Payment line {$lineNo}: choose a valid payment method."]);
            }
            if ($method !== 'cash' && $payment['reference'] === '') {
                throw ValidationException::withMessages(['payments' => "Payment line {$lineNo}: a transaction reference is required for {$method}."]);
            }
            $paidNow = Money::add($paidNow, $amount);
            if ($method === 'cash') {
                $cashNeeded = Money::add($cashNeeded, $amount);
            }
            $payments[] = ['method' => $method, 'amount' => $amount, 'reference' => $payment['reference']];
        }
        $paidNow = Money::round($paidNow, 2);
        $paidTotal = Money::round(Money::add($alreadyPaid, $paidNow), 2);
        if (Money::cmp($paidTotal, Money::add($total, '0.009')) > 0) {
            throw ValidationException::withMessages(['payments' => 'Payments ('.CashLedger::rwf0($paidTotal).' RWF) are more than the total ('
                .CashLedger::rwf0($total).' RWF).']);
        }

        // ---- credit for the remaining balance (only when a customer is chosen) ----
        $balance = Money::round(Money::sub(Money::sub($total, $alreadyPaid), $paidNow), 2);
        $credit = $customerId > 0 ? Money::round(Money::max($balance, '0'), 2) : '0.00';
        if (Money::cmp($credit, '0.01') < 0) {
            $credit = '0.00';
        }
        if (Money::cmp($paidNow, '0') <= 0 && Money::cmp($credit, '0') <= 0) {
            throw ValidationException::withMessages(['payments' => 'Record at least one payment, or choose a credit customer for the unpaid balance.']);
        }
        $customer = null;
        if ($customerId > 0) {
            $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->first();
            if ($customer === null || $customer->getRawOriginal('status') !== 'active') {
                throw ValidationException::withMessages(['customer_id' => 'The selected customer is not active.']);
            }
        }
        $override = $isManager && $in->overrideLimit;
        $overLimit = false;
        if (Money::cmp($credit, '0') > 0) {
            if ($customer === null) {
                throw ValidationException::withMessages(['customer_id' => 'Select an authorised credit customer to leave '.CashLedger::rwf0($credit)
                    .' RWF unpaid, or record payments that cover the bill.']);
            }
            $limit = (string) $customer->getRawOriginal('credit_limit');
            $current = (string) $customer->getRawOriginal('current_debt');
            if (Money::cmp($limit, '0') <= 0) {
                throw ValidationException::withMessages(['customer_id' => $customer->full_name.' is not authorized for credit (credit limit is 0).']);
            }
            $overLimit = Money::cmp(Money::round(Money::add($current, $credit), 2), Money::add($limit, '0.009')) > 0;
            if ($overLimit && ! $override) {
                throw ValidationException::withMessages(['customer_id' => 'Credit limit exceeded for '.$customer->full_name.': limit '
                    .CashLedger::rwf0($limit).' RWF, current debt '.CashLedger::rwf0($current).' RWF, this bill adds '.CashLedger::rwf0($credit).' RWF.'
                    .($isManager ? ' Tick "Authorize over limit" to allow it.' : ' Ask a manager to authorize it.')]);
            }
            if ($overLimit && ! $isManager) {
                throw ValidationException::withMessages(['override_limit' => 'Only a manager or the owner can authorize a bill over the credit limit.']);
            }
        }

        // ---- an open cash session for any cash payment; locked last (U3) ----
        $cashSession = null;
        if (Money::cmp($cashNeeded, '0') > 0) {
            if ($this->cash->openSession() === null) {
                throw ValidationException::withMessages(['cash_session' => self::NO_CASH_SESSION]);
            }
            $cashSession = $this->cash->lockOpenSession() ?? throw ValidationException::withMessages(['cash_session' => self::NO_CASH_SESSION]);
        }

        // ---- save the settlement ----
        foreach ($payments as $payment) {
            Payment::create([
                'sale_id' => $sale->id,
                'method' => $payment['method'],
                'amount' => $payment['amount'],
                'reference' => $payment['reference'] !== '' ? $payment['reference'] : null,
                'received_by' => $userId,
            ]);
            if ($payment['method'] === 'cash') {
                $this->cash->record($cashSession, CashTransactionType::Sale, $payment['amount'], 'sale', $sale->id,
                    'Table bill '.$receipt.' (table '.$tableCode.')', $userId);
            }
        }
        Sale::query()->whereKey($sale->id)->update([
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total_amount' => $total,
            'amount_paid' => $paidTotal,
            'credit_amount' => $credit,
            'discount_by' => $discountGiven && Money::cmp($discount, '0') > 0 ? $userId : $sale->discount_by,
        ]);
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
            if ($overLimit && $override) {
                $this->audit->record('credit_limit_override', $userId, 'sale', $sale->id, $receipt.' for '.$customer->full_name.' (table '.$tableCode.')');
            }
        }
        if ($discountGiven && Money::cmp($discount, '0') > 0) {
            $this->audit->record('discount', $userId, 'sale', $sale->id, $receipt.': '.CashLedger::rwf0($discount).' RWF off '
                .CashLedger::rwf0($subtotal).' (table '.$tableCode.')');
        }

        $outstanding = Money::round(Money::sub(Money::sub($total, $paidTotal), $credit), 2);
        $closed = Money::cmp($outstanding, '0.009') <= 0;
        if ($closed) {
            // Never strand an unserved draft round on a closed table.
            $drafts = Floor::draftLineCount($sessionId);
            if ($drafts > 0) {
                throw ValidationException::withMessages(['session' => 'The table still has '.$drafts
                    .' unserved draft item(s). Serve them (they are not billed) or remove them before closing the bill.']);
            }
            Sale::query()->whereKey($sale->id)->update(['status' => 'completed', 'cash_session_id' => $cashSession?->id]);
            TableSession::query()->whereKey($sessionId)->update(['status' => 'closed', 'closed_at' => DB::raw('NOW()'), 'closed_by' => $userId]);
            Order::query()->where('table_session_id', $sessionId)->where('state', 'draft')->update(['state' => 'closed']);
            Floor::setTableStatus((int) $session->table_id, 'available');
            $this->audit->record('table_settle', $userId, 'sale', $sale->id, $receipt.' settled for table '.$tableCode.': total '
                .CashLedger::rwf0($total).' RWF, paid '.CashLedger::rwf0($paidTotal).' RWF, credit '.CashLedger::rwf0($credit).' RWF');
        } else {
            $this->audit->record('table_partial_payment', $userId, 'sale', $sale->id, $receipt.': received '.CashLedger::rwf0($paidNow)
                .' RWF, outstanding '.CashLedger::rwf0($outstanding).' RWF (table '.$tableCode.')');
        }
        if ($key !== null) {
            TabKeys::finish($key, $closed ? 'Tab settled: '.$receipt : 'Payment recorded on '.$receipt, 'sale', $sale->id);
        }

        return ['sale' => $sale->refresh(), 'total' => $total, 'paid' => $paidTotal, 'credit' => $credit, 'outstanding' => $outstanding, 'closed' => $closed];
    }

    /** Legacy customer_service.php resolve_or_create_customer (inside the transaction: U4). */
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
}
