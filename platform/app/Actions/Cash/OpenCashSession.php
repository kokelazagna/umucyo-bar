<?php

namespace App\Actions\Cash;

use App\Models\CashSession;
use App\Services\AuditLogger;
use App\Services\CashLedger;
use App\Services\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * W18: open the till (legacy cash_service.php open_cash_session). ONE
 * transaction: the organization row FOR UPDATE (two opens of one
 * organization are serialized, P-023 M1; legacy has no lock), "already
 * open?" check, the session row (opening rounded to 2 decimals, status open)
 * and the `cash_session_open` audit.
 */
class OpenCashSession
{
    public function __construct(private readonly CashLedger $ledger, private readonly AuditLogger $audit) {}

    public function __invoke(string $opening, int $userId): CashSession
    {
        if (Money::cmp($opening, '0') < 0) {
            throw ValidationException::withMessages(['opening_balance' => 'Opening balance cannot be negative.']);
        }

        return DB::transaction(function () use ($opening, $userId): CashSession {
            DB::table('organizations')->where('id', TenantContext::current()->require())->lockForUpdate()->value('id');
            if ($this->ledger->lockOpenSession() !== null) {
                throw ValidationException::withMessages(['opening_balance' => 'A cash session is already open. Close it first.']);
            }
            $session = CashSession::create([
                'opened_by' => $userId,
                'opening_balance' => Money::round($opening, 2),
                'status' => 'open',
            ]);
            $this->audit->record('cash_session_open', $userId, 'cash_session', $session->id, 'Opening balance '.CashLedger::rwf0($opening).' RWF');

            return $session;
        });
    }
}
