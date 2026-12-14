<?php

namespace Tests\Feature\Auth;

use App\Models\Category;
use App\Policies\Concerns\ChecksOrganization;
use App\Support\Auth\Abilities;
use App\Support\Tenancy\CurrentMembership;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class RoleMatrixTest extends TestCase
{
    use AuthFixtures, DatabaseTransactions;

    /** Expected matrix, written out independently from Abilities::MAP (legacy require_role calls). */
    private const EXPECTED = [
        'manager' => ['dashboard.view', 'pos.sell', 'sales.view', 'sales.cancel', 'sales.discount', 'sales.view_cost', 'tables.order', 'tables.serve', 'tables.catalogue', 'tables.manage', 'cash.operate', 'cash.deposit_withdraw', 'customers.manage', 'customers.toggle', 'customers.credit', 'debts.pay', 'expenses.manage', 'catalog.manage', 'purchases.manage', 'stock.manage', 'reports.sales_money', 'reports.stock', 'settings.manage'],
        'cashier' => ['dashboard.view', 'pos.sell', 'sales.view', 'tables.order', 'tables.serve', 'tables.catalogue', 'cash.operate', 'customers.manage', 'debts.pay'],
        'stock_manager' => ['dashboard.view', 'catalog.manage', 'purchases.manage', 'stock.manage', 'reports.stock'],
        'waiter' => ['tables.order', 'tables.catalogue'], // D-102: takes table orders, never money
    ];

    public function test_the_role_matrix_matches_the_legacy_checks(): void
    {
        $all = array_keys(Abilities::MAP);
        foreach (self::EXPECTED as $role => $allowed) {
            foreach ($all as $ability) {
                $this->assertSame(in_array($ability, $allowed, true), Abilities::allows($role, $ability), "{$role} / {$ability}");
            }
        }
        foreach ($all as $ability) {
            $this->assertTrue(Abilities::allows('owner', $ability), "owner / {$ability}");
        }
        $this->assertFalse(Abilities::allows('owner', 'unknown.ability'), 'Unknown abilities are denied.');
        $this->assertFalse(Abilities::allows(null, 'dashboard.view'));
        $this->assertFalse(Abilities::allows('super_admin', 'dashboard.view'), 'No platform role exists among organization roles.');
    }

    public function test_gates_use_the_role_of_the_current_membership(): void
    {
        [$user] = $this->member('manager');
        $b = $this->organization();
        $inB = $this->membership($user, $b, 'cashier');

        $this->assertFalse(Gate::forUser($user)->allows('sales.cancel'), 'No membership resolved = no ability.');

        CurrentMembership::current()->set($user->memberships()->with('role')->where('organization_id', $user->organization_id)->firstOrFail());
        $this->assertTrue(Gate::forUser($user)->allows('sales.cancel'));

        CurrentMembership::current()->set($inB->load('role'));
        $this->assertFalse(Gate::forUser($user)->allows('sales.cancel'), 'Cashier in organization B.');
        $this->assertTrue(Gate::forUser($user)->allows('pos.sell'));
    }

    public function test_a_membership_of_another_user_grants_nothing(): void
    {
        [$owner, $ownerMembership] = $this->member('owner');
        [$cashier] = $this->member('cashier');

        CurrentMembership::current()->set($ownerMembership->load('role'));
        $this->assertFalse(Gate::forUser($cashier)->allows('users.manage'));
        $this->assertTrue(Gate::forUser($owner)->allows('users.manage'));
    }

    public function test_the_ownership_check_compares_with_the_tenant_context(): void
    {
        $a = $this->organization();
        $b = $this->organization();
        $category = TenantContext::current()->runFor($a->id, fn () => Category::create(['name' => 'X', 'status' => 'active']));
        $policy = new class
        {
            use ChecksOrganization;

            public function check($m): bool
            {
                return $this->inCurrentOrganization($m);
            }
        };

        $this->assertFalse($policy->check($category), 'No context = not owned.');
        TenantContext::current()->set($b->id);
        $this->assertFalse($policy->check($category));
        TenantContext::current()->set($a->id);
        $this->assertTrue($policy->check($category));
    }
}
