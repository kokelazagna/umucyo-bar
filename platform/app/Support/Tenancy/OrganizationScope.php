<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Limits every query on a tenant-owned table to the current organization.
 * Throws when no organization is set (fail closed). Platform code that must
 * read across organizations (SUPER_ADMIN, B11) removes the scope explicitly.
 */
class OrganizationScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where($model->qualifyColumn('organization_id'), TenantContext::current()->require());
    }
}
