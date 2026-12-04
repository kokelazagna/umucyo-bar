<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;
use App\Policies\Concerns\ChecksAbility;
use App\Policies\Concerns\ChecksOrganization;

/** Legacy expense_controller.php:11 require_role(['manager']) (`expenses.manage`) + record ownership. */
class ExpensePolicy
{
    use ChecksAbility, ChecksOrganization;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'expenses.manage');
    }

    public function view(User $user, Expense $expense): bool
    {
        return $this->can($user, 'expenses.manage') && $this->inCurrentOrganization($expense);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'expenses.manage');
    }
}
