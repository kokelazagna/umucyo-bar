<?php

namespace App\Support\Tenancy;

use App\Models\Membership;

/**
 * The membership resolved for this request by EnsureActiveMembership, from
 * the session only. Scoped singleton: empty for every new request/job.
 */
final class CurrentMembership
{
    private ?Membership $membership = null;

    public static function current(): self
    {
        return app(self::class);
    }

    public function set(Membership $membership): void
    {
        $this->membership = $membership;
    }

    public function get(): ?Membership
    {
        return $this->membership;
    }

    /** The role name in the current organization (role must be loaded). */
    public function role(): ?string
    {
        return $this->membership?->role?->name;
    }
}
