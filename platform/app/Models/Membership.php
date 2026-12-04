<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use App\Enums\OrganizationStatus;
use App\Models\Concerns\PreventsDeletion;
use Database\Factories\MembershipFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `organization_user` (B3 M1, P-006): a user's role in one organization.
 *
 * Not globally scoped: memberships are read BEFORE a tenant context exists,
 * to decide which context the session may use. Every lookup is therefore
 * restricted to the authenticated user (`forUser`). `organization_id` and
 * `user_id` are never mass-assignable. Memberships are suspended, never deleted.
 * Timestamps: created_at + updated_at.
 */
class Membership extends BaseModel
{
    /** @use HasFactory<MembershipFactory> */
    use HasFactory, PreventsDeletion;

    protected $table = 'organization_user';

    protected $fillable = [
        'role_id',
        'status',
        'invited_by',
        'joined_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => MembershipStatus::class,
            'joined_at' => 'datetime',
        ];
    }

    /** @param Builder<Membership> $query */
    public function scopeForUser(Builder $query, User $user): void
    {
        $query->where($this->qualifyColumn('user_id'), $user->getKey());
    }

    /** Active membership in an active organization (organization must be loaded). */
    public function isUsable(): bool
    {
        return $this->status === MembershipStatus::Active
            && $this->organization->status === OrganizationStatus::Active;
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
