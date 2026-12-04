<?php

namespace Tests\Feature\Sales;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B7 behaviour beyond the parity scenario: totals, frozen cost, stock and
 * cash ledgers, credit, idempotency (P-027), cancellation (W11), receipt
 * detail (S9, P-030) and atomic rollback.
 */
class SalesApiTest extends TestCase
{
    use DatabaseTransactions, SalesFixtures;

    public function test_a_split_cash_sale_writes_lines_stock_payments_cash_and_audit(): void
    {
        [$user] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(48, '800');
        $session = $this->openSession('1000');

        $response = $this->checkout($this->checkoutPayload([[$product, $units['crate'], 1], [$product, $units['bottle'], 2]],
            [['cash', '20000'], ['mobile_money', '9400', 'MM-1']]))->assertCreated();

        $sale = $response->json('data');
        $this->assertMatchesRegularExpression('/^REC-'.now()->format('Ymd').'-\d{4}$/', $sale['receipt_no']);
        $this->assertSame(['29400.00', '0.00', '29400.00', '29400.00', '0.00', 'completed'],
            [$sale['subtotal'], $sale['discount'], $sale['total_amount'], $sale['amount_paid'], $sale['credit_amount'], $sale['status']]);
        $this->assertCount(2, $sale['items']);
        $this->assertSame(['crate', 24, '27000.00', '800.0000', '19200.00'],
            [$sale['items'][0]['unit_name'], $sale['items'][0]['base_quantity'], $sale['items'][0]['subtotal'], $sale['items'][0]['unit_cost'], $sale['items'][0]['cost_total']]);
        $this->assertSame([['cash', '20000.00', null], ['mobile_money', '9400.00', 'MM-1']],
            array_map(fn ($p) => [$p['method'], $p['amount'], $p['reference']], $sale['payments']));

        $this->assertSame([22, '800.0000'], $this->stockOf($product));
        $this->assertSame([['sale', -24, 24], ['sale', -2, 22]], DB::table('stock_movements')->where('reference_type', 'sale')
            ->where('reference_id', $sale['id'])->orderBy('id')->get()->map(fn ($m) => [$m->movement_type, (int) $m->quantity_change, (int) $m->balance_after])->all());
        $this->assertSame(['sale/in/20000.00'], array_values(array_filter($this->cashRows($session), fn ($r) => str_starts_with($r, 'sale/'))));
        $this->assertDatabaseHas('sales', ['id' => $sale['id'], 'cash_session_id' => $session, 'sold_by' => $user->id, 'discount_by' => null]);
        $this->assertSame(['sale_create'], DB::table('audit_logs')->where('entity_type', 'sale')->where('entity_id', $sale['id'])->pluck('action')->all());
        $this->assertDatabaseHas('sync_log', ['client_id' => DB::table('sync_log')->where('result_ref_id', $sale['id'])->value('client_id'),
            'action_type' => 'pos_checkout', 'status' => 'accepted', 'result_ref_type' => 'sale', 'user_id' => $user->id]);
    }

    public function test_the_unit_cost_is_frozen_at_the_sale_and_restored_at_that_cost_on_cancel(): void
    {
        $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(10, '800');
        $session = $this->openSession('50000');
        $sale = $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 4]], [['cash', '4800']]))->assertCreated()->json('data');

        // A later purchase at another cost changes avg_cost; the sale keeps 800.
        $this->confirm($this->newPurchase($this->newSupplier(), [[$product, $units['bottle'], 6, '1100']]));
        $this->assertSame([12, '950.0000'], $this->stockOf($product));

        $this->nextRequest()->spa()->postJson("/api/v1/sales/{$sale['id']}/cancel", ['reason' => 'Wrong table'])->assertOk()
            ->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.cancel_reason', 'Wrong table');
        $this->assertSame([16, '950.0000'], $this->stockOf($product), 'Stock is restored, avg_cost untouched.');
        $this->assertDatabaseHas('stock_movements', ['reference_type' => 'sale', 'reference_id' => $sale['id'], 'movement_type' => 'sale_cancel',
            'quantity_change' => 4, 'balance_after' => 16, 'unit_cost' => '800.0000', 'reason' => 'Sale '.$sale['receipt_no'].' cancelled: Wrong table']);
        $this->assertSame(['sale/in/4800.00', 'refund/out/4800.00'], array_values(array_filter($this->cashRows($session),
            fn ($r) => preg_match('/^(sale|refund)\//', $r) === 1)));

        $this->nextRequest()->spa()->postJson("/api/v1/sales/{$sale['id']}/cancel", ['reason' => 'Again'])
            ->assertStatus(422)->assertJsonPath('errors.sale.0', 'This sale is already cancelled.');
    }

    public function test_a_credit_sale_creates_the_debt_and_cancel_reverses_it_unless_repaid(): void
    {
        $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct();
        $this->openSession('0');
        $customer = $this->newCustomer('10000');

        $sale = $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 5]], [['cash', '1000']], ['customer_id' => (string) $customer]))
            ->assertCreated()->assertJsonPath('data.credit_amount', '5000.00')->json('data');
        $this->assertDatabaseHas('customer_debts', ['sale_id' => $sale['id'], 'customer_id' => $customer, 'original_amount' => '5000.00',
            'paid_amount' => '0.00', 'balance' => '5000.00', 'status' => 'open']);
        $this->assertDatabaseHas('customers', ['id' => $customer, 'current_debt' => '5000.00']);

        $this->nextRequest()->spa()->postJson("/api/v1/sales/{$sale['id']}/cancel", ['reason' => 'Returned'])->assertOk();
        $this->assertDatabaseHas('customer_debts', ['sale_id' => $sale['id'], 'balance' => '0.00', 'status' => 'cancelled']);
        $this->assertDatabaseHas('customers', ['id' => $customer, 'current_debt' => '0.00']);

        $repaid = $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 2]], [], ['customer_id' => (string) $customer]))->assertCreated()->json('data.id');
        $this->nextRequest()->spa()->postJson("/api/v1/customers/{$customer}/payments", ['amount' => '100', 'payment_method' => 'cash'])->assertCreated();
        $this->nextRequest()->spa()->postJson("/api/v1/sales/{$repaid}/cancel", ['reason' => 'Returned'])
            ->assertStatus(422)->assertJsonPath('errors.sale.0', 'This credit sale already has debt repayments, so it cannot be cancelled.');
    }

    public function test_the_credit_limit_and_its_manager_override(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct();
        $this->openSession('0');
        $customer = $this->newCustomer('3000');
        $over = $this->checkoutPayload([[$product, $units['bottle'], 2]], [], ['customer_id' => (string) $customer]);
        $this->checkout($over)->assertCreated();

        $more = $this->checkoutPayload([[$product, $units['bottle'], 1]], [], ['customer_id' => (string) $customer]);
        $this->checkout($more)->assertStatus(422)->assertJsonPath('errors.customer_id.0', 'Credit limit exceeded for '.DB::table('customers')->where('id', $customer)->value('full_name')
            .': limit 3,000 RWF, current debt 2,400 RWF, this sale adds 1,200 RWF. Tick "Authorize over limit" to allow it.');
        $sale = $this->checkout([...$more, 'override_limit' => true])->assertCreated()->json('data.id');
        $this->assertSame(['credit_limit_override', 'sale_create'], DB::table('audit_logs')->where('entity_type', 'sale')->where('entity_id', $sale)->orderBy('id')->pluck('action')->all());

        $this->colleague('cashier', $manager);
        $this->checkout([...$this->checkoutPayload([[$product, $units['bottle'], 1]], [], ['customer_id' => (string) $customer]), 'override_limit' => true])
            ->assertStatus(422)->assertJsonPath('errors.override_limit.0', 'Only a manager or the owner can authorize a sale over the credit limit.');
        $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 1]], [['cash', '1000']], ['discount' => '200']))
            ->assertStatus(422)->assertJsonPath('errors.discount.0', 'Only a manager or the owner can give a discount.');
    }

    public function test_a_duplicate_key_returns_409_with_the_original_sale_and_writes_nothing_more(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct();
        $this->colleague('cashier', $manager);
        $this->openSession('0');
        $payload = $this->checkoutPayload([[$product, $units['bottle'], 1]], [['cash', '1200']]);
        $sale = $this->checkout($payload)->assertCreated()->json('data');
        $counts = $this->counts();

        $this->checkout($payload)->assertStatus(409)->assertExactJson(['message' => 'This sale form is out of date or was already submitted. Check Sales History, then reload the POS page.',
            'sale_id' => $sale['id'], 'receipt_no' => $sale['receipt_no']]);
        $this->checkout([...$payload, 'items' => [['product_id' => $product, 'unit_id' => $units['bottle'], 'quantity' => '2']]])
            ->assertStatus(409)->assertExactJson(['message' => 'This checkout key was already used for a different sale.']);
        $this->assertSame($counts, $this->counts());
    }

    public function test_a_failed_checkout_releases_its_key_and_rolls_everything_back(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(3);
        $this->colleague('cashier', $manager);
        $this->openSession('0');
        $counts = $this->counts();
        $payload = $this->checkoutPayload([[$product, $units['bottle'], 2], [$product, $units['bottle'], 2]], [['cash', '4800']]);

        $this->checkout($payload)->assertStatus(422)->assertJsonPath('errors', ['items.1.quantity' => ['Not enough stock for "'
            .DB::table('products')->where('id', $product)->value('name').'": 1 bottle(s) available, 2 requested.']]);
        $this->assertSame($counts, $this->counts());
        $this->assertSame([3, '800.0000'], $this->stockOf($product));

        $payload['items'][1]['quantity'] = '1';
        $payload['payments'][0]['amount'] = '3600';
        $this->checkout($payload)->assertCreated();
        $this->assertSame([0, '800.0000'], $this->stockOf($product));
    }

    public function test_invalid_keys_and_controller_level_errors_come_first(): void
    {
        $this->actingMember('cashier');
        $this->checkout(['client_id' => 'short', 'items' => []])->assertStatus(422)
            ->assertJsonPath('errors', ['client_id' => ['Invalid idempotency key (this action cannot be accepted).']]);
        $this->checkout(['client_id' => $this->key(), 'payments' => [['method' => 'cash', 'amount' => '-5']], 'discount' => 'x'])
            ->assertStatus(422)->assertJsonPath('errors', ['payments' => ['A payment amount is not valid.']]);
        $this->checkout(['client_id' => $this->key(), 'discount' => 'x'])->assertStatus(422)->assertJsonPath('errors', ['discount' => ['The discount is not a valid number.']]);
        $this->checkout(['client_id' => $this->key(), 'customer_id' => '__other__', 'customer_other' => 'x'])->assertStatus(422)
            ->assertJsonPath('errors', ['customer_other' => ['Type the customer name (2 to 120 characters).']]);
        $this->checkout(['client_id' => $this->key()])->assertStatus(422)
            ->assertJsonPath('errors', ['cash_session' => ['No cash session is open. Open one in Cash Management first.']]);
        $this->assertSame(0, DB::table('sync_log')->where('action_type', 'pos_checkout')->where('user_id', auth()->id())->count());
    }

    public function test_the_receipt_detail_hides_cost_from_cashiers_and_the_list_filters(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct();
        $cashier = $this->colleague('cashier', $manager);
        $this->openSession('0');
        $sale = $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 1]], [['bank', '1200', 'TRX-9']]))->assertCreated()->json('data');
        $this->assertArrayNotHasKey('unit_cost', $sale['items'][0]);
        $detail = $this->nextRequest()->spa()->getJson("/api/v1/sales/{$sale['id']}")->assertOk()->json('data');
        $this->assertSame([$cashier->full_name, 'bank', 'TRX-9'], [$detail['seller_name'], $detail['payments'][0]['method'], $detail['payments'][0]['reference']]);
        $this->assertArrayNotHasKey('cost_total', $detail['items'][0]);
        $this->assertArrayNotHasKey('organization_id', $detail);

        $list = $this->nextRequest()->spa()->getJson('/api/v1/sales?status=completed&q='.substr($sale['receipt_no'], -4))->assertOk()->json('data');
        $this->assertContains($sale['id'], array_column($list, 'id'));
        $this->assertSame([], $this->nextRequest()->spa()->getJson('/api/v1/sales?status=cancelled&q='.$sale['receipt_no'])->json('data'));
    }

    public function test_cancel_needs_an_open_session_for_a_cash_refund_and_rolls_back(): void
    {
        $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(10);
        $session = $this->openSession('0');
        $sale = $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 1]], [['cash', '1200']]))->assertCreated()->json('data');
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$session}/close", ['counted' => '1200'])->assertOk();
        $counts = $this->counts();

        $this->nextRequest()->spa()->postJson("/api/v1/sales/{$sale['id']}/cancel", ['reason' => 'ab'])->assertStatus(422)
            ->assertJsonPath('errors.reason.0', 'Enter a reason for cancelling (3 to 255 characters).');
        $this->nextRequest()->spa()->postJson("/api/v1/sales/{$sale['id']}/cancel", ['reason' => 'Customer left'])->assertStatus(422)
            ->assertJsonPath('errors.cash_session.0', 'Open a cash session first: this sale was paid with cash, which must be refunded from the till.');
        $this->assertSame($counts, $this->counts());
        $this->assertSame([9, '800.0000'], $this->stockOf($product));
        $this->assertDatabaseHas('sales', ['id' => $sale['id'], 'status' => 'completed']);
    }

    public function test_an_other_customer_is_created_inside_the_sale_and_reused_by_name(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct();
        $this->colleague('cashier', $manager);
        $this->openSession('0');
        $name = 'Walk In '.$this->token();
        $first = $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 1]], [['cash', '1200']], ['customer_id' => '__other__', 'customer_other' => $name]))
            ->assertCreated()->json('data');
        $customer = DB::table('customers')->where('full_name', $name)->first();
        $this->assertSame([$customer->id, '0.00'], [$first['customer_id'], $customer->credit_limit]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer_create', 'entity_id' => $customer->id, 'details' => $name.' (added from the bill form)']);
        $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 1]], [['cash', '1200']], ['customer_id' => '__other__', 'customer_other' => mb_strtoupper($name)]))
            ->assertCreated()->assertJsonPath('data.customer_id', $customer->id);

        // A failed sale leaves no new customer behind (S6).
        $this->checkout($this->checkoutPayload([[$product, $units['bottle'], 1]], [], ['customer_id' => '__other__', 'customer_other' => 'Ghost '.$this->token()]))
            ->assertStatus(422)->assertJsonPath('errors.customer_id.0', fn ($m) => str_ends_with($m, 'is not authorized for credit (credit limit is 0).'));
        $this->assertSame(0, DB::table('customers')->where('full_name', 'like', 'Ghost %')->where('created_at', '>=', now()->subMinute())->count());
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return collect(['sales', 'sale_items', 'payments', 'stock_movements', 'cash_transactions', 'customer_debts', 'audit_logs', 'sync_log', 'customers'])
            ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    }
}
