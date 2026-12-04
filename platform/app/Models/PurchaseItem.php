<?php

namespace App\Models;

use App\Models\Concerns\PreventsDeletion;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `purchase_items`. No organization_id: reached through its scoped parent; Policies check the parent. Financial record: never deleted (cancelled instead).
 * Timestamps: no Eloquent timestamps (the table has its own date columns).
 */
class PurchaseItem extends BaseModel
{
    use PreventsDeletion;

    protected $table = 'purchase_items';

    public $timestamps = false;

    protected $fillable = [
        'purchase_id',
        'product_id',
        'unit_id',
        'quantity',
        'base_quantity',
        'unit_cost',
        'cost_per_base_unit',
        'total_cost',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'base_quantity' => 'integer',
            'unit_cost' => 'decimal:2',
            'cost_per_base_unit' => 'decimal:4',
            'total_cost' => 'decimal:2',
        ];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class, 'purchase_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'unit_id');
    }
}
