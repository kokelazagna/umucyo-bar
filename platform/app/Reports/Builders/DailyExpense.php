<?php

namespace App\Reports\Builders;

use App\Reports\KeysetReport;
use App\Reports\Tally;
use App\Reports\Values;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Legacy build_daily_expense_report + query_expenses / query_expenses_by_category. */
final class DailyExpense extends KeysetReport
{
    public function title(): string
    {
        return 'Daily expense report';
    }

    public function columns(): array
    {
        return [
            self::col('code', 'ID'), self::col('date', 'Date', 'date'), self::col('category', 'Category'), self::col('description', 'Description'),
            self::col('method', 'Method'), self::col('user', 'Recorded by'), self::col('amount', 'Amount', 'money'),
        ];
    }

    protected function query(): Builder
    {
        return DB::table('expenses as e')->join('expense_categories as c', 'c.id', '=', 'e.expense_category_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.recorded_by')
            ->select(['e.expense_code as code', 'e.expense_date as date', 'c.name as category', 'e.description', 'e.payment_method as method',
                'u.full_name as user', 'e.amount'])
            ->whereBetween('e.expense_date', [$this->period->from, $this->period->to])->where('e.organization_id', $this->organizationId);
    }

    protected function keys(): array
    {
        return ['e.expense_date', 'e.id'];
    }

    protected function map(array $r): array
    {
        return ['code' => (string) $r['code'], 'date' => (string) $r['date'], 'category' => (string) $r['category'],
            'description' => (string) $r['description'], 'method' => str_replace('_', ' ', (string) $r['method']),
            'user' => (string) $r['user'], 'amount' => Values::money($r['amount'])];
    }

    protected function sumSql(): array
    {
        return ['amount' => 'e.amount'];
    }

    public function finish(Tally $tally): array
    {
        $total = $tally->money('amount');
        $summary = [['Total expenses', $total, 'money']];
        foreach (self::byCategory($this->organizationId, $this->period->from, $this->period->to) as $c) {
            $summary[] = [$c['name'], $c['amount'], 'money'];
        }

        return ['totals' => ['code' => 'TOTAL', 'date' => '', 'category' => '', 'description' => '', 'method' => '', 'user' => '', 'amount' => $total],
            'summary' => $summary, 'notes' => ['Owner withdrawals are not business expenses and are not listed here.']];
    }

    /** @return list<array{name: string, amount: string}> legacy query_expenses_by_category (category id order) */
    public static function byCategory(int $organizationId, string $from, string $to): array
    {
        return DB::table('expenses as e')->join('expense_categories as c', 'c.id', '=', 'e.expense_category_id')
            ->selectRaw('c.name, SUM(e.amount) AS amt')
            ->whereBetween('e.expense_date', [$from, $to])->where('e.organization_id', $organizationId)
            ->groupBy('c.id')->orderBy('c.id')->get()
            ->map(fn ($c) => ['name' => (string) $c->name, 'amount' => Values::money($c->amt)])->all();
    }
}
