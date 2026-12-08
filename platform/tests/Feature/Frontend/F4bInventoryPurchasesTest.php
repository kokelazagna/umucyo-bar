<?php

namespace Tests\Feature\Frontend;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Purchasing\PurchasingFixtures;
use Tests\TestCase;

/**
 * F4b (D-078/D-079): inventory (stock, movements, adjustments) and purchases (list, new, purchase page).
 * The pages are frames over the accepted B5/B6 API; these tests check who may open them, that another
 * organization's purchase is a 404 page, the navigation, the row actions (never a delete) and that the
 * pages carry no inline code.
 */
class F4bInventoryPurchasesTest extends TestCase
{
    use DatabaseTransactions, PurchasingFixtures;

    private function page(string $path): TestResponse
    {
        return $this->nextRequest()->withHeaders(['Accept' => 'text/html'])->get($path);
    }

    private function purchase(): int
    {
        [$product, $units] = $this->stockProduct();

        return $this->newPurchase($this->newSupplier(), [[$product, $units['bottle'], 2, '900']]);
    }

    private function logout(): void
    {
        $this->nextRequest()->post('/api/v1/auth/logout', [], ['Accept' => 'application/json', 'Referer' => 'http://localhost/']);
        $this->nextRequest();
    }

    public function test_inventory_and_purchase_pages_follow_the_role(): void
    {
        foreach (['owner' => 200, 'manager' => 200, 'stock_manager' => 200, 'cashier' => 403] as $role => $status) {
            $this->actingMember($role === 'cashier' ? 'manager' : $role);
            $purchase = $this->purchase();
            if ($role === 'cashier') {
                $this->actingMember('cashier');
            }
            foreach (['/inventory', '/inventory/movements', '/inventory/adjustments', '/purchases', '/purchases/new', "/purchases/{$purchase}", "/purchases/{$purchase}/invoice"] as $path) {
                $this->page($path)->assertStatus($status);
            }
            $this->logout();
        }
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->page('/inventory')->assertRedirect('/login?return=%2Finventory');
        $this->page('/purchases/4')->assertRedirect('/login?return=%2Fpurchases%2F4');
    }

    public function test_a_purchase_of_another_organization_is_not_found(): void
    {
        $this->actingMember('manager');
        $foreign = $this->purchase();

        $this->actingMember('manager');
        $own = $this->purchase();

        $this->page("/purchases/{$own}")->assertOk()->assertSee('data-ub-purchase="'.$own.'"', false);
        $this->page("/purchases/{$foreign}")->assertNotFound()->assertSee('Error 404');
        $this->page("/purchases/{$foreign}/invoice")->assertNotFound();
        $invoice = $this->page("/purchases/{$own}/invoice")->assertOk()->getContent();
        foreach (['data-ub-purchase-invoice="'.$own.'"', 'Purchase invoice', 'Balance due', 'data-invoice-lines', 'data-invoice-print'] as $needle) {
            $this->assertStringContainsString($needle, $invoice, $needle);
        }
        $this->assertStringContainsString(url("/purchases/{$own}/invoice").'?print=1', $this->page("/purchases/{$own}")->getContent());
        $this->page('/purchases/abc')->assertNotFound();
    }

    public function test_navigation_links_inventory_and_purchases_and_marks_sub_pages_current(): void
    {
        $this->actingMember('stock_manager');
        $purchase = $this->purchase();
        $home = $this->page('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('Inventory (arrives in F4)', $home);
        $this->assertStringNotContainsString('Purchases (arrives in F4)', $home);

        foreach (['/inventory' => '/inventory', '/inventory/movements' => '/inventory', '/inventory/adjustments' => '/inventory',
            '/purchases/new' => '/purchases', "/purchases/{$purchase}" => '/purchases'] as $path => $nav) {
            $html = $this->page($path)->assertOk()->getContent();
            preg_match('~<a href="'.preg_quote(url($nav), '~').'"[^>]*>~', $html, $link);
            $this->assertStringContainsString('aria-current="page"', $link[0] ?? '', $path);
        }
        $movements = $this->page('/inventory/movements')->getContent();
        $this->assertMatchesRegularExpression('~<a class="ub-tabs__tab" href="'.preg_quote(url('/inventory/movements'), '~').'"\s+aria-current="page"~', $movements);
    }

    public function test_lists_have_live_filters_rows_per_page_and_row_actions_but_no_delete(): void
    {
        $this->actingMember('manager');
        foreach (['/inventory' => 'stock', '/purchases' => 'purchases', '/products' => 'products', '/suppliers' => 'suppliers', '/sales' => 'sales'] as $path => $id) {
            $html = $this->page($path)->assertOk()->getContent();
            $this->assertStringContainsString('id="'.$id.'-per-page"', $html, $path);
            $this->assertStringContainsString('data-list-form', $html, $path);
            $this->assertStringNotContainsString('>Apply<', $html, $path);
            $this->assertMatchesRegularExpression('~<th[^>]*ub-table__actions[^>]*>\s*Actions\s*</th>~', $html, $path);
            $this->assertStringContainsString('data-row-view', $html, $path);
            $this->assertDoesNotMatchRegularExpression('~data-row-delete|>\s*Delete\s*<~i', $html, $path);
        }
        $products = $this->page('/products')->getContent();
        foreach (['data-row-edit', 'data-row-toggle', 'id="product-view"'] as $needle) {
            $this->assertStringContainsString($needle, $products, $needle);
        }
        $this->assertStringContainsString('data-row-receipt', $this->page('/sales')->getContent());
        $this->assertStringContainsString('data-adjust-row', $this->page('/inventory')->getContent());
    }

    public function test_the_purchase_page_offers_its_actions_and_dialogs(): void
    {
        $this->actingMember('manager');
        $purchase = $this->purchase();
        $html = $this->page("/purchases/{$purchase}")->assertOk()->getContent();
        $this->assertStringContainsString('data-cash-note', $html);
        $this->assertStringContainsString('data-purchase-payment', $html, 'the payment state (unpaid, partly paid, paid) is shown next to the status');
        foreach (['id="purchase-confirm"', 'id="purchase-pay"', 'id="purchase-cancel"', 'data-purchase-action="confirm"', 'data-purchase-action="pay"', 'data-purchase-action="cancel"'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        $form = $this->page('/purchases/new')->getContent();
        foreach (['data-purchase-form', 'data-purchase-lines', 'name="supplier_other"', 'data-purchase-save'] as $needle) {
            $this->assertStringContainsString($needle, $form, $needle);
        }
        $adjust = $this->page('/inventory')->getContent();
        $this->assertStringContainsString('id="stock-adjust"', $adjust);
        $this->assertStringContainsString('data-adjust-preview', $adjust);
    }

    public function test_pages_carry_the_nonce_csp_and_no_inline_code(): void
    {
        $this->actingMember('manager');
        $purchase = $this->purchase();
        foreach (['/inventory', '/inventory/movements', '/inventory/adjustments', '/purchases', '/purchases/new', "/purchases/{$purchase}", "/purchases/{$purchase}/invoice"] as $path) {
            $response = $this->page($path)->assertOk();
            $this->assertStringContainsString("script-src 'self' 'nonce-", (string) $response->headers->get('Content-Security-Policy'), $path);
            $this->assertDoesNotMatchRegularExpression('~\son(click|load|submit|change|input)=~i', $response->getContent(), $path);
            $this->assertDoesNotMatchRegularExpression('~\sstyle="~i', $response->getContent(), $path);
        }
    }
}
