<?php

namespace App\Models;

use App\Enums\ActiveStatus;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `suppliers`. Tenant-owned: scoped to the current organization (BelongsToOrganization).
 * Timestamps: created_at + updated_at.
 */
class Supplier extends BaseModel
{
    use BelongsToOrganization;

    protected $table = 'suppliers';

    protected $fillable = [
        'supplier_code',
        'name',
        'business_name',
        'phone',
        'email',
        'address',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => ActiveStatus::class,
        ];
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'supplier_id');
    }
}
