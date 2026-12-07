<?php

namespace App\Reports\Builders;

use App\Reports\ReportBuilder;
use App\Reports\Tally;
use App\Reports\Values;
use Illuminate\Support\Facades\DB;

/** Legacy build_expired_report + query_expired (database CURDATE(), +02:00). Order: expiry date, then id (V8). */
final class Expired extends ReportBuilder
{
    public function title(): string
    {
        return 'Expired-product report';
    }

    public function columns(): array
    {
        return [
            self::col('code', 'Code'), self::col('product', 'Product'), self::col('expiry', 'Expiry date', 'date'), self::col('state', 'State'),
            self::col('qty', 'In stock', 'int'), self::col('unit', 'Unit'), self::col('value', 'Value at cost', 'money'),
        ];
    }

    public function rows(): iterable
    {
        $rows = DB::table('products as p')
            ->selectRaw('p.product_code AS code, p.name AS product, p.expiry_date AS expiry, DATEDIFF(p.expiry_date, CURDATE()) AS days,
                p.quantity_in_stock AS qty, p.base_unit AS unit, ROUND(p.quantity_in_stock * p.avg_cost, 2) AS value')
            ->whereNotNull('p.expiry_date')->whereRaw('p.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)')
            ->where('p.quantity_in_stock', '>', 0)->where('p.organization_id', $this->organizationId)
            ->orderBy('p.expiry_date')->orderBy('p.id')->get();
        foreach ($rows as $r) {
            $days = (int) $r->days;
            $state = $days < 0 ? 'EXPIRED '.abs($days).' day(s) ago' : ($days === 0 ? 'Expires today' : 'Expires in '.$days.' day(s)');
            yield ['code' => (string) $r->code, 'product' => (string) $r->product, 'expiry' => (string) $r->expiry, 'state' => $state,
                'qty' => Values::int($r->qty), 'unit' => (string) $r->unit, 'value' => Values::money($r->value)];
        }
    }

    public function sums(): array
    {
        return ['value'];
    }

    public function finish(Tally $tally): array
    {
        $value = $tally->money('value');

        return ['totals' => ['code' => 'TOTAL', 'product' => '', 'expiry' => '', 'state' => '', 'qty' => '', 'unit' => '', 'value' => $value],
            'summary' => [['Products listed', $tally->count, 'int'], ['Stock value at risk', $value, 'money']],
            'notes' => ['Lists products with stock that expired or expire within 30 days. Record expired stock with a Stock Adjustment.']];
    }
}
