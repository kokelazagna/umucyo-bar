<?php

namespace App\Policies;

use App\Models\User;
use App\Policies\Concerns\ChecksAbility;

/** Legacy stock_controller.php:12 (`stock.manage`); movements are read-only (append-only ledger). */
class StockMovementPolicy
{
    use ChecksAbility;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'stock.manage');
    }
}
