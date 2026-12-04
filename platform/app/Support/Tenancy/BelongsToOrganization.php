<?php

namespace App\Support\Tenancy;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For models whose table carries `organization_id` (22 tables).
 *
 * - Reads: OrganizationScope (current organization only; fails closed).
 * - Inserts: `organization_id` always comes from TenantContext. A different
 *   value set in code is refused; `organization_id` is never fillable.
 * - Updates: `organization_id` can never change.
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(new OrganizationScope);

        static::creating(function (Model $model): void {
            $context = TenantContext::current();
            $given = $model->getAttribute('organization_id');

            if (! $context->has()) {
                if ($given === null && $model->allowsPlatformRows()) {
                    return; // e.g. a platform audit event (audit_logs.organization_id is nullable by design)
                }

                throw new TenantContextMissing;
            }

            if ($given !== null && (int) $given !== $context->require()) {
                throw new TenantViolation('Refused: a record cannot be created for another organization.');
            }

            $model->setAttribute('organization_id', $context->require());
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('organization_id')) {
                throw new TenantViolation('Refused: the organization of a record cannot change.');
            }
        });
    }

    /** Whether rows without an organization (platform events) may be created. */
    public function allowsPlatformRows(): bool
    {
        return false;
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }
}
