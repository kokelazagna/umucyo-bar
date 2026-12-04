<?php

namespace App\Models;

use App\Enums\PurchaseStatus;
use App\Models\Concerns\PreventsDeletion;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `purchases`. Tenant-owned: scoped to the current organization (BelongsToOrganization). Financial record: never deleted (cancelled instead).
 * Timestamps: created_at + updated_at.
 */
class Purchase extends BaseModel
{
    use BelongsToOrganization, PreventsDeletion;

    protected $table = 'purchases';

    protected $fillable = [
        'reference_no',
        'supplier_id',
        'purchase_date',
        'total_cost',
        'amount_paid',
        'balance',
        'status',
        'notes',
        'created_by',
        'confirmed_by',
        'confirmed_at',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'total_cost' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'balance' => 'decimal:2',
            'status' => PurchaseStatus::class,
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class, 'purchase_id');
    }
}
