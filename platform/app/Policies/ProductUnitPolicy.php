<?php

namespace App\Policies;

use App\Models\ProductUnit;
use App\Models\User;
use App\Policies\Concerns\ChecksAbility;
use App\Policies\Concerns\ChecksOrganization;

/**
 * Unit conversion and price changes (W3): legacy settings_controller.php:13
 * require_role(['manager']) → ability `settings.manage`. product_units has no
 * organization_id, so ownership is checked through the parent product.
 */
class ProductUnitPolicy
{
    use ChecksAbility, ChecksOrganization;

    public function viewHistory(User $user): bool
    {
        return $this->can($user, 'settings.manage');
    }

    public function updateConversion(User $user, ProductUnit $unit): bool
    {
        return $this->can($user, 'settings.manage')
            && $unit->relationLoaded('product')
            && $unit->product !== null
            && $this->inCurrentOrganization($unit->product);
    }
}
