<?php

namespace App\Reports\Builders;

use App\Models\CashSession;
use App\Reports\ReportBuilder;
use App\Reports\ReportPeriod;
use App\Reports\Tally;
use App\Reports\Values;
use App\Services\CashLedger;
use App\Services\Money;

/**
 * Legacy build_cash_reconciliation_report, with the drawer figures taken from
 * the B6 CashLedger (P-037): no cash direction logic here. Sessions opened in
 * the period, id order, read in chunks; one grouped query per chunk
 * (CashLedger::summaries). Variance = counted − expected, closed sessions with
 * a counted amount only.
 */
final class CashReconciliation extends ReportBuilder
{
    private const CHUNK = 500;

    public function __construct(ReportPeriod $period, int $organizationId, private readonly CashLedger $ledger = new CashLedger)
    {
        parent::__construct($period, $organizationId);
    }

    public function title(): string
    {
        return 'Cash reconciliation report';
    }

    public function columns(): array
    {
        return [
            self::col('session', 'Session'), self::col('opened', 'Opened'), self::col('opening', 'Opening cash', 'money'),
            self::col('sales', '+ Cash sales', 'money'), self::col('debts', '+ Debt payments', 'money'), self::col('deposits', '+ Deposits', 'money'),
            self::col('suppliers', '- Suppliers', 'money'), self::col('expenses', '- Expenses', 'money'),
            self::col('withdrawals', '- Owner withdrawals', 'money'), self::col('refunds', '- Refunds', 'money'),
            self::col('expected', 'Expected cash', 'money'), self::col('counted', 'Counted cash', 'money'),
            self::col('variance', 'Variance', 'money'), self::col('status', 'Status'),
        ];
    }

    public function rows(): iterable
    {
        [$a, $b] = $this->period->dayBounds();
        $last = 0;
        do {
            $sessions = CashSession::query()->where('organization_id', $this->organizationId)
                ->whereBetween('opened_at', [$a, $b])->where('id', '>', $last)->orderBy('id')->limit(self::CHUNK)->get();
            $summaries = $this->ledger->summaries($sessions);
            foreach ($sessions as $session) {
                $last = (int) $session->id;
                $s = $summaries[$last];
                $status = $session->status->value;
                $countedRaw = $session->getRawOriginal('counted_closing');
                $closed = $status === 'closed' && $countedRaw !== null;
                $counted = $closed ? Values::money($countedRaw) : '';
                yield ['session' => '#'.$last, 'opened' => (string) $session->getRawOriginal('opened_at'), 'opening' => $s->opening,
                    'sales' => $s->byType['sale'], 'debts' => $s->byType['debt_payment'], 'deposits' => $s->byType['deposit'],
                    'suppliers' => $s->byType['supplier_payment'], 'expenses' => $s->byType['expense'],
                    'withdrawals' => $s->byType['owner_withdrawal'], 'refunds' => $s->byType['refund'], 'expected' => $s->expected,
                    'counted' => $counted, 'variance' => $closed ? Values::money(Money::sub($counted, $s->expected)) : '', 'status' => $status];
            }
        } while ($sessions->count() === self::CHUNK);
    }

    public function sums(): array
    {
        return ['variance'];
    }

    public function finish(Tally $tally): array
    {
        return ['totals' => null, 'summary' => [
            ['Cash sessions', $tally->count, 'int'], ['Total variance (closed sessions)', $tally->money('variance'), 'money'],
        ], 'notes' => [
            'Expected cash = opening + cash sales + debt payments + deposits - supplier payments - expenses - withdrawals - refunds.',
            'Credit sales, Mobile Money and bank payments are not counted in the drawer.',
        ]];
    }
}
