<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Support\Dashboard\DashboardData;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * The dashboard (legacy dashboard_controller.php show_dashboard_page). Route
 * ability `dashboard.view` (manager, cashier, stock manager; owner). A block
 * the role may not see is not computed (B9 V5, P-039):
 * - today's money figures and the 7-day chart: legacy $isManager → reports.sales_money;
 * - recent sales: legacy $canSales (manager, cashier) → sales.view;
 * - stock value at cost: legacy view has_role(['manager', 'stock_manager']) → reports.stock;
 * - product count, stock units, low stock, categories, open cash session: every role.
 */
class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $data = new DashboardData(TenantContext::current()->require());
        $stock = $data->stock();
        if (Gate::allows('reports.stock')) {
            $stock['value'] = $data->stockValue();
        }
        $money = Gate::allows('reports.sales_money');

        return response()->json(['data' => [
            'stock' => $stock,
            'today' => $money ? $data->today() : null,
            'chart' => $money ? $data->chart(7) : null,
            'recent_sales' => Gate::allows('sales.view') ? $data->recentSales(6) : null,
            'low_stock' => $data->lowStock(6),
            'categories' => $data->categories(6),
            'cash_session' => $data->openCashSession(),
        ]]);
    }
}
