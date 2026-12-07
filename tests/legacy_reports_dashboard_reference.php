<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // command-line only

// ============================================================================
// B9 legacy reference (DECISIONS.md P-045): writes the shared fixture
// (tests/parity/reports_dashboard_snapshot.php) in a fresh organization,
// then builds every report request and the dashboard with the REAL legacy
// functions the report and dashboard pages use (report_default_dates and the
// controller's date rules, run_report, report_to_matrix + the CSV lines of
// report_download, the dashboard model/service functions), normalizes them
// and writes tests/reference/legacy_reports_dashboard_fingerprint.json.
// The Laravel test ReportsDashboardParityTest must match it.
//
// The existing tests/reference/legacy_report_fingerprint.json (written by
// legacy_reference_test.php) is NOT touched.
//
// SAFETY: runs only against a database whose name ends in "_test"; its rows
// stay in that disposable test database.
//
// RUN (PHP 8.2, after the F1 fix P-040):
//   $env:DB_HOST='127.0.0.1'; $env:DB_PORT='3307'; $env:DB_DATABASE='umucyo_live1011_test'
//   C:\xampp\php\php.exe tests\legacy_reports_dashboard_reference.php
// ============================================================================

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('APP_DEBUG', false);

$requestedDb = (string)(getenv('DB_DATABASE') ?: '');
if (!preg_match('/_test$/', $requestedDb)) {
    fwrite(STDERR, "REFUSED: set DB_DATABASE to a database ending in _test.\n");
    exit(2);
}
$_SESSION = [];
require_once BASE_PATH . '/app/config/connection.php';
require_once BASE_PATH . '/app/Middleware/auth.php';
require_once BASE_PATH . '/app/Helpers/php_helper.php';
require_once BASE_PATH . '/app/Helpers/app_helper.php';
require_once BASE_PATH . '/app/Helpers/tenant_context.php';
require_once BASE_PATH . '/app/Controllers/report_controller.php';
require_once BASE_PATH . '/app/Controllers/dashboard_controller.php';
require_once BASE_PATH . '/tests/parity/reports_dashboard_snapshot.php';
$liveDb = (string)(mysqli_fetch_row(mysqli_query($conn, 'SELECT DATABASE()'))[0] ?? '');
if (!preg_match('/_test$/', $liveDb)) {
    fwrite(STDERR, "REFUSED: connected database is '$liveDb'.\n");
    exit(2);
}
date_default_timezone_set('Africa/Kigali');
$today = date('Y-m-d');

function ref_rows(string $sql, array $params = []): array
{
    global $conn;
    $r = executeQuery($sql, $params ?: null, $conn);
    if (!$r['success']) {
        throw new RuntimeException('Query failed: ' . $sql . ' / ' . mysqli_error($conn));
    }
    return is_array($r['data'] ?? null) ? $r['data'] : [];
}
function ref_insert(string $table, array $row): int
{
    global $conn;
    $sql = 'INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')';
    $r = executeQuery($sql, array_map(fn ($v) => $v === null ? null : (string)$v, array_values($row)), $conn);
    if (!$r['success']) {
        throw new RuntimeException("Insert into $table failed: " . mysqli_error($conn));
    }
    return (int)mysqli_insert_id($conn);
}

// ---------------------------------------------------------- fresh organization + fixture
$run = 'r' . substr(bin2hex(random_bytes(4)), 0, 7);
$org = ref_insert('organizations', ['name' => "Parity Org $run", 'slug' => "parity-$run", 'status' => 'active']);
$roleIds = [];
foreach (['owner', 'cashier', 'stock_manager'] as $role) {
    $roleIds[$role] = (int)(ref_rows('SELECT id FROM roles WHERE name = ?', [$role])[0]['id'] ?? 0);
}
$owner = ref_insert('users', ['organization_id' => $org, 'role_id' => $roleIds['owner'], 'full_name' => "Owner $run", 'username' => "rd_owner_$run",
    'email' => "rd_owner_$run@example.test", 'password_hash' => password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 'status' => 'active']);
reports_dashboard_fixture('ref_insert', 'ref_rows', $org, $run, $today, $roleIds);
$_SESSION['user'] = ['id' => $owner, 'full_name' => "Owner $run", 'username' => "rd_owner_$run", 'role' => 'owner',
    'organization_id' => $org, 'organization_name' => "Parity Org $run"];
$sessionIds = array_map('intval', array_column(ref_rows('SELECT id FROM cash_sessions WHERE organization_id = ? ORDER BY id', [$org]), 'id'));
echo "Parity organization $org on database '$liveDb', run token $run\n";

// ---------------------------------------------------------- reports (report_controller.php report_show rules)
$catalog = get_report_catalog();
$reports = [];
foreach (reports_dashboard_requests() as $i => [$slug, $typedFrom, $typedTo]) {
    $info = $catalog[$slug];
    [$defaultFrom, $defaultTo] = report_default_dates($info['default']);
    $from = is_valid_date((string)$typedFrom) ? $typedFrom : $defaultFrom;
    $to = is_valid_date((string)$typedTo) ? $typedTo : $defaultTo;
    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }
    $report = run_report($slug, $from, $to, $conn);
    $period = $info['kind'] === 'range' ? ($from === $to ? $from : $from . ' to ' . $to) : 'as of ' . date('Y-m-d');

    // report_download(): the CSV lines of the matrix
    $out = fopen('php://memory', 'w+');
    fwrite($out, "\xEF\xBB\xBF");
    foreach (report_to_matrix($report, $period, "Owner $run") as $line) {
        fputcsv($out, array_map(fn ($cell) => $cell['v'], $line[0]));
    }
    rewind($out);
    $csv = (string)stream_get_contents($out);
    fclose($out);

    $reports[] = [
        'request' => [$slug, $typedFrom, $typedTo],
        'from' => reports_dashboard_norm_text($from, $run, $today),
        'to' => reports_dashboard_norm_text($to, $run, $today),
        'period' => reports_dashboard_norm_text($period, $run, $today),
        'total_rows' => count($report['rows']),
        'report' => reports_dashboard_norm_report($slug, $report, $run, $today, $sessionIds),
        'csv' => reports_dashboard_norm_csv($csv, $run, $today, $sessionIds),
    ];
    printf("%-3d %-20s %-10s %-10s %d row(s)\n", $i, $slug, $from, $to, count($report['rows']));
}

// ---------------------------------------------------------- dashboard (owner: every block)
$stock = get_stock_totals($conn);
$session = get_open_cash_session($conn);
$dashboard = reports_dashboard_norm_dashboard([
    'stock' => $stock,
    'today' => get_today_figures($conn),
    'chart' => get_sales_last_days(7, $conn),
    'recent' => get_recent_sales(6, $conn)['data'],
    'low' => ['count' => count_low_stock_products($conn), 'items' => array_map(fn ($p) => $p + ['base_unit' => $p['base_unit']], get_low_stock_products(6, $conn)['data'])],
    'categories' => get_category_product_counts(6, $conn)['data'],
    'cash_session' => $session === null ? null : ['opened_at' => $session['opened_at']],
], $run, $today);

$fingerprint = [
    'about' => 'Legacy reference for B9 reports and dashboard parity (tests/legacy_reports_dashboard_reference.php). Compared by platform/tests/Feature/Reports/ReportsDashboardParityTest.php.',
    'generated' => date('c'),
    'php' => PHP_VERSION,
    'fixture_sha1' => sha1_file(BASE_PATH . '/tests/parity/reports_dashboard_snapshot.php'),
    'reports' => $reports,
    'dashboard' => $dashboard,
];
file_put_contents(BASE_PATH . '/tests/reference/legacy_reports_dashboard_fingerprint.json',
    json_encode($fingerprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
echo "\nOrganization $org: " . count($reports) . " report requests and the dashboard.\n";
echo "Wrote tests/reference/legacy_reports_dashboard_fingerprint.json\n";
