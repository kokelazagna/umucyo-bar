<?php

namespace App\Reports\Builders;

use App\Reports\KeysetReport;
use App\Reports\Tally;
use App\Reports\Values;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/** Legacy build_damaged_report + query_damaged: write-offs valued at the movement's unit cost. Order: adjustment id. */
final class Damaged extends KeysetReport
{
    public function title(): string
    {
        return 'Damaged-stock report';
    }

    public function columns(): array
    {
        return [
            self::col('date', 'Date'), self::col('code', 'Code'), self::col('product', 'Product'), self::col('type', 'Type'),
            self::col('qty', 'Quantity', 'int'), self::col('value', 'Loss at cost', 'money'), self::col('reason', 'Reason'),
            self::col('user', 'Responsible user'),
        ];
    }

    protected function query(): Builder
    {
        [$a, $b] = $this->period->dayBounds();

        return DB::table('stock_adjustments as a')->join('products as p', 'p.id', '=', 'a.product_id')
            ->leftJoin('users as u', 'u.id', '=', 'a.adjusted_by')
            ->leftJoin('stock_movements as m', function (JoinClause $j) {
                $j->on('m.reference_id', '=', 'a.id')->where('m.reference_type', '=', 'adjustment')->on('m.organization_id', '=', 'a.organization_id');
            })
            ->select(['a.created_at as date', 'p.product_code as code', 'p.name as product', 'a.adjustment_type as type', 'a.base_quantity as qty',
                DB::raw('ROUND(a.base_quantity * COALESCE(m.unit_cost, 0), 2) AS value'), 'a.reason', 'u.full_name as user'])
            ->whereIn('a.adjustment_type', ['damaged', 'expired', 'missing'])->whereBetween('a.created_at', [$a, $b])
            ->where('a.organization_id', $this->organizationId);
    }

    protected function keys(): array
    {
        return ['a.id'];
    }

    protected function map(array $r): array
    {
        return ['date' => (string) $r['date'], 'code' => (string) $r['code'], 'product' => (string) $r['product'], 'type' => (string) $r['type'],
            'qty' => Values::int($r['qty']), 'value' => Values::money($r['value']), 'reason' => (string) $r['reason'], 'user' => (string) $r['user']];
    }

    protected function sumSql(): array
    {
        return ['qty' => 'a.base_quantity', 'value' => 'ROUND(a.base_quantity * COALESCE(m.unit_cost, 0), 2)'];
    }

    public function finish(Tally $tally): array
    {
        $value = $tally->money('value');

        return ['totals' => ['date' => 'TOTAL', 'code' => '', 'product' => '', 'type' => '', 'qty' => $tally->int('qty'), 'value' => $value,
            'reason' => '', 'user' => ''],
            'summary' => [['Adjustments', $tally->count, 'int'], ['Total loss at cost', $value, 'money']],
            'notes' => ['Damaged, expired and missing stock written off in the period.']];
    }
}
