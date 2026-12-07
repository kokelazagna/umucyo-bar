<?php

namespace App\Reports\Builders;

use App\Reports\ReportBuilder;
use App\Reports\Tally;
use App\Reports\Values;
use App\Services\CashLedger;
use App\Services\Money;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Legacy build_net_profit_report: gross profit (active line costs, F1) minus
 * operating expenses by category. Owner withdrawals are not expenses. The
 * stock write-off is a note only (legacy number_format(…, 0)).
 */
final class NetProfit extends ReportBuilder
{
    /** @var array{revenue: string, cogs: string, gross: string, expenses: list<array{name: string, amount: string}>, expenseTotal: string, net: string}|null */
    private ?array $figures = null;

    public function title(): string
    {
        return 'Net profit report';
    }

    public function columns(): array
    {
        return [self::col('line', 'Description'), self::col('amount', 'Amount (RWF)', 'money')];
    }

    public function rows(): iterable
    {
        $f = $this->figures();
        yield ['line' => 'Sales revenue (after discounts)', 'amount' => $f['revenue']];
        yield ['line' => 'Less: cost of goods sold (actual cost)', 'amount' => $f['cogs']];
        yield ['line' => 'GROSS PROFIT', 'amount' => $f['gross'], '_bold' => true];
        foreach ($f['expenses'] as $x) {
            yield ['line' => 'Less: '.$x['name'], 'amount' => $x['amount']];
        }
        yield ['line' => 'Total operating expenses', 'amount' => $f['expenseTotal'], '_bold' => true];
        yield ['line' => 'NET PROFIT', 'amount' => $f['net'], '_bold' => true];
    }

    public function finish(Tally $tally): array
    {
        $f = $this->figures();
        [$a, $b] = $this->period->dayBounds();
        $writeOff = (string) DB::table('stock_adjustments as a')
            ->leftJoin('stock_movements as m', function (JoinClause $j) {
                $j->on('m.reference_id', '=', 'a.id')->where('m.reference_type', '=', 'adjustment')->on('m.organization_id', '=', 'a.organization_id');
            })
            ->whereIn('a.adjustment_type', ['damaged', 'expired', 'missing'])->whereBetween('a.created_at', [$a, $b])
            ->where('a.organization_id', $this->organizationId)
            ->value(DB::raw('COALESCE(SUM(a.base_quantity * COALESCE(m.unit_cost, 0)), 0)'));

        return ['totals' => null, 'summary' => [
            ['Gross profit', $f['gross'], 'money'], ['Operating expenses', $f['expenseTotal'], 'money'],
            ['Net profit', $f['net'], 'money'], ['Net margin', Values::pct($f['net'], $f['revenue']), 'pct'],
        ], 'notes' => [
            'Net profit = gross profit minus operating expenses. Owner withdrawals are NOT expenses and are not deducted.',
            'For information: stock written off in this period (damaged, expired, missing) was '.CashLedger::rwf0(Values::num($writeOff)).' RWF at cost; it is not deducted above.',
        ]];
    }

    /** @return array{revenue: string, cogs: string, gross: string, expenses: list<array{name: string, amount: string}>, expenseTotal: string, net: string} */
    private function figures(): array
    {
        if ($this->figures === null) {
            $revenue = '0';
            $cogs = '0';
            foreach (GrossProfit::days($this->organizationId, ...$this->period->dayBounds()) as $day) {
                $revenue = Money::add($revenue, $day['revenue']);
                $cogs = Money::add($cogs, $day['cogs']);
            }
            $expenses = DailyExpense::byCategory($this->organizationId, $this->period->from, $this->period->to);
            $expenseTotal = '0';
            foreach ($expenses as $x) {
                $expenseTotal = Money::add($expenseTotal, $x['amount']);
            }
            $gross = Money::sub($revenue, $cogs);
            $this->figures = ['revenue' => Values::money($revenue), 'cogs' => Values::money($cogs), 'gross' => Values::money($gross),
                'expenses' => $expenses, 'expenseTotal' => Values::money($expenseTotal), 'net' => Values::money(Money::sub($gross, $expenseTotal))];
        }

        return $this->figures;
    }
}
