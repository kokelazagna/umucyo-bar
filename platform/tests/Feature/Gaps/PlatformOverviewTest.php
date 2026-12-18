<?php

namespace Tests\Feature\Gaps;

use App\Http\Controllers\Platform\PlatformReportController;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Admin\AdminFixtures;
use Tests\TestCase;

/**
 * D-108 step B (SUPER_ADMIN_PROPOSAL.md §3): GET platform/overview, GET platform/reports/organizations
 * (JSON and CSV) and GET platform/audit-logs?scope=all. Platform guard only; platform figures only (Q3):
 * the answers never carry a bar's business data. Counts are checked as differences, because the test
 * database holds other organizations too.
 */
class PlatformOverviewTest extends TestCase
{
    use AdminFixtures, DatabaseTransactions;

    private function platformLogin(): int
    {
        $admin = $this->platformAdmin();
        Cache::flush();
        $this->nextRequest()->spa()->postJson('/api/v1/platform/auth/login', ['login' => $admin->username, 'password' => self::PASSWORD])->assertOk();

        return $admin->id;
    }

    private function fetch(string $uri)
    {
        Cache::flush();

        return $this->nextRequest()->spa()->getJson('/api/v1/'.$uri);
    }

    /** An organization with $members active members, a plan subscription and a last sign-in. */
    private function makeOrganization(string $name, array $subscription = [], int $members = 1, ?string $lastLogin = null, string $status = 'active'): Organization
    {
        $org = Organization::factory()->create(['name' => $name, 'slug' => 'ov-'.uniqid(), 'status' => $status]);
        for ($i = 0; $i < $members; $i++) {
            $user = User::factory()->create(['organization_id' => $org->id, 'status' => 'active', 'last_login_at' => $lastLogin]);
            Membership::factory()->create(['user_id' => $user->id, 'organization_id' => $org->id, 'status' => 'active']);
        }
        if ($subscription !== []) {
            DB::table('organization_subscriptions')->insert(['organization_id' => $org->id, ...$subscription]);
        }

        return $org;
    }

    private function plan(int $maxUsers): int
    {
        return DB::table('plans')->insertGetId(['code' => 'ov_'.uniqid(), 'name' => 'Overview plan', 'max_users' => $maxUsers, 'status' => 'active']);
    }

    public function test_only_the_platform_guard_reads_the_overview_and_reports(): void
    {
        foreach (['platform/overview', 'platform/reports/organizations', 'platform/reports/organizations?format=csv'] as $uri) {
            $this->fetch($uri)->assertUnauthorized();
        }
        $this->actingMember('owner'); // a bar owner is not a platform admin
        foreach (['platform/overview', 'platform/reports/organizations'] as $uri) {
            $this->fetch($uri)->assertUnauthorized();
        }
    }

    public function test_the_overview_counts_organizations_subscriptions_and_activity(): void
    {
        $this->platformLogin();
        $before = $this->fetch('platform/overview')->assertOk()->json('data');

        $today = CarbonImmutable::today();
        $plan = $this->plan(2);
        $this->makeOrganization('Trial ending', ['plan_id' => $plan, 'status' => 'trial', 'trial_ends_at' => $today->addDays(3)->toDateString()], 2, now()->toDateTimeString());
        $this->makeOrganization('Past due', ['plan_id' => $plan, 'status' => 'past_due'], 1, now()->subDays(30)->toDateTimeString());
        $this->makeOrganization('No plan, quiet', [], 1, null);
        $this->makeOrganization('Suspended one', [], 1, null, 'suspended');

        $after = $this->fetch('platform/overview')->assertOk()->json('data');
        $delta = fn (string $path) => data_get($after, $path) - data_get($before, $path);

        $this->assertSame(4, $delta('organizations.total'));
        $this->assertSame(3, $delta('organizations.active'));
        $this->assertSame(1, $delta('organizations.suspended'));
        $this->assertSame(4, $delta('organizations.new_in_period'));
        $this->assertSame(1, $delta('subscriptions.trial'));
        $this->assertSame(1, $delta('subscriptions.past_due'));
        $this->assertSame(2, $delta('subscriptions.none'));
        $this->assertSame(1, $delta('subscriptions.trials_ending_soon'));
        $this->assertSame(5, $delta('members.active'));
        $this->assertSame(1, $delta('near_limit'), 'Trial ending: 2 of 2 users.');
        $this->assertSame(2, $delta('inactive'), 'Past due (30 days) and No plan (never); the suspended one is not counted.');
        $this->assertCount(12, $after['signups']);
        $this->assertSame(4, end($after['signups'])['organizations'] - end($before['signups'])['organizations']);
        $this->assertSame(2, collect($after['plans'])->firstWhere('id', $plan)['organizations']);
        $this->assertSame(5, end($after['signups'])['users'] - end($before['signups'])['users'], 'Memberships added this month.');
        // Activity of the 3 active organizations: Trial ending (today), Past due (30 days), No plan (never).
        $this->assertSame([1, 1, 0, 1], [$delta('activity.week'), $delta('activity.month'), $delta('activity.older'), $delta('activity.never')]);
        $roles = fn (array $d) => collect($d['roles'])->sum('users');
        $this->assertSame(5, $roles($after) - $roles($before));
        $this->assertLessThanOrEqual(10, count($after['largest']));
        $this->assertContains('Trial ending', collect($after['upcoming'])->pluck('name')->all());
        $this->assertNotContains('Past due', collect($after['upcoming'])->pluck('name')->all());
        $this->assertCount(min(5, Organization::query()->count()), $after['recent']); // an empty test database holds only the 4 made here

        // Platform figures only (Q3): nothing from a bar's business tables.
        preg_match_all('/"([a-z_]+)":/', json_encode($after), $fields);
        $fields = implode(' ', array_unique($fields[1]));
        foreach (['sale', 'stock', 'cash', 'customer', 'expense', 'amount', 'total_'] as $word) {
            $this->assertStringNotContainsString($word, $fields);
        }
    }

    public function test_the_period_is_checked(): void
    {
        $this->platformLogin();
        $this->fetch('platform/overview?from=2026-02-30')->assertStatus(422)->assertJsonValidationErrors('from');
        $this->fetch('platform/overview?from=2026-12-10&to=2026-12-01')->assertStatus(422);
        $this->fetch('platform/overview?to='.CarbonImmutable::tomorrow()->toDateString())->assertStatus(422);
        $this->fetch('platform/overview?from=2025-01-01&to=2026-12-01')->assertStatus(422);
        $this->fetch('platform/reports/organizations?view=everything')->assertStatus(422)->assertJsonValidationErrors('view');
    }

    public function test_the_organizations_report_and_its_views(): void
    {
        $this->platformLogin();
        $today = CarbonImmutable::today();
        $plan = $this->plan(5);
        $due = $this->makeOrganization('Zz Report due', ['plan_id' => $plan, 'status' => 'active', 'current_period_ends_at' => $today->addDays(5)->toDateString()], 3);
        $later = $this->makeOrganization('Zz Report later', ['plan_id' => $plan, 'status' => 'active', 'current_period_ends_at' => $today->addDays(60)->toDateString()], 1);

        $all = collect($this->fetch('platform/reports/organizations?q=Zz%20Report')->assertOk()->json('data'));
        $this->assertSame(['Zz Report due', 'Zz Report later'], $all->pluck('name')->all());
        $row = $all->firstWhere('id', $due->id);
        $this->assertSame(['Overview plan', 'active', 3, 5], [$row['plan'], $row['subscription_status'], $row['members'], $row['max_users']]);

        $dueIds = collect($this->fetch('platform/reports/organizations?view=due&q=Zz%20Report')->json('data'))->pluck('id')->all();
        $this->assertSame([$due->id], $dueIds);
        $this->assertNotContains($later->id, $dueIds);

        DB::table('organizations')->where('id', $later->id)->update(['created_at' => '2025-06-01 10:00:00']);
        $report = $this->fetch('platform/reports/organizations?q=Zz%20Report')->json('summary');
        $this->assertSame([2, 4, 2, 2, 0], [$report['organizations'], $report['members'], $report['average_members'], $report['on_plan'], $report['suspended']]);
        $this->assertSame(2, $report['subscriptions']['active']);

        $small = $this->plan(2);
        $near = $this->makeOrganization('Zz Report near', ['plan_id' => $small, 'status' => 'active'], 2, now()->toDateTimeString());
        $this->assertSame([$near->id], collect($this->fetch('platform/reports/organizations?view=near_limit&q=Zz%20Report')->json('data'))->pluck('id')->all());
        $quiet = collect($this->fetch('platform/reports/organizations?view=inactive&q=Zz%20Report')->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$due->id, $later->id], $quiet, 'Never signed in; the near-limit one signed in today.');

        $signups = collect($this->fetch('platform/reports/organizations?view=signups&q=Zz%20Report')->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$due->id, $near->id], $signups, 'Created this month only.');
    }

    public function test_the_csv_download_is_safe_for_spreadsheets(): void
    {
        $this->platformLogin();
        $this->makeOrganization('=HYPERLINK("http://x","Zz click")');
        Cache::flush();
        $response = $this->nextRequest()->spa()->get('/api/v1/platform/reports/organizations?format=csv&q=Zz%20click')->assertOk();
        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFOrganization,", $csv);
        $this->assertStringContainsString("\"'=HYPERLINK(", $csv);
        $this->assertSame("'=x", PlatformReportController::safeCell('=x'));
        $this->assertSame('Bar', PlatformReportController::safeCell('Bar'));
    }

    public function test_the_audit_scope_adds_platform_actions_on_organizations_only(): void
    {
        $this->platformLogin();
        $org = $this->makeOrganization('Zz Audited');
        $plan = $this->plan(5);
        Cache::flush();
        $this->nextRequest()->spa()->putJson("/api/v1/platform/organizations/{$org->id}/subscription", ['plan_id' => $plan, 'status' => 'trial'])->assertOk();
        // A tenant event in the same organization, with a user: never shown to the platform.
        DB::table('audit_logs')->insert(['organization_id' => $org->id, 'user_id' => DB::table('organization_user')->where('organization_id', $org->id)->value('user_id'),
            'action' => 'subscription_update', 'details' => 'typed by a tenant', 'created_at' => now()]);

        $plain = collect($this->fetch('platform/audit-logs?per_page=200')->json('data'));
        $this->assertFalse($plain->contains('organization_id', $org->id), 'Default scope: platform events only, as before.');

        $all = collect($this->fetch('platform/audit-logs?scope=all&per_page=200')->json('data'))->where('organization_id', $org->id);
        $this->assertCount(1, $all);
        $this->assertSame(['subscription_update', 'Zz Audited'], [$all->first()['action'], $all->first()['organization_name']]);
        $this->assertStringNotContainsString('typed by a tenant', json_encode($all->values()));
    }
}
