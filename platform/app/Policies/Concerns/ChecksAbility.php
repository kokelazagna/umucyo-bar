<?php

namespace App\Policies\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Role half of every tenant Policy: the B3 Gate for the ability, evaluated
 * against the user's CURRENT membership (App\Support\Auth\Abilities).
 */
trait ChecksAbility
{
    protected function can(User $user, string $ability): bool
    {
        return Gate::forUser($user)->allows($ability);
    }
}
