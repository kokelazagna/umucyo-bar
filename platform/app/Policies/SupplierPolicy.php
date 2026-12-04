<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;
use App\Policies\Concerns\CatalogPolicy;

/** Legacy supplier_controller.php:12 (`catalog.manage`). */
class SupplierPolicy extends CatalogPolicy
{
    public function view(User $user, Supplier $supplier): bool
    {
        return $this->owns($user, $supplier);
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $this->owns($user, $supplier);
    }

    public function toggle(User $user, Supplier $supplier): bool
    {
        return $this->owns($user, $supplier);
    }
}
