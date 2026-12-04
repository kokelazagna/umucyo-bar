<?php

namespace App\Http\Controllers\Customers;

use App\Actions\Customers\SaveCustomer;
use App\Http\Controllers\Catalog\PerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customers\CustomerRequest;
use App\Http\Resources\MasterDataResource;
use App\Models\Customer;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Customers (legacy customer_controller.php / customer_model.php). Route
 * middleware: auth:sanctum + tenant + can:customers.manage (toggle:
 * can:customers.toggle). The statement (debts, repayments, ledger) moves with
 * debts in B6 (B4 report §5).
 */
class CustomerController extends Controller
{
    /** Legacy search_customers: filters q (name, phone, code), status, debt (owes money); newest first. */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Customer::class);
        $query = Customer::query()->orderByDesc('created_at')->orderByDesc('id');

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(fn (Builder $q) => $q->where('full_name', 'like', $like)->orWhere('phone', 'like', $like)
                ->orWhere('customer_code', 'like', $like));
        }
        if (in_array($request->query('status'), ['active', 'inactive', 'blocked'], true)) {
            $query->where('status', $request->query('status'));
        }
        if ($request->boolean('debt')) {
            $query->where('current_debt', '>', 0);
        }

        return MasterDataResource::collection($query->paginate(PerPage::from($request)));
    }

    public function show(int $customer): MasterDataResource
    {
        $record = Customer::query()->findOrFail($customer);
        Gate::authorize('view', $record);

        return new MasterDataResource($record);
    }

    public function store(CustomerRequest $request, SaveCustomer $save): JsonResponse
    {
        Gate::authorize('create', Customer::class);
        $record = $save->create($request->customerData(null), $request->user()->id);

        return (new MasterDataResource($record->refresh()))->response()->setStatusCode(201);
    }

    public function update(CustomerRequest $request, int $customer, SaveCustomer $save): MasterDataResource
    {
        $record = Customer::query()->findOrFail($customer);
        Gate::authorize('update', $record);
        $existing = ['credit_limit' => (string) $record->credit_limit, 'status' => $record->status->value];

        return new MasterDataResource($save->update($record, $request->customerData($existing), $request->user()->id));
    }

    /** Legacy customer_toggle: active -> inactive, anything else -> active; audited customer_<status>. */
    public function toggle(Request $request, int $customer, AuditLogger $audit): MasterDataResource
    {
        $record = Customer::query()->findOrFail($customer);
        Gate::authorize('toggle', $record);
        $new = $record->status->value === 'active' ? 'inactive' : 'active';
        $record->update(['status' => $new]);
        $audit->record('customer_'.$new, $request->user()->id, 'customer', $record->id, $record->full_name);

        return new MasterDataResource($record->refresh());
    }
}
