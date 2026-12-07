<?php

namespace Tests\Feature\Gaps;

use App\Http\Controllers\Auth\AccountController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Models\User;
use App\Notifications\PasswordResetLink;
use App\Support\Admin\UserRules;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Admin\AdminFixtures;
use Tests\TestCase;

/**
 * B13 G1 (password recovery), G2 (profile and password) and G8 (theme
 * preference), D-056.
 */
class AccountSelfServiceTest extends TestCase
{
    use AdminFixtures, DatabaseTransactions;

    private function forgot(string $email): TestResponse
    {
        Cache::flush();

        $this->app['auth']->forgetGuards();

        return $this->spa()->postJson('/api/v1/auth/forgot-password', ['email' => $email]);
    }

    private function reset(string $email, string $token, string $password = 'NewSecret99', ?string $confirm = null): TestResponse
    {
        Cache::flush();
        $this->app['auth']->forgetGuards();

        return $this->spa()->postJson('/api/v1/auth/reset-password',
            ['email' => $email, 'token' => $token, 'password' => $password, 'password_confirmation' => $confirm ?? $password]);
    }

    /** The plain token of the last link sent to $email. */
    private function sentToken(string $email): string
    {
        $token = null;
        Notification::assertSentTo(new AnonymousNotifiable, PasswordResetLink::class, function (PasswordResetLink $n, array $channels, AnonymousNotifiable $to) use ($email, &$token) {
            if (($to->routes['mail'] ?? null) !== $email) {
                return false;
            }
            parse_str((string) parse_url($n->url(), PHP_URL_QUERY), $q);
            $token = $q['token'];

            return true;
        });

        return (string) $token;
    }

    /** Test users are created without an e-mail; give one. */
    private function withEmail(User $user): User
    {
        $user->forceFill(['email' => 'u-'.$user->id.'-'.$this->token().'@example.test'])->save();

        return $user;
    }

    // ---- G1 password recovery ------------------------------------------

    public function test_forgot_password_answers_the_same_for_every_address_and_mails_only_active_users(): void
    {
        Notification::fake();
        [$user] = $this->member('cashier');
        $this->withEmail($user);
        $inactive = $this->withEmail($this->legacyUser($user->organization, 'cashier', ['status' => 'inactive']));

        $known = $this->forgot((string) $user->email)->assertOk()->json();
        $unknown = $this->forgot('nobody-'.$this->token().'@example.test')->assertOk()->json();
        $off = $this->forgot((string) $inactive->email)->assertOk()->json();
        $this->assertSame(['message' => PasswordResetController::SENT], $known);
        $this->assertSame($known, $unknown);
        $this->assertSame($known, $off);

        Notification::assertSentTimes(PasswordResetLink::class, 1);
        $token = $this->sentToken((string) $user->email);
        $this->assertSame(64, strlen($token));
        $stored = DB::table('password_reset_tokens')->where('email', $user->email)->value('token');
        $this->assertSame(hash('sha256', $token), $stored, 'only the hash is stored');
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'password_reset_requested')->where('entity_id', $user->id)->count());

        $this->forgot('not-an-email')->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_a_reset_link_works_once_and_ends_the_other_sessions(): void
    {
        Notification::fake();
        [$user] = $this->actingMember('cashier');
        $this->withEmail($user);
        $this->nextRequest()->spa()->getJson('/api/v1/auth/me')->assertOk(); // this session holds the old password check

        $this->forgot((string) $user->email)->assertOk();
        $token = $this->sentToken((string) $user->email);

        $this->reset((string) $user->email, $token, 'short1')->assertStatus(422)->assertJsonPath('errors.password.0', UserRules::PASSWORD);
        $this->reset((string) $user->email, $token, 'NewSecret99', 'Other99x')->assertStatus(422)->assertJsonPath('errors.password.0', UserRules::MISMATCH);
        $this->reset((string) $user->email, 'wrong-'.$token)->assertStatus(422)->assertJsonPath('errors.token.0', PasswordResetController::INVALID);
        $this->reset((string) $user->email, $token)->assertOk();
        $this->nextRequest()->spa()->getJson('/api/v1/auth/me')->assertUnauthorized(); // the old session has ended
        $this->flushSession();
        $this->reset((string) $user->email, $token, 'Another99')->assertStatus(422)->assertJsonPath('errors.token.0', PasswordResetController::INVALID);
        $this->assertTrue(password_verify('NewSecret99', (string) DB::table('users')->where('id', $user->id)->value('password_hash')));
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', $user->email)->count());
        $this->assertSame([$user->organization_id], DB::table('audit_logs')->where('action', 'password_reset_self')->where('entity_id', $user->id)
            ->pluck('organization_id')->map(fn ($v) => (int) $v)->all());

        Cache::flush();
        $this->nextRequest()->login($user->username, 'NewSecret99')->assertOk();
    }

    public function test_a_reset_link_expires_after_sixty_minutes(): void
    {
        Notification::fake();
        [$user] = $this->member('manager');
        $this->withEmail($user);
        $this->forgot((string) $user->email)->assertOk();
        $token = $this->sentToken((string) $user->email);

        $this->travel(61)->minutes();
        $this->reset((string) $user->email, $token)->assertStatus(422)->assertJsonPath('errors.token.0', PasswordResetController::INVALID);
        $this->assertTrue(password_verify(self::PASSWORD, (string) DB::table('users')->where('id', $user->id)->value('password_hash')));
    }

    public function test_password_recovery_is_rate_limited_per_ip_and_email(): void
    {
        Notification::fake();
        Cache::flush();
        for ($i = 1; $i <= 5; $i++) {
            $this->spa()->postJson('/api/v1/auth/forgot-password', ['email' => 'flood@example.test'])->assertOk();
        }
        $this->spa()->postJson('/api/v1/auth/forgot-password', ['email' => 'flood@example.test'])->assertStatus(429);
        $this->spa()->postJson('/api/v1/auth/reset-password', ['email' => 'flood@example.test', 'token' => 'x'])->assertStatus(429);
        $this->spa()->postJson('/api/v1/auth/forgot-password', ['email' => 'other@example.test'])->assertOk();
    }

    public function test_a_newer_link_replaces_the_older_one(): void
    {
        Notification::fake();
        [$user] = $this->member('manager');
        $this->withEmail($user);
        $this->forgot((string) $user->email)->assertOk();
        $first = $this->sentToken((string) $user->email);
        Notification::fake();
        $this->forgot((string) $user->email)->assertOk();
        $second = $this->sentToken((string) $user->email);

        $this->reset((string) $user->email, $first)->assertStatus(422);
        $this->reset((string) $user->email, $second)->assertOk();
    }

    // ---- G2 profile and password ---------------------------------------

    public function test_the_profile_can_be_read_and_changed_but_not_the_username(): void
    {
        [$other] = $this->member('cashier');
        $this->withEmail($other);
        [$user] = $this->actingMember('cashier');

        $this->api()->getJson('/api/v1/auth/profile')->assertOk()->assertJsonPath('data.username', $user->username)
            ->assertJsonMissingPath('data.password_hash');
        $this->api()->putJson('/api/v1/auth/profile', ['full_name' => 'Aline Uwase', 'email' => 'aline-'.$this->token().'@example.test',
            'phone' => '+250 788 123 456', 'username' => 'hijack'])->assertOk()
            ->assertJsonPath('data.full_name', 'Aline Uwase')->assertJsonPath('data.username', $user->username);

        $taken = $this->api()->putJson('/api/v1/auth/profile', ['full_name' => 'Aline', 'email' => $other->email, 'phone' => '']);
        $this->assertSame(['This email is already used by another user.'], $this->errors($taken));
        $bad = $this->api()->putJson('/api/v1/auth/profile', ['full_name' => 'A', 'email' => 'x', 'phone' => 'abc']);
        $this->assertEqualsCanonicalizing(['full_name', 'email', 'phone'], array_keys($bad->json('errors')));

        $this->api()->putJson('/api/v1/auth/profile', ['full_name' => 'Aline U', 'email' => '', 'phone' => ''])->assertOk()
            ->assertJsonPath('data.email', null)->assertJsonPath('data.phone', null);
        $this->assertSame(['active', 'cashier'], [DB::table('users')->where('id', $user->id)->value('status'),
            DB::table('roles')->where('id', DB::table('users')->where('id', $user->id)->value('role_id'))->value('name')]);
        $this->assertCount(2, $this->audits($user->organization_id, 'profile_update'));
    }

    public function test_changing_the_password_needs_the_current_one_and_keeps_this_session(): void
    {
        [$user] = $this->actingMember('stock_manager');
        $this->api()->getJson('/api/v1/auth/me')->assertOk();

        $wrong = $this->api()->putJson('/api/v1/auth/password', ['current_password' => 'nope', 'password' => 'Better123', 'password_confirmation' => 'Better123']);
        $this->assertSame([AccountController::WRONG_PASSWORD], $this->errors($wrong));
        $weak = $this->api()->putJson('/api/v1/auth/password', ['current_password' => self::PASSWORD, 'password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh']);
        $this->assertSame([UserRules::PASSWORD], $this->errors($weak));

        $this->api()->putJson('/api/v1/auth/password', ['current_password' => self::PASSWORD, 'password' => 'Better123', 'password_confirmation' => 'Better123'])->assertOk();
        $this->api()->getJson('/api/v1/auth/me')->assertOk(); // this session continues
        $this->assertTrue(password_verify('Better123', (string) DB::table('users')->where('id', $user->id)->value('password_hash')));
        $this->assertCount(1, $this->audits($user->organization_id, 'password_change'));
    }

    public function test_wrong_current_passwords_are_throttled(): void
    {
        $this->actingMember('cashier');
        for ($i = 0; $i < 5; $i++) {
            $this->nextRequest()->spa()->putJson('/api/v1/auth/password', ['current_password' => 'nope'.$i, 'password' => 'Better123', 'password_confirmation' => 'Better123'])
                ->assertStatus(422);
        }
        $this->nextRequest()->spa()->putJson('/api/v1/auth/password', ['current_password' => self::PASSWORD, 'password' => 'Better123', 'password_confirmation' => 'Better123'])
            ->assertStatus(429);
    }

    // ---- G8 preferences ------------------------------------------------

    public function test_the_theme_is_kept_per_user(): void
    {
        [$user] = $this->actingMember('manager');
        $this->api()->getJson('/api/v1/auth/preferences')->assertOk()->assertExactJson(['data' => ['theme' => 'system']]);
        $this->api()->putJson('/api/v1/auth/preferences', ['theme' => 'dark'])->assertOk()->assertJsonPath('data.theme', 'dark');
        $this->api()->putJson('/api/v1/auth/preferences', ['theme' => 'neon'])->assertStatus(422)->assertJsonValidationErrors('theme');
        $this->api()->getJson('/api/v1/auth/preferences')->assertJsonPath('data.theme', 'dark');

        [$colleague] = $this->member('cashier', $user->organization);
        $this->loginAs($colleague);
        $this->api()->getJson('/api/v1/auth/preferences')->assertJsonPath('data.theme', 'system');
    }

    public function test_guests_get_401_on_the_account_endpoints(): void
    {
        foreach ([['get', 'profile'], ['put', 'profile'], ['put', 'password'], ['get', 'preferences'], ['put', 'preferences']] as [$method, $path]) {
            $this->app['auth']->forgetGuards();
            $this->spa()->json($method, '/api/v1/auth/'.$path, [])->assertUnauthorized();
        }
    }
}
