<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Models\Concerns\PreventsDeletion;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table `organization_subscriptions` (B13 G6, D-056): one row per
 * organization, written only by SUPER_ADMIN (platform guard). The status is
 * informational: access is blocked only by organization suspension. Tenant
 * reads go through an explicit `organization_id` of the session context.
 */
class OrganizationSubscription extends BaseModel
{
    use PreventsDeletion;

    public const STATUSES = ['trial', 'active', 'past_due', 'cancelled'];

    protected $table = 'organization_subscriptions';

    /** organization_id and updated_by are set explicitly, never mass-assigned. */
    protected $fillable = ['plan_id', 'status', 'trial_ends_at', 'current_period_ends_at', 'notes'];

    protected function casts(): array
    {
        return ['status' => SubscriptionStatus::class, 'trial_ends_at' => 'date:Y-m-d', 'current_period_ends_at' => 'date:Y-m-d'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'updated_by');
    }

    public static function summary(?self $s, int $activeUsers): ?array
    {
        if ($s === null) {
            return null;
        }

        return [
            'plan' => ['id' => (int) $s->plan->id, 'code' => $s->plan->code, 'name' => $s->plan->name,
                'max_users' => $s->plan->max_users, 'max_locations' => $s->plan->max_locations, 'status' => $s->plan->status->value],
            'status' => $s->status->value,
            'trial_ends_at' => $s->trial_ends_at?->format('Y-m-d'),
            'current_period_ends_at' => $s->current_period_ends_at?->format('Y-m-d'),
            'notes' => $s->notes,
            'usage' => ['active_users' => $activeUsers],
            'updated_at' => $s->updated_at?->format('Y-m-d H:i:s'),
        ];
    }
}
