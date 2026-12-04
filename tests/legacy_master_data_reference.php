<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // command-line only

// ============================================================================
// Legacy REFERENCE run for B4 master data (categories, products + units,
// unit conversion / price history, suppliers, customers).
//
// Replays tests/parity/master_data_scenario.json through the REAL legacy
// controllers (one child process per action: tests/parity/legacy_action_runner.php)
// in a FRESH organization with an owner, manager, cashier and stock manager,
// then writes tests/reference/legacy_master_data_fingerprint.json: every
// step's outcome (accepted / rejected + messages / forbidden) and the
// normalized end state (tests/parity/master_data_snapshot.php). The Laravel
// test MasterDataParityTest replays the same scenario and must match it.
//
// SAFETY: runs only against a database whose name ends in "_test". The
// legacy controllers commit their own writes, so the fresh organization's
// rows stay in that (disposable) test database, as with legacy_reference_test.php.
//
// RUN (PHP 8.2 or 8.4):
//   $env:DB_HOST='127.0.0.1'; $env:DB_PORT='3307'; $env:DB_DATABASE='umucyo_live1011_test'
//   C:\xampp\php\php.exe tests\legacy_master_data_reference.php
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
require_once BASE_PATH . '/app/Helpers/php_helper.php';
require_once BASE_PATH . '/tests/parity/master_data_snapshot.php';
$liveDb = (string)(mysqli_fetch_row(mysqli_query($conn, 'SELECT DATABASE()'))[0] ?? '');
if (!preg_match('/_test$/', $liveDb)) {
    fwrite(STDERR, "REFUSED: connected database is '$liveDb'.\n");
    exit(2);
}
date_default_timezone_set('Africa/Kigali');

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
    if (!$rows) {
        throw new RuntimeException('Not found: ' . json_encode($params));
    }
    return (int)array_values($rows[0])[0];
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
$scenarioFile = BASE_PATH . '/tests/parity/master_data_scenario.json';
$scenario = json_decode((string)file_get_contents($scenarioFile), true);
$find = [
    'category' => 'SELECT id FROM categories WHERE organization_id = ? AND name = ?',
    'product'  => 'SELECT id FROM products WHERE organization_id = ? AND name = ?',
    'supplier' => 'SELECT id FROM suppliers WHERE organization_id = ? AND name = ?',
    'customer' => 'SELECT id FROM customers WHERE organization_id = ? AND full_name = ?',
];

$jobFile = tempnam(sys_get_temp_dir(), 'parity');
$outcomes = [];
foreach ($scenario['steps'] as $i => $step) {
    $step = master_data_fill($step, $run);
    [$entity, $verb] = explode('.', $step['op']);
    $in = $step['input'] ?? [];
    $module = $entity === 'unit' ? 'settings' : $entity;
    $action = $entity === 'unit' ? 'unitUpdate' : $verb;
    $post = [];

    if ($entity === 'unit') {
        $productId = ref_id($find['product'], [$org, $step['target']]);
        $post = ['unit_id' => ref_id('SELECT id FROM product_units WHERE product_id = ? AND unit_name = ?', [$productId, $step['unit']]),
                 'factor' => $in['factor'], 'price' => $in['price'], 'reason' => $in['reason']];
    } elseif ($verb === 'toggle') {
        $post = ['id' => ref_id($find[$entity], [$org, $step['target']])];
    } elseif ($entity === 'product') {
        $post = $in;
        unset($post['units'], $post['category']);
        $post['category_id'] = ref_id($find['category'], [$org, $in['category']]);
        $productId = $verb === 'update' ? ref_id($find['product'], [$org, $step['target']]) : 0;
        if ($productId) {
            $post['id'] = $productId;
        }
        $post['unit_id'] = $post['unit_name'] = $post['unit_factor'] = $post['unit_price'] = $post['unit_remove'] = [];
        foreach ($in['units'] as $u) {
            $unitId = isset($u['existing']) ? ref_id('SELECT id FROM product_units WHERE product_id = ? AND unit_name = ?', [$productId, $u['existing']]) : 0;
            $post['unit_id'][] = (string)$unitId;
            $post['unit_name'][] = $u['name'];
            $post['unit_factor'][] = $u['factor'];
            $post['unit_price'][] = $u['price'];
            if (!empty($u['remove'])) {
                $post['unit_remove'][] = (string)$unitId;
            }
        }
    } else {
        $post = $in;
        if ($verb === 'update') {
            $post['id'] = ref_id($find[$entity], [$org, $step['target']]);
        }
    }

    file_put_contents($jobFile, json_encode([
        'user' => ['id' => $users[$step['as']], 'role' => $step['as'], 'organization_id' => $org],
        'module' => $module, 'action' => $action, 'post' => $post,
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
    $outcomes[] = [$i, $step['as'], $step['op'], $outcome, array_map(fn ($m) => str_replace($run, '{run}', $m), $outcome === 'rejected' ? $messages : [])];
    printf("%-3d %-14s %-17s %-9s %s\n", $i, $step['as'], $step['op'], $outcome, $outcome === 'rejected' ? implode(' | ', $messages) : '');
}
@unlink($jobFile);

// ---------------------------------------------------------- end state + fingerprint
$snapshot = master_data_snapshot(fn (string $sql, array $p) => ref_rows($sql, $p), $org, $run, array_flip($users));
$unknown = array_filter($outcomes, fn ($o) => $o[3] === 'unknown');

$fingerprint = [
    'about' => 'Legacy reference for B4 master data parity (tests/legacy_master_data_reference.php). Compared by platform/tests/Feature/MasterData/MasterDataParityTest.php.',
    'generated' => date('c'),
    'php' => PHP_VERSION,
    'scenario_sha1' => sha1_file($scenarioFile),
    'steps' => $outcomes,
    'snapshot' => $snapshot,
];
file_put_contents(BASE_PATH . '/tests/reference/legacy_master_data_fingerprint.json',
    json_encode($fingerprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");

echo "\nSteps: " . count($outcomes) . ', unknown outcomes: ' . count($unknown) . "\n";
foreach ($snapshot as $table => $rows) {
    echo str_pad($table, 15) . count($rows) . " rows\n";
}
echo "Wrote tests/reference/legacy_master_data_fingerprint.json\n";
exit($unknown ? 1 : 0);
