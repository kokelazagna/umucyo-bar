<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;
use App\Policies\Concerns\ChecksAbility;
use App\Policies\Concerns\ChecksOrganization;

/**
 * Legacy customer_controller.php: list/store/update need manager or cashier
 * (:11, `customers.manage`), toggle needs manager (:24, `customers.toggle`),
 * and only a manager sets the credit limit and status (:161, `customers.credit`).
 */
class CustomerPolicy
{
    use ChecksAbility, ChecksOrganization;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'customers.manage');
    }

    public function view(User $user, Customer $customer): bool
    {
        return $this->can($user, 'customers.manage') && $this->inCurrentOrganization($customer);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'customers.manage');
    }

    public function update(User $user, Customer $customer): bool
    {
        return $this->view($user, $customer);
    }

    public function toggle(User $user, Customer $customer): bool
    {
        return $this->can($user, 'customers.toggle') && $this->inCurrentOrganization($customer);
    }

    /** Legacy debt_controller.php:10 require_role(['manager', 'cashier']) (`debts.pay`). */
    public function pay(User $user, Customer $customer): bool
    {
        return $this->can($user, 'debts.pay') && $this->inCurrentOrganization($customer);
    }

    /** Credit limit and status fields. Other roles keep the stored values, like legacy. */
    public function setCredit(User $user): bool
    {
        return $this->can($user, 'customers.credit');
    }
}
