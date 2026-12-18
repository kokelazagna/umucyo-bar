<?php

namespace Tests\Feature\Sync;

use App\Actions\Sync\ProcessSyncItem;
use App\Actions\Tables\PlaceTableOrder;
use App\Support\Tables\WaiterTables;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * F7b (D-132): the sync type `table_order`, one whole round made offline. Accepted, refused and repeated;
 * every role; a waiter on a table that is not theirs; another bar; never on the bill of other guests;
 * a round that was being taken when the connection went is neither lost nor billed twice.
 */
class OfflineTableOrderTest extends TestCase
{
    use DatabaseTransactions, SyncFixtures;

    private object $manager;

    private int $product;

    private int $bottle;

    private int $table;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->manager] = $this->actingMember('manager');
        [$this->product, $units] = $this->stockedProduct(48, '800');
        $this->bottle = (int) $units['bottle'];
        $this->table = $this->newTable($this->newArea());
    }

    private function order(int $quantity = 2, array $extra = []): array
    {
        return ['table_id' => $this->table, 'items' => [['product_id' => $this->product, 'unit_id' => $this->bottle, 'quantity' => $quantity]], ...$extra];
    }

    private function stock(): int
    {
        return (int) DB::table('products')->where('id', $this->product)->value('quantity_in_stock');
    }

    private function openTabs(): int
    {
        return DB::table('table_sessions')->where('table_id', $this->table)->where('status', 'open')->count();
    }

    private function refused(array $payload, string $message): void
    {
        $stock = $this->stock();
        $result = $this->pushResult('table_order', $payload);
        $this->assertSame(['rejected', $message], [$result['status'], $result['message']]);
        $this->assertSame($stock, $this->stock(), 'nothing moved');
    }

    public function test_an_order_opens_the_tab_once_and_a_repeat_changes_nothing(): void
    {
        $key = $this->key();
        $first = $this->pushResult('table_order', $this->order(), $key);
        $this->assertSame('accepted', $first['status'], $first['message']);
        $this->assertSame([46, 1], [$this->stock(), $this->openTabs()]);
        $this->assertSame('2400.00', DB::table('sales')->where('id', $first['ref']['ref_id'])->value('total_amount'));

        $again = $this->pushResult('table_order', $this->order(), $key);
        $this->assertSame('duplicate', $again['status']);
        $this->assertStringContainsString('(accepted)', $again['message']);
        $this->assertSame([46, 1], [$this->stock(), $this->openTabs()]);

        // A second order of the same table goes on the same bill.
        $second = $this->pushResult('table_order', $this->order(1));
        $this->assertSame($first['ref']['ref_id'], $second['ref']['ref_id']);
        $this->assertSame([45, 1], [$this->stock(), $this->openTabs()]);
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'sync_table_order')->where('entity_id', $first['ref']['ref_id'])->count());
    }

    public function test_a_lost_online_answer_followed_by_the_queue_serves_once(): void
    {
        $key = $this->key();
        $this->api('tables/orders', ['client_id' => $key] + $this->order())->assertCreated();
        $result = $this->pushResult('table_order', $this->order(), $key);
        $this->assertSame('duplicate', $result['status']);
        $this->assertStringContainsString('(accepted)', $result['message']);
        $this->assertSame(46, $this->stock());
    }

    public function test_refusals_keep_nothing_and_the_same_key_may_run_again(): void
    {
        $this->refused(['items' => []] + $this->order(), 'An order needs 1 to 50 products.');
        $this->refused(['table_id' => 0] + $this->order(), 'Table not found or not active.');
        $key = $this->key();
        $short = $this->pushResult('table_order', $this->order(100), $key);
        $this->assertSame('rejected', $short['status']);
        $this->assertStringContainsString('Not enough stock', $short['message']);
        $this->assertSame([48, 0], [$this->stock(), $this->openTabs()], 'no empty tab is left');
        $this->assertSame('accepted', $this->pushResult('table_order', $this->order(1), $key)['status']);
    }

    public function test_each_role(): void
    {
        foreach (['owner' => 'accepted', 'manager' => 'accepted', 'cashier' => 'accepted', 'stock_manager' => 'rejected'] as $role => $status) {
            $this->loginAs($this->colleague($role, $this->manager));
            $result = $this->pushResult('table_order', $this->order(1));
            $this->assertSame($status, $result['status'], "{$role}: {$result['message']}");
        }
        $this->assertSame(ProcessSyncItem::NO_PERMISSION, $result['message']);
    }

    public function test_a_waiter_orders_only_for_their_tables(): void
    {
        $waiter = $this->colleague('waiter', $this->manager);
        $this->loginAs($waiter);
        $this->refused($this->order(), WaiterTables::NOT_YOURS);

        $this->giveWaiter($waiter, null, $this->table);
        $this->assertSame('accepted', $this->pushResult('table_order', $this->order())['status']);
        $tab = DB::table('table_sessions')->where('table_id', $this->table)->first();
        $this->assertSame($waiter->id, (int) $tab->assigned_waiter_id, 'the tab is theirs');

        // Taken off the table meanwhile: the open tab stays theirs, as online.
        DB::table('waiter_assignments')->where('user_id', $waiter->id)->delete();
        $this->assertSame('accepted', $this->pushResult('table_order', $this->order(1, ['session_id' => (int) $tab->id]))['status']);

        $other = $this->colleague('waiter', $this->manager);
        $this->loginAs($other);
        $this->refused($this->order(1, ['session_id' => (int) $tab->id]), WaiterTables::NOT_YOURS);
    }

    public function test_another_bar_reaches_neither_the_table_nor_the_tab_nor_the_product(): void
    {
        [$tab] = $this->servedTab($this->table, $this->product, $this->bottle, 1);
        $this->actingMember('manager');
        $this->refused($this->order(), 'Table not found or not active.');
        $this->refused($this->order(1, ['session_id' => $tab]), PlaceTableOrder::CLOSED);
        $mine = $this->newTable($this->newArea());
        $this->refused(['table_id' => $mine] + $this->order(), 'This product is not available.');
        $this->assertSame(1, DB::table('orders')->where('table_session_id', $tab)->count());
    }

    public function test_an_order_never_lands_on_the_bill_of_other_guests(): void
    {
        [$tab] = $this->servedTab($this->table, $this->product, $this->bottle, 1);
        // A tab paid offline whose payment did not go through: new guests do not join it.
        $this->refused($this->order(1, ['not_session_id' => $tab]), sprintf(PlaceTableOrder::EARLIER, DB::table('bar_tables')->where('id', $this->table)->value('code')));

        // Moved by the manager: the order follows its tab.
        $free = $this->newTable($this->newArea());
        $this->api("table-sessions/{$tab}/transfer", ['target_table_id' => $free, 'reason' => 'Moved inside'])->assertOk();
        $this->assertSame('accepted', $this->pushResult('table_order', $this->order(1, ['session_id' => $tab]))['status']);
        $this->assertSame(0, $this->openTabs());

        // Paid and closed, and new guests sat down: refused.
        $this->settle($tab, [['mobile_money', '2400', 'MM-1']])->assertOk();
        $this->servedTab($free, $this->product, $this->bottle, 1);
        $this->refused($this->order(1, ['session_id' => $tab]), PlaceTableOrder::CLOSED);
    }

    public function test_a_round_being_taken_when_the_connection_went_is_sent_once(): void
    {
        $tab = $this->openTab($this->table);
        $known = (int) $this->addItem($tab, $this->product, $this->bottle, 2)->json('data.draft_items.0.id');
        $code = DB::table('bar_tables')->where('id', $this->table)->value('code');
        $this->refused($this->order(3, ['session_id' => $tab]), sprintf(PlaceTableOrder::BUSY, $code));

        // An add whose answer was lost: the device knows its key, not its line.
        $lost = $this->key();
        $this->addItem($tab, $this->product, $this->bottle, 1, ['client_id' => $lost])->assertCreated();
        $this->refused($this->order(3, ['session_id' => $tab, 'draft' => ['items' => [$known], 'keys' => []]]), sprintf(PlaceTableOrder::BUSY, $code));
        $this->assertSame(2, DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')->where('o.table_session_id', $tab)->count());

        $round = $this->order(3, ['session_id' => $tab, 'draft' => ['items' => [$known], 'keys' => [$lost]]]);
        $this->assertSame('accepted', $this->pushResult('table_order', $round)['status']);
        $this->assertSame(45, $this->stock(), 'three bottles, not six');
        $this->assertSame(0, DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')->where('o.table_session_id', $tab)->where('i.state', 'draft')->count());
    }

    public function test_a_round_already_served_online_is_not_billed_again(): void
    {
        $tab = $this->openTab($this->table);
        $known = (int) $this->addItem($tab, $this->product, $this->bottle, 2)->json('data.draft_items.0.id');
        $this->api("table-sessions/{$tab}/serve")->assertOk(); // the answer never reached the device
        $sale = (int) DB::table('sales')->where('table_session_id', $tab)->value('id');
        $round = ['session_id' => $tab, 'draft' => ['items' => [$known], 'keys' => []]];
        $same = $this->pushResult('table_order', $this->order(2, $round));
        $this->assertSame(['accepted', $sale], [$same['status'], $same['ref']['ref_id']], 'the same round: recognised');
        $this->assertSame([46, 1], [$this->stock(), DB::table('sale_items')->where('sale_id', $sale)->count()], 'and not billed again');
        $this->refused($this->order(3, $round),
            sprintf(PlaceTableOrder::SENT, DB::table('bar_tables')->where('id', $this->table)->value('code')));
    }

    public function test_the_tab_payment_keeps_the_stored_discount_and_shows_when_it_was_made(): void
    {
        [$tab, $sale] = $this->servedTab($this->table, $this->product, $this->bottle, 2);
        $this->settle($tab, [['mobile_money', '1000', 'MM-1']], ['discount' => '400'])->assertOk();
        $result = $this->pushResult('table_settle', ['session_id' => $tab, 'discount' => null, 'customer_id' => 0,
            'payments' => [['method' => 'mobile_money', 'amount' => 1000, 'reference' => 'MM-2']]]);
        $this->assertSame('accepted', $result['status'], $result['message']);
        $row = DB::table('sales')->where('id', $sale)->first();
        $this->assertSame(['400.00', '2000.00', 'completed'], [$row->discount, $row->total_amount, $row->status]);
        $this->assertNotNull($this->nextRequest()->spa()->getJson("/api/v1/sales/{$sale}")->assertOk()->json('data.made_offline_at'));
    }

    public function test_the_kept_tab_page_holds_no_tab_and_needs_the_ability(): void
    {
        $this->nextRequest()->get('/tables/tabs')->assertOk()->assertSee('data-ub-tab=""', false);
        $this->loginAs($this->colleague('stock_manager', $this->manager));
        $this->nextRequest()->get('/tables/tabs')->assertForbidden();
    }
}
