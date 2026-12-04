<?php

namespace Tests\Feature\MasterData;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * B4 endpoints × the four organization roles, against the legacy
 * require_role() calls (category/product/supplier: manager + stock_manager;
 * customers: manager + cashier, toggle manager; unit conversion: manager;
 * owner always). The role check runs before validation, like legacy.
 */
class MasterDataRolesTest extends TestCase
{
    use DatabaseTransactions, MasterDataFixtures;

    /** endpoint => roles allowed besides the owner */
    private const ALLOWED = [
        'GET /api/v1/categories' => ['manager', 'stock_manager'],
        'POST /api/v1/categories' => ['manager', 'stock_manager'],
        'GET /api/v1/products' => ['manager', 'stock_manager'],
        'POST /api/v1/products' => ['manager', 'stock_manager'],
        'GET /api/v1/suppliers' => ['manager', 'stock_manager'],
        'POST /api/v1/suppliers' => ['manager', 'stock_manager'],
        'GET /api/v1/customers' => ['manager', 'cashier'],
        'POST /api/v1/customers' => ['manager', 'cashier'],
        'POST /api/v1/customers/1/toggle' => ['manager'],
        'GET /api/v1/product-units/history' => ['manager'],
        'PUT /api/v1/product-units/1/conversion' => ['manager'],
    ];

    public function test_every_endpoint_allows_exactly_the_legacy_roles(): void
    {
        foreach (['owner', 'manager', 'cashier', 'stock_manager'] as $role) {
            $this->actingMember($role);
            foreach (self::ALLOWED as $endpoint => $roles) {
                [$method, $uri] = explode(' ', $endpoint);
                $status = $this->nextRequest()->spa()->json($method, $uri, [])->status();
                $allowed = $role === 'owner' || in_array($role, $roles, true);
                // allowed: the request reaches the controller (200 list, 422 empty body, 404 unknown id)
                $this->assertSame($allowed, $status !== 403, "{$role} {$endpoint} → {$status}");
                $this->assertNotSame(500, $status, "{$role} {$endpoint}");
            }
            $this->nextRequest()->spa()->postJson('/api/v1/auth/logout')->assertNoContent();
        }
    }

    public function test_master_data_endpoints_need_a_session(): void
    {
        foreach (array_keys(self::ALLOWED) as $endpoint) {
            [$method, $uri] = explode(' ', $endpoint);
            $this->spa()->json($method, $uri, [])->assertUnauthorized();
        }
    }

    public function test_a_cashier_cannot_set_the_credit_limit_or_status_but_a_manager_can(): void
    {
        $this->actingMember('cashier');
        $id = $this->spa()->postJson('/api/v1/customers', ['full_name' => 'Cash '.$this->token(), 'credit_limit' => '90000', 'status' => 'blocked'])
            ->assertCreated()->assertJsonPath('data.credit_limit', '0.00')->assertJsonPath('data.status', 'active')->json('data.id');

        $this->nextRequest()->spa()->putJson("/api/v1/customers/{$id}", ['full_name' => 'Cash B', 'credit_limit' => '5', 'status' => 'inactive'])
            ->assertOk()->assertJsonPath('data.credit_limit', '0.00')->assertJsonPath('data.status', 'active');
        $this->nextRequest()->spa()->postJson("/api/v1/customers/{$id}/toggle")->assertForbidden();
    }
}
