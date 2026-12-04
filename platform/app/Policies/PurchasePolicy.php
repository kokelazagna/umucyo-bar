<?php

namespace App\Policies;

use App\Models\Purchase;
use App\Models\User;
use App\Policies\Concerns\ChecksAbility;
use App\Policies\Concerns\ChecksOrganization;

/** Legacy purchase_controller.php:16 require_role(['manager', 'stock_manager']) (`purchases.manage`) + record ownership. */
class PurchasePolicy
{
    use ChecksAbility, ChecksOrganization;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'purchases.manage');
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'purchases.manage');
    }

    public function view(User $user, Purchase $purchase): bool
    {
        return $this->can($user, 'purchases.manage') && $this->inCurrentOrganization($purchase);
    }

    public function confirm(User $user, Purchase $purchase): bool
    {
        return $this->view($user, $purchase);
    }

    public function cancel(User $user, Purchase $purchase): bool
    {
        return $this->view($user, $purchase);
    }

    /** Legacy purchase_controller.php:30 `pay` (same roles; cash comes out of the till, P-024). */
    public function pay(User $user, Purchase $purchase): bool
    {
        return $this->view($user, $purchase);
    }
}
