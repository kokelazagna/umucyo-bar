<?php

namespace App\Support\Admin;

use App\Enums\MembershipStatus;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The members of the session organization (B11, P-052).
 *
 * A user's role and status in an organization are held by the membership. In
 * the user's HOME organization (`users.organization_id`, the one the legacy app
 * knows) `users.role_id` / `users.status` carry the same values and are written
 * together with the membership (design §5.2); there the legacy `users.status`
 * decides. Status words follow the legacy screen: active / inactive
 * (membership `suspended` = inactive).
 */
final class Members
{
    /** @return Builder<Membership> members of the session organization */
    public static function query(): Builder
    {
        return Membership::query()->where('organization_user.organization_id', TenantContext::current()->require());
    }

    /** The membership of user $userId in the session organization, or 404 "User not found.". */
    public static function find(int $userId, bool $lock = false): Membership
    {
        $query = self::query()->where('organization_user.user_id', $userId)->with(['user', 'role']);
        $membership = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_if($membership === null, 404, 'User not found.');
        if ($lock) {
            // a locking read sees the latest committed row; the eager load above is a plain read
            $membership->setRelation('user', User::query()->lockForUpdate()->findOrFail($membership->user_id));
        }

        return $membership;
    }

    public static function isHome(Membership $m): bool
    {
        return (int) $m->user->organization_id === (int) $m->organization_id;
    }

    /** active / inactive as the legacy screen shows it. */
    public static function status(Membership $m): string
    {
        if (self::isHome($m)) {
            return $m->user->status->value;
        }

        // Another organization's account: only the membership is managed here
        // (the account's own status is shown apart, `account_status`).
        return $m->status === MembershipStatus::Active ? 'active' : 'inactive';
    }

    /** Writes role and status: the membership, and in the home organization also the users row. */
    public static function apply(Membership $m, int $roleId, string $status): void
    {
        $m->fill(['role_id' => $roleId, 'status' => $status === 'active' ? MembershipStatus::Active : MembershipStatus::Suspended])->save();
        if (self::isHome($m)) {
            $m->user->fill(['role_id' => $roleId, 'status' => $status])->save();
        }
    }

    /**
     * K3/V2: locks the organization's active owner rows (membership and user)
     * until the end of the transaction and returns their user ids. The legacy app
     * locks the same users rows, so both apps check the last owner one after the other.
     *
     * Count the owners from THIS result: it is a locking read and sees the latest
     * committed rows. A plain SELECT later in the same transaction may still see the
     * snapshot from before a concurrent change was committed (REPEATABLE READ), which
     * let two owners deactivate each other (found by AdminConcurrencyTest).
     *
     * @return list<int>
     */
    public static function lockActiveOwners(): array
    {
        return array_map(fn ($r) => (int) $r->user_id,
            DB::select(self::activeOwnersSql().' FOR UPDATE', [TenantContext::current()->require(), self::ownerRoleId()]));
    }

    /** @param  list<int>  $lockedOwners  the result of lockActiveOwners() */
    public static function otherActiveOwners(array $lockedOwners, int $excludeUserId): int
    {
        return count(array_diff($lockedOwners, [$excludeUserId]));
    }

    private static function activeOwnersSql(): string
    {
        return "SELECT m.user_id FROM organization_user m JOIN users u ON u.id = m.user_id
                 WHERE m.organization_id = ? AND m.role_id = ? AND m.status = 'active' AND u.status = 'active'";
    }

    public static function ownerRoleId(): int
    {
        return (int) Role::query()->where('name', 'owner')->value('id');
    }

    /** @return array<int, string> role id => name, legacy get_roles order */
    public static function roles(): array
    {
        return Role::query()->orderBy('id')->pluck('name', 'id')->all();
    }

    /** The JSON of one member. Never the password hash. */
    public static function toArray(Membership $m): array
    {
        $u = $m->user;

        return [
            'id' => $u->id,
            'full_name' => $u->full_name,
            'username' => $u->username,
            'email' => $u->email,
            'phone' => $u->phone,
            'role_id' => $m->role_id,
            'role' => $m->role->name,
            'status' => self::status($m),
            'account_status' => $u->status->value,
            'home' => self::isHome($m), // account fields are managed by this organization
            'last_login_at' => $u->last_login_at?->format('Y-m-d H:i:s'),
            'created_at' => $u->created_at?->format('Y-m-d H:i:s'),
        ];
    }

    public static function emailTaken(string $email, int $excludeId): bool
    {
        return User::query()->where('email', $email)->where('id', '<>', $excludeId)->exists();
    }

    public static function usernameTaken(string $username, int $excludeId): bool
    {
        return User::query()->where('username', $username)->where('id', '<>', $excludeId)->exists();
    }
}
