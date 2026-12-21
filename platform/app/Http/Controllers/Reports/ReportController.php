<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Catalog\PerPage;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Reports\Export\CsvWriter;
use App\Reports\Export\ReportMatrix;
use App\Reports\Export\XlsxWriter;
use App\Reports\ReportCatalog;
use App\Reports\ReportPeriod;
use App\Reports\ReportRunner;
use App\Services\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The 15 reports (legacy report_controller.php, B9 P-037…P-039). Order of
 * checks (P-038), nothing is queried before step 4 passes:
 *   1 session, membership, organization (route middleware `auth:sanctum`, `tenant`)
 *   2 one of the report abilities (legacy require_role(['manager', 'stock_manager']))
 *   3 known slug (404)
 *   4 the report's own ability (403)
 *   5 export format (422)
 *   6 period (legacy fallback and swap, never an error)
 *   7 export: the `report_export` audit row (organization from the TenantContext)
 *   8 the report is built.
 */
class ReportController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorizeReports();
        $groups = [];
        foreach (ReportCatalog::REPORTS as $slug => $info) {
            if (Gate::allows($info['ability'])) {
                $groups[$info['group']][] = ['slug' => $slug, 'title' => $info['title'], 'kind' => $info['kind'], 'desc' => $info['desc']];
            }
        }

        return response()->json(['data' => array_map(fn (string $group, array $reports) => ['group' => $group, 'reports' => $reports],
            array_keys($groups), $groups)]);
    }

    public function show(Request $request, string $slug, ReportRunner $runner): JsonResponse
    {
        $info = $this->authorizeReport($slug);
        $period = ReportPeriod::resolve($info['kind'], $info['default'], $request->query('from'), $request->query('to'));
        $builder = ReportCatalog::make($slug, $period, TenantContext::current()->require());
        $report = $runner->page($builder, max(1, (int) $request->query('page', '1')),
            (int) $request->query('per_page', (string) PerPage::DEFAULT));

        return response()->json(['slug' => $slug, 'kind' => $info['kind'], 'from' => $period->from, 'to' => $period->to,
            'period' => $period->label] + $report);
    }

    public function export(Request $request, string $slug, ReportRunner $runner, AuditLogger $audit): JsonResponse|StreamedResponse|BinaryFileResponse
    {
        $info = $this->authorizeReport($slug);
        $format = $request->query('format');
        if ($format !== 'xlsx' && $format !== 'csv') {
            return response()->json(['message' => 'Choose an export format: xlsx or csv.',
                'errors' => ['format' => ['Choose an export format: xlsx or csv.']]], 422);
        }
        $period = ReportPeriod::resolve($info['kind'], $info['default'], $request->query('from'), $request->query('to'));
        $user = $request->user();
        $audit->record('report_export', $user->id, 'report', null, $slug.' '.$period->label.' ('.$format.')');

        $builder = ReportCatalog::make($slug, $period, TenantContext::current()->require());
        [$tally, $finish] = $runner->totals($builder);
        $organization = (string) Organization::query()->whereKey(TenantContext::current()->require())->value('name');
        $by = (string) $user->full_name;
        $generatedAt = now()->format('Y-m-d H:i');
        $fileName = 'bssbms_'.$slug.'_'.$period->from.'_'.$period->to;

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($builder, $finish, $organization, $period, $by, $generatedAt) {
                $out = fopen('php://output', 'w');
                CsvWriter::write(ReportMatrix::lines($builder, $finish, $organization, $period->label, $by, $generatedAt), $out);
                fclose($out);
            }, $fileName.'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
        }

        if (ReportMatrix::count($tally->count, $finish) > ReportMatrix::EXCEL_MAX_ROWS) {
            return response()->json(['message' => 'Too many rows for Excel; use CSV.',
                'errors' => ['format' => ['Too many rows for Excel; use CSV.']]], 422);
        }
        $file = XlsxWriter::build(ReportMatrix::lines($builder, $finish, $organization, $period->label, $by, $generatedAt), $builder->title());

        return response()->download($file, $fileName.'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /** Step 2: legacy require_role(['manager', 'stock_manager']) (the owner passes). */
    private function authorizeReports(): void
    {
        if (! Gate::any([ReportCatalog::SALES_MONEY, ReportCatalog::STOCK])) {
            Gate::authorize(ReportCatalog::SALES_MONEY); // throws the standard 403
        }
    }

    /** Steps 2–4. @return array{title: string, group: string, kind: string, default: string, ability: string, desc: string, builder: class-string} */
    private function authorizeReport(string $slug): array
    {
        $this->authorizeReports();
        if (! ReportCatalog::has($slug)) {
            abort(response()->json(['message' => 'Report not found.'], 404));
        }
        $info = ReportCatalog::get($slug);
        Gate::authorize($info['ability']);

        return $info;
    }
}
