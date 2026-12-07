<?php

namespace App\Actions\Debts;

use App\Enums\CashTransactionType;
use App\Models\Customer;
use App\Models\CustomerDebt;
use App\Models\DebtPayment;
use App\Services\AuditLogger;
use App\Services\CashLedger;
use App\Services\Money;
use App\Support\Debts\DebtAllocator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * W21: a customer repays credit (legacy debt_service.php pay_customer_debt).
 *
 * ONE transaction, locks in the B6 order (proposal §14): the customer FOR
 * UPDATE, the open/partial debts FOR UPDATE by id, then the open cash session
 * (legacy reads the session before the transaction without a lock, P-023 M3).
 * The checks keep the legacy order and wording: amount > 0, method, cash
 * needs a session, something owed, no overpayment. Then oldest-first
 * allocation (DebtAllocator), ONE debt_payments row (customer_debt_id NULL,
 * cash_session_id = the open session for ANY method, P-024),
 * customers.current_debt = max(0, current − amount), cash →
 * `debt_payment`/in "Debt payment from {name}", audit `debt_payment`.
 */
class PayCustomerDebt
{
    public const METHODS = ['cash', 'mobile_money', 'bank', 'card']; // B13 G5: card counted like bank;

    public function __construct(private readonly CashLedger $ledger, private readonly AuditLogger $audit) {}

    /** @return array{payment: DebtPayment, remaining: string} */
    public function __invoke(int $customerId, string $amount, string $method, string $reference, string $notes, int $userId): array
    {
        $amount = Money::round($amount, 2);
        if (Money::cmp($amount, '0') <= 0) {
            throw ValidationException::withMessages(['amount' => 'Payment amount must be greater than 0.']);
        }
        if (! in_array($method, self::METHODS, true)) {
            throw ValidationException::withMessages(['payment_method' => 'Choose a payment method.']);
        }

        return DB::transaction(function () use ($customerId, $amount, $method, $reference, $notes, $userId): array {
            $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->first()
                ?? throw new NotFoundHttpException('Customer not found.');
            $debts = CustomerDebt::query()->where('customer_id', $customer->id)->whereIn('status', ['open', 'partial'])
                ->orderBy('id')->lockForUpdate()->get();
            $session = $this->ledger->lockOpenSession();

            if ($method === 'cash' && $session === null) {
                throw ValidationException::withMessages(['payment_method' => 'Open a cash session first: cash received must be recorded in the till.']);
            }
            $owed = '0';
            foreach ($debts as $debt) {
                $owed = Money::add($owed, (string) $debt->getRawOriginal('balance'));
            }
            $owed = Money::round($owed, 2);
            if (Money::cmp($owed, '0') <= 0) {
                throw ValidationException::withMessages(['amount' => 'This customer has no outstanding debt.']);
            }
            if (Money::cmp($amount, Money::add($owed, '0.009')) > 0) {
                throw ValidationException::withMessages(['amount' => 'The payment ('.CashLedger::rwf0($amount).' RWF) is more than the customer owes ('
                    .CashLedger::rwf0($owed).' RWF).']);
            }

            $rows = $debts->map(fn (CustomerDebt $d) => ['id' => (int) $d->id, 'paid_amount' => (string) $d->getRawOriginal('paid_amount'),
                'balance' => (string) $d->getRawOriginal('balance')])->all();
            foreach (DebtAllocator::allocate($rows, $amount) as $change) {
                $debts->firstWhere('id', $change['id'])->update(['paid_amount' => $change['paid_amount'], 'balance' => $change['balance'], 'status' => $change['status']]);
            }

            $payment = DebtPayment::create([
                'customer_id' => $customer->id,
                'customer_debt_id' => null,
                'cash_session_id' => $session?->id,
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference !== '' ? $reference : null,
                'received_by' => $userId,
                'notes' => $notes !== '' ? $notes : null,
            ]);
            $remaining = Money::round(Money::max('0', Money::sub((string) $customer->getRawOriginal('current_debt'), $amount)), 2);
            $customer->update(['current_debt' => $remaining]);

            if ($method === 'cash') {
                $this->ledger->record($session, CashTransactionType::DebtPayment, $amount, 'customer', $customer->id,
                    'Debt payment from '.$customer->full_name, $userId);
            }
            $this->audit->record('debt_payment', $userId, 'customer', $customer->id,
                $customer->full_name.': '.CashLedger::rwf0($amount).' RWF by '.$method);

            return ['payment' => $payment, 'remaining' => $remaining];
        });
    }
}
