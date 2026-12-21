<?php

namespace Tests\Feature\Reports;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\MasterData\MasterDataFixtures;
use Tests\TestCase;

/**
 * B9 parity (P-045): writes the shared fixture of
 * tests/parity/reports_dashboard_snapshot.php in a fresh organization, asks
 * /api/v1 for every report request (all rows: per_page 500) and its CSV export,
 * and the dashboard as the owner, normalizes them the same way and compares
 * with tests/reference/legacy_reports_dashboard_fingerprint.json, written on
 * PHP 8.2 by tests/legacy_reports_dashboard_reference.php with the real legacy
 * report and dashboard functions (after the F1 fix, P-040).
 */
class ReportsDashboardParityTest extends TestCase
{
    use DatabaseTransactions, MasterDataFixtures;

    private const FIXTURE = '/tests/parity/reports_dashboard_snapshot.php';

    private const FINGERPRINT = '/tests/reference/legacy_reports_dashboard_fingerprint.json';

    private static function repo(string $path): string
    {
        return dirname(base_path()).$path;
    }

    protected function setUp(): void
    {
        parent::setUp();
        require_once self::repo(self::FIXTURE);
    }

    public function test_reports_exports_and_dashboard_match_the_legacy_reference(): void
    {
        $fingerprint = json_decode((string) file_get_contents(self::repo(self::FINGERPRINT)), true);
        $this->assertSame(sha1_file(self::repo(self::FIXTURE)), $fingerprint['fixture_sha1'], 'fixture changed: regenerate the legacy reference');
        // The fixed fixture dates are labelled against the day the reference was recorded
        // (reports_dashboard_norm_text), so the constant must not drift away from it.
        $this->assertSame(REPORTS_DASHBOARD_REFERENCE_DAY, substr((string) $fingerprint['generated'], 0, 10),
            'REPORTS_DASHBOARD_REFERENCE_DAY must be the day the legacy reference was recorded');

        [$owner, $organization] = $this->actingMember('owner');
        $org = (int) $organization->id;
        $run = 'r'.substr(bin2hex(random_bytes(4)), 0, 7);
        $today = now()->format('Y-m-d');
        DB::table('users')->where('id', $owner->id)->update(['full_name' => "Owner {$run}"]);
        $roleIds = ['cashier' => $this->role('cashier')->id, 'stock_manager' => $this->role('stock_manager')->id];
        reports_dashboard_fixture(fn (string $table, array $row) => (int) DB::table($table)->insertGetId($row),
            fn (string $sql, array $p) => array_map(fn ($r) => (array) $r, DB::select($sql, $p)), $org, $run, $today, $roleIds);
        $sessionIds = DB::table('cash_sessions')->where('organization_id', $org)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $requests = reports_dashboard_requests();
        $this->assertCount(count($fingerprint['reports']), $requests);
        foreach ($requests as $i => [$slug, $from, $to]) {
            Cache::flush(); // the API rate limit (60/min) is not under test here
            $query = array_filter(['from' => $from, 'to' => $to, 'per_page' => 500], fn ($v) => $v !== null);
            $response = $this->nextRequest()->spa()->getJson('/api/v1/reports/'.$slug.'?'.http_build_query($query))->assertOk();
            $report = $response->json();
            $csv = $this->nextRequest()->spa()->get('/api/v1/reports/'.$slug.'/export?'.http_build_query(['format' => 'csv'] + $query),
                ['Accept' => 'application/json'])->assertOk()->streamedContent();
            [$report, $csv] = $this->withoutCardRow($report, $csv);
            // D-142 deliberate difference: line 2 names the bar itself; the legacy app writes "Umucyo Bar" for every bar.
            $this->assertSame(1, substr_count($csv, $organization->name.' - '), "{$slug}: the bar's name once");
            $csv = str_replace($organization->name.' - ', 'Umucyo Bar - ', $csv);
            $actual = [
                'request' => [$slug, $from, $to],
                'from' => reports_dashboard_norm_text($report['from'], $run, $today),
                'to' => reports_dashboard_norm_text($report['to'], $run, $today),
                'period' => reports_dashboard_norm_text($report['period'], $run, $today),
                'total_rows' => $report['meta']['total_rows'],
                'report' => reports_dashboard_norm_report($slug, $report, $run, $today, $sessionIds),
                'csv' => reports_dashboard_norm_csv($csv, $run, $today, $sessionIds),
            ];
            $this->assertSame($fingerprint['reports'][$i], $actual, "request {$i}: {$slug} ".json_encode([$from, $to]));
        }

        Cache::flush();
        $d = $this->nextRequest()->spa()->getJson('/api/v1/dashboard')->assertOk()->json('data');
        $dashboard = reports_dashboard_norm_dashboard([
            'stock' => $d['stock'],
            'today' => $d['today'],
            'chart' => $d['chart'],
            'recent' => $d['recent_sales'],
            'low' => ['count' => $d['low_stock']['count'], 'items' => $d['low_stock']['items']],
            'categories' => $d['categories'],
            'cash_session' => $d['cash_session'],
        ], $run, $today);
        $this->assertSame($fingerprint['dashboard'], $dashboard);
    }

    /**
     * B13 G5 (D-056) deliberate difference: Laravel's daily-sales summary adds
     * "Collected by card", which the legacy app does not have. The fixture has
     * no card payment, so the row must be 0.00; it is then left out of the
     * comparison with the legacy reference.
     *
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function withoutCardRow(array $report, string $csv): array
    {
        foreach ($report['summary'] ?? [] as $i => $row) {
            if (($row[0] ?? null) === 'Collected by card') {
                $this->assertSame('0.00', $row[1]);
                unset($report['summary'][$i]);
            }
        }
        if (isset($report['summary'])) {
            $report['summary'] = array_values($report['summary']);
        }
        $lines = preg_split('/\r\n|\n/', $csv);
        $kept = array_filter($lines, fn (string $line) => ! str_contains($line, 'Collected by card'));
        $eol = str_contains($csv, "\r\n") ? "\r\n" : "\n";

        return [$report, implode($eol, $kept)];
    }
}
