<?php

namespace App\Reports\Builders;

use App\Reports\ReportBuilder;
use App\Reports\Tally;
use App\Reports\Values;
use App\Services\Money;
use Illuminate\Support\Facades\DB;

/** Legacy build_stock_balance_report + query_stock_balance. Order: name, then id (V8). Avg cost keeps its 4 decimals. */
final class StockBalance extends ReportBuilder
{
    public function title(): string
    {
        return 'Stock balance report';
    }

    public function columns(): array
    {
        return [
            self::col('code', 'Code'), self::col('product', 'Product'), self::col('category', 'Category'), self::col('unit', 'Unit'),
            self::col('qty', 'In stock', 'int'), self::col('avg_cost', 'Avg cost', 'money'), self::col('value', 'Stock value (cost)', 'money'),
            self::col('price', 'Selling price', 'money'), self::col('retail', 'Value at selling price', 'money'), self::col('status', 'Status'),
        ];
    }

    public function rows(): iterable
    {
        $rows = DB::table('products as p')->join('categories as c', 'c.id', '=', 'p.category_id')
            ->selectRaw('p.product_code AS code, p.name AS product, c.name AS category, p.base_unit AS unit, p.quantity_in_stock AS qty,
                p.avg_cost AS avg_cost, ROUND(p.quantity_in_stock * p.avg_cost, 2) AS value, p.selling_price AS price,
                ROUND(p.quantity_in_stock * p.selling_price, 2) AS retail, p.status')
            ->where('p.organization_id', $this->organizationId)->orderBy('p.name')->orderBy('p.id')->get();
        foreach ($rows as $r) {
            yield ['code' => (string) $r->code, 'product' => (string) $r->product, 'category' => (string) $r->category, 'unit' => (string) $r->unit,
                'qty' => Values::int($r->qty), 'avg_cost' => Money::round(Values::num($r->avg_cost), 4), 'value' => Values::money($r->value),
                'price' => Values::money($r->price), 'retail' => Values::money($r->retail), 'status' => (string) $r->status];
        }
    }

    public function sums(): array
    {
        return ['value', 'retail'];
    }

    public function finish(Tally $tally): array
    {
        $value = $tally->money('value');
        $retail = $tally->money('retail');
        $totals = ['code' => 'TOTAL', 'product' => '', 'category' => '', 'unit' => '', 'qty' => '', 'avg_cost' => '',
            'value' => $value, 'price' => '', 'retail' => $retail, 'status' => ''];

        return ['totals' => $totals, 'summary' => [
            ['Products', $tally->count, 'int'], ['Stock value at cost', $value, 'money'], ['Value at selling price', $retail, 'money'],
            ['Potential gross profit', Values::money(Money::sub($retail, $value)), 'money'],
        ], 'notes' => ['Stock is counted in the base unit (bottle or can). Value uses the weighted average cost.']];
    }
}
