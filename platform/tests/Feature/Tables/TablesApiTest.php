<?php

namespace Tests\Feature\Tables;

use App\Actions\Tables\CloseEmptyTab;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B8 table tabs through /api/v1 (legacy table_service.php), with the
 * approved legacy fixes P-035 T1–T7 and the idempotent settlement (P-033).
 */
class TablesApiTest extends TestCase
{
    use DatabaseTransactions, TablesFixtures;

    public function test_areas_and_tables_are_managed_with_the_legacy_rules(): void
    {
        $this->actingMember('manager');
        $area = $this->newArea();
        $name = DB::table('bar_areas')->where('id', $area)->value('name');
        $this->assertSame(['That area name already exists.'], $this->errorsOf($this->api('areas', ['name' => $name])));
        $this->assertSame(['Enter an area name (2 to 80 characters).'], $this->errorsOf($this->api('areas', ['name' => 'x'])));
        $this->nextRequest()->spa()->putJson("/api/v1/areas/{$area}", ['name' => 'Terrace '.$this->token(), 'sort_order' => 2, 'active' => true])
            ->assertOk()->assertJsonPath('data.sort_order', 2);

        $code = 't'.$this->token();
        $table = $this->newTable($area, ['code' => $code]);
        $this->assertSame(strtoupper($code), DB::table('bar_tables')->where('id', $table)->value('code'));
        $this->assertSame(['That table code already exists.'], $this->errorsOf($this->api('tables', ['code' => $code, 'area_id' => $area, 'capacity' => 4])));
        $this->assertSame(['Capacity must be from 1 to 100 seats.'], $this->errorsOf($this->api('tables', ['code' => 'Z1', 'area_id' => $area, 'capacity' => 0])));
        $this->assertSame(['Choose a service area for the table.'], $this->errorsOf($this->api('tables', ['code' => 'Z1', 'area_id' => 999999999, 'capacity' => 4])));
        $this->assertSame(['Check the table code, area and capacity.'], $this->errorsOf(
            $this->nextRequest()->spa()->putJson("/api/v1/tables/{$table}", ['code' => '', 'area_id' => $area, 'capacity' => 4])));
        $this->nextRequest()->spa()->putJson("/api/v1/tables/{$table}", ['code' => $code, 'area_id' => $area, 'capacity' => 6, 'active' => true])
            ->assertOk()->assertJsonPath('data.capacity', 6);
        $this->assertDatabaseHas('audit_logs', ['action' => 'table_update', 'entity_id' => $table]);

        $floor = $this->nextRequest()->spa()->getJson('/api/v1/tables')->assertOk();
        $this->assertContains($table, array_column($floor->json('data'), 'id'));
        $this->assertNotEmpty($floor->json('staff'));
    }

    public function test_open_draft_and_serve_deduct_stock_exactly_once_at_the_frozen_cost(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(48, '800');
        $table = $this->newTable($this->newArea());
        $session = $this->openTab($table, $manager->id);
        $this->assertSame('occupied', DB::table('bar_tables')->where('id', $table)->value('status'));
        $this->assertStringStartsWith('Table ', $this->errorsOf($this->api('table-sessions', ['table_id' => $table]))[0]);
        $this->assertSame(['Choose an active waiter.'], $this->errorsOf($this->api('table-sessions', ['table_id' => $this->newTable($this->newArea()), 'waiter_id' => 999999999])));

        $this->assertSame(['Quantity must be a whole number from 1 to 100000.'], $this->errorsOf($this->addItem($session, $product, $units['bottle'], 0)));
        $this->assertSame(['Invalid unit for this product.'], $this->errorsOf($this->addItem($session, $product, 999999999, 1)));
        $this->addItem($session, $product, $units['crate'], 1)->assertCreated();
        $draft = $this->addItem($session, $product, $units['bottle'], 5)->assertCreated()->json('data.draft_items');
        $this->assertCount(2, $draft);
        $this->assertSame([48, '800.0000'], $this->stockOf($product), 'Drafts never touch stock.');
        $this->nextRequest()->spa()->putJson("/api/v1/table-sessions/{$session}/items/{$draft[1]['id']}", ['quantity' => 2])->assertOk();
        $this->assertSame(2, (int) DB::table('order_items')->where('id', $draft[1]['id'])->value('base_quantity'));

        $served = $this->api("table-sessions/{$session}/serve")->assertOk();
        $this->assertSame(2, $served->json('served'));
        $this->assertSame([22, '800.0000'], $this->stockOf($product));
        $this->assertSame('29400.00', $served->json('data.sale.total_amount'));
        $this->assertSame('open', $served->json('data.sale.status'));
        $this->assertStringStartsWith('REC-', $served->json('receipt_no'));
        $this->assertSame(['800.0000', '800.0000'], array_column($served->json('data.sale.items'), 'unit_cost'));
        $this->assertSame(2, DB::table('stock_movements')->where('reference_type', 'sale')->where('reference_id', $served->json('sale_id'))->count());
        $this->assertSame(['There are no unserved draft items to serve.'], $this->errorsOf($this->api("table-sessions/{$session}/serve")));
        $this->assertSame(22, $this->stockOf($product)[0], 'A repeat deducts nothing.');

        $this->addItem($session, $product, $units['crate'], 1)->assertCreated();
        $this->assertSame(['Not enough stock for "'.DB::table('products')->where('id', $product)->value('name').'": 22 bottle(s) available, 24 requested.'],
            $this->errorsOf($this->api("table-sessions/{$session}/serve")));
        $this->nextRequest()->spa()->deleteJson("/api/v1/table-sessions/{$session}/items")->assertOk()->assertJsonPath('data.draft_items', []);
    }

    public function test_settlement_is_partial_then_final_and_idempotent(): void
    {
        $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(48);
        $this->openSession('0');
        $table = $this->newTable($this->newArea());
        [$session, $sale] = $this->servedTab($table, $product, $units['bottle'], 3); // 3,600

        $this->assertSame(['Payment line 1: a transaction reference is required for mobile_money.'],
            $this->errorsOf($this->settle($session, [['mobile_money', '1000']])));
        $key = $this->key();
        $partial = $this->settle($session, [['cash', '1000']], ['client_id' => $key])->assertOk();
        $this->assertFalse($partial->json('settlement.closed'));
        $this->assertSame('2600.00', $partial->json('settlement.outstanding'));
        $this->settle($session, [['cash', '1000']], ['client_id' => $key])->assertStatus(409)
            ->assertJsonPath('ref_type', 'sale')->assertJsonPath('ref_id', $sale);
        $this->settle($session, [['cash', '1500']], ['client_id' => $key])->assertStatus(409)
            ->assertExactJson(['message' => 'This key was already used for a different request.']);
        $this->assertSame(1, DB::table('payments')->where('sale_id', $sale)->count(), 'A duplicate never records twice.');

        $refused = $this->key();
        $this->settle($session, [['cash', '9000']], ['client_id' => $refused])->assertStatus(422);
        $this->addItem($session, $product, $units['bottle'], 1)->assertCreated();
        $this->assertSame(['The table still has 1 unserved draft item(s). Serve them (they are not billed) or remove them before closing the bill.'],
            $this->errorsOf($this->settle($session, [['mobile_money', '2600', 'MM-1']])));
        $this->nextRequest()->spa()->deleteJson("/api/v1/table-sessions/{$session}/items")->assertOk();
        $final = $this->settle($session, [['mobile_money', '2600', 'MM-1']], ['client_id' => $refused])->assertOk(); // a refused key is free again
        $this->assertTrue($final->json('settlement.closed'));
        $this->assertDatabaseHas('sales', ['id' => $sale, 'status' => 'completed', 'amount_paid' => '3600.00']);
        $this->assertSame('closed', DB::table('table_sessions')->where('id', $session)->value('status'));
        $this->assertSame('available', DB::table('bar_tables')->where('id', $table)->value('status'));
        $this->assertSame('1000.00', (string) DB::table('cash_transactions')->where('reference_type', 'sale')->where('reference_id', $sale)->sum('amount'));
        $this->assertSame(['This table session is not open.'], $this->errorsOf($this->settle($session, [['cash', '1']])));
    }

    public function test_credit_settlement_follows_the_credit_limit_rules(): void
    {
        $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(48);
        $customer = $this->newCustomer('2000');
        [$session, $sale] = $this->servedTab($this->newTable($this->newArea()), $product, $units['bottle'], 3); // 3,600

        $this->assertSame(['Open a cash session first: cash payments must be recorded in the till.'],
            $this->errorsOf($this->settle($session, [['cash', '100']])));
        $name = DB::table('customers')->where('id', $customer)->value('full_name');
        $this->assertSame(["Credit limit exceeded for {$name}: limit 2,000 RWF, current debt 0 RWF, this bill adds 3,600 RWF. Tick \"Authorize over limit\" to allow it."],
            $this->errorsOf($this->settle($session, [], ['customer_id' => (string) $customer])));
        $this->settle($session, [], ['customer_id' => (string) $customer, 'override_limit' => true])->assertOk()->assertJsonPath('settlement.closed', true);
        $this->assertDatabaseHas('customer_debts', ['sale_id' => $sale, 'original_amount' => '3600.00', 'status' => 'open']);
        $this->assertSame('3600.00', (string) DB::table('customers')->where('id', $customer)->value('current_debt'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'credit_limit_override', 'entity_id' => $sale]);
    }

    public function test_legacy_fixes_t1_t2_t3_on_settlement(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(48);
        $this->openSession('0');
        [$session, $sale] = $this->servedTab($this->newTable($this->newArea()), $product, $units['bottle'], 2); // 2,400

        $this->assertSame(['Discount cannot be negative.'], $this->errorsOf($this->settle($session, [['cash', '500']], ['discount' => '-500'])));
        $this->assertSame(['Payments (5,000 RWF) are more than the total (2,400 RWF).'], $this->errorsOf($this->settle($session, [['cash', '5000']])));
        $this->settle($session, [['cash', '100']], ['discount' => '200'])->assertOk();
        $this->assertSame(['Payments (2,300 RWF) are more than the total (2,200 RWF).'], $this->errorsOf($this->settle($session, [['cash', '2200']])),
            'Earlier payments count.');

        $this->colleague('cashier', $manager);
        $this->settle($session, [['cash', '100']], ['discount' => '0'])->assertOk()->assertJsonPath('settlement.total', '2200.00');
        $this->assertDatabaseHas('sales', ['id' => $sale, 'discount' => '200.00', 'discount_by' => $manager->id, 'total_amount' => '2200.00']);
    }

    public function test_void_close_transfer_and_merge_with_the_legacy_fixes(): void
    {
        $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(48);
        $this->openSession('0');
        $area = $this->newArea();
        [$t1, $t2, $t3, $t4] = [$this->newTable($area), $this->newTable($area), $this->newTable($area), $this->newTable($area)];

        // T4: no void below the amount paid
        [$s1, $sale1] = $this->servedTab($t1, $product, $units['bottle'], 1);
        $this->addItem($s1, $product, $units['bottle'], 1)->assertCreated();
        $this->api("table-sessions/{$s1}/serve")->assertOk();
        $this->settle($s1, [['cash', '1500']])->assertOk();
        $line = (int) DB::table('sale_items')->where('sale_id', $sale1)->orderBy('id')->value('id');
        $this->assertSame(['A reason of at least 3 characters is required to void a served item.'],
            $this->errorsOf($this->api("table-sessions/{$s1}/void", ['sale_item_id' => $line, 'reason' => 'x'])));
        $this->assertSame(['Voiding this line would make the bill total (1,200 RWF) lower than what was already paid (1,500 RWF).'],
            $this->errorsOf($this->api("table-sessions/{$s1}/void", ['sale_item_id' => $line, 'reason' => 'Spilled'])));

        // T5 + T6: every line voided → the tab can be closed; its bill is cancelled, not deleted
        [$s2, $sale2] = $this->servedTab($t2, $product, $units['bottle'], 1);
        $line2 = (int) DB::table('sale_items')->where('sale_id', $sale2)->value('id');
        $stock = $this->stockOf($product)[0];
        $this->api("table-sessions/{$s2}/void", ['sale_item_id' => $line2, 'reason' => 'Spilled'])->assertOk();
        $this->assertSame($stock + 1, $this->stockOf($product)[0]);
        $this->assertSame(['This bill has no active served items. Void history is kept; open a new round to sell more.'],
            $this->errorsOf($this->settle($s2, [['cash', '1']])));
        $this->addItem($s2, $product, $units['bottle'], 1)->assertCreated();
        $this->api("table-sessions/{$s2}/close")->assertOk()->assertJsonPath('data.status', 'closed');
        $this->assertDatabaseHas('sales', ['id' => $sale2, 'status' => 'cancelled', 'cancel_reason' => 'Closed with every line voided']);
        $this->assertSame(0, DB::table('orders')->where('table_session_id', $s2)->where('state', 'draft')->count());
        $this->assertSame([CloseEmptyTab::NOT_EMPTY], $this->errorsOf($this->api("table-sessions/{$s1}/close")));

        // Transfer, then T7 merge keeps both discounts
        [$s3, $sale3] = $this->servedTab($t3, $product, $units['bottle'], 2);
        $this->settle($s3, [['cash', '100']], ['discount' => '300'])->assertOk();
        $this->assertSame(['Choose a different table.'], $this->errorsOf($this->api("table-sessions/{$s3}/transfer", ['target_table_id' => $t3, 'reason' => 'Move'])));
        $this->api("table-sessions/{$s3}/transfer", ['target_table_id' => $t2, 'reason' => 'Move'])->assertOk();
        $this->assertSame(['available', 'occupied'], [DB::table('bar_tables')->where('id', $t3)->value('status'), DB::table('bar_tables')->where('id', $t2)->value('status')]);
        [$s4, $sale4] = $this->servedTab($t4, $product, $units['bottle'], 1);
        $this->settle($s4, [['cash', '50']], ['discount' => '100'])->assertOk();
        $merged = $this->api("table-sessions/{$s4}/merge", ['source_session_id' => $s3, 'reason' => 'Same group'])->assertOk();
        $this->assertSame(['3600.00', '400.00', '3200.00', '150.00'], [$merged->json('data.sale.subtotal'), $merged->json('data.sale.discount'),
            $merged->json('data.sale.total_amount'), $merged->json('data.sale.amount_paid')]);
        $this->assertDatabaseHas('sales', ['id' => $sale3, 'status' => 'cancelled']);
        $this->assertSame('closed', DB::table('table_sessions')->where('id', $s3)->value('status'));
        $this->assertStringContainsString('discount of 300 RWF carried over',
            (string) DB::table('audit_logs')->where('action', 'table_merge')->where('entity_id', $s4)->value('details'));
        $this->assertSame(['The source table has no open session.'], $this->errorsOf($this->api("table-sessions/{$s4}/merge", ['source_session_id' => $s3, 'reason' => 'Again'])));
    }

    public function test_draft_add_with_a_key_is_idempotent(): void
    {
        $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(10);
        $session = $this->openTab($this->newTable($this->newArea()));
        $key = $this->key();
        $item = $this->addItem($session, $product, $units['bottle'], 2, ['client_id' => $key])->assertCreated()->json('data.draft_items.0.id');
        $this->addItem($session, $product, $units['bottle'], 2, ['client_id' => $key])->assertStatus(409)
            ->assertJsonPath('ref_type', 'order_item')->assertJsonPath('ref_id', $item);
        $this->assertSame(1, DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')->where('o.table_session_id', $session)->count());
        $this->assertSame(['Invalid idempotency key (this action cannot be accepted).'], $this->errorsOf($this->addItem($session, $product, $units['bottle'], 1, ['client_id' => 'bad key'])));
    }
}
