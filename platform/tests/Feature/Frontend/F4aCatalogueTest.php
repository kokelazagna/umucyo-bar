<?php

namespace Tests\Feature\Frontend;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\Feature\MasterData\MasterDataFixtures;
use Tests\TestCase;

/**
 * F4a (D-078/D-079): products, categories and suppliers. The pages are frames
 * over the accepted B4 API; these tests check who may open them, that the
 * conversion part is only for settings.manage (manager, owner), that another
 * organization's product or supplier is a 404 page, the navigation and that
 * the pages carry no inline code.
 */
class F4aCatalogueTest extends TestCase
{
    use DatabaseTransactions, MasterDataFixtures;

    private function page(string $path): TestResponse
    {
        return $this->nextRequest()->withHeaders(['Accept' => 'text/html'])->get($path);
    }

    private function supplier(): int
    {
        return (int) $this->spa()->postJson('/api/v1/suppliers', ['name' => 'Supplier '.$this->token(), 'status' => 'active'])
            ->assertCreated()->json('data.id');
    }

    /** @return array{0: int, 1: int} [product id, supplier id] in the signed-in member's organization */
    private function records(): array
    {
        $product = $this->newProduct($this->newCategory());

        return [(int) $product['id'], $this->supplier()];
    }

    public function test_catalogue_pages_follow_the_role(): void
    {
        foreach (['owner' => 200, 'manager' => 200, 'stock_manager' => 200, 'cashier' => 403] as $role => $status) {
            $this->actingMember($role === 'cashier' ? 'manager' : $role);
            [$product, $supplier] = $this->records();
            if ($role === 'cashier') {
                $this->actingMember('cashier');
            }
            foreach (['/products', '/products/new', '/products/categories', "/products/{$product}", '/suppliers', "/suppliers/{$supplier}"] as $path) {
                $this->page($path)->assertStatus($role === 'cashier' ? 403 : $status);
            }
            $this->nextRequest()->post('/api/v1/auth/logout', [], ['Accept' => 'application/json', 'Referer' => 'http://localhost/']);
            $this->nextRequest();
        }
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->page('/products')->assertRedirect('/login?return=%2Fproducts');
        $this->page('/suppliers/3')->assertRedirect('/login?return=%2Fsuppliers%2F3');
    }

    public function test_the_conversion_history_is_only_for_settings_managers(): void
    {
        foreach (['manager' => true, 'owner' => true, 'stock_manager' => false] as $role => $shown) {
            $this->actingMember($role);
            [$product] = $this->records();
            $html = $this->page("/products/{$product}")->assertOk()->getContent();
            $this->assertStringContainsString('data-ub-product="'.$product.'"', $html, $role);
            $this->assertStringContainsString('data-can-convert="'.($shown ? '1' : '0').'"', $html, $role);
            foreach (['data-product-conversion-form', 'data-product-history', 'id="product-conversion"'] as $needle) {
                $shown ? $this->assertStringContainsString($needle, $html, "{$role}: {$needle}")
                    : $this->assertStringNotContainsString($needle, $html, "{$role}: {$needle}");
            }
            $this->nextRequest()->post('/api/v1/auth/logout', [], ['Accept' => 'application/json', 'Referer' => 'http://localhost/']);
            $this->nextRequest();
        }
    }

    public function test_the_new_product_page_has_no_toggle_or_history(): void
    {
        $this->actingMember('manager');
        $html = $this->page('/products/new')->assertOk()->getContent();
        $this->assertStringContainsString('data-ub-product=""', $html);
        $this->assertStringNotContainsString('id="product-toggle"', $html);
        $this->assertStringNotContainsString('data-product-history', $html);
        $this->assertStringContainsString('Create product', $html);
    }

    public function test_records_of_another_organization_are_not_found(): void
    {
        $this->actingMember('manager');
        [$foreignProduct, $foreignSupplier] = $this->records();

        $this->actingMember('manager');
        [$product, $supplier] = $this->records();

        $this->page("/products/{$product}")->assertOk();
        $this->page("/suppliers/{$supplier}")->assertOk();
        $this->page("/products/{$foreignProduct}")->assertNotFound()->assertSee('Error 404');
        $this->page("/suppliers/{$foreignSupplier}")->assertNotFound()->assertSee('Error 404');
        $this->page('/products/abc')->assertNotFound();
        $this->page('/suppliers/abc')->assertNotFound();
    }

    public function test_navigation_links_products_and_suppliers_and_marks_sub_pages_current(): void
    {
        $this->actingMember('stock_manager');
        [$product, $supplier] = $this->records();

        foreach (['/products' => 'Products', '/products/categories' => 'Products', "/products/{$product}" => 'Products', "/suppliers/{$supplier}" => 'Suppliers'] as $path => $label) {
            $html = $this->page($path)->assertOk()->getContent();
            preg_match('~<a href="'.preg_quote(url($label === 'Products' ? '/products' : '/suppliers'), '~').'"[^>]*>~', $html, $link);
            $this->assertStringContainsString('aria-current="page"', $link[0] ?? '', $path);
        }
    }

    public function test_lists_offer_rows_per_page_and_bulk_deactivate_but_no_delete(): void
    {
        $this->actingMember('stock_manager');
        foreach (['/products' => 'products', '/products/categories' => 'categories', '/suppliers' => 'suppliers'] as $path => $id) {
            $html = $this->page($path)->assertOk()->getContent();
            $this->assertStringContainsString('id="'.$id.'-per-page"', $html, $path);
            foreach ([10, 25, 50, 100] as $size) {
                $this->assertStringContainsString('<option value="'.$size.'"', $html, "{$path}: {$size}");
            }
            $this->assertStringContainsString('data-list-select-all', $html, $path);
            $this->assertStringContainsString('data-list-bulk-action="deactivate"', $html, $path);
            $this->assertStringContainsString('data-list-bulk-action="activate"', $html, $path);
            $this->assertDoesNotMatchRegularExpression('~data-list-bulk-action="delete"|>\s*Delete\s*<~i', $html, $path);
        }
        [, $supplier] = $this->records();
        $show = $this->page("/suppliers/{$supplier}")->getContent();
        $this->assertStringContainsString('id="purchases-per-page"', $show);
        foreach (['purchases-q', 'purchases-status', 'purchases-from', 'purchases-to'] as $field) {
            $this->assertStringContainsString('id="'.$field.'"', $show, $field);
        }
        foreach (['/products/categories' => 'categories-q', '/suppliers' => 'suppliers-q'] as $path => $field) {
            $this->assertStringContainsString('id="'.$field.'" name="q"', $this->page($path)->getContent(), $path);
        }

        $products = $this->page('/products')->getContent();
        $this->assertMatchesRegularExpression('~<th[^>]*>\s*Code\s*</th>~', $products);
        $this->assertMatchesRegularExpression('~<th[^>]*>\s*Barcode\s*</th>~', $products);
        $this->assertStringNotContainsString('>Apply<', $products, 'filters are live');
        $this->assertSame(1, substr_count($products, '<tbody'), 'one tbody, filled by the list helper');
    }

    public function test_the_sales_history_has_live_filters_and_rows_per_page(): void
    {
        $this->actingMember('manager');
        $html = $this->page('/sales')->assertOk()->getContent();
        $this->assertStringContainsString('id="sales-per-page"', $html);
        $this->assertStringContainsString('data-list-form', $html);
        $this->assertStringNotContainsString('>Apply<', $html);
        $this->assertSame(1, substr_count($html, '<tbody'));
    }

    public function test_the_product_form_pairs_fields_on_wide_screens(): void
    {
        $this->actingMember('manager');
        $html = $this->page('/products/new')->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'ub-form-grid ub-form-grid--2'));
    }

    public function test_pages_carry_the_nonce_csp_and_no_inline_code(): void
    {
        $this->actingMember('manager');
        [$product, $supplier] = $this->records();
        foreach (['/products', '/products/new', '/products/categories', "/products/{$product}", '/suppliers', "/suppliers/{$supplier}"] as $path) {
            $response = $this->page($path)->assertOk();
            $this->assertStringContainsString("script-src 'self' 'nonce-", (string) $response->headers->get('Content-Security-Policy'), $path);
            $this->assertDoesNotMatchRegularExpression('~\son(click|load|submit|change|input)=~i', $response->getContent(), $path);
            $this->assertDoesNotMatchRegularExpression('~\sstyle="~i', $response->getContent(), $path);
        }
    }
}
