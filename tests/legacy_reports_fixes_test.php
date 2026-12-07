<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // command-line only
// ---------------------------------------------------------------------------
// Legacy report fix F1 (DECISIONS.md P-040, B9 design report §8.1): voided
// table-tab lines are left out of product sales, cost of goods sold (gross and
// net profit) and the dashboard's gross and net profit today.
// Drives the real services on a *_test database:
//   $env:DB_HOST='127.0.0.1'; $env:DB_PORT='3307'; $env:DB_DATABASE='umucyo_live1011_test'
//   C:\xampp\php\php.exe tests\legacy_reports_fixes_test.php
//
// SAFETY: refuses unless the connected database name ends in "_test". The
// service functions commit their own transactions, so the rows it creates
// (tagged "LRF...") stay in that disposable test database.
// ---------------------------------------------------------------------------
define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('APP_DEBUG', false);

require APP_PATH . '/config/connection.php';
$dbName = (string)(mysqli_fetch_row(mysqli_query($conn, 'SELECT DATABASE()'))[0] ?? '');
if (!str_ends_with($dbName, '_test')) {
    fwrite(STDERR, "REFUSED: '$dbName' is not a *_test database.\n");
    exit(2);
}
require APP_PATH . '/Helpers/php_helper.php';
require APP_PATH . '/Helpers/app_helper.php';
require APP_PATH . '/Middleware/auth.php';
require_once APP_PATH . '/Helpers/tenant_context.php';
foreach (['audit', 'cash', 'stock', 'product', 'purchase', 'settings', 'table', 'sale', 'report', 'dashboard'] as $service) {
    require_once APP_PATH . "/Services/{$service}_service.php";
}
date_default_timezone_set('Africa/Kigali');
set_exception_handler(function (Throwable $e) {
    fwrite(STDERR, 'ERROR  ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n");
    exit(1);
});

function q(string $sql, array $p = []): array { global $conn; return executeQuery($sql, $p, $conn)['data'] ?? []; }
function v(string $sql, array $p = []) { $r = q($sql, $p); return $r ? array_values($r[0])[0] : null; }
function money($x): string { return number_format(round((float)$x, 2), 2, '.', ''); }

$pass = 0;
$fail = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS  ' : 'FAIL  ') . $name . ($ok || $detail === '' ? '' : " - $detail") . "\n";
}
function as_org(int $org): void
{
    $_SESSION['user']['organization_id'] = $org;
}

// Cost of goods of completed sales in a period, from the database: all lines, or active lines only.
function cogs_sql(int $org, string $a, string $b, bool $activeOnly): string
{
    return money(v("SELECT COALESCE(SUM(i.cost_total), 0) FROM sale_items i JOIN sales s ON s.id = i.sale_id
        WHERE s.status = 'completed' AND s.sale_date BETWEEN ? AND ? AND s.organization_id = ?"
        . ($activeOnly ? " AND i.line_status = 'active'" : ''), [$a, $b, $org]));
}
function revenue_sql(int $org, string $a, string $b): string
{
    return money(v("SELECT COALESCE(SUM(total_amount), 0) FROM sales WHERE status = 'completed' AND sale_date BETWEEN ? AND ? AND organization_id = ?", [$a, $b, $org]));
}
function summary_value(array $report, string $label)
{
    foreach ($report['summary'] as $s) {
        if ($s[0] === $label) { return $s[1]; }
    }
    return null;
}

$userId = 1;
$org = (int)v('SELECT organization_id FROM users WHERE id = 1');
$_SESSION['user'] = ['id' => $userId, 'full_name' => 'Report fixes test', 'username' => 'lrf', 'role' => 'owner',
    'organization_id' => $org, 'organization_name' => ''];
$tag = 'LRF' . substr(bin2hex(random_bytes(3)), 0, 5);
$today = date('Y-m-d');
[$dayA, $dayB] = report_day_bounds($today, $today);
echo "Database $dbName, organization $org, tag $tag, day $today\n\n";

// ---------- fixture: two tabs, one with a voided line ----------
$area = (int)create_area("$tag area", 99, $conn)['data']['id'];
$t1 = (int)create_table_row("{$tag}T1", $area, 4, '', $conn)['data']['id'];
$t2 = (int)create_table_row("{$tag}T2", $area, 4, '', $conn)['data']['id'];
$category = (int)v('SELECT id FROM categories WHERE organization_id = ? ORDER BY id LIMIT 1', [$org]);
$productId = create_product(['category_id' => $category, 'name' => "$tag beer", 'brand' => '', 'barcode' => null,
    'base_unit' => 'bottle', 'purchase_price' => '700.00', 'selling_price' => '1000.00', 'min_stock' => 0,
    'expiry_date' => null, 'status' => 'active'], [], $conn);
$unit = (int)v('SELECT id FROM product_units WHERE product_id = ? AND is_base = 1', [$productId]);
// Stock comes in through a confirmed purchase, so the product has a real weighted-average cost (700).
$supplier = (int)v('SELECT id FROM suppliers WHERE organization_id = ? ORDER BY id LIMIT 1', [$org]);
$purchase = create_purchase(['supplier_id' => $supplier, 'purchase_date' => date('Y-m-d'), 'total' => 35000, 'notes' => $tag,
    'amount_paid' => 0, 'payment_method' => 'cash'],
    [['product_id' => $productId, 'unit_id' => $unit, 'quantity' => 50, 'base_quantity' => 50, 'unit_cost' => 700,
      'cost_per_base' => 700, 'total' => 35000]], $userId, $conn);
confirm_purchase((int)$purchase['id'], $userId, $conn);
if (!get_open_cash_session($conn)) {
    open_cash_session(0, $userId, $conn);
}
$cash = fn (int $amount): array => [['method' => 'cash', 'amount' => $amount, 'reference' => '']];

// Tab 1: round of 2 bottles, round of 1 bottle, the 1-bottle line voided, then settled.
$s1 = open_table_session($t1, 0, $userId, $conn);
add_draft_item($s1, $productId, $unit, 2, $userId, $conn);
$sale1 = (int)serve_draft_round($s1, $userId, $conn)['sale_id'];
add_draft_item($s1, $productId, $unit, 1, $userId, $conn);
serve_draft_round($s1, $userId, $conn);
$lines = q('SELECT id, base_quantity, subtotal, cost_total FROM sale_items WHERE sale_id = ? ORDER BY id', [$sale1]);
$voided = $lines[1];
void_served_item($s1, (int)$voided['id'], 'report fix test void', $userId, $conn);
settle_table_session($s1, $cash(2000), 0, 0.0, false, $userId, true, $conn);

// Tab 2: one round of 2 bottles, no void, settled.
$s2 = open_table_session($t2, 0, $userId, $conn);
add_draft_item($s2, $productId, $unit, 2, $userId, $conn);
$sale2 = (int)serve_draft_round($s2, $userId, $conn)['sale_id'];
settle_table_session($s2, $cash(2000), 0, 0.0, false, $userId, true, $conn);

check('fixture: the voided line is marked void and both bills are completed',
    v('SELECT line_status FROM sale_items WHERE id = ?', [$voided['id']]) === 'void'
    && v('SELECT status FROM sales WHERE id = ?', [$sale1]) === 'completed'
    && v('SELECT status FROM sales WHERE id = ?', [$sale2]) === 'completed'
    && money(v('SELECT total_amount FROM sales WHERE id = ?', [$sale1])) === '2000.00');

$activeCost = money(v("SELECT SUM(i.cost_total) FROM sale_items i WHERE i.product_id = ? AND i.line_status = 'active'", [$productId]));
$voidCost   = money($voided['cost_total']);
check('fixture: without the fix (all lines) the product would show 5 bottles and 5,000 revenue',
    (int)v('SELECT SUM(base_quantity) FROM sale_items WHERE product_id = ?', [$productId]) === 5
    && money(v('SELECT SUM(subtotal) FROM sale_items WHERE product_id = ?', [$productId])) === '5000.00');

// ---------- product sales ----------
$report = run_report('product_sales', $today, $today, $conn);
$row = null;
foreach ($report['rows'] as $r) {
    if ($r['product'] === "$tag beer") { $row = $r; }
}
check('product sales: the product is listed', $row !== null);
check('product sales: the voided bottle is not counted in the quantity', (int)($row['qty'] ?? -1) === 4, 'qty=' . ($row['qty'] ?? 'none'));
check('product sales: revenue counts active lines only', money($row['revenue'] ?? 0) === '4000.00', 'revenue=' . ($row['revenue'] ?? 'none'));
check('product sales: cost counts active lines only', money($row['cost'] ?? 0) === $activeCost, "cost={$row['cost']} expected=$activeCost");
check('product sales: profit = active revenue - active cost', money($row['profit'] ?? 0) === money(4000 - (float)$activeCost));
check('product sales: the voided line had a real cost (the fix matters here)', $voidCost === '700.00', "void cost=$voidCost");
check('product sales: the active cost is 4 bottles at 700', $activeCost === '2800.00', "active cost=$activeCost");

// ---------- gross and net profit ----------
$gross = run_report('gross_profit', $today, $today, $conn);
$expRevenue = revenue_sql($org, $dayA, $dayB);
$expCogs    = cogs_sql($org, $dayA, $dayB, true);
$allCogs    = cogs_sql($org, $dayA, $dayB, false);
check('gross profit: revenue = completed sale totals', money($gross['totals']['revenue']) === $expRevenue, "{$gross['totals']['revenue']} vs $expRevenue");
check('gross profit: cost of goods sold = active lines only', money($gross['totals']['cogs']) === $expCogs, "{$gross['totals']['cogs']} vs $expCogs");
check('gross profit: the voided cost is no longer included',
    money((float)$allCogs - (float)$gross['totals']['cogs']) === money(v("SELECT COALESCE(SUM(i.cost_total), 0) FROM sale_items i JOIN sales s ON s.id = i.sale_id
        WHERE s.status = 'completed' AND s.sale_date BETWEEN ? AND ? AND s.organization_id = ? AND i.line_status = 'void'", [$dayA, $dayB, $org])));
check('gross profit: profit = revenue - active cost', money($gross['totals']['gp']) === money((float)$expRevenue - (float)$expCogs));

$net = run_report('net_profit', $today, $today, $conn);
check('net profit: its gross profit equals the gross profit report', money(summary_value($net, 'Gross profit')) === money($gross['totals']['gp']));
check('net profit: net = gross - expenses',
    money(summary_value($net, 'Net profit')) === money((float)$gross['totals']['gp'] - (float)summary_value($net, 'Operating expenses')));

// ---------- dashboard today ----------
$fig = get_today_figures($conn);
$dashCogs = cogs_sql($org, $dayA, $dayB, true);
check('dashboard: gross today = sales today - active cost', money($fig['gross']) === money($fig['sales'] - (float)$dashCogs), "gross={$fig['gross']}");
check('dashboard: net today = gross today - expenses today', money($fig['net']) === money($fig['gross'] - $fig['expenses']));

// ---------- unchanged figures ----------
$daily = run_report('daily_sales', $today, $today, $conn);
check('daily sales: unchanged (sale totals already exclude voided lines)',
    money(sum_report_rows($daily['rows'], 'total')) === $expRevenue || money($daily['totals']['total'] ?? 0) === $expRevenue,
    'daily total=' . ($daily['totals']['total'] ?? '?') . " expected=$expRevenue");

// The B8 parity example (organization with exactly one voided tab line), if it exists on this copy.
$wide = ['2000-01-01', $today];
[$wA, $wB] = report_day_bounds(...$wide);
$voidOrgs = array_map('intval', array_column(q("SELECT DISTINCT s.organization_id AS o FROM sale_items i JOIN sales s ON s.id = i.sale_id
    WHERE i.line_status = 'void' AND s.status = 'completed' AND s.organization_id <> ?", [$org]), 'o'));
foreach ($voidOrgs as $other) {
    as_org($other);
    $g = run_report('gross_profit', $wide[0], $wide[1], $conn);
    check("other organization $other: cost counts active lines only",
        money($g['totals']['cogs']) === cogs_sql($other, $wA, $wB, true), "{$g['totals']['cogs']} vs " . cogs_sql($other, $wA, $wB, true));
}
if (!$voidOrgs) {
    echo "INFO  no other organization with voided lines on this copy\n";
}

// No voided lines: the result is exactly what the unfiltered query gave before the fix.
$plain = (int)v("SELECT s.organization_id FROM sales s WHERE s.status = 'completed' AND s.organization_id <> ?
    AND NOT EXISTS (SELECT 1 FROM sale_items i JOIN sales x ON x.id = i.sale_id WHERE x.organization_id = s.organization_id AND i.line_status = 'void')
    ORDER BY s.organization_id LIMIT 1", [$org]);
if ($plain > 0) {
    as_org($plain);
    $g = run_report('gross_profit', $wide[0], $wide[1], $conn);
    $p = run_report('product_sales', $wide[0], $wide[1], $conn);
    $allQty = (int)v("SELECT COALESCE(SUM(i.base_quantity), 0) FROM sale_items i JOIN sales s ON s.id = i.sale_id
        WHERE s.status = 'completed' AND s.sale_date BETWEEN ? AND ? AND s.organization_id = ?", [$wA, $wB, $plain]);
    check("organization $plain without voids: cost of goods sold unchanged", money($g['totals']['cogs']) === cogs_sql($plain, $wA, $wB, false));
    check("organization $plain without voids: product quantities unchanged", (int)sum_report_rows($p['rows'], 'qty') === $allQty);
} else {
    echo "INFO  no organization without voided lines found\n";
}

// Tenant isolation: back in the test organization, the other organizations' sales are not counted.
as_org($org);
$again = run_report('gross_profit', $today, $today, $conn);
check('tenant: the test organization sees only its own figures', money($again['totals']['cogs']) === $expCogs);

echo "\n----------------------------------------------\n";
echo "Passed: $pass   Failed: $fail\n";
exit($fail > 0 ? 1 : 0);
