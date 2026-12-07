<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // command-line only
// ---------------------------------------------------------------------------
// Legacy admin fixes K1-K3 (DECISIONS.md P-054, B11 design proposal §8).
//   K1 the backup download exports only the session organization; no web restore (C5)
//   K2 an invalid user status is refused
//   K3 the last-owner check is locked (two owners changing each other at once)
// Drives the real backup model/service and the real user controller actions
// (tests/parity/legacy_action_runner.php, one child process per action) on a *_test database:
//   $env:DB_HOST='127.0.0.1'; $env:DB_PORT='3307'; $env:DB_DATABASE='umucyo_live1011_test'
//   C:\xampp\php\php.exe tests\legacy_admin_fixes_test.php
//
// SAFETY: refuses unless the connected database name ends in "_test". The rows it
// creates (two organizations tagged "LAF...") stay in that disposable test database.
// ---------------------------------------------------------------------------
define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('APP_DEBUG', false);

if (!preg_match('/_test$/', (string)(getenv('DB_DATABASE') ?: ''))) {
    fwrite(STDERR, "REFUSED: set DB_DATABASE to a database ending in _test.\n");
    exit(2);
}
require APP_PATH . '/config/connection.php';
$dbName = (string)(mysqli_fetch_row(mysqli_query($conn, 'SELECT DATABASE()'))[0] ?? '');
if (!str_ends_with($dbName, '_test')) {
    fwrite(STDERR, "REFUSED: '$dbName' is not a *_test database.\n");
    exit(2);
}
require APP_PATH . '/Helpers/php_helper.php';
require APP_PATH . '/Helpers/app_helper.php';
require APP_PATH . '/Middleware/auth.php';
require APP_PATH . '/Helpers/tenant_context.php';
require_once APP_PATH . '/Services/backup_service.php';
require_once APP_PATH . '/validators/user_validator.php';
date_default_timezone_set('Africa/Kigali');

function q(string $sql, array $p = []): array { global $conn; return executeQuery($sql, $p ?: null, $conn)['data'] ?? []; }
function v(string $sql, array $p = []) { $r = q($sql, $p); return $r ? array_values($r[0])[0] : null; }
function w(string $sql, array $p = []): int
{
    global $conn;
    $r = executeQuery($sql, $p, $conn);
    if (!$r['success']) { throw new RuntimeException($r['error'] . " in $sql"); }
    return (int)mysqli_insert_id($conn);
}

$pass = 0;
$fail = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS  ' : 'FAIL  ') . $name . ($ok || $detail === '' ? '' : " - $detail") . "\n";
}

$tag = 'LAF' . substr(bin2hex(random_bytes(3)), 0, 5);
$role = fn (string $name): int => (int)v('SELECT id FROM roles WHERE name = ?', [$name]);
$hash = password_hash('Secret123', PASSWORD_BCRYPT);

// Two organizations with known rows: A (exported) and B (must never appear).
$orgs = [];
foreach (['A', 'B'] as $x) {
    $org = w('INSERT INTO organizations (name, slug, status) VALUES (?, ?, ?)', ["$tag org $x", strtolower("$tag-$x"), 'active']);
    $cat = w('INSERT INTO categories (organization_id, name, status) VALUES (?, ?, ?)', [$org, "$tag cat $x", 'active']);
    $prod = w("INSERT INTO products (organization_id, category_id, product_code, name, base_unit, purchase_price, selling_price, quantity_in_stock, min_stock, status)
               VALUES (?, ?, ?, ?, 'bottle', 400, 1000, 0, 0, 'active')", [$org, $cat, "$tag-P$x", "$tag product $x"]);
    $unit = w("INSERT INTO product_units (product_id, unit_name, conversion_factor, selling_price, is_base) VALUES (?, 'bottle', 1, 1000, 1)", [$prod]);
    $area = w('INSERT INTO bar_areas (organization_id, name, sort_order, active) VALUES (?, ?, 1, 1)', [$org, "$tag area $x"]);
    $table = w('INSERT INTO bar_tables (area_id, code, capacity, active) VALUES (?, ?, 4, 1)', [$area, "$tag$x"]);
    $owner1 = w("INSERT INTO users (organization_id, role_id, full_name, username, email, password_hash, status) VALUES (?, ?, ?, ?, NULL, ?, 'active')",
        [$org, $role('owner'), "$tag owner one $x", strtolower("{$tag}o1$x"), $hash]);
    $owner2 = w("INSERT INTO users (organization_id, role_id, full_name, username, email, password_hash, status) VALUES (?, ?, ?, ?, NULL, ?, 'active')",
        [$org, $role('owner'), "$tag owner two $x", strtolower("{$tag}o2$x"), $hash]);
    $manager = w("INSERT INTO users (organization_id, role_id, full_name, username, email, password_hash, status) VALUES (?, ?, ?, ?, NULL, ?, 'active')",
        [$org, $role('manager'), "$tag manager $x", strtolower("{$tag}m$x"), $hash]);
    $orgs[$x] = compact('org', 'cat', 'prod', 'unit', 'area', 'table', 'owner1', 'owner2', 'manager');
}
$A = $orgs['A'];
$B = $orgs['B'];
$_SESSION['user'] = ['id' => $A['owner1'], 'full_name' => 'Admin fixes test', 'username' => 'laf', 'role' => 'owner',
    'organization_id' => $A['org'], 'organization_name' => ''];
echo "Database $dbName, organizations {$A['org']} (A) and {$B['org']} (B), tag $tag\n\n";

// ---------------------------------------------------------------- K1
echo "K1 organization export\n";
$tables = get_backup_table_names($conn);
check('K1 the export lists only known organization tables', !array_intersect($tables, ['schema_migrations', 'migrations', 'organization_user', 'platform_admins']));
check('K1 the export covers the tenant tables', count(array_intersect($tables, ['products', 'product_units', 'sales', 'sale_items', 'payments', 'audit_logs', 'bar_tables', 'users'])) === 8);
$ids = fn (string $t): array => array_map(fn ($r) => (int)$r['id'], get_all_table_rows($t, $conn)['data'] ?? []);
check('K1 products: A in, B out', in_array($A['prod'], $ids('products'), true) && !in_array($B['prod'], $ids('products'), true));
check('K1 product_units (child): A in, B out', in_array($A['unit'], $ids('product_units'), true) && !in_array($B['unit'], $ids('product_units'), true));
check('K1 bar_tables (child): A in, B out', in_array($A['table'], $ids('bar_tables'), true) && !in_array($B['table'], $ids('bar_tables'), true));
check('K1 organizations: only the session organization', $ids('organizations') === [$A['org']]);
check('K1 users: only members, and no password hash column', $ids('users') === [$A['owner1'], $A['owner2'], $A['manager']]
    && !array_key_exists('password_hash', get_all_table_rows('users', $conn)['data'][0] ?? ['password_hash' => 1]));
check('K1 row counts are the organization\'s', count_table_rows('products', $conn) === 1 && count_table_rows('bar_tables', $conn) === 1);
// (The guards let this test also run, and fail, on the code before K1.)
$export = function_exists('build_organization_export') ? build_organization_export('laf', $conn) : ['zip' => ''];
check('K1 the export is a ZIP with a README and one CSV per table', str_starts_with($export['zip'], "PK\x03\x04")
    && str_contains($export['zip'], 'README.txt') && substr_count($export['zip'], ".csv") >= 2 * count($tables));
check('K1 the export contains A and never B', str_contains($export['zip'], "$tag product A") && !str_contains($export['zip'], "$tag product B")
    && !str_contains($export['zip'], "$tag org B"));
check('K1 the export contains no password hash', !str_contains($export['zip'], '$2y$'));

$jobDir = sys_get_temp_dir() . '/laf_' . $tag;
@mkdir($jobDir);
$n = 0;
function job_file(array $job): string
{
    global $jobDir, $n;
    $file = $jobDir . '/job' . (++$n) . '.json';
    file_put_contents($file, json_encode($job));
    return $file;
}
function job_cmd(string $file): string
{
    return escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(BASE_PATH . '/tests/parity/legacy_action_runner.php') . ' ' . escapeshellarg($file);
}
function run_job(array $job): array
{
    $out = (string)shell_exec(job_cmd(job_file($job)) . ' 2>&1');
    $lines = array_values(array_filter(explode("\n", trim($out))));
    return json_decode((string)end($lines), true) ?? ['raw' => $out];
}
$as = fn (int $user, string $r = 'owner') => ['id' => $user, 'role' => $r, 'organization_id' => $A['org']];
$flash = fn (array $res): string => implode(' | ', array_map(fn ($f) => (string)($f['message'] ?? $f[1] ?? json_encode($f)), (array)($res['flash'] ?? [])));

$productRows = (int)v('SELECT COUNT(*) FROM products');
$restore = run_job(['user' => $as($A['owner1']), 'module' => 'backup', 'action' => 'restore', 'post' => ['confirm' => 'RESTORE']]);
check('K1 the web restore is refused with the platform message', str_contains($flash($restore), 'Restoring a database is a platform operation. Contact the platform administrator.'), json_encode($restore));
check('K1 a refused restore changes nothing', (int)v('SELECT COUNT(*) FROM products') === $productRows);

// ---------------------------------------------------------------- K2
echo "\nK2 user status\n";
$roles = [];
foreach (q('SELECT id, name FROM roles') as $r) { $roles[(int)$r['id']] = $r['name']; }
$form = ['full_name' => 'Valid Name', 'username' => 'valid.user', 'email' => '', 'phone' => '', 'role_id' => $role('cashier'), 'status' => 'banned'];
check('K2 validate_user refuses an unknown status', in_array('Choose a valid status.', validate_user($form, '', '', ['id' => 1], $roles), true));
$form['status'] = 'inactive';
check('K2 validate_user accepts inactive', validate_user($form, '', '', ['id' => 1], $roles) === []);
$update = fn (int $id, array $over = []) => array_merge(['id' => $id, 'full_name' => "$tag manager A", 'username' => strtolower("{$tag}mA"),
    'email' => '', 'phone' => '', 'role_id' => $role('manager'), 'status' => 'active', 'password' => '', 'password2' => ''], $over);
$res = run_job(['user' => $as($A['owner1']), 'module' => 'user', 'action' => 'update', 'post' => $update($A['manager'], ['status' => 'banned'])]);
check('K2 the update form shows "Choose a valid status."', in_array('Choose a valid status.', $res['errors'] ?? [], true), json_encode($res));
check('K2 the stored status is unchanged', v('SELECT status FROM users WHERE id = ?', [$A['manager']]) === 'active');

// ---------------------------------------------------------------- K3
echo "\nK3 last active owner\n";
$res = run_job(['user' => $as($A['owner1']), 'module' => 'user', 'action' => 'toggle', 'post' => ['id' => $A['owner2']]]);
check('K3 an owner may deactivate another owner', v('SELECT status FROM users WHERE id = ?', [$A['owner2']]) === 'inactive', $flash($res));
$res = run_job(['user' => $as($A['manager']), 'module' => 'user', 'action' => 'toggle', 'post' => ['id' => $A['owner1']]]);
check('K3 the last active owner cannot be deactivated', str_contains($flash($res), 'You cannot deactivate the last active owner.')
    && v('SELECT status FROM users WHERE id = ?', [$A['owner1']]) === 'active', $flash($res));
$res = run_job(['user' => $as($A['manager']), 'module' => 'user', 'action' => 'update', 'post' => $update($A['owner1'],
    ['full_name' => "$tag owner one A", 'username' => strtolower("{$tag}o1A"), 'role_id' => $role('manager')])]);
check('K3 the last active owner cannot be demoted', in_array('There must always be at least one active owner.', $res['errors'] ?? [], true)
    && (int)v('SELECT role_id FROM users WHERE id = ?', [$A['owner1']]) === $role('owner'), json_encode($res));
$res = run_job(['user' => $as($A['owner1']), 'module' => 'user', 'action' => 'toggle', 'post' => ['id' => $A['owner2']]]);
check('K3 an owner may activate another owner again', v('SELECT status FROM users WHERE id = ?', [$A['owner2']]) === 'active', $flash($res));

// Two owners deactivating each other at the same moment: one active owner must remain.
$rounds = 20;
$kept = 0;
for ($i = 0; $i < $rounds; $i++) {
    w("UPDATE users SET status = 'active' WHERE id IN (?, ?)", [$A['owner1'], $A['owner2']]);
    $procs = [];
    foreach ([[$A['owner1'], $A['owner2']], [$A['owner2'], $A['owner1']]] as [$actor, $target]) {
        $file = job_file(['user' => $as($actor), 'module' => 'user', 'action' => 'toggle', 'post' => ['id' => $target]]);
        $procs[] = proc_open(job_cmd($file), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $procs[count($procs) - 1] = [$procs[count($procs) - 1], $pipes];
    }
    foreach ($procs as [$proc, $pipes]) {
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        proc_close($proc);
    }
    $active = (int)v("SELECT COUNT(*) FROM users WHERE id IN (?, ?) AND status = 'active'", [$A['owner1'], $A['owner2']]);
    $kept += $active >= 1 ? 1 : 0;
}
check("K3 two owners deactivating each other at once keep one active owner ($rounds rounds)", $kept === $rounds, "$kept of $rounds rounds kept an owner");
w("UPDATE users SET status = 'active' WHERE id IN (?, ?)", [$A['owner1'], $A['owner2']]);

array_map('unlink', glob($jobDir . '/*.json') ?: []);
@rmdir($jobDir);
echo "----------------------------------------------\n";
echo "Passed: $pass   Failed: $fail\n";
exit($fail === 0 ? 0 : 1);
