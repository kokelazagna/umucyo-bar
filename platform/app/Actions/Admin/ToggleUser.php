<?php

namespace App\Actions\Admin;

use App\Models\Membership;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Admin\Members;
use App\Support\Admin\PlanLimit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Legacy user_controller.php `user_toggle` (active <-> inactive), with K3
 * (P-054): one transaction, the active owner rows locked before the
 * last-owner check. Audit `user_active` / `user_inactive` as legacy.
 * B13 G6 (D-056): re-activating respects the plan's user limit.
 */
class ToggleUser
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(int $userId, User $actor): Membership
    {
        Members::find($userId); // 404 "User not found." before anything else

        return DB::transaction(function () use ($userId, $actor) {
            $owners = Members::lockActiveOwners();
            $member = Members::find($userId, lock: true);
            if ((int) $member->user_id === (int) $actor->id) {
                throw ValidationException::withMessages(['id' => ['You cannot deactivate your own account.']]);
            }
            $new = Members::status($member) === 'active' ? 'inactive' : 'active';
            if ($new === 'inactive' && $member->role->name === 'owner' && Members::otherActiveOwners($owners, $member->user_id) < 1) {
                throw ValidationException::withMessages(['id' => ['You cannot deactivate the last active owner.']]);
            }
            if ($new === 'active') {
                PlanLimit::assertSeatAvailable();
            }
            Members::apply($member, (int) $member->role_id, $new);
            $this->audit->record('user_'.$new, $actor->id, 'user', $member->user_id, $member->user->username);

            return Members::find($userId);
        });
    }
}
