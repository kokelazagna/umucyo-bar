<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Keeps `organization_user` in step with the legacy `users` table during the
 * coexistence (P-018): the legacy app keeps creating users and changing roles
 * without knowing about memberships.
 *
 * - Adds the missing membership for each user's legacy organization and role
 *   (the M1 backfill statement; idempotent).
 * - REPORTS role differences between `users.role_id` and that membership; it
 *   never changes or deletes an existing membership.
 *
 * Copy databases only (AppServiceProvider command guard).
 */
class ReconcileMemberships extends Command
{
    protected $signature = 'umucyo:reconcile-memberships';

    protected $description = 'Add missing memberships for legacy users and report role differences (never deletes)';

    public function handle(): int
    {
        $backfill = (require database_path('migrations/2026_12_04_000001_create_organization_user_table.php'))::BACKFILL;
        $added = DB::affectingStatement($backfill);
        $this->info("Memberships added: {$added}");

        $differences = DB::select(
            'SELECT u.id, u.username, u.organization_id, ru.name AS user_role, rm.name AS membership_role
               FROM users u
               JOIN organization_user m ON m.user_id = u.id AND m.organization_id = u.organization_id
               JOIN roles ru ON ru.id = u.role_id
               JOIN roles rm ON rm.id = m.role_id
              WHERE m.role_id <> u.role_id
              ORDER BY u.id'
        );

        if ($differences === []) {
            $this->info('Role differences: 0');

            return self::SUCCESS;
        }

        $this->warn('Role differences (not changed; review them): '.count($differences));
        $this->table(['user id', 'username', 'organization', 'legacy role', 'membership role'], array_map(fn ($r) => (array) $r, $differences));

        return self::SUCCESS;
    }
}
