<?php

namespace App\Policies;

use App\Models\TableSession;
use App\Models\User;
use App\Policies\Concerns\ChecksAbility;
use App\Policies\Concerns\ChecksOrganization;
use App\Support\Tables\WaiterTables;

/**
 * Legacy table_controller.php:42 (manager, cashier) and :61-69 (`tables.manage`: manager —
 * void, transfer, merge). D-102 split the first one: `tables.order` (manager, cashier,
 * waiter — floor, open, draft rounds, serve) and `tables.serve` (manager, cashier — settle,
 * close). The owner always passes. D-105: a waiter only sees and orders on their own tables.
 */
class TableSessionPolicy
{
    use ChecksAbility, ChecksOrganization;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'tables.order');
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'tables.order');
    }

    public function view(User $user, TableSession $session): bool
    {
        return $this->can($user, 'tables.order') && $this->inCurrentOrganization($session) && $this->onOwnTable($user, $session);
    }

    /** Draft rounds and serving (sending) a round. */
    public function order(User $user, TableSession $session): bool
    {
        return $this->can($user, 'tables.order') && $this->inCurrentOrganization($session) && $this->onOwnTable($user, $session);
    }

    /** The payment side: settle and close. */
    public function serve(User $user, TableSession $session): bool
    {
        return $this->can($user, 'tables.serve') && $this->inCurrentOrganization($session);
    }

    public function manage(User $user, TableSession $session): bool
    {
        return $this->can($user, 'tables.manage') && $this->inCurrentOrganization($session);
    }

    /**
     * D-105: a member without `tables.serve` (the waiter) works only on their tables, or on a tab
     * assigned to them (a waiter moved off an area keeps the tabs they already serve).
     */
    private function onOwnTable(User $user, TableSession $session): bool
    {
        return $this->can($user, 'tables.serve')
            || (int) $session->assigned_waiter_id === (int) $user->id
            || WaiterTables::owns((int) $user->id, (int) $session->table_id);
    }
}
