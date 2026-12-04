<?php

namespace App\Models;

use App\Enums\SaleStatus;
use App\Models\Concerns\PreventsDeletion;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `sales`. Tenant-owned: scoped to the current organization (BelongsToOrganization). Financial record: never deleted (cancelled instead).
 * Timestamps: created_at only (database default).
 */
class Sale extends BaseModel
{
    use BelongsToOrganization, PreventsDeletion;

    protected $table = 'sales';

    public const UPDATED_AT = null;

    protected $fillable = [
        'receipt_no',
        'customer_id',
        'cash_session_id',
        'sale_date',
        'table_session_id',
        'subtotal',
        'discount',
        'total_amount',
        'amount_paid',
        'credit_amount',
        'status',
        'sold_by',
        'discount_by',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'sale_date' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'credit_amount' => 'decimal:2',
            'status' => SaleStatus::class,
            'cancelled_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
    }

    public function tableSession(): BelongsTo
    {
        return $this->belongsTo(TableSession::class, 'table_session_id');
    }

    public function soldBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sold_by');
    }

    public function discountBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discount_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class, 'sale_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'sale_id');
    }
}
