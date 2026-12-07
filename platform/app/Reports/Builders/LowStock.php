<?php

namespace App\Reports\Builders;

use App\Reports\ReportBuilder;
use App\Reports\Tally;
use App\Reports\Values;
use Illuminate\Support\Facades\DB;

/** Legacy build_low_stock_report + query_low_stock. Order: shortfall DESC, name, then id (V8). */
final class LowStock extends ReportBuilder
{
    public function title(): string
    {
        return 'Low-stock report';
    }

    public function columns(): array
    {
        return [
            self::col('code', 'Code'), self::col('product', 'Product'), self::col('category', 'Category'), self::col('unit', 'Unit'),
            self::col('qty', 'In stock', 'int'), self::col('min_stock', 'Minimum level', 'int'), self::col('shortfall', 'Short by', 'int'),
        ];
    }

    public function rows(): iterable
    {
        $rows = DB::table('products as p')->join('categories as c', 'c.id', '=', 'p.category_id')
            ->selectRaw('p.product_code AS code, p.name AS product, c.name AS category, p.base_unit AS unit, p.quantity_in_stock AS qty,
                p.min_stock AS min_stock, GREATEST(p.min_stock - p.quantity_in_stock, 0) AS shortfall')
            ->where('p.status', 'active')->whereColumn('p.quantity_in_stock', '<=', 'p.min_stock')->where('p.organization_id', $this->organizationId)
            ->orderByRaw('(p.min_stock - p.quantity_in_stock) DESC')->orderBy('p.name')->orderBy('p.id')->get();
        foreach ($rows as $r) {
            yield ['code' => (string) $r->code, 'product' => (string) $r->product, 'category' => (string) $r->category, 'unit' => (string) $r->unit,
                'qty' => Values::int($r->qty), 'min_stock' => Values::int($r->min_stock), 'shortfall' => Values::int($r->shortfall)];
        }
    }

    public function finish(Tally $tally): array
    {
        return ['totals' => null, 'summary' => [['Products to reorder', $tally->count, 'int']],
            'notes' => ['Active products at or below their minimum stock level.']];
    }
}
