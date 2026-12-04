<?php

namespace App\Models;

use App\Enums\DebtStatus;
use App\Models\Concerns\PreventsDeletion;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `customer_debts`. Tenant-owned: scoped to the current organization (BelongsToOrganization). Financial record: never deleted (cancelled instead).
 * Timestamps: created_at + updated_at.
 */
class CustomerDebt extends BaseModel
{
    use BelongsToOrganization, PreventsDeletion;

    protected $table = 'customer_debts';

    protected $fillable = [
        'customer_id',
        'sale_id',
        'original_amount',
        'paid_amount',
        'balance',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'original_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'balance' => 'decimal:2',
            'status' => DebtStatus::class,
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DebtPayment::class, 'customer_debt_id');
    }
}
