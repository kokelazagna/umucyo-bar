<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // command-line only

// ============================================================================
// B8 legacy reference: replays tests/parity/tables_scenario.json through the
// REAL legacy controllers (table/*, settings/area*, settings/table* and the
// B4–B6 actions), one child process per action
// (tests/parity/legacy_action_runner.php), in a fresh organization, and
// writes tests/reference/legacy_tables_fingerprint.json: every step's
// outcome plus the normalized end state (tests/parity/tables_snapshot.php).
// The Laravel test TablesParityTest must match it.
//
// Every table form carries its one-time token (table_tokens, as the page
// sets it). A settle "key" plays the table_settle token: once a settle with
// it succeeded, the token is gone (the page was not reloaded), so a resend is
// "That form was already submitted" = conflict, as the API's 409 (P-033).
// A flash "warning" that is not that message is the partial-payment success.
// fixture writes the same rows on both sides (tables_fixture).
//
// SAFETY: runs only against a database whose name ends in "_test". The
// legacy controllers commit their own writes, so the fresh organization's
// rows stay in that (disposable) test database.
//
// RUN (PHP 8.2, the legacy writer P-020):
//   $env:DB_HOST='127.0.0.1'; $env:DB_PORT='3307'; $env:DB_DATABASE='umucyo_live1011_test'
//   C:\xampp\php\php.exe tests\legacy_tables_reference.php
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
require_once BASE_PATH . '/tests/parity/tables_snapshot.php';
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
    return is_array($r['data'] ?? null) ? $r['data'] : [];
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
$scenarioFile = BASE_PATH . '/tests/parity/tables_scenario.json';
$scenario = json_decode((string)file_get_contents($scenarioFile), true);
$find = [
    'category' => 'SELECT id FROM categories WHERE organization_id = ? AND name = ?',
    'product'  => 'SELECT id FROM products WHERE organization_id = ? AND name = ?',
    'customer' => 'SELECT id FROM customers WHERE organization_id = ? AND full_name = ?',
    'supplier' => 'SELECT id FROM suppliers WHERE organization_id = ? AND name = ?',
    'area'     => 'SELECT id FROM bar_areas WHERE organization_id = ? AND name = ?',
    'table'    => 'SELECT t.id FROM bar_tables t JOIN bar_areas a ON a.id = t.area_id WHERE a.organization_id = ? AND t.code = ?',
];
$purchaseId = fn (int $n) => (int)(ref_rows('SELECT id FROM purchases WHERE organization_id = ? ORDER BY id', [$org])[$n - 1]['id'] ?? 0);
$productId = fn (string $name) => $name === '' ? 0 : ref_id($find['product'], [$org, $name]);
$unitId = fn (string $product, string $unit) => $unit === '' ? 0
    : ref_id('SELECT id FROM product_units WHERE product_id = ? AND unit_name = ?', [$productId($product), $unit]);
$tabId = fn (int $n) => (int)(ref_rows('SELECT id FROM table_sessions WHERE organization_id = ? ORDER BY id', [$org])[$n - 1]['id'] ?? 0);
$itemId = fn (int $tab, int $n) => (int)(ref_rows('SELECT oi.id FROM order_items oi JOIN orders o ON o.id = oi.order_id
                                                     WHERE o.organization_id = ? AND o.table_session_id = ? ORDER BY oi.id', [$org, $tabId($tab)])[$n - 1]['id'] ?? 0);
$lineId = fn (int $n) => (int)(ref_rows('SELECT i.id FROM sale_items i JOIN sales s ON s.id = i.sale_id WHERE s.organization_id = ? ORDER BY i.id', [$org])[$n - 1]['id'] ?? 0);
$latestSession = fn () => ref_id('SELECT COALESCE(MAX(id), 0) FROM cash_sessions WHERE organization_id = ?', [$org]);
$waiterId = fn (string $w) => match ($w) { '' => 0, 'ghost' => 2147483000, default => $users[$w] };
$usedKeys = [];
const TABLE_ACTIONS = ['open' => ['open', 'table_open'], 'add' => ['addItem', 'table_add'], 'update' => ['updateItem', 'table_update'],
    'remove' => ['removeItem', 'table_update'], 'clear' => ['clearDraft', 'table_update'], 'serve' => ['serve', 'table_serve'],
    'void' => ['void', 'table_void'], 'settle' => ['settle', 'table_settle'], 'transfer' => ['transfer', 'table_transfer'],
    'merge' => ['merge', 'table_merge'], 'close' => ['close', 'table_close']];
const DUPLICATE_FORM = 'That form was already submitted. Reload the page and check the latest state.';

$jobFile = tempnam(sys_get_temp_dir(), 'parity');
$outcomes = [];
foreach ($scenario['steps'] as $i => $step) {
    $step = inventory_purchasing_fill($step, $run, $today, $tomorrow);
    [$entity, $verb] = array_pad(explode('.', $step['op']), 2, '');
    $in = $step['input'] ?? [];
    $session = [];

    if ($entity === 'fixture') {
        tables_fixture(fn (string $sql, array $p) => ref_rows($sql, $p), $org, $in['what'], $in['name']);
        $outcomes[] = [$i, $step['as'], $step['op'], 'accepted', []];
        printf("%-3d %-14s %-17s %-9s\n", $i, $step['as'], $step['op'], 'accepted');
        continue;
    }

    $module = $entity;
    $action = $verb;
    if ($entity === 'tab') {
        $module = 'table';
        [$action, $tokenName] = TABLE_ACTIONS[$verb];
        $token = bin2hex(random_bytes(8));
        $post = ['session_id' => (string)($verb === 'open' ? 0 : $tabId($step['tab']))];
        switch ($verb) {
            case 'open':
                $post = ['table_id' => (string)ref_id($find['table'], [$org, $in['table']]), 'waiter_id' => (string)$waiterId($in['waiter'])];
                break;
            case 'add':
                $post['product_unit'] = $productId($in['product']) . ':' . $unitId($in['unit_of'] ?? $in['product'], $in['unit']);
                $post['quantity'] = $in['quantity'];
                break;
            case 'update':
            case 'remove':
                $post['item_id'] = (string)$itemId($step['tab'], $step['item']);
                $post['quantity'] = $in['quantity'] ?? '0';
                break;
            case 'void':
                $post['sale_item_id'] = (string)$lineId($in['line']);
                $post['reason'] = $in['reason'];
                break;
            case 'transfer':
                $post['target_table_id'] = (string)ref_id($find['table'], [$org, $in['table']]);
                $post['reason'] = $in['reason'];
                break;
            case 'merge':
                $post['source_session_id'] = (string)$tabId($in['source']);
                $post['reason'] = $in['reason'];
                break;
            case 'settle':
                $post += ['cash_amount' => '', 'momo_amount' => '', 'momo_ref' => '', 'bank_amount' => '', 'bank_ref' => '',
                          'discount' => $in['discount'] ?? '0', 'customer_other' => $in['customer_other'] ?? '',
                          'customer_id' => match ($in['customer'] ?? '') { '' => '0', '__other__' => '__other__', default => (string)ref_id($find['customer'], [$org, $in['customer']]) }];
                foreach ($in['payments'] as $pay) {
                    [$amount, $ref] = match ($pay['method']) { 'cash' => ['cash_amount', null], 'mobile_money' => ['momo_amount', 'momo_ref'], 'bank' => ['bank_amount', 'bank_ref'] };
                    $post[$amount] = $pay['amount'];
                    if ($ref !== null) {
                        $post[$ref] = $pay['reference'];
                    }
                }
                if (!empty($in['override'])) {
                    $post['override_limit'] = '1';
                }
                $token = $in['key'];
                break;
        }
        $post['token'] = $token;
        // The page set this token; a settle key is gone once a settle with it succeeded.
        if (!isset($usedKeys[$token])) {
            $session['table_tokens'] = [$tokenName => $token];
        }
    } elseif ($entity === 'area' || $entity === 'tablecfg') {
        $module = 'settings';
        $action = ($entity === 'area' ? 'area' : 'table') . ucfirst($verb);
        $post = $in;
        if ($entity === 'tablecfg') {
            $post['area_id'] = (string)ref_id($find['area'], [$org, $in['area']]);
            unset($post['area']);
            if ($verb === 'update') {
                $post['id'] = (string)ref_id($find['table'], [$org, $step['table']]);
            }
        } elseif ($verb === 'update') {
            $post['id'] = (string)ref_id($find['area'], [$org, $step['area']]);
        }
        if (($post['active'] ?? null) === '') {
            unset($post['active']);
        }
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
        'module' => $module, 'action' => $action, 'post' => $post, 'session' => $session,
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
    $duplicate = false;
    foreach ($result['flash'] as $f) {
        if ($f['type'] === 'danger') { $danger[] = $f['message']; }
        if ($f['type'] === 'success') { $success = true; }
        if ($f['type'] === 'warning') {
            $f['message'] === DUPLICATE_FORM ? $duplicate = true : $success = true; // the other warning: a partial payment was recorded
        }
    }
    $messages = array_values(array_unique(array_merge($danger, $result['errors'])));
    sort($messages);
    $outcome = match (true) {
        $result['code'] === 403 => 'forbidden',
        $duplicate => 'conflict',
        (bool)$messages => 'rejected',
        $success => 'accepted',
        default => 'unknown',
    };
    if ($entity === 'tab' && $verb === 'settle' && $outcome === 'accepted') {
        $usedKeys[$in['key']] = true;
    }
    $maps = tables_ordinals(fn (string $sql, array $p) => ref_rows($sql, $p), $org);
    $outcomes[] = [$i, $step['as'], $step['op'], $outcome,
        $outcome === 'rejected' ? array_map(fn ($m) => tables_norm_text($m, $maps, $run, $today), $messages) : []];
    printf("%-3d %-14s %-17s %-9s %s\n", $i, $step['as'], $step['op'], $outcome, $outcome === 'rejected' ? implode(' | ', $messages) : '');
}
@unlink($jobFile);

// ---------------------------------------------------------- end state, fingerprint
$snapshot = tables_snapshot(fn (string $sql, array $p) => ref_rows($sql, $p), $org, $run, $today, array_flip($users));
$unknown = array_filter($outcomes, fn ($o) => $o[3] === 'unknown');
$fingerprint = [
    'about' => 'Legacy reference for B8 tables parity (tests/legacy_tables_reference.php). Compared by platform/tests/Feature/Tables/TablesParityTest.php.',
    'generated' => date('c'),
    'php' => PHP_VERSION,
    'scenario_sha1' => sha1_file($scenarioFile),
    'steps' => $outcomes,
    'snapshot' => $snapshot,
];
file_put_contents(BASE_PATH . '/tests/reference/legacy_tables_fingerprint.json',
    json_encode($fingerprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
echo "\nOrganization $org: " . count($outcomes) . ' steps, ' . count($unknown) . " unknown outcome(s).\n";
echo "Wrote tests/reference/legacy_tables_fingerprint.json\n";
exit($unknown ? 1 : 0);
