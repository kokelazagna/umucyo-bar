<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Money\MoneyFixtures;
use Tests\TestCase;

/**
 * The free-text `q` search added with F6 (2026-12-10, recorded D-099) on three read endpoints:
 * GET audit-logs, GET cash/sessions/{id} (its movements) and GET stock/movements. The search
 * only narrows what the session's organization may already read (CLAUDE.md §7): another
 * organization's rows never match, and an empty or blank `q` changes nothing.
 */
class FreeTextSearchTest extends TestCase
{
    use DatabaseTransactions, MoneyFixtures;

    public function test_audit_log_search_matches_text_action_and_user_of_the_session_organization_only(): void
    {
        [, $orgB] = $this->actingMember('owner');
        $this->nextRequest()->spa()->postJson('/api/v1/auth/logout')->assertNoContent();
        [$owner, $org] = $this->actingMember('owner');
        foreach ([['zzq_price', 'Price changed zzqfind', $owner->id], ['zzq_stock', 'Stock counted', null]] as [$action, $details, $user]) {
            DB::table('audit_logs')->insert(['organization_id' => $org->id, 'user_id' => $user, 'action' => $action, 'details' => $details, 'created_at' => now()]);
        }
        DB::table('audit_logs')->insert(['organization_id' => $orgB->id, 'user_id' => null, 'action' => 'zzq_price', 'details' => 'Other org zzqfind', 'created_at' => now()]);
        DB::table('audit_logs')->insert(['organization_id' => null, 'user_id' => null, 'action' => 'zzq_price', 'details' => 'Platform zzqfind', 'created_at' => now()]);

        $details = fn (string $q) => array_column($this->nextRequest()->spa()->getJson('/api/v1/audit-logs?'.http_build_query(['q' => $q]))
            ->assertOk()->json('data'), 'details');

        $this->assertSame(['Price changed zzqfind'], $details('zzqfind'), 'details text, own organization only');
        $this->assertSame(['Stock counted'], $details('zzq_stock'), 'the action');
        $this->assertContains('Price changed zzqfind', $details($owner->full_name), 'the user who did it');
        $this->assertSame([], $details('zzq-no-such-text'));
        $this->assertSame(
            $this->nextRequest()->spa()->getJson('/api/v1/audit-logs')->json('meta.total'),
            $this->nextRequest()->spa()->getJson('/api/v1/audit-logs?q=%20%20')->json('meta.total'),
            'a blank search is no filter',
        );
    }

    public function test_cash_session_movement_search_stays_inside_the_session_and_its_organization(): void
    {
        $this->actingMember('owner');
        $sessionB = $this->openSession('7000');
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$sessionB}/withdrawals", ['amount' => '100', 'description' => 'B ice zzqfind'])->assertCreated();
        $this->nextRequest()->spa()->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->actingMember('owner');
        $session = $this->openSession('5000');
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$session}/withdrawals", ['amount' => '200', 'description' => 'Ice for the bar zzqfind'])->assertCreated();
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$session}/deposits", ['amount' => '300', 'description' => 'Float top-up'])->assertCreated();

        $rows = fn (string $q) => array_column($this->nextRequest()->spa()->getJson("/api/v1/cash/sessions/{$session}?".http_build_query(['q' => $q]))
            ->assertOk()->json('transactions.data'), 'description');

        $this->assertSame(['Ice for the bar zzqfind'], $rows('zzqfind'));
        $this->assertSame(['Float top-up'], $rows('float'));
        $this->assertSame([], $rows('zzq-no-such-text'));
        $this->assertGreaterThanOrEqual(2, count($rows('')), 'no search lists every movement');
        $this->nextRequest()->spa()->getJson("/api/v1/cash/sessions/{$sessionB}?q=zzqfind")->assertNotFound();
    }

    public function test_stock_movement_search_matches_product_name_and_code_of_the_session_organization_only(): void
    {
        $this->actingMember('owner');
        [$productB, $unitsB] = $this->stockProduct();
        $this->confirm($this->newPurchase($this->newSupplier(), [[$productB, $unitsB['bottle'], 2, '1000']]));
        $nameB = DB::table('products')->where('id', $productB)->value('name');
        $this->nextRequest()->spa()->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->actingMember('owner');
        [$product, $units] = $this->stockProduct();
        $this->confirm($this->newPurchase($this->newSupplier(), [[$product, $units['bottle'], 3, '1000']]));
        [$name, $code] = array_values((array) DB::table('products')->where('id', $product)->first(['name', 'product_code']));

        $products = fn (string $q) => array_unique(array_column($this->nextRequest()->spa()->getJson('/api/v1/stock/movements?'.http_build_query(['q' => $q]))
            ->assertOk()->json('data'), 'product_id'));

        $this->assertSame([$product], array_values($products($name)), 'the product name');
        $this->assertSame([$product], array_values($products($code)), 'the product code');
        $this->assertSame([], $products($nameB), "another organization's product never matches");
        $this->assertSame([], $products('zzq-no-such-text'));
    }
}
