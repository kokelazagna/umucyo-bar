<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;
use App\Policies\Concerns\ChecksAbility;
use App\Policies\Concerns\ChecksOrganization;

/**
 * Legacy pos_controller.php:14 (`pos.sell`: manager, cashier),
 * sale_controller.php:11 (`sales.view`: manager, cashier) and :18
 * (`sales.cancel`: manager). The owner always passes.
 */
class SalePolicy
{
    use ChecksAbility, ChecksOrganization;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'sales.view');
    }

    public function view(User $user, Sale $sale): bool
    {
        return $this->can($user, 'sales.view') && $this->inCurrentOrganization($sale);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'pos.sell');
    }

    public function cancel(User $user, Sale $sale): bool
    {
        return $this->can($user, 'sales.cancel') && $this->inCurrentOrganization($sale);
    }
}
