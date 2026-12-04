<?php

namespace App\Models;

use App\Enums\CustomerStatus;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `customers`. Tenant-owned: scoped to the current organization (BelongsToOrganization).
 * Timestamps: created_at + updated_at.
 */
class Customer extends BaseModel
{
    use BelongsToOrganization;

    protected $table = 'customers';

    protected $fillable = [
        'customer_code',
        'full_name',
        'phone',
        'address',
        'credit_limit',
        'current_debt',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2',
            'current_debt' => 'decimal:2',
            'status' => CustomerStatus::class,
        ];
    }

    public function debts(): HasMany
    {
        return $this->hasMany(CustomerDebt::class, 'customer_id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'customer_id');
    }
}
