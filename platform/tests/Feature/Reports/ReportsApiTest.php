<?php

namespace Tests\Feature\Reports;

use App\Models\CashSession;
use App\Reports\ReportCatalog;
use App\Services\CashLedger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B9 reports (P-037…P-042): the legacy report shape, exact figures for one
 * business day, voided lines left out (F1), paging over full totals, dates,
 * ties, the catalog, and CashLedger::summaries().
 */
class ReportsApiTest extends TestCase
{
    use DatabaseTransactions, ReportsFixtures;

    public function test_one_business_day_gives_exact_figures_with_voided_lines_left_out(): void
    {
        $this->actingMember('manager');
        $day = $this->businessDay();
        $today = now()->format('Y-m-d');

        $products = $this->report('product_sales', ['from' => $today, 'to' => $today])->assertOk()
            ->assertJsonPath('slug', 'product_sales')->assertJsonPath('kind', 'range')->assertJsonPath('period', $today)
            ->assertJsonPath('meta.total_rows', 1);
        $this->assertSame([4, '4800.00', '3200.00', '1600.00', 33.3],
            [$products->json('rows.0.qty'), $products->json('rows.0.revenue'), $products->json('rows.0.cost'), $products->json('rows.0.profit'), $products->json('rows.0.margin')]);
        $this->assertSame('TOTAL', $products->json('totals.code'));

        $gross = $this->report('gross_profit', ['from' => $today, 'to' => $today])->assertOk();
        $this->assertSame(['date' => $today, 'sales' => 2, 'revenue' => '4800.00', 'cogs' => '3200.00', 'gp' => '1600.00', 'margin' => 33.3],
            $gross->json('rows.0'));
        $net = $this->report('net_profit', ['from' => $today, 'to' => $today])->assertOk();
        $this->assertSame(['1600.00', '3000.00', '-1400.00', -29.2], array_values($this->summaryOf($net)));
        $this->assertSame([true, true, true], array_map(fn ($i) => $net->json("rows.{$i}._bold") ?? false, [2, 4, 5]));
        $this->assertStringContainsString('was 800 RWF at cost', $net->json('notes.1'));

        $daily = $this->report('daily_sales')->assertOk()->assertJsonPath('meta.total_rows', 2);
        $this->assertSame(['Number of sales' => 2, 'Sales revenue' => '4800.00', 'Collected in cash' => '4800.00',
            'Collected by Mobile Money' => '0.00', 'Collected by bank' => '0.00', 'Collected by card' => '0.00', 'Sold on credit (not cash received)' => '0.00'], $this->summaryOf($daily));

        $damaged = $this->report('damaged')->assertOk();
        $this->assertSame([1, '800.00', 'damaged'], [$damaged->json('rows.0.qty'), $damaged->json('rows.0.value'), $damaged->json('rows.0.type')]);

        $cash = $this->report('cash_reconciliation')->assertOk();
        $this->assertSame(['#'.$day['session'], '10000.00', '4800.00', '3000.00', '11800.00', '', '', 'open'],
            [$cash->json('rows.0.session'), $cash->json('rows.0.opening'), $cash->json('rows.0.sales'), $cash->json('rows.0.expenses'),
                $cash->json('rows.0.expected'), $cash->json('rows.0.counted'), $cash->json('rows.0.variance'), $cash->json('rows.0.status')]);

        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$day['session']}/close", ['counted' => '11700', 'notes' => 'Short'])->assertOk();
        $closed = $this->report('cash_reconciliation')->assertOk();
        $this->assertSame(['11800.00', '11700.00', '-100.00'], [$closed->json('rows.0.expected'), $closed->json('rows.0.counted'), $closed->json('rows.0.variance')]);
        $this->assertSame('-100.00', $this->summaryOf($closed)['Total variance (closed sessions)']);
        $this->assertSame((string) DB::table('cash_sessions')->where('id', $day['session'])->value('expected_closing'), $closed->json('rows.0.expected'));
    }

    public function test_pages_keep_the_totals_of_all_rows(): void
    {
        $this->actingMember('manager');
        $this->openSession('0');
        [$product, $units] = $this->stockedProduct(48, '800');
        for ($i = 1; $i <= 5; $i++) {
            $this->checkout($this->checkoutPayload([[$product, $units['bottle'], $i]], [['cash', (string) (1200 * $i)]]))->assertCreated();
        }
        $all = $this->report('daily_sales', ['per_page' => 500])->assertOk()->assertJsonPath('meta.total_rows', 5);
        $receipts = array_column($all->json('rows'), 'receipt');
        $pages = [];
        foreach ([1, 2, 3, 4] as $page) {
            $response = $this->report('daily_sales', ['per_page' => 2, 'page' => $page])->assertOk()
                ->assertJsonPath('meta.page', $page)->assertJsonPath('meta.per_page', 2)->assertJsonPath('meta.total_rows', 5)
                ->assertJsonPath('totals.total', '18000.00');
            $this->assertSame($all->json('summary'), $response->json('summary'));
            $pages = [...$pages, ...array_column($response->json('rows'), 'receipt')];
        }
        $this->assertSame($receipts, $pages);
        $this->report('daily_sales')->assertJsonPath('meta.per_page', 12);
        $this->report('daily_sales', ['per_page' => 9999])->assertJsonPath('meta.per_page', 500);
        $this->report('daily_sales', ['page' => 0])->assertJsonPath('meta.page', 1);
    }

    public function test_dates_fall_back_and_swap_like_legacy(): void
    {
        $this->actingMember('manager');
        $today = now()->format('Y-m-d');
        $this->report('daily_sales', ['from' => '2026-02-30', 'to' => 'x'])->assertJsonPath('from', $today)->assertJsonPath('to', $today);
        $this->report('gross_profit', ['from' => '2026-03-10', 'to' => '2026-03-01'])
            ->assertJsonPath('from', '2026-03-01')->assertJsonPath('to', '2026-03-10')->assertJsonPath('period', '2026-03-01 to 2026-03-10');
        $this->report('gross_profit')->assertJsonPath('from', now()->format('Y-m-01'));
        $this->report('weekly_sales')->assertJsonPath('from', now()->subDays(55)->format('Y-m-d'));
        $this->report('monthly_sales')->assertJsonPath('from', now()->format('Y-01-01'));
        $this->report('stock_balance', ['from' => '2020-01-01'])->assertJsonPath('kind', 'snapshot')->assertJsonPath('period', 'as of '.$today);
        $this->report('nope')->assertNotFound()->assertJsonPath('message', 'Report not found.');
    }

    public function test_tied_rows_come_back_in_id_order_on_every_page(): void
    {
        $this->actingMember('manager');
        $category = $this->newCategory();
        $ids = [];
        foreach ([1, 2, 3, 4, 5] as $i) {
            $ids[] = $this->newProduct($category, ['name' => 'Same name', 'min_stock' => '5'])['id'];
        }
        $codes = DB::table('products')->whereIn('id', $ids)->orderBy('id')->pluck('product_code')->all();
        foreach (['stock_balance', 'low_stock'] as $slug) {
            $seen = [];
            foreach ([1, 2, 3] as $page) {
                $seen = [...$seen, ...array_column($this->report($slug, ['per_page' => 2, 'page' => $page])->assertOk()->json('rows'), 'code')];
            }
            $this->assertSame($codes, $seen, $slug);
        }
    }

    public function test_the_catalog_lists_the_reports_of_the_role(): void
    {
        $this->actingMember('manager');
        $groups = $this->nextRequest()->spa()->getJson('/api/v1/reports')->assertOk()->json('data');
        $this->assertSame(['Sales', 'Purchases and stock', 'Money'], array_column($groups, 'group'));
        $this->assertCount(15, array_merge(...array_column($groups, 'reports')));

        $this->actingMember('stock_manager');
        $slugs = array_column(array_merge(...array_column($this->nextRequest()->spa()->getJson('/api/v1/reports')->assertOk()->json('data'), 'reports')), 'slug');
        $this->assertSame(['purchases', 'stock_balance', 'low_stock', 'expired', 'damaged', 'supplier_balance'], $slugs);
        $this->assertSame(15, count(ReportCatalog::REPORTS));
    }

    public function test_cash_ledger_summaries_equal_summary_with_one_query(): void
    {
        $this->actingMember('manager');
        $first = $this->businessDay()['session'];
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$first}/close", ['counted' => '11800'])->assertOk();
        $second = $this->openSession('500');
        $this->nextRequest()->spa()->postJson("/api/v1/cash/sessions/{$second}/deposits", ['amount' => '250'])->assertCreated();

        $sessions = CashSession::query()->withoutGlobalScopes()->whereIn('id', [$first, $second])->orderBy('id')->get();
        $ledger = new CashLedger;
        DB::enableQueryLog();
        $batch = $ledger->summaries($sessions);
        $this->assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();
        foreach ($sessions as $session) {
            $this->assertEquals($ledger->summary($session), $batch[$session->id]);
        }
        $this->assertSame(['11800.00', '750.00'], [$batch[$first]->expected, $batch[$second]->expected]);
        $this->assertSame([], $ledger->summaries([]));
    }
}
