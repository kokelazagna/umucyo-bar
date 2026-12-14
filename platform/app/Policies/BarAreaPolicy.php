<?php

namespace App\Policies;

use App\Models\BarArea;
use App\Models\User;
use App\Policies\Concerns\ChecksAbility;
use App\Policies\Concerns\ChecksOrganization;

/**
 * Service areas: read by everyone on the floor (`tables.order`, D-102), managed in
 * settings (legacy settings_controller.php:13, `settings.manage`).
 */
class BarAreaPolicy
{
    use ChecksAbility, ChecksOrganization;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'tables.order') || $this->can($user, 'settings.manage');
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'settings.manage');
    }

    public function update(User $user, BarArea $area): bool
    {
        return $this->can($user, 'settings.manage') && $this->inCurrentOrganization($area);
    }
}
