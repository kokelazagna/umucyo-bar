<?php

namespace Tests\Feature\Reports;

use App\Reports\ReportCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B9 tenant isolation (CLAUDE.md §7): organization B's data never appears in
 * A's reports, exports or dashboard; a request organization_id is ignored;
 * the export audit row carries A's organization.
 */
class ReportsTenancyTest extends TestCase
{
    use DatabaseTransactions, ReportsFixtures;

    public function test_reports_exports_and_dashboard_only_show_the_session_organization(): void
    {
        [, $orgB] = $this->actingMember('manager');
        $this->businessDay();
        $this->creditSale($orgB->id, $this->newCustomer(), '5000', (int) DB::table('users')->where('organization_id', $orgB->id)->value('id'));
        $bFigures = [];
        foreach (array_keys(ReportCatalog::REPORTS) as $slug) {
            $bFigures[$slug] = $this->report($slug)->assertOk()->json('meta.total_rows');
        }
        $this->assertGreaterThan(0, array_sum($bFigures));

        [$userA, $orgA] = $this->actingMember('manager');
        foreach (array_keys(ReportCatalog::REPORTS) as $slug) {
            $response = $this->report($slug, ['organization_id' => $orgB->id])->assertOk();
            if ($slug === 'net_profit') { // fixed lines: every amount is 0 for A
                $this->assertSame(['0.00'], array_values(array_unique(array_column($response->json('rows'), 'amount'))));
            } else {
                $this->assertSame(0, $response->json('meta.total_rows'), $slug);
            }
        }
        $dashboard = $this->nextRequest()->spa()->getJson('/api/v1/dashboard?organization_id='.$orgB->id)->assertOk()->json('data');
        $this->assertSame(['products' => 0, 'units' => 0, 'value' => '0.00'], $dashboard['stock']);
        $this->assertSame(['0.00', 0, '0.00', '0.00'], [$dashboard['today']['sales'], $dashboard['today']['sales_n'], $dashboard['today']['gross'], $dashboard['today']['debts']]);
        $this->assertSame([], $dashboard['recent_sales']);
        $this->assertNull($dashboard['cash_session']);
        $this->assertSame(0, $dashboard['low_stock']['count']);

        $csv = $this->export('daily_sales', ['format' => 'csv', 'organization_id' => $orgB->id])->assertOk()->streamedContent();
        $this->assertStringContainsString("\"Number of sales\",0\n", $csv);
        $audit = DB::table('audit_logs')->where('action', 'report_export')->where('user_id', $userA->id)->sole();
        $this->assertSame((int) $orgA->id, (int) $audit->organization_id);
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'report_export')->where('organization_id', $orgB->id)->count());
    }
}
