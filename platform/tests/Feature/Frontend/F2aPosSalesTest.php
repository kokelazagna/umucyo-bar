<?php

namespace Tests\Feature\Frontend;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Sales\SalesFixtures;
use Tests\TestCase;

/**
 * F2a (D-067/D-068): the POS and sales pages. The pages are frames over the
 * accepted B7/B13 API; these tests check who may open them, what each role
 * is shown, that another organization's sale is a 404 page, and that the
 * pages expose no cost data and no inline code.
 */
class F2aPosSalesTest extends TestCase
{
    use DatabaseTransactions, SalesFixtures;

    /** A browser page request (API helpers leave JSON headers on the test client). */
    private function page(string $path): TestResponse
    {
        return $this->nextRequest()->withHeaders(['Accept' => 'text/html'])->get($path);
    }

    /** A completed sale in the signed-in member's organization; returns its id and receipt number. */
    private function sale(): array
    {
        [$product, $units] = $this->stockedProduct(10);
        $this->openSession('0');
        $sale = $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 2]], [['cash', '2400']]))->assertCreated()->json('data');

        return [(int) $sale['id'], (string) $sale['receipt_no']];
    }

    public function test_pos_and_sales_pages_follow_the_role(): void
    {
        foreach (['owner' => 200, 'manager' => 200, 'cashier' => 200, 'stock_manager' => 403] as $role => $status) {
            $this->actingMember($role);
            $this->page('/pos')->assertStatus($status);
            $this->page('/sales')->assertStatus($status);
            $this->nextRequest()->post('/api/v1/auth/logout', [], ['Accept' => 'application/json', 'Referer' => 'http://localhost/']);
            $this->nextRequest();
        }

        $this->actingMember('stock_manager');
        $this->page('/pos')->assertForbidden()->assertSee('Error 403')->assertDontSee('data-ub-pos', false);
        $this->page('/sales/1')->assertForbidden(); // the role is checked before the record
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->page('/pos')->assertRedirect('/login?return=%2Fpos');
        $this->page('/sales/5/receipt')->assertRedirect('/login?return=%2Fsales%2F5%2Freceipt');
    }

    public function test_the_pos_shows_manager_controls_only_to_managers_and_no_costs(): void
    {
        $this->actingMember('cashier');
        $cashier = $this->page('/pos')->assertOk()->getContent();
        $this->assertStringContainsString('data-can-discount="0"', $cashier);
        $this->assertStringNotContainsString('id="pos-discount"', $cashier);
        $this->assertStringNotContainsString('id="pos-override"', $cashier);
        // A customer is asked for only when part of the sale stays unpaid (owner rule, D-071); no name-only customers.
        $this->assertStringContainsString('data-pos-customer hidden', $cashier);
        $this->assertStringContainsString('id="pos-customer-q"', $cashier);
        $this->assertStringNotContainsString('pos_customer_mode', $cashier);
        $this->assertStringNotContainsString('Name only', $cashier);

        $this->actingMember('manager');
        $manager = $this->page('/pos')->assertOk()->getContent();
        $this->assertStringContainsString('data-can-discount="1"', $manager);
        $this->assertStringContainsString('id="pos-discount"', $manager);
        $this->assertStringContainsString('id="pos-override"', $manager);

        foreach ([$cashier, $manager] as $html) {
            $this->assertDoesNotMatchRegularExpression('/unit_cost|purchase_price|cost_total/', $html);
            foreach (['cash', 'mobile_money', 'card', 'bank'] as $method) {
                $this->assertStringContainsString('<option value="'.$method.'">', $html);
            }
            $this->assertStringContainsString('data-ub-api="POST cash/sessions"', $html);
        }
    }

    public function test_navigation_links_pos_and_sales_and_marks_the_current_page(): void
    {
        $this->actingMember('cashier');
        $html = $this->page('/sales')->assertOk()->getContent();
        preg_match_all('~<a href="([^"]+)"[^>]*class="ub-sidebar__link"[^>]*>~', $html, $links);
        $this->assertContains(url('/pos'), $links[1], implode(' | ', $links[0]));
        $this->assertContains(url('/sales'), $links[1]);
        preg_match('~<a href="'.preg_quote(url('/sales'), '~').'"[^>]*>~', $html, $sales);
        $this->assertStringContainsString('aria-current="page"', $sales[0] ?? '');
        $this->assertStringNotContainsString('ub-sidebar__link--soon', $html); // since F4c every module a cashier may open is built
    }

    public function test_sale_pages_render_for_the_own_organization_and_404_for_another(): void
    {
        $this->actingMember('manager');
        [$foreignId] = $this->sale();

        [$manager] = $this->actingMember('manager');
        [$id, $receipt] = $this->sale();

        $this->page("/sales/{$id}")->assertOk()->assertSee($receipt)
            ->assertSee('data-ub-sale="'.$id.'"', false)->assertSee('data-ub-api="POST sales/'.$id.'/cancel"', false);
        $this->page("/sales/{$id}/receipt")->assertOk()->assertSee($receipt)
            ->assertSee('data-theme-fixed', false)->assertDontSee('ub-sidebar', false);

        $this->page("/sales/{$foreignId}")->assertNotFound()->assertSee('Error 404');
        $this->page("/sales/{$foreignId}/receipt")->assertNotFound();

        // A cashier of the same organization sees the sale but not the cancel action (sales.cancel is the manager's).
        $this->colleague('cashier', $manager);
        $this->page("/sales/{$id}")->assertOk()->assertSee($receipt)->assertDontSee('/cancel"', false);
    }

    public function test_the_customer_is_shown_only_for_sales_on_credit(): void
    {
        $this->actingMember('manager');
        $list = $this->page('/sales')->assertOk()->getContent();
        $this->assertStringContainsString('On credit', $list);
        $this->assertDoesNotMatchRegularExpression('/<th[^>]*>\s*Customer\s*<\/th>/', $list, 'D-071: no customer column for walk-in sales');

        [$id] = $this->sale();
        $this->page('/sales/'.$id)->assertOk()
            ->assertSee('<dt data-sale-customer>Customer (on credit)</dt>', false)
            ->assertSee('data-field="customer" data-sale-customer', false);
    }

    public function test_a_cancelled_sale_offers_no_cancel_action(): void
    {
        $this->actingMember('manager');
        [$id] = $this->sale();
        $this->nextRequest()->spa()->postJson("/api/v1/sales/{$id}/cancel", ['reason' => 'Wrong item'])->assertOk();

        $this->page("/sales/{$id}")->assertOk()->assertDontSee('data-ub-open="sale-cancel"', false);
    }

    public function test_web_page_route_names_never_collide_with_api_route_names(): void
    {
        $web = $api = [];
        foreach (Route::getRoutes() as $route) {
            if ($route->getName() === null) {
                continue;
            }
            if (str_starts_with($route->uri(), 'api/')) {
                $api[] = $route->getName();
            } else {
                $web[] = $route->getName();
            }
        }
        $this->assertSame([], array_values(array_intersect($web, $api)), 'A web page name equal to an API name makes route() point at the API.');
        $this->assertSame('/sales', route('web.sales.index', absolute: false));
    }

    public function test_pages_carry_the_nonce_csp_and_no_inline_code(): void
    {
        $this->actingMember('manager');
        [$id] = $this->sale();
        foreach (['/pos', '/sales', "/sales/{$id}", "/sales/{$id}/receipt"] as $path) {
            $response = $this->page($path)->assertOk();
            $this->assertStringContainsString("script-src 'self' 'nonce-", (string) $response->headers->get('Content-Security-Policy'), $path);
            $this->assertDoesNotMatchRegularExpression('~\son(click|load|submit|change|input)=~i', $response->getContent(), $path);
            $this->assertDoesNotMatchRegularExpression('~\sstyle="~i', $response->getContent(), $path);
            $this->assertDoesNotMatchRegularExpression('~\{!!~', $response->getContent(), $path);
        }
    }
}
