<?php

namespace App\Support\Tables;

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * D-105 waiter areas (docs/reports/WAITER_AREAS_PROPOSAL.md §4a–4b): which tables belong to a waiter.
 *
 * A member who may take payments (`tables.serve`: owner, manager, cashier) works on every table. A
 * member who may only order (`tables.order` without `tables.serve`: the waiter) works only on their
 * tables: every active table of an area they are assigned to, plus the single tables they are
 * assigned to (Q1 several waiters per area; Q3 an area nobody is assigned to is not theirs).
 * Every query is filtered on the session's organization; bar_tables is reached through its area.
 */
final class WaiterTables
{
    public const NOT_YOURS = 'This table is not assigned to you. Ask the manager.';

    /** True when the signed-in member is limited to their own tables. */
    public static function restricted(): bool
    {
        return ! Gate::allows('tables.serve');
    }

    /**
     * The table ids of $userId in the current organization (active areas and tables only).
     *
     * @return list<int>
     */
    public static function tableIds(int $userId): array
    {
        $organization = TenantContext::current()->require();

        $ids = DB::table('bar_tables as t')
            ->join('bar_areas as a', 'a.id', '=', 't.area_id')
            ->where('a.organization_id', $organization)->where('a.active', 1)->where('t.active', 1)
            ->where(function ($q) use ($userId, $organization) {
                $q->whereIn('t.area_id', fn ($s) => $s->select('area_id')->from('waiter_assignments')
                    ->where('organization_id', $organization)->where('user_id', $userId)->whereNotNull('area_id'))
                    ->orWhereIn('t.id', fn ($s) => $s->select('table_id')->from('waiter_assignments')
                        ->where('organization_id', $organization)->where('user_id', $userId)->whereNotNull('table_id'));
            })
            ->orderBy('t.id')->pluck('t.id');

        return array_map('intval', $ids->all());
    }

    public static function owns(int $userId, int $tableId): bool
    {
        return in_array($tableId, self::tableIds($userId), true);
    }

    /** Whether the signed-in member may work on $tableId (always, unless restricted). */
    public static function mayWorkOn(int $userId, int $tableId): bool
    {
        return ! self::restricted() || self::owns($userId, $tableId);
    }

    /**
     * The waiter a new tab on $tableId gets when the opener names nobody: the only waiter given the
     * table (on the table itself or on its area); null when there are none or several.
     */
    public static function defaultWaiter(int $tableId): ?int
    {
        $organization = TenantContext::current()->require();
        $area = DB::table('bar_tables as t')->join('bar_areas as a', 'a.id', '=', 't.area_id')
            ->where('a.organization_id', $organization)->where('t.id', $tableId)->value('t.area_id');
        if ($area === null) {
            return null;
        }
        $users = DB::table('waiter_assignments')->where('organization_id', $organization)
            ->where(fn ($q) => $q->where('table_id', $tableId)->orWhere('area_id', $area))
            ->distinct()->pluck('user_id');

        return $users->count() === 1 ? (int) $users->first() : null;
    }

    /**
     * Active members of the current organization holding the `waiter` role.
     *
     * @return list<array{id: int, full_name: string}>
     */
    public static function waiters(): array
    {
        return DB::table('organization_user as m')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->join('roles as r', 'r.id', '=', 'm.role_id')
            ->where('m.organization_id', TenantContext::current()->require())
            ->where('m.status', 'active')->where('u.status', 'active')->where('r.name', 'waiter')
            ->orderBy('u.full_name')->orderBy('u.id')
            ->get(['u.id', 'u.full_name'])
            ->map(fn ($r): array => ['id' => (int) $r->id, 'full_name' => (string) $r->full_name])->all();
    }

    public static function isWaiter(int $userId): bool
    {
        return in_array($userId, array_column(self::waiters(), 'id'), true);
    }
}
