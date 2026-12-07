<?php

namespace App\Policies;

use App\Models\BarTable;
use App\Models\User;
use App\Policies\Concerns\ChecksAbility;
use App\Policies\Concerns\ChecksOrganization;

/**
 * Tables have no organization_id: ownership is checked through the area.
 */
class BarTablePolicy
{
    use ChecksAbility, ChecksOrganization;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'tables.serve') || $this->can($user, 'settings.manage');
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'settings.manage');
    }

    public function update(User $user, BarTable $table): bool
    {
        return $this->can($user, 'settings.manage') && $table->area !== null && $this->inCurrentOrganization($table->area);
    }
}
