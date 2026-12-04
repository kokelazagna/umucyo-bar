<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `product_units`. No organization_id: reached through its scoped parent; Policies check the parent.
 * Timestamps: created_at only (database default).
 */
class ProductUnit extends BaseModel
{
    protected $table = 'product_units';

    public const UPDATED_AT = null;

    protected $fillable = [
        'product_id',
        'unit_name',
        'conversion_factor',
        'selling_price',
        'is_base',
    ];

    protected function casts(): array
    {
        return [
            'conversion_factor' => 'integer',
            'selling_price' => 'decimal:2',
            'is_base' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
