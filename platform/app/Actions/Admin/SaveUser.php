<?php

namespace App\Actions\Admin;

use App\Models\Membership;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Admin\Members;
use App\Support\Admin\PlanLimit;
use App\Support\Admin\UserRules;
use App\Support\Catalog\DatabaseErrors;
use App\Support\Http\LegacyInput;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Legacy user_controller.php `user_save` (create or update a user of the
 * session organization), with K3 (P-054) and the B11 multi-organization rules
 * (P-052):
 * - the same rules, messages and audit rows as legacy;
 * - you cannot change your own role or status;
 * - the last-owner check runs with the active owner rows locked (V2);
 * - account fields (name, username, e-mail, phone, password) only from the
 *   user's home organization (V4); a new user's home is the session organization;
 * - in the home organization role and status are written to the membership and
 *   to `users` in one transaction (§5.2);
 * - B13 G6 (D-056): adding or re-activating a member respects the plan's
 *   user limit (PlanLimit, subscription row locked).
 */
class SaveUser
{
    public const NOT_HOME = 'This account is managed by its own organization.';

    public const LAST_OWNER = 'There must always be at least one active owner.';

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $in */
    public function __invoke(?int $userId, array $in, User $actor): Membership
    {
        $existing = $userId === null ? null : Members::find($userId);
        $isSelf = $existing !== null && (int) $existing->user_id === (int) $actor->id;

        $d = [
            'full_name' => LegacyInput::text($in, 'full_name'),
            'username' => LegacyInput::text($in, 'username'),
            'email' => LegacyInput::text($in, 'email'),
            'phone' => LegacyInput::text($in, 'phone'),
            'role_id' => (int) LegacyInput::text($in, 'role_id', '0'),
            'status' => LegacyInput::text($in, 'status', 'active'),
        ];
        if ($isSelf) { // you cannot change your own role or status (prevents locking yourself out)
            $d['role_id'] = (int) $existing->role_id;
            $d['status'] = Members::status($existing);
        }
        $password = is_string($in['password'] ?? null) ? $in['password'] : '';
        $password2 = is_string($in['password_confirmation'] ?? null) ? $in['password_confirmation'] : '';

        if ($existing !== null && ! Members::isHome($existing)) {
            $u = $existing->user;
            $changed = $d['full_name'] !== (string) $u->full_name || $d['username'] !== (string) $u->username
                || $d['email'] !== (string) $u->email || $d['phone'] !== (string) $u->phone || $password !== '' || $password2 !== '';
            abort_if($changed, 403, self::NOT_HOME);
        }

        $roles = Members::roles();
        $errors = UserRules::errors($d, $password, $password2, $existing === null, $roles);
        $excludeId = (int) ($existing?->user_id ?? 0);
        if ($d['email'] !== '' && Members::emailTaken($d['email'], $excludeId)) {
            $errors['email'][] = 'This email is already used by another user.';
        }
        if (Members::usernameTaken($d['username'], $excludeId)) {
            $errors['username'][] = 'This username is already taken.';
        }
        $hash = null;
        if (UserRules::passwordGiven($existing === null, $password, $password2) && ! isset($errors['password'])) {
            $hash = password_hash($password, PASSWORD_BCRYPT);
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $account = [
            'full_name' => $d['full_name'], 'username' => $d['username'],
            'email' => $d['email'] !== '' ? $d['email'] : null, 'phone' => $d['phone'] !== '' ? $d['phone'] : null,
        ];

        try {
            return $existing === null
                ? $this->create($account, $d, $hash, $roles, $actor)
                : $this->update($existing, $account, $d, $hash, $roles, $actor);
        } catch (QueryException $e) {
            if (DatabaseErrors::isDuplicate($e)) { // a parallel request took the username or e-mail
                throw ValidationException::withMessages(str_contains($e->getMessage(), 'email')
                    ? ['email' => ['This email is already used by another user.']]
                    : ['username' => ['This username is already taken.']]);
            }
            throw $e;
        }
    }

    private function create(array $account, array $d, string $hash, array $roles, User $actor): Membership
    {
        return DB::transaction(function () use ($account, $d, $hash, $roles, $actor) {
            $org = TenantContext::current()->require();
            if ($d['status'] === 'active') {
                PlanLimit::assertSeatAvailable();
            }
            $user = new User([...$account, 'role_id' => $d['role_id'], 'status' => $d['status']]);
            $user->forceFill(['organization_id' => $org, 'password_hash' => $hash])->save();

            $membership = new Membership(['joined_at' => now()]);
            $membership->forceFill(['organization_id' => $org, 'user_id' => $user->id]);
            $membership->setRelation('user', $user);
            Members::apply($membership, $d['role_id'], $d['status']);

            $this->audit->record('user_create', $actor->id, 'user', $user->id, $d['username'].' ('.$roles[$d['role_id']].')');

            return Members::find($user->id);
        });
    }

    private function update(Membership $existing, array $account, array $d, ?string $hash, array $roles, User $actor): Membership
    {
        return DB::transaction(function () use ($existing, $account, $d, $hash, $roles, $actor) {
            $owners = Members::lockActiveOwners();
            $current = Members::find($existing->user_id, lock: true);
            $wasOwner = $current->role->name === 'owner';
            $stillOwner = ($roles[$d['role_id']] ?? '') === 'owner';
            if ($wasOwner && (! $stillOwner || $d['status'] !== 'active') && Members::otherActiveOwners($owners, $current->user_id) < 1) {
                throw ValidationException::withMessages(['role_id' => [self::LAST_OWNER]]);
            }

            if ($d['status'] === 'active' && Members::status($current) !== 'active') {
                PlanLimit::assertSeatAvailable();
            }

            $user = $current->user;
            if (Members::isHome($current)) {
                $user->fill($account);
                if ($hash !== null) {
                    $user->forceFill(['password_hash' => $hash]);
                }
                $user->save();
            }
            $oldRole = $current->role->name;
            $oldRoleId = (int) $current->role_id;
            Members::apply($current, $d['role_id'], $d['status']);

            if ($oldRoleId !== $d['role_id']) {
                $this->audit->record('role_change', $actor->id, 'user', $user->id, $d['username'].': '.$oldRole.' -> '.$roles[$d['role_id']]);
            }
            if ($hash !== null) {
                $this->audit->record('password_reset', $actor->id, 'user', $user->id, $d['username']);
            }
            $this->audit->record('user_update', $actor->id, 'user', $user->id, $d['username']);

            return Members::find($user->id);
        });
    }
}
