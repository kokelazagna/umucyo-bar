<?php

namespace Tests\Feature\Money;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Role matrix on every B6 endpoint (legacy cash_controller.php:10/21/24,
 * expense_controller.php:11, debt_controller.php:10, customer_controller.php:11,
 * purchase_controller.php:16; owner always). The role is checked before
 * validation, like legacy require_role().
 */
class MoneyRolesTest extends TestCase
{
    use DatabaseTransactions, MoneyFixtures;

    /** @return array<string, list<array{0: string, 1: string}>> ability group => endpoints */
    private function endpoints(int $session, int $customer, int $purchase): array
    {
        return [
            'cash.operate' => [['GET', '/api/v1/cash/sessions'], ['GET', '/api/v1/cash/sessions/current'], ['POST', '/api/v1/cash/sessions'],
                ['GET', "/api/v1/cash/sessions/{$session}"], ['POST', "/api/v1/cash/sessions/{$session}/close"]],
            'cash.deposit_withdraw' => [['POST', "/api/v1/cash/sessions/{$session}/deposits"], ['POST', "/api/v1/cash/sessions/{$session}/withdrawals"]],
            'expenses.manage' => [['GET', '/api/v1/expenses'], ['POST', '/api/v1/expenses'], ['GET', '/api/v1/expense-categories']],
            'debts.pay' => [['POST', "/api/v1/customers/{$customer}/payments"]],
            'customers.manage' => [['GET', "/api/v1/customers/{$customer}/debts"], ['GET', "/api/v1/customers/{$customer}/payments"],
                ['GET', "/api/v1/customers/{$customer}/statement"]],
            'purchases.manage' => [['POST', "/api/v1/purchases/{$purchase}/pay"]],
        ];
    }

    /** legacy role lists (owner is always allowed) */
    private const ALLOWED = [
        'cash.operate' => ['manager', 'cashier'], 'cash.deposit_withdraw' => ['manager'], 'expenses.manage' => ['manager'],
        'debts.pay' => ['manager', 'cashier'], 'customers.manage' => ['manager', 'cashier'], 'purchases.manage' => ['manager', 'stock_manager'],
    ];

    public function test_every_role_gets_exactly_the_legacy_access_and_refusals_come_before_validation(): void
    {
        [, $org] = $this->actingMember('manager');
        $session = $this->openSession('100');
        $customer = $this->newCustomer();
        $supplier = $this->newSupplier();
        [$product, $units] = $this->stockProduct();
        $purchase = $this->newPurchase($supplier, [[$product, $units['bottle'], 1, '100']]);
        $before = [DB::table('cash_transactions')->count(), DB::table('expenses')->count(), DB::table('debt_payments')->count()];

        foreach (['owner', 'manager', 'cashier', 'stock_manager'] as $role) {
            [$user] = $this->member($role, $org);
            $this->loginAs($user);
            foreach ($this->endpoints($session, $customer, $purchase) as $ability => $endpoints) {
                $allowed = $role === 'owner' || in_array($role, self::ALLOWED[$ability], true);
                foreach ($endpoints as [$method, $uri]) {
                    // an empty (invalid) body: 403 when refused, otherwise anything but 403
                    $status = $this->nextRequest()->spa()->json($method, $uri, [])->status();
                    $allowed ? $this->assertNotSame(403, $status, "{$role} {$method} {$uri}") : $this->assertSame(403, $status, "{$role} {$method} {$uri}");
                }
            }
        }
        $this->assertSame($before, [DB::table('cash_transactions')->count(), DB::table('expenses')->count(), DB::table('debt_payments')->count()]);
        $this->assertDatabaseHas('cash_sessions', ['id' => $session, 'status' => 'open']);
    }
}
