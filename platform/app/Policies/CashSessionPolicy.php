<?php

namespace App\Policies;

use App\Models\CashSession;
use App\Models\User;
use App\Policies\Concerns\ChecksAbility;
use App\Policies\Concerns\ChecksOrganization;

/**
 * Legacy cash_controller.php: the till (list, view, open, close) needs manager
 * or cashier (:10, `cash.operate`); deposits and owner withdrawals need a
 * manager (:21, :24, `cash.deposit_withdraw`). Owner always.
 */
class CashSessionPolicy
{
    use ChecksAbility, ChecksOrganization;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'cash.operate');
    }

    public function view(User $user, CashSession $session): bool
    {
        return $this->can($user, 'cash.operate') && $this->inCurrentOrganization($session);
    }

    public function open(User $user): bool
    {
        return $this->can($user, 'cash.operate');
    }

    public function close(User $user, CashSession $session): bool
    {
        return $this->view($user, $session);
    }

    public function move(User $user, CashSession $session): bool
    {
        return $this->can($user, 'cash.deposit_withdraw') && $this->inCurrentOrganization($session);
    }
}
