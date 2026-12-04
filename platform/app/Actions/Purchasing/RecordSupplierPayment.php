<?php

namespace App\Actions\Purchasing;

use App\Enums\CashTransactionType;
use App\Models\Purchase;
use App\Services\AuditLogger;
use App\Services\CashLedger;
use App\Services\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * W8: pay a supplier (legacy purchase_service.php record_purchase_payment),
 * used by PayPurchase and by CreatePurchase ("amount paid now"). Must run
 * inside the caller's transaction with the purchase row already locked.
 *
 * amount rounded to 2 decimals, > 0; paid + amount ≤ total; cash needs the
 * open session (locked, P-023 M2) holding enough cash; purchases.amount_paid
 * and balance; cash → `supplier_payment`/out "Supplier payment {ref}";
 * audit `supplier_payment` "{ref}: {n} RWF by {method}". Mobile money and
 * bank payments leave no payment row, like legacy (P-021).
 */
class RecordSupplierPayment
{
    public function __construct(private readonly CashLedger $ledger, private readonly AuditLogger $audit) {}

    public function __invoke(Purchase $purchase, string $amount, string $method, int $userId, string $field = 'amount'): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('RecordSupplierPayment runs inside the purchase transaction.');
        }
        $amount = Money::round($amount, 2);
        $total = Money::round((string) $purchase->getRawOriginal('total_cost'), 2);
        $newPaid = Money::round(Money::add((string) $purchase->getRawOriginal('amount_paid'), $amount), 2);

        if (Money::cmp($amount, '0') <= 0) {
            throw ValidationException::withMessages([$field => 'Payment amount must be greater than 0.']);
        }
        if (Money::cmp($newPaid, $total) > 0) {
            throw ValidationException::withMessages([$field => 'Payment is more than the outstanding balance.']);
        }

        // Cash paid to a supplier comes out of the till, so the reconciliation stays correct.
        $session = null;
        if ($method === 'cash') {
            $session = $this->ledger->requireOpenSession($field, 'Open a cash session first: cash paid to a supplier must come out of the till.');
            $this->ledger->assertCashAvailable($session, $amount, $field);
        }

        $purchase->update(['amount_paid' => $newPaid, 'balance' => Money::round(Money::sub($total, $newPaid), 2)]);

        if ($session !== null) {
            $this->ledger->record($session, CashTransactionType::SupplierPayment, $amount, 'purchase', $purchase->id,
                'Supplier payment '.$purchase->reference_no, $userId);
        }
        $this->audit->record('supplier_payment', $userId, 'purchase', $purchase->id,
            $purchase->reference_no.': '.CashLedger::rwf0($amount).' RWF by '.$method);
    }
}
