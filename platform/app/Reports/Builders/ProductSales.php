<?php

namespace App\Reports\Builders;

use App\Reports\ReportBuilder;
use App\Reports\Tally;
use App\Reports\Values;
use Illuminate\Support\Facades\DB;

/**
 * Legacy build_product_sales_report + query_product_sales. Active lines only
 * (F1, P-040). Order: revenue DESC, then the product id (V8 tie-breaker, P-042).
 */
final class ProductSales extends ReportBuilder
{
    public function title(): string
    {
        return 'Product sales report';
    }

    public function columns(): array
    {
        return [
            self::col('code', 'Code'), self::col('product', 'Product'), self::col('qty', 'Quantity sold (base units)', 'int'),
            self::col('revenue', 'Revenue', 'money'), self::col('cost', 'Cost of goods', 'money'), self::col('profit', 'Gross profit', 'money'),
            self::col('margin', 'Margin', 'pct'),
        ];
    }

    public function rows(): iterable
    {
        [$a, $b] = $this->period->dayBounds();
        // The sums per product first, their names after: a year reads 330,000 lines (performance P4).
        $sums = DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')
            ->selectRaw('i.product_id, SUM(i.base_quantity) AS qty, SUM(i.subtotal) AS revenue,
                SUM(i.cost_total) AS cost, SUM(i.subtotal) - SUM(i.cost_total) AS profit')
            ->where('s.status', 'completed')->where('i.line_status', 'active')->whereBetween('s.sale_date', [$a, $b])
            ->where('s.organization_id', $this->organizationId)
            ->groupBy('i.product_id');
        $rows = DB::query()->fromSub($sums, 't')->join('products as p', 'p.id', '=', 't.product_id')
            ->select(['p.product_code as code', 'p.name as product', 't.qty', 't.revenue', 't.cost', 't.profit'])
            ->orderByDesc('t.revenue')->orderBy('p.id')->get();
        foreach ($rows as $r) {
            $revenue = Values::money($r->revenue);
            $profit = Values::money($r->profit);
            yield ['code' => (string) $r->code, 'product' => (string) $r->product, 'qty' => Values::int($r->qty), 'revenue' => $revenue,
                'cost' => Values::money($r->cost), 'profit' => $profit, 'margin' => Values::pct($profit, $revenue)];
        }
    }

    public function sums(): array
    {
        return ['revenue', 'cost', 'profit'];
    }

    public function finish(Tally $tally): array
    {
        $revenue = $tally->money('revenue');
        $profit = $tally->money('profit');
        $totals = ['code' => 'TOTAL', 'product' => '', 'qty' => '', 'revenue' => $revenue, 'cost' => $tally->money('cost'),
            'profit' => $profit, 'margin' => Values::pct($profit, $revenue)];

        return ['totals' => $totals, 'summary' => [
            ['Products sold', $tally->count, 'int'], ['Revenue', $revenue, 'money'], ['Gross profit', $profit, 'money'],
        ], 'notes' => ['Revenue here is before sale-level discounts. Cost is the weighted average cost at the moment of each sale.']];
    }
}
