<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // command-line only

// ============================================================================
// Legacy REFERENCE run for B11 users and the audit viewer.
//
// Replays tests/parity/admin_scenario.json through the REAL legacy user
// controller (one child process per action: tests/parity/legacy_action_runner.php)
// in a FRESH organization with an owner, manager, cashier and stock manager,
// then runs the audit searches with the real search_audit_logs() and writes
// tests/reference/legacy_admin_fingerprint.json: every step's outcome
// (accepted / rejected + messages / forbidden), which passwords verify, the
// normalized users and audit rows (tests/parity/admin_snapshot.php) and every
// audit search result. AdminParityTest replays the same scenario through /api/v1.
//
// SAFETY: runs only against a database whose name ends in "_test". The legacy
// controllers commit their own writes, so the fresh organization's rows stay in
// that (disposable) test database.
//
// RUN (PHP 8.2 or 8.4), after the legacy fixes K1-K3:
//   $env:DB_HOST='127.0.0.1'; $env:DB_PORT='3307'; $env:DB_DATABASE='umucyo_live1011_test'
//   C:\xampp\php\php.exe tests\legacy_admin_reference.php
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
require_once BASE_PATH . '/app/Helpers/app_helper.php';
require_once BASE_PATH . '/app/Middleware/auth.php';
require_once BASE_PATH . '/app/Helpers/tenant_context.php';
require_once BASE_PATH . '/app/Models/audit_model.php';
require_once BASE_PATH . '/tests/parity/admin_snapshot.php';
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

// ---------------------------------------------------------- fresh organization
$run = 'p' . substr(bin2hex(random_bytes(4)), 0, 7);
executeQuery('INSERT INTO organizations (name, slug, status) VALUES (?, ?, ?)', ["Parity Org $run", "parity-$run", 'active'], $conn);
$org = (int)mysqli_insert_id($conn);
$roleIds = [];
foreach (ref_rows('SELECT id, name FROM roles') as $r) {
    $roleIds[$r['name']] = (int)$r['id'];
}
$users = [];
$fixtureUsernames = [];
foreach (['owner', 'manager', 'cashier', 'stock_manager'] as $role) {
    $fixtureUsernames[$role] = "par_{$role}_$run";
    executeQuery('INSERT INTO users (organization_id, role_id, full_name, username, email, password_hash, status) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$org, $roleIds[$role], "Parity $role", $fixtureUsernames[$role], "par_{$role}_$run@example.test", password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 'active'], $conn);
    $users[$role] = (int)mysqli_insert_id($conn);
}
echo "Parity organization $org on database '$liveDb', run token $run\n";

$userId = function (string $username) use ($org): int {
    return (int)(ref_rows('SELECT id FROM users WHERE organization_id = ? AND username = ?', [$org, $username])[0]['id'] ?? 0);
};

// ---------------------------------------------------------- scenario
$scenarioFile = BASE_PATH . '/tests/parity/admin_scenario.json';
$scenario = json_decode((string)file_get_contents($scenarioFile), true);

$jobFile = tempnam(sys_get_temp_dir(), 'parity');
$outcomes = [];
foreach ($scenario['steps'] as $i => $step) {
    $step = admin_fill($step, $run, $fixtureUsernames);
    [, $verb] = explode('.', $step['op']);
    $post = [];
    if ($verb === 'toggle') {
        $post = ['id' => $userId($step['target'])];
    } else {
        $post = $step['input'];
        $post['role_id'] = $roleIds[$post['role']] ?? 999;
        unset($post['role']);
        if ($verb === 'update') {
            $post['id'] = $userId($step['target']);
        }
    }

    file_put_contents($jobFile, json_encode([
        'user' => ['id' => $users[$step['as']], 'role' => $step['as'], 'organization_id' => $org],
        'module' => 'user', 'action' => $verb, 'post' => $post,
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
    $outcomes[] = [$i, $step['as'], $step['op'], $outcome, array_map(fn ($m) => admin_norm($m, $run), $outcome === 'rejected' ? $messages : [])];
    printf("%-3d %-9s %-12s %-9s %s\n", $i, $step['as'], $step['op'], $outcome, $outcome === 'rejected' ? implode(' | ', $messages) : '');
}
@unlink($jobFile);

// ---------------------------------------------------------- passwords, end state, audit searches
$passwords = [];
foreach ($scenario['passwords'] as [$username, $password]) {
    $username = admin_fill($username, $run, $fixtureUsernames);
    $hash = (string)(ref_rows('SELECT password_hash FROM users WHERE username = ?', [$username])[0]['password_hash'] ?? '');
    $passwords[] = [admin_norm($username, $run), $password, password_verify($password, $hash)];
}

$snapshot = admin_snapshot(fn (string $sql, array $p) => ref_rows($sql, $p), $org, $run, array_flip($users));

$_SESSION['user'] = ['id' => $users['owner'], 'full_name' => 'Parity owner', 'username' => $fixtureUsernames['owner'],
    'role' => 'owner', 'organization_id' => $org, 'organization_name' => ''];
$usernames = [];
foreach (ref_rows('SELECT id, username FROM users WHERE organization_id = ?', [$org]) as $row) {
    $usernames[(int)$row['id']] = admin_norm($row['username'], $run);
}
$searches = [];
foreach ($scenario['audit_searches'] as $filter) {
    $filter = admin_fill($filter, $run, $fixtureUsernames);
    $f = ['action' => (string)($filter['action'] ?? ''), 'user' => isset($filter['user']) ? $userId($filter['user']) : 0,
          'from' => (string)($filter['from'] ?? ''), 'to' => (string)($filter['to'] ?? '')];
    $searches[] = admin_audit_result(search_audit_logs($f, 1, 15, $conn)['data'], $run, $usernames);
}
$actions = array_values(array_filter(array_column(get_audit_actions($conn), 'action'), fn ($a) => !in_array($a, ADMIN_SESSION_EVENTS, true)));

$unknown = array_filter($outcomes, fn ($o) => $o[3] === 'unknown');
$fingerprint = [
    'about' => 'Legacy reference for B11 users and audit viewer parity (tests/legacy_admin_reference.php). Compared by platform/tests/Feature/Admin/AdminParityTest.php.',
    'generated' => date('c'),
    'php' => PHP_VERSION,
    'scenario_sha1' => sha1_file($scenarioFile),
    'steps' => $outcomes,
    'passwords' => $passwords,
    'snapshot' => $snapshot,
    'audit_searches' => $searches,
    'audit_actions' => $actions,
];
file_put_contents(BASE_PATH . '/tests/reference/legacy_admin_fingerprint.json',
    json_encode($fingerprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");

echo "\nSteps: " . count($outcomes) . ', unknown outcomes: ' . count($unknown) . "\n";
echo 'Users: ' . count($snapshot['users']) . ', audit rows: ' . count($snapshot['audit_logs']) . ', searches: '
    . implode('/', array_map('count', $searches)) . "\n";
echo "Wrote tests/reference/legacy_admin_fingerprint.json\n";
exit($unknown ? 1 : 0);
