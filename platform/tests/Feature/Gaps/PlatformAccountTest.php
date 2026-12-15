<?php

namespace Tests\Feature\Gaps;

use App\Http\Controllers\Platform\PlatformAccountController;
use App\Models\PlatformAdmin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Admin\AdminFixtures;
use Tests\TestCase;

/** D-119: the platform administrator's own profile, password and theme menu, and the settings page. */
class PlatformAccountTest extends TestCase
{
    use AdminFixtures, DatabaseTransactions;

    private const NEW_PASSWORD = 'A-New-Long-Password-1';

    private function signIn(PlatformAdmin $admin, string $password = self::PASSWORD): TestResponse
    {
        Cache::flush();

        return $this->nextRequest()->spa()->postJson('/api/v1/platform/auth/login', ['login' => $admin->username, 'password' => $password]);
    }

    private function send(string $path, array $body): TestResponse
    {
        return $this->nextRequest()->spa()->putJson('/api/v1/platform/'.$path, $body);
    }

    private function page(string $path): TestResponse
    {
        return $this->nextRequest()->withHeaders(['Accept' => 'text/html'])->get($path);
    }

    public function test_guests_cannot_reach_the_account(): void
    {
        $this->send('me', ['full_name' => 'X Y', 'email' => 'x@ops.test'])->assertUnauthorized();
        $this->send('me/password', [])->assertUnauthorized();
        $this->page('/platform/profile')->assertRedirect(route('web.platform.login'));
        $this->page('/platform/settings')->assertRedirect(route('web.platform.login'));
    }

    public function test_the_profile_changes_only_the_own_name_and_email(): void
    {
        $other = $this->platformAdmin();
        $me = $this->platformAdmin();
        $this->signIn($me)->assertOk();

        $this->send('me', ['full_name' => '', 'email' => 'nope'])->assertStatus(422)->assertJsonValidationErrors(['full_name', 'email']);
        $this->send('me', ['full_name' => 'New Name', 'email' => $other->email])->assertStatus(422)->assertJsonValidationErrors('email');

        $email = 'me_'.uniqid().'@ops.test';
        $this->send('me', ['id' => $other->id, 'full_name' => 'New Name', 'email' => $email, 'username' => 'hacked', 'status' => 'disabled'])
            ->assertOk()->assertJsonPath('data.full_name', 'New Name')->assertJsonPath('data.username', $me->username);
        $row = $me->refresh();
        $this->assertSame(['New Name', $email, 'active'], [$row->full_name, $row->email, $row->status->value]);
        $this->assertSame('Ops', $other->refresh()->full_name);
        $this->assertSame(1, DB::table('audit_logs')->whereNull('organization_id')->where('action', 'platform_admin_profile_update')
            ->where('details', $me->username.'; platform_admin_id: '.$me->id)->count());
    }

    public function test_the_password_needs_the_current_one_and_a_strong_new_one(): void
    {
        $me = $this->platformAdmin();
        $this->signIn($me)->assertOk();
        $change = fn (string $current, string $new, ?string $again = null) => $this->send('me/password',
            ['current_password' => $current, 'password' => $new, 'password_confirmation' => $again ?? $new]);

        $change(self::PASSWORD, 'Short-1')->assertStatus(422)->assertJsonValidationErrors('password');
        $change(self::PASSWORD, self::NEW_PASSWORD, 'Another-Password-1')->assertStatus(422)->assertJsonValidationErrors('password');
        $this->assertSame([PlatformAccountController::WRONG_PASSWORD],
            $change('wrong', self::NEW_PASSWORD)->assertStatus(422)->json('errors.current_password'));
        $change('wrong', self::NEW_PASSWORD)->assertStatus(422);
        $change('wrong', self::NEW_PASSWORD)->assertStatus(422);
        $change(self::PASSWORD, self::NEW_PASSWORD)->assertStatus(429);
        $this->assertTrue(password_verify(self::PASSWORD, $me->refresh()->password_hash));

        Cache::flush();
        $change(self::PASSWORD, self::NEW_PASSWORD)->assertOk();
        $this->nextRequest()->spa()->getJson('/api/v1/platform/me')->assertOk(); // this session continues
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'platform_admin_password_change')
            ->where('details', $me->username.'; platform_admin_id: '.$me->id)->count());
        $this->signIn($me)->assertStatus(422);
        $this->signIn($me, self::NEW_PASSWORD)->assertOk();
    }

    public function test_a_password_changed_elsewhere_ends_this_session(): void
    {
        $me = $this->platformAdmin();
        $this->signIn($me)->assertOk();
        $this->nextRequest()->spa()->getJson('/api/v1/platform/me')->assertOk();

        $me->forceFill(['password_hash' => password_hash(self::NEW_PASSWORD, PASSWORD_BCRYPT)])->save(); // another device
        $this->nextRequest()->spa()->getJson('/api/v1/platform/me')->assertUnauthorized();
        $this->page('/platform/overview')->assertRedirect(route('web.platform.login'));
    }

    public function test_the_console_offers_theme_profile_and_settings(): void
    {
        $me = $this->platformAdmin();
        $this->signIn($me)->assertOk();

        $this->page('/platform/profile')->assertOk()->assertSee('data-ub-theme-menu', false)->assertSee($me->email)
            ->assertSee('PUT platform/me/password', false)->assertSee('data-ub-logout="platform/auth/logout"', false)
            ->assertSee(route('web.platform.settings'), false);
        config(['billing.seller.tin' => '100200300']);
        $this->page('/platform/settings')->assertOk()->assertSee('PUT platform/settings', false)->assertSee('100200300');
    }
}
