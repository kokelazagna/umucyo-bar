<?php

namespace Tests\Feature\Frontend;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Tables\TablesFixtures;
use Tests\TestCase;

/**
 * F2b (D-067/D-068): the table floor and the tab page. The pages are frames
 * over the accepted B8 API; these tests check who may open them, what each
 * role is shown, that another organization's tab is a 404 page, and that the
 * pages expose no cost data and no inline code.
 */
class F2bTablesTest extends TestCase
{
    use DatabaseTransactions, TablesFixtures;

    /** A browser page request (API helpers leave JSON headers on the test client). */
    private function page(string $path): TestResponse
    {
        return $this->nextRequest()->withHeaders(['Accept' => 'text/html'])->get($path);
    }

    /** An open tab with one served round in the signed-in member's organization; returns [session, sale]. */
    private function tab(): array
    {
        [$product, $units] = $this->stockedProduct(10);

        return $this->servedTab($this->newTable($this->newArea()), $product, $units['bottle'], 2);
    }

    public function test_table_pages_follow_the_role(): void
    {
        foreach (['owner' => 200, 'manager' => 200, 'cashier' => 200, 'stock_manager' => 403] as $role => $status) {
            $this->actingMember($role);
            $this->page('/tables')->assertStatus($status);
            $this->nextRequest()->post('/api/v1/auth/logout', [], ['Accept' => 'application/json', 'Referer' => 'http://localhost/']);
            $this->nextRequest();
        }

        $this->actingMember('stock_manager');
        $this->page('/tables')->assertForbidden()->assertSee('Error 403')->assertDontSee('data-ub-floor', false);
        $this->page('/tables/tabs/1')->assertForbidden(); // the role is checked before the record
    }

    public function test_the_floor_shows_the_figures_legend_and_tile_actions(): void
    {
        $this->actingMember('cashier');
        $html = $this->page('/tables')->assertOk()->getContent();
        foreach (['data-floor-stat="open"', 'data-floor-stat="due"', 'data-floor-stat="drafts"', 'data-floor-stat="free"', 'ub-floor-legend', 'ub-table-tile__cta', 'Open a tab', 'View tab', 'Counter sale'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->page('/tables')->assertRedirect('/login?return=%2Ftables');
        $this->page('/tables/tabs/7')->assertRedirect('/login?return=%2Ftables%2Ftabs%2F7');
    }

    public function test_the_tab_shows_manager_actions_only_to_managers_and_no_costs(): void
    {
        [$manager] = $this->actingMember('manager');
        [$session] = $this->tab();

        $html = $this->page("/tables/tabs/{$session}")->assertOk()->getContent();
        $this->assertStringContainsString('data-ub-tab="'.$session.'"', $html);
        $this->assertStringContainsString('data-can-manage="1"', $html);
        foreach (['void', 'transfer', 'merge', 'close'] as $action) {
            $this->assertStringContainsString('data-ub-api="POST table-sessions/'.$session.'/'.$action.'"', $html, $action);
        }
        $this->assertStringContainsString('id="tab-discount"', $html);
        $this->assertStringContainsString('id="pos-override"', $html);

        $this->colleague('cashier', $manager);
        $cashier = $this->page("/tables/tabs/{$session}")->assertOk()->getContent();
        $this->assertStringContainsString('data-can-manage="0"', $cashier);
        $this->assertStringContainsString('data-ub-api="POST table-sessions/'.$session.'/close"', $cashier);
        foreach (['void', 'transfer', 'merge'] as $action) {
            $this->assertStringNotContainsString('table-sessions/'.$session.'/'.$action, $cashier, $action);
        }
        $this->assertStringNotContainsString('id="tab-discount"', $cashier);
        $this->assertStringNotContainsString('data-tab-void', $cashier);

        foreach ([$html, $cashier] as $page) {
            $this->assertDoesNotMatchRegularExpression('/unit_cost|purchase_price|cost_total/', $page);
            // D-071: the debtor is asked for only while part stays unpaid; no name-only customers.
            $this->assertStringContainsString('data-pos-customer hidden', $page);
            $this->assertStringNotContainsString('Name only', $page);
        }
    }

    public function test_a_tab_of_another_organization_is_not_found(): void
    {
        $this->actingMember('manager');
        [$foreign] = $this->tab();

        $this->actingMember('manager');
        [$own] = $this->tab();

        $this->page("/tables/tabs/{$own}")->assertOk();
        $this->page("/tables/tabs/{$foreign}")->assertNotFound()->assertSee('Error 404');
        $this->page('/tables/tabs/abc')->assertNotFound();
    }

    public function test_navigation_links_tables_and_marks_tab_pages_current(): void
    {
        [$manager] = $this->actingMember('manager'); // a cashier may not create products and tables
        [$session] = $this->tab();
        $this->colleague('cashier', $manager);
        foreach (['/tables', "/tables/tabs/{$session}"] as $path) {
            $html = $this->page($path)->assertOk()->getContent();
            preg_match('~<a href="'.preg_quote(url('/tables'), '~').'"[^>]*>~', $html, $link);
            $this->assertStringContainsString('aria-current="page"', $link[0] ?? '', $path);
        }
        $this->assertSame('/tables', route('web.tables.index', absolute: false));
    }

    public function test_pages_carry_the_nonce_csp_and_no_inline_code(): void
    {
        $this->actingMember('manager');
        [$session] = $this->tab();
        foreach (['/tables', "/tables/tabs/{$session}"] as $path) {
            $response = $this->page($path)->assertOk();
            $this->assertStringContainsString("script-src 'self' 'nonce-", (string) $response->headers->get('Content-Security-Policy'), $path);
            $this->assertDoesNotMatchRegularExpression('~\son(click|load|submit|change|input)=~i', $response->getContent(), $path);
            $this->assertDoesNotMatchRegularExpression('~\sstyle="~i', $response->getContent(), $path);
            $this->assertDoesNotMatchRegularExpression('~\{!!~', $response->getContent(), $path);
        }
    }
}
