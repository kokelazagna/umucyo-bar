<?php

namespace App\Http\Controllers\Platform;

use App\Reports\Export\CsvWriter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * D-108 step B (SUPER_ADMIN_PROPOSAL.md §3): platform figures and the organizations report, for the
 * `platform` guard only. Q3 (owner, 2026-12-14): platform figures only — organizations, plans,
 * subscriptions, memberships and sign-in dates. Nothing is read from a bar's business tables (sales,
 * stock, cash, customers). Read-only; no tenant context.
 */
class PlatformReportController
{
    /** Trials and paid periods ending within this many days count as "due soon". */
    public const SOON_DAYS = 14;

    /** An active organization with no member sign-in for this many days is "inactive". */
    public const QUIET_DAYS = 14;

    /** Organizations at or above this share of their plan's user limit are "near the limit". */
    public const NEAR_LIMIT = 0.8;

    public const EXPORT_MAX = 5000;

    public const VIEWS = ['all', 'due', 'signups', 'inactive', 'near_limit'];

    /** Trials and paid periods ending within this many days are listed as "coming up" on the overview. */
    public const UPCOMING_DAYS = 30;

    public function overview(Request $request): JsonResponse
    {
        [$from, $to] = $this->period($request);
        $today = CarbonImmutable::today();
        $soon = $today->addDays(self::SOON_DAYS)->toDateString();
        $rows = collect($this->rows()->get());

        $subscriptions = ['trial' => 0, 'active' => 0, 'past_due' => 0, 'cancelled' => 0, 'none' => 0];
        foreach ($rows as $r) {
            $subscriptions[$r->subscription_status ?? 'none']++;
        }
        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $months[$today->startOfMonth()->subMonthsNoOverflow($i)->format('Y-m')] = 0;
        }
        $users = $months;
        foreach ($rows as $r) {
            $month = substr((string) $r->created_at, 0, 7);
            if (isset($months[$month])) {
                $months[$month]++;
            }
        }
        // Users added: memberships created per month (an account in two organizations counts in each).
        $added = DB::table('organization_user')->where('created_at', '>=', array_key_first($users).'-01 00:00:00')
            ->groupBy(DB::raw("DATE_FORMAT(created_at, '%Y-%m')"))
            ->pluck(DB::raw('COUNT(*)'), DB::raw("DATE_FORMAT(created_at, '%Y-%m')"));
        foreach ($added as $month => $n) {
            if (isset($users[$month])) {
                $users[$month] = (int) $n;
            }
        }
        $roles = DB::table('organization_user as m')->join('users as u', 'u.id', '=', 'm.user_id')->join('roles as r', 'r.id', '=', 'm.role_id')
            ->where('m.status', 'active')->where('u.status', 'active')
            ->groupBy('r.name')->orderByDesc(DB::raw('COUNT(*)'))->orderBy('r.name')
            ->get(['r.name', DB::raw('COUNT(*) AS users')]);
        $activity = ['week' => 0, 'month' => 0, 'older' => 0, 'never' => 0];
        foreach ($rows->where('status', 'active') as $r) {
            $days = $r->last_sign_in === null ? null : CarbonImmutable::parse(substr((string) $r->last_sign_in, 0, 10))->diffInDays($today);
            $activity[$days === null ? 'never' : ($days <= 7 ? 'week' : ($days <= 30 ? 'month' : 'older'))]++;
        }
        $upcomingTo = $today->addDays(self::UPCOMING_DAYS)->toDateString();
        $upcoming = [];
        foreach ($rows as $r) {
            $end = $r->subscription_status === 'trial' ? $r->trial_ends_at : ($r->subscription_status === 'active' ? $r->current_period_ends_at : null);
            if ($end !== null && $end >= $today->toDateString() && $end <= $upcomingTo) {
                $upcoming[] = ['id' => (int) $r->id, 'name' => $r->name, 'plan' => $r->plan_name, 'subscription_status' => $r->subscription_status, 'ends_at' => $end];
            }
        }
        usort($upcoming, fn ($a, $b) => strcmp($a['ends_at'], $b['ends_at']));
        $brief = fn ($r) => ['id' => (int) $r->id, 'name' => $r->name, 'status' => $r->status, 'plan' => $r->plan_name,
            'subscription_status' => $r->subscription_status, 'members' => (int) $r->members,
            'max_users' => $r->max_users === null ? null : (int) $r->max_users, 'created_at' => (string) $r->created_at];
        $quietBefore = $today->subDays(self::QUIET_DAYS)->toDateString();
        $plans = DB::table('plans as p')
            ->leftJoin('organization_subscriptions as s', 's.plan_id', '=', 'p.id')
            ->groupBy('p.id', 'p.code', 'p.name', 'p.status')->orderBy('p.id')
            ->get(['p.id', 'p.code', 'p.name', 'p.status', DB::raw('COUNT(s.id) AS organizations')]);

        return response()->json([
            'data' => [
                'organizations' => [
                    'total' => $rows->count(),
                    'active' => $rows->where('status', 'active')->count(),
                    'suspended' => $rows->where('status', 'suspended')->count(),
                    'new_in_period' => $rows->filter(fn ($r) => substr((string) $r->created_at, 0, 10) >= $from && substr((string) $r->created_at, 0, 10) <= $to)->count(),
                ],
                'subscriptions' => [
                    ...$subscriptions,
                    'trials_ending_soon' => $rows->filter(fn ($r) => $r->subscription_status === 'trial' && $r->trial_ends_at !== null && $r->trial_ends_at <= $soon)->count(),
                    'periods_ending_soon' => $rows->filter(fn ($r) => $r->subscription_status === 'active' && $r->current_period_ends_at !== null && $r->current_period_ends_at <= $soon)->count(),
                ],
                'plans' => $plans->map(fn ($p) => ['id' => (int) $p->id, 'code' => $p->code, 'name' => $p->name, 'status' => $p->status, 'organizations' => (int) $p->organizations])->values(),
                'members' => ['active' => (int) $rows->sum('members')],
                'near_limit' => $rows->filter(fn ($r) => $r->max_users !== null && (int) $r->members >= self::NEAR_LIMIT * (int) $r->max_users)->count(),
                'inactive' => $rows->filter(fn ($r) => $r->status === 'active' && ($r->last_sign_in === null || substr((string) $r->last_sign_in, 0, 10) < $quietBefore))->count(),
                'signups' => collect($months)->map(fn (int $n, string $m) => ['month' => $m, 'organizations' => $n, 'users' => $users[$m]])->values(),
                'activity' => $activity,
                'roles' => $roles->map(fn ($r) => ['role' => $r->name, 'users' => (int) $r->users])->values(),
                'largest' => $rows->where('status', 'active')->sortByDesc('members')->take(10)->map($brief)->values(),
                'upcoming' => array_slice($upcoming, 0, 20),
                'recent' => $rows->sortByDesc('created_at')->take(5)->map($brief)->values(),
            ],
            'period' => ['from' => $from, 'to' => $to],
            'rules' => ['soon_days' => self::SOON_DAYS, 'quiet_days' => self::QUIET_DAYS, 'near_limit' => self::NEAR_LIMIT, 'upcoming_days' => self::UPCOMING_DAYS],
        ]);
    }

    /** One row per organization; `view` all | due | signups (created in the period) | inactive | near_limit; `format=csv` downloads. */
    public function organizations(Request $request): JsonResponse|StreamedResponse
    {
        $view = (string) $request->query('view', 'all');
        if (! in_array($view, self::VIEWS, true)) {
            throw ValidationException::withMessages(['view' => ['Choose all, due, signups, inactive or near_limit.']]);
        }
        [$from, $to] = $this->period($request);
        $query = $this->rows();
        if ($view === 'due') {
            $soon = CarbonImmutable::today()->addDays(self::SOON_DAYS)->toDateString();
            $query->where(fn (Builder $q) => $q->where('s.status', 'past_due')
                ->orWhere(fn (Builder $q) => $q->where('s.status', 'trial')->where('s.trial_ends_at', '<=', $soon))
                ->orWhere(fn (Builder $q) => $q->where('s.status', 'active')->where('s.current_period_ends_at', '<=', $soon)));
        } elseif ($view === 'signups') {
            $query->whereBetween('o.created_at', [$from.' 00:00:00', $to.' 23:59:59']);
        } elseif ($view === 'inactive') {
            $quietBefore = CarbonImmutable::today()->subDays(self::QUIET_DAYS)->toDateString();
            $query->where('o.status', 'active')->where(fn (Builder $q) => $q->whereNull('mm.last_sign_in')->orWhere('mm.last_sign_in', '<', $quietBefore.' 00:00:00'));
        } elseif ($view === 'near_limit') {
            $query->whereNotNull('p.max_users')->whereRaw('COALESCE(mm.members, 0) >= ? * p.max_users', [self::NEAR_LIMIT]);
        }
        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $like = '%'.addcslashes(mb_substr($search, 0, 100), '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('o.name', 'like', $like)->orWhere('o.slug', 'like', $like));
        }
        $rows = $query->limit(self::EXPORT_MAX)->get()->map(fn ($r) => [
            'id' => (int) $r->id, 'name' => $r->name, 'slug' => $r->slug, 'status' => $r->status,
            'created_at' => (string) $r->created_at,
            'plan' => $r->plan_name, 'subscription_status' => $r->subscription_status,
            'trial_ends_at' => $r->trial_ends_at, 'current_period_ends_at' => $r->current_period_ends_at,
            'members' => (int) $r->members, 'max_users' => $r->max_users === null ? null : (int) $r->max_users,
            'last_sign_in' => $r->last_sign_in === null ? null : (string) $r->last_sign_in,
        ])->values();

        if ($request->query('format') === 'csv') {
            $lines = [[['Organization', 'Short name', 'Status', 'Created', 'Plan', 'Subscription', 'Trial ends', 'Paid until', 'Active users', 'User limit', 'Last sign-in']]];
            foreach ($rows as $r) {
                $lines[] = [[$r['name'], $r['slug'], $r['status'], $r['created_at'], $r['plan'] ?? '', $r['subscription_status'] ?? 'none',
                    $r['trial_ends_at'] ?? '', $r['current_period_ends_at'] ?? '', $r['members'], $r['max_users'] ?? '', $r['last_sign_in'] ?? '']];
            }
            $cells = array_map(fn (array $line) => [array_map(fn ($v) => ['v' => self::safeCell($v), 't' => 's'], $line[0]), ''], $lines);

            return response()->streamDownload(function () use ($cells) {
                $out = fopen('php://output', 'w');
                CsvWriter::write($cells, $out);
                fclose($out);
            }, 'umucyo-organizations-'.$view.'-'.CarbonImmutable::today()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
        }

        $subscriptions = ['trial' => 0, 'active' => 0, 'past_due' => 0, 'cancelled' => 0, 'none' => 0];
        foreach ($rows as $r) {
            $subscriptions[$r['subscription_status'] ?? 'none']++;
        }

        return response()->json(['data' => $rows, 'view' => $view, 'period' => ['from' => $from, 'to' => $to],
            'summary' => [
                'organizations' => $rows->count(),
                'members' => $rows->sum('members'),
                'average_members' => $rows->count() ? round($rows->sum('members') / $rows->count(), 1) : 0,
                'on_plan' => $rows->whereNotNull('subscription_status')->count(),
                'suspended' => $rows->where('status', 'suspended')->count(),
                'subscriptions' => $subscriptions,
            ],
            'meta' => ['total' => $rows->count(), 'limit' => self::EXPORT_MAX]]);
    }

    /** Text typed by people (organization names) never starts a spreadsheet formula. */
    public static function safeCell(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    /** Organizations with their subscription, active members and the latest member sign-in. */
    private function rows(): Builder
    {
        $members = DB::table('organization_user as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.status', 'active')->where('u.status', 'active')
            ->groupBy('m.organization_id')
            ->select('m.organization_id', DB::raw('COUNT(*) AS members'), DB::raw('MAX(u.last_login_at) AS last_sign_in'));

        return DB::table('organizations as o')
            ->leftJoin('organization_subscriptions as s', 's.organization_id', '=', 'o.id')
            ->leftJoin('plans as p', 'p.id', '=', 's.plan_id')
            ->leftJoinSub($members, 'mm', 'mm.organization_id', '=', 'o.id')
            ->orderBy('o.name')
            ->select(['o.id', 'o.name', 'o.slug', 'o.status', 'o.created_at', 'p.name as plan_name', 'p.max_users',
                's.status as subscription_status', 's.trial_ends_at', 's.current_period_ends_at',
                DB::raw('COALESCE(mm.members, 0) AS members'), 'mm.last_sign_in']);
    }

    /** @return array{0: string, 1: string} from, to (Y-m-d); default this month to today; at most one year; not after today. */
    private function period(Request $request): array
    {
        $today = CarbonImmutable::today();
        $parse = function (string $key, CarbonImmutable $default) use ($request): CarbonImmutable {
            $value = $request->query($key);
            if ($value === null || $value === '') {
                return $default;
            }
            $date = is_string($value) ? CarbonImmutable::createFromFormat('!Y-m-d', $value) : false;
            if ($date === false || $date->format('Y-m-d') !== $value) {
                throw ValidationException::withMessages([$key => ['Use a date such as 2026-12-01.']]);
            }

            return $date;
        };
        $from = $parse('from', $today->startOfMonth());
        $to = $parse('to', $today);
        if ($from->greaterThan($to) || $to->greaterThan($today) || $from->diffInDays($to) > 366) {
            throw ValidationException::withMessages(['from' => ['Choose a period of at most one year that ends today or earlier.']]);
        }

        return [$from->toDateString(), $to->toDateString()];
    }
}
