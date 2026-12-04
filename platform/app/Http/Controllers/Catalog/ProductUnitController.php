<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Inventory\UpdateUnitConversion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\UnitConversionRequest;
use App\Http\Resources\MasterDataResource;
use App\Models\ProductPriceHistory;
use App\Models\ProductUnit;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Unit conversion and price changes (W3; legacy settings_controller.php
 * `settings_unit_update`, settings_model.php `get_unit_change_history`).
 * Route middleware: auth:sanctum + tenant + can:settings.manage.
 */
class ProductUnitController extends Controller
{
    public function conversion(UnitConversionRequest $request, int $unit, UpdateUnitConversion $update): MasterDataResource
    {
        $record = UpdateUnitConversion::findUnit($unit) ?? throw new NotFoundHttpException('That selling unit was not found.');
        $record->load('product');
        Gate::authorize('updateConversion', $record);

        $saved = $update($unit, (int) $request->input('factor'), (float) $request->input('price'), (int) $request->user()->id, $request->reason());

        return new MasterDataResource($saved);
    }

    /** Legacy get_unit_change_history: newest first, `limit` 1–200 (default 30, the settings screen). */
    public function history(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewHistory', ProductUnit::class);
        $limit = max(1, min(200, (int) $request->query('limit', '30')));

        $rows = ProductPriceHistory::query()
            ->select('product_price_history.*', 'products.name as product_name', 'users.full_name as changed_by_name')
            ->join('products', 'products.id', '=', 'product_price_history.product_id')
            ->leftJoin('users', 'users.id', '=', 'product_price_history.changed_by')
            ->where('products.organization_id', TenantContext::current()->require())
            ->orderByDesc('product_price_history.id')
            ->limit($limit)
            ->get();

        return MasterDataResource::collection($rows);
    }
}
