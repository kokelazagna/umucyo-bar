<?php

namespace Tests\Feature\Frontend;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\Feature\MasterData\MasterDataFixtures;
use Tests\TestCase;

/**
 * F6 (2026-12-10): the administration pages (/admin/users, /admin/users/new, /admin/users/{id},
 * /admin/audit-log, /admin/organization, /admin/export), frames over the accepted B11 API.
 * These tests check who may open them, that another organization's member is not found, the
 * markup the page scripts expect, and that the navigation no longer shows a "Soon" item.
 */
class F6AdminPagesTest extends TestCase
{
    use DatabaseTransactions, MasterDataFixtures;

    private function page(string $path): TestResponse
    {
        return $this->nextRequest()->withHeaders(['Accept' => 'text/html'])->get($path);
    }

    private function logout(): void
    {
        $this->nextRequest()->post('/api/v1/auth/logout', [], ['Accept' => 'application/json', 'Referer' => 'http://localhost/']);
        $this->nextRequest();
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        foreach (['/admin/users', '/admin/users/new', '/admin/audit-log', '/admin/organization', '/admin/export'] as $path) {
            $this->page($path)->assertRedirect('/login?return='.rawurlencode($path));
        }
    }

    public function test_only_the_owner_may_open_the_administration_pages(): void
    {
        [, $organization] = $this->actingMember('owner');
        [, $colleague] = $this->member('cashier', $organization);

        $this->page('/admin/users')->assertOk();
        $this->page('/admin/users/new')->assertOk();
        $this->page("/admin/users/{$colleague->user_id}")->assertOk();
        $this->page('/admin/audit-log')->assertOk();
        $this->page('/admin/organization')->assertOk();
        $this->page('/admin/export')->assertOk();
        $this->logout();

        foreach (['manager', 'cashier', 'stock_manager'] as $role) {
            $this->actingMember($role);
            foreach (['/admin/users', '/admin/users/new', '/admin/audit-log', '/admin/organization', '/admin/export'] as $path) {
                $this->page($path)->assertStatus(403, $role.' '.$path);
            }
            $this->logout();
        }
    }

    public function test_a_member_of_another_organization_is_not_found(): void
    {
        $this->actingMember('owner');
        [, $foreign] = $this->member('manager'); // another organization

        $this->page("/admin/users/{$foreign->user_id}")->assertNotFound();
        $this->page('/admin/users/999999')->assertNotFound();
        $this->page('/admin/users/not-a-number')->assertNotFound();
    }

    public function test_the_users_list_and_user_page_carry_the_contracts_the_scripts_use(): void
    {
        [$owner, $organization] = $this->actingMember('owner');
        [, $colleague] = $this->member('cashier', $organization);

        $list = $this->page('/admin/users')->assertOk()->getContent();
        $this->assertStringContainsString('data-ub-admin="users"', $list);
        $this->assertStringContainsString('data-users-roles', $list);
        $this->assertStringContainsString('data-list-body', $list);
        $this->assertStringContainsString('data-ub-api="POST users/0/toggle"', $list); // set per row by the script
        $this->assertStringContainsString(route('web.admin.users.create'), $list);
        $this->assertStringNotContainsString('data-row-view', $list, 'D-099: no dead View action; the user page is the edit page');
        $this->assertStringContainsString('data-row-edit', $list);

        $create = $this->page('/admin/users/new')->assertOk()->getContent();
        $this->assertStringContainsString('data-ub-api="POST users"', $create);
        $this->assertStringContainsString('name="password_confirmation"', $create);
        $this->assertStringContainsString('name="role_id"', $create);

        $self = $this->page("/admin/users/{$owner->id}")->assertOk()->getContent();
        $this->assertStringContainsString('data-ub-api="PUT users/'.$owner->id.'"', $self);
        $this->assertStringContainsString('data-self="1"', $self);
        $this->assertStringContainsString('You cannot change your own role or status', $self);

        $other = $this->page("/admin/users/{$colleague->user_id}")->assertOk()->getContent();
        $this->assertStringContainsString('data-self="0"', $other);
        $this->assertStringContainsString('data-home="1"', $other);
    }

    public function test_the_audit_organization_and_export_pages_render_their_frames(): void
    {
        $this->actingMember('owner');

        $audit = $this->page('/admin/audit-log')->assertOk()->getContent();
        $this->assertStringContainsString('data-ub-admin="audit"', $audit);
        $this->assertStringContainsString('data-audit-actions', $audit);
        $this->assertStringContainsString('data-audit-users', $audit);
        $this->assertStringContainsString('name="from"', $audit);

        $organization = $this->page('/admin/organization')->assertOk()->getContent();
        $this->assertStringContainsString('data-ub-admin="organization"', $organization);
        $this->assertStringContainsString('data-ub-api="PUT organization"', $organization);
        $this->assertStringContainsString('data-org-plan', $organization);

        $export = $this->page('/admin/export')->assertOk()->getContent();
        // D-099: a button the script fetches with the session, not a link that could open a JSON error.
        $this->assertStringContainsString('data-export-download="'.route('organization.export').'"', $export);
        $this->assertDoesNotMatchRegularExpression('/<a [^>]*data-export-download/', $export);
        $this->assertStringContainsString('products.csv', $export);
        $this->assertStringContainsString('README.txt', $export);
        $this->assertStringNotContainsString('password_hash', $export);
    }

    public function test_the_administration_items_are_links_and_no_soon_item_remains(): void
    {
        $this->actingMember('owner');
        $home = $this->page('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('ub-sidebar__link--soon', $home);
        foreach (['web.admin.users.index', 'web.admin.audit', 'web.admin.organization', 'web.admin.export'] as $route) {
            $this->assertStringContainsString(route($route), $home, $route);
        }
    }
}
