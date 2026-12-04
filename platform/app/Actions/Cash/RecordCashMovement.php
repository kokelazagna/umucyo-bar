<?php

namespace App\Actions\Cash;

use App\Enums\CashTransactionType;
use App\Models\CashTransaction;
use App\Services\AuditLogger;
use App\Services\CashLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Deposit (money added to the drawer) or owner withdrawal (NOT a business
 * expense), legacy cash_service.php deposit_cash / withdraw_cash.
 *
 * ONE transaction (legacy has none, P-023 M4): the session FOR UPDATE, must
 * be open; a withdrawal cannot take more than the expected cash (checked
 * under the lock, P-023 M2); the `deposit`/in or `owner_withdrawal`/out
 * movement; audit `cash_deposit` / `owner_withdrawal` "{n} RWF: {text}".
 */
class RecordCashMovement
{
    public function __construct(private readonly CashLedger $ledger, private readonly AuditLogger $audit) {}

    public function __invoke(int $sessionId, CashTransactionType $type, string $amount, string $description, int $userId): CashTransaction
    {
        if (! in_array($type, [CashTransactionType::Deposit, CashTransactionType::OwnerWithdrawal], true)) {
            throw new \LogicException('Only deposits and owner withdrawals are recorded here.');
        }

        return DB::transaction(function () use ($sessionId, $type, $amount, $description, $userId): CashTransaction {
            $session = $this->ledger->lockSession($sessionId) ?? throw new NotFoundHttpException('Cash session not found.');
            if ($session->status->value !== 'open') {
                throw ValidationException::withMessages(['session' => 'This cash session is not open.']);
            }
            if ($type === CashTransactionType::OwnerWithdrawal) {
                $this->ledger->assertCashAvailable($session, $amount);
            }
            $txn = $this->ledger->record($session, $type, $amount, null, null, $description, $userId);
            $this->audit->record($type === CashTransactionType::Deposit ? 'cash_deposit' : 'owner_withdrawal', $userId,
                'cash_session', $session->id, CashLedger::rwf0($amount).' RWF: '.$description);

            return $txn;
        });
    }
}
