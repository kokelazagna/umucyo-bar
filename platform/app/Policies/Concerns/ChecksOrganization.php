<?php

namespace App\Policies\Concerns;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Ownership half of every tenant Policy (TENANCY_ARCHITECTURE §2 layer 3):
 * the record belongs to the current organization. Policies combine it with
 * the role ability (Gate). Child models without organization_id are checked
 * through their parent (B4+ Policies pass the parent).
 */
trait ChecksOrganization
{
    protected function inCurrentOrganization(Model $record): bool
    {
        $current = TenantContext::current()->id();

        return $current !== null
            && $record->getAttribute('organization_id') !== null
            && (int) $record->getAttribute('organization_id') === $current;
    }
}
