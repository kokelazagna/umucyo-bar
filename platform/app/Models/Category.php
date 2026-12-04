<?php

namespace App\Models;

use App\Enums\ActiveStatus;
use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `categories`. Tenant-owned: scoped to the current organization (BelongsToOrganization).
 * Timestamps: created_at + updated_at.
 */
class Category extends BaseModel
{
    use BelongsToOrganization;

    protected $table = 'categories';

    protected $fillable = [
        'name',
        'description',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => ActiveStatus::class,
        ];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }
}
