<?php

namespace App\Http\Controllers\Tables;

use App\Http\Controllers\Controller;
use App\Support\Dashboard\DashboardData;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * D-102 (WAITER_ROLE_PROPOSAL.md §2b): "My orders", read only. The orders (rounds) a member
 * started on table tabs in a period, each with its status and value, plus two money figures:
 *
 * - value_sent: Σ quantity × selling price of the served, not voided lines of those orders;
 * - paid_on_tabs: Σ payments received in the period on the tabs assigned to the member
 *   (table_sessions.assigned_waiter_id), cancelled sales excluded. Credit is not a payment.
 *
 * GET /api/v1/tables/my-orders?from=YYYY-MM-DD&to=YYYY-MM-DD&waiter_id=&page=&per_page=
 * Period: today by default; a range as the dashboard's custom period (≤ today, ≤ 366 days).
 * Whose: always the signed-in member. A manager or the owner (`tables.manage`) may pass
 * waiter_id (0 = everyone). Every table is filtered on the tenant from the session; an id
 * of another organization simply matches nothing.
 */
class MyOrdersController extends Controller
{
    private const STATUS = [
        'draft' => 'preparing',  // the round is being taken, nothing billed yet
        'closed' => 'not_sent',  // a draft dropped when its tab was closed
    ];

    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('tables.order');
        $organization = TenantContext::current()->require();

        $from = $request->query('from');
        $to = $request->query('to');
        if (($from === null || $from === '') && ($to === null || $to === '')) {
            $period = DashboardData::period('today');
        } else {
            $period = DashboardData::customPeriod($from, $to === null || $to === '' ? $from : $to);
            if (is_string($period)) {
                return response()->json(['message' => $period, 'errors' => ['from' => [$period]]], 422);
            }
        }
        $start = $period['from'].' 00:00:00';
        $end = $period['to'].' 23:59:59';

        $waiter = (int) $request->user()->getKey();
        $everyone = false;
        if (Gate::allows('tables.manage') && $request->filled('waiter_id')) {
            $asked = filter_var($request->query('waiter_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($asked === false) {
                return response()->json(['message' => 'Choose a valid member.', 'errors' => ['waiter_id' => ['Choose a valid member.']]], 422);
            }
            $everyone = $asked === 0;
            $waiter = $asked;
        }

        // The member's orders in the period that hold at least one line.
        $orders = fn (): Builder => DB::table('orders as o')
            ->join('order_items as i', fn ($join) => $join->on('i.order_id', '=', 'o.id')->where('i.organization_id', $organization))
            ->join('table_sessions as s', fn ($join) => $join->on('s.id', '=', 'o.table_session_id')->where('s.organization_id', $organization))
            ->where('o.organization_id', $organization)
            ->where('o.sales_channel', 'TABLE')
            ->whereBetween('o.created_at', [$start, $end])
            ->when(! $everyone, fn ($q) => $q->where('o.created_by', $waiter));

        $summary = $orders()
            ->selectRaw("COUNT(DISTINCT CASE WHEN o.state = 'served' THEN o.id END) AS orders_sent")
            ->selectRaw("COUNT(DISTINCT CASE WHEN o.state = 'draft' THEN o.id END) AS preparing")
            ->selectRaw("COALESCE(SUM(CASE WHEN i.state = 'served' THEN i.quantity * i.unit_price_snapshot END), 0) AS value_sent")
            ->first();

        $paid = DB::table('payments as p')
            ->join('sales as sa', fn ($join) => $join->on('sa.id', '=', 'p.sale_id')->where('sa.organization_id', $organization))
            ->join('table_sessions as s', fn ($join) => $join->on('s.id', '=', 'sa.table_session_id')->where('s.organization_id', $organization))
            ->where('sa.status', '!=', 'cancelled')
            ->whereBetween('p.paid_at', [$start, $end])
            ->when(! $everyone, fn ($q) => $q->where('s.assigned_waiter_id', $waiter))
            ->value(DB::raw('COALESCE(SUM(p.amount), 0)'));

        $page = $orders()
            ->join('bar_tables as t', 't.id', '=', 's.table_id')
            ->leftJoin('users as u', 'u.id', '=', 'o.created_by')
            ->groupBy('o.id', 'o.created_at', 'o.state', 's.id', 's.status', 't.code', 'u.full_name')
            ->select('o.id', 'o.created_at', 'o.state', 's.id as tab_id', 's.status as tab_status', 't.code as table_code', 'u.full_name as waiter_name')
            ->selectRaw("COALESCE(SUM(CASE WHEN i.state = 'served' THEN i.quantity * i.unit_price_snapshot END), 0) AS value")
            ->selectRaw("COALESCE(SUM(CASE WHEN i.state = 'draft' THEN i.quantity * i.unit_price_snapshot END), 0) AS draft_value")
            ->selectRaw("SUM(CASE WHEN i.state = 'void' THEN 1 ELSE 0 END) AS voided_lines")
            ->selectRaw('MAX(i.served_at) AS served_at')
            ->orderByDesc('o.created_at')->orderByDesc('o.id')
            ->paginate(min(100, max(1, (int) $request->query('per_page', 25))));

        $ids = collect($page->items())->pluck('id')->all();
        $lines = DB::table('order_items as i')
            ->join('products as p', 'p.id', '=', 'i.product_id')
            ->join('product_units as pu', 'pu.id', '=', 'i.unit_id')
            ->where('i.organization_id', $organization)
            ->whereIn('i.order_id', $ids ?: [0])
            ->orderBy('i.id')
            ->get(['i.order_id', 'i.quantity', 'i.unit_price_snapshot', 'i.state', 'p.name as product_name', 'pu.unit_name'])
            ->groupBy('order_id');

        $rows = collect($page->items())->map(fn ($o) => [
            'id' => (int) $o->id,
            'created_at' => $o->created_at,
            'served_at' => $o->served_at,
            'status' => self::STATUS[$o->state] ?? ($o->tab_status === 'open' ? 'sent' : 'tab_closed'),
            'tab_id' => (int) $o->tab_id,
            'table_code' => $o->table_code,
            'waiter_name' => $o->waiter_name,
            'value' => (string) $o->value,
            'draft_value' => (string) $o->draft_value,
            'voided_lines' => (int) $o->voided_lines,
            'items' => ($lines[$o->id] ?? collect())->map(fn ($l) => [
                'product_name' => $l->product_name, 'unit_name' => $l->unit_name, 'quantity' => (int) $l->quantity,
                'unit_price' => (string) $l->unit_price_snapshot, 'state' => $l->state,
            ])->values()->all(),
        ])->all();

        return response()->json([
            'data' => $rows,
            'summary' => [
                'orders_sent' => (int) ($summary->orders_sent ?? 0),
                'preparing' => (int) ($summary->preparing ?? 0),
                'value_sent' => (string) ($summary->value_sent ?? '0.00'), // DECIMAL sums from the database, never floats
                'paid_on_tabs' => (string) $paid,
            ],
            'period' => ['from' => $period['from'], 'to' => $period['to']],
            'waiter_id' => $everyone ? 0 : $waiter,
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }
}
