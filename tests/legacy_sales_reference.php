<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // command-line only

// ============================================================================
// B7 legacy reference: replays tests/parity/sales_scenario.json through the
// REAL legacy controllers (pos/checkout, sale/cancel and the B4–B6 actions),
// one child process per action (tests/parity/legacy_action_runner.php), in a
// fresh organization, and writes tests/reference/legacy_sales_fingerprint.json:
// every step's outcome plus the normalized end state
// (tests/parity/sales_snapshot.php). The Laravel test SalesParityTest must
// match it.
//
// A checkout "key" plays the POS form token: the runner's session holds it
// until a checkout succeeds (pos_controller.php:149), like a POS page that is
// not reloaded. table.bill writes the shared fixture (sales_table_bill).
// sale.cancel preloads app/Models/table_model.php (finding F7, see below).
//
// SAFETY: runs only against a database whose name ends in "_test". The
// legacy controllers commit their own writes, so the fresh organization's
// rows stay in that (disposable) test database.
//
// RUN (PHP 8.2, the legacy writer P-020):
//   $env:DB_HOST='127.0.0.1'; $env:DB_PORT='3307'; $env:DB_DATABASE='umucyo_live1011_test'
//   C:\xampp\php\php.exe tests\legacy_sales_reference.php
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
require_once BASE_PATH . '/tests/parity/sales_snapshot.php';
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
        throw new RuntimeException('Query failed: ' . $sql . ' / ' . mysqli_error($conn));
    }
    return $r['data'] ?? [];
}
function ref_id(string $sql, array $params): int
{
    $rows = ref_rows($sql, $params);
    return $rows ? (int)array_values($rows[0])[0] : 0;
}
function ref_insert(string $sql, array $params): int
{
    global $conn;
    $r = executeQuery($sql, $params, $conn);
    if (!$r['success']) {
        throw new RuntimeException('Insert failed: ' . $sql . ' / ' . mysqli_error($conn));
    }
    return (int)mysqli_insert_id($conn);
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
$scenarioFile = BASE_PATH . '/tests/parity/sales_scenario.json';
$scenario = json_decode((string)file_get_contents($scenarioFile), true);
$find = [
    'category' => 'SELECT id FROM categories WHERE organization_id = ? AND name = ?',
    'product'  => 'SELECT id FROM products WHERE organization_id = ? AND name = ?',
    'customer' => 'SELECT id FROM customers WHERE organization_id = ? AND full_name = ?',
    'supplier' => 'SELECT id FROM suppliers WHERE organization_id = ? AND name = ?',
];
$purchaseId = fn (int $n) => (int)(ref_rows('SELECT id FROM purchases WHERE organization_id = ? ORDER BY id', [$org])[$n - 1]['id'] ?? 0);
$productId = fn (string $name) => $name === '' ? 0 : ref_id($find['product'], [$org, $name]);
$unitId = fn (string $product, string $unit) => $unit === '' ? 0
    : ref_id('SELECT id FROM product_units WHERE product_id = ? AND unit_name = ?', [$productId($product), $unit]);
$saleId = fn (int $n) => (int)(ref_rows('SELECT id FROM sales WHERE organization_id = ? ORDER BY id', [$org])[$n - 1]['id'] ?? 0);
$latestSession = fn () => ref_id('SELECT COALESCE(MAX(id), 0) FROM cash_sessions WHERE organization_id = ?', [$org]);
$usedKeys = [];

$jobFile = tempnam(sys_get_temp_dir(), 'parity');
$outcomes = [];
foreach ($scenario['steps'] as $i => $step) {
    $step = inventory_purchasing_fill($step, $run, $today, $tomorrow);
    [$entity, $verb] = explode('.', $step['op']);
    $in = $step['input'] ?? [];
    $session = [];

    if ($entity === 'table') {
        sales_table_bill(fn (string $sql, array $p) => ref_rows($sql, $p), 'ref_insert', fn (string $sql, array $p) => ref_rows($sql, $p),
            $org, $users[$step['as']], $run, $in['product']);
        $outcomes[] = [$i, $step['as'], $step['op'], 'accepted', []];
        printf("%-3d %-14s %-17s %-9s\n", $i, $step['as'], $step['op'], 'accepted');
        continue;
    }

    $module = $entity === 'stock' ? 'stock' : $entity;
    $action = $verb === 'adjust' ? 'store' : $verb;
    if ($entity === 'sale' && $verb === 'checkout') {
        $module = 'pos';
        $post = ['checkout_token' => $in['key'], 'product_id' => [], 'unit_id' => [], 'quantity' => [],
                 'pay_method' => [], 'pay_amount' => [], 'pay_ref' => [], 'discount' => $in['discount'] ?? '0',
                 'customer_id' => match ($in['customer'] ?? '') { '' => '0', '__other__' => '__other__', default => (string)ref_id($find['customer'], [$org, $in['customer']]) },
                 'customer_other' => $in['customer_other'] ?? ''];
        if (!empty($in['override'])) {
            $post['override_limit'] = '1';
        }
        foreach ($in['items'] as $line) {
            $post['product_id'][] = (string)$productId($line['product']);
            $post['unit_id'][] = (string)$unitId($line['unit_of'] ?? $line['product'], $line['unit']);
            $post['quantity'][] = $line['quantity'];
        }
        foreach ($in['payments'] as $pay) {
            $post['pay_method'][] = $pay['method'];
            $post['pay_amount'][] = $pay['amount'];
            $post['pay_ref'][] = $pay['reference'];
        }
        // The POS page set this token; it is gone once a checkout with it succeeded.
        if (!isset($usedKeys[$in['key']])) {
            $session['pos_token'] = $in['key'];
        }
    } elseif ($entity === 'sale') {
        $post = ['id' => (string)$saleId($step['sale'])] + $in;
    } elseif ($entity === 'stock') {
        $post = ['product_id' => (string)$productId($in['product']), 'unit_id' => (string)$unitId($in['product'], $in['unit']),
                 'quantity' => $in['quantity'], 'type' => $in['type'], 'direction' => $in['direction'], 'reason' => $in['reason']];
    } elseif ($entity === 'purchase' && $verb === 'store') {
        $post = ['supplier_id' => (string)ref_id($find['supplier'], [$org, $in['supplier']]), 'supplier_other' => '',
                 'purchase_date' => $in['purchase_date'], 'notes' => $in['notes'], 'amount_paid' => $in['amount_paid'], 'payment_method' => $in['payment_method'],
                 'product_id' => [], 'unit_id' => [], 'quantity' => [], 'unit_cost' => []];
        foreach ($in['items'] as $line) {
            $post['product_id'][] = (string)$productId($line['product']);
            $post['unit_id'][] = (string)$unitId($line['product'], $line['unit']);
            $post['quantity'][] = $line['quantity'];
            $post['unit_cost'][] = $line['unit_cost'];
        }
    } elseif ($entity === 'purchase') {
        $post = ['id' => (string)$purchaseId($step['purchase'])] + $in;
    } elseif ($entity === 'cash') {
        $post = $in + ($verb === 'open' ? [] : ['id' => (string)$latestSession()]);
    } elseif ($entity === 'debt') {
        $post = ['customer_id' => (string)ref_id($find['customer'], [$org, $in['customer']])] + $in;
        unset($post['customer']);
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
        // sale/cancel of a table bill calls reopen_table_session()/set_table_status(), but
        // sale_controller.php never loads table_model.php (B7 finding F7: fatal error,
        // rolled back). Preloading measures the intended legacy behaviour (as in B5).
        'module' => $module, 'action' => $action, 'post' => $post, 'session' => $session,
        'preload' => $entity === 'sale' && $verb === 'cancel' ? ['app/Models/table_model.php'] : [],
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

    if ($module === 'pos') {
        $json = $result['json'] ?? null;
        $messages = [];
        $outcome = match (true) {
            $result['code'] === 403 => 'forbidden',
            $result['code'] === 409 => 'conflict',
            is_array($json) && ($json['ok'] ?? false) === true => 'accepted',
            is_array($json) && isset($json['message']) => 'rejected',
            default => 'unknown',
        };
        if ($outcome === 'rejected') {
            $messages = [$json['message']];
        }
        if ($outcome === 'accepted') {
            $usedKeys[$in['key']] = true;
        }
    } else {
        $danger = [];
        $success = false;
        foreach ($result['flash'] as $f) {
            if ($f['type'] === 'danger') { $danger[] = $f['message']; }
            if ($f['type'] === 'success') { $success = true; }
        }
        $messages = array_values(array_unique(array_merge($danger, $result['errors'])));
        sort($messages);
        $outcome = $result['code'] === 403 ? 'forbidden' : ($messages ? 'rejected' : ($success ? 'accepted' : 'unknown'));
    }
    $outcomes[] = [$i, $step['as'], $step['op'], $outcome,
        array_map(fn ($m) => str_replace($run, '{run}', $m), $outcome === 'rejected' ? $messages : [])];
    printf("%-3d %-14s %-17s %-9s %s\n", $i, $step['as'], $step['op'], $outcome, $outcome === 'rejected' ? implode(' | ', $messages) : '');
}
@unlink($jobFile);

// ---------------------------------------------------------- end state, fingerprint
$snapshot = sales_snapshot(fn (string $sql, array $p) => ref_rows($sql, $p), $org, $run, $today, array_flip($users));
$unknown = array_filter($outcomes, fn ($o) => $o[3] === 'unknown');
$fingerprint = [
    'about' => 'Legacy reference for B7 sales parity (tests/legacy_sales_reference.php). Compared by platform/tests/Feature/Sales/SalesParityTest.php.',
    'generated' => date('c'),
    'php' => PHP_VERSION,
    'scenario_sha1' => sha1_file($scenarioFile),
    'steps' => $outcomes,
    'snapshot' => $snapshot,
];
file_put_contents(BASE_PATH . '/tests/reference/legacy_sales_fingerprint.json',
    json_encode($fingerprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
echo "\nOrganization $org: " . count($outcomes) . ' steps, ' . count($unknown) . " unknown outcome(s).\n";
echo "Wrote tests/reference/legacy_sales_fingerprint.json\n";
exit($unknown ? 1 : 0);
