<?php

namespace App\Policies;

use App\Models\User;
use App\Policies\Concerns\ChecksAbility;

/** Legacy stock_controller.php:12 require_role(['manager', 'stock_manager']) (`stock.manage`). */
class StockAdjustmentPolicy
{
    use ChecksAbility;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'stock.manage');
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'stock.manage');
    }
}
