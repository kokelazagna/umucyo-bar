<?php

namespace Tests\Feature\Auth;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\PlatformAdmin;
use App\Models\Role;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/** Fixtures for B3 tests; every test using them runs inside DatabaseTransactions. */
trait AuthFixtures
{
    protected const PASSWORD = 'Legacy-Pass-123';

    protected function role(string $name): Role
    {
        return Role::firstOrCreate(['name' => $name]);
    }

    protected function organization(string $status = 'active'): Organization
    {
        return Organization::factory()->create(['status' => $status]);
    }

    /** A user stored exactly like the legacy app stores one (PASSWORD_DEFAULT bcrypt, cost 10). */
    protected function legacyUser(Organization $organization, string $role, array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'organization_id' => $organization->id,
            'role_id' => $this->role($role)->id,
            'password_hash' => password_hash(self::PASSWORD, PASSWORD_DEFAULT),
        ], $attributes));
    }

    protected function membership(User $user, Organization $organization, string $role, string $status = 'active'): Membership
    {
        return Membership::factory()->create([
            'user_id' => $user->id,
            'organization_id' => $organization->id,
            'role_id' => $this->role($role)->id,
            'status' => $status,
        ]);
    }

    /** User + matching membership, as the M1 backfill creates them. */
    protected function member(string $role = 'manager', ?Organization $organization = null): array
    {
        $organization ??= $this->organization();
        $user = $this->legacyUser($organization, $role);

        return [$user, $this->membership($user, $organization, $role), $organization];
    }

    protected function platformAdmin(string $status = 'active'): PlatformAdmin
    {
        $admin = new PlatformAdmin(['full_name' => 'Ops', 'username' => 'ops_'.uniqid(), 'email' => uniqid().'@ops.test']);
        $admin->forceFill(['password_hash' => password_hash(self::PASSWORD, PASSWORD_DEFAULT), 'status' => $status])->save();

        return $admin;
    }

    /**
     * Start the next request like production does: with fresh auth guards that
     * re-read the user from the session and the database. (Within one test the
     * guards otherwise keep the previous request's user object in memory.)
     */
    protected function nextRequest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this;
    }

    /** Requests from the first-party frontend (Sanctum stateful domain). */
    protected function spa(): static
    {
        return $this->withHeaders(['Referer' => 'http://localhost/', 'Accept' => 'application/json']);
    }

    protected function login(string $login, string $password = self::PASSWORD): TestResponse
    {
        return $this->spa()->postJson('/api/v1/auth/login', ['login' => $login, 'password' => $password]);
    }
}
