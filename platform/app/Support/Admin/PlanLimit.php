<?php

namespace App\Support\Admin;

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * B13 G6 (D-056): the plan's user limit. Counts the organization's active
 * members (membership and user both active). Called inside the transaction
 * that adds or re-activates a member: the subscription row is locked, so two
 * parallel requests cannot both take the last seat. No subscription or no
 * limit = no check.
 */
final class PlanLimit
{
    public const USERS = 'Your plan allows %d active users. Deactivate a user or ask Umucyo Bar support to change the plan.';

    public static function activeUsers(int $organizationId): int
    {
        return DB::table('organization_user as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.organization_id', $organizationId)->where('m.status', 'active')->where('u.status', 'active')->count();
    }

    public static function assertSeatAvailable(): void
    {
        $org = TenantContext::current()->require();
        $max = DB::table('organization_subscriptions as s')->join('plans as p', 'p.id', '=', 's.plan_id')
            ->where('s.organization_id', $org)->lockForUpdate()->value('p.max_users');
        if ($max !== null && self::activeUsers($org) >= (int) $max) {
            throw ValidationException::withMessages(['plan' => [sprintf(self::USERS, (int) $max)]]);
        }
    }
}
