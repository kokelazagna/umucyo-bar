<?php

namespace Tests\Feature\Auth;

use App\Exceptions\ImmutableRecordException;
use App\Models\AuditLog;
use App\Models\PlatformAdmin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class PlatformAuthTest extends TestCase
{
    use AuthFixtures, DatabaseTransactions;

    private function platformLogin(string $login, string $password = self::PASSWORD)
    {
        return $this->spa()->postJson('/api/v1/platform/auth/login', ['login' => $login, 'password' => $password]);
    }

    public function test_a_platform_admin_logs_in_on_its_own_guard(): void
    {
        $admin = $this->platformAdmin();

        $this->platformLogin($admin->username)->assertOk()->assertJsonPath('platform_admin.id', $admin->id)
            ->assertJsonMissingPath('platform_admin.password_hash');
        $this->spa()->getJson('/api/v1/platform/me')->assertOk();

        $this->assertTrue(Auth::guard('platform')->check());
        $this->assertFalse(Auth::guard('web')->check(), 'A platform login is not a tenant login.');
        $this->spa()->getJson('/api/v1/auth/me')->assertUnauthorized();

        $event = AuditLog::withoutGlobalScopes()->where('action', 'platform_login')->latest('id')->first();
        $this->assertNull($event->organization_id);
        $this->assertSame('platform_admin_id: '.$admin->id, $event->details);
    }

    public function test_a_tenant_session_cannot_reach_the_platform_api(): void
    {
        [$owner] = $this->member('owner');
        $this->login($owner->username)->assertOk();

        $this->spa()->getJson('/api/v1/platform/me')->assertUnauthorized();
    }

    public function test_tenant_credentials_do_not_work_on_the_platform_login(): void
    {
        [$owner] = $this->member('owner');

        $this->platformLogin($owner->username)->assertStatus(422);
    }

    public function test_a_disabled_admin_cannot_log_in_and_is_logged_out(): void
    {
        $disabled = $this->platformAdmin('disabled');
        $this->platformLogin($disabled->username)->assertStatus(422);

        $admin = $this->platformAdmin();
        $this->platformLogin($admin->username)->assertOk();
        $admin->forceFill(['status' => 'disabled', 'disabled_at' => now()])->save();
        $this->nextRequest()->spa()->getJson('/api/v1/platform/me')->assertForbidden();
        $this->assertFalse(Auth::guard('platform')->check());
    }

    public function test_platform_login_is_throttled_after_three_failures(): void
    {
        $admin = $this->platformAdmin();
        for ($i = 0; $i < 3; $i++) {
            $this->platformLogin($admin->username, 'wrong')->assertStatus(422);
        }
        $this->platformLogin($admin->username)->assertStatus(429);
    }

    public function test_platform_admins_cannot_be_mass_assigned_power_or_deleted(): void
    {
        $admin = new PlatformAdmin(['full_name' => 'X', 'username' => 'x_'.uniqid(), 'email' => uniqid().'@x.test', 'status' => 'disabled', 'password_hash' => 'x']);
        $this->assertNull($admin->status);
        $this->assertNull($admin->password_hash);

        $this->expectException(ImmutableRecordException::class);
        $this->platformAdmin()->delete();
    }

    public function test_platform_logout(): void
    {
        $admin = $this->platformAdmin();
        $this->platformLogin($admin->username)->assertOk();
        $this->spa()->postJson('/api/v1/platform/auth/logout')->assertNoContent();
        $this->nextRequest()->spa()->getJson('/api/v1/platform/me')->assertUnauthorized();
    }
}
