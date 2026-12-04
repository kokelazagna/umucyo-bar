<?php

namespace App\Actions\Cash;

use App\Models\CashSession;
use App\Services\AuditLogger;
use App\Services\CashLedger;
use App\Services\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * W20: close the till (legacy cash_service.php close_cash_session).
 * ONE transaction: the session FOR UPDATE, must be open; expected = the
 * summary; variance = round(counted − expected, 2); a variance beyond
 * 0.009 needs a note; the session row is closed with expected, counted,
 * variance and the note. Audit `cash_session_close` (legacy writes it right
 * after the commit; here inside the same transaction).
 */
class CloseCashSession
{
    public function __construct(private readonly CashLedger $ledger, private readonly AuditLogger $audit) {}

    /** @return array{session: CashSession, expected: string, variance: string} */
    public function __invoke(int $sessionId, string $counted, ?string $notes, int $userId): array
    {
        if (Money::cmp($counted, '0') < 0) {
            throw ValidationException::withMessages(['counted' => 'Counted cash cannot be negative.']);
        }

        return DB::transaction(function () use ($sessionId, $counted, $notes, $userId): array {
            $session = $this->ledger->lockSession($sessionId) ?? throw new NotFoundHttpException('Cash session not found.');
            if ($session->status->value !== 'open') {
                throw ValidationException::withMessages(['session' => 'This cash session is not open.']);
            }
            $expected = $this->ledger->summary($session)->expected;
            $variance = Money::round(Money::sub($counted, $expected), 2);
            if (Money::cmp(ltrim($variance, '-'), '0.009') > 0 && ($notes === null || trim($notes) === '')) {
                throw ValidationException::withMessages(['notes' => 'The counted cash differs from the expected cash by '
                    .CashLedger::rwf0($variance).' RWF. Enter a note explaining the difference.']);
            }
            CashSession::query()->whereKey($session->id)->update([
                'closed_by' => $userId,
                'closed_at' => DB::raw('NOW()'),
                'expected_closing' => $expected,
                'counted_closing' => Money::round($counted, 2),
                'variance' => $variance,
                'status' => 'closed',
                'notes' => $notes,
            ]);
            $this->audit->record('cash_session_close', $userId, 'cash_session', $session->id,
                'Expected '.CashLedger::rwf0($expected).', counted '.CashLedger::rwf0($counted).', variance '.CashLedger::rwf0($variance));

            return ['session' => $session->refresh(), 'expected' => $expected, 'variance' => $variance];
        });
    }
}
