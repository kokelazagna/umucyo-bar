<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `product_price_history`. No organization_id: reached through its scoped parent; Policies check the parent. Append-only ledger: never updated or deleted.
 * Timestamps: no Eloquent timestamps (the table has its own date columns).
 */
class ProductPriceHistory extends BaseModel
{
    use AppendOnly;

    protected $table = 'product_price_history';

    public $timestamps = false;

    protected $fillable = [
        'product_id',
        'unit_id',
        'unit_name',
        'conversion_factor',
        'selling_price',
        'previous_factor',
        'previous_price',
        'change_kind',
        'reason',
        'changed_by',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'conversion_factor' => 'integer',
            'selling_price' => 'decimal:2',
            'previous_factor' => 'integer',
            'previous_price' => 'decimal:2',
            'changed_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'unit_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
