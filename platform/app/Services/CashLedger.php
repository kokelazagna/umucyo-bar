<?php

namespace App\Services;

use App\Enums\CashDirection;
use App\Enums\CashTransactionType;
use App\Models\CashSession;
use App\Models\CashTransaction;
use App\Support\Cash\CashSummary;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The till (W18–W20, legacy cash_service.php). The ONLY writer of
 * `cash_transactions` and the only place that computes the reconciliation
 * figures, for B6 (cash sessions, deposits, withdrawals, expenses, debt and
 * supplier payments) and later B7 (sales, refunds) and B10 (offline sync).
 *
 * - One open session per organization (tenant-scoped model; the caller of
 *   "open" serializes on the organization row, P-023 M1).
 * - Every movement type has a FIXED direction; callers cannot choose it.
 * - Exact decimals (bcmath through Money), never floats (P-023 M8).
 * - A decision on the cash in the drawer is taken only with the session row
 *   locked FOR UPDATE, so two payments cannot overdraw the till (P-023 M2).
 * - Rows are append-only (B2 AppendOnly guard on CashTransaction).
 */
class CashLedger
{
    /** Legacy get_cash_summary: money in and money out, by type. */
    public const IN = ['sale', 'debt_payment', 'deposit'];

    public const OUT = ['supplier_payment', 'expense', 'owner_withdrawal', 'refund'];

    public const NOT_ENOUGH_CASH = 'Not enough cash in the drawer. Expected cash is %s RWF.';

    /** Legacy get_open_cash_session (newest open session of the organization), without a lock: for reads. */
    public function openSession(): ?CashSession
    {
        return CashSession::query()->where('status', 'open')->orderByDesc('id')->first();
    }

    /** The open session locked FOR UPDATE, or null. Call inside a transaction. */
    public function lockOpenSession(): ?CashSession
    {
        $this->assertInTransaction();

        return CashSession::query()->where('status', 'open')->orderByDesc('id')->lockForUpdate()->first();
    }

    /** One session of this organization locked FOR UPDATE, or null (unknown / other organization). */
    public function lockSession(int $id): ?CashSession
    {
        $this->assertInTransaction();

        return CashSession::query()->whereKey($id)->lockForUpdate()->first();
    }

    /** The open session, locked, or a 422 with the caller's legacy message. */
    public function requireOpenSession(string $field, string $message): CashSession
    {
        return $this->lockOpenSession() ?? throw ValidationException::withMessages([$field => $message]);
    }

    public function summary(CashSession $session): CashSummary
    {
        $rows = DB::table('cash_transactions')
            ->where('organization_id', $session->organization_id)
            ->where('cash_session_id', $session->id)
            ->groupBy('txn_type')
            ->selectRaw('txn_type, SUM(amount) AS total')
            ->get();

        return $this->build($session, $rows);
    }

    /**
     * summary() for many sessions with ONE grouped query per organization
     * (B9 cash reconciliation report, P-037). Each result is built by the same
     * code as summary(), so the figures are identical.
     *
     * @param  iterable<CashSession>  $sessions
     * @return array<int, CashSummary> session id => summary
     */
    public function summaries(iterable $sessions): array
    {
        $byOrganization = [];
        foreach ($sessions as $session) {
            $byOrganization[(int) $session->organization_id][(int) $session->id] = $session;
        }
        $result = [];
        foreach ($byOrganization as $organizationId => $list) {
            $grouped = [];
            foreach (DB::table('cash_transactions')
                ->where('organization_id', $organizationId)
                ->whereIn('cash_session_id', array_keys($list))
                ->groupBy('cash_session_id', 'txn_type')
                ->selectRaw('cash_session_id, txn_type, SUM(amount) AS total')
                ->get() as $row) {
                $grouped[(int) $row->cash_session_id][] = $row;
            }
            foreach ($list as $id => $session) {
                $result[$id] = $this->build($session, $grouped[$id] ?? []);
            }
        }

        return $result;
    }

    /** @param  iterable<object{txn_type: string, total: mixed}>  $rows  per-type totals of one session */
    private function build(CashSession $session, iterable $rows): CashSummary
    {
        $byType = array_fill_keys([...self::IN, ...self::OUT], '0.00');
        foreach ($rows as $row) {
            $byType[$row->txn_type] = Money::round((string) $row->total, 2);
        }
        $in = '0';
        foreach (self::IN as $type) {
            $in = Money::add($in, $byType[$type]);
        }
        $out = '0';
        foreach (self::OUT as $type) {
            $out = Money::add($out, $byType[$type]);
        }
        $opening = Money::round((string) $session->getRawOriginal('opening_balance'), 2);

        return new CashSummary($opening, $byType, Money::round($in, 2), Money::round($out, 2),
            Money::round(Money::sub(Money::add($opening, $in), $out), 2));
    }

    /** Legacy "amount > expected + 0.009": refuse taking more cash out than the drawer holds. */
    public function assertCashAvailable(CashSession $session, string $amount, string $field = 'amount'): void
    {
        $expected = $this->summary($session)->expected;
        if (Money::cmp($amount, Money::add($expected, '0.009')) > 0) {
            throw ValidationException::withMessages([$field => sprintf(self::NOT_ENOUGH_CASH, self::rwf0($expected))]);
        }
    }

    /** Legacy record_cash_transaction: one movement, amount rounded to 2 decimals, direction from the type. */
    public function record(CashSession $session, CashTransactionType $type, string $amount, ?string $referenceType,
        ?int $referenceId, ?string $description, int $userId): CashTransaction
    {
        $this->assertInTransaction();
        if ($session->status->value !== 'open') {
            throw new LogicException('Cash can only be recorded in an open session.');
        }
        $amount = Money::round($amount, 2);
        if (Money::cmp($amount, '0') <= 0) {
            throw new LogicException('A cash movement must be greater than 0.');
        }

        return CashTransaction::create([
            'cash_session_id' => $session->id,
            'txn_type' => $type,
            'direction' => self::direction($type),
            'amount' => $amount,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'description' => $description,
            'recorded_by' => $userId,
        ]);
    }

    public static function direction(CashTransactionType $type): CashDirection
    {
        return in_array($type->value, self::IN, true) ? CashDirection::In : CashDirection::Out;
    }

    /** Legacy number_format($x, 0): half away from zero, thousands separated by commas. */
    public static function rwf0(string $amount): string
    {
        $rounded = Money::round($amount, 0);
        $negative = str_starts_with($rounded, '-');
        $digits = ltrim($rounded, '-');

        return ($negative ? '-' : '').strrev(implode(',', str_split(strrev($digits), 3)));
    }

    private function assertInTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('CashLedger locks and writes need a database transaction.');
        }
    }
}
