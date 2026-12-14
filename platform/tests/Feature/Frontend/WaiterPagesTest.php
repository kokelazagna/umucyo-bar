<?php

namespace Tests\Feature\Frontend;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Tables\TablesFixtures;
use Tests\TestCase;

/**
 * D-102 Waiter pages: home sends a waiter to the floor; the menu shows only the floor and My orders;
 * the tab page offers "Send order" and no payment, cash session or closing; the till, sales,
 * cash, customers, reports and administration pages answer 403; My orders opens for every
 * table role, with the member picker only for a manager or owner, and never shows costs.
 */
class WaiterPagesTest extends TestCase
{
    use DatabaseTransactions, TablesFixtures;

    private function page(string $path): TestResponse
    {
        return $this->nextRequest()->withHeaders(['Accept' => 'text/html'])->get($path);
    }

    /** @return list<string> */
    private function navLabels(string $html): array
    {
        preg_match('~<nav[^>]*class="ub-sidebar__nav"[^>]*>(.*?)</nav>~s', $html, $nav);
        preg_match_all('~ub-sidebar__label">([^<]+)<~', $nav[1] ?? '', $m);

        return array_map('html_entity_decode', $m[1]);
    }

    public function test_a_waiter_lands_on_the_floor_and_sees_only_the_floor_and_my_orders(): void
    {
        $this->actingMember('waiter');
        $this->page('/')->assertRedirect(route('web.tables.order')); // D-105: products first
        $html = $this->page('/tables')->assertOk()->getContent();
        $this->assertSame(['Take an order', 'Tables and tabs', 'My orders'], $this->navLabels($html));
        $this->assertStringNotContainsString('Floor setup', $html);
        $this->assertStringNotContainsString('Counter sale', $html);
        $this->assertMatchesRegularExpression('~data-self-assign="\d+"~', $html, 'A waiter is assigned to the tabs they open.');

        foreach (['/pos', '/sales', '/cash', '/customers', '/expenses', '/reports', '/products', '/inventory', '/admin/users'] as $path) {
            $this->page($path)->assertForbidden();
        }
    }

    public function test_the_tab_page_sends_orders_and_takes_no_payment_for_a_waiter(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(10);
        [$session] = $this->servedTab($this->newTable($this->newArea()), $product, $units['bottle'], 2);

        $managerHtml = $this->page("/tables/tabs/{$session}")->assertOk()->getContent();
        $this->assertStringContainsString('data-can-settle="1"', $managerHtml);
        $this->assertStringContainsString('data-tab-pay', $managerHtml);

        $waiter = $this->colleague('waiter', $manager);
        $this->page("/tables/tabs/{$session}")->assertForbidden(); // D-105: not one of their tables yet
        $this->giveWaiter($waiter, (int) \DB::table('bar_tables')->where('id', \DB::table('table_sessions')->where('id', $session)->value('table_id'))->value('area_id'));
        $html = $this->page("/tables/tabs/{$session}")->assertOk()->getContent();
        $this->assertStringContainsString('data-can-settle="0"', $html);
        $this->assertStringContainsString('Send order', $html);
        $this->assertStringContainsString('data-tab-waiter-note', $html);
        foreach (['data-tab-pay', 'data-tab-settle', 'data-tab-close-open', 'Record payment', 'unit_cost'] as $needle) {
            $this->assertStringNotContainsString($needle, $html, $needle);
        }
    }

    public function test_my_orders_page_follows_the_role(): void
    {
        [$manager] = $this->actingMember('manager');
        $html = $this->page('/tables/my-orders')->assertOk()->getContent();
        $this->assertStringContainsString('data-ub-my-orders', $html);
        $this->assertStringContainsString('data-orders-waiter', $html, 'A manager may pick a member.');

        foreach (['cashier' => 200, 'waiter' => 200, 'stock_manager' => 403] as $role => $status) {
            $this->colleague($role, $manager);
            $response = $this->page('/tables/my-orders')->assertStatus($status);
            if ($status === 200) {
                $this->assertStringNotContainsString('data-orders-waiter', $response->getContent(), "{$role} sees only their own orders");
                $this->assertStringNotContainsString('cost', strtolower(strip_tags($response->getContent())), $role);
            }
        }
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->page('/tables/my-orders')->assertRedirect('/login?return=%2Ftables%2Fmy-orders');
    }
}
