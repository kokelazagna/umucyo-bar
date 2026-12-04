<?php

namespace Tests\Feature\Auth;

use App\Models\Membership;
use App\Models\PlatformAdmin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class IdentityCommandsTest extends TestCase
{
    use AuthFixtures, DatabaseTransactions;

    public function test_reconcile_adds_missing_memberships_and_is_idempotent(): void
    {
        $org = $this->organization();
        $user = $this->legacyUser($org, 'cashier'); // created "by the legacy app": no membership

        $this->artisan('umucyo:reconcile-memberships')->expectsOutputToContain('Memberships added: 1')->assertSuccessful();
        $m = Membership::forUser($user)->sole();
        $this->assertSame([$org->id, $user->role_id, 'active'], [$m->organization_id, $m->role_id, $m->status->value]);

        $this->artisan('umucyo:reconcile-memberships')->expectsOutputToContain('Memberships added: 0')->assertSuccessful();
    }

    public function test_reconcile_reports_role_differences_without_changing_them(): void
    {
        [$user, $membership] = $this->member('cashier');
        $user->forceFill(['role_id' => $this->role('manager')->id])->save(); // legacy promoted the user

        $this->artisan('umucyo:reconcile-memberships')->expectsOutputToContain('Role differences (not changed; review them): 1')->assertSuccessful();
        $this->assertSame($this->role('cashier')->id, $membership->fresh()->role_id);
    }

    public function test_create_platform_admin(): void
    {
        $this->artisan('umucyo:platform-admin:create', ['--username' => 'ops_root', '--email' => 'ops@platform.test', '--full-name' => 'Ops Root'])
            ->expectsQuestion('Password (at least 12 characters)', 'a-very-long-secret')
            ->expectsQuestion('Repeat the password', 'a-very-long-secret')
            ->assertSuccessful();

        $admin = PlatformAdmin::where('username', 'ops_root')->sole();
        $this->assertTrue(password_verify('a-very-long-secret', $admin->password_hash));
        $this->assertTrue($admin->isActive());
    }

    public function test_create_platform_admin_refuses_weak_or_duplicate_input(): void
    {
        $this->artisan('umucyo:platform-admin:create', ['--username' => 'ops_x', '--email' => 'x@platform.test', '--full-name' => 'X'])
            ->expectsQuestion('Password (at least 12 characters)', 'short')
            ->expectsQuestion('Repeat the password', 'short')
            ->assertFailed();

        $existing = $this->platformAdmin();
        $this->artisan('umucyo:platform-admin:create', ['--username' => $existing->username, '--email' => 'y@platform.test', '--full-name' => 'Y'])
            ->expectsQuestion('Password (at least 12 characters)', 'a-very-long-secret')
            ->expectsQuestion('Repeat the password', 'a-very-long-secret')
            ->assertFailed();

        $this->assertSame(0, PlatformAdmin::where('username', 'ops_x')->count());
    }
}
