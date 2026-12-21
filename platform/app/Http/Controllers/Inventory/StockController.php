<?php

namespace App\Http\Controllers\Inventory;

use App\Actions\Inventory\AdjustStock;
use App\Http\Controllers\Catalog\PerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StockAdjustmentRequest;
use App\Http\Resources\RowResource;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Stock movements and manual adjustments (legacy stock_controller.php,
 * stock_model.php). Route middleware: auth:sanctum + tenant + can:stock.manage.
 */
class StockController extends Controller
{
    private const MOVEMENT_TYPES = ['purchase', 'sale', 'sale_cancel', 'purchase_cancel', 'damaged', 'expired', 'missing', 'returned', 'correction'];

    private const ADJUSTMENT_TYPES = ['damaged', 'expired', 'missing', 'returned', 'correction'];

    /** Legacy search_stock_movements: filters product, type, from, to; newest first. */
    public function movements(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', StockMovement::class);
        // Newest first without a date: read the movements in id order and stop when the page is full. Left to itself the
        // database starts at the products and sorts every movement of the bar (performance F3). With dates its own plan is better.
        $dated = $this->isDate($request->query('from')) || $this->isDate($request->query('to'));
        $query = StockMovement::query()
            ->select('stock_movements.*', 'products.name as product_name', 'products.product_code', 'products.base_unit', 'users.full_name as user_name')
            ->{$dated ? 'join' : 'straightJoin'}('products', 'products.id', '=', 'stock_movements.product_id')
            ->leftJoin('users', 'users.id', '=', 'stock_movements.created_by')
            ->where('products.organization_id', TenantContext::current()->require())
            ->orderByDesc('stock_movements.id');
        $this->movementFilters($query, $request);
        $this->dateRange($query, $request, 'stock_movements.created_at');
        // Free-text search (2026-12-10): product name or code, the reason and the reference.
        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(fn (Builder $q) => $q->where('products.name', 'like', $like)
                ->orWhere('products.product_code', 'like', $like)
                ->orWhere('stock_movements.reason', 'like', $like)
                ->orWhere('stock_movements.reference_type', 'like', $like));
        }

        // Every movement has its product and at most one user, so the joins never change the number of rows.
        $total = $dated || $search !== '' ? null : function () use ($request): int {
            $count = StockMovement::query();
            $this->movementFilters($count, $request);

            return $count->count();
        };

        return RowResource::collection($query->paginate(PerPage::from($request), total: $total));
    }

    private function movementFilters(Builder $query, Request $request): void
    {
        if ((int) $request->query('product', '0') > 0) {
            $query->where('stock_movements.product_id', (int) $request->query('product'));
        }
        if (in_array($request->query('type'), self::MOVEMENT_TYPES, true)) {
            $query->where('stock_movements.movement_type', $request->query('type'));
        }
    }

    /** Legacy search_stock_adjustments: with the movement's unit cost and the value (base quantity × unit cost, 2 decimals). */
    public function adjustments(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', StockAdjustment::class);
        $query = StockAdjustment::query()
            ->select('stock_adjustments.*', 'products.name as product_name', 'products.product_code', 'products.base_unit',
                'users.full_name as user_name', 'stock_movements.unit_cost')
            ->selectRaw('ROUND(stock_adjustments.base_quantity * COALESCE(stock_movements.unit_cost, 0), 2) AS value')
            ->join('products', 'products.id', '=', 'stock_adjustments.product_id')
            ->leftJoin('users', 'users.id', '=', 'stock_adjustments.adjusted_by')
            ->leftJoin('stock_movements', function ($join): void {
                $join->on('stock_movements.reference_id', '=', 'stock_adjustments.id')
                    ->where('stock_movements.reference_type', '=', 'adjustment')
                    ->whereColumn('stock_movements.organization_id', 'stock_adjustments.organization_id');
            })
            ->orderByDesc('stock_adjustments.id');
        if (in_array($request->query('type'), self::ADJUSTMENT_TYPES, true)) {
            $query->where('stock_adjustments.adjustment_type', $request->query('type'));
        }
        $this->dateRange($query, $request, 'stock_adjustments.created_at');

        return RowResource::collection($query->paginate(PerPage::from($request)));
    }

    public function adjust(StockAdjustmentRequest $request, AdjustStock $adjust): JsonResponse
    {
        Gate::authorize('create', StockAdjustment::class);
        $adjustment = $adjust($request->adjustment(), $request->user()->id);

        return (new RowResource($adjustment->refresh()))->response()->setStatusCode(201);
    }

    private function isDate(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1;
    }

    /** legacy looks_like_date filters: from 00:00:00, to 23:59:59 */
    private function dateRange($query, Request $request, string $column): void
    {
        foreach (['from' => ['>=', ' 00:00:00'], 'to' => ['<=', ' 23:59:59']] as $key => [$op, $time]) {
            $value = $request->query($key);
            if ($this->isDate($value)) {
                $query->where($column, $op, $value.$time);
            }
        }
    }
}
