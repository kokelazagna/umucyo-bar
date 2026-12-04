<?php

namespace App\Models;

use App\Enums\OrderItemState;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `order_items`. Tenant-owned: scoped to the current organization (BelongsToOrganization).
 * Timestamps: no Eloquent timestamps (the table has its own date columns).
 */
class OrderItem extends BaseModel
{
    use BelongsToOrganization;

    protected $table = 'order_items';

    public $timestamps = false;

    protected $fillable = [
        'order_id',
        'product_id',
        'unit_id',
        'conversion_factor_snapshot',
        'unit_price_snapshot',
        'unit_cost_snapshot',
        'quantity',
        'base_quantity',
        'state',
        'served_at',
        'served_by',
    ];

    protected function casts(): array
    {
        return [
            'conversion_factor_snapshot' => 'integer',
            'unit_price_snapshot' => 'decimal:2',
            'unit_cost_snapshot' => 'decimal:4',
            'quantity' => 'integer',
            'base_quantity' => 'integer',
            'state' => OrderItemState::class,
            'served_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'unit_id');
    }

    public function servedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'served_by');
    }
}
