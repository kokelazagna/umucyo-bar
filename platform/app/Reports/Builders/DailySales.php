<?php

namespace App\Reports\Builders;

use App\Reports\KeysetReport;
use App\Reports\Tally;
use App\Reports\Values;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Legacy build_daily_sales_report + query_daily_sales / query_payments_by_method / query_count_cancelled_sales. */
final class DailySales extends KeysetReport
{
    public function title(): string
    {
        return 'Daily sales report';
    }

    public function columns(): array
    {
        return [
            self::col('receipt', 'Receipt'), self::col('time', 'Time'), self::col('customer', 'Customer'), self::col('cashier', 'Sold by'),
            self::col('subtotal', 'Subtotal', 'money'), self::col('discount', 'Discount', 'money'), self::col('total', 'Total', 'money'),
            self::col('paid', 'Paid now', 'money'), self::col('credit', 'On credit', 'money'),
        ];
    }

    protected function query(): Builder
    {
        [$a, $b] = $this->period->dayBounds();

        return DB::table('sales as s')
            // For a short period the database would walk through half of all sales in id order to find it (performance F4).
            ->when($this->period->to <= Carbon::parse($this->period->from)->addDays(30)->format('Y-m-d'), fn (Builder $q) => $q->forceIndex('idx_sales_date'))
            ->leftJoin('customers as c', 'c.id', '=', 's.customer_id')
            ->leftJoin('users as u', 'u.id', '=', 's.sold_by')
            ->select(['s.receipt_no as receipt', 's.sale_date as time', DB::raw("COALESCE(c.full_name, 'Walk-in') AS customer"),
                'u.full_name as cashier', 's.subtotal', 's.discount', 's.total_amount as total', 's.amount_paid as paid', 's.credit_amount as credit'])
            ->where('s.status', 'completed')->whereBetween('s.sale_date', [$a, $b])->where('s.organization_id', $this->organizationId);
    }

    protected function keys(): array
    {
        return ['s.id'];
    }

    protected function map(array $r): array
    {
        return ['receipt' => (string) $r['receipt'], 'time' => (string) $r['time'], 'customer' => (string) $r['customer'],
            'cashier' => (string) $r['cashier'], 'subtotal' => Values::money($r['subtotal']), 'discount' => Values::money($r['discount']),
            'total' => Values::money($r['total']), 'paid' => Values::money($r['paid']), 'credit' => Values::money($r['credit'])];
    }

    protected function sumSql(): array
    {
        return ['subtotal' => 's.subtotal', 'discount' => 's.discount', 'total' => 's.total_amount', 'paid' => 's.amount_paid', 'credit' => 's.credit_amount'];
    }

    public function finish(Tally $tally): array
    {
        [$a, $b] = $this->period->dayBounds();
        $byMethod = ['cash' => '0.00', 'mobile_money' => '0.00', 'bank' => '0.00', 'card' => '0.00'];
        foreach (DB::table('payments as p')->join('sales as s', 's.id', '=', 'p.sale_id')
            ->where('s.status', 'completed')->whereBetween('s.sale_date', [$a, $b])->where('s.organization_id', $this->organizationId)
            ->groupBy('p.method')->selectRaw('p.method, SUM(p.amount) AS amount')->get() as $p) {
            $byMethod[$p->method] = Values::money($p->amount);
        }
        $cancelled = DB::table('sales')->where('status', 'cancelled')->whereBetween('sale_date', [$a, $b])
            ->where('organization_id', $this->organizationId)->count();
        $totals = ['receipt' => 'TOTAL', 'time' => '', 'customer' => '', 'cashier' => '', 'subtotal' => $tally->money('subtotal'),
            'discount' => $tally->money('discount'), 'total' => $tally->money('total'), 'paid' => $tally->money('paid'), 'credit' => $tally->money('credit')];

        return ['totals' => $totals, 'summary' => [
            ['Number of sales', $tally->count, 'int'],
            ['Sales revenue', $totals['total'], 'money'],
            ['Collected in cash', $byMethod['cash'], 'money'],
            ['Collected by Mobile Money', $byMethod['mobile_money'], 'money'],
            ['Collected by bank', $byMethod['bank'], 'money'],
            ['Collected by card', $byMethod['card'], 'money'], // B13 G5
            ['Sold on credit (not cash received)', $totals['credit'], 'money'],
        ], 'notes' => ['Cancelled sales are not included ('.$cancelled.' cancelled in this period).']];
    }
}
