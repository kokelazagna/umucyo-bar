<?php

namespace App\Models;

use App\Enums\ActiveStatus;
use App\Models\Concerns\PreventsDeletion;
use App\Support\Database\GuardedBuilder;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Table `users`, mapped to the legacy columns (`full_name`, `password_hash`,
 * `status`). Users are deactivated, never deleted.
 *
 * Not globally scoped: a login looks a user up by its globally unique
 * username (D-013/P-009) before any organization context exists, and with
 * `organization_user` (P-006, B3) one user may belong to several
 * organizations. `organization_id` is the legacy default organization and is
 * never mass-assignable. Login itself is B3.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, PreventsDeletion;

    protected $table = 'users';

    /** The legacy password column (password_hash()/password_verify()). */
    protected $authPasswordName = 'password_hash';

    protected $fillable = [
        'role_id',
        'full_name',
        'username',
        'email',
        'phone',
        'status',
    ];

    protected $hidden = [
        'password_hash',
    ];

    protected function casts(): array
    {
        return [
            'status' => ActiveStatus::class,
            'last_login_at' => 'datetime',
        ];
    }

    public function newEloquentBuilder($query): GuardedBuilder
    {
        return new GuardedBuilder($query);
    }

    /** The legacy table has no remember_token column. */
    public function getRememberTokenName()
    {
        return '';
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class, 'user_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }
}
