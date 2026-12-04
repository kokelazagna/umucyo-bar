<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `bar_areas`. Tenant-owned: scoped to the current organization (BelongsToOrganization).
 * Timestamps: created_at only (database default).
 */
class BarArea extends BaseModel
{
    use BelongsToOrganization;

    protected $table = 'bar_areas';

    public const UPDATED_AT = null;

    protected $fillable = [
        'name',
        'sort_order',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function tables(): HasMany
    {
        return $this->hasMany(BarTable::class, 'area_id');
    }
}
