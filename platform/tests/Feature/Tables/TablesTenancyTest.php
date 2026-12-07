<?php

namespace Tests\Feature\Tables;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B8 cross-tenant isolation: another organization's tab, draft line, area and
 * table in the URL are a 404 (before validation); its tables, products,
 * units, customers, waiters, sale lines and sessions in the body get the
 * legacy 422 messages and nothing is written; an organization_id in the body
 * is ignored; another organization's settle key answers 409 and reveals
 * nothing (P-033); the lists only show the own floor.
 */
class TablesTenancyTest extends TestCase
{
    use DatabaseTransactions, TablesFixtures;

    public function test_another_organizations_floor_is_out_of_reach(): void
    {
        // Organization B: a served tab with a draft line and a settled payment.
        [$managerB] = $this->actingMember('manager');
        [$productB, $unitsB] = $this->stockedProduct(10);
        $this->openSession('0');
        $customerB = $this->newCustomer('50000');
        $areaB = $this->newArea();
        $tableB = $this->newTable($areaB);
        [$sessionB, $saleB] = $this->servedTab($tableB, $productB, $unitsB['bottle'], 2);
        $draftB = $this->addItem($sessionB, $productB, $unitsB['bottle'], 1)->assertCreated()->json('data.draft_items.0.id');
        $keyB = $this->key();
        $this->settle($sessionB, [['cash', '100']], ['client_id' => $keyB])->assertOk();
        $lineB = (int) DB::table('sale_items')->where('sale_id', $saleB)->value('id');

        // Organization A.
        [$managerA] = $this->actingMember('manager');
        [$productA, $unitsA] = $this->stockedProduct(10);
        $this->openSession('0');
        $areaA = $this->newArea();
        $tableA = $this->newTable($areaA);
        [$sessionA] = $this->servedTab($tableA, $productA, $unitsA['bottle'], 1);
        $spareA = $this->newTable($areaA);
        $before = $this->rowCounts();

        foreach (['', '/serve', '/settle', '/close', '/void', '/transfer', '/merge', '/items'] as $suffix) {
            $response = $suffix === '' ? $this->nextRequest()->spa()->getJson("/api/v1/table-sessions/{$sessionB}")
                : $this->api("table-sessions/{$sessionB}{$suffix}", ['reason' => '']);
            $this->assertSame(404, $response->status(), "foreign session {$suffix}");
        }
        $this->nextRequest()->spa()->putJson("/api/v1/table-sessions/{$sessionA}/items/{$draftB}", ['quantity' => 5])->assertNotFound();
        $this->nextRequest()->spa()->deleteJson("/api/v1/table-sessions/{$sessionA}/items/{$draftB}")->assertNotFound();
        $this->nextRequest()->spa()->putJson("/api/v1/areas/{$areaB}", ['name' => 'Stolen'])->assertNotFound();
        $this->nextRequest()->spa()->putJson("/api/v1/tables/{$tableB}", ['code' => 'X1', 'area_id' => $areaA, 'capacity' => 4])->assertNotFound();

        $this->assertSame(['Table not found or not active.'], $this->errorsOf($this->api('table-sessions', ['table_id' => $tableB])));
        $this->assertSame(['Choose an active waiter.'], $this->errorsOf($this->api('table-sessions', ['table_id' => $spareA, 'waiter_id' => $managerB->id])));
        $this->assertSame(['This product is not available.'], $this->errorsOf($this->addItem($sessionA, $productB, $unitsB['bottle'], 1)));
        $this->assertSame(['Invalid unit for this product.'], $this->errorsOf($this->addItem($sessionA, $productA, $unitsB['bottle'], 1)));
        $this->assertSame(['Choose a service area for the table.'], $this->errorsOf($this->api('tables', ['code' => 'Z'.$this->token(), 'area_id' => $areaB, 'capacity' => 4])));
        $this->assertSame(['This line is not an active served item.'], $this->errorsOf($this->api("table-sessions/{$sessionA}/void", ['sale_item_id' => $lineB, 'reason' => 'Steal'])));
        $this->assertSame(['Target table not found or not active.'], $this->errorsOf($this->api("table-sessions/{$sessionA}/transfer", ['target_table_id' => $tableB, 'reason' => 'Steal'])));
        $this->assertSame(['The source table has no open session.'], $this->errorsOf($this->api("table-sessions/{$sessionA}/merge", ['source_session_id' => $sessionB, 'reason' => 'Steal'])));
        $this->assertSame(['The selected customer is not active.'], $this->errorsOf($this->settle($sessionA, [], ['customer_id' => (string) $customerB])));
        $this->settle($sessionA, [['cash', '100']], ['client_id' => $keyB])->assertStatus(409)
            ->assertExactJson(['message' => 'That form was already submitted. Reload the page and check the latest state.']);
        $this->assertSame($before, $this->rowCounts(), 'Nothing written by the refused requests.');

        $this->assertNotContains($sessionB, array_column($this->nextRequest()->spa()->getJson('/api/v1/table-sessions')->json('data'), 'session_id'));
        $this->assertNotContains($tableB, array_column($this->nextRequest()->spa()->getJson('/api/v1/tables')->json('data'), 'id'));
        $this->assertNotContains($areaB, array_column($this->nextRequest()->spa()->getJson('/api/v1/areas')->json('data'), 'id'));
        $this->assertNotContains($managerB->id, array_column($this->nextRequest()->spa()->getJson('/api/v1/tables')->json('staff'), 'id'));

        $own = $this->api('table-sessions', ['table_id' => $this->newTable($areaA), 'organization_id' => $managerB->organization_id])->assertCreated()->json('data.id');
        $this->assertSame((int) $managerA->organization_id, (int) DB::table('table_sessions')->where('id', $own)->value('organization_id'));
        $this->assertSame(['open', 'occupied', 8], [DB::table('table_sessions')->where('id', $sessionB)->value('status'),
            DB::table('bar_tables')->where('id', $tableB)->value('status'), (int) DB::table('products')->where('id', $productB)->value('quantity_in_stock')]);
    }

    /** @return array<string, int> */
    private function rowCounts(): array
    {
        return collect(['table_sessions', 'orders', 'order_items', 'sales', 'sale_items', 'payments', 'stock_movements', 'cash_transactions',
            'customer_debts', 'sync_log', 'audit_logs', 'bar_areas', 'bar_tables'])
            ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    }
}
