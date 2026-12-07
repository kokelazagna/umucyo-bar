<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // command-line only

// ============================================================================
// B10 legacy reference (DECISIONS.md P-051): writes the shared fixture
// (tests/parity/sync_snapshot.php) in a fresh organization, takes the
// sync/data snapshot of every role, pushes every queued item through the
// REAL legacy sync_process_one (one item per push, as offline.js does) with
// the session of its role, takes the snapshots again and the end state, and
// writes tests/reference/legacy_sync_fingerprint.json. The Laravel test
// SyncParityTest must match it.
//
// SAFETY: runs only against a database whose name ends in "_test"; its rows
// stay in that disposable test database.
//
// RUN (PHP 8.2, after the fixes Y1-Y3 of P-049):
//   $env:DB_HOST='127.0.0.1'; $env:DB_PORT='3307'; $env:DB_DATABASE='umucyo_live1011_test'
//   C:\xampp\php\php.exe tests\legacy_sync_reference.php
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
require_once BASE_PATH . '/app/Services/sync_service.php';
require_once BASE_PATH . '/tests/parity/sync_snapshot.php';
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

// ---------------------------------------------------------- fresh organization, one user per role, fixture
$run = 'r' . substr(bin2hex(random_bytes(4)), 0, 7);
$org = ref_insert('organizations', ['name' => "Sync Org $run", 'slug' => "sync-$run", 'status' => 'active']);
$users = [];
foreach (['owner', 'manager', 'cashier', 'stock_manager'] as $role) {
    $roleId = (int)(ref_rows('SELECT id FROM roles WHERE name = ?', [$role])[0]['id'] ?? 0);
    $users[$role] = ref_insert('users', ['organization_id' => $org, 'role_id' => $roleId, 'full_name' => ucfirst($role) . " $run",
        'username' => "sy_{$role}_$run", 'email' => "sy_{$role}_$run@example.test",
        'password_hash' => password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 'status' => 'active']);
}
sync_fixture('ref_insert', $org, $run, $users);
$as = function (string $role) use ($users, $org, $run): void {
    $_SESSION['user'] = ['id' => $users[$role], 'full_name' => ucfirst($role) . " $run", 'username' => "sy_{$role}_$run", 'role' => $role,
        'organization_id' => $org, 'organization_name' => "Sync Org $run"];
};
echo "Sync organization $org on database '$liveDb', run token $run\n";

$snapshots = function () use ($as, $conn, $run): array {
    $out = [];
    foreach (['owner', 'manager', 'cashier', 'stock_manager'] as $role) {
        $as($role);
        $out[$role] = sync_norm_snapshot(json_decode(json_encode(sync_snapshot($conn)), true), $run);
    }
    return $out;
};
$before = $snapshots();

// ---------------------------------------------------------- push every item alone
$raw = [];
foreach (sync_items() as [$role, $label, $type, $payload]) {
    $as($role);
    $item = ['client_id' => sync_client_id($label, $run), 'type' => $type, 'payload' => sync_resolve($payload, 'ref_rows', $org, $run, $today),
        'created_at' => SYNC_CREATED_AT];
    // what json_encode/json_decode of the HTTP body gives the controller
    $item = json_decode(json_encode($item), true);
    $raw[] = sync_process_batch([$item], (int)$users[$role], $role, $conn)[0];
}
$after = $snapshots();

$maps = sync_maps('ref_rows', $org, $users);
$seen = [];
$results = [];
foreach ($raw as $result) {
    $results[] = sync_norm_result(json_decode(json_encode($result), true), $run, $maps, $seen);
}
$fingerprint = [
    'about' => 'B10 offline sync parity reference (P-051), legacy sync_process_batch / sync_snapshot after Y1-Y3; written by tests/legacy_sync_reference.php',
    'fixture_sha1' => sha1_file(BASE_PATH . '/tests/parity/sync_snapshot.php'),
    'php' => PHP_VERSION,
    'snapshots_before' => $before,
    'results' => $results,
    'snapshots_after' => $after,
    'state' => sync_state('ref_rows', $org, $run, $today, $maps),
];
file_put_contents(BASE_PATH . '/tests/reference/legacy_sync_fingerprint.json',
    json_encode($fingerprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION) . "\n");
$counts = array_count_values(array_column($results, 'status'));
ksort($counts);
echo count($results) . ' items: ' . json_encode($counts) . "\n";
echo "Wrote tests/reference/legacy_sync_fingerprint.json\n";
