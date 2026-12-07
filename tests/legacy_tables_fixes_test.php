<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // command-line only
// ---------------------------------------------------------------------------
// Legacy table-tab fixes T1-T7 (DECISIONS.md P-035, B8 design proposal §1.7).
// Drives the real table service on a *_test database:
//   $env:DB_HOST='127.0.0.1'; $env:DB_PORT='3307'; $env:DB_DATABASE='umucyo_live1011_test'
//   C:\xampp\php\php.exe tests\legacy_tables_fixes_test.php
//
// SAFETY: refuses unless the connected database name ends in "_test". The
// service functions commit their own transactions, so the rows it creates
// (tagged "LTF...") stay in that disposable test database.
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
foreach (['audit', 'cash', 'stock', 'product', 'settings', 'table', 'sale'] as $service) {
    require_once APP_PATH . "/Services/{$service}_service.php";
}
date_default_timezone_set('Africa/Kigali');

function q(string $sql, array $p = []): array { global $conn; return executeQuery($sql, $p, $conn)['data'] ?? []; }
function v(string $sql, array $p = []) { $r = q($sql, $p); return $r ? array_values($r[0])[0] : null; }
function attempt(callable $f): ?string
{
    try { $f(); return null; } catch (Throwable $e) { return $e->getMessage(); }
}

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
$_SESSION['user'] = ['id' => $userId, 'full_name' => 'Table fixes test', 'username' => 'ltf', 'role' => 'owner',
    'organization_id' => $org, 'organization_name' => ''];
$tag = 'LTF' . substr(bin2hex(random_bytes(3)), 0, 5);
echo "Database $dbName, organization $org, tag $tag\n\n";

$area = (int)create_area("$tag area", 99, $conn)['data']['id'];
$tables = [];
for ($i = 1; $i <= 8; $i++) {
    $tables[$i] = (int)create_table_row("{$tag}T$i", $area, 4, '', $conn)['data']['id'];
}
$category = (int)v('SELECT id FROM categories WHERE organization_id = ? ORDER BY id LIMIT 1', [$org]);
$productId = create_product(['category_id' => $category, 'name' => "$tag beer", 'brand' => '', 'barcode' => null,
    'base_unit' => 'bottle', 'purchase_price' => '700.00', 'selling_price' => '1000.00', 'min_stock' => 0,
    'expiry_date' => null, 'status' => 'active'], [], $conn);
$unit = (int)v('SELECT id FROM product_units WHERE product_id = ? AND is_base = 1', [$productId]);
apply_stock_adjustment(['product_id' => $productId, 'unit_id' => $unit, 'quantity' => 100, 'type' => 'returned',
    'direction' => 'increase', 'reason' => 'Table fixes test stock'], $userId, $conn);
if (!get_open_cash_session($conn)) {
    open_cash_session(0, $userId, $conn);
}

$tab = function (int $table, int $bottles) use ($conn, $productId, $unit, $userId): array {
    $session = open_table_session($table, 0, $userId, $conn);
    add_draft_item($session, $productId, $unit, $bottles, $userId, $conn);
    return [$session, (int)serve_draft_round($session, $userId, $conn)['sale_id']];
};
$sale = fn (int $id): array => q('SELECT * FROM sales WHERE id = ?', [$id])[0];
$cash = fn (int $amount): array => [['method' => 'cash', 'amount' => $amount, 'reference' => '']];
$stock = fn (): int => (int)v('SELECT quantity_in_stock FROM products WHERE id = ?', [$productId]);

// T1 negative discount
[$s, $id] = $tab($tables[1], 1);
$err = attempt(fn () => settle_table_session($s, $cash(500), 0, -500.0, false, $userId, true, $conn));
check('T1 a negative settlement discount is refused', $err === 'Discount cannot be negative.', (string)$err);
check('T1 nothing was recorded', (float)$sale($id)['amount_paid'] == 0.0 && (float)$sale($id)['discount'] == 0.0);

// T2 overpayment
$err = attempt(fn () => settle_table_session($s, $cash(5000), 0, 0.0, false, $userId, true, $conn));
check('T2 an overpayment is refused', $err === 'Payments (5,000 RWF) are more than the total (1,000 RWF).', (string)$err);
settle_table_session($s, $cash(400), 0, 0.0, false, $userId, true, $conn);
$err = attempt(fn () => settle_table_session($s, $cash(700), 0, 0.0, false, $userId, true, $conn));
check('T2 earlier payments count towards the overpayment check', $err === 'Payments (1,100 RWF) are more than the total (1,000 RWF).', (string)$err);
$done = settle_table_session($s, $cash(600), 0, 0.0, false, $userId, true, $conn);
check('T2 an exact final payment still closes the tab', $done['closed'] === true);

// T3 a non-manager settlement keeps the stored discount
[$s, $id] = $tab($tables[2], 2);
settle_table_session($s, $cash(100), 0, 200.0, false, $userId, true, $conn);
$after = settle_table_session($s, $cash(100), 0, null, false, $userId, false, $conn);
check('T3 a cashier settlement keeps the manager discount', (float)$sale($id)['discount'] == 200.0 && (float)$after['total'] == 1800.0,
    'discount=' . $sale($id)['discount'] . ' total=' . $after['total']);
check('T3 the discount stays credited to the manager', (int)$sale($id)['discount_by'] === $userId);
settle_table_session($s, $cash(100), 0, 0.0, false, $userId, true, $conn);
check('T3 a manager can still remove the discount', (float)$sale($id)['discount'] == 0.0);

// T4 void below the amount paid
[$s, $id] = $tab($tables[3], 1);
add_draft_item($s, $productId, $unit, 1, $userId, $conn);
serve_draft_round($s, $userId, $conn);
settle_table_session($s, $cash(1500), 0, 0.0, false, $userId, true, $conn);
$line = (int)v("SELECT id FROM sale_items WHERE sale_id = ? AND line_status = 'active' ORDER BY id LIMIT 1", [$id]);
$stockBefore = $stock();
$err = attempt(fn () => void_served_item($s, $line, 'test void', $userId, $conn));
check('T4 a void below the amount paid is refused',
    $err === 'Voiding this line would make the bill total (1,000 RWF) lower than what was already paid (1,500 RWF).', (string)$err);
check('T4 the refused void changed nothing',
    v('SELECT line_status FROM sale_items WHERE id = ?', [$line]) === 'active' && $stock() === $stockBefore && (float)$sale($id)['total_amount'] == 2000.0);
[$s2, $id2] = $tab($tables[4], 2);
$line2 = (int)v("SELECT id FROM sale_items WHERE sale_id = ? AND line_status = 'active' LIMIT 1", [$id2]);
check('T4 a void with nothing paid still works', attempt(fn () => void_served_item($s2, $line2, 'test void', $userId, $conn)) === null);

// T5 a tab whose every line was voided can be closed
$err = attempt(fn () => close_empty_table_session($s2, $userId, $conn));
check('T5 the empty tab closes', $err === null, (string)$err);
check('T5 its empty bill is cancelled, not deleted',
    $sale($id2)['status'] === 'cancelled' && $sale($id2)['cancel_reason'] === 'Closed with every line voided');
check('T5 the session is closed and the table free',
    v('SELECT status FROM table_sessions WHERE id = ?', [$s2]) === 'closed' && v('SELECT status FROM bar_tables WHERE id = ?', [$tables[4]]) === 'available');
$err = attempt(fn () => close_empty_table_session($s, $userId, $conn));
check('T5 a tab with active lines still cannot be closed', $err === 'This table already has served items or a bill. Settle the bill (or void the items) instead of closing it.', (string)$err);
[$s3, $id3] = $tab($tables[5], 1);
add_draft_item($s3, $productId, $unit, 1, $userId, $conn);
serve_draft_round($s3, $userId, $conn);
settle_table_session($s3, $cash(500), 0, 0.0, false, $userId, true, $conn);
$lines3 = array_column(q("SELECT id FROM sale_items WHERE sale_id = ? ORDER BY id", [$id3]), 'id');
void_served_item($s3, (int)$lines3[0], 'test void', $userId, $conn);
$err = attempt(fn () => close_empty_table_session($s3, $userId, $conn));
check('T5 a bill that received a payment cannot be closed empty', $err !== null, 'closed');

// T6 closing an empty tab closes its draft round
$s4 = open_table_session($tables[6], 0, $userId, $conn);
add_draft_item($s4, $productId, $unit, 3, $userId, $conn);
close_empty_table_session($s4, $userId, $conn);
check('T6 no draft round is left on the closed tab',
    (int)v("SELECT COUNT(*) FROM orders WHERE table_session_id = ? AND state = 'draft'", [$s4]) === 0);

// T7 a merge keeps both discounts
[$src, $srcSale] = $tab($tables[7], 2);
settle_table_session($src, $cash(100), 0, 300.0, false, $userId, true, $conn);
[$dst, $dstSale] = $tab($tables[8], 1);
settle_table_session($dst, $cash(50), 0, 100.0, false, $userId, true, $conn);
merge_table_sessions($src, $dst, 'test merge', $userId, $conn);
$target = $sale($dstSale);
check('T7 the merged bill keeps both discounts',
    (float)$target['discount'] == 400.0 && (float)$target['total_amount'] == 2600.0 && (float)$target['amount_paid'] == 150.0,
    "discount={$target['discount']} total={$target['total_amount']} paid={$target['amount_paid']}");
check('T7 the merge audit names the carried-over discount',
    str_contains((string)v("SELECT details FROM audit_logs WHERE action = 'table_merge' AND entity_id = ? ORDER BY id DESC LIMIT 1", [$dst]),
        'discount of 300 RWF carried over'));
check('T7 the source bill is cancelled as merged', $sale($srcSale)['status'] === 'cancelled');

echo "\n----------------------------------------------\n";
echo "Passed: $pass   Failed: $fail\n";
exit($fail > 0 ? 1 : 0);
