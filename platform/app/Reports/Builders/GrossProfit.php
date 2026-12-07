<?php

namespace App\Reports\Builders;

use App\Reports\ReportBuilder;
use App\Reports\Tally;
use App\Reports\Values;
use App\Services\Money;
use Illuminate\Support\Facades\DB;

/**
 * Legacy build_gross_profit_report + get_revenue_and_cost_by_day: per day,
 * revenue = completed sale totals, cost = ACTIVE line costs (F1, P-040).
 * Only days with revenue rows are listed (legacy).
 */
final class GrossProfit extends ReportBuilder
{
    public function title(): string
    {
        return 'Gross profit report';
    }

    public function columns(): array
    {
        return [
            self::col('date', 'Date', 'date'), self::col('sales', 'Sales', 'int'), self::col('revenue', 'Revenue (after discounts)', 'money'),
            self::col('cogs', 'Cost of goods sold', 'money'), self::col('gp', 'Gross profit', 'money'), self::col('margin', 'Margin', 'pct'),
        ];
    }

    public function rows(): iterable
    {
        foreach (self::days($this->organizationId, ...$this->period->dayBounds()) as $date => $day) {
            $revenue = Values::money($day['revenue']);
            $profit = Values::money(Money::sub($day['revenue'], $day['cogs']));
            yield ['date' => $date, 'sales' => $day['sales'], 'revenue' => $revenue, 'cogs' => Values::money($day['cogs']),
                'gp' => $profit, 'margin' => Values::pct($profit, $revenue)];
        }
    }

    public function sums(): array
    {
        return ['sales', 'revenue', 'cogs'];
    }

    public function finish(Tally $tally): array
    {
        $revenue = $tally->money('revenue');
        $cogs = $tally->money('cogs');
        $profit = Values::money(Money::sub($revenue, $cogs));
        $totals = ['date' => 'TOTAL', 'sales' => $tally->int('sales'), 'revenue' => $revenue, 'cogs' => $cogs, 'gp' => $profit,
            'margin' => Values::pct($profit, $revenue)];

        return ['totals' => $totals, 'summary' => [
            ['Revenue', $revenue, 'money'], ['Cost of goods sold', $cogs, 'money'], ['Gross profit', $profit, 'money'], ['Margin', $totals['margin'], 'pct'],
        ], 'notes' => ['Cost of goods sold uses the actual weighted average cost saved on each sale, not the selling price.']];
    }

    /** @return array<string, array{sales: int, revenue: string, cogs: string}> date => figures, date order */
    public static function days(int $organizationId, string $a, string $b): array
    {
        $days = [];
        foreach (DB::table('sales')->selectRaw('DATE(sale_date) AS d, COUNT(*) AS sales, SUM(total_amount) AS revenue')
            ->where('status', 'completed')->whereBetween('sale_date', [$a, $b])->where('organization_id', $organizationId)
            ->groupBy('d')->get() as $r) {
            $days[(string) $r->d] = ['sales' => (int) $r->sales, 'revenue' => Values::num($r->revenue), 'cogs' => '0'];
        }
        foreach (DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')
            ->selectRaw('DATE(s.sale_date) AS d, SUM(i.cost_total) AS cogs')
            ->where('s.status', 'completed')->where('i.line_status', 'active')->whereBetween('s.sale_date', [$a, $b])
            ->where('s.organization_id', $organizationId)->groupBy('d')->get() as $r) {
            if (isset($days[(string) $r->d])) {
                $days[(string) $r->d]['cogs'] = Values::num($r->cogs);
            }
        }
        ksort($days);

        return $days;
    }
}
