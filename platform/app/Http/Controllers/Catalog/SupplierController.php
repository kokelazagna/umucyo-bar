<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\SupplierRequest;
use App\Http\Resources\MasterDataResource;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\AuditLogger;
use App\Support\Catalog\LegacyCodes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Suppliers (legacy supplier_controller.php / supplier_model.php). Route
 * middleware: auth:sanctum + tenant + can:catalog.manage.
 */
class SupplierController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Legacy get_suppliers_page: newest first, with purchase count, total bought and amount owed (non-cancelled purchases). */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Supplier::class);
        $notCancelled = fn (Builder $q) => $q->where('status', '<>', 'cancelled');
        $query = Supplier::query()
            ->withCount(['purchases as purchase_count' => $notCancelled])
            ->withSum(['purchases as total_purchased' => $notCancelled], 'total_cost')
            ->withSum(['purchases as outstanding' => $notCancelled], 'balance')
            ->orderByDesc('created_at')->orderByDesc('id');
        if (in_array($request->query('status'), ['active', 'inactive'], true)) {
            $query->where('status', $request->query('status'));
        }
        $page = $query->paginate(PerPage::from($request));
        $page->getCollection()->each(function (Supplier $s): void {
            // legacy COALESCE(SUM(...), 0) on DECIMAL(15,2)
            $s->setRawAttributes([...$s->getAttributes(),
                'total_purchased' => number_format((float) $s->getAttributes()['total_purchased'], 2, '.', ''),
                'outstanding' => number_format((float) $s->getAttributes()['outstanding'], 2, '.', ''),
            ], true);
        });

        return MasterDataResource::collection($page);
    }

    public function show(int $supplier): MasterDataResource
    {
        $record = Supplier::query()->findOrFail($supplier);
        Gate::authorize('view', $record);

        return new MasterDataResource($record);
    }

    /** Legacy supplier_history: totals over non-cancelled purchases + the purchases, newest first. */
    public function history(Request $request, int $supplier): JsonResponse
    {
        $record = Supplier::query()->findOrFail($supplier);
        Gate::authorize('view', $record);

        $summary = Purchase::query()->where('supplier_id', $record->id)->where('status', '<>', 'cancelled')
            ->selectRaw('COUNT(*) AS purchase_count, COALESCE(SUM(total_cost),0) AS total_purchased,
                         COALESCE(SUM(amount_paid),0) AS total_paid, COALESCE(SUM(balance),0) AS outstanding')
            ->toBase()->first();
        $purchases = Purchase::query()->where('supplier_id', $record->id)
            ->orderByDesc('purchase_date')->orderByDesc('id')
            ->paginate(PerPage::from($request), ['id', 'reference_no', 'purchase_date', 'total_cost', 'amount_paid', 'balance', 'status', 'created_at']);

        return response()->json([
            'supplier' => (new MasterDataResource($record))->toArray($request),
            'summary' => [
                'purchase_count' => (int) $summary->purchase_count,
                'total_purchased' => number_format((float) $summary->total_purchased, 2, '.', ''),
                'total_paid' => number_format((float) $summary->total_paid, 2, '.', ''),
                'outstanding' => number_format((float) $summary->outstanding, 2, '.', ''),
            ],
            'purchases' => $purchases->getCollection()->map(fn (Purchase $p) => [
                'id' => $p->id, 'reference_no' => $p->reference_no,
                'purchase_date' => $p->purchase_date?->format('Y-m-d'),
                'total_cost' => $p->total_cost, 'amount_paid' => $p->amount_paid, 'balance' => $p->balance,
                'status' => $p->status->value,
            ]),
            'meta' => ['current_page' => $purchases->currentPage(), 'per_page' => $purchases->perPage(), 'total' => $purchases->total()],
        ]);
    }

    public function store(SupplierRequest $request): JsonResponse
    {
        Gate::authorize('create', Supplier::class);
        $data = $request->supplierData();
        $record = Supplier::create([...$data, 'supplier_code' => LegacyCodes::nextSupplierCode()]);
        $this->audit->record('supplier_create', $request->user()->id, 'supplier', $record->id, $data['name']);

        return (new MasterDataResource($record->refresh()))->response()->setStatusCode(201);
    }

    public function update(SupplierRequest $request, int $supplier): MasterDataResource
    {
        $record = Supplier::query()->findOrFail($supplier);
        Gate::authorize('update', $record);
        $data = $request->supplierData();
        $record->fill($data)->save();
        $this->audit->record('supplier_update', $request->user()->id, 'supplier', $record->id, $data['name']);

        return new MasterDataResource($record->refresh());
    }

    /** Legacy supplier_toggle: active <-> inactive, audited as supplier_active / supplier_inactive. */
    public function toggle(Request $request, int $supplier): MasterDataResource
    {
        $record = Supplier::query()->findOrFail($supplier);
        Gate::authorize('toggle', $record);
        $new = $record->status->value === 'active' ? 'inactive' : 'active';
        $record->update(['status' => $new]);
        $this->audit->record('supplier_'.$new, $request->user()->id, 'supplier', $record->id, $record->name);

        return new MasterDataResource($record->refresh());
    }
}
