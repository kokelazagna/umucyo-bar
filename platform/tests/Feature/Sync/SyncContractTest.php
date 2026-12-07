<?php

namespace Tests\Feature\Sync;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B10 contract (P-046): the exact bodies public/assets/js/offline.js sends.
 * - envelope {_csrf, actions: [{client_id: crypto.randomUUID(), type, payload, created_at: ISO}]} (:496-500);
 * - pos_sale from enqueuePosSale (:405-468): integers and JSON numbers;
 * - table and expense forms from FormData (:384-389) after mapPayload
 *   (:339-373): every value a string, plus the form's own _csrf / token fields.
 */
class SyncContractTest extends TestCase
{
    use DatabaseTransactions, SyncFixtures;

    private function send(string $type, array $payload): array
    {
        Cache::flush();

        return $this->nextRequest()->spa()->postJson('/api/v1/sync/push', ['_csrf' => 'tok', 'actions' => [[
            'client_id' => sprintf('%08x-%04x-4%03x-a%03x-%012x', random_int(0, 0xFFFFFFFF), random_int(0, 0xFFFF), random_int(0, 0xFFF), random_int(0, 0xFFF), random_int(0, 0xFFFFFFFFFFFF)),
            'type' => $type, 'payload' => $payload, 'created_at' => '2026-12-07T06:15:42.123Z',
        ]]])->assertOk()->json('results.0');
    }

    public function test_the_offline_client_bodies_are_accepted(): void
    {
        [$manager] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(48, '800');
        $this->openSession('20000');
        $tab = $this->openTab($this->newTable($this->newArea()));
        $category = (int) DB::table('expense_categories')->insertGetId(['organization_id' => (int) $manager->organization_id, 'name' => 'Rent '.$this->token(), 'status' => 'active']);
        $form = ['_csrf' => 'tok', 'token' => 'form-token'];

        // POS (enqueuePosSale): numbers, discount and customer_id as numbers
        $result = $this->send('pos_sale', ['items' => [['product_id' => $product, 'unit_id' => $units['bottle'], 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 1400.0, 'reference' => ''], ['method' => 'mobile_money', 'amount' => 1000, 'reference' => 'MP123']],
            'discount' => 0, 'customer_id' => 0]);
        $this->assertSame('accepted', $result['status'], json_encode($result));

        // table forms: strings; the add form's product_unit already split by mapPayload
        $this->assertSame('accepted', $this->send('table_draft_add', $form + ['session_id' => (string) $tab, 'quantity' => '1',
            'product_id' => (string) $product, 'unit_id' => (string) $units['bottle']])['status']);
        $item = (int) DB::table('order_items')->where('organization_id', $manager->organization_id)->orderByDesc('id')->value('id');
        $this->assertSame('Draft item quantity updated.', $this->send('table_draft_update', $form + ['session_id' => (string) $tab, 'item_id' => (string) $item, 'quantity' => '3'])['message']);
        $this->assertSame(3, (int) DB::table('order_items')->where('id', $item)->value('quantity'));
        $this->assertSame('accepted', $this->send('table_draft_add', $form + ['session_id' => (string) $tab, 'quantity' => '1',
            'product_id' => (string) $product, 'unit_id' => (string) $units['bottle']])['status']);
        $second = (int) DB::table('order_items')->where('organization_id', $manager->organization_id)->orderByDesc('id')->value('id');
        // the remove form has no quantity field
        $this->assertSame('Draft item removed.', $this->send('table_draft_update', $form + ['session_id' => (string) $tab, 'item_id' => (string) $second])['message']);
        $this->assertSame(0, DB::table('order_items')->where('id', $second)->count());
        $this->assertSame('accepted', $this->send('table_serve', $form + ['session_id' => (string) $tab])['status']);
        // settle: mapPayload builds a new object (numbers), the stored discount is a manager's
        $result = $this->send('table_settle', ['session_id' => (string) $tab, 'payments' => [['method' => 'cash', 'amount' => 3600, 'reference' => '']],
            'customer_id' => 0, 'discount' => 0]);
        $this->assertSame('accepted', $result['status'], json_encode($result));
        $this->assertSame('closed', DB::table('table_sessions')->where('id', $tab)->value('status'));

        // expense form: strings, the unused "Other" field travels empty
        $result = $this->send('expense_create', ['_csrf' => 'tok', 'category_id' => (string) $category, 'category_other' => '', 'description' => 'Electricity',
            'amount' => '2500', 'payment_method' => 'cash', 'expense_date' => now()->format('Y-m-d')]);
        $this->assertSame(['accepted', 'Expense accepted (2,500 RWF).'], [$result['status'], $result['message']]);
        // "Other / New category": mapPayload sends new_category and drops category_id (Y3)
        $result = $this->send('expense_create', ['_csrf' => 'tok', 'description' => 'Taxi', 'amount' => '1500', 'payment_method' => 'mobile_money',
            'expense_date' => now()->format('Y-m-d'), 'new_category' => 'Transport '.$this->token()]);
        $this->assertSame('accepted', $result['status'], json_encode($result));
        $this->assertSame('2026-12-07 06:15:42', DB::table('sync_log')->where('client_id', $result['client_id'])->value('client_created_at'));
    }
}
