<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table `roles`. Platform-wide (not tenant-owned).
 * Timestamps: created_at only (database default).
 */
class Role extends BaseModel
{
    use HasFactory;

    protected $table = 'roles';

    public const UPDATED_AT = null;

    protected $fillable = [
        'name',
        'description',
    ];

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role_id');
    }
}
