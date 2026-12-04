<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;
use App\Policies\Concerns\CatalogPolicy;

/** Legacy category_controller.php:10 (`catalog.manage`). */
class CategoryPolicy extends CatalogPolicy
{
    public function view(User $user, Category $category): bool
    {
        return $this->owns($user, $category);
    }

    public function update(User $user, Category $category): bool
    {
        return $this->owns($user, $category);
    }

    public function toggle(User $user, Category $category): bool
    {
        return $this->owns($user, $category);
    }
}
