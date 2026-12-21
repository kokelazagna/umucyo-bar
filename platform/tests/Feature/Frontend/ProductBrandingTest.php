<?php

namespace Tests\Feature\Frontend;

use App\Notifications\PasswordResetLink;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Reports\ReportsFixtures;
use Tests\TestCase;

/**
 * D-142: ServeGrid is the software, CodeBridge Academy the company behind it, and a bar is an organization with its
 * own name. The three never replace each other.
 */
class ProductBrandingTest extends TestCase
{
    use DatabaseTransactions, ReportsFixtures;

    public function test_pages_before_sign_in_carry_the_product(): void
    {
        foreach (['/login', '/forgot-password', '/platform/login', '/offline'] as $page) {
            $this->get($page)->assertOk()->assertSee('· ServeGrid</title>', false)->assertDontSee('Umucyo')->assertDontSee('BSSBMS');
        }
        $this->get('/login')->assertSee('A CodeBridge Academy Product')->assertSee('Run Your Hospitality Business Smarter.');
    }

    /** Changing the product name must not rename the session cookie: that would sign everyone out. */
    public function test_the_product_name_does_not_come_from_the_environment(): void
    {
        $this->assertSame('ServeGrid', config('product.name'));
        $this->assertSame(config('product.name'), config('app.name'));
        $this->assertSame(env('SESSION_COOKIE') ?: str((string) env('APP_NAME', 'laravel'))->slug().'-session', config('session.cookie'));
    }

    public function test_the_installed_app_is_named_after_the_product_and_keeps_its_identity(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true);
        $this->assertSame(['ServeGrid', 'ServeGrid'], [$manifest['name'], $manifest['short_name']]);
        $this->assertSame(['/', '/', '/'], [$manifest['id'], $manifest['start_url'], $manifest['scope']]); // same app on installed devices
        foreach ($manifest['icons'] as $icon) {
            [$width] = (array) getimagesize(public_path($icon['src']));
            $this->assertSame($icon['sizes'], $width.'x'.$width);
        }
    }

    /** Two bars: each page and each export carries its own bar, never another one and never the product in its place. */
    public function test_each_bar_keeps_its_own_name(): void
    {
        $names = [];
        foreach (['Kivu Lounge', 'Hill & Lake Hotel'] as $name) {
            [, $organization] = $this->actingMember('manager');
            DB::table('organizations')->where('id', $organization->id)->update(['name' => $name]);
            $names[] = $name;

            $this->get('/')->assertOk()->assertSee($name)->assertSee('· ServeGrid</title>', false)->assertDontSee('Umucyo');
            $this->get('/reports/daily_sales/print?organization_id=1')->assertOk() // an id from the browser changes nothing
                ->assertSee('<p class="ub-print__business">'.e($name).'</p>', false)->assertSee('· '.e($name).'</title>', false)
                ->assertSee('Printed with ServeGrid')->assertDontSee('ub-logo__mark', false)->assertDontSee('Umucyo');
            $csv = $this->export('daily_sales', ['format' => 'csv'])->assertOk()->streamedContent();
            $this->assertStringContainsString($name.' - ', $csv);
            $this->assertStringNotContainsString('Umucyo Bar', $csv);
            $this->assertStringNotContainsString('ServeGrid', $csv);
            foreach (array_diff($names, [$name]) as $other) {
                $this->assertStringNotContainsString($other, $csv);
            }
            $this->app['auth']->forgetGuards();
        }
    }

    public function test_emails_carry_the_product(): void
    {
        $mail = (new PasswordResetLink('token', 'aline@example.test', 'Aline'))->toMail(new \stdClass);
        $this->assertSame('Reset your ServeGrid password', $mail->subject);
        $html = (string) $mail->render();
        $this->assertStringContainsString('ServeGrid', $html);
        $this->assertStringNotContainsString('Umucyo', $html);
        $this->assertSame('ServeGrid', config('mail.from.name'));
    }
}
