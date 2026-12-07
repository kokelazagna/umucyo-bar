<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Platform\OrganizationAdminController;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlatformApiTest extends TestCase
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

    public function test_list_show_suspend_and_activate_an_organization(): void
    {
        [$owner, $org] = $this->actingMember('owner');
        $adminId = $this->platformLogin();

        $listed = collect($this->platform()->getJson('/api/v1/platform/organizations?per_page=100&page=1')->assertOk()->json('meta'));
        $this->assertGreaterThanOrEqual(1, $listed['total']);
        $this->platform()->getJson("/api/v1/platform/organizations/{$org->id}")->assertOk()
            ->assertJsonPath('data.members', 1)->assertJsonPath('data.owners.0.username', $owner->username)
            ->assertJsonMissingPath('data.owners.0.password_hash');
        $this->platform()->getJson('/api/v1/platform/organizations/999999999')->assertNotFound();

        $this->platform()->postJson("/api/v1/platform/organizations/{$org->id}/suspend")->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->assertSame(['The organization is already suspended.'],
            $this->errors($this->platform()->postJson("/api/v1/platform/organizations/{$org->id}/suspend")));
        $event = AuditLog::withoutGlobalScopes()->where('organization_id', $org->id)->where('action', 'organization_suspend')->first();
        $this->assertNotNull($event);
        $this->assertNull($event->user_id);
        $this->assertStringContainsString('platform_admin_id: '.$adminId, $event->details);

        // the organization's members are refused on their next request (the tenant session of this client)
        $this->api()->getJson('/api/v1/organization')->assertForbidden()->assertJsonPath('message', 'This organization or membership is suspended.');

        $this->platform()->postJson("/api/v1/platform/organizations/{$org->id}/activate")->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertSame(1, AuditLog::withoutGlobalScopes()->where('organization_id', $org->id)->where('action', 'organization_activate')->count());
        Cache::flush();
        $this->nextRequest()->login($owner->username)->assertOk();
    }

    public function test_create_an_organization_with_its_first_owner(): void
    {
        $this->role('owner'); // the test database holds only the roles fixtures create
        $this->platformLogin();
        $t = $this->token();
        $body = ['name' => 'Kigali Lounge '.$t, 'slug' => 'kigali-lounge-'.$t, 'owner_full_name' => 'First Owner', 'owner_username' => 'first_owner_'.$t,
            'owner_email' => 'first_'.$t.'@example.test', 'owner_phone' => '', 'owner_password' => 'Owner2026', 'owner_password_confirmation' => 'Owner2026'];

        $messages = $this->errors($this->platform()->postJson('/api/v1/platform/organizations', [...$body, 'name' => 'K', 'slug' => 'Bad Slug!',
            'owner_username' => 'x', 'owner_password' => 'short', 'owner_password_confirmation' => 'short']));
        sort($messages);
        $this->assertSame([OrganizationAdminController::NAME, 'Password must be at least 8 characters with at least one letter and one digit.',
            OrganizationAdminController::SLUG, 'Username must be 3 to 50 characters: letters, digits, dot, dash or underscore.'], $messages);

        $id = $this->platform()->postJson('/api/v1/platform/organizations', $body)->assertCreated()
            ->assertJsonPath('data.status', 'active')->assertJsonPath('data.owners.0.username', $body['owner_username'])->json('data.id');
        $user = DB::table('users')->where('username', $body['owner_username'])->first();
        $this->assertSame($id, (int) $user->organization_id);
        $this->assertSame([$id, (int) $user->role_id, 'active'], (array) DB::table('organization_user')->where('user_id', $user->id)
            ->get(['organization_id', 'role_id', 'status'])->map(fn ($m) => [(int) $m->organization_id, (int) $m->role_id, $m->status])->first());
        $this->assertSame('owner', DB::table('roles')->where('id', $user->role_id)->value('name'));
        $this->assertSame(1, AuditLog::withoutGlobalScopes()->where('organization_id', $id)->where('action', 'organization_create')->count());

        $this->assertSame([OrganizationAdminController::SLUG_TAKEN, 'This email is already used by another user.', 'This username is already taken.'],
            $this->errors($this->platform()->postJson('/api/v1/platform/organizations', $body)));

        // the new owner signs in to the tenant API and administers the new organization
        Cache::flush();
        $this->nextRequest()->login($body['owner_username'], 'Owner2026')->assertOk();
        $this->api()->getJson('/api/v1/organization')->assertOk()->assertJsonPath('data.id', $id);
    }

    public function test_platform_audit_and_the_separation_of_the_two_apis(): void
    {
        [$owner] = $this->actingMember('owner');
        $this->platform()->getJson('/api/v1/platform/organizations')->assertUnauthorized(); // a tenant session is not a platform session
        $this->api()->postJson('/api/v1/auth/logout')->assertNoContent();

        DB::table('audit_logs')->insert(['organization_id' => null, 'user_id' => null, 'action' => 'zz_platform_event', 'details' => 'platform']);
        $this->platformLogin();
        $rows = $this->platform()->getJson('/api/v1/platform/audit-logs?per_page=200')->assertOk()->json('data');
        $this->assertContains('zz_platform_event', array_column($rows, 'action'));
        $orgIds = AuditLog::withoutGlobalScopes()->whereIn('id', array_column($rows, 'id'))->pluck('organization_id')->unique()->values()->all();
        $this->assertSame([null], $orgIds, 'only platform events');

        // a platform session is not a tenant session
        $this->platform()->getJson('/api/v1/users')->assertUnauthorized();
        $this->platform()->getJson('/api/v1/organization')->assertUnauthorized();
        $this->assertNotNull($owner);
    }
}
