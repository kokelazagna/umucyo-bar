<?php

namespace App\Models;

use App\Enums\SaleLineStatus;
use App\Models\Concerns\PreventsDeletion;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `sale_items`. No organization_id: reached through its scoped parent; Policies check the parent. Financial record: never deleted (cancelled instead).
 * Timestamps: no Eloquent timestamps (the table has its own date columns).
 */
class SaleItem extends BaseModel
{
    use PreventsDeletion;

    protected $table = 'sale_items';

    public $timestamps = false;

    protected $fillable = [
        'sale_id',
        'product_id',
        'unit_id',
        'quantity',
        'base_quantity',
        'unit_price',
        'unit_cost',
        'subtotal',
        'cost_total',
        'line_status',
        'order_item_id',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'base_quantity' => 'integer',
            'unit_price' => 'decimal:2',
            'unit_cost' => 'decimal:4',
            'subtotal' => 'decimal:2',
            'cost_total' => 'decimal:2',
            'line_status' => SaleLineStatus::class,
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'unit_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }
}
