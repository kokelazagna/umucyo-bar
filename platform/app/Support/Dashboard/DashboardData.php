<?php

namespace App\Support\Dashboard;

use App\Reports\Values;
use App\Services\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard figures (legacy dashboard_controller.php, dashboard_service.php,
 * dashboard_model.php, category_model.php get_category_product_counts,
 * cash_service.php get_open_cash_session). "Today" is the database date
 * (CURDATE(), session +02:00), the clock that stamps every sale. Each block is
 * built only when the caller's role may see it (B9 V5): the controller decides.
 * Every query is limited to $organizationId (from the TenantContext).
 */
final class DashboardData
{
    public function __construct(private readonly int $organizationId) {}

    /** @return array{products: int, units: int} legacy get_stock_totals (count and units, every role) */
    public function stock(): array
    {
        $row = DB::table('products')->where('organization_id', $this->organizationId)
            ->selectRaw('COUNT(*) AS products, COALESCE(SUM(quantity_in_stock), 0) AS units')->first();

        return ['products' => (int) $row->products, 'units' => Values::int($row->units)];
    }

    /** Legacy get_stock_totals value: Σ quantity × average cost (manager, stock manager). */
    public function stockValue(): string
    {
        return Values::money(DB::table('products')->where('organization_id', $this->organizationId)
            ->value(DB::raw('COALESCE(SUM(quantity_in_stock * avg_cost), 0)')));
    }

    /** @return array<string, int|string> legacy get_today_figures (manager); cost of goods = active lines only (F1, P-040) */
    public function today(): array
    {
        $today = (string) DB::scalar('SELECT CURDATE()');

        return $this->figures($today, $today);
    }

    /**
     * B13 G4 (D-056): the period keys of GET /dashboard?period=…, resolved on the
     * database clock (the clock that stamps every sale). Default `today`.
     */
    public const PERIODS = ['today', 'yesterday', 'this_week', 'this_month'];

    /** @return array{key: string, from: string, to: string} */
    public static function period(string $key): array
    {
        $today = Carbon::parse((string) DB::scalar('SELECT CURDATE()'));
        [$from, $to] = match ($key) {
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
            'this_week' => [$today->copy()->startOfWeek(Carbon::MONDAY), $today],
            'this_month' => [$today->copy()->startOfMonth(), $today],
            default => [$today, $today],
        };

        return ['key' => in_array($key, self::PERIODS, true) ? $key : 'today', 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')];
    }

    /**
     * D-085: a chosen range (one day when from = to). Returns the period, or the
     * message to answer with 422.
     *
     * @return array{key: string, from: string, to: string}|string
     */
    public static function customPeriod(mixed $from, mixed $to): array|string
    {
        $valid = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && Carbon::canBeCreatedFromFormat($v, 'Y-m-d')
            && Carbon::createFromFormat('Y-m-d', $v)->format('Y-m-d') === $v;
        if (! $valid($from) || ! $valid($to)) {
            return 'Choose a valid start and end date.';
        }
        $start = Carbon::createFromFormat('Y-m-d', $from)->startOfDay();
        $end = Carbon::createFromFormat('Y-m-d', $to)->startOfDay();
        $today = Carbon::parse((string) DB::scalar('SELECT CURDATE()'))->startOfDay();
        if ($start->gt($end)) {
            return 'The start date must be on or before the end date.';
        }
        if ($end->gt($today)) {
            return 'The end date cannot be after today.';
        }
        if ($start->diffInDays($end) > 365) {
            return 'Choose at most one year.';
        }

        return ['key' => 'custom', 'from' => $from, 'to' => $to];
    }

    /**
     * The figures of get_today_figures over the dates $from…$to (inclusive). The
     * formulas are unchanged; only the date condition is a range. `debts` is the
     * current customer balance (not a period figure).
     *
     * @return array<string, int|string>
     */
    public function figures(string $from, string $to): array
    {
        $org = $this->organizationId;
        $range = [$from, $to];
        $after = self::dayAfter($to); // whole days as a range, so the date indexes serve them (performance F2)
        $sales = Values::num(DB::table('sales')->where('status', 'completed')->where('sale_date', '>=', $from)->where('sale_date', '<', $after)
            ->where('organization_id', $org)->value(DB::raw('COALESCE(SUM(total_amount), 0)')));
        $count = DB::table('sales')->where('status', 'completed')->where('sale_date', '>=', $from)->where('sale_date', '<', $after)->where('organization_id', $org)->count();
        $cogs = Values::num(DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')
            ->where('s.status', 'completed')->where('i.line_status', 'active')->where('s.sale_date', '>=', $from)->where('s.sale_date', '<', $after)
            ->where('s.organization_id', $org)->value(DB::raw('COALESCE(SUM(i.cost_total), 0)')));
        $expenses = Values::num(DB::table('expenses')->whereRaw('expense_date BETWEEN ? AND ?', $range)->where('organization_id', $org)
            ->value(DB::raw('COALESCE(SUM(amount), 0)')));
        $purchases = Values::num(DB::table('purchases')->where('status', '<>', 'cancelled')->whereRaw('purchase_date BETWEEN ? AND ?', $range)
            ->where('organization_id', $org)->value(DB::raw('COALESCE(SUM(total_cost), 0)')));
        $cashSales = Values::num(DB::table('payments as p')->join('sales as s', 's.id', '=', 'p.sale_id')
            ->where('s.status', 'completed')->where('p.method', 'cash')->where('p.paid_at', '>=', $from)->where('p.paid_at', '<', $after)
            ->where('s.organization_id', $org)->value(DB::raw('COALESCE(SUM(p.amount), 0)')));
        $cashDebts = Values::num(DB::table('debt_payments')->where('method', 'cash')->where('paid_at', '>=', $from)->where('paid_at', '<', $after)
            ->where('organization_id', $org)->value(DB::raw('COALESCE(SUM(amount), 0)')));
        $debts = Values::num(DB::table('customers')->where('organization_id', $org)->value(DB::raw('COALESCE(SUM(current_debt), 0)')));
        $gross = Money::sub($sales, $cogs);

        return [
            'sales' => Values::money($sales),
            'sales_n' => $count,
            'purchases' => Values::money($purchases),
            'cash' => Values::money(Money::add($cashSales, $cashDebts)),
            'expenses' => Values::money($expenses),
            'gross' => Values::money($gross),
            'net' => Values::money(Money::sub($gross, $expenses)),
            'debts' => Values::money($debts),
        ];
    }

    private static function dayAfter(string $date): string
    {
        return Carbon::parse($date)->addDay()->format('Y-m-d');
    }

    /** @return list<array{label: string, date: string, value: string, pct: int}> legacy get_sales_last_days (manager), oldest first */
    public function chart(int $days = 7): array
    {
        $today = Carbon::parse((string) DB::scalar('SELECT CURDATE()'));
        $from = $today->copy()->subDays($days - 1)->format('Y-m-d');
        $byDay = DB::table('sales')->selectRaw('DATE(sale_date) AS d, SUM(total_amount) AS t')
            ->where('status', 'completed')->where('sale_date', '>=', $from)->where('sale_date', '<', self::dayAfter($today->format('Y-m-d')))
            ->where('organization_id', $this->organizationId)->groupBy('d')->pluck('t', 'd')->all();
        $chart = [];
        $max = '0';
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = $today->copy()->subDays($i);
            $value = Values::money($byDay[$date->format('Y-m-d')] ?? '0');
            $chart[] = ['label' => $date->format('D'), 'date' => $date->format('Y-m-d'), 'value' => $value, 'pct' => 0];
            $max = Money::max($max, $value);
        }
        foreach ($chart as $i => $bar) {
            $chart[$i]['pct'] = Money::cmp($max, '0') > 0
                ? max(3, (int) Money::round(Money::div(Money::mul($bar['value'], '100'), $max), 0)) : 0;
        }

        return $chart;
    }

    /** @return list<array<string, mixed>> legacy get_recent_sales (manager, cashier) */
    public function recentSales(int $limit = 6): array
    {
        return DB::table('sales as s')->leftJoin('customers as c', 'c.id', '=', 's.customer_id')
            ->select(['s.id', 's.receipt_no', 's.sale_date', 's.total_amount', 's.credit_amount', 's.status', DB::raw("COALESCE(c.full_name, 'Walk-in') AS customer")])
            ->where('s.organization_id', $this->organizationId)->orderByDesc('s.id')->limit($limit)->get()
            ->map(fn ($s) => ['id' => (int) $s->id, 'receipt_no' => (string) $s->receipt_no, 'sale_date' => (string) $s->sale_date,
                'total_amount' => Values::money($s->total_amount), 'credit_amount' => Values::money($s->credit_amount),
                'status' => (string) $s->status, 'customer' => (string) $s->customer])->all();
    }

    /** @return array{count: int, items: list<array<string, mixed>>} legacy get_low_stock_products + count (every role); ties by id (V8) */
    public function lowStock(int $limit = 6): array
    {
        $base = DB::table('products')->where('status', 'active')->whereColumn('quantity_in_stock', '<=', 'min_stock')
            ->where('organization_id', $this->organizationId);
        $items = (clone $base)->select(['name', 'quantity_in_stock as qty', 'min_stock', 'base_unit'])
            ->orderByRaw('(min_stock - quantity_in_stock) DESC')->orderBy('name')->orderBy('id')->limit($limit)->get()
            ->map(fn ($p) => ['name' => (string) $p->name, 'qty' => Values::int($p->qty), 'min_stock' => Values::int($p->min_stock),
                'base_unit' => (string) $p->base_unit])->all();

        return ['count' => (clone $base)->count(), 'items' => $items];
    }

    /** @return list<array{name: string, total: int}> legacy get_category_product_counts (every role); ties by id (V8) */
    public function categories(int $limit = 6): array
    {
        return DB::table('categories as c')
            ->leftJoin('products as p', fn ($j) => $j->on('p.category_id', '=', 'c.id')->on('p.organization_id', '=', 'c.organization_id'))
            ->selectRaw('c.name AS name, COUNT(p.id) AS total')->where('c.organization_id', $this->organizationId)
            ->groupBy('c.id', 'c.name')->orderByDesc('total')->orderBy('c.name')->orderBy('c.id')->limit($limit)->get()
            ->map(fn ($c) => ['name' => (string) $c->name, 'total' => (int) $c->total])->all();
    }

    /** @return array{id: int, opened_at: string}|null legacy get_open_cash_session (every role) */
    public function openCashSession(): ?array
    {
        $s = DB::table('cash_sessions')->where('status', 'open')->where('organization_id', $this->organizationId)
            ->orderByDesc('id')->first(['id', 'opened_at']);

        return $s ? ['id' => (int) $s->id, 'opened_at' => (string) $s->opened_at] : null;
    }
}
