<?php

namespace Tests\Feature\Reports;

use App\Reports\ReportCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B9 role matrix (legacy report_controller.php require_role + per-report roles,
 * dashboard_controller.php; P-038, V5). A refused request runs no report query
 * and writes no audit row.
 */
class ReportsRolesTest extends TestCase
{
    use DatabaseTransactions, ReportsFixtures;

    private const REPORT_TABLES = '/`(sales|sale_items|payments|products|categories|purchases|suppliers|stock_adjustments|stock_movements|cash_sessions|cash_transactions|expenses|expense_categories|customers|customer_debts|debt_payments)`/';

    public function test_every_role_gets_exactly_its_reports_for_show_and_export(): void
    {
        $expected = [
            'owner' => array_keys(ReportCatalog::REPORTS),
            'manager' => array_keys(ReportCatalog::REPORTS),
            'stock_manager' => ['purchases', 'stock_balance', 'low_stock', 'expired', 'damaged', 'supplier_balance'],
            'cashier' => [],
        ];
        foreach ($expected as $role => $allowed) {
            [$user] = $this->actingMember($role);
            foreach (array_keys(ReportCatalog::REPORTS) as $slug) {
                $ok = in_array($slug, $allowed, true);
                $this->report($slug)->assertStatus($ok ? 200 : 403);
                $before = DB::table('audit_logs')->where('user_id', $user->id)->where('action', 'report_export')->count();
                $this->export($slug, ['format' => 'csv'])->assertStatus($ok ? 200 : 403);
                $this->assertSame($before + ($ok ? 1 : 0),
                    DB::table('audit_logs')->where('user_id', $user->id)->where('action', 'report_export')->count(), "{$role} {$slug}");
            }
            $this->nextRequest()->spa()->getJson('/api/v1/reports')->assertStatus($role === 'cashier' ? 403 : 200);
        }
    }

    public function test_a_refused_request_runs_no_report_query_and_writes_no_audit(): void
    {
        foreach ([['cashier', 'daily_sales', []], ['stock_manager', 'gross_profit', []], ['manager', 'nope', []],
            ['manager', 'daily_sales', ['format' => 'pdf']], ['manager', 'daily_sales', []]] as [$role, $slug, $query]) {
            $this->actingMember($role);
            $queries = [];
            DB::listen(function ($q) use (&$queries) {
                $queries[] = $q->sql;
            });
            $audits = DB::table('audit_logs')->where('action', 'report_export')->count();
            $response = $this->export($slug, $query);
            $touched = array_values(array_filter($queries, fn (string $sql) => preg_match(self::REPORT_TABLES, $sql) === 1));
            DB::flushQueryLog();
            $this->app['events']->forget('Illuminate\Database\Events\QueryExecuted');
            $this->assertContains($response->status(), [403, 404, 422], "{$role} {$slug}");
            $this->assertSame([], $touched, "{$role} {$slug}");
            $this->assertSame($audits, DB::table('audit_logs')->where('action', 'report_export')->count());
        }
        $this->export('daily_sales', ['format' => 'pdf'])->assertStatus(422)->assertJsonPath('errors.format.0', 'Choose an export format: xlsx or csv.');
        $this->export('nope', ['format' => 'csv'])->assertNotFound();

        // control: the listener does see the report queries of an allowed export
        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql;
        });
        $this->export('daily_sales', ['format' => 'csv'])->assertOk()->streamedContent();
        $this->app['events']->forget('Illuminate\Database\Events\QueryExecuted');
        $this->assertNotEmpty(array_filter($queries, fn (string $sql) => preg_match(self::REPORT_TABLES, $sql) === 1));
    }

    public function test_dashboard_blocks_follow_the_role(): void
    {
        $expect = [
            'owner' => ['value' => true, 'today' => true, 'chart' => true, 'recent' => true],
            'manager' => ['value' => true, 'today' => true, 'chart' => true, 'recent' => true],
            'stock_manager' => ['value' => true, 'today' => false, 'chart' => false, 'recent' => false],
            'cashier' => ['value' => false, 'today' => false, 'chart' => false, 'recent' => true],
        ];
        foreach ($expect as $role => $see) {
            $this->actingMember($role);
            $queries = [];
            DB::listen(function ($q) use (&$queries) {
                $queries[] = $q->sql;
            });
            $data = $this->nextRequest()->spa()->getJson('/api/v1/dashboard')->assertOk()->json('data');
            $this->app['events']->forget('Illuminate\Database\Events\QueryExecuted');
            $this->assertSame($see['value'], array_key_exists('value', $data['stock']), $role);
            $this->assertSame($see['today'], $data['today'] !== null, $role);
            $this->assertSame($see['chart'], $data['chart'] !== null, $role);
            $this->assertSame($see['recent'], $data['recent_sales'] !== null, $role);
            $this->assertArrayHasKey('products', $data['stock']);
            $this->assertArrayHasKey('count', $data['low_stock']);
            // a block the role may not see is not computed (V5)
            $this->assertSame($see['today'], (bool) array_filter($queries, fn ($sql) => str_contains($sql, '`expenses`')), $role);
            $this->assertSame($see['value'], (bool) array_filter($queries, fn ($sql) => str_contains($sql, 'avg_cost')), $role);
        }
    }

    public function test_guests_and_suspended_members_are_refused(): void
    {
        $this->nextRequest()->spa()->getJson('/api/v1/reports/daily_sales')->assertUnauthorized();
        $this->nextRequest()->spa()->getJson('/api/v1/dashboard')->assertUnauthorized();
        $this->nextRequest()->spa()->get('/api/v1/reports/daily_sales/export?format=csv', ['Accept' => 'application/json'])->assertUnauthorized();

        [$user] = $this->actingMember('manager');
        DB::table('organization_user')->where('user_id', $user->id)->update(['status' => 'suspended']);
        $this->report('daily_sales')->assertForbidden();
        $this->export('daily_sales', ['format' => 'csv'])->assertForbidden();
        $this->assertSame(0, DB::table('audit_logs')->where('user_id', $user->id)->where('action', 'report_export')->count());
    }
}
