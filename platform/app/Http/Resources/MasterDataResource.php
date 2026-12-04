<?php

namespace App\Http\Resources;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Models\ProductUnit;
use App\Models\Supplier;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * JSON shape of the B4 master data records. Money stays a 2-decimal string
 * (never a float). organization_id is not exposed: it always equals the
 * session organization.
 *
 * @property Model $resource
 */
class MasterDataResource extends JsonResource
{
    private const FIELDS = [
        Category::class => ['id', 'name', 'description', 'status', 'created_at', 'updated_at'],
        Product::class => ['id', 'product_code', 'category_id', 'name', 'brand', 'barcode', 'base_unit', 'purchase_price',
            'avg_cost', 'selling_price', 'quantity_in_stock', 'min_stock', 'expiry_date', 'status', 'created_at', 'updated_at'],
        ProductUnit::class => ['id', 'product_id', 'unit_name', 'conversion_factor', 'selling_price', 'is_base'],
        ProductPriceHistory::class => ['id', 'product_id', 'unit_id', 'unit_name', 'conversion_factor', 'selling_price',
            'previous_factor', 'previous_price', 'change_kind', 'reason', 'changed_by', 'changed_at'],
        Supplier::class => ['id', 'supplier_code', 'name', 'business_name', 'phone', 'email', 'address', 'status', 'created_at', 'updated_at'],
        Customer::class => ['id', 'customer_code', 'full_name', 'phone', 'address', 'credit_limit', 'current_debt', 'status', 'created_at', 'updated_at'],
    ];

    /** Extra computed columns (withCount/withSum/joins) passed through when present. */
    private const EXTRA = ['product_count', 'category_name', 'product_name', 'changed_by_name',
        'purchase_count', 'total_purchased', 'outstanding'];

    public function toArray(Request $request): array
    {
        $model = $this->resource;
        $out = [];
        foreach (self::FIELDS[$model::class] ?? [] as $field) {
            $value = $model->getAttribute($field);
            $out[$field] = match (true) {
                $value instanceof BackedEnum => $value->value,
                $value instanceof \DateTimeInterface => $field === 'expiry_date' ? $value->format('Y-m-d') : $value->format('Y-m-d H:i:s'),
                default => $value,
            };
        }
        foreach (self::EXTRA as $field) {
            if (array_key_exists($field, $model->getAttributes())) {
                $out[$field] = $model->getAttributes()[$field];
            }
        }
        if ($model instanceof Product && $model->relationLoaded('units')) {
            $out['units'] = self::collection($model->units)->toArray($request);
        }

        return $out;
    }
}
