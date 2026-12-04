<?php

namespace App\Models;

use App\Enums\ActiveStatus;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `products`. Tenant-owned: scoped to the current organization (BelongsToOrganization).
 * Timestamps: created_at + updated_at.
 */
class Product extends BaseModel
{
    use BelongsToOrganization;

    protected $table = 'products';

    protected $fillable = [
        'product_code',
        'category_id',
        'name',
        'brand',
        'barcode',
        'base_unit',
        'purchase_price',
        'avg_cost',
        'selling_price',
        'quantity_in_stock',
        'min_stock',
        'expiry_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'avg_cost' => 'decimal:4',
            'selling_price' => 'decimal:2',
            'quantity_in_stock' => 'integer',
            'min_stock' => 'integer',
            'expiry_date' => 'date',
            'status' => ActiveStatus::class,
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class, 'product_id');
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'product_id');
    }

    public function priceHistory(): HasMany
    {
        return $this->hasMany(ProductPriceHistory::class, 'product_id');
    }
}
