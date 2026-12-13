<?php

namespace Tests\Feature\Frontend;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\Feature\MasterData\MasterDataFixtures;
use Tests\TestCase;

/**
 * F6b (2026-12-10, first labelled F7): the platform console (/platform/login, /platform/organizations,
 * /platform/organizations/{id}) on the separate `platform` guard (P-017). These tests check that
 * a tenant session never opens it, that a disabled platform admin is refused, that guests land on
 * the platform sign-in page, and the markup the page script expects.
 */
class F6bPlatformConsoleTest extends TestCase
{
    use DatabaseTransactions, MasterDataFixtures;

    private function page(string $path): TestResponse
    {
        return $this->nextRequest()->withHeaders(['Accept' => 'text/html'])->get($path);
    }

    /** Sign in the way production does: the platform API sets the session cookie. */
    private function platformLogin(): void
    {
        $admin = $this->platformAdmin();
        $this->nextRequest()->spa()->postJson('/api/v1/platform/auth/login', [
            'login' => $admin->username, 'password' => self::PASSWORD,
        ])->assertOk();
        $this->nextRequest();
    }

    public function test_guests_land_on_the_platform_sign_in(): void
    {
        $this->page('/platform/organizations')->assertRedirect(route('web.platform.login'));
        $this->page('/platform/organizations/1')->assertRedirect(route('web.platform.login'));

        $login = $this->page('/platform/login')->assertOk()->getContent();
        $this->assertStringContainsString('data-ub-api="POST platform/auth/login"', $login);
        $this->assertStringContainsString(route('web.platform.organizations'), $login);
    }

    public function test_a_platform_admin_opens_the_console_without_the_tenant_navigation(): void
    {
        $this->platformLogin();

        $list = $this->page('/platform/organizations')->assertOk()->getContent();
        $this->assertStringContainsString('data-platform-organizations', $list);
        $this->assertStringContainsString('data-list-form', $list);
        $this->assertStringContainsString('data-list-body', $list);
        $this->assertStringContainsString('name="q"', $list);
        $this->assertStringContainsString('data-organization-toggle-form', $list);
        $this->assertStringContainsString('platform/organizations/0/suspend', $list);
        $this->assertStringNotContainsString(route('web.sales.index'), $list);
        // D-099: an ended session offers the platform sign-in, never the tenant one.
        $this->assertStringContainsString('id="ub-session-dialog"', $list);
        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('web.platform.login'), '#').'"[^>]*data-ub-session-login[^>]*data-ub-session-fixed="1"#', $list);
    }

    public function test_a_tenant_session_never_opens_the_console(): void
    {
        $this->actingMember('owner');

        $this->page('/platform/organizations')->assertRedirect(route('web.platform.login'));
        $this->page('/platform/organizations/1')->assertRedirect(route('web.platform.login'));
    }

    public function test_a_disabled_platform_admin_is_refused(): void
    {
        $admin = $this->platformAdmin();
        $this->nextRequest()->spa()->postJson('/api/v1/platform/auth/login', [
            'login' => $admin->username, 'password' => self::PASSWORD,
        ])->assertOk();
        $admin->forceFill(['status' => 'disabled', 'disabled_at' => now()])->save();

        $this->page('/platform/organizations')->assertStatus(403);
    }

    public function test_the_organization_page_renders_the_owners_frame(): void
    {
        $this->platformLogin();
        [, , $organization] = $this->member('owner');

        $page = $this->page("/platform/organizations/{$organization->id}")->assertOk()->getContent();
        $this->assertStringContainsString('data-platform-organization="'.$organization->id.'"', $page);
        $this->assertStringContainsString('data-org-owners', $page);
        $this->assertStringContainsString('data-organization-toggle-form', $page);
        $this->assertStringContainsString(route('web.platform.organizations'), $page);

        $this->page('/platform/organizations/999999')->assertNotFound();
    }

    public function test_a_signed_in_platform_admin_skips_the_sign_in_page(): void
    {
        $this->platformLogin();

        $this->page('/platform/login')->assertRedirect(route('web.platform.organizations'));
    }
}
