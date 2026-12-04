<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToOrganization;

/**
 * Table `locations`. Tenant-owned: scoped to the current organization (BelongsToOrganization).
 * Timestamps: created_at only (database default).
 */
class Location extends BaseModel
{
    use BelongsToOrganization;

    protected $table = 'locations';

    public const UPDATED_AT = null;

    protected $fillable = [
        'name',
        'code',
        'address',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }
}
