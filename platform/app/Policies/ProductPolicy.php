<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;
use App\Policies\Concerns\CatalogPolicy;

/** Legacy product_controller.php:13 (`catalog.manage`). */
class ProductPolicy extends CatalogPolicy
{
    public function view(User $user, Product $product): bool
    {
        return $this->owns($user, $product);
    }

    public function update(User $user, Product $product): bool
    {
        return $this->owns($user, $product);
    }

    public function toggle(User $user, Product $product): bool
    {
        return $this->owns($user, $product);
    }
}
