<?php

namespace Tests\Feature\Frontend;

use App\Http\Middleware\SecurityHeaders;
use App\Support\View\Format;
use Tests\TestCase;

/**
 * F0 (D-054, P-072, P-073): the local-only galleries, the HTML Content Security
 * Policy and the display formatting. Acceptance criteria 4, 7 and 8.
 */
class FrontendFoundationTest extends TestCase
{
    public function test_root_is_the_signed_in_home_since_f1(): void
    {
        $this->get('/')->assertRedirect('/login?return=%2F');
    }

    public function test_galleries_are_not_found_outside_local(): void
    {
        $this->assertFalse(app()->isLocal());
        $this->get('/_ui')->assertNotFound();
        $this->get('/_ui/reference')->assertNotFound();

        $this->app['env'] = 'production';
        $this->get('/_ui')->assertNotFound();
        $this->get('/_ui/reference')->assertNotFound();
    }

    public function test_component_gallery_renders_in_local(): void
    {
        $this->withoutVite();
        $this->app['env'] = 'local';

        $response = $this->get('/_ui')->assertOk();

        $response->assertSee('<a class="ub-skip-link" href="#main">Skip to main content</a>', false)
            ->assertSee('<main id="main" class="ub-main" tabindex="-1">', false)
            ->assertSee('id="i-layout-dashboard"', false)                       // icon sprite
            ->assertSee('aria-live="polite"', false)                            // toast region
            ->assertSee('role="tablist"', false)
            ->assertSee('role="alertdialog"', false)
            ->assertSee('aria-haspopup="menu"', false)
            ->assertSee('1,500 RWF');
    }

    public function test_design_reference_renders_in_local(): void
    {
        $this->withoutVite();
        $this->app['env'] = 'local';

        $this->get('/_ui/reference')->assertOk()
            ->assertSee('class="ub-pos"', false)
            ->assertSee('class="ub-floor"', false)
            ->assertSee('<figcaption class="ub-visually-hidden">Sales by day, this week</figcaption>', false)
            ->assertSee('Charge 13,200 RWF');
    }

    public function test_html_pages_get_a_nonce_policy_and_json_keeps_the_strict_one(): void
    {
        $this->withoutVite();
        $this->app['env'] = 'local';

        $html = $this->get('/_ui')->assertOk();
        $policy = (string) $html->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9]+)'/", $policy);
        preg_match("/'nonce-([A-Za-z0-9]+)'/", $policy, $nonce);
        $this->assertStringNotContainsString('unsafe-inline', $policy);
        $this->assertStringContainsString("frame-ancestors 'none'", $policy);
        // The no-flash theme script carries this request's nonce.
        $html->assertSee('<script nonce="'.$nonce[1].'">', false);
        $this->assertStringNotContainsString(' style="', (string) $html->getContent(), 'inline style attributes are blocked by the CSP');

        $this->getJson('/api/v1/health')->assertHeader('Content-Security-Policy', SecurityHeaders::CSP);
    }

    public function test_money_follows_the_legacy_rwf_format(): void
    {
        $this->assertSame('1,500 RWF', Format::money(1500));
        $this->assertSame('1,234,568 RWF', Format::money('1234567.50'));  // number_format rounds half up, as rwf()
        $this->assertSame('0 RWF', Format::money(null));
        $this->assertSame('-2,000 RWF', Format::money(-2000));
        $this->assertSame('1M', Format::compact(1_000_000));
        $this->assertSame('1.5k', Format::compact(1500));
        $this->assertSame('500k', Format::compact(500_000));
    }

    public function test_dates_are_shown_in_kigali_time(): void
    {
        $this->assertSame('Africa/Kigali', config('app.timezone'));
        $this->assertSame('7 Dec 2026, 14:05', Format::dateTime('2026-12-07T12:05:00Z'));
        $this->assertSame('8 Dec 2026', Format::date('2026-12-07T23:30:00Z'));
        $this->assertSame('', Format::date(null));
    }

    public function test_blade_directives_escape_and_format(): void
    {
        $this->assertSame('1,500 RWF', trim($this->blade('@money($a)', ['a' => 1500])->__toString()));
        $this->assertSame('7 Dec 2026, 14:05', trim($this->blade('@datetime($d)', ['d' => '2026-12-07T12:05:00Z'])->__toString()));
    }
}
