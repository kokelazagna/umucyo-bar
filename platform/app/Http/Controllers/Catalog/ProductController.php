<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Inventory\CreateProduct;
use App\Actions\Inventory\UpdateProduct;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ProductRequest;
use App\Http\Resources\MasterDataResource;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Products with their selling units (legacy product_controller.php,
 * product_model.php, product_service.php). Route middleware: auth:sanctum +
 * tenant + can:catalog.manage.
 */
class ProductController extends Controller
{
    /**
     * Legacy search_products: filters q (name, brand, barcode, code), category,
     * status, low (stock <= minimum); newest first; units included.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Product::class);
        $query = Product::query()
            ->select('products.*', 'categories.name as category_name')
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->where('categories.organization_id', TenantContext::current()->require()) // legacy: both sides of the join scoped
            ->with(['units' => fn ($q) => $q->orderBy('conversion_factor')])
            ->orderByDesc('products.created_at')->orderByDesc('products.id');

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(fn (Builder $q) => $q->where('products.name', 'like', $like)->orWhere('products.brand', 'like', $like)
                ->orWhere('products.barcode', 'like', $like)->orWhere('products.product_code', 'like', $like));
        }
        if ((int) $request->query('category', '0') > 0) {
            $query->where('products.category_id', (int) $request->query('category'));
        }
        if (in_array($request->query('status'), ['active', 'inactive'], true)) {
            $query->where('products.status', $request->query('status'));
        }
        if ($request->boolean('low')) {
            $query->whereColumn('products.quantity_in_stock', '<=', 'products.min_stock');
        }

        return MasterDataResource::collection($query->paginate(PerPage::from($request)));
    }

    public function show(int $product): MasterDataResource
    {
        $record = Product::query()->with(['units' => fn ($q) => $q->orderByDesc('is_base')->orderBy('conversion_factor')])->findOrFail($product);
        Gate::authorize('view', $record);

        return new MasterDataResource($record);
    }

    public function store(ProductRequest $request, CreateProduct $create): JsonResponse
    {
        Gate::authorize('create', Product::class);
        $product = $create($request->productData(), $request->unitRows(), $request->user()->id);

        return (new MasterDataResource($this->fresh($product->id)))->response()->setStatusCode(201);
    }

    public function update(ProductRequest $request, int $product, UpdateProduct $update): MasterDataResource
    {
        $record = Product::query()->findOrFail($product);
        Gate::authorize('update', $record);
        $update($record, $request->productData(), $request->unitRows(), $request->user()->id);

        return new MasterDataResource($this->fresh($record->id));
    }

    /** Legacy product_toggle: active <-> inactive, audited as product_active / product_inactive. */
    public function toggle(Request $request, int $product, AuditLogger $audit): MasterDataResource
    {
        $record = Product::query()->findOrFail($product);
        Gate::authorize('toggle', $record);
        $new = $record->status->value === 'active' ? 'inactive' : 'active';
        $record->update(['status' => $new]);
        $audit->record('product_'.$new, $request->user()->id, 'product', $record->id, $record->name);

        return new MasterDataResource($this->fresh($record->id));
    }

    private function fresh(int $id): Product
    {
        return Product::query()->with(['units' => fn ($q) => $q->orderByDesc('is_base')->orderBy('conversion_factor')])->findOrFail($id);
    }
}
