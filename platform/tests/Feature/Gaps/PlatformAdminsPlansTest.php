<?php

namespace Tests\Feature\Gaps;

use App\Http\Controllers\Platform\PlatformAdminController;
use App\Support\Admin\PlanLimit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\AdminFixtures;
use Tests\TestCase;

/**
 * B13 G3 (platform administrators) and G6 (plan records, subscriptions and
 * the user limit), D-056.
 */
class PlatformAdminsPlansTest extends TestCase
{
    use AdminFixtures, DatabaseTransactions;

    private function platformLogin(): int
    {
        $admin = $this->platformAdmin();
        Cache::flush();
        $this->nextRequest()->spa()->postJson('/api/v1/platform/auth/login', ['login' => $admin->username, 'password' => self::PASSWORD])->assertOk();

        return $admin->id;
    }

    private function platform(): static
    {
        Cache::flush();

        return $this->nextRequest()->spa();
    }

    private function platformEvents(string $action): array
    {
        return DB::table('audit_logs')->whereNull('organization_id')->where('action', $action)->orderBy('id')->pluck('details')->all();
    }

    // ---- G3 platform administrators ------------------------------------

    public function test_platform_admins_are_created_listed_disabled_and_enabled(): void
    {
        $me = $this->platformLogin();
        $t = $this->token();
        $body = ['full_name' => 'Second Ops', 'username' => 'ops2_'.$t, 'email' => 'ops2_'.$t.'@ops.test',
            'password' => 'Long-Password-2026', 'password_confirmation' => 'Long-Password-2026'];

        $weak = $this->platform()->postJson('/api/v1/platform/admins', [...$body, 'password' => 'short', 'password_confirmation' => 'short']);
        $this->assertArrayHasKey('password', $weak->assertStatus(422)->json('errors'));
        $created = $this->platform()->postJson('/api/v1/platform/admins', $body)->assertCreated()
            ->assertJsonPath('data.status', 'active')->assertJsonMissingPath('data.password_hash')->json('data');
        $this->assertSame($me, (int) DB::table('platform_admins')->where('id', $created['id'])->value('created_by'));
        $this->platform()->postJson('/api/v1/platform/admins', $body)->assertStatus(422)->assertJsonValidationErrors(['username', 'email']);
        $this->assertContains($created['username'], array_column($this->platform()->getJson('/api/v1/platform/admins')->assertOk()->json('data'), 'username'));

        $this->platform()->postJson("/api/v1/platform/admins/{$created['id']}/disable")->assertOk()->assertJsonPath('data.status', 'disabled');
        $this->assertNotNull(DB::table('platform_admins')->where('id', $created['id'])->value('disabled_at'));
        $this->platform()->postJson("/api/v1/platform/admins/{$created['id']}/disable")->assertStatus(422);
        $this->platform()->postJson("/api/v1/platform/admins/{$created['id']}/enable")->assertOk()->assertJsonPath('data.status', 'active');

        foreach (['platform_admin_created', 'platform_admin_disabled', 'platform_admin_enabled'] as $action) {
            $this->assertStringContainsString($created['username'].'; platform_admin_id: '.$me, (string) last($this->platformEvents($action)));
        }

        // the new administrator can sign in
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->platform()->postJson('/api/v1/platform/auth/login', ['login' => $created['username'], 'password' => 'Long-Password-2026'])->assertOk();
    }

    public function test_you_cannot_disable_yourself_or_the_last_active_admin(): void
    {
        $me = $this->platformLogin();
        DB::table('platform_admins')->where('id', '<>', $me)->update(['status' => 'disabled']); // only me active (rolled back)

        $this->assertSame([PlatformAdminController::SELF], $this->errors($this->platform()->postJson("/api/v1/platform/admins/{$me}/disable")));
        $other = (int) DB::table('platform_admins')->where('id', '<>', $me)->value('id') ?: $this->platformAdmin('disabled')->id;
        $this->platform()->postJson("/api/v1/platform/admins/{$other}/enable")->assertOk();
        $this->platform()->postJson("/api/v1/platform/admins/{$other}/disable")->assertOk(); // two active: allowed
        $this->assertSame('active', DB::table('platform_admins')->where('id', $me)->value('status'));
        $this->platform()->postJson('/api/v1/platform/admins/999999999/disable')->assertNotFound();
    }

    public function test_tenant_sessions_never_reach_the_platform_endpoints(): void
    {
        $this->actingMember('owner');
        foreach (['/api/v1/platform/admins', '/api/v1/platform/plans'] as $path) {
            $this->api()->getJson($path)->assertUnauthorized();
        }
        $this->api()->postJson('/api/v1/platform/plans', ['code' => 'x1', 'name' => 'X'])->assertUnauthorized();
    }

    // ---- G6 plans and subscriptions ------------------------------------

    public function test_plans_are_created_updated_and_retired_without_any_price(): void
    {
        $this->platformLogin();
        $code = 'pro_'.$this->token();
        $plan = $this->platform()->postJson('/api/v1/platform/plans', ['code' => $code, 'name' => 'Pro', 'max_users' => 5, 'max_locations' => 2])
            ->assertCreated()->json('data');
        $this->assertSame([$code, 'Pro', 5, 2, 'active'], [$plan['code'], $plan['name'], $plan['max_users'], $plan['max_locations'], $plan['status']]);
        $this->platform()->postJson('/api/v1/platform/plans', ['code' => $code, 'name' => 'Again'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->platform()->postJson('/api/v1/platform/plans', ['code' => 'Bad Code', 'name' => 'X'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->platform()->postJson('/api/v1/platform/plans', ['code' => 'z'.$this->token(), 'name' => 'X', 'max_users' => 0])->assertStatus(422)->assertJsonValidationErrors(['name', 'max_users']);

        $this->platform()->putJson("/api/v1/platform/plans/{$plan['id']}", ['code' => 'changed', 'name' => 'Pro 2', 'max_users' => null, 'max_locations' => 3, 'status' => 'retired'])
            ->assertOk()->assertJsonPath('data.code', $code)->assertJsonPath('data.max_users', null)->assertJsonPath('data.status', 'retired');
        $listed = collect($this->platform()->getJson('/api/v1/platform/plans')->assertOk()->json('data'))->firstWhere('id', $plan['id']);
        $this->assertSame(0, $listed['organizations']);
        $this->assertArrayNotHasKey('price', $listed);
        $this->assertCount(1, array_filter($this->platformEvents('plan_created'), fn ($d) => str_starts_with($d, $code.';')));
        $this->assertCount(1, array_filter($this->platformEvents('plan_updated'), fn ($d) => str_starts_with($d, $code.';')));
    }

    public function test_a_subscription_is_set_by_the_platform_and_read_by_the_owner_only(): void
    {
        [$owner, $org] = $this->actingMember('owner');
        $this->api()->getJson('/api/v1/organization/subscription')->assertOk()->assertExactJson(['data' => null]);

        $admin = $this->platformLogin();
        $plan = $this->platform()->postJson('/api/v1/platform/plans', ['code' => 's_'.$this->token(), 'name' => 'Starter', 'max_users' => 3])->assertCreated()->json('data');
        $retired = $this->platform()->postJson('/api/v1/platform/plans', ['code' => 'r_'.$this->token(), 'name' => 'Old'])->assertCreated()->json('data');
        $this->platform()->putJson("/api/v1/platform/plans/{$retired['id']}", ['name' => 'Old', 'status' => 'retired'])->assertOk();

        $this->platform()->putJson("/api/v1/platform/organizations/{$org->id}/subscription", ['plan_id' => $retired['id'], 'status' => 'trial'])
            ->assertStatus(422)->assertJsonPath('errors.plan_id.0', 'Choose an active plan.');
        $this->platform()->putJson("/api/v1/platform/organizations/{$org->id}/subscription", ['plan_id' => $plan['id'], 'status' => 'paid'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $set = $this->platform()->putJson("/api/v1/platform/organizations/{$org->id}/subscription", ['plan_id' => $plan['id'], 'status' => 'trial',
            'trial_ends_at' => '2027-01-31', 'notes' => 'Pilot customer'])->assertOk()->json('data');
        $this->assertSame(['trial', '2027-01-31', 'Pilot customer', 1, 3], [$set['status'], $set['trial_ends_at'], $set['notes'], $set['usage']['active_users'], $set['plan']['max_users']]);
        $this->platform()->putJson("/api/v1/platform/organizations/{$org->id}/subscription", ['plan_id' => $plan['id'], 'status' => 'active',
            'current_period_ends_at' => '2027-02-28'])->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertSame(1, DB::table('organization_subscriptions')->where('organization_id', $org->id)->count());
        $this->assertSame($admin, (int) DB::table('organization_subscriptions')->where('organization_id', $org->id)->value('updated_by'));
        $this->assertCount(2, $this->audits($org->id, 'subscription_update'));
        $this->platform()->putJson('/api/v1/platform/organizations/999999999/subscription', ['plan_id' => $plan['id'], 'status' => 'active'])->assertNotFound();

        // the owner reads it (without the platform note); other roles cannot; nobody else's organization shows
        $this->app['auth']->guard('platform')->logout();
        $this->loginAs($owner);
        $mine = $this->api()->getJson('/api/v1/organization/subscription')->assertOk()->json('data');
        $this->assertSame(['active', $plan['code'], 1], [$mine['status'], $mine['plan']['code'], $mine['usage']['active_users']]);
        $this->assertArrayNotHasKey('notes', $mine);
        [$manager] = $this->member('manager', $org);
        $this->loginAs($manager);
        $this->api()->getJson('/api/v1/organization/subscription')->assertForbidden();
        $this->actingMember('owner'); // another organization
        $this->api()->getJson('/api/v1/organization/subscription')->assertOk()->assertExactJson(['data' => null]);
    }

    public function test_the_plan_user_limit_is_enforced_on_create_and_reactivation(): void
    {
        [$owner, $org] = $this->actingMember('owner');
        $this->platformLogin();
        $plan = $this->platform()->postJson('/api/v1/platform/plans', ['code' => 'two_'.$this->token(), 'name' => 'Two users', 'max_users' => 2])->assertCreated()->json('data');
        $this->platform()->putJson("/api/v1/platform/organizations/{$org->id}/subscription", ['plan_id' => $plan['id'], 'status' => 'active'])->assertOk();
        $this->app['auth']->guard('platform')->logout();
        $this->loginAs($owner);

        $second = $this->createUser(); // 2 of 2
        $full = $this->api()->postJson('/api/v1/users', $this->userBody());
        $this->assertSame([sprintf(PlanLimit::USERS, 2)], $this->errors($full));
        $inactive = $this->createUser(['status' => 'inactive']); // inactive users take no seat
        $this->assertSame([sprintf(PlanLimit::USERS, 2)], $this->errors($this->api()->postJson("/api/v1/users/{$inactive}/toggle")));

        $this->api()->postJson("/api/v1/users/{$second}/toggle")->assertOk(); // frees a seat
        $this->api()->postJson("/api/v1/users/{$inactive}/toggle")->assertOk();
        $this->assertSame(2, PlanLimit::activeUsers($org->id));

        // no limit: plan without max_users
        $this->platformLogin();
        $open = $this->platform()->postJson('/api/v1/platform/plans', ['code' => 'open_'.$this->token(), 'name' => 'Open'])->assertCreated()->json('data');
        $this->platform()->putJson("/api/v1/platform/organizations/{$org->id}/subscription", ['plan_id' => $open['id'], 'status' => 'active'])->assertOk();
        $this->app['auth']->guard('platform')->logout();
        $this->loginAs($owner);
        $this->createUser();
        $this->assertSame(3, PlanLimit::activeUsers($org->id));
    }
}
