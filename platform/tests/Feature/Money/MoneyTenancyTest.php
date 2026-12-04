<?php

namespace Tests\Feature\Money;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cross-tenant tests for every B6 endpoint (CLAUDE.md §7): organization A
 * never reads, closes, moves cash in, pays or links to organization B's
 * sessions, customers, purchases or expense categories; each organization
 * has its own till; request input cannot choose the organization.
 */
class MoneyTenancyTest extends TestCase
{
    use DatabaseTransactions, MoneyFixtures;

    private function organizationB(): array
    {
        [$user, $orgB] = $this->actingMember('owner');
        $session = $this->openSession('7000');
        $customer = $this->newCustomer();
        $this->creditSale($orgB->id, $customer, '3000', $user->id);
        $supplier = $this->newSupplier();
        [$product, $units] = $this->stockProduct();
        $purchase = $this->newPurchase($supplier, [[$product, $units['bottle'], 1, '1000']]);
        $category = (int) $this->nextRequest()->spa()->postJson('/api/v1/expenses', ['category_id' => '__other__', 'category_other' => 'B cat '.$this->token(),
            'description' => 'B expense', 'amount' => '100', 'payment_method' => 'cash', 'expense_date' => now()->format('Y-m-d')])
            ->assertCreated()->json('data.expense_category_id');
        $this->nextRequest()->spa()->postJson('/api/v1/auth/logout')->assertNoContent();

        return compact('orgB', 'session', 'customer', 'purchase', 'category');
    }

    public function test_organization_a_cannot_touch_organization_b_money_records(): void
    {
        $b = $this->organizationB();
        $this->actingMember('owner');
        $snapshot = fn () => [DB::table('cash_transactions')->where('cash_session_id', $b['session'])->count(),
            DB::table('cash_sessions')->where('id', $b['session'])->value('status'),
            (string) DB::table('customers')->where('id', $b['customer'])->value('current_debt'),
            (string) DB::table('purchases')->where('id', $b['purchase'])->value('amount_paid')];
        $before = $snapshot();

        $this->nextRequest()->spa()->getJson("/api/v1/cash/sessions/{$b['session']}")->assertNotFound();
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$b['session']}/close", ['counted' => '7000'])->assertNotFound();
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$b['session']}/close", ['counted' => 'x'])->assertNotFound(); // 404 before validation
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$b['session']}/deposits", ['amount' => '10'])->assertNotFound();
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$b['session']}/withdrawals", ['amount' => '10', 'description' => 'Steal'])->assertNotFound();
        $this->nextRequest()->spa()->postJson("/api/v1/customers/{$b['customer']}/payments", ['amount' => '10', 'payment_method' => 'bank'])->assertNotFound();
        $this->nextRequest()->spa()->postJson("/api/v1/customers/{$b['customer']}/payments", ['amount' => ''])->assertNotFound();
        foreach (['debts', 'payments', 'statement'] as $page) {
            $this->nextRequest()->spa()->getJson("/api/v1/customers/{$b['customer']}/{$page}")->assertNotFound();
        }
        $this->nextRequest()->spa()->postJson("/api/v1/purchases/{$b['purchase']}/pay", ['amount' => '10', 'payment_method' => 'bank'])->assertNotFound();
        $this->assertSame($before, $snapshot());

        // A has its own till: B's open session is invisible and does not block A
        $this->nextRequest()->spa()->getJson('/api/v1/cash/sessions/current')->assertOk()->assertJsonPath('data', null);
        $this->assertSame([], $this->nextRequest()->spa()->getJson('/api/v1/cash/sessions')->json('data'));
        $this->assertSame([], $this->nextRequest()->spa()->getJson('/api/v1/expenses')->json('data'));
        $this->assertNotContains($b['category'], array_column($this->nextRequest()->spa()->getJson('/api/v1/expense-categories')->json('data'), 'id'));
        $sessionA = $this->openSession('50');
        $this->assertNotSame($b['session'], $sessionA);

        // B's expense category is refused like a missing one (P-025); organization_id in the input is ignored
        $this->nextRequest()->spa()->postJson('/api/v1/expenses', ['category_id' => (string) $b['category'], 'description' => 'Hijack', 'amount' => '10',
            'payment_method' => 'bank', 'expense_date' => now()->format('Y-m-d'), 'organization_id' => $b['orgB']->id])
            ->assertStatus(422)->assertJsonPath('errors.category_id.0', 'Choose an expense category.');
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$sessionA}/deposits", ['amount' => '10', 'organization_id' => $b['orgB']->id])->assertCreated();
        $this->assertSame(0, DB::table('cash_transactions')->where('cash_session_id', $sessionA)->where('organization_id', $b['orgB']->id)->count());
        $this->assertSame($before, $snapshot());
    }
}
