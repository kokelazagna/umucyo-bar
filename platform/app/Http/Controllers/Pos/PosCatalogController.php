<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Catalog\PerPage;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * B13 G9 (D-056): the online POS catalogue for `pos.sell`. Active products of
 * the session organization that can be sold (at least one unit), searchable and
 * paginated, with selling prices and stock. Never costs. The offline snapshot
 * (sync/data) keeps its legacy 1,000-product limit.
 */
class PosCatalogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Product::query()
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->where('products.status', 'active')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('product_units as u')->whereColumn('u.product_id', 'products.id'))
            ->select(['products.id', 'products.product_code', 'products.name', 'products.brand', 'products.barcode', 'products.base_unit',
                'products.quantity_in_stock', 'products.min_stock', 'products.category_id', 'categories.name as category_name']);

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $like = '%'.addcslashes($search, '\%_').'%';
            $query->where(fn ($q) => $q->where('products.name', 'like', $like)->orWhere('products.product_code', 'like', $like)
                ->orWhere('products.brand', 'like', $like)->orWhere('products.barcode', $search));
        }
        if ((int) $request->query('category', '0') > 0) {
            $query->where('products.category_id', (int) $request->query('category'));
        }

        $page = $query->orderBy('products.name')->orderBy('products.id')->paginate(PerPage::from($request));
        $units = ProductUnit::query()->whereIn('product_id', $page->getCollection()->pluck('id'))
            ->orderBy('conversion_factor')->orderBy('id')
            ->get(['id', 'product_id', 'unit_name', 'conversion_factor', 'selling_price', 'is_base'])
            ->groupBy('product_id');

        $items = $page->getCollection()->map(fn (Product $p): array => [
            'id' => (int) $p->id,
            'code' => $p->product_code,
            'name' => $p->name,
            'brand' => $p->brand,
            'barcode' => $p->barcode,
            'category' => ['id' => (int) $p->category_id, 'name' => $p->category_name],
            'base_unit' => $p->getRawOriginal('base_unit'),
            'stock' => (int) $p->quantity_in_stock,
            'low_stock' => (int) $p->quantity_in_stock <= (int) $p->min_stock,
            'units' => $units->get($p->id, collect())->map(fn (ProductUnit $u): array => [
                'id' => (int) $u->id, 'name' => $u->unit_name, 'factor' => (int) $u->conversion_factor,
                'price' => (string) $u->getRawOriginal('selling_price'), 'is_base' => (bool) $u->is_base,
            ])->values()->all(),
        ])->values();

        return response()->json([
            'data' => $items,
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }
}
