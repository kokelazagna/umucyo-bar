<?php

namespace App\Reports\Builders;

use App\Reports\ReportBuilder;
use App\Reports\Tally;
use App\Reports\Values;
use App\Services\Money;
use Illuminate\Support\Facades\DB;

/** Legacy build_customer_debt_report + query_customer_debts. Order: current debt DESC, then customer id (V8). */
final class CustomerDebt extends ReportBuilder
{
    public function title(): string
    {
        return 'Customer debt report';
    }

    public function columns(): array
    {
        return [
            self::col('code', 'Code'), self::col('customer', 'Customer'), self::col('phone', 'Phone'), self::col('credit_limit', 'Credit limit', 'money'),
            self::col('debt', 'Debt', 'money'), self::col('oldest', 'Oldest unpaid debt'), self::col('flag', 'Warning'), self::col('status', 'Status'),
        ];
    }

    public function rows(): iterable
    {
        $rows = DB::table('customers as c')
            ->selectRaw("c.customer_code AS code, c.full_name AS customer, c.phone, c.credit_limit AS credit_limit, c.current_debt AS debt,
                (SELECT MIN(d.created_at) FROM customer_debts d WHERE d.customer_id = c.id AND d.organization_id = c.organization_id
                    AND d.status IN ('open', 'partial')) AS oldest, c.status")
            ->where('c.current_debt', '>', 0)->where('c.organization_id', $this->organizationId)
            ->orderByDesc('c.current_debt')->orderBy('c.id')->get();
        foreach ($rows as $r) {
            $limit = Values::money($r->credit_limit);
            $debt = Values::money($r->debt);
            $over = Money::cmp($limit, '0') > 0 && Money::cmp($debt, $limit) > 0;
            yield ['code' => (string) $r->code, 'customer' => (string) $r->customer, 'phone' => (string) $r->phone, 'credit_limit' => $limit,
                'debt' => $debt, 'oldest' => (string) $r->oldest, 'flag' => $over ? 'OVER LIMIT' : '', 'status' => (string) $r->status];
        }
    }

    public function sums(): array
    {
        return ['debt'];
    }

    public function finish(Tally $tally): array
    {
        $debt = $tally->money('debt');

        return ['totals' => ['code' => 'TOTAL', 'customer' => '', 'phone' => '', 'credit_limit' => '', 'debt' => $debt, 'oldest' => '',
            'flag' => '', 'status' => ''],
            'summary' => [['Customers with debt', $tally->count, 'int'], ['Total outstanding debt', $debt, 'money']],
            'notes' => ['Credit sales are tracked separately from cash received.']];
    }
}
