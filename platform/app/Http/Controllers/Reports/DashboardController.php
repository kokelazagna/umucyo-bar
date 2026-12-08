<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Support\Dashboard\DashboardData;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The dashboard (legacy dashboard_controller.php show_dashboard_page). Route
 * ability `dashboard.view` (manager, cashier, stock manager; owner). A block
 * the role may not see is not computed (B9 V5, P-039):
 * - today's money figures and the 7-day chart: legacy $isManager → reports.sales_money;
 * - recent sales: legacy $canSales (manager, cashier) → sales.view;
 * - stock value at cost: legacy view has_role(['manager', 'stock_manager']) → reports.stock;
 * - product count, stock units, low stock, categories, open cash session: every role.
 *
 * B13 G4 (D-056): `?period=today|yesterday|this_week|this_month` adds `period`
 * and `figures` (the same formulas over the period). `today` is unchanged.
 * An unknown period answers 422.
 *
 * D-085 (owner, 2026-12-08: "show also range of dates or specific date"):
 * `?period=custom&from=YYYY-MM-DD&to=YYYY-MM-DD` (one day: from = to, or no `to`) uses the
 * same formulas over that range. From ≤ to, not after today (database clock),
 * at most 366 days; anything else answers 422.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $key = (string) $request->query('period', 'today');
        if ($key === 'custom') {
            $to = $request->query('to');
            $custom = DashboardData::customPeriod($request->query('from'), $to === null || $to === '' ? $request->query('from') : $to);
            if (is_string($custom)) {
                return response()->json(['message' => $custom, 'errors' => ['from' => [$custom]]], 422);
            }
        } elseif (! in_array($key, DashboardData::PERIODS, true)) {
            return response()->json(['message' => 'Choose a valid period.', 'errors' => ['period' => ['Choose a valid period.']]], 422);
        }
        $data = new DashboardData(TenantContext::current()->require());
        $stock = $data->stock();
        if (Gate::allows('reports.stock')) {
            $stock['value'] = $data->stockValue();
        }
        $money = Gate::allows('reports.sales_money');
        $period = $key === 'custom' ? $custom : DashboardData::period($key);
        $today = $money ? $data->today() : null;

        return response()->json(['data' => [
            'stock' => $stock,
            'today' => $today,
            'period' => $period,
            'figures' => $money ? ($key === 'today' ? $today : $data->figures($period['from'], $period['to'])) : null,
            'chart' => $money ? $data->chart(7) : null,
            'recent_sales' => Gate::allows('sales.view') ? $data->recentSales(6) : null,
            'low_stock' => $data->lowStock(6),
            'categories' => $data->categories(6),
            'cash_session' => $data->openCashSession(),
        ]]);
    }
}
