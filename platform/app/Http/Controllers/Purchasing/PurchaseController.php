<?php

namespace App\Http\Controllers\Purchasing;

use App\Actions\Purchasing\CancelPurchase;
use App\Actions\Purchasing\ConfirmPurchase;
use App\Actions\Purchasing\CreatePurchase;
use App\Actions\Purchasing\PayPurchase;
use App\Http\Controllers\Catalog\PerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Purchasing\CancelPurchaseRequest;
use App\Http\Requests\Purchasing\PurchasePaymentRequest;
use App\Http\Requests\Purchasing\PurchaseRequest;
use App\Http\Resources\RowResource;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Purchases from suppliers: save (PENDING) → confirm when the goods arrive
 * (stock in) → cancel (reverses stock). Legacy purchase_controller.php,
 * purchase_model.php, purchase_service.php. Route middleware: auth:sanctum +
 * tenant + can:purchases.manage. Supplier payments (B6): pay, and "amount
 * paid now" on create, through RecordSupplierPayment and the CashLedger.
 */
class PurchaseController extends Controller
{
    /** Legacy search_purchases: filters q (reference), supplier, status, from, to; newest purchase date first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Purchase::class);
        $query = Purchase::query()
            ->select('purchases.*', 'suppliers.name as supplier_name')
            ->join('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->where('suppliers.organization_id', TenantContext::current()->require())
            ->orderByDesc('purchases.purchase_date')->orderByDesc('purchases.id');
        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where('purchases.reference_no', 'like', '%'.$search.'%');
        }
        if ((int) $request->query('supplier', '0') > 0) {
            $query->where('purchases.supplier_id', (int) $request->query('supplier'));
        }
        if (in_array($request->query('status'), ['pending', 'confirmed', 'cancelled'], true)) {
            $query->where('purchases.status', $request->query('status'));
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
            $value = $request->query($key);
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $query->where('purchases.purchase_date', $op, $value);
            }
        }

        $page = $query->paginate(PerPage::from($request));
        $this->attachItems($page->getCollection());

        return RowResource::collection($page);
    }

    public function show(int $purchase): RowResource
    {
        $record = $this->detail($purchase);
        Gate::authorize('view', $record);

        return new RowResource($record);
    }

    public function store(PurchaseRequest $request, CreatePurchase $create): JsonResponse
    {
        Gate::authorize('create', Purchase::class);
        $purchase = $create($request->purchaseInput(), $request->user()->id);

        return (new RowResource($this->detail($purchase->id)))->response()->setStatusCode(201);
    }

    public function confirm(Request $request, int $purchase, ConfirmPurchase $confirm): RowResource
    {
        Gate::authorize('confirm', Purchase::query()->findOrFail($purchase));
        $confirm($purchase, $request->user()->id);

        return new RowResource($this->detail($purchase));
    }

    public function cancel(CancelPurchaseRequest $request, int $purchase, CancelPurchase $cancel): RowResource
    {
        Gate::authorize('cancel', Purchase::query()->findOrFail($purchase));
        $cancel($purchase, $request->reason(), $request->user()->id);

        return new RowResource($this->detail($purchase));
    }

    /** Legacy purchase_pay → pay_purchase (W8). */
    public function pay(PurchasePaymentRequest $request, int $purchase, PayPurchase $pay): RowResource
    {
        Gate::authorize('pay', Purchase::query()->findOrFail($purchase));
        $pay($purchase, $request->text('amount'), $request->text('payment_method'), $request->user()->id);

        return new RowResource($this->detail($purchase));
    }

    /** Legacy find_purchase + get_purchase_items. */
    /**
     * D-084 (owner, 2026-12-08: quantity and buying price on the purchases list): the lines of the
     * listed purchases, in one query for the whole page (no N+1). The ids come from the tenant-scoped
     * page above, so no other organization's lines can appear. Read only; nothing is recalculated.
     *
     * @param  Collection<int, Purchase>  $purchases
     */
    private function attachItems($purchases): void
    {
        $ids = $purchases->pluck('id')->all();
        $items = $ids === [] ? collect() : PurchaseItem::query()
            ->select('purchase_items.purchase_id', 'purchase_items.product_id', 'purchase_items.quantity', 'purchase_items.base_quantity',
                'purchase_items.unit_cost', 'purchase_items.total_cost', 'products.name as product_name', 'products.base_unit', 'product_units.unit_name')
            ->join('products', 'products.id', '=', 'purchase_items.product_id')
            ->join('product_units', 'product_units.id', '=', 'purchase_items.unit_id')
            ->whereIn('purchase_items.purchase_id', $ids)
            ->orderBy('purchase_items.id')
            ->get()
            ->groupBy('purchase_id');
        $purchases->each(fn (Purchase $purchase) => $purchase->setRelation('items', $items->get($purchase->id, collect())->values()));
    }

    private function detail(int $id): Purchase
    {
        $purchase = Purchase::query()
            ->select('purchases.*', 'suppliers.name as supplier_name', 'suppliers.business_name', 'suppliers.phone as supplier_phone',
                'cu.full_name as created_name', 'fu.full_name as confirmed_name', 'xu.full_name as cancelled_name')
            ->join('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->leftJoin('users as cu', 'cu.id', '=', 'purchases.created_by')
            ->leftJoin('users as fu', 'fu.id', '=', 'purchases.confirmed_by')
            ->leftJoin('users as xu', 'xu.id', '=', 'purchases.cancelled_by')
            ->whereKey($id)
            ->firstOrFail();
        $purchase->setRelation('items', PurchaseItem::query()
            ->select('purchase_items.*', 'products.name as product_name', 'products.product_code', 'products.base_unit', 'product_units.unit_name')
            ->join('products', 'products.id', '=', 'purchase_items.product_id')
            ->join('product_units', 'product_units.id', '=', 'purchase_items.unit_id')
            ->where('purchase_items.purchase_id', $purchase->id)
            ->orderBy('purchase_items.id')
            ->get());

        return $purchase;
    }
}
