<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use AuthFixtures, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('login|'); // limiter keys are per login; tests use unique names
    }

    public function test_login_by_username_with_a_legacy_hash(): void
    {
        [$user, $membership, $org] = $this->member('cashier');
        $hashBefore = $user->password_hash;

        $this->login($user->username)
            ->assertOk()
            ->assertJsonPath('user.username', $user->username)
            ->assertJsonPath('organization.id', $org->id)
            ->assertJsonPath('membership_id', $membership->id)
            ->assertJsonPath('role', 'cashier')
            ->assertJsonMissingPath('user.password_hash');

        $this->assertTrue(Auth::guard('web')->check());
        $fresh = $user->fresh();
        $this->assertSame($hashBefore, $fresh->password_hash, 'No rehash on login until the cutover (D-025).');
        $this->assertNotNull($fresh->last_login_at);
    }

    public function test_login_by_email(): void
    {
        [$user] = $this->member();
        $user->forceFill(['email' => 'mgr_'.uniqid().'@bar.test'])->save();

        $this->login($user->email)->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_the_session_is_regenerated_at_login(): void
    {
        [$user] = $this->member();
        $this->spa()->get('/sanctum/csrf-cookie');
        $before = session()->getId();

        $this->login($user->username)->assertOk();

        $this->assertNotSame($before, session()->getId());
    }

    public function test_wrong_password_inactive_user_and_unusable_memberships_get_the_same_generic_error(): void
    {
        [$wrong] = $this->member();
        [$inactive] = $this->member();
        $inactive->forceFill(['status' => 'inactive'])->save();
        [$suspendedMember, $m] = $this->member();
        $m->update(['status' => 'suspended']);
        $suspendedOrg = $this->organization('suspended');
        [$inSuspendedOrg] = $this->member('manager', $suspendedOrg);
        $noMembership = $this->legacyUser($this->organization(), 'manager');

        $cases = [
            [$wrong->username, 'wrong-password'],
            [$inactive->username, self::PASSWORD],
            [$suspendedMember->username, self::PASSWORD],
            [$inSuspendedOrg->username, self::PASSWORD],
            [$noMembership->username, self::PASSWORD],
            ['nobody_'.uniqid(), self::PASSWORD],
        ];
        foreach ($cases as [$login, $password]) {
            $this->login($login, $password)->assertStatus(422)->assertExactJson(['message' => 'Invalid username or password.']);
            $this->assertFalse(Auth::guard('web')->check());
        }
    }

    public function test_failed_and_successful_logins_are_audited_like_the_legacy_app(): void
    {
        [$user, , $org] = $this->member();

        $this->login($user->username, 'wrong')->assertStatus(422);
        $failed = AuditLog::withoutGlobalScopes()->where('action', 'login_failed')->latest('id')->first();
        $this->assertNull($failed->organization_id, 'A failed login is a platform event.');
        $this->assertNull($failed->user_id);
        $this->assertSame('username: '.$user->username, $failed->details);

        $this->login($user->username)->assertOk();
        $ok = AuditLog::withoutGlobalScopes()->where('action', 'login')->latest('id')->first();
        $this->assertSame($org->id, $ok->organization_id);
        $this->assertSame($user->id, $ok->user_id);
    }

    public function test_login_is_throttled_after_five_failures(): void
    {
        [$user] = $this->member();

        for ($i = 0; $i < 5; $i++) {
            $this->login($user->username, 'wrong')->assertStatus(422);
        }
        $this->login($user->username)->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_the_legacy_default_organization_is_selected_first(): void
    {
        [$user, $home, $homeOrg] = $this->member('cashier');
        $this->membership($user, $this->organization(), 'manager');

        $this->login($user->username)->assertOk()
            ->assertJsonPath('organization.id', $homeOrg->id)
            ->assertJsonPath('membership_id', $home->id)
            ->assertJsonCount(2, 'memberships');
    }

    public function test_another_active_membership_is_used_when_the_default_one_is_suspended(): void
    {
        [$user, $home] = $this->member();
        $home->update(['status' => 'suspended']);
        $other = $this->organization();
        $this->membership($user, $other, 'cashier');

        $this->login($user->username)->assertOk()->assertJsonPath('organization.id', $other->id)->assertJsonPath('role', 'cashier');
    }

    public function test_logout_ends_the_session_and_is_audited(): void
    {
        [$user, , $org] = $this->member();
        $this->login($user->username)->assertOk();

        $this->spa()->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->assertFalse(Auth::guard('web')->check());
        $this->nextRequest()->spa()->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertSame($org->id, AuditLog::withoutGlobalScopes()->where('action', 'logout')->latest('id')->value('organization_id'));
    }

    public function test_login_without_the_first_party_session_is_refused(): void
    {
        [$user] = $this->member();

        $this->postJson('/api/v1/auth/login', ['login' => $user->username, 'password' => self::PASSWORD])->assertForbidden();
    }

    public function test_bearer_tokens_are_not_accepted(): void
    {
        $this->withHeader('Authorization', 'Bearer 1|abcdef')->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_input_validation(): void
    {
        $this->spa()->postJson('/api/v1/auth/login', [])->assertStatus(422)->assertJsonValidationErrors(['login', 'password']);
        $this->assertSame(0, User::where('username', '')->count());
    }
}
