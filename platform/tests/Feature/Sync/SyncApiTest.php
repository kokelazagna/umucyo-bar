<?php

namespace Tests\Feature\Sync;

use App\Actions\Sales\CreateSale;
use App\Actions\Sync\ProcessSyncItem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * B10 contract and transactions (P-046, P-047): the legacy JSON, one
 * transaction per item, the legacy-shaped sync_log row and audit, refusals
 * recorded after the rollback, a rejected key run again (Y2), unexpected
 * errors not consuming the key (X3), status codes, the 50-item limit and the
 * snapshot's JSON number types.
 */
class SyncApiTest extends TestCase
{
    use DatabaseTransactions, SyncFixtures;

    /** @return array{0: int, 1: int, 2: int} [product, bottle unit, organization] with 48 bottles at 1,200 RWF and an open cash session */
    private function shop(): array
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(48, '800');
        $this->openSession('0');

        return [$product, $units['bottle'], (int) $manager->organization_id];
    }

    private function sale(int $product, int $unit, int $qty, float $cash): array
    {
        return ['items' => [['product_id' => $product, 'unit_id' => $unit, 'quantity' => $qty]],
            'payments' => [['method' => 'cash', 'amount' => $cash, 'reference' => '']], 'discount' => 0, 'customer_id' => 0];
    }

    public function test_an_accepted_item_is_recorded_with_its_key_and_audit_and_a_repeat_is_a_duplicate(): void
    {
        [$product, $unit] = $this->shop();
        $key = $this->key();
        $payload = $this->sale($product, $unit, 2, 2400);

        $result = $this->pushResult('pos_sale', $payload, $key);
        $sale = DB::table('sales')->where('id', $result['ref']['ref_id'])->first();
        $this->assertSame('accepted', $result['status']);
        $this->assertSame($key, $result['client_id']);
        $this->assertSame("Sale {$sale->receipt_no} accepted (2,400 RWF)", $result['message']);
        $this->assertSame(['ref_type' => 'sale', 'ref_id' => (int) $sale->id, 'message' => $result['message']], $result['ref']);
        $this->assertSame(46, (int) DB::table('products')->where('id', $product)->value('quantity_in_stock'));

        $row = DB::table('sync_log')->where('client_id', $key)->first();
        $this->assertSame(['pos_sale', 'accepted', $result['message'], 'sale', (int) $sale->id, '2026-12-07 08:00:00'],
            [$row->action_type, $row->status, $row->message, $row->result_ref_type, (int) $row->result_ref_id, $row->client_created_at]);
        $wire = json_decode((string) json_encode($payload), true); // what the JSON body carries (2400.0 travels as 2400)
        $this->assertSame(['client_id' => $key, 'type' => 'pos_sale', 'payload' => $wire, 'created_at' => '2026-12-07T08:00:00.000Z'],
            json_decode($row->payload, true), 'the payload is the queued item (legacy)');
        $this->assertSame("Synced from offline queue (key {$key}): {$result['message']}",
            DB::table('audit_logs')->where('action', 'sync_pos_sale')->where('entity_id', $sale->id)->value('details'));

        $again = $this->pushResult('pos_sale', $payload, $key);
        $this->assertSame(['status' => 'duplicate', 'client_id' => $key, 'message' => 'Already synced earlier (accepted). Nothing was done again.'], $again);
        $this->assertSame(1, DB::table('sales')->where('organization_id', $sale->organization_id)->count());
        $this->assertSame(1, DB::table('sync_log')->where('client_id', $key)->count());
    }

    public function test_a_refused_item_changes_nothing_is_recorded_as_rejected_and_may_run_again(): void
    {
        [$product, $unit, $org] = $this->shop();
        $key = $this->key();

        $refused = $this->pushResult('pos_sale', $this->sale($product, $unit, 1, 5000), $key);
        $this->assertSame(['status' => 'rejected', 'client_id' => $key, 'message' => 'Payments (5,000 RWF) are more than the total (1,200 RWF).'], $refused);
        $this->assertSame(48, (int) DB::table('products')->where('id', $product)->value('quantity_in_stock'));
        $this->assertSame(0, DB::table('sales')->where('organization_id', $org)->count());
        $this->assertSame(0, DB::table('audit_logs')->where('organization_id', $org)->where('action', 'sync_pos_sale')->count());
        $row = DB::table('sync_log')->where('client_id', $key)->first();
        $this->assertSame(['rejected', $refused['message'], null, null], [$row->status, $row->message, $row->result_ref_type, $row->result_ref_id]);

        // Y2: the same key, now with a valid sale (e.g. retried from "needs attention")
        $retried = $this->pushResult('pos_sale', $this->sale($product, $unit, 1, 1200), $key);
        $this->assertSame('accepted', $retried['status']);
        $this->assertSame(1, DB::table('sync_log')->where('client_id', $key)->count());
        $this->assertSame('accepted', DB::table('sync_log')->where('client_id', $key)->value('status'));
        $this->assertSame(47, (int) DB::table('products')->where('id', $product)->value('quantity_in_stock'));

        // a bad key or type is answered but never recorded
        $this->assertSame(ProcessSyncItem::BAD_KEY, $this->pushResult('pos_sale', [], 'short')['message']);
        $this->assertSame(ProcessSyncItem::BAD_TYPE, $this->pushResult('purchase_confirm', [], $bad = $this->key())['message']);
        $this->assertSame(0, DB::table('sync_log')->whereIn('client_id', ['short', $bad])->count());
    }

    public function test_an_unexpected_error_answers_a_generic_rejection_and_keeps_the_key_free(): void
    {
        [$product, $unit] = $this->shop();
        $key = $this->key();
        $this->mock(CreateSale::class, fn ($mock) => $mock->shouldReceive('__invoke')->andThrow(new RuntimeException('SQLSTATE[HY000]: secret detail')));

        $result = $this->pushResult('pos_sale', $this->sale($product, $unit, 1, 1200), $key);
        $this->assertSame(['status' => 'rejected', 'client_id' => $key, 'message' => ProcessSyncItem::FAILED], $result);
        $this->assertSame(0, DB::table('sync_log')->where('client_id', $key)->count(), 'nothing recorded: a retry runs again');

        $this->app->forgetInstance(CreateSale::class);
        $this->assertSame('accepted', $this->pushResult('pos_sale', $this->sale($product, $unit, 1, 1200), $key)['status']);
    }

    public function test_status_codes_and_the_fifty_item_limit(): void
    {
        $this->actingMember('manager');
        $post = fn (string $body) => $this->nextRequest()->call('POST', '/api/v1/sync/push', [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_REFERER' => 'http://localhost/'], $body);

        $post('{not json')->assertStatus(400)->assertExactJson(['ok' => false, 'error' => 'bad_json']);
        $post('{"actions": []}')->assertStatus(422)->assertExactJson(['ok' => false, 'error' => 'no_actions']);
        $post('{"_csrf": "x"}')->assertStatus(422)->assertExactJson(['ok' => false, 'error' => 'no_actions']);

        Cache::flush();
        $actions = array_map(fn ($i) => ['client_id' => "bad$i", 'type' => 'pos_sale', 'payload' => []], range(1, 51));
        $results = $this->nextRequest()->spa()->postJson('/api/v1/sync/push', ['actions' => $actions])->assertOk()->json('results');
        $this->assertCount(50, $results);
        $this->assertSame('bad50', $results[49]['client_id']);

        $this->push('pos_sale', [], $key = $this->key(), ['created_at' => 'yesterday'])->assertOk();
        $this->assertNull(DB::table('sync_log')->where('client_id', $key)->value('client_created_at'));
    }

    public function test_the_snapshot_keeps_the_legacy_shape_and_number_types(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product] = $this->stockedProduct(48, '800');
        $this->newCustomer('100000');
        $this->openSession('5000');

        $response = $this->nextRequest()->spa()->getJson('/api/v1/sync/data')->assertOk();
        $json = $response->json();
        $this->assertSame(['ok', 'csrf', 'user', 'snapshot', 'server_time'], array_keys($json));
        $this->assertSame(['id' => $manager->id, 'name' => $manager->full_name, 'role' => 'manager'], $json['user']);
        $this->assertNotSame('', $json['csrf']);
        $this->assertSame(['products', 'categories', 'customers', 'expense_categories', 'cash_session', 'server_time'], array_keys($json['snapshot']));

        $item = collect($json['snapshot']['products'])->firstWhere('id', $product);
        $this->assertSame(['id', 'code', 'name', 'brand', 'barcode', 'base_unit', 'category', 'stock', 'units'], array_keys($item));
        $this->assertSame(48, $item['stock']);
        $bottle = collect($item['units'])->firstWhere('name', 'bottle');
        $this->assertSame(['id', 'name', 'factor', 'price'], array_keys($bottle));
        $this->assertSame(1, $bottle['factor']);
        $this->assertTrue(is_int($bottle['price']) || is_float($bottle['price']), 'price is a JSON number');
        $this->assertEquals(1200, $bottle['price']);
        $this->assertStringNotContainsString('"price":"', $response->getContent(), 'no money as strings in the snapshot (P-046)');
        $customer = $json['snapshot']['customers'][0];
        $this->assertTrue(is_int($customer['limit']) || is_float($customer['limit']));
        $this->assertEquals(100000, $customer['limit']);
        $this->assertEquals(5000, $json['snapshot']['cash_session']['expected']);
        $this->assertIsInt($json['snapshot']['cash_session']['id']);
    }
}
