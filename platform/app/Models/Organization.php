<?php

namespace App\Models;

use App\Enums\OrganizationStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `organizations`. Platform-wide (not tenant-owned).
 * Timestamps: created_at only (database default).
 */
class Organization extends BaseModel
{
    use HasFactory;

    protected $table = 'organizations';

    public const UPDATED_AT = null;

    protected $fillable = [
        'name',
        'slug',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrganizationStatus::class,
        ];
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class, 'organization_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'organization_id');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class, 'organization_id');
    }
}
