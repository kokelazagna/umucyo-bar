<?php

namespace App\Models;

use App\Enums\StockAdjustmentDirection;
use App\Enums\StockAdjustmentType;
use App\Models\Concerns\AppendOnly;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `stock_adjustments`. Tenant-owned: scoped to the current organization (BelongsToOrganization). Append-only ledger: never updated or deleted.
 * Timestamps: created_at only (database default).
 */
class StockAdjustment extends BaseModel
{
    use AppendOnly, BelongsToOrganization;

    protected $table = 'stock_adjustments';

    public const UPDATED_AT = null;

    protected $fillable = [
        'product_id',
        'adjustment_type',
        'direction',
        'base_quantity',
        'reason',
        'adjusted_by',
    ];

    protected function casts(): array
    {
        return [
            'adjustment_type' => StockAdjustmentType::class,
            'direction' => StockAdjustmentDirection::class,
            'base_quantity' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function adjustedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adjusted_by');
    }
}
