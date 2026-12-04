<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // command-line only

// ============================================================================
// Legacy REFERENCE run for B5 inventory & purchasing (stock adjustments,
// purchases: save, confirm, cancel; weighted-average cost; cancel guard).
//
// Replays tests/parity/inventory_purchasing_scenario.json through the REAL
// legacy controllers (one child process per action:
// tests/parity/legacy_action_runner.php) in a FRESH organization with an
// owner, manager, cashier and stock manager, then writes
// tests/reference/legacy_inventory_purchasing_fingerprint.json: every step's
// outcome, the normalized end state (tests/parity/inventory_purchasing_snapshot.php)
// and each supplier's purchase history (legacy get_supplier_summary +
// search_purchases). The Laravel test InventoryPurchasingParityTest must match it.
//
// SAFETY: runs only against a database whose name ends in "_test". The
// legacy controllers commit their own writes, so the fresh organization's
// rows stay in that (disposable) test database.
//
// RUN (PHP 8.2 or 8.4):
//   $env:DB_HOST='127.0.0.1'; $env:DB_PORT='3307'; $env:DB_DATABASE='umucyo_live1011_test'
//   C:\xampp\php\php.exe tests\legacy_inventory_purchasing_reference.php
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
require_once BASE_PATH . '/app/Models/purchase_model.php';
require_once BASE_PATH . '/app/Models/supplier_model.php';
require_once BASE_PATH . '/tests/parity/inventory_purchasing_snapshot.php';
$liveDb = (string)(mysqli_fetch_row(mysqli_query($conn, 'SELECT DATABASE()'))[0] ?? '');
if (!preg_match('/_test$/', $liveDb)) {
    fwrite(STDERR, "REFUSED: connected database is '$liveDb'.\n");
    exit(2);
}
date_default_timezone_set('Africa/Kigali');
$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));

function ref_rows(string $sql, array $params = []): array
{
    global $conn;
    $r = executeQuery($sql, $params ?: null, $conn);
    if (!$r['success']) {
        throw new RuntimeException('Query failed: ' . $sql);
    }
    return $r['data'] ?? [];
}
function ref_id(string $sql, array $params): int
{
    $rows = ref_rows($sql, $params);
    return $rows ? (int)array_values($rows[0])[0] : 0;
}

// ---------------------------------------------------------- fresh organization
$run = 'p' . substr(bin2hex(random_bytes(4)), 0, 7);
executeQuery('INSERT INTO organizations (name, slug, status) VALUES (?, ?, ?)', ["Parity Org $run", "parity-$run", 'active'], $conn);
$org = (int)mysqli_insert_id($conn);
$users = [];
foreach (['owner', 'manager', 'cashier', 'stock_manager'] as $role) {
    $roleId = ref_id('SELECT id FROM roles WHERE name = ?', [$role]);
    executeQuery('INSERT INTO users (organization_id, role_id, full_name, username, email, password_hash, status) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$org, $roleId, "Parity $role", "par_{$role}_$run", "par_{$role}_$run@example.test", password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 'active'], $conn);
    $users[$role] = (int)mysqli_insert_id($conn);
}
echo "Parity organization $org on database '$liveDb', run token $run\n";

// ---------------------------------------------------------- scenario
$scenarioFile = BASE_PATH . '/tests/parity/inventory_purchasing_scenario.json';
$scenario = json_decode((string)file_get_contents($scenarioFile), true);
$find = [
    'category' => 'SELECT id FROM categories WHERE organization_id = ? AND name = ?',
    'product'  => 'SELECT id FROM products WHERE organization_id = ? AND name = ?',
    'supplier' => 'SELECT id FROM suppliers WHERE organization_id = ? AND name = ?',
];
$productId = fn (string $name) => $name === '' ? 0 : ref_id($find['product'], [$org, $name]);
$unitId = fn (string $product, string $unit) => $unit === '' ? 0
    : ref_id('SELECT id FROM product_units WHERE product_id = ? AND unit_name = ?', [$productId($product), $unit]);
$purchaseId = fn (int $n) => (int)(ref_rows('SELECT id FROM purchases WHERE organization_id = ? ORDER BY id', [$org])[$n - 1]['id'] ?? 0);

$jobFile = tempnam(sys_get_temp_dir(), 'parity');
$outcomes = [];
foreach ($scenario['steps'] as $i => $step) {
    $step = inventory_purchasing_fill($step, $run, $today, $tomorrow);
    [$entity, $verb] = explode('.', $step['op']);
    $in = $step['input'] ?? [];
    $module = $entity === 'purchase' ? 'purchase' : ($entity === 'stock' ? 'stock' : $entity);
    $action = $verb === 'adjust' ? 'store' : $verb;
    $post = [];

    if ($entity === 'stock') {
        $post = ['product_id' => (string)$productId($in['product']), 'unit_id' => (string)$unitId($in['unit_of'] ?? $in['product'], $in['unit']),
                 'quantity' => $in['quantity'], 'type' => $in['type'], 'direction' => $in['direction'], 'reason' => $in['reason']];
    } elseif ($entity === 'purchase' && $verb === 'store') {
        $post = ['supplier_id' => $in['supplier'] === '__other__' ? '__other__' : (string)ref_id($find['supplier'], [$org, $in['supplier']]),
                 'supplier_other' => $in['supplier_other'] ?? '', 'purchase_date' => $in['purchase_date'], 'notes' => $in['notes'],
                 'amount_paid' => $in['amount_paid'], 'payment_method' => $in['payment_method'],
                 'product_id' => [], 'unit_id' => [], 'quantity' => [], 'unit_cost' => []];
        foreach ($in['items'] as $line) {
            $post['product_id'][] = (string)$productId($line['product']);
            $post['unit_id'][] = (string)$unitId($line['unit_of'] ?? $line['product'], $line['unit']);
            $post['quantity'][] = $line['quantity'];
            $post['unit_cost'][] = $line['unit_cost'];
        }
    } elseif ($entity === 'purchase') {
        $post = ['id' => (string)$purchaseId($step['purchase'])] + $in;
    } elseif ($verb === 'toggle') {
        $post = ['id' => (string)ref_id($find[$entity], [$org, $step['target']])];
    } elseif ($entity === 'product') {
        $post = $in;
        unset($post['units'], $post['category']);
        $post['category_id'] = ref_id($find['category'], [$org, $in['category']]);
        $post['unit_id'] = $post['unit_name'] = $post['unit_factor'] = $post['unit_price'] = $post['unit_remove'] = [];
        foreach ($in['units'] as $u) {
            $post['unit_id'][] = '0';
            $post['unit_name'][] = $u['name'];
            $post['unit_factor'][] = $u['factor'];
            $post['unit_price'][] = $u['price'];
        }
    } else {
        $post = $in;
    }

    file_put_contents($jobFile, json_encode([
        'user' => ['id' => $users[$step['as']], 'role' => $step['as'], 'organization_id' => $org],
        'module' => $module, 'action' => $action, 'post' => $post,
        // Legacy defects found in B5 (report §5): the controllers forget these includes.
        'preload' => $entity === 'stock' ? ['app/Models/sale_model.php'] : ($entity === 'purchase' ? ['app/validators/supplier_validator.php'] : []),
    ]));
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(BASE_PATH . '/tests/parity/legacy_action_runner.php') . ' ' . escapeshellarg($jobFile);
    $output = (string)shell_exec($cmd);
    $lines = array_values(array_filter(explode("\n", trim($output)), 'strlen'));
    $result = json_decode((string)end($lines), true);
    if (!is_array($result)) {
        fwrite(STDERR, "Step $i: no result from the runner:\n$output\n");
        @unlink($jobFile);
        exit(1);
    }

    $danger = [];
    $success = false;
    foreach ($result['flash'] as $f) {
        if ($f['type'] === 'danger') { $danger[] = $f['message']; }
        if ($f['type'] === 'success') { $success = true; }
    }
    $messages = array_values(array_unique(array_merge($danger, $result['errors'])));
    sort($messages);
    $outcome = $result['code'] === 403 ? 'forbidden' : ($messages ? 'rejected' : ($success ? 'accepted' : 'unknown'));
    $outcomes[] = [$i, $step['as'], $step['op'], $outcome,
        array_map(fn ($m) => str_replace($run, '{run}', $m), $outcome === 'rejected' ? $messages : [])];
    printf("%-3d %-14s %-17s %-9s %s\n", $i, $step['as'], $step['op'], $outcome, $outcome === 'rejected' ? implode(' | ', $messages) : '');
}
@unlink($jobFile);

// ---------------------------------------------------------- end state, supplier history, fingerprint
$roleByUser = array_flip($users);
$snapshot = inventory_purchasing_snapshot(fn (string $sql, array $p) => ref_rows($sql, $p), $org, $run, $today, $roleByUser);

// Supplier history with real purchases (legacy supplier_history: get_supplier_summary + search_purchases).
$_SESSION['user'] = ['id' => $users['manager'], 'role' => 'manager', 'organization_id' => $org, 'full_name' => '', 'username' => '', 'organization_name' => ''];
$refNo = [];
foreach (ref_rows('SELECT reference_no FROM purchases WHERE organization_id = ? ORDER BY id', [$org]) as $n => $row) {
    $refNo[$row['reference_no']] = 'purchase #' . ($n + 1);
}
$history = [];
foreach (ref_rows('SELECT id, name FROM suppliers WHERE organization_id = ? ORDER BY id', [$org]) as $s) {
    $sum = get_supplier_summary((int)$s['id'], $conn)['data'][0];
    $list = search_purchases(['q' => '', 'supplier' => (int)$s['id'], 'status' => '', 'from' => '', 'to' => ''], 1, 100, $conn);
    $history[str_replace($run, '{run}', $s['name'])] = [
        'summary' => [(string)$sum['purchase_count'], (string)$sum['total_purchased'], (string)$sum['total_paid'], (string)$sum['outstanding']],
        'purchases' => array_map(fn ($p) => [$refNo[$p['reference_no']], $p['total_cost'], $p['amount_paid'], $p['balance'], $p['status']], $list['data']),
    ];
}

$unknown = array_filter($outcomes, fn ($o) => $o[3] === 'unknown');
$fingerprint = [
    'about' => 'Legacy reference for B5 inventory & purchasing parity (tests/legacy_inventory_purchasing_reference.php). Compared by platform/tests/Feature/Purchasing/InventoryPurchasingParityTest.php.',
    'generated' => date('c'),
    'php' => PHP_VERSION,
    'scenario_sha1' => sha1_file($scenarioFile),
    'steps' => $outcomes,
    'snapshot' => $snapshot,
    'supplier_history' => $history,
];
file_put_contents(BASE_PATH . '/tests/reference/legacy_inventory_purchasing_fingerprint.json',
    json_encode($fingerprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");

echo "\nSteps: " . count($outcomes) . ', unknown outcomes: ' . count($unknown) . "\n";
foreach ($snapshot as $table => $rows) {
    echo str_pad($table, 18) . count($rows) . " rows\n";
}
echo "Wrote tests/reference/legacy_inventory_purchasing_fingerprint.json\n";
exit($unknown ? 1 : 0);
