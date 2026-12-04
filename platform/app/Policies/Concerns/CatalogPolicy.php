<?php

namespace App\Policies\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Categories, products and suppliers: legacy category/product/supplier
 * controllers call require_role(['manager', 'stock_manager']) for every action
 * (ability `catalog.manage`). Record actions also need the record to belong to
 * the current organization.
 */
abstract class CatalogPolicy
{
    use ChecksAbility, ChecksOrganization;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'catalog.manage');
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'catalog.manage');
    }

    protected function owns(User $user, Model $record): bool
    {
        return $this->can($user, 'catalog.manage') && $this->inCurrentOrganization($record);
    }
}
