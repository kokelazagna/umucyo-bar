<?php

namespace App\Models;

use App\Enums\PlatformAdminStatus;
use App\Models\Concerns\PreventsDeletion;
use App\Support\Database\GuardedBuilder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Table `platform_admins` (B3 M2, D-010, P-017): the dedicated SUPER_ADMIN
 * identity, authenticated by the separate `platform` guard. Unrelated to
 * organizations, `users` and `roles`; tenant sessions can never become one.
 * Created only by `umucyo:platform-admin:create`; disabled, never deleted.
 */
class PlatformAdmin extends Authenticatable
{
    use PreventsDeletion;

    protected $table = 'platform_admins';

    protected $authPasswordName = 'password_hash';

    /** status/disabled_at/created_by change only through explicit code, never mass assignment. */
    protected $fillable = [
        'full_name',
        'username',
        'email',
    ];

    protected $hidden = [
        'password_hash',
    ];

    protected function casts(): array
    {
        return [
            'status' => PlatformAdminStatus::class,
            'last_login_at' => 'datetime',
            'disabled_at' => 'datetime',
        ];
    }

    public function newEloquentBuilder($query): GuardedBuilder
    {
        return new GuardedBuilder($query);
    }

    /** The table has no remember_token column. */
    public function getRememberTokenName()
    {
        return '';
    }

    public function isActive(): bool
    {
        return $this->status === PlatformAdminStatus::Active;
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'created_by');
    }
}
