<?php

namespace Tests\Feature\Sync;

use App\Actions\Sync\ProcessSyncItem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B10 tenancy: the organization comes only from the session. Another
 * organization's products, tabs, categories and keys are out of reach: the
 * items are refused with the legacy messages, a foreign key reveals nothing
 * and is never run again, and the snapshot holds the session organization only.
 */
class SyncTenancyTest extends TestCase
{
    use DatabaseTransactions, SyncFixtures;

    public function test_another_organizations_data_and_keys_are_out_of_reach(): void
    {
        // organization B: a product, an open tab, an expense category, an accepted and a rejected key
        [$managerB] = $this->actingMember('manager');
        $orgB = (int) $managerB->organization_id;
        [$productB, $unitsB] = $this->stockedProduct(20, '800');
        $this->openSession('50000');
        $tabB = $this->openTab($this->newTable($this->newArea()));
        $categoryB = (int) DB::table('expense_categories')->insertGetId(['organization_id' => $orgB, 'name' => 'B cat '.$this->token(), 'status' => 'active']);
        $acceptedB = $this->key();
        $sale = fn (int $product, int $unit) => ['items' => [['product_id' => $product, 'unit_id' => $unit, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 1200, 'reference' => '']], 'discount' => 0, 'customer_id' => 0];
        $this->assertSame('accepted', $this->pushResult('pos_sale', $sale($productB, $unitsB['bottle']), $acceptedB)['status']);
        $rejectedB = $this->key();
        $this->assertSame('rejected', $this->pushResult('pos_sale', ['items' => []], $rejectedB)['status']);
        $before = [DB::table('sales')->where('organization_id', $orgB)->count(), (int) DB::table('products')->where('id', $productB)->value('quantity_in_stock'),
            DB::table('order_items')->where('organization_id', $orgB)->count(), DB::table('expenses')->where('organization_id', $orgB)->count()];

        // organization A
        $this->actingMember('manager');
        [$productA, $unitsA] = $this->stockedProduct(20, '800');
        $this->openSession('50000');

        $refusals = [
            ['pos_sale', $sale($productB, $unitsB['bottle']), 'Line 1: this product is not available for sale.'],
            ['pos_sale', $sale($productA, $unitsB['bottle']), 'Line 1: invalid unit for this product.'],
            ['table_draft_add', ['session_id' => $tabB, 'product_id' => $productA, 'unit_id' => $unitsA['bottle'], 'quantity' => 1], 'This table session is not open.'],
            ['table_serve', ['session_id' => $tabB], 'This table session is not open.'],
            ['table_settle', ['session_id' => $tabB, 'payments' => [['method' => 'cash', 'amount' => 100, 'reference' => '']], 'customer_id' => 0], 'This table session is not open.'],
            ['expense_create', ['category_id' => $categoryB, 'description' => 'Foreign', 'amount' => 100, 'payment_method' => 'cash',
                'expense_date' => now()->format('Y-m-d')], 'The expense category no longer exists on the server.'],
        ];
        foreach ($refusals as [$type, $payload, $message]) {
            $this->assertSame(['rejected', $message], array_values(array_intersect_key($this->pushResult($type, $payload), ['status' => 1, 'message' => 1])), $type);
        }

        // B's keys: nothing revealed, nothing run, B's rows untouched
        foreach ([$acceptedB, $rejectedB] as $key) {
            $this->assertSame(['status' => 'duplicate', 'client_id' => $key, 'message' => ProcessSyncItem::UNKNOWN],
                $this->pushResult('pos_sale', $sale($productA, $unitsA['bottle']), $key));
        }
        $this->assertSame(['accepted', 'rejected'], [DB::table('sync_log')->where('client_id', $acceptedB)->value('status'),
            DB::table('sync_log')->where('client_id', $rejectedB)->value('status')]);
        $this->assertSame([$orgB, $orgB], DB::table('sync_log')->whereIn('client_id', [$acceptedB, $rejectedB])->pluck('organization_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(20, (int) DB::table('products')->where('id', $productA)->value('quantity_in_stock'), 'A sold nothing with B\'s keys');
        $this->assertSame($before, [DB::table('sales')->where('organization_id', $orgB)->count(), (int) DB::table('products')->where('id', $productB)->value('quantity_in_stock'),
            DB::table('order_items')->where('organization_id', $orgB)->count(), DB::table('expenses')->where('organization_id', $orgB)->count()]);

        // the snapshot holds A only
        $snapshot = $this->snapshot()['snapshot'];
        $this->assertSame([$productA], array_column($snapshot['products'], 'id'));
        $this->assertNotContains($categoryB, array_column($snapshot['expense_categories'], 'id'));
        $this->assertNotSame((int) DB::table('cash_sessions')->where('organization_id', $orgB)->value('id'), $snapshot['cash_session']['id']);
        $this->assertNotNull($managerB);
    }
}
