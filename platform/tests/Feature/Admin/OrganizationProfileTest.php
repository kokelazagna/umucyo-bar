<?php

namespace Tests\Feature\Admin;

use App\Models\OrganizationProfile;
use App\Support\Admin\LogoImage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

/** D-143: a bar's contacts and logo: saved by its owner, printed on its own documents, never on another bar's. */
class OrganizationProfileTest extends TestCase
{
    use AdminFixtures, DatabaseTransactions;

    private const DETAILS = ['legal_name' => 'Kivu Lounge Ltd', 'tin' => '100200300', 'phone' => '+250 788 000 000', 'email' => 'hello@kivu.test',
        'website' => 'www.kivu.test', 'address' => 'KG 7 Ave, Kigali', 'receipt_note' => 'Murakoze!'];

    private function picture(int $width, int $height, string $type = 'png'): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        ('image'.$type)($image);

        return 'data:image/'.$type.';base64,'.base64_encode((string) ob_get_clean());
    }

    public function test_the_owner_saves_the_details_and_only_the_sent_fields_change(): void
    {
        [, $org] = $this->actingMember('owner');
        $this->api()->getJson('/api/v1/organization')->assertOk()->assertJsonPath('data.phone', null)->assertJsonPath('data.logo', null);
        $this->api()->putJson('/api/v1/organization', ['name' => $org->name])->assertOk();
        $this->assertSame(0, DB::table('organization_profiles')->where('organization_id', $org->id)->count(), 'nothing filled in: no row');

        $saved = $this->api()->putJson('/api/v1/organization', ['name' => $org->name, 'organization_id' => 1] + self::DETAILS)->assertOk()->json('data');
        $this->assertSame(self::DETAILS, array_intersect_key($saved, self::DETAILS));
        $this->api()->putJson('/api/v1/organization', ['name' => $org->name, 'website' => ''])->assertOk()
            ->assertJsonPath('data.website', null)->assertJsonPath('data.phone', self::DETAILS['phone']);
        $this->assertSame(1, DB::table('organization_profiles')->where('organization_id', $org->id)->count());
        $this->assertSame(['Changed: '.implode(', ', array_keys(self::DETAILS)), 'Changed: website'], $this->audits($org->id, 'organization_profile_update'));
    }

    public function test_wrong_details_are_refused_and_nothing_is_saved(): void
    {
        [, $org] = $this->actingMember('owner');
        foreach (['tin' => '12345', 'phone' => 'call me', 'email' => 'nobody', 'website' => 'my bar', 'address' => str_repeat('x', 251)] as $field => $bad) {
            $this->api()->putJson('/api/v1/organization', ['name' => 'Other name', $field => $bad])->assertStatus(422)->assertJsonValidationErrors($field);
        }
        $this->assertSame($org->name, DB::table('organizations')->where('id', $org->id)->value('name'));
        $this->assertSame(0, DB::table('organization_profiles')->where('organization_id', $org->id)->count());
    }

    public function test_the_logo_is_drawn_again_as_a_small_png_and_can_be_removed(): void
    {
        [, $org] = $this->actingMember('owner');
        foreach (['png', 'jpeg', 'webp'] as $type) {
            $uri = $this->api()->putJson('/api/v1/organization/logo', ['logo' => $this->picture(1000, 500, $type)])->assertOk()->json('data.logo');
            $size = getimagesizefromstring((string) base64_decode(substr($uri, strlen('data:image/png;base64,'))));
            $this->assertSame([480, 240, IMAGETYPE_PNG], [$size[0], $size[1], $size[2]]);
        }
        $svg = 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $fake = 'data:image/png;base64,'.base64_encode('<?php echo 1;');
        foreach (['', 'https://example.test/logo.png', $svg, $fake, ['x']] as $bad) {
            $this->assertNotSame(200, $this->api()->putJson('/api/v1/organization/logo', ['logo' => $bad])->status());
        }
        $this->assertNull(LogoImage::fromDataUri($this->picture(4001, 1)), 'too large to unpack');
        $this->assertNotNull(DB::table('organization_profiles')->where('organization_id', $org->id)->value('logo'));
        $this->api()->deleteJson('/api/v1/organization/logo')->assertOk()->assertJsonPath('data.logo', null);
    }

    public function test_only_the_owner_may_change_them(): void
    {
        foreach (['manager', 'cashier', 'stock_manager', 'waiter'] as $role) {
            $this->actingMember($role);
            $this->api()->putJson('/api/v1/organization', ['name' => 'Other', 'phone' => '1'])->assertForbidden();
            $this->api()->putJson('/api/v1/organization/logo', ['logo' => $this->picture(10, 10)])->assertForbidden();
            $this->api()->deleteJson('/api/v1/organization/logo')->assertForbidden();
        }
    }

    public function test_each_bar_prints_and_exports_only_its_own_details(): void
    {
        [, $first] = $this->actingMember('owner');
        $this->api()->putJson('/api/v1/organization', ['name' => 'Kivu Lounge'] + self::DETAILS)->assertOk();
        $logo = $this->api()->putJson('/api/v1/organization/logo', ['logo' => $this->picture(20, 10)])->assertOk()->json('data.logo');
        $this->get('/reports/daily_sales/print')->assertOk()->assertSee('KG 7 Ave, Kigali')->assertSee('+250 788 000 000')
            ->assertSee('TIN 100200300')->assertSee($logo, false);
        $this->assertSame(1, OrganizationProfile::withoutGlobalScopes()->where('organization_id', $first->id)->count());

        $export = $this->api()->get('/api/v1/organization/export')->assertOk();
        $zip = new ZipArchive;
        $zip->open($export->baseResponse->getFile()->getPathname());
        $csv = (string) $zip->getFromName('organization_profiles.csv');
        $this->assertStringContainsString('KG 7 Ave, Kigali', $csv);
        $this->assertStringNotContainsString('logo', $csv);
        $this->assertSame(substr($logo, strlen('data:image/png;base64,')), base64_encode((string) $zip->getFromName('logo.png')));
        $zip->close();

        $this->app['auth']->forgetGuards();
        $this->actingMember('owner'); // another bar
        $this->get('/reports/daily_sales/print?organization_id='.$first->id)->assertOk()->assertDontSee('KG 7 Ave')->assertDontSee('100200300')->assertDontSee('ub-print__logo', false);
        $this->api()->getJson('/api/v1/organization?organization_id='.$first->id)->assertOk()->assertJsonPath('data.phone', null)->assertJsonPath('data.logo', null);
        $this->api()->deleteJson('/api/v1/organization/logo', ['organization_id' => $first->id])->assertOk();
        $this->assertNotNull(DB::table('organization_profiles')->where('organization_id', $first->id)->value('logo'));
    }
}
