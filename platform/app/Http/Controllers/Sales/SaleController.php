<?php

namespace App\Http\Controllers\Sales;

use App\Actions\Sales\CancelSale;
use App\Actions\Sales\CreateSale;
use App\Enums\SyncStatus;
use App\Http\Controllers\Catalog\PerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\CancelSaleRequest;
use App\Http\Requests\Sales\CheckoutRequest;
use App\Http\Resources\RowResource;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SyncLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * Sales (W9–W11): POS checkout (legacy pos_controller.php), sales history,
 * receipt and cancellation (legacy sale_controller.php). A sale of another
 * organization is a 404.
 */
class SaleController extends Controller
{
    /** Legacy search_sales (sale_model.php:9-35): receipt LIKE, status, sale date range, newest first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Sale::class);
        $query = Sale::query()
            ->select('sales.*', 'c.full_name as customer_name', 'u.full_name as seller_name')
            ->leftJoin('customers as c', 'c.id', '=', 'sales.customer_id')
            ->leftJoin('users as u', 'u.id', '=', 'sales.sold_by')
            ->orderByDesc('sales.id');
        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where('sales.receipt_no', 'like', '%'.$search.'%');
        }
        if (in_array($request->query('status'), ['completed', 'cancelled'], true)) {
            $query->where('sales.status', $request->query('status'));
        }
        foreach (['from' => ['>=', ' 00:00:00'], 'to' => ['<=', ' 23:59:59']] as $key => [$op, $time]) {
            $value = $request->query($key);
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $query->where('sales.sale_date', $op, $value.$time);
            }
        }

        return RowResource::collection($query->paginate(PerPage::from($request)));
    }

    /** Legacy sale_receipt: the sale with names, its lines and payments (S9, P-030). */
    public function show(Request $request, int $sale): JsonResponse
    {
        $record = Sale::query()->findOrFail($sale);
        Gate::authorize('view', $record);

        return response()->json(['data' => $this->detail($record->id, Gate::allows('sales.view_cost'))]);
    }

    public function store(CheckoutRequest $request, CreateSale $create): JsonResponse
    {
        Gate::authorize('create', Sale::class);
        $sale = $create($request->checkout(), $request->user()->id, Gate::allows('sales.discount'));

        return response()->json(['data' => $this->detail($sale->id, Gate::allows('sales.view_cost'))], 201);
    }

    public function cancel(CancelSaleRequest $request, int $sale, CancelSale $cancel): JsonResponse
    {
        Gate::authorize('cancel', Sale::query()->findOrFail($sale));
        $cancel($sale, $request->text('reason'), $request->user()->id);

        return response()->json(['data' => $this->detail($sale, true)]);
    }

    /** @return array<string, mixed> legacy find_sale + get_sale_items + get_sale_payments */
    private function detail(int $id, bool $withCost): array
    {
        $sale = Sale::query()
            ->select('sales.*', 'c.full_name as customer_name', 'c.phone as customer_phone', 'u.full_name as seller_name', 'x.full_name as cancelled_name')
            ->leftJoin('customers as c', 'c.id', '=', 'sales.customer_id')
            ->leftJoin('users as u', 'u.id', '=', 'sales.sold_by')
            ->leftJoin('users as x', 'x.id', '=', 'sales.cancelled_by')
            ->whereKey($id)->firstOrFail();
        $items = SaleItem::query()
            ->select('sale_items.*', 'p.name as product_name', 'pu.unit_name')
            ->join('products as p', 'p.id', '=', 'sale_items.product_id')
            ->join('product_units as pu', 'pu.id', '=', 'sale_items.unit_id')
            ->where('sale_items.sale_id', $sale->id)->orderBy('sale_items.id')->get()
            ->map(function (SaleItem $item) use ($withCost): array {
                $row = (new RowResource($item))->resolve();

                return $withCost ? $row : array_diff_key($row, ['unit_cost' => 0, 'cost_total' => 0]);
            });
        $payments = Payment::query()->where('sale_id', $sale->id)->orderBy('id')->get()
            ->map(fn (Payment $payment) => (new RowResource($payment))->resolve());

        // F7 (D-132 Q2): a sale made offline counts when it was sent; this is when it was made. Found through
        // the person and time index; a refused key may have waited some days before it was accepted.
        // F7b: for a table bill, the last payment taken offline (by whoever received it).
        $last = $payments->max('paid_at') ?? $sale->created_at;
        $offline = SyncLog::query()->whereIn('user_id', $payments->pluck('received_by')->push($sale->sold_by)->unique()->values())
            ->whereIn('action_type', ['pos_sale', 'table_settle'])->where('status', SyncStatus::Accepted->value)
            ->where('result_ref_type', 'sale')->where('result_ref_id', $sale->id)
            ->whereBetween('synced_at', [$sale->created_at->subDays(31), Carbon::parse($last)->addMinute()])->max('client_created_at');

        return [...(new RowResource($sale))->resolve(), 'made_offline_at' => $offline === null ? null : (string) $offline, 'items' => $items->all(), 'payments' => $payments->all()];
    }
}
