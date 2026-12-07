<?php

namespace App\Reports\Builders;

use App\Reports\ReportBuilder;
use App\Reports\Tally;
use App\Reports\Values;
use Illuminate\Support\Facades\DB;

/** Legacy build_grouped_sales_report + query_grouped_sales (week = Monday start, month = YYYY-MM). */
abstract class GroupedSales extends ReportBuilder
{
    /** @return array{0: string, 1: string} SQL period expression, period column label */
    abstract protected function grouping(): array;

    public function columns(): array
    {
        return [
            self::col('period', $this->grouping()[1]), self::col('sales', 'Sales', 'int'), self::col('subtotal', 'Subtotal', 'money'),
            self::col('discount', 'Discounts', 'money'), self::col('revenue', 'Revenue', 'money'), self::col('credit', 'On credit', 'money'),
        ];
    }

    public function rows(): iterable
    {
        [$a, $b] = $this->period->dayBounds();
        $expression = $this->grouping()[0];
        $rows = DB::table('sales')
            ->selectRaw("{$expression} AS period, COUNT(*) AS sales, SUM(subtotal) AS subtotal, SUM(discount) AS discount,
                SUM(total_amount) AS revenue, SUM(credit_amount) AS credit")
            ->where('status', 'completed')->whereBetween('sale_date', [$a, $b])->where('organization_id', $this->organizationId)
            ->groupBy('period')->orderBy('period')->get();
        foreach ($rows as $r) {
            yield ['period' => (string) $r->period, 'sales' => (int) $r->sales, 'subtotal' => Values::money($r->subtotal),
                'discount' => Values::money($r->discount), 'revenue' => Values::money($r->revenue), 'credit' => Values::money($r->credit)];
        }
    }

    public function sums(): array
    {
        return ['sales', 'subtotal', 'discount', 'revenue', 'credit'];
    }

    public function finish(Tally $tally): array
    {
        $totals = ['period' => 'TOTAL', 'sales' => $tally->int('sales'), 'subtotal' => $tally->money('subtotal'),
            'discount' => $tally->money('discount'), 'revenue' => $tally->money('revenue'), 'credit' => $tally->money('credit')];

        return ['totals' => $totals, 'summary' => [
            ['Sales revenue', $totals['revenue'], 'money'], ['Number of sales', $totals['sales'], 'int'],
        ], 'notes' => ['Cancelled sales are not included.']];
    }
}
