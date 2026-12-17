<?php

namespace Tests\Feature\Sync;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * F7a (D-132): what the new app's offline client needs from the server: a batch made by somebody else or
 * in another bar is refused as a whole, a sale shows when it was made offline, an online key whose answer
 * was lost never sells twice through the queue, and the kept pages hold nothing personal.
 */
class OfflineClientTest extends TestCase
{
    use DatabaseTransactions, SyncFixtures;

    /** @return array{0: object, 1: array<string, mixed>} [the signed-in cashier, a 2-bottle cash sale] */
    private function shop(): array
    {
        [, $organization] = $this->actingMember('manager');
        [$product, $units] = $this->stockedProduct(48, '800');
        [$cashier] = $this->actingMember('cashier', $organization);
        $this->openSession('0');

        return [$cashier, ['items' => [['product_id' => $product, 'unit_id' => $units['bottle'], 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 2400, 'reference' => '']], 'discount' => 0, 'customer_id' => 0]];
    }

    private function pushAs(int $user, int $organization, string $key, array $payload): TestResponse
    {
        return $this->nextRequest()->spa()->postJson('/api/v1/sync/push', ['user_id' => $user, 'organization_id' => $organization,
            'actions' => [['client_id' => $key, 'type' => 'pos_sale', 'payload' => $payload, 'created_at' => '2026-12-16T23:50:00']]]);
    }

    public function test_a_batch_of_another_person_or_bar_is_refused_and_keeps_its_key(): void
    {
        [$cashier, $sale] = $this->shop();
        $org = (int) $cashier->organization_id;
        $key = $this->key();

        foreach ([[$cashier->id + 1, $org], [$cashier->id, $org + 1], [(string) $cashier->id, $org]] as [$user, $bar]) {
            $this->nextRequest()->spa()->postJson('/api/v1/sync/push', ['user_id' => $user, 'organization_id' => $bar,
                'actions' => [['client_id' => $key, 'type' => 'pos_sale', 'payload' => $sale]]])
                ->assertStatus(409)->assertExactJson(['ok' => false, 'error' => 'other_identity']);
        }
        $this->assertSame(0, DB::table('sync_log')->where('client_id', $key)->count(), 'the key is still free');
        $this->assertSame(0, DB::table('sales')->where('organization_id', $org)->count());

        $this->pushAs($cashier->id, $org, $key, $sale)->assertOk()->assertJsonPath('results.0.status', 'accepted');
        $this->assertSame(1, DB::table('sales')->where('organization_id', $org)->where('sold_by', $cashier->id)->count());
    }

    public function test_a_synced_sale_shows_when_it_was_made_and_an_online_sale_does_not(): void
    {
        [$cashier, $sale] = $this->shop();
        $id = $this->pushAs($cashier->id, (int) $cashier->organization_id, $this->key(), $sale)->assertOk()->json('results.0.ref.ref_id');

        $data = $this->nextRequest()->spa()->getJson("/api/v1/sales/{$id}")->assertOk()->json('data');
        $this->assertSame('2026-12-16 23:50:00', $data['made_offline_at']);
        $this->assertNotSame('2026-12-16', substr($data['sale_date'], 0, 10), 'Q2: it counts when it was sent');

        $online = $this->nextRequest()->spa()->postJson('/api/v1/sales', ['client_id' => $this->key()] + $sale)->assertCreated()->json('data');
        $this->assertNull($online['made_offline_at']);
    }

    public function test_a_lost_online_answer_followed_by_the_queue_sells_once(): void
    {
        [$cashier, $sale] = $this->shop();
        $org = (int) $cashier->organization_id;
        $key = $this->key();
        $this->nextRequest()->spa()->postJson('/api/v1/sales', ['client_id' => $key] + $sale)->assertCreated();

        $result = $this->pushAs($cashier->id, $org, $key, $sale)->assertOk()->json('results.0');
        $this->assertSame('duplicate', $result['status']);
        $this->assertStringContainsString('(accepted)', $result['message'], 'the client removes the item only on this text');
        $this->assertSame(1, DB::table('sales')->where('organization_id', $org)->count());
    }

    public function test_the_offline_page_and_the_shell(): void
    {
        $this->get('/offline')->assertOk()->assertSee('data-ub-offline-page', false)->assertDontSee('data-user=', false);

        [$cashier] = $this->actingMember('cashier');
        $this->get('/pos')->assertOk()->assertSee('rel="manifest"', false)->assertSee('data-user="'.$cashier->id.'"', false)
            ->assertSee('data-can-discard="0"', false)->assertSee('data-ub-offline-ready', false);
        $this->get('/offline')->assertOk()->assertDontSee($cashier->full_name)->assertDontSee('data-user=', false);

        $this->actingMember('manager');
        $this->get('/pos')->assertOk()->assertSee('data-can-discard="1"', false);
        $this->assertFileExists(public_path('manifest.webmanifest'));
    }
}
