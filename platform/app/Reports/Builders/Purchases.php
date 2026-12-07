<?php

namespace App\Reports\Builders;

use App\Reports\KeysetReport;
use App\Reports\Tally;
use App\Reports\Values;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Legacy build_purchases_report + query_purchases (pending purchases included, F5 kept, P-044). */
final class Purchases extends KeysetReport
{
    public function title(): string
    {
        return 'Purchase report';
    }

    public function columns(): array
    {
        return [
            self::col('ref', 'Reference'), self::col('date', 'Date', 'date'), self::col('supplier', 'Supplier'), self::col('status', 'Status'),
            self::col('total', 'Total cost', 'money'), self::col('paid', 'Paid', 'money'), self::col('balance', 'Balance owed', 'money'),
        ];
    }

    protected function query(): Builder
    {
        return DB::table('purchases as p')->join('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->select(['p.reference_no as ref', 'p.purchase_date as date', 's.name as supplier', 'p.status', 'p.total_cost as total',
                'p.amount_paid as paid', 'p.balance'])
            ->where('p.status', '<>', 'cancelled')->whereBetween('p.purchase_date', [$this->period->from, $this->period->to])
            ->where('p.organization_id', $this->organizationId);
    }

    protected function keys(): array
    {
        return ['p.purchase_date', 'p.id'];
    }

    protected function map(array $r): array
    {
        return ['ref' => (string) $r['ref'], 'date' => (string) $r['date'], 'supplier' => (string) $r['supplier'], 'status' => (string) $r['status'],
            'total' => Values::money($r['total']), 'paid' => Values::money($r['paid']), 'balance' => Values::money($r['balance'])];
    }

    protected function sumSql(): array
    {
        return ['total' => 'p.total_cost', 'paid' => 'p.amount_paid', 'balance' => 'p.balance'];
    }

    public function finish(Tally $tally): array
    {
        $totals = ['ref' => 'TOTAL', 'date' => '', 'supplier' => '', 'status' => '', 'total' => $tally->money('total'),
            'paid' => $tally->money('paid'), 'balance' => $tally->money('balance')];

        return ['totals' => $totals, 'summary' => [
            ['Purchases', $tally->count, 'int'], ['Total cost', $totals['total'], 'money'], ['Still owed to suppliers', $totals['balance'], 'money'],
        ], 'notes' => ['Cancelled purchases are not included. Only confirmed purchases have added stock.']];
    }
}
