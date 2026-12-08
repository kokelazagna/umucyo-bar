<?php

namespace Tests\Feature\Frontend;

use App\Reports\ReportCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Money\MoneyFixtures;
use Tests\TestCase;

/**
 * F5 (D-093/D-094): the report library (/reports), one report (/reports/{slug}) and its print view
 * (/reports/{slug}/print), frames over the accepted B9 API. These tests check who may open which report
 * (reports.sales_money: manager; reports.stock: manager, stock manager; owner both), that an unknown
 * report is a 404 page, the markup per report kind, the navigation and that the pages carry no inline code.
 */
class F5ReportsPagesTest extends TestCase
{
    use DatabaseTransactions, MoneyFixtures;

    private function page(string $path): TestResponse
    {
        return $this->nextRequest()->withHeaders(['Accept' => 'text/html'])->get($path);
    }

    private function logout(): void
    {
        $this->nextRequest()->post('/api/v1/auth/logout', [], ['Accept' => 'application/json', 'Referer' => 'http://localhost/']);
        $this->nextRequest();
    }

    /** @return list<string> */
    private function slugs(string $ability): array
    {
        return array_keys(array_filter(ReportCatalog::REPORTS, fn (array $r) => $r['ability'] === $ability));
    }

    public function test_reports_follow_the_role(): void
    {
        $matrix = [
            //               library money stock
            'owner' => [200, 200, 200],
            'manager' => [200, 200, 200],
            'stock_manager' => [200, 403, 200],
            'cashier' => [403, 403, 403],
        ];
        foreach ($matrix as $role => [$library, $money, $stock]) {
            $this->actingMember($role);
            $this->page('/reports')->assertStatus($library);
            foreach ($this->slugs(ReportCatalog::SALES_MONEY) as $slug) {
                $this->page("/reports/{$slug}")->assertStatus($money);
            }
            foreach ($this->slugs(ReportCatalog::STOCK) as $slug) {
                $this->page("/reports/{$slug}")->assertStatus($stock);
            }
            $this->page('/reports/net_profit/print')->assertStatus($money);
            $this->page('/reports/stock_balance/print')->assertStatus($stock);
            $this->logout();
        }
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->page('/reports')->assertRedirect('/login?return=%2Freports');
        $this->page('/reports/daily_sales')->assertRedirect('/login?return=%2Freports%2Fdaily_sales');
    }

    public function test_an_unknown_report_is_not_found(): void
    {
        $this->actingMember('manager');
        $this->page('/reports/no_such_report')->assertNotFound()->assertSee('Error 404');
        $this->page('/reports/no_such_report/print')->assertNotFound();
        $this->page('/reports/Daily-Sales')->assertNotFound();
    }

    public function test_the_library_lists_only_the_reports_of_the_role(): void
    {
        $this->actingMember('manager');
        $html = $this->page('/reports')->assertOk()->getContent();
        $this->assertSame(15, substr_count($html, 'data-report-item'));
        foreach (ReportCatalog::REPORTS as $slug => $info) {
            $this->assertStringContainsString(route('web.reports.show', $slug), $html, $slug);
        }
        $this->logout();

        $this->actingMember('stock_manager');
        $html = $this->page('/reports')->assertOk()->getContent();
        $this->assertSame(6, substr_count($html, 'data-report-item'));
        foreach ($this->slugs(ReportCatalog::SALES_MONEY) as $slug) {
            $this->assertStringNotContainsString(route('web.reports.show', $slug), $html, $slug);
        }
        $this->assertStringNotContainsString('>Money<', $html);
    }

    public function test_report_pages_have_the_controls_of_their_kind(): void
    {
        $this->actingMember('manager');
        $range = $this->page('/reports/daily_sales')->assertOk()->getContent();
        foreach (['data-ub-report="daily_sales"', 'data-kind="range"', 'data-preset="today"', 'data-preset="last_month"', 'name="from"', 'name="to"',
            'data-report-export="xlsx"', 'data-report-export="csv"', 'data-report-print-link', 'data-report-chart-card', 'data-chart="methods"',
            'data-report-summary', 'data-report-totals', 'id="report-per-page"'] as $needle) {
            $this->assertStringContainsString($needle, $range, $needle);
        }
        $snapshot = $this->page('/reports/stock_balance')->assertOk()->getContent();
        $this->assertStringContainsString('data-kind="snapshot"', $snapshot);
        foreach (['data-preset=', 'name="from"'] as $needle) {
            $this->assertStringNotContainsString($needle, $snapshot, "snapshot: {$needle}");
        }
        // Charts: D-094 plus the owner's request for more charts (2026-12-08); none on the other reports.
        foreach (['weekly_sales' => 'revenue', 'monthly_sales' => 'revenue', 'gross_profit' => 'profit', 'product_sales' => 'top',
            'stock_balance' => 'top', 'customer_debt' => 'top', 'supplier_balance' => 'top', 'daily_expense' => 'categories'] as $slug => $chart) {
            $this->assertStringContainsString('data-chart="'.$chart.'"', $this->page("/reports/{$slug}")->getContent(), $slug);
        }
        foreach (['net_profit', 'purchases', 'low_stock', 'expired', 'damaged', 'cash_reconciliation'] as $slug) {
            $this->assertStringNotContainsString('data-report-chart-card', $this->page("/reports/{$slug}")->getContent(), $slug);
        }

        $print = $this->page('/reports/daily_sales/print')->assertOk()->getContent();
        foreach (['data-ub-report-print="daily_sales"', 'data-print-now', 'data-print-head', 'data-print-totals', 'data-print-too-many'] as $needle) {
            $this->assertStringContainsString($needle, $print, $needle);
        }
        $this->assertDoesNotMatchRegularExpression('~ub-sidebar~', $print, 'the print view has no shell');
    }

    public function test_navigation_links_the_reports_and_marks_them_current(): void
    {
        $this->actingMember('manager');
        $home = $this->page('/')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('~ub-sidebar__link--soon[^>]*>(?:(?!</a>).)*Reports~s', $home);
        foreach (['/reports', '/reports/gross_profit'] as $path) {
            $html = $this->page($path)->assertOk()->getContent();
            preg_match('~<a href="'.preg_quote(url('/reports'), '~').'"[^>]*>~', $html, $link);
            $this->assertStringContainsString('aria-current="page"', $link[0] ?? '', $path);
        }
        $this->logout();

        $this->actingMember('cashier');
        $this->assertStringNotContainsString('href="'.url('/reports').'"', $this->page('/')->getContent());
    }

    public function test_pages_carry_the_nonce_csp_and_no_inline_code(): void
    {
        $this->actingMember('manager');
        foreach (['/reports', '/reports/daily_sales', '/reports/stock_balance', '/reports/net_profit/print'] as $path) {
            $response = $this->page($path)->assertOk();
            $this->assertStringContainsString("script-src 'self' 'nonce-", (string) $response->headers->get('Content-Security-Policy'), $path);
            $this->assertDoesNotMatchRegularExpression('~\son(click|load|submit|change|input)=~i', $response->getContent(), $path);
            $this->assertDoesNotMatchRegularExpression('~\sstyle="~i', $response->getContent(), $path);
        }
    }

    public function test_the_pages_hold_no_figures(): void
    {
        // Every number is loaded from the API, which takes the organization from the session (P-038,
        // cross-tenant tests in tests/Feature/Reports). The page markup itself carries no amount.
        $this->actingMember('manager');
        foreach (['/reports/daily_sales', '/reports/net_profit', '/reports/customer_debt/print'] as $path) {
            $this->assertDoesNotMatchRegularExpression('~\d RWF~', $this->page($path)->assertOk()->getContent(), $path);
        }
    }
}
