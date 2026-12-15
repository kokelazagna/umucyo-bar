<?php

namespace App\Http\Controllers\Platform;

use App\Models\Organization;
use App\Models\OrganizationSubscription;
use App\Models\Plan;
use App\Services\AuditLogger;
use App\Support\Admin\PlanLimit;
use App\Support\Catalog\DatabaseErrors;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * B13 G6 (D-056): plan records and each organization's subscription, for
 * SUPER_ADMIN only. Limits, dates and (D-115) prices in RWF, VAT not applicable;
 * no payment provider. A plan's code never changes; plans are retired, never deleted.
 * A retired plan cannot be given to an organization. The subscription
 * status is informational (access is blocked only by suspension).
 */
class PlanController
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        $counts = DB::table('organization_subscriptions')->selectRaw('plan_id, COUNT(*) AS n')->groupBy('plan_id')->pluck('n', 'plan_id');

        return response()->json(['data' => Plan::query()->orderBy('id')->get()
            ->map(fn (Plan $p) => [...$this->data($p), 'organizations' => (int) ($counts[$p->id] ?? 0)])->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = Validator::make($request->only(['code', 'name', 'max_users', 'max_locations', 'price_monthly', 'price_yearly']), [
            'code' => ['required', 'string', 'regex:/^[a-z0-9_-]{2,40}$/', 'unique:plans,code'],
            ...$this->rules(),
        ], ['code.regex' => 'The code must be 2 to 40 characters: lowercase letters, digits, dash or underscore.'])->validate();

        try {
            $plan = Plan::create([...$data, 'status' => 'active']);
        } catch (QueryException $e) {
            if (DatabaseErrors::isDuplicate($e)) {
                throw ValidationException::withMessages(['code' => ['This code is already used by another plan.']]);
            }
            throw $e;
        }
        $this->audit->record('plan_created', null, 'plan', $plan->id, $plan->code.'; platform_admin_id: '.Auth::guard('platform')->id());

        return response()->json(['data' => $this->data($plan->refresh())], 201);
    }

    public function update(Request $request, int $plan): JsonResponse
    {
        $record = Plan::query()->findOrFail($plan);
        $data = Validator::make($request->only(['name', 'max_users', 'max_locations', 'price_monthly', 'price_yearly', 'status']), [
            ...$this->rules(),
            'status' => ['required', Rule::in(['active', 'retired'])],
        ])->validate();

        $record->update($data);
        $this->audit->record('plan_updated', null, 'plan', $record->id, $record->code.'; platform_admin_id: '.Auth::guard('platform')->id());

        return response()->json(['data' => $this->data($record->refresh())]);
    }

    public function subscription(int $organization): JsonResponse
    {
        $record = Organization::query()->findOrFail($organization);
        $sub = OrganizationSubscription::query()->with('plan')->where('organization_id', $record->id)->first();

        return response()->json(['data' => OrganizationSubscription::summary($sub, PlanLimit::activeUsers($record->id))]);
    }

    /** Set (create or change) an organization's plan, status, dates and note. */
    public function setSubscription(Request $request, int $organization): JsonResponse
    {
        $record = Organization::query()->findOrFail($organization);
        $data = Validator::make($request->only(['plan_id', 'status', 'trial_ends_at', 'current_period_ends_at', 'notes']), [
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('status', 'active')],
            'status' => ['required', Rule::in(OrganizationSubscription::STATUSES)],
            'trial_ends_at' => ['nullable', 'date_format:Y-m-d'],
            'current_period_ends_at' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['plan_id.exists' => 'Choose an active plan.'])->validate();

        $adminId = (int) Auth::guard('platform')->id();
        DB::transaction(function () use ($record, $data, $adminId) {
            $sub = OrganizationSubscription::query()->where('organization_id', $record->id)->lockForUpdate()->first()
                ?? (new OrganizationSubscription)->forceFill(['organization_id' => $record->id]);
            $before = $sub->exists ? $sub->plan_id.'/'.$sub->status->value : 'none';
            $sub->fill($data)->forceFill(['updated_by' => $adminId])->save();
            $plan = Plan::query()->findOrFail($data['plan_id']);
            TenantContext::current()->runFor($record->id, fn () => $this->audit->record('subscription_update', null, 'organization', $record->id,
                'plan '.$plan->code.', status '.$data['status'].' (was '.$before.'); platform_admin_id: '.$adminId));
        });

        return $this->subscription($record->id);
    }

    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'max_users' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_locations' => ['nullable', 'integer', 'min:1', 'max:100000'],
            // D-115: RWF, whole francs; empty = not sold on that period. 0 = free (the trial).
            'price_monthly' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'price_yearly' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }

    private function data(Plan $p): array
    {
        return ['id' => (int) $p->id, 'code' => $p->code, 'name' => $p->name, 'max_users' => $p->max_users,
            'max_locations' => $p->max_locations,
            'price_monthly' => $p->price_monthly === null ? null : (int) $p->price_monthly,
            'price_yearly' => $p->price_yearly === null ? null : (int) $p->price_yearly,
            'status' => $p->status->value, 'updated_at' => $p->updated_at?->format('Y-m-d H:i:s')];
    }
}
