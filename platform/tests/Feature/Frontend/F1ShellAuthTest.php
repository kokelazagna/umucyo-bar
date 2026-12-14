<?php

namespace Tests\Feature\Frontend;

use App\Support\View\Shell;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Feature\Auth\AuthFixtures;
use Tests\TestCase;

/**
 * F1 (D-063): sign-in pages, the application shell, role navigation, the
 * organization switcher, the profile page and the HTML error pages. The
 * pages only read the session; every action goes through the unchanged
 * /api/v1 endpoints, so these tests check what the server renders and that
 * tenant and role rules hold for pages exactly as they do for the API.
 */
class F1ShellAuthTest extends TestCase
{
    use AuthFixtures, DatabaseTransactions;

    private const ALL_ITEMS = ['Home', 'Point of sale', 'Take an order', 'Tables and tabs', 'Floor setup', 'My orders', 'Sales', 'Products', 'Inventory', 'Purchases', 'Suppliers',
        'Cash sessions', 'Expenses', 'Customers and debts', 'Reports', 'Users', 'Audit log', 'Organization', 'Data export'];

    private function signIn(string $role = 'manager'): array
    {
        $member = $this->member($role);
        $this->login($member[0]->username)->assertOk();
        $this->nextRequest();

        return $member;
    }

    /** @return list<string> the labels of the navigation the page rendered */
    private function navLabels(string $html): array
    {
        preg_match('~<nav[^>]*class="ub-sidebar__nav"[^>]*>(.*?)</nav>~s', $html, $nav);
        preg_match_all('~ub-sidebar__label">([^<]+)<~', $nav[1] ?? '', $m);

        return array_map(fn ($l) => html_entity_decode(trim($l)), $m[1]);
    }

    public function test_guest_pages_render_and_protected_pages_redirect_to_sign_in_with_return(): void
    {
        $this->get('/login')->assertOk()->assertSee('data-ub-api="POST auth/login"', false);
        $this->get('/forgot-password')->assertOk()->assertSee('POST auth/forgot-password', false);
        $this->get('/reset-password?token=abc&email=a%40b.test')->assertOk()->assertSee('value="abc"', false)->assertSee('value="a@b.test"', false);

        $this->get('/')->assertRedirect('/login?return=%2F');
        $this->get('/profile?tab=password')->assertRedirect('/login?return=%2Fprofile%3Ftab%3Dpassword');
    }

    public function test_the_return_path_only_accepts_same_origin_paths(): void
    {
        foreach (['/', '/profile', '/profile?tab=password#appearance'] as $ok) {
            $this->assertSame($ok, Shell::safeReturn($ok));
        }
        foreach ([null, '', 'https://evil.test/', '//evil.test', '/\\evil.test', "/x\nSet-Cookie:a", 'javascript:alert(1)', '/api/v1/auth/me', '/login?return=/x', '/'.str_repeat('a', 600)] as $bad) {
            $this->assertNull(Shell::safeReturn($bad), var_export($bad, true));
        }

        $this->get('/login?return=//evil.test')->assertOk()->assertDontSee('evil.test');
        $this->get('/login?return=%2Fprofile')->assertOk()->assertSee('data-ub-redirect="/profile"', false);
    }

    public function test_a_signed_in_user_visiting_sign_in_goes_home(): void
    {
        $this->signIn();
        $this->get('/login')->assertRedirect(route('home'));
        $this->get('/forgot-password')->assertRedirect(route('home'));
    }

    public function test_home_and_profile_render_the_shell_for_the_session_member(): void
    {
        [$user, , $org] = $this->signIn('cashier');

        $this->get('/')->assertOk()
            ->assertSee($org->name)->assertSee($user->full_name)
            ->assertSee('data-ub-logout', false)->assertSee('id="ub-session-dialog"', false)
            ->assertDontSee('data-ub-switch-org', false); // one organization: no switcher

        $this->nextRequest()->get('/profile')->assertOk()
            ->assertSee('PUT auth/profile', false)->assertSee('PUT auth/password', false)->assertSee('data-ub-theme-radio', false)
            ->assertSee('value="'.e($user->username).'"', false)
            ->assertDontSee('password_hash');
    }

    public function test_navigation_follows_the_role_and_every_module_is_a_link(): void
    {
        $expected = [
            'owner' => self::ALL_ITEMS,
            'manager' => array_slice(self::ALL_ITEMS, 0, 15),
            'cashier' => ['Home', 'Point of sale', 'Take an order', 'Tables and tabs', 'My orders', 'Sales', 'Cash sessions', 'Customers and debts'],
            'stock_manager' => ['Home', 'Products', 'Inventory', 'Purchases', 'Suppliers', 'Reports'],
        ];

        foreach ($expected as $role => $labels) {
            $this->signIn($role);
            $html = $this->get('/')->assertOk()->getContent();
            $this->assertSame($labels, $this->navLabels($html), $role);

            // Every module is built since F6 (users, audit, organization, export): no "Soon" entry remains.
            $built = array_intersect($labels, ['Home', 'Point of sale', 'Take an order', 'Tables and tabs', 'Floor setup', 'My orders', 'Sales', 'Products', 'Suppliers', 'Inventory', 'Purchases', 'Cash sessions', 'Expenses', 'Customers and debts', 'Reports', 'Users', 'Audit log', 'Organization', 'Data export']);
            $this->assertSame(1, substr_count($html, 'aria-current="page"'), $role);
            $this->assertSame(count($labels) - count($built), substr_count($html, 'ub-sidebar__link--soon'), $role);
            $this->post('/api/v1/auth/logout', [], ['Accept' => 'application/json', 'Referer' => 'http://localhost/']);
            $this->nextRequest();
        }
    }

    public function test_the_switcher_lists_only_own_memberships_and_refuses_a_foreign_one(): void
    {
        [$user, , $a] = $this->member('owner');
        $b = $this->organization();
        $this->membership($user, $b, 'cashier');
        [, $foreign, $c] = $this->member('manager');

        $this->login($user->username)->assertOk();
        $html = $this->nextRequest()->get('/')->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'data-ub-switch-org'));
        $this->assertStringContainsString(e($b->name), $html);
        $this->assertStringNotContainsString(e($c->name), $html);

        $this->spa()->postJson('/api/v1/auth/organization', ['membership_id' => $foreign->id])->assertForbidden();
        $this->nextRequest()->get('/')->assertOk()->assertSee(e($a->name), false)->assertDontSee(e($c->name), false);
    }

    public function test_switching_organization_changes_the_shell_and_navigation(): void
    {
        [$user, , $a] = $this->member('owner');
        $b = $this->organization();
        $mb = $this->membership($user, $b, 'cashier');

        $this->login($user->username)->assertOk();
        $this->nextRequest()->spa()->postJson('/api/v1/auth/organization', ['membership_id' => $mb->id])->assertOk();
        $html = $this->nextRequest()->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('aria-checked="true"', $html);
        $this->assertSame(['Home', 'Point of sale', 'Take an order', 'Tables and tabs', 'My orders', 'Sales', 'Cash sessions', 'Customers and debts'], $this->navLabels($html));
    }

    public function test_a_suspended_organization_renders_the_403_page_with_a_way_out(): void
    {
        [, , $org] = $this->signIn('manager');
        $org->update(['status' => 'suspended']);

        $this->get('/')->assertForbidden()
            ->assertSee('This organization or membership is suspended.')
            ->assertSee('data-ub-logout', false)
            ->assertDontSee('ub-sidebar', false);
    }

    public function test_a_deactivated_user_is_signed_out_and_sent_to_sign_in(): void
    {
        [$user] = $this->signIn('cashier');
        $user->update(['status' => 'inactive']);

        $this->get('/profile')->assertRedirect('/login?return=%2Fprofile');
        $this->assertGuest();
    }

    public function test_error_pages_render_without_technical_details(): void
    {
        $this->get('/this-page-does-not-exist')->assertNotFound()->assertSee('Error 404')->assertDontSee('Symfony')->assertDontSee('NotFoundHttpException');

        foreach ([401, 403, 404, 419, 429, 500, 503] as $code) {
            $html = view('errors.'.$code)->render();
            $this->assertStringContainsString('Error '.$code, $html, (string) $code);
            $this->assertStringNotContainsString('Exception', $html, (string) $code);
        }
    }

    public function test_the_api_keeps_its_json_answers(): void
    {
        $this->spa()->getJson('/api/v1/auth/me')->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);

        [, , $org] = $this->signIn('manager');
        $org->update(['status' => 'suspended']);
        $this->spa()->getJson('/api/v1/auth/me')->assertForbidden()->assertJsonPath('message', 'This organization or membership is suspended.');
    }

    public function test_pages_carry_the_nonce_csp_and_no_inline_handlers(): void
    {
        $this->signIn('owner');
        foreach (['/', '/profile'] as $path) {
            $response = $this->nextRequest()->get($path)->assertOk();
            $this->assertStringContainsString("script-src 'self' 'nonce-", (string) $response->headers->get('Content-Security-Policy'));
            $this->assertDoesNotMatchRegularExpression('~\son(click|load|submit|change)=~i', $response->getContent());
            $this->assertDoesNotMatchRegularExpression('~\sstyle="~i', $response->getContent());
        }
    }
}
