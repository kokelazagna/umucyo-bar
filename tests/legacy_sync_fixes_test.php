<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // command-line only
// ---------------------------------------------------------------------------
// Legacy offline sync fixes Y1-Y3 (DECISIONS.md P-049, B10 design proposal §8).
// Drives the real sync service (sync_process_one, sync_snapshot) on a *_test database:
//   $env:DB_HOST='127.0.0.1'; $env:DB_PORT='3307'; $env:DB_DATABASE='umucyo_live1011_test'
//   C:\xampp\php\php.exe tests\legacy_sync_fixes_test.php
//
// SAFETY: refuses unless the connected database name ends in "_test". The
// service functions commit their own transactions, so the rows it creates
// (tagged "LSF...") stay in that disposable test database.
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
require APP_PATH . '/Helpers/tenant_context.php';
foreach (['audit', 'cash', 'stock', 'product', 'settings', 'table', 'sale', 'expense', 'sync'] as $service) {
    require_once APP_PATH . "/Services/{$service}_service.php";
}
date_default_timezone_set('Africa/Kigali');

function q(string $sql, array $p = []): array { global $conn; return executeQuery($sql, $p, $conn)['data'] ?? []; }
function v(string $sql, array $p = []) { $r = q($sql, $p); return $r ? array_values($r[0])[0] : null; }

$pass = 0;
$fail = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS  ' : 'FAIL  ') . $name . ($ok || $detail === '' ? '' : " - $detail") . "\n";
}

$userId = 1;
$org = (int)v('SELECT organization_id FROM users WHERE id = 1');
function as_role(string $role): void
{
    global $userId, $org;
    $_SESSION['user'] = ['id' => $userId, 'full_name' => 'Sync fixes test', 'username' => 'lsf', 'role' => $role,
        'organization_id' => $org, 'organization_name' => ''];
}
as_role('owner');
$tag = 'LSF' . substr(bin2hex(random_bytes(3)), 0, 5);
echo "Database $dbName, organization $org, tag $tag\n\n";

$category = (int)v('SELECT id FROM categories WHERE organization_id = ? ORDER BY id LIMIT 1', [$org]);
$productId = create_product(['category_id' => $category, 'name' => "$tag soda", 'brand' => '', 'barcode' => null,
    'base_unit' => 'bottle', 'purchase_price' => '400.00', 'selling_price' => '1000.00', 'min_stock' => 0,
    'expiry_date' => null, 'status' => 'active'], [], $conn);
$unit = (int)v('SELECT id FROM product_units WHERE product_id = ? AND is_base = 1', [$productId]);
apply_stock_adjustment(['product_id' => $productId, 'unit_id' => $unit, 'quantity' => 50, 'type' => 'returned',
    'direction' => 'increase', 'reason' => 'Sync fixes test stock'], $userId, $conn);
if (!get_open_cash_session($conn)) {
    open_cash_session(0, $userId, $conn);
}
$expenseCategory = (int)insert_expense_category("$tag repairs", $conn)['data']['id'];

$n = 0;
$key = function () use ($tag, &$n): string { return $tag . '-' . (++$n) . '-' . bin2hex(random_bytes(4)); };
$push = function (string $role, string $clientId, string $type, array $payload) use ($userId, $conn): array {
    as_role($role);
    return sync_process_one(['client_id' => $clientId, 'type' => $type, 'payload' => $payload,
        'created_at' => '2026-12-07T08:00:00.000Z'], $userId, $role, $conn);
};
$sale = ['items' => [['product_id' => $productId, 'unit_id' => $unit, 'quantity' => 1]],
    'payments' => [['method' => 'cash', 'amount' => 1000, 'reference' => '']], 'discount' => 0, 'customer_id' => 0];
$expense = fn (string $description) => ['category_id' => $expenseCategory, 'description' => $description, 'amount' => 300,
    'payment_method' => 'mobile_money', 'expense_date' => date('Y-m-d')];
$sales = fn (): int => (int)v('SELECT COUNT(*) FROM sales WHERE organization_id = ?', [$org]);
$expenses = fn (string $description): int => (int)v('SELECT COUNT(*) FROM expenses WHERE organization_id = ? AND description = ?', [$org, $description]);
$log = fn (string $clientId): array => q('SELECT status, message, action_type FROM sync_log WHERE client_id = ?', [$clientId]);
const NO_PERMISSION = 'You do not have permission for this action.';

// ---------------------------------------------------------------- Y1 roles
$before = $sales();
$k = $key();
$r = $push('stock_manager', $k, 'pos_sale', $sale);
check('Y1 a stock manager cannot sync a sale', $r['status'] === 'rejected' && $r['message'] === NO_PERMISSION, json_encode($r));
check('Y1 the refused sale created nothing and is logged as rejected', $sales() === $before && ($log($k)[0]['status'] ?? '') === 'rejected');
foreach (['table_draft_add', 'table_draft_update', 'table_serve', 'table_settle'] as $type) {
    $r = $push('stock_manager', $key(), $type, ['session_id' => 0]);
    check("Y1 a stock manager cannot sync $type", $r['status'] === 'rejected' && $r['message'] === NO_PERMISSION, json_encode($r));
}
$r = $push('cashier', $key(), 'expense_create', $expense("$tag cashier"));
check('Y1 a cashier cannot sync an expense', $r['status'] === 'rejected' && $r['message'] === NO_PERMISSION && $expenses("$tag cashier") === 0, json_encode($r));
$r = $push('manager', $key(), 'expense_create', $expense("$tag manager"));
check('Y1 a manager can sync an expense', $r['status'] === 'accepted' && $expenses("$tag manager") === 1, json_encode($r));
$r = $push('owner', $key(), 'expense_create', $expense("$tag owner"));
check('Y1 the owner can sync an expense', $r['status'] === 'accepted' && $expenses("$tag owner") === 1, json_encode($r));
$before = $sales();
$r = $push('cashier', $key(), 'pos_sale', $sale);
check('Y1 a cashier can still sync a sale', $r['status'] === 'accepted' && $sales() === $before + 1 && str_starts_with($r['message'], 'Sale '), json_encode($r));
$r = $push('cashier', $key(), 'table_serve', ['session_id' => 0]);
check('Y1 a cashier reaches the table rules (not refused by role)', $r['status'] === 'rejected' && $r['message'] !== NO_PERMISSION, json_encode($r));

as_role('stock_manager');
$snap = sync_snapshot($conn);
check('Y1 stock manager snapshot: products only',
    count($snap['products']) > 0 && $snap['customers'] === [] && $snap['cash_session'] === null && $snap['expense_categories'] === [],
    json_encode(['customers' => count($snap['customers']), 'cash' => $snap['cash_session'], 'exp' => count($snap['expense_categories'])]));
check('Y1 every snapshot key is still present',
    array_keys($snap) === ['products', 'categories', 'customers', 'expense_categories', 'cash_session', 'server_time']);
as_role('cashier');
$snap = sync_snapshot($conn);
check('Y1 cashier snapshot: cash session, no expense categories', $snap['cash_session'] !== null && $snap['expense_categories'] === []);
check('Y1 cashier snapshot: the customers are listed',
    count($snap['customers']) === (int)v("SELECT COUNT(*) FROM customers WHERE organization_id = ? AND status = 'active'", [$org]));
as_role('manager');
$snap = sync_snapshot($conn);
check('Y1 manager snapshot: everything', $snap['cash_session'] !== null && count($snap['expense_categories']) > 0);

// ---------------------------------------------------------------- Y2 retry of a rejected key
$k = $key();
$before = $sales();
$r = $push('cashier', $k, 'pos_sale', ['items' => [], 'payments' => $sale['payments']]);
check('Y2 setup: the first attempt is rejected', $r['status'] === 'rejected' && $r['message'] === 'The offline sale had no items.', json_encode($r));
$r = $push('cashier', $k, 'pos_sale', $sale);
check('Y2 the retry of a rejected key runs again and is accepted', $r['status'] === 'accepted' && $sales() === $before + 1, json_encode($r));
$row = $log($k);
check('Y2 one sync_log row, now accepted', count($row) === 1 && $row[0]['status'] === 'accepted', json_encode($row));
$r = $push('cashier', $k, 'pos_sale', $sale);
check('Y2 an accepted key is still a duplicate',
    $r['status'] === 'duplicate' && $r['message'] === 'Already synced earlier (accepted). Nothing was done again.' && $sales() === $before + 1, json_encode($r));
$k = $key();
$push('stock_manager', $k, 'pos_sale', $sale);
$r = $push('stock_manager', $k, 'pos_sale', $sale);
check('Y2 a retry that is refused again stays rejected (no duplicate row)',
    $r['status'] === 'rejected' && $r['message'] === NO_PERMISSION && count($log($k)) === 1, json_encode($r));
$otherOrg = (int)v('SELECT id FROM organizations WHERE id <> ? ORDER BY id LIMIT 1', [$org]);
$k = $key();
executeQuery("INSERT INTO sync_log (organization_id, client_id, user_id, action_type, payload, status, message)
              VALUES (?, ?, NULL, 'pos_sale', '{}', 'rejected', 'other organization')", [$otherOrg, $k], $conn);
$before = $sales();
$r = $push('cashier', $k, 'pos_sale', $sale);
check('Y2 a rejected key of another organization is never re-run',
    $r['status'] === 'duplicate' && str_starts_with($r['message'], 'This action is already being processed') && $sales() === $before, json_encode($r));
check('Y2 the other organization\'s row is untouched',
    q('SELECT status, message, organization_id FROM sync_log WHERE client_id = ?', [$k])[0] == ['status' => 'rejected', 'message' => 'other organization', 'organization_id' => (string)$otherOrg]);

// ---------------------------------------------------------------- Y3 new expense category offline
$name = "$tag fuel";
$r = $push('manager', $key(), 'expense_create', ['new_category' => $name, 'description' => "$tag new", 'amount' => 250,
    'payment_method' => 'mobile_money', 'expense_date' => date('Y-m-d')]);
$created = (int)v('SELECT id FROM expense_categories WHERE organization_id = ? AND name = ?', [$org, $name]);
check('Y3 an offline expense with a new category is accepted', $r['status'] === 'accepted' && $created > 0, json_encode($r));
check('Y3 the expense uses the new category',
    (int)v('SELECT expense_category_id FROM expenses WHERE organization_id = ? AND description = ?', [$org, "$tag new"]) === $created);
$r = $push('manager', $key(), 'expense_create', ['new_category' => $name, 'description' => "$tag again", 'amount' => 250,
    'payment_method' => 'mobile_money', 'expense_date' => date('Y-m-d')]);
check('Y3 the same name reuses the category',
    $r['status'] === 'accepted' && (int)v('SELECT COUNT(*) FROM expense_categories WHERE organization_id = ? AND name = ?', [$org, $name]) === 1);
$r = $push('manager', $key(), 'expense_create', ['new_category' => ' ', 'description' => "$tag blank", 'amount' => 250,
    'payment_method' => 'mobile_money', 'expense_date' => date('Y-m-d')]);
check('Y3 a blank new category gets the online message',
    $r['status'] === 'rejected' && $r['message'] === 'Type the category name (2 to 80 characters).' && $expenses("$tag blank") === 0, json_encode($r));
$r = $push('manager', $key(), 'expense_create', ['description' => "$tag none", 'amount' => 250,
    'payment_method' => 'mobile_money', 'expense_date' => date('Y-m-d')]);
check('Y3 no category at all keeps the legacy message',
    $r['status'] === 'rejected' && $r['message'] === 'The expense category no longer exists on the server.', json_encode($r));

echo "\n----------------------------------------------\n";
echo "Passed: $pass   Failed: $fail\n";
exit($fail ? 1 : 0);
