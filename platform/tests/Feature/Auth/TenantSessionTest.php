<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\Category;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TenantSessionTest extends TestCase
{
    use AuthFixtures, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // A test-only tenant endpoint, to prove scoping end to end before B4 exists.
        Route::middleware(['api', 'auth:sanctum', 'tenant'])->get('/api/v1/_test/categories', fn () => Category::orderBy('id')->pluck('name'));
    }

    private function categoryIn(int $organizationId, string $name): void
    {
        TenantContext::current()->runFor($organizationId, fn () => Category::create(['name' => $name, 'status' => 'active']));
    }

    public function test_me_returns_the_current_organization_only_from_the_session(): void
    {
        [$user, , $org] = $this->member('stock_manager');
        $other = $this->organization();
        $this->login($user->username)->assertOk();

        $this->spa()->getJson('/api/v1/auth/me?organization_id='.$other->id)
            ->assertOk()->assertJsonPath('organization.id', $org->id)->assertJsonPath('role', 'stock_manager');
        $this->spa()->withHeader('X-Organization-Id', (string) $other->id)->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('organization.id', $org->id);
    }

    public function test_tenant_endpoints_need_authentication(): void
    {
        $this->spa()->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->spa()->getJson('/api/v1/_test/categories')->assertUnauthorized();
    }

    public function test_data_is_scoped_to_the_session_organization(): void
    {
        [$user, , $a] = $this->member();
        $b = $this->organization();
        $this->categoryIn($a->id, 'Beers A');
        $this->categoryIn($b->id, 'Wines B');

        $this->login($user->username)->assertOk();
        $this->spa()->getJson('/api/v1/_test/categories?organization_id='.$b->id)->assertOk()->assertExactJson(['Beers A']);
    }

    public function test_a_deactivated_user_is_logged_out_on_the_next_request(): void
    {
        [$user] = $this->member();
        $this->login($user->username)->assertOk();

        $user->forceFill(['status' => 'inactive'])->save();

        $this->nextRequest()->spa()->getJson('/api/v1/auth/me')->assertForbidden();
        $this->assertFalse(Auth::guard('web')->check());
        $this->nextRequest()->spa()->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_a_suspended_membership_or_organization_gets_403(): void
    {
        [$user, $membership, $org] = $this->member();
        $this->login($user->username)->assertOk();

        $org->update(['status' => 'suspended']);
        $this->spa()->getJson('/api/v1/auth/me')->assertForbidden();

        [$user2, $membership2] = $this->member();
        $this->spa()->postJson('/api/v1/auth/logout');
        $this->login($user2->username)->assertOk();
        $membership2->update(['status' => 'suspended']);
        $this->spa()->getJson('/api/v1/auth/me')->assertForbidden();
    }

    public function test_switching_to_an_own_active_membership(): void
    {
        [$user, , $a] = $this->member('manager');
        $b = $this->organization();
        $inB = $this->membership($user, $b, 'cashier');
        $this->categoryIn($b->id, 'Only in B');
        $this->login($user->username)->assertOk();
        $before = session()->getId();

        $this->spa()->postJson('/api/v1/auth/organization', ['membership_id' => $inB->id])
            ->assertOk()->assertJsonPath('organization.id', $b->id)->assertJsonPath('role', 'cashier');

        $this->assertNotSame($before, session()->getId(), 'The session is regenerated on switch.');
        $this->spa()->getJson('/api/v1/_test/categories')->assertExactJson(['Only in B']);
        $this->assertSame($b->id, AuditLog::withoutGlobalScopes()->where('action', 'organization_switched')->latest('id')->value('organization_id'));
    }

    public function test_switching_to_a_foreign_or_suspended_membership_is_refused(): void
    {
        [$user, , $a] = $this->member();
        [, $foreign] = $this->member();
        $suspended = $this->membership($user, $this->organization(), 'manager', 'suspended');
        $this->login($user->username)->assertOk();

        $this->spa()->postJson('/api/v1/auth/organization', ['membership_id' => $foreign->id])->assertForbidden();
        $this->spa()->postJson('/api/v1/auth/organization', ['membership_id' => $suspended->id])->assertForbidden();
        $this->spa()->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('organization.id', $a->id);
    }
}
