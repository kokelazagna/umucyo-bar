<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CategoryRequest;
use App\Http\Resources\MasterDataResource;
use App\Models\Category;
use App\Services\AuditLogger;
use App\Support\Catalog\DatabaseErrors;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Categories (legacy category_controller.php / category_model.php).
 * Route middleware: auth:sanctum + tenant + can:catalog.manage.
 */
class CategoryController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Legacy get_categories_page: newest first, with the number of products. Filter: status. */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Category::class);
        $query = Category::query()->withCount('products as product_count')->orderByDesc('created_at')->orderByDesc('id');
        if (in_array($request->query('status'), ['active', 'inactive'], true)) {
            $query->where('status', $request->query('status'));
        }

        return MasterDataResource::collection($query->paginate(PerPage::from($request)));
    }

    public function show(int $category): MasterDataResource
    {
        $record = Category::query()->withCount('products as product_count')->findOrFail($category);
        Gate::authorize('view', $record);

        return new MasterDataResource($record);
    }

    public function store(CategoryRequest $request): JsonResponse
    {
        Gate::authorize('create', Category::class);
        $data = $request->categoryData();
        try {
            $record = Category::create([...$data, 'status' => 'active']);
        } catch (QueryException $e) {
            // categories.name is still UNIQUE across organizations until migration 004
            throw DatabaseErrors::isDuplicate($e) ? ValidationException::withMessages(['name' => 'A category with this name already exists.']) : $e;
        }
        $this->audit->record('category_create', $request->user()->id, 'category', $record->id, $data['name']);

        return (new MasterDataResource($record->refresh()))->response()->setStatusCode(201);
    }

    public function update(CategoryRequest $request, int $category): MasterDataResource
    {
        $record = Category::query()->findOrFail($category);
        Gate::authorize('update', $record);
        $data = $request->categoryData();
        try {
            $record->fill($data)->save();
        } catch (QueryException $e) {
            throw DatabaseErrors::isDuplicate($e) ? ValidationException::withMessages(['name' => 'Another category already uses this name.']) : $e;
        }
        $this->audit->record('category_update', $request->user()->id, 'category', $record->id, $data['name']);

        return new MasterDataResource($record->refresh());
    }

    /** Legacy category_toggle: active <-> inactive, audited as category_active / category_inactive. */
    public function toggle(Request $request, int $category): MasterDataResource
    {
        $record = Category::query()->findOrFail($category);
        Gate::authorize('toggle', $record);
        $new = $record->status->value === 'active' ? 'inactive' : 'active';
        $record->update(['status' => $new]);
        $this->audit->record('category_'.$new, $request->user()->id, 'category', $record->id, $record->name);

        return new MasterDataResource($record->refresh());
    }
}
