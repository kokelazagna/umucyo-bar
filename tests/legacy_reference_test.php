<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // S0 safety: command-line only

// ============================================================================
// Legacy REFERENCE behaviour test (B0.3) – the behaviour the Laravel backend
// must reproduce. Covers: POS checkout, sale cancellation + stock reversal,
// purchases (create/confirm/cancel/pay), weighted-average cost, debts and
// payment allocation, cash session close/variance, all 15 reports,
// organization isolation, offline sync + duplicate prevention.
//
// SAFETY: runs only against a database whose name ends in "_test". Every run
// creates a FRESH organization (own owner, products, supplier, customer, cash
// session), so it never depends on, nor touches, other organizations' data.
// The legacy services commit their own transactions, so this test's rows stay
// in the (disposable) test database.
//
// RUN:  $env:DB_DATABASE='umucyo_test'; C:\xampp\php\php.exe tests\legacy_reference_test.php
//       (PHP 8.4 + MariaDB 10.11: also set DB_HOST=127.0.0.1 and DB_PORT=3307)
//
// It also writes tests/reference/legacy_report_fingerprint.json: the numeric
// totals of every report for this scenario, the parity target for Laravel.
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
foreach (glob(BASE_PATH . '/app/Models/*.php') ?: [] as $f) { require_once $f; }
foreach (glob(BASE_PATH . '/app/Services/*.php') ?: [] as $f) { require_once $f; }
$liveDb = (string)(mysqli_fetch_row(mysqli_query($conn, 'SELECT DATABASE()'))[0] ?? '');
if (!preg_match('/_test$/', $liveDb)) {
    fwrite(STDERR, "REFUSED: connected database is '$liveDb'.\n");
    exit(2);
}
date_default_timezone_set('Africa/Kigali');

// ------------------------------------------------------------------ helpers
$pass = 0; $fail = 0; $failures = [];
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail, $failures;
    if ($ok) { $pass++; echo "PASS  $name\n"; return; }
    $fail++; $failures[] = $name . ($detail !== '' ? " ($detail)" : '');
    echo "FAIL  $name" . ($detail !== '' ? "  ($detail)" : '') . "\n";
}
function q1(string $sql, array $p = []): mixed
{
    global $conn;
    $r = executeQuery($sql, $p ?: null, $conn);
    return !empty($r['data'][0]) ? array_values($r['data'][0])[0] : null;
}
function rows(string $sql, array $p = []): array
{
    global $conn;
    return executeQuery($sql, $p ?: null, $conn)['data'] ?? [];
}
/** Expect $fn to throw a RuntimeException whose message contains $needle. */
function throws(callable $fn, string $needle): array
{
    try { $fn(); return [false, 'no exception']; }
    catch (Throwable $e) { return [stripos($e->getMessage(), $needle) !== false, $e->getMessage()]; }
}
function money_eq(mixed $a, float $b): bool { return abs((float)$a - $b) < 0.005; }
function act_as(int $userId, int $orgId, string $role): void
{
    $_SESSION['user'] = ['id' => $userId, 'full_name' => 'Reference test', 'username' => 'ref', 'role' => $role,
                         'organization_id' => $orgId, 'organization_name' => ''];
}
function summary_value(array $report, string $label): ?float
{
    foreach ($report['summary'] ?? [] as $s) {
        if (($s[0] ?? null) === $label) { return (float)$s[1]; }
    }
    return null;
}
function report_has_value(array $report, float $v): bool
{
    $found = false;
    array_walk_recursive($report, function ($x) use ($v, &$found) {
        if (is_numeric($x) && abs((float)$x - $v) < 0.005) { $found = true; }
    });
    return $found;
}
function stock_of(int $productId): int { return (int)q1('SELECT quantity_in_stock FROM products WHERE id = ?', [$productId]); }
function avg_of(int $productId): float { return (float)q1('SELECT avg_cost FROM products WHERE id = ?', [$productId]); }

// ---------------------------------------------------------- fresh organization
$sfx   = substr(bin2hex(random_bytes(4)), 0, 8);
$today = date('Y-m-d');
$ownerRole = (int)q1("SELECT id FROM roles WHERE name = 'owner'");

executeQuery('INSERT INTO organizations (name, slug, status) VALUES (?, ?, ?)', ["Reference Org $sfx", "ref-$sfx", 'active'], $conn);
$orgX = (int)mysqli_insert_id($conn);
executeQuery('INSERT INTO users (organization_id, role_id, full_name, username, email, password_hash, status) VALUES (?, ?, ?, ?, ?, ?, ?)',
    [$orgX, $ownerRole, 'Reference Owner', "ref_$sfx", "ref_$sfx@example.test", password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 'active'], $conn);
$userX = (int)mysqli_insert_id($conn);
act_as($userX, $orgX, 'owner');
echo "Reference organization $orgX (user $userX) on database '$liveDb'\n\n";

$exitCode = 1;
try {
    // ---- master data through the application's own functions ----
    create_category("REF Beer $sfx", null, $conn);
    $catId = (int)mysqli_insert_id($conn);
    $prodA = create_product([
        'category_id' => $catId, 'name' => "REF Primus $sfx", 'brand' => 'REF', 'barcode' => null, 'base_unit' => 'bottle',
        'purchase_price' => '700.00', 'selling_price' => '1000.00', 'min_stock' => 10, 'expiry_date' => null, 'status' => 'active',
    ], [['name' => 'crate', 'factor' => 20, 'price' => '19000.00']], $conn);
    $units  = rows('SELECT id, unit_name, is_base FROM product_units WHERE product_id = ?', [$prodA]);
    $bottle = 0; $crate = 0;
    foreach ($units as $u) { if ((int)$u['is_base'] === 1) { $bottle = (int)$u['id']; } if ($u['unit_name'] === 'crate') { $crate = (int)$u['id']; } }
    $sup = create_supplier(['name' => "REF Supplier $sfx", 'business_name' => '', 'phone' => '', 'email' => '', 'address' => '', 'status' => 'active'], $conn);
    $supId = (int)($sup['data']['id'] ?? 0);
    create_customer(['full_name' => "REF Customer $sfx", 'phone' => '', 'address' => '', 'credit_limit' => 10000, 'status' => 'active'], $conn);
    $custId = (int)mysqli_insert_id($conn);
    $ecat   = insert_expense_category("REF Expenses $sfx", $conn);
    $ecatId = (int)($ecat['data']['id'] ?? 0);
    $cashId = open_cash_session(50000, $userX, $conn);
    check('Fixture: product with bottle + crate units, supplier, customer, expense category, cash session',
        $prodA > 0 && $bottle > 0 && $crate > 0 && $supId > 0 && $custId > 0 && $ecatId > 0 && $cashId > 0);

    // ======================== PURCHASING + WEIGHTED-AVERAGE COST ===============
    echo "\n-- Purchasing and weighted-average cost\n";
    $p1 = create_purchase(['supplier_id' => $supId, 'purchase_date' => $today, 'total' => 28000, 'notes' => '', 'amount_paid' => 0, 'payment_method' => 'mobile_money'],
        [['product_id' => $prodA, 'unit_id' => $crate, 'quantity' => 2, 'base_quantity' => 40, 'unit_cost' => 14000, 'cost_per_base' => 700, 'total' => 28000]], $userX, $conn);
    check('Purchase is created as pending and does not change stock', q1('SELECT status FROM purchases WHERE id = ?', [$p1['id']]) === 'pending' && stock_of($prodA) === 0);
    confirm_purchase((int)$p1['id'], $userX, $conn);
    check('Confirming 2 crates adds 40 bottles at cost 700', stock_of($prodA) === 40 && money_eq(avg_of($prodA), 700));
    check('Confirmation writes one purchase stock movement (+40, balance 40)',
        (int)q1("SELECT COUNT(*) FROM stock_movements WHERE product_id = ? AND movement_type = 'purchase' AND quantity_change = 40 AND balance_after = 40", [$prodA]) === 1);

    $p2 = create_purchase(['supplier_id' => $supId, 'purchase_date' => $today, 'total' => 15200, 'notes' => '', 'amount_paid' => 0, 'payment_method' => 'mobile_money'],
        [['product_id' => $prodA, 'unit_id' => $bottle, 'quantity' => 20, 'base_quantity' => 20, 'unit_cost' => 760, 'cost_per_base' => 760, 'total' => 15200]], $userX, $conn);
    confirm_purchase((int)$p2['id'], $userX, $conn);
    check('Weighted average: (40x700 + 20x760) / 60 = 720', stock_of($prodA) === 60 && money_eq(avg_of($prodA), 720), 'avg=' . avg_of($prodA));

    pay_purchase((int)$p1['id'], 5000, 'cash', $userX, $conn);
    check('Partial cash payment 5000: paid 5000, balance 23000',
        money_eq(q1('SELECT amount_paid FROM purchases WHERE id = ?', [$p1['id']]), 5000) && money_eq(q1('SELECT balance FROM purchases WHERE id = ?', [$p1['id']]), 23000));
    check('Cash supplier payment is a cash-out transaction of 5000',
        money_eq(q1("SELECT SUM(amount) FROM cash_transactions WHERE cash_session_id = ? AND txn_type = 'supplier_payment' AND direction = 'out'", [$cashId]), 5000));
    [$ok, $msg] = throws(fn () => pay_purchase((int)$p1['id'], 23001, 'mobile_money', $userX, $conn), 'more than the outstanding balance');
    check('Overpaying a purchase is refused', $ok, $msg);
    [$ok, $msg] = throws(fn () => pay_purchase((int)$p1['id'], 0, 'mobile_money', $userX, $conn), 'greater than 0');
    check('A zero payment is refused', $ok, $msg);

    // ================================ POS CHECKOUT ============================
    echo "\n-- POS checkout\n";
    $s1 = create_sale(['customer_id' => 0, 'discount' => 0, 'items' => [
        ['product_id' => $prodA, 'unit_id' => $crate, 'quantity' => 1], ['product_id' => $prodA, 'unit_id' => $bottle, 'quantity' => 3],
    ], 'payments' => [['method' => 'cash', 'amount' => 22000]]], $userX, 'owner', $conn);
    check('Cash sale: 1 crate (19000) + 3 bottles (3000) = 22000, no credit', money_eq($s1['total'], 22000) && money_eq($s1['credit'], 0));
    check('Sale deducts 23 bottles (60 -> 37)', stock_of($prodA) === 37);
    check('Sale lines freeze unit_cost at the average (720) and cost_total = base qty x 720',
        (int)q1('SELECT COUNT(*) FROM sale_items WHERE sale_id = ? AND ABS(unit_cost - 720) < 0.005', [$s1['id']]) === 2
        && money_eq(q1('SELECT SUM(cost_total) FROM sale_items WHERE sale_id = ?', [$s1['id']]), 16560));
    check('Sale writes two sale stock movements with balances 40 and 37',
        rows("SELECT GROUP_CONCAT(balance_after ORDER BY id) AS b FROM stock_movements WHERE reference_type = 'sale' AND reference_id = ?", [$s1['id']])[0]['b'] === '40,37');
    check('Cash payment enters the drawer (sale / in / 22000)',
        money_eq(q1("SELECT SUM(amount) FROM cash_transactions WHERE reference_type = 'sale' AND reference_id = ? AND direction = 'in'", [$s1['id']]), 22000));
    check('Sale belongs to the reference organization', (int)q1('SELECT organization_id FROM sales WHERE id = ?', [$s1['id']]) === $orgX);

    $s2 = create_sale(['customer_id' => $custId, 'discount' => 0, 'items' => [['product_id' => $prodA, 'unit_id' => $bottle, 'quantity' => 10]],
        'payments' => [['method' => 'mobile_money', 'amount' => 4000]]], $userX, 'owner', $conn);
    check('Credit sale: total 10000, paid 4000 (Mobile Money), credit 6000', money_eq($s2['total'], 10000) && money_eq($s2['credit'], 6000));
    check('Credit creates an open customer debt of 6000 and raises current debt to 6000',
        money_eq(q1("SELECT balance FROM customer_debts WHERE sale_id = ? AND status = 'open'", [$s2['id']]), 6000)
        && money_eq(q1('SELECT current_debt FROM customers WHERE id = ?', [$custId]), 6000));

    $stockBefore = stock_of($prodA);
    [$ok, $msg] = throws(fn () => create_sale(['customer_id' => $custId, 'discount' => 0, 'items' => [['product_id' => $prodA, 'unit_id' => $bottle, 'quantity' => 5]], 'payments' => []], $userX, 'owner', $conn), 'Credit limit exceeded');
    check('Credit beyond the limit (6000 + 5000 > 10000) is refused', $ok, $msg);
    check('A refused sale changes no stock', stock_of($prodA) === $stockBefore);
    [$ok, $msg] = throws(fn () => create_sale(['customer_id' => 0, 'discount' => 0, 'items' => [['product_id' => $prodA, 'unit_id' => $bottle, 'quantity' => 1000]], 'payments' => [['method' => 'cash', 'amount' => 1000000]]], $userX, 'owner', $conn), 'Not enough stock');
    check('Selling more than the stock is refused', $ok, $msg);
    [$ok, $msg] = throws(fn () => create_sale(['customer_id' => 0, 'discount' => -1, 'items' => [['product_id' => $prodA, 'unit_id' => $bottle, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 1000]]], $userX, 'owner', $conn), 'negative');
    check('A negative discount is refused', $ok, $msg);
    [$ok, $msg] = throws(fn () => create_sale(['customer_id' => 0, 'discount' => 100, 'items' => [['product_id' => $prodA, 'unit_id' => $bottle, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 900]]], $userX, 'cashier', $conn), 'manager or the owner');
    check('A cashier cannot give a discount', $ok, $msg);
    check('Refused sales left stock unchanged', stock_of($prodA) === $stockBefore);

    $d1 = create_sale(['customer_id' => $custId, 'discount' => 0, 'items' => [['product_id' => $prodA, 'unit_id' => $bottle, 'quantity' => 3]], 'payments' => []], $userX, 'owner', $conn);
    check('Second credit sale of 3000 within the limit (debt 9000)', money_eq($d1['credit'], 3000) && money_eq(q1('SELECT current_debt FROM customers WHERE id = ?', [$custId]), 9000));

    // ============================== CANCELLATION ==============================
    echo "\n-- Sale cancellation and stock reversal\n";
    cancel_sale((int)$s1['id'], 'Reference test cancellation', $userX, $conn);
    check('Cancelled sale keeps its row with status cancelled', q1('SELECT status FROM sales WHERE id = ?', [$s1['id']]) === 'cancelled');
    check('Cancellation restores 23 bottles (24 -> 47)', stock_of($prodA) === 47, 'stock=' . stock_of($prodA));
    check('Cancellation writes sale_cancel movements at the frozen cost 720',
        (int)q1("SELECT COUNT(*) FROM stock_movements WHERE movement_type = 'sale_cancel' AND reference_id = ? AND ABS(unit_cost - 720) < 0.005", [$s1['id']]) === 2);
    check('Cancellation refunds the cash (refund / out / 22000)',
        money_eq(q1("SELECT SUM(amount) FROM cash_transactions WHERE cash_session_id = ? AND txn_type = 'refund' AND direction = 'out'", [$cashId]), 22000));

    // ========================= DEBTS AND ALLOCATION ===========================
    echo "\n-- Debt payment allocation\n";
    pay_customer_debt($custId, 7000, 'cash', null, null, $userX, $conn);
    check('Payment 7000 settles the oldest debt (6000) first', q1('SELECT status FROM customer_debts WHERE sale_id = ?', [$s2['id']]) === 'paid');
    check('The rest (1000) goes to the next debt: partial, balance 2000',
        q1('SELECT status FROM customer_debts WHERE sale_id = ?', [$d1['id']]) === 'partial'
        && money_eq(q1('SELECT balance FROM customer_debts WHERE sale_id = ?', [$d1['id']]), 2000));
    check('Customer current debt drops to 2000', money_eq(q1('SELECT current_debt FROM customers WHERE id = ?', [$custId]), 2000));
    check('Cash debt payment enters the drawer (debt_payment / in / 7000)',
        money_eq(q1("SELECT SUM(amount) FROM cash_transactions WHERE cash_session_id = ? AND txn_type = 'debt_payment'", [$cashId]), 7000));
    [$ok, $msg] = throws(fn () => cancel_sale((int)$s2['id'], 'try', $userX, $conn), 'repayments');
    check('A credit sale with repayments cannot be cancelled', $ok, $msg);
    check('...and stays completed', q1('SELECT status FROM sales WHERE id = ?', [$s2['id']]) === 'completed');

    // ======================= PURCHASE CANCELLATION + WAC ======================
    echo "\n-- Purchase cancellation and weighted-average reversal\n";
    $p4 = create_purchase(['supplier_id' => $supId, 'purchase_date' => $today, 'total' => 8000, 'notes' => '', 'amount_paid' => 0, 'payment_method' => 'mobile_money'],
        [['product_id' => $prodA, 'unit_id' => $bottle, 'quantity' => 10, 'base_quantity' => 10, 'unit_cost' => 800, 'cost_per_base' => 800, 'total' => 8000]], $userX, $conn);
    confirm_purchase((int)$p4['id'], $userX, $conn);
    check('10 bottles at 800: average = (47x720 + 10x800) / 57 = 734.0351', stock_of($prodA) === 57 && abs(avg_of($prodA) - 734.0351) < 0.00015, 'avg=' . avg_of($prodA));
    cancel_purchase((int)$p4['id'], 'Reference test reversal', $userX, $conn);
    check('Cancelling it removes the 10 bottles and restores the average to 720', stock_of($prodA) === 47 && abs(avg_of($prodA) - 720) < 0.00015, 'avg=' . avg_of($prodA));
    check('Cancelled purchase keeps its row with status cancelled', q1('SELECT status FROM purchases WHERE id = ?', [$p4['id']]) === 'cancelled');

    $p5 = create_purchase(['supplier_id' => $supId, 'purchase_date' => $today, 'total' => 8000, 'notes' => '', 'amount_paid' => 0, 'payment_method' => 'mobile_money'],
        [['product_id' => $prodA, 'unit_id' => $bottle, 'quantity' => 10, 'base_quantity' => 10, 'unit_cost' => 800, 'cost_per_base' => 800, 'total' => 8000]], $userX, $conn);
    confirm_purchase((int)$p5['id'], $userX, $conn);
    apply_stock_adjustment(['product_id' => $prodA, 'unit_id' => $bottle, 'quantity' => 50, 'type' => 'damaged', 'direction' => 'decrease', 'reason' => 'Reference test damage'], $userX, $conn);
    check('A damage adjustment of 50 leaves 7 bottles (average unchanged)', stock_of($prodA) === 7 && abs(avg_of($prodA) - 734.0351) < 0.00015);
    [$ok, $msg] = throws(fn () => cancel_purchase((int)$p5['id'], 'try', $userX, $conn), 'Cannot cancel');
    check('A purchase whose goods were already used cannot be cancelled', $ok, $msg);
    check('...and stock stays 7', stock_of($prodA) === 7);

    // ============================== EXPENSES + CASH ===========================
    echo "\n-- Cash movements and expenses\n";
    deposit_cash($cashId, 1000, 'Reference deposit', $userX, $conn);
    withdraw_cash($cashId, 500, 'Reference owner withdrawal', $userX, $conn);
    create_expense(['category_id' => $ecatId, 'description' => 'REF cash expense', 'amount' => 1500, 'payment_method' => 'cash', 'expense_date' => $today], $userX, $conn);
    create_expense(['category_id' => $ecatId, 'description' => 'REF momo expense', 'amount' => 700, 'payment_method' => 'mobile_money', 'expense_date' => $today], $userX, $conn);
    $sum = get_cash_summary($cashId, $conn);
    check('Expected cash = 50000 + (22000 sale + 7000 debt + 1000 deposit) - (5000 supplier + 22000 refund + 500 withdrawal + 1500 expense) = 51000',
        money_eq($sum['expected'], 51000), 'expected=' . $sum['expected']);
    check('Mobile Money expense does not touch the drawer', money_eq($sum['expense'], 1500));

    // =================================== REPORTS =============================
    echo "\n-- All 15 reports\n";
    $fingerprint = [];
    foreach (array_keys(get_report_catalog()) as $slug) {
        try {
            $rep = run_report($slug, $today, $today, $conn);
            $okShape = isset($rep['title'], $rep['columns'], $rep['rows']) && is_array($rep['rows']);
            check("Report '$slug' runs and has title/columns/rows", $okShape);
            $nums = [];
            foreach (['totals', 'summary'] as $part) {
                $partData = is_array($rep[$part] ?? null) ? $rep[$part] : [];   // array_walk_recursive needs a variable
                array_walk_recursive($partData, function ($x) use (&$nums) { if (is_int($x) || is_float($x)) { $nums[] = round((float)$x, 2); } });
            }
            $fingerprint[$slug] = ['rows' => count($rep['rows']), 'numbers' => $nums];
            $reports[$slug] = $rep;
        } catch (Throwable $e) {
            check("Report '$slug' runs and has title/columns/rows", false, $e->getMessage());
        }
    }
    $gp = $reports['gross_profit'] ?? [];
    check('Gross profit: revenue 13000 (10000 + 3000; the cancelled sale excluded)', money_eq(summary_value($gp, 'Revenue') ?? -1, 13000));
    check('Gross profit: COGS 9360 (13 bottles x frozen 720)', money_eq(summary_value($gp, 'Cost of goods sold') ?? -1, 9360));
    check('Gross profit: 3640', money_eq(summary_value($gp, 'Gross profit') ?? -1, 3640));
    $net = null;
    foreach ($reports['net_profit']['rows'] ?? [] as $r) { if (($r['line'] ?? '') === 'NET PROFIT') { $net = (float)$r['amount']; } }
    check('Net profit = 3640 - expenses 2200 = 1440 (owner withdrawal excluded)', $net !== null && money_eq($net, 1440), 'net=' . var_export($net, true));
    check('Daily sales lists the 2 completed sales', count($reports['daily_sales']['rows'] ?? []) === 2);
    check('Product sales shows revenue 13000 for the product', report_has_value($reports['product_sales'] ?? [], 13000));
    check('Stock balance values 7 bottles at 734.0351 = 5138.25', report_has_value($reports['stock_balance'] ?? [], 5138.25));
    check('Low-stock lists the product (7 <= minimum 10)', count($reports['low_stock']['rows'] ?? []) === 1);
    check('Damaged report: 50 bottles written off at 734.0351 = 36701.76', report_has_value($reports['damaged'] ?? [], 36701.76));
    check('Supplier balance: 23000 + 15200 + 8000 = 46200 still owed', report_has_value($reports['supplier_balance'] ?? [], 46200));
    check('Customer debt report: 2000', report_has_value($reports['customer_debt'] ?? [], 2000));
    check('Daily expense report: total 2200', report_has_value($reports['daily_expense'] ?? [], 2200));
    check('Purchases report excludes the cancelled purchase (28000 + 15200 + 8000 = 51200)', report_has_value($reports['purchases'] ?? [], 51200));
    check('Cash reconciliation lists the open session', count($reports['cash_reconciliation']['rows'] ?? []) === 1);
    check('Expired-product report is empty (no expiry dates)', count($reports['expired']['rows'] ?? []) === 0);

    $refDir = BASE_PATH . '/tests/reference';
    if (!is_dir($refDir)) { mkdir($refDir, 0775, true); }
    file_put_contents($refDir . '/legacy_report_fingerprint.json',
        json_encode(['scenario' => 'tests/legacy_reference_test.php', 'generated' => date('c'), 'database' => $liveDb, 'reports' => $fingerprint], JSON_PRETTY_PRINT) . "\n");
    check('Report fingerprint written for Laravel parity', is_file($refDir . '/legacy_report_fingerprint.json'));

    // ============================ OFFLINE SYNC ================================
    echo "\n-- Offline synchronization and duplicate prevention\n";
    $key = "ref-$sfx-sale-1";
    $sale = ['client_id' => $key, 'type' => 'pos_sale', 'created_at' => date('c'),
             'payload' => ['customer_id' => 0, 'discount' => 0, 'items' => [['product_id' => $prodA, 'unit_id' => $bottle, 'quantity' => 2]],
                           'payments' => [['method' => 'cash', 'amount' => 2000]]]];
    $salesBefore = (int)q1('SELECT COUNT(*) FROM sales WHERE organization_id = ?', [$orgX]);
    $r1 = sync_process_batch([$sale], $userX, 'owner', $conn)[0];
    check('Offline cash sale is accepted', $r1['status'] === 'accepted', $r1['message'] ?? '');
    check('...creates exactly one sale and deducts 2 bottles (7 -> 5)', (int)q1('SELECT COUNT(*) FROM sales WHERE organization_id = ?', [$orgX]) === $salesBefore + 1 && stock_of($prodA) === 5);
    $r2 = sync_process_batch([$sale], $userX, 'owner', $conn)[0];
    check('Replaying the same client_id returns duplicate', $r2['status'] === 'duplicate', $r2['message'] ?? '');
    check('...and creates nothing (sales and stock unchanged)', (int)q1('SELECT COUNT(*) FROM sales WHERE organization_id = ?', [$orgX]) === $salesBefore + 1 && stock_of($prodA) === 5);
    $r3 = sync_process_batch([['client_id' => 'bad', 'type' => 'pos_sale', 'payload' => []]], $userX, 'owner', $conn)[0];
    check('An invalid idempotency key is rejected', $r3['status'] === 'rejected');
    $r4 = sync_process_batch([['client_id' => "ref-$sfx-credit", 'type' => 'pos_sale', 'payload' => ['customer_id' => $custId, 'items' => [['product_id' => $prodA, 'unit_id' => $bottle, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 1000]]]]], $userX, 'owner', $conn)[0];
    check('An offline credit sale (named customer) is rejected with a reason', $r4['status'] === 'rejected' && stripos($r4['message'], 'walk-in') !== false, $r4['message'] ?? '');
    check('...and recorded as rejected in sync_log', q1('SELECT status FROM sync_log WHERE client_id = ?', ["ref-$sfx-credit"]) === 'rejected');
    $r5 = sync_process_batch([['client_id' => "ref-$sfx-exp-1", 'type' => 'expense_create', 'payload' => ['category_id' => $ecatId, 'description' => 'REF offline expense', 'amount' => 300, 'payment_method' => 'mobile_money', 'expense_date' => $today]]], $userX, 'owner', $conn)[0];
    check('Offline Mobile Money expense is accepted', $r5['status'] === 'accepted', $r5['message'] ?? '');
    check('sync_log rows carry the reference organization', (int)q1('SELECT COUNT(*) FROM sync_log WHERE client_id LIKE ? AND organization_id <> ?', ["ref-$sfx-%", $orgX]) === 0
        && (int)q1('SELECT COUNT(*) FROM sync_log WHERE client_id LIKE ?', ["ref-$sfx-%"]) === 3);

    // ============================ ORGANIZATION ISOLATION ======================
    echo "\n-- Organization isolation\n";
    executeQuery('INSERT INTO organizations (name, slug, status) VALUES (?, ?, ?)', ["Reference Other $sfx", "ref-o-$sfx", 'active'], $conn);
    $orgY = (int)mysqli_insert_id($conn);
    executeQuery('INSERT INTO users (organization_id, role_id, full_name, username, email, password_hash, status) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$orgY, $ownerRole, 'Reference Other', "refo_$sfx", "refo_$sfx@example.test", password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 'active'], $conn);
    $userY = (int)mysqli_insert_id($conn);
    act_as($userY, $orgY, 'owner');
    $gpY = run_report('gross_profit', $today, $today, $conn);
    check('Another organization sees revenue 0 in its gross-profit report', money_eq(summary_value($gpY, 'Revenue') ?? -1, 0));
    check('Another organization cannot find the reference sale', empty(find_sale((int)$s2['id'], $conn)['data']));
    check('Another organization has no open cash session', get_open_cash_session($conn) === null);
    [$ok, $msg] = throws(fn () => cancel_sale((int)$s2['id'], 'cross-tenant attempt', $userY, $conn), '');
    check('Another organization cannot cancel the reference sale', $ok && q1('SELECT status FROM sales WHERE id = ?', [$s2['id']]) === 'completed', $msg);
    $ry = sync_process_batch([$sale], $userY, 'owner', $conn)[0];
    check('Replaying the reference client_id from another organization creates nothing',
        $ry['status'] === 'duplicate' && (int)q1('SELECT COUNT(*) FROM sales WHERE organization_id = ?', [$orgY]) === 0, $ry['message'] ?? '');
    check('...and does not reveal the other organization\'s result', stripos($ry['message'] ?? '', 'accepted') === false);
    act_as($userX, $orgX, 'owner');

    // ============================== CASH CLOSE ================================
    echo "\n-- Cash session close and variance\n";
    $sum = get_cash_summary($cashId, $conn);
    check('Expected cash after the offline cash sale = 51000 + 2000 = 53000', money_eq($sum['expected'], 53000), 'expected=' . $sum['expected']);
    [$ok, $msg] = throws(fn () => close_cash_session($cashId, 52000, null, $userX, $conn), 'Enter a note');
    check('Closing with a 1000 shortfall and no note is refused', $ok, $msg);
    close_cash_session($cashId, 52000, 'Counted 1000 short (reference test)', $userX, $conn);
    $cs = rows('SELECT status, expected_closing, counted_closing, variance FROM cash_sessions WHERE id = ?', [$cashId])[0] ?? [];
    check('Closed session stores expected 53000, counted 52000, variance -1000',
        ($cs['status'] ?? '') === 'closed' && money_eq($cs['expected_closing'] ?? 0, 53000) && money_eq($cs['counted_closing'] ?? 0, 52000) && money_eq($cs['variance'] ?? 0, -1000));
    [$ok, $msg] = throws(fn () => deposit_cash($cashId, 100, 'after close', $userX, $conn), 'not open');
    check('No cash movement is possible on a closed session', $ok, $msg);

    $exitCode = $fail === 0 ? 0 : 1;
} catch (Throwable $e) {
    echo "\nFATAL " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    $exitCode = 3;
}

echo "\n----------------------------------------------\n";
echo "Passed: $pass   Failed: $fail\n";
foreach ($failures as $f) { echo "  - $f\n"; }
exit($exitCode);
