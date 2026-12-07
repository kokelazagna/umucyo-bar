<?php

namespace App\Reports\Builders;

use App\Reports\ReportBuilder;
use App\Reports\Tally;
use App\Reports\Values;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/** Legacy build_supplier_balance_report + query_supplier_balances. Order: balance DESC, then supplier id (V8). */
final class SupplierBalance extends ReportBuilder
{
    public function title(): string
    {
        return 'Supplier balance report';
    }

    public function columns(): array
    {
        return [
            self::col('code', 'Code'), self::col('supplier', 'Supplier'), self::col('phone', 'Phone'), self::col('purchases', 'Purchases', 'int'),
            self::col('total', 'Total purchased', 'money'), self::col('paid', 'Paid', 'money'), self::col('balance', 'Outstanding balance', 'money'),
        ];
    }

    public function rows(): iterable
    {
        $rows = DB::table('suppliers as s')
            ->join('purchases as p', function (JoinClause $j) {
                $j->on('p.supplier_id', '=', 's.id')->where('p.status', '<>', 'cancelled')->on('p.organization_id', '=', 's.organization_id');
            })
            ->selectRaw('s.supplier_code AS code, s.name AS supplier, s.phone, COUNT(p.id) AS purchases, SUM(p.total_cost) AS total,
                SUM(p.amount_paid) AS paid, SUM(p.balance) AS balance')
            ->where('s.organization_id', $this->organizationId)
            ->groupBy('s.id')->havingRaw('SUM(p.balance) > 0')->orderByDesc('balance')->orderBy('s.id')->get();
        foreach ($rows as $r) {
            yield ['code' => (string) $r->code, 'supplier' => (string) $r->supplier, 'phone' => (string) $r->phone, 'purchases' => (int) $r->purchases,
                'total' => Values::money($r->total), 'paid' => Values::money($r->paid), 'balance' => Values::money($r->balance)];
        }
    }

    public function sums(): array
    {
        return ['purchases', 'total', 'paid', 'balance'];
    }

    public function finish(Tally $tally): array
    {
        $totals = ['code' => 'TOTAL', 'supplier' => '', 'phone' => '', 'purchases' => $tally->int('purchases'), 'total' => $tally->money('total'),
            'paid' => $tally->money('paid'), 'balance' => $tally->money('balance')];

        return ['totals' => $totals, 'summary' => [['Suppliers owed', $tally->count, 'int'], ['Total outstanding', $totals['balance'], 'money']],
            'notes' => ['Outstanding balance = total purchase cost minus amount paid (cancelled purchases excluded).']];
    }
}
