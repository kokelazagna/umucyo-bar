<?php

namespace Tests\Feature\Admin;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\MasterData\MasterDataFixtures;

/** B11 helpers; tests run inside DatabaseTransactions. */
trait AdminFixtures
{
    use MasterDataFixtures;

    /** Next request as the signed-in member; the API rate limit is not under test here. */
    protected function api(): static
    {
        Cache::flush();

        return $this->nextRequest()->spa();
    }

    /** A valid new-user body (legacy form fields; password_confirmation = legacy password2). */
    protected function userBody(array $overrides = []): array
    {
        $t = $this->token();

        return array_merge([
            'full_name' => 'Member '.$t, 'username' => 'mem_'.$t, 'email' => 'mem_'.$t.'@example.test', 'phone' => '+250 788 000 111',
            'role_id' => $this->role('cashier')->id, 'status' => 'active',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123',
        ], $overrides);
    }

    protected function createUser(array $overrides = []): int
    {
        return (int) $this->api()->postJson('/api/v1/users', $this->userBody($overrides))->assertCreated()->json('data.id');
    }

    /** A user whose home is $home, also a member of $other (B3 membership). */
    protected function foreignMember(Organization $home, Organization $other, string $role = 'cashier'): User
    {
        $user = $this->legacyUser($home, $role);
        $this->membership($user, $home, $role);
        $this->membership($user, $other, $role);

        return $user;
    }

    protected function audits(int $org, string $action): array
    {
        return DB::table('audit_logs')->where('organization_id', $org)->where('action', $action)->orderBy('id')->pluck('details')->all();
    }

    protected function errors(TestResponse $response): array
    {
        return array_merge(...array_values($response->assertStatus(422)->json('errors')));
    }
}
