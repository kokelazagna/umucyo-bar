<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // S0 safety: command-line only
// Renders the v2.1 screens through the real front controller (route.php), one
// fresh process per page, and fails on PHP notices or missing content.
// Run from the project folder:   php tests/render.php
define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('APP_DEBUG', false);
require __DIR__ . '/require_test_database.php'; // writes rows: *_test databases only

$mode = $argv[1] ?? 'run';

if ($mode === 'page') {
    // Load exactly what route.php loads, with the SAME paths (require_once then
    // skips them in route.php): different casing would declare functions twice.
    require_once BASE_PATH . '/app/config/connection.php';
    require_test_database_connected($conn);
    require_once BASE_PATH . '/app/Middleware/auth.php';
    require_once BASE_PATH . '/app/Helpers/php_helper.php';
    require_once BASE_PATH . '/app/Helpers/app_helper.php';
    require_once BASE_PATH . '/app/Helpers/tenant_context.php';

    date_default_timezone_set('Africa/Kigali');

    $path = $argv[2] ?? '/dashboard';
    $uid  = (int)($argv[3] ?? 1);

    boot_session();
    $user = executeQuery('SELECT u.id, u.full_name, u.username, u.organization_id, r.name AS role FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [$uid], $conn);
    $_SESSION['user'] = [
        'id' => (int)$user['data'][0]['id'], 'full_name' => $user['data'][0]['full_name'],
        'username' => $user['data'][0]['username'], 'role' => $user['data'][0]['role'],
        'organization_id' => (int)$user['data'][0]['organization_id'], 'organization_name' => '',
    ];

    $query = parse_url($path, PHP_URL_QUERY);
    $_GET = [];
    if ($query) { parse_str($query, $_GET); }
    $_GET['url'] = trim(parse_url($path, PHP_URL_PATH), '/');
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['SCRIPT_NAME'] = '/bssbms3mod/route.php';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['QUERY_STRING'] = $query ?: '';

    // run the front controller (route.php) with this request
    require BASE_PATH . '/route.php';
    exit(0);
}

$areaId = 0;
$tableId = 0;
$sessionId = 0;
$fail = 0;

function inspect(string $label, string $html, array $must): void
{
    global $fail;
    $bad = preg_match('/(Fatal error|Parse error|Warning:|Notice:|Deprecated:|Uncaught|Undefined variable|Undefined array key|Undefined index)/i', $html, $m);
    $missing = [];
    foreach ($must as $needle) {
        if (stripos($html, $needle) === false) { $missing[] = $needle; }
    }
    if (!$bad && !$missing) {
        echo "OK    $label (" . strlen($html) . " bytes)\n";
        return;
    }
    $fail++;
    echo "FAIL  $label";
    if ($bad) {
        $pos = strpos($html, $m[0]);
        echo ' - ' . substr(preg_replace('/\s+/', ' ', strip_tags(substr($html, $pos, 400))), 0, 240);
    }
    if ($missing) { echo ' - missing: ' . implode(', ', $missing); }
    echo "\n";
}

function page(string $path, int $uid = 1): string
{
    return (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' page '
        . escapeshellarg($path) . ' ' . $uid . ' 2>&1');
}

require_once BASE_PATH . '/app/config/connection.php';
require_test_database_connected($conn);
require_once BASE_PATH . '/app/Middleware/auth.php';
require_once BASE_PATH . '/app/Helpers/php_helper.php';
require_once BASE_PATH . '/app/Helpers/app_helper.php';
require_once BASE_PATH . '/app/Helpers/tenant_context.php';
require_once BASE_PATH . '/app/Models/product_model.php';
require_once BASE_PATH . '/app/Models/table_model.php';
require_once BASE_PATH . '/app/Services/table_service.php';

// The fixture runs as user 1 inside user 1's organization (S1 tenancy).
$_SESSION['user'] = [
    'id' => 1, 'full_name' => 'Render test', 'username' => 'render', 'role' => 'owner',
    'organization_id' => (int)(executeQuery('SELECT organization_id FROM users WHERE id = 1', null, $conn)['data'][0]['organization_id'] ?? 0),
    'organization_name' => '',
];

try {
    $areaResult  = create_area('Render Area ' . substr(bin2hex(random_bytes(2)), 0, 4), 98, $conn);
    $areaId      = (int)$areaResult['data']['id'];
    $tableResult = create_table_row('RT' . substr(bin2hex(random_bytes(2)), 0, 4), $areaId, 4, 'R', $conn);
    $tableId     = (int)$tableResult['data']['id'];
    $sessionId   = open_table_session($tableId, 0, 1, $conn);

    $product = get_active_products($conn)['data'][0] ?? null;
    if ($product) {
        $units = get_units_for_products([(int)$product['id']], $conn);
        $unit  = $units[(int)$product['id']][0] ?? null;
        if ($unit) { add_draft_item($sessionId, (int)$product['id'], (int)$unit['id'], 1, 1, $conn); }
    }

    inspect('/dashboard', page('/dashboard'), ['Dashboard']);
    inspect('/table', page('/table'), ['Floor', 'Open tab']);
    inspect('/table/session', page('/table/session?id=' . $sessionId), ['Add to the draft round', 'Confirm served', 'Settle the bill']);
    inspect('/settings (owner)', page('/settings'), ['Service areas', 'Unit conversions and prices', 'Recent conversion / price changes']);
    inspect('/table as cashier', page('/table', 3), ['Floor &amp; Tables']);
    inspect('/settings blocked for cashier', page('/settings', 3), ['403']);
    inspect('/settings allowed for manager', page('/settings', 2), ['Service areas']);

    // Receipts are tenant-scoped (S1): user 1 must see a receipt of its OWN organization...
    $saleId = executeQuery('SELECT s.id FROM sales s JOIN users u ON u.organization_id = s.organization_id WHERE u.id = 1 ORDER BY s.id DESC LIMIT 1', null, $conn);
    if (!empty($saleId['data'])) {
        inspect('/sale/receipt', page('/sale/receipt?id=' . (int)$saleId['data'][0]['id']), ['Receipt']);
    }
    // ...and must NOT see another organization's receipt (redirect with 'Sale not found').
    $foreign = executeQuery('SELECT s.id FROM sales s JOIN users u ON u.id = 1 WHERE s.organization_id <> u.organization_id ORDER BY s.id DESC LIMIT 1', null, $conn);
    if (!empty($foreign['data'])) {
        $html = page('/sale/receipt?id=' . (int)$foreign['data'][0]['id']);
        if (stripos($html, 'Receipt') === false && !preg_match('/(Fatal error|Warning:|Notice:|Uncaught)/i', $html)) {
            echo "OK    /sale/receipt of another organization is not shown\n";
        } else {
            $fail++;
            echo "FAIL  /sale/receipt of another organization was shown or errored\n";
        }
    }
} catch (Throwable $e) {
    $fail++;
    echo 'FATAL ' . $e->getMessage() . "\n";
} finally {
    if ($sessionId) {
        $orderIds = executeQuery('SELECT id FROM orders WHERE table_session_id = ?', [$sessionId], $conn);
        if (!empty($orderIds['data'])) {
            $ids = array_column($orderIds['data'], 'id');
            executeQuery('DELETE FROM order_items WHERE order_id IN (' . implode(',', array_map('intval', $ids)) . ')', null, $conn);
            executeQuery('DELETE FROM orders WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')', null, $conn);
        }
        executeQuery('DELETE FROM table_sessions WHERE id = ?', [$sessionId], $conn);
    }
    if ($tableId) { executeQuery('DELETE FROM bar_tables WHERE id = ?', [$tableId], $conn); }
    if ($areaId)  { executeQuery('DELETE FROM bar_areas WHERE id = ?', [$areaId], $conn); }
}

echo $fail === 0 ? "All screens rendered cleanly.\n" : "$fail check(s) failed.\n";
exit($fail === 0 ? 0 : 1);
