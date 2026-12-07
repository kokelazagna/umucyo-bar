<?php

namespace App\Policies;

use App\Models\TableSession;
use App\Models\User;
use App\Policies\Concerns\ChecksAbility;
use App\Policies\Concerns\ChecksOrganization;

/**
 * Legacy table_controller.php:42 (`tables.serve`: manager, cashier — floor,
 * open, rounds, serve, settle, close) and :61-69 (`tables.manage`: manager —
 * void, transfer, merge). The owner always passes.
 */
class TableSessionPolicy
{
    use ChecksAbility, ChecksOrganization;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'tables.serve');
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'tables.serve');
    }

    public function view(User $user, TableSession $session): bool
    {
        return $this->can($user, 'tables.serve') && $this->inCurrentOrganization($session);
    }

    public function serve(User $user, TableSession $session): bool
    {
        return $this->can($user, 'tables.serve') && $this->inCurrentOrganization($session);
    }

    public function manage(User $user, TableSession $session): bool
    {
        return $this->can($user, 'tables.manage') && $this->inCurrentOrganization($session);
    }
}
