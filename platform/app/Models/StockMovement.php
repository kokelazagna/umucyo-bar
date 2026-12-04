<?php

namespace App\Models;

use App\Enums\StockMovementType;
use App\Models\Concerns\AppendOnly;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `stock_movements`. Tenant-owned: scoped to the current organization (BelongsToOrganization). Append-only ledger: never updated or deleted.
 * Timestamps: created_at only (database default).
 */
class StockMovement extends BaseModel
{
    use AppendOnly, BelongsToOrganization;

    protected $table = 'stock_movements';

    public const UPDATED_AT = null;

    protected $fillable = [
        'product_id',
        'movement_type',
        'quantity_change',
        'balance_after',
        'unit_cost',
        'reference_type',
        'reference_id',
        'reason',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'movement_type' => StockMovementType::class,
            'quantity_change' => 'integer',
            'balance_after' => 'integer',
            'unit_cost' => 'decimal:4',
            'reference_id' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
