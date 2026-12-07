<?php

namespace Tests\Feature\Money;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B6 behaviour beyond the parity scenario: reconciliation, the "enough cash"
 * guard, supplier payments, expenses, oldest-first debt allocation, the
 * statement (P-026), atomic rollback and lock order.
 */
class MoneyApiTest extends TestCase
{
    use DatabaseTransactions, MoneyFixtures;

    public function test_a_session_is_opened_moved_and_closed_with_a_reconciled_variance(): void
    {
        [$user] = $this->actingMember('manager');
        $this->nextRequest()->spa()->getJson('/api/v1/cash/sessions/current')->assertOk()->assertJsonPath('data', null)->assertJsonPath('suggested_opening', '0.00');
        $session = $this->openSession('10000');
        $this->nextRequest()->spa()->postJson('/api/v1/cash/sessions', ['opening_balance' => '50'])
            ->assertStatus(422)->assertJsonPath('errors.opening_balance.0', 'A cash session is already open. Close it first.');

        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$session}/deposits", ['amount' => '5000'])
            ->assertCreated()->assertJsonPath('data.description', 'Cash deposit')->assertJsonPath('data.direction', 'in');
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$session}/withdrawals", ['amount' => '2000', 'description' => 'Owner'])
            ->assertCreated()->assertJsonPath('data.txn_type', 'owner_withdrawal')->assertJsonPath('data.direction', 'out');

        $summary = $this->nextRequest()->spa()->getJson('/api/v1/cash/sessions/current')->assertOk()->json('summary');
        $this->assertSame(['10000.00', '5000.00', '2000.00', '13000.00'], [$summary['opening'], $summary['total_in'], $summary['total_out'], $summary['expected']]);

        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$session}/close", ['counted' => '12500'])->assertStatus(422)
            ->assertJsonPath('errors.notes.0', 'The counted cash differs from the expected cash by -500 RWF. Enter a note explaining the difference.');
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$session}/close", ['counted' => '12500', 'notes' => 'Short'])
            ->assertOk()->assertJsonPath('expected', '13000.00')->assertJsonPath('variance', '-500.00');
        $this->assertDatabaseHas('cash_sessions', ['id' => $session, 'status' => 'closed', 'expected_closing' => '13000.00',
            'counted_closing' => '12500.00', 'variance' => '-500.00', 'notes' => 'Short', 'closed_by' => $user->id]);

        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$session}/close", ['counted' => '1', 'notes' => 'x'])
            ->assertStatus(422)->assertJsonPath('errors.session.0', 'This cash session is not open.');
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$session}/deposits", ['amount' => '1'])
            ->assertStatus(422)->assertJsonPath('errors.session.0', 'This cash session is not open.');
        $this->nextRequest()->spa()->getJson('/api/v1/cash/sessions/current')->assertJsonPath('suggested_opening', '12500.00');
        $this->assertSame(['cash_session_open', 'cash_deposit', 'owner_withdrawal', 'cash_session_close'],
            DB::table('audit_logs')->where('entity_type', 'cash_session')->where('entity_id', $session)->orderBy('id')->pluck('action')->all());
    }

    public function test_cash_out_is_refused_beyond_the_drawer_and_amounts_rounding_to_zero_are_refused(): void
    {
        $this->actingMember('manager');
        $session = $this->openSession('1000');
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$session}/withdrawals", ['amount' => '1000.01', 'description' => 'Too much'])
            ->assertStatus(422)->assertJsonPath('errors.amount.0', 'Not enough cash in the drawer. Expected cash is 1,000 RWF.');
        // legacy would store a 0.00 movement (B6 deliberate difference M9)
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$session}/deposits", ['amount' => '0.004'])
            ->assertStatus(422)->assertJsonPath('errors.amount.0', 'Enter a deposit amount greater than 0.');
        // one message at a time, legacy order
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$session}/withdrawals", ['amount' => 'x', 'description' => ''])
            ->assertStatus(422)->assertExactJson(['message' => 'Enter a withdrawal amount greater than 0.', 'errors' => ['amount' => ['Enter a withdrawal amount greater than 0.']]]);
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$session}/withdrawals", ['amount' => '1000', 'description' => 'All'])->assertCreated();
        $this->assertSame(['owner_withdrawal/out/1000.00'], $this->cashRows($session));
    }

    public function test_supplier_payments_by_every_method_and_at_purchase_creation(): void
    {
        $this->actingMember('manager');
        $supplier = $this->newSupplier();
        [$product, $units] = $this->stockProduct();
        $id = $this->newPurchase($supplier, [[$product, $units['bottle'], 2, '1000']]);

        $pay = fn (array $body) => $this->nextRequest()->spa()->postJson("/api/v1/purchases/{$id}/pay", $body);
        $pay(['amount' => '0', 'payment_method' => 'x'])->assertStatus(422)->assertExactJson(['message' => 'Enter a payment amount greater than 0.',
            'errors' => ['amount' => ['Enter a payment amount greater than 0.']]]);
        $pay(['amount' => '100', 'payment_method' => 'cheque'])->assertStatus(422)->assertJsonPath('errors.payment_method.0', 'Choose a payment method.');
        $pay(['amount' => '100', 'payment_method' => 'cash'])->assertStatus(422)
            ->assertJsonPath('errors.amount.0', 'Open a cash session first: cash paid to a supplier must come out of the till.');
        $session = $this->openSession('1000');
        $pay(['amount' => '1500', 'payment_method' => 'cash'])->assertStatus(422)->assertJsonPath('errors.amount.0', 'Not enough cash in the drawer. Expected cash is 1,000 RWF.');
        $pay(['amount' => '1000', 'payment_method' => 'cash'])->assertOk()->assertJsonPath('data.amount_paid', '1000.00')->assertJsonPath('data.balance', '1000.00');
        $pay(['amount' => '400', 'payment_method' => 'bank'])->assertOk();
        $pay(['amount' => '600.01', 'payment_method' => 'mobile_money'])->assertStatus(422)->assertJsonPath('errors.amount.0', 'Payment is more than the outstanding balance.');
        $pay(['amount' => '600', 'payment_method' => 'mobile_money'])->assertOk()->assertJsonPath('data.balance', '0.00');
        $this->assertSame(['supplier_payment/out/1000.00'], $this->cashRows($session)); // non-cash: no cash row (P-021)
        $ref = DB::table('purchases')->where('id', $id)->value('reference_no');
        $this->assertSame(["{$ref}: 1,000 RWF by cash", "{$ref}: 400 RWF by bank", "{$ref}: 600 RWF by mobile_money"],
            DB::table('audit_logs')->where('action', 'supplier_payment')->where('entity_id', $id)->orderBy('id')->pluck('details')->all());

        // "amount paid now": the payment runs inside the purchase transaction, before the purchase_create audit (legacy order)
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$session}/deposits", ['amount' => '5000'])->assertCreated();
        $created = $this->nextRequest()->spa()->postJson('/api/v1/purchases', $this->purchasePayload($supplier, [[$product, $units['bottle'], 3, '1000']],
            ['amount_paid' => '2500', 'payment_method' => 'cash']))->assertCreated()->assertJsonPath('data.amount_paid', '2500.00')->assertJsonPath('data.balance', '500.00');
        $newId = $created->json('data.id');
        $this->assertSame(['supplier_payment', 'purchase_create'], DB::table('audit_logs')->where('entity_type', 'purchase')->where('entity_id', $newId)->orderBy('id')->pluck('action')->all());

        // a cancelled purchase cannot be paid
        $other = $this->newPurchase($supplier, [[$product, $units['bottle'], 1, '100']]);
        $this->confirm($other);
        $this->nextRequest()->spa()->postJson("/api/v1/purchases/{$other}/cancel", ['reason' => 'Wrong'])->assertOk();
        $this->nextRequest()->spa()->postJson("/api/v1/purchases/{$other}/pay", ['amount' => '10', 'payment_method' => 'bank'])
            ->assertStatus(422)->assertJsonPath('errors.purchase.0', 'Cannot pay a cancelled purchase.');
    }

    public function test_a_purchase_whose_payment_fails_is_not_saved(): void
    {
        $this->actingMember('manager');
        $supplier = $this->newSupplier();
        [$product, $units] = $this->stockProduct();
        $before = [DB::table('purchases')->count(), DB::table('purchase_items')->count(), DB::table('audit_logs')->count()];
        $this->nextRequest()->spa()->postJson('/api/v1/purchases', $this->purchasePayload($supplier, [[$product, $units['bottle'], 2, '1000']],
            ['amount_paid' => '500', 'payment_method' => 'cash']))->assertStatus(422)
            ->assertJsonPath('errors.amount_paid.0', 'Open a cash session first: cash paid to a supplier must come out of the till.');
        $this->assertSame($before, [DB::table('purchases')->count(), DB::table('purchase_items')->count(), DB::table('audit_logs')->count()]);
    }

    public function test_expenses_follow_the_legacy_form_and_till_rules(): void
    {
        $this->actingMember('manager');
        $this->nextRequest()->spa()->postJson('/api/v1/expenses', ['category_id' => '0', 'description' => 'ab', 'amount' => '-1',
            'payment_method' => 'cheque', 'expense_date' => now()->addDay()->format('Y-m-d')])->assertStatus(422)
            ->assertJsonPath('errors', [
                'category_id' => ['Choose an expense category.'], 'description' => ['Description is required (3 to 255 characters).'],
                'amount' => ['Amount must be a number greater than 0.'], 'payment_method' => ['Choose a payment method.'],
                'expense_date' => ['Expense date cannot be in the future.'],
            ]);
        $name = 'Rent '.$this->token();
        $payload = ['category_id' => '__other__', 'category_other' => $name, 'description' => 'Monthly rent', 'amount' => '3000',
            'payment_method' => 'cash', 'expense_date' => now()->format('Y-m-d')];
        $this->nextRequest()->spa()->postJson('/api/v1/expenses', $payload)->assertStatus(422)
            ->assertJsonPath('errors.payment_method.0', 'Open a cash session first: cash expenses are paid from the till.');
        $this->assertDatabaseMissing('expense_categories', ['name' => $name]); // created only with the expense (M6)

        $session = $this->openSession('5000');
        $first = $this->nextRequest()->spa()->postJson('/api/v1/expenses', $payload)->assertCreated()->assertJsonPath('data.category_name', $name);
        $this->assertMatchesRegularExpression('/^EXP-\d{4,}$/', $first->json('data.expense_code'));
        $this->assertSame($session, $first->json('data.cash_session_id'));
        // the typed name is reused case-insensitively; a mobile money expense stores the session but moves no cash
        $this->nextRequest()->spa()->postJson('/api/v1/expenses', ['category_other' => strtoupper($name), 'payment_method' => 'mobile_money', 'amount' => '700'] + $payload)
            ->assertCreated()->assertJsonPath('data.cash_session_id', $session);
        $this->assertSame(1, DB::table('expense_categories')->where('name', $name)->count());
        $this->nextRequest()->spa()->postJson('/api/v1/expenses', ['amount' => '2000.01'] + $payload)
            ->assertStatus(422)->assertJsonPath('errors.amount.0', 'Not enough cash in the drawer. Expected cash is 2,000 RWF.');
        $this->assertSame(['expense/out/3000.00'], $this->cashRows($session));

        $list = $this->nextRequest()->spa()->getJson('/api/v1/expenses')->assertOk();
        $this->assertSame('3700.00', $list->json('page_total'));
        $this->assertSame(['700.00', '3000.00'], array_column($list->json('data'), 'amount'));
    }

    public function test_a_debt_payment_goes_to_the_oldest_debts_first_without_overpaying(): void
    {
        [$user, $org] = $this->actingMember('cashier');
        $customer = $this->newCustomer();
        $d1 = $this->creditSale($org->id, $customer, '1000', $user->id);
        $d2 = $this->creditSale($org->id, $customer, '2000', $user->id);
        $d3 = $this->creditSale($org->id, $customer, '3000', $user->id);
        $pay = fn (array $body) => $this->nextRequest()->spa()->postJson("/api/v1/customers/{$customer}/payments", $body);

        $pay(['amount' => '2500', 'payment_method' => 'cash'])->assertStatus(422)
            ->assertJsonPath('errors.payment_method.0', 'Open a cash session first: cash received must be recorded in the till.');
        $pay(['amount' => '6000.01', 'payment_method' => 'bank'])->assertStatus(422)
            ->assertJsonPath('errors.amount.0', 'The payment (6,000 RWF) is more than the customer owes (6,000 RWF).');
        $pay(['amount' => '0.001', 'payment_method' => 'bank'])->assertStatus(422)->assertJsonPath('errors.amount.0', 'Payment amount must be greater than 0.');
        $pay(['amount' => '10', 'payment_method' => 'cheque'])->assertStatus(422)->assertJsonPath('errors.payment_method.0', 'Choose a payment method.');

        $session = $this->openSession('0');
        $pay(['amount' => '2500', 'payment_method' => 'cash', 'reference' => str_repeat('r', 70), 'notes' => 'First'])
            ->assertCreated()->assertJsonPath('remaining', '3500.00')->assertJsonPath('data.customer_debt_id', null)
            ->assertJsonPath('data.reference', str_repeat('r', 60));
        $this->assertSame([['paid', '1000.00', '0.00'], ['partial', '1500.00', '500.00'], ['open', '0.00', '3000.00']],
            DB::table('customer_debts')->whereIn('id', [$d1, $d2, $d3])->orderBy('id')->get()->map(fn ($d) => [$d->status, $d->paid_amount, $d->balance])->all());
        $this->assertSame(['debt_payment/in/2500.00'], $this->cashRows($session));

        // a bank payment keeps the open session id, like legacy (P-024), and moves no cash
        $pay(['amount' => '3500', 'payment_method' => 'bank'])->assertCreated()->assertJsonPath('remaining', '0.00')->assertJsonPath('data.cash_session_id', $session);
        $this->assertSame(['paid', 'paid', 'paid'], DB::table('customer_debts')->whereIn('id', [$d1, $d2, $d3])->orderBy('id')->pluck('status')->all());
        $pay(['amount' => '1', 'payment_method' => 'bank'])->assertStatus(422)->assertJsonPath('errors.amount.0', 'This customer has no outstanding debt.');
        $this->assertSame('0.00', (string) DB::table('customers')->where('id', $customer)->value('current_debt'));
        $this->assertSame(['debt_payment/in/2500.00'], $this->cashRows($session));
    }

    public function test_the_statement_is_the_full_history_with_an_optional_period_and_a_reconciliation_check(): void
    {
        [$user, $org] = $this->actingMember('manager');
        $customer = $this->newCustomer();
        $this->creditSale($org->id, $customer, '1000', $user->id);
        $this->creditSale($org->id, $customer, '500', $user->id, 'cancelled');
        $this->creditSale($org->id, $customer, '2000', $user->id);
        $this->openSession('0');
        $this->nextRequest()->spa()->postJson("/api/v1/customers/{$customer}/payments", ['amount' => '1200', 'payment_method' => 'bank', 'reference' => 'TX9', 'notes' => 'Partial'])->assertCreated();

        $json = $this->nextRequest()->spa()->getJson("/api/v1/customers/{$customer}/statement")->assertOk()->json();
        $this->assertSame([['Credit sale', '1000.00', '0.00', '1000.00'], ['Credit sale', '2000.00', '0.00', '3000.00'], ['Payment (bank)', '0.00', '1200.00', '1800.00']],
            array_map(fn ($r) => [$r['type'], $r['debit'], $r['credit'], $r['balance']], $json['ledger']));
        $this->assertSame('TX9 Partial', $json['ledger'][2]['ref']);
        $this->assertSame(['0.00', '1800.00', '1800.00', '0.00'], [$json['opening_balance'], $json['closing_balance'], $json['current_debt'], $json['reconciliation_difference']]);
        $this->assertArrayNotHasKey('organization_id', $json['customer']);

        $future = now()->addDay()->format('Y-m-d');
        $later = $this->nextRequest()->spa()->getJson("/api/v1/customers/{$customer}/statement?from={$future}")->assertOk()->json();
        $this->assertSame(['1800.00', [], '1800.00'], [$later['opening_balance'], $later['ledger'], $later['closing_balance']]);

        // a difference with current_debt is reported, never corrected
        DB::table('customers')->where('id', $customer)->update(['current_debt' => '1900.00']);
        $this->nextRequest()->spa()->getJson("/api/v1/customers/{$customer}/statement")->assertJsonPath('reconciliation_difference', '100.00');
        $this->assertCount(3, $this->nextRequest()->spa()->getJson("/api/v1/customers/{$customer}/debts")->assertOk()->json('data'));
        $this->assertCount(1, $this->nextRequest()->spa()->getJson("/api/v1/customers/{$customer}/payments")->assertOk()->json('data'));
    }

    public function test_money_workflows_lock_in_the_b6_order_with_the_cash_session_last(): void
    {
        [$user, $org] = $this->actingMember('manager');
        $customer = $this->newCustomer();
        $d1 = $this->creditSale($org->id, $customer, '1000', $user->id);
        $d2 = $this->creditSale($org->id, $customer, '1000', $user->id);
        $session = $this->openSession('5000');
        $supplier = $this->newSupplier();
        [$product, $units] = $this->stockProduct();
        $purchase = $this->newPurchase($supplier, [[$product, $units['bottle'], 1, '100']]);

        $locks = function (callable $call): array {
            $seen = [];
            DB::listen(function ($q) use (&$seen): void {
                if (str_contains($q->sql, 'for update')) {
                    $seen[] = preg_match('/from `(\w+)`/', $q->sql, $m) ? $m[1] : '?';
                }
            });
            $call();

            return $seen;
        };
        $this->assertSame(['customers', 'customer_debts', 'cash_sessions'], $locks(fn () => $this->nextRequest()->spa()
            ->postJson("/api/v1/customers/{$customer}/payments", ['amount' => '500', 'payment_method' => 'cash'])->assertCreated()));
        $this->assertSame(['purchases', 'cash_sessions'], $locks(fn () => $this->nextRequest()->spa()
            ->postJson("/api/v1/purchases/{$purchase}/pay", ['amount' => '100', 'payment_method' => 'cash'])->assertOk()));
        $this->assertSame(['cash_sessions'], $locks(fn () => $this->nextRequest()->spa()
            ->postJson("/api/v1/cash/sessions/{$session}/withdrawals", ['amount' => '1', 'description' => 'Test'])->assertCreated()));
        $this->assertSame(['cash_sessions'], $locks(fn () => $this->nextRequest()->spa()
            ->postJson("/api/v1/cash/sessions/{$session}/close", ['counted' => '5399', 'notes' => ''])->assertOk()));
        $this->assertSame(['organizations', 'cash_sessions'], $locks(fn () => $this->openSession('0')));
        $this->assertNotNull($d1 + $d2);
    }
}
