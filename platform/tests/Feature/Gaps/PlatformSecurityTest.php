<?php

namespace Tests\Feature\Gaps;

use App\Http\Controllers\Platform\PlatformPasswordResetController;
use App\Http\Controllers\Platform\PlatformSessionController;
use App\Models\Organization;
use App\Models\PlatformAdmin;
use App\Notifications\PlatformSecurityMail;
use App\Support\Auth\SecondFactor;
use App\Support\Auth\Totp;
use App\Support\Billing\PlatformSettings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Admin\AdminFixtures;
use Tests\TestCase;

/** D-120: the platform administrator's second step, password recovery, operator recovery and settings. */
class PlatformSecurityTest extends TestCase
{
    use AdminFixtures, DatabaseTransactions;

    private const NEW_PASSWORD = 'A-New-Long-Password-1';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // The per-IP route limits are not what these tests measure; SecondFactor keeps its own.
        foreach (['password-reset', 'api', 'platform'] as $limiter) {
            RateLimiter::for($limiter, fn () => Limit::none());
        }
        Notification::fake();
    }

    private function send(string $path, array $body = []): TestResponse
    {
        return $this->nextRequest()->spa()->postJson('/api/v1/platform/'.$path, $body);
    }

    private function signIn(PlatformAdmin $admin, string $password = self::PASSWORD): TestResponse
    {
        return $this->send('auth/login', ['login' => $admin->username, 'password' => $password]);
    }

    private function signedIn(): TestResponse
    {
        return $this->nextRequest()->spa()->getJson('/api/v1/platform/me');
    }

    /** @return array{0: PlatformAdmin, 1: string, 2: list<string>} administrator, app secret, backup codes; signed in */
    private function protectedAdmin(): array
    {
        $admin = $this->platformAdmin();
        $this->signIn($admin)->assertOk()->assertJsonPath('platform_admin.id', $admin->id);
        $secret = $this->send('me/authenticator', ['current_password' => self::PASSWORD])->assertOk()->json('data.secret');
        $codes = $this->send('me/authenticator/confirm', ['code' => $this->code($secret)])->assertOk()->json('data.backup_codes');

        return [$admin, $secret, $codes];
    }

    private function code(string $secret): string
    {
        return Totp::code($secret, Totp::step());
    }

    private function nextCode(): void
    {
        $this->travel(Totp::PERIOD)->seconds();
    }

    private function resetToken(PlatformAdmin $admin): string
    {
        $url = null;
        $this->send('auth/forgot-password', ['email' => $admin->email])->assertOk();
        Notification::assertSentOnDemand(PlatformSecurityMail::class, function (PlatformSecurityMail $mail, array $channels, AnonymousNotifiable $to) use ($admin, &$url) {
            if ($mail->kind === 'reset' && $to->routes['mail'] === $admin->email) {
                $url = $mail->url;
            }

            return true;
        });
        $this->assertNotNull($url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query['token'];
    }

    private function resetWith(PlatformAdmin $admin, string $token, string $code): TestResponse
    {
        return $this->send('auth/reset-password', ['email' => $admin->email, 'token' => $token, 'code' => $code,
            'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD]);
    }

    public function test_codes_match_the_rfc_6238_values(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        foreach ([59 => '94287082', 1111111109 => '07081804', 1234567890 => '89005924', 20000000000 => '65353130'] as $time => $code) {
            $this->assertSame($code, Totp::code($secret, intdiv($time, 30), 8));
        }
    }

    public function test_the_set_up_needs_the_password_and_a_working_code(): void
    {
        $admin = $this->platformAdmin();
        $this->signIn($admin)->assertOk();
        $this->send('me/authenticator', ['current_password' => 'wrong'])->assertStatus(422)->assertJsonValidationErrors('current_password');
        $data = $this->send('me/authenticator', ['current_password' => self::PASSWORD])->assertOk()->json('data');
        $this->assertStringContainsString('secret='.$data['secret'], $data['uri']);
        $this->assertStringNotContainsString($data['secret'], (string) DB::table('platform_admin_authenticators')->where('platform_admin_id', $admin->id)->value('secret'));

        // Not confirmed: sign-in is unchanged.
        $this->send('me/authenticator/confirm', ['code' => '000000'])->assertStatus(422);
        $this->signIn($admin)->assertOk()->assertJsonMissingPath('second_factor');

        $codes = $this->send('me/authenticator/confirm', ['code' => $this->code($data['secret'])])->assertOk()->json('data.backup_codes');
        $this->assertCount(SecondFactor::BACKUP_CODES, array_unique($codes));
        $this->assertSame(0, DB::table('platform_admin_backup_codes')->whereIn('code_hash', $codes)->count(), 'Only hashes are stored.');
        $this->send('me/authenticator', ['current_password' => self::PASSWORD])->assertStatus(409);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'platform_authenticator_on')->where('entity_id', $admin->id)->count());
    }

    public function test_the_password_alone_signs_nobody_in(): void
    {
        [$admin, $secret, $backup] = $this->protectedAdmin();
        $this->send('auth/logout')->assertNoContent();
        $this->send('auth/challenge', ['code' => $this->code($secret)])->assertStatus(422)
            ->assertJsonPath('errors.code.0', PlatformSessionController::EXPIRED);

        $this->signIn($admin)->assertOk()->assertExactJson(['second_factor' => true]);
        $this->signedIn()->assertUnauthorized();
        $this->send('auth/challenge', ['code' => $this->code($secret)])->assertStatus(422); // the set-up used this code
        $this->nextCode();
        $this->send('auth/challenge', ['code' => $this->code($secret)])->assertOk()->assertJsonPath('platform_admin.id', $admin->id);
        $this->signedIn()->assertOk();

        // A backup code works once, with or without its dash and in lower case.
        $this->send('auth/logout')->assertNoContent();
        $this->signIn($admin)->assertOk();
        $this->send('auth/challenge', ['code' => strtolower(str_replace('-', '', $backup[0]))])->assertOk();
        $this->send('auth/logout')->assertNoContent();
        $this->signIn($admin)->assertOk();
        $this->send('auth/challenge', ['code' => $backup[0]])->assertStatus(422);

        // The step expires after five minutes.
        $this->travel(6)->minutes();
        $this->send('auth/challenge', ['code' => $this->code($secret)])->assertStatus(422)
            ->assertJsonPath('errors.code.0', PlatformSessionController::EXPIRED);
    }

    public function test_wrong_codes_are_limited_per_administrator(): void
    {
        [$admin, $secret] = $this->protectedAdmin();
        $this->send('auth/logout')->assertNoContent();
        $this->signIn($admin)->assertOk();
        for ($i = 0; $i < 5; $i++) {
            $this->send('auth/challenge', ['code' => 'WRONG-CODE'.$i])->assertStatus(422);
        }
        $this->nextCode();
        $this->send('auth/challenge', ['code' => $this->code($secret)])->assertStatus(429);
        $this->signedIn()->assertUnauthorized();
    }

    public function test_recovery_needs_the_link_and_a_code(): void
    {
        [$admin, $secret, $backup] = $this->protectedAdmin(); // this session stays open on "another device"
        $token = $this->resetToken($admin);
        $this->assertSame(hash('sha256', $token), DB::table('platform_password_resets')->where('platform_admin_id', $admin->id)->value('token_hash'));
        $this->nextCode();

        $this->resetWith($admin, 'wrong', $this->code($secret))->assertStatus(422)->assertJsonPath('errors.token.0', PlatformPasswordResetController::INVALID);
        $this->resetWith($admin, $token, '123')->assertStatus(422)->assertJsonPath('errors.code.0', SecondFactor::WRONG);
        $this->assertTrue(password_verify(self::PASSWORD, $admin->refresh()->password_hash));

        $this->resetWith($admin, $token, $backup[1])->assertOk();
        $this->assertTrue(password_verify(self::NEW_PASSWORD, $admin->refresh()->password_hash));
        Notification::assertSentOnDemand(PlatformSecurityMail::class, fn (PlatformSecurityMail $mail) => $mail->kind === 'changed');
        $this->signedIn()->assertUnauthorized(); // the open session ended
        $this->resetWith($admin, $token, $backup[2])->assertStatus(422)->assertJsonValidationErrors('token'); // once
        $this->signIn($admin)->assertStatus(422);
        $this->signIn($admin, self::NEW_PASSWORD)->assertOk()->assertJsonPath('second_factor', true);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'platform_password_reset')->where('entity_id', $admin->id)->count());
    }

    public function test_the_link_expires_and_a_disabled_account_cannot_use_it(): void
    {
        [$admin, , $backup] = $this->protectedAdmin();
        $token = $this->resetToken($admin);
        $this->travel(PlatformPasswordResetController::MINUTES + 1)->minutes();
        $this->resetWith($admin, $token, $backup[0])->assertStatus(422)->assertJsonValidationErrors('token');

        $token = $this->resetToken($admin);
        DB::table('platform_admins')->where('id', $admin->id)->update(['status' => 'disabled']);
        $this->resetWith($admin, $token, $backup[0])->assertStatus(422)->assertJsonValidationErrors('token');
    }

    public function test_forgot_never_tells_whether_an_account_exists_and_sends_no_link_without_the_app(): void
    {
        $plain = $this->platformAdmin();
        $disabled = $this->platformAdmin('disabled');
        $answers = [];
        foreach (['nobody_'.uniqid().'@ops.test', $disabled->email, $plain->email] as $email) {
            $answers[] = $this->send('auth/forgot-password', ['email' => $email])->assertOk()->json();
        }
        $this->assertCount(1, array_unique($answers, SORT_REGULAR));
        Notification::assertSentOnDemandTimes(PlatformSecurityMail::class, 1);
        Notification::assertSentOnDemand(PlatformSecurityMail::class, fn (PlatformSecurityMail $mail, array $c, AnonymousNotifiable $to) => $mail->kind === 'unavailable' && $mail->url === null && $to->routes['mail'] === $plain->email);
        $this->assertSame(0, DB::table('platform_password_resets')->whereIn('platform_admin_id', [$plain->id, $disabled->id])->count());
    }

    public function test_new_backup_codes_and_turning_off_need_both_factors(): void
    {
        [$admin, $secret, $backup] = $this->protectedAdmin();
        $this->nextCode();
        $this->send('me/authenticator/backup-codes', ['current_password' => 'wrong', 'code' => $this->code($secret)])->assertStatus(422)->assertJsonValidationErrors('current_password');
        $new = $this->send('me/authenticator/backup-codes', ['current_password' => self::PASSWORD, 'code' => $this->code($secret)])->assertOk()->json('data.backup_codes');
        $this->assertSame([], array_intersect($new, $backup));

        $this->send('me/authenticator/disable', ['current_password' => self::PASSWORD, 'code' => $backup[3]])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->send('me/authenticator/disable', ['current_password' => self::PASSWORD, 'code' => $new[3]])->assertOk();
        $this->assertSame(0, DB::table('platform_admin_backup_codes')->where('platform_admin_id', $admin->id)->count());
        $this->signIn($admin)->assertOk()->assertJsonPath('platform_admin.id', $admin->id);
    }

    public function test_the_operator_command_recovers_an_account(): void
    {
        [$admin] = $this->protectedAdmin();
        $this->artisan('umucyo:platform-admin:recover', ['--username' => $admin->username])
            ->expectsQuestion('New password (at least 12 characters)', 'short')->expectsQuestion('Repeat the password', 'short')->assertFailed();
        $this->artisan('umucyo:platform-admin:recover', ['--username' => $admin->username])
            ->expectsQuestion('New password (at least 12 characters)', self::NEW_PASSWORD)->expectsQuestion('Repeat the password', self::NEW_PASSWORD)->assertSuccessful();
        $this->signedIn()->assertUnauthorized();
        $this->signIn($admin, self::NEW_PASSWORD)->assertOk()->assertJsonPath('platform_admin.id', $admin->id);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'platform_admin_recovered')->where('entity_id', $admin->id)->count());
    }

    public function test_settings_are_validated_saved_and_used_by_invoices(): void
    {
        $this->nextRequest()->spa()->getJson('/api/v1/platform/settings')->assertUnauthorized();
        $admin = $this->platformAdmin();
        $this->signIn($admin)->assertOk();
        $body = ['seller_name' => 'Umucyo Bar Ltd', 'seller_address' => 'Kigali', 'seller_phone' => '+250 788 000 000', 'seller_email' => 'billing@ops.test',
            'seller_tin' => '100200300', 'setup_fee' => 60000, 'due_days' => 7];
        $save = fn (array $change) => $this->nextRequest()->spa()->putJson('/api/v1/platform/settings', [...$body, ...$change]);
        foreach (['seller_name' => '', 'seller_tin' => '12', 'seller_email' => 'nope', 'setup_fee' => -1, 'due_days' => 0] as $field => $bad) {
            $save([$field => $bad])->assertStatus(422)->assertJsonValidationErrors($field);
        }
        $save([])->assertOk()->assertJsonPath('data.setup_fee', 60000);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'platform_settings_update')->where('details', 'like', 'platform_admin_id: '.$admin->id.';%setup_fee: 50000 -> 60000%')->count());
        $this->assertSame(60000, app(PlatformSettings::class)->all()['setup_fee']);

        // The invoice uses the saved fee, due days and seller.
        $org = (int) (DB::table('organizations')->where('status', 'active')->whereNotIn('id', DB::table('platform_invoices')->pluck('organization_id'))->value('id')
            ?? Organization::factory()->create(['status' => 'active'])->id); // an empty test database has none
        $invoice = $this->send('invoices', ['organization_id' => $org, 'setup_fee' => true])->assertCreated()->json('data');
        $this->assertSame(60000, $invoice['total']);
        $this->assertSame(now()->addDays(7)->toDateString(), $invoice['due_date']);
        $this->nextRequest()->withHeaders(['Accept' => 'text/html'])->get('/platform/billing/invoices/'.$invoice['id'].'/print')
            ->assertOk()->assertSee('Umucyo Bar Ltd')->assertSee('TIN 100200300');
    }

    public function test_the_public_pages_open(): void
    {
        $page = fn (string $path) => $this->nextRequest()->withHeaders(['Accept' => 'text/html'])->get($path)->assertOk();
        $page('/platform/login')->assertSee('platform/auth/challenge', false)->assertSee(route('web.platform.password.request'), false);
        $page('/platform/forgot-password')->assertSee('platform/auth/forgot-password', false);
        $page('/platform/reset-password')->assertSee('This link is not complete');
        $page('/platform/reset-password?token=abc&email=a@ops.test')->assertSee('Authenticator or backup code');
    }
}
