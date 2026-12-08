<?php

namespace Tests\Feature\Frontend;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\MasterData\MasterDataFixtures;
use Tests\TestCase;

/**
 * F3 (D-074/D-075): the dashboard at `/`. The page is a frame over
 * GET /api/v1/dashboard (B9, B13 periods) and GET tables; these tests check
 * that each block is in the page only for the roles that may see it (the API
 * leaves the data out as well, B9 V5), that the F1 placeholder is gone and
 * that the page has no inline code.
 */
class F3DashboardTest extends TestCase
{
    use DatabaseTransactions, MasterDataFixtures;

    private const MONEY = ['data-dash-periods', 'data-dash-figure="sales"', 'data-dash-figure="net"', 'data-dash-more="debts"', 'data-dash-chart'];

    private function page(string $path = '/'): TestResponse
    {
        return $this->nextRequest()->withHeaders(['Accept' => 'text/html'])->get($path);
    }

    /** @param list<string> $needles */
    private function assertMarkup(string $html, array $needles, bool $present, string $role): void
    {
        foreach ($needles as $needle) {
            $present ? $this->assertStringContainsString($needle, $html, "{$role}: {$needle}")
                : $this->assertStringNotContainsString($needle, $html, "{$role}: {$needle}");
        }
    }

    public function test_the_dashboard_blocks_follow_the_role(): void
    {
        $blocks = [
            //               money  value  sales  tabs   open cash  sell
            'owner' => [true,  true,  true,  true,  true,  true],
            'manager' => [true,  true,  true,  true,  true,  true],
            'cashier' => [false, false, true,  true,  true,  true],
            'stock_manager' => [false, true,  false, false, false, false],
        ];

        foreach ($blocks as $role => [$money, $value, $sales, $tabs, $cash, $sell]) {
            $this->actingMember($role);
            $html = $this->page()->assertOk()->getContent();

            $this->assertStringContainsString('data-ub-dashboard', $html, $role);
            $this->assertMarkup($html, ['data-dash-cash-text', 'data-dash-low', 'data-dash-categories', 'data-dash-stock="products"'], true, $role);
            $this->assertMarkup($html, self::MONEY, $money, $role);
            $this->assertMarkup($html, ['data-dash-stock="value"'], $value, $role);
            $this->assertMarkup($html, ['data-dash-recent'], $sales, $role);
            $this->assertMarkup($html, ['data-dash-tabs'], $tabs, $role);
            $this->assertMarkup($html, ['id="pos-open-session-form"', 'data-dash-cash-open'], $cash, $role);
            $this->assertMarkup($html, ['href="'.route('web.pos').'"'], $sell, $role);
            if (! $money) {
                $this->assertStringNotContainsString('Gross profit', $html, $role);
            }

            $this->nextRequest()->post('/api/v1/auth/logout', [], ['Accept' => 'application/json', 'Referer' => 'http://localhost/']);
            $this->nextRequest();
        }
    }

    public function test_the_period_chips_offer_one_day_or_a_date_range(): void
    {
        $this->actingMember('manager');
        $html = $this->page()->assertOk()->getContent();
        $this->assertMarkup($html, ['data-period="last_month"', 'data-period="this_year"', 'data-dash-custom', 'id="dash-from" name="from"', 'id="dash-to" name="to"', 'data-dash-custom-error', 'ub-period-bar', 'data-dash-flow'], true, 'manager');
        $this->assertStringNotContainsString('<th>Customer</th>', $html, 'recent sales show a customer only on credit');

        $this->nextRequest()->post('/api/v1/auth/logout', [], ['Accept' => 'application/json', 'Referer' => 'http://localhost/']);
        $this->nextRequest();
        $this->actingMember('cashier');
        $this->assertMarkup($this->page()->assertOk()->getContent(), ['data-dash-custom', 'data-period="last_month"', 'data-dash-flow'], false, 'cashier');
    }

    public function test_the_f1_placeholder_is_replaced(): void
    {
        [$user] = $this->actingMember('manager');
        $html = $this->page()->assertOk()->getContent();

        $this->assertStringNotContainsString('Your workspace', $html);
        $this->assertStringNotContainsString('Modules for your role', $html);
        $this->assertStringNotContainsString('Arrives in', $html);
        $this->assertStringContainsString(e(Str::before($user->full_name, ' ')), $html);
        $this->assertStringContainsString('resources/js/pages/dashboard.js', $this->viteEntries($html));
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->page()->assertRedirect('/login?return=%2F');
    }

    public function test_the_dashboard_api_still_hides_money_from_cashiers(): void
    {
        $this->actingMember('cashier');
        $data = $this->nextRequest()->getJson('/api/v1/dashboard?period=this_week')->assertOk()->json('data');
        $this->assertNull($data['figures']);
        $this->assertNull($data['chart']);
        $this->assertArrayNotHasKey('value', $data['stock']);
        $this->assertIsArray($data['recent_sales']);
    }

    public function test_the_page_carries_the_nonce_csp_and_no_inline_code(): void
    {
        $this->actingMember('manager');
        $response = $this->page()->assertOk();
        $this->assertStringContainsString("script-src 'self' 'nonce-", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertDoesNotMatchRegularExpression('~\son(click|load|submit|change|input)=~i', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('~\sstyle="~i', $response->getContent());
    }

    /** The built or dev asset references in the page (Vite writes the source path in dev and the manifest name in build). */
    private function viteEntries(string $html): string
    {
        $manifest = public_path('build/manifest.json');
        if (is_file($manifest)) {
            $entry = json_decode((string) file_get_contents($manifest), true)['resources/js/pages/dashboard.js']['file'] ?? '';

            return str_contains($html, (string) $entry) && $entry !== '' ? 'resources/js/pages/dashboard.js' : $html;
        }

        return $html;
    }
}
