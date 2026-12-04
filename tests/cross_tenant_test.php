<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // S0 safety: command-line only

// ============================================================================
// Cross-tenant isolation test (S0 task E, rewritten 2026-11-27).
//
// Proves – through the application's OWN model/service functions – whether a
// user of organization A can see or change organization B's data, and whether
// the write paths tag new rows with the session's organization.
//
// SAFETY
//  * Runs ONLY against a database whose name ends in "_test" (checked before
//    and after connecting). Never against bar_management_db.
//  * Everything happens inside ONE transaction that is ALWAYS rolled back, so
//    even the test database keeps no residue. Only model-level functions and
//    read functions are called: service functions that call db_begin() would
//    implicitly commit the outer transaction and are deliberately not used.
//  * At the end the test verifies the transaction was still open (nothing
//    was committed mid-way) before rolling back.
//
// RUN (PowerShell, from the project root):
//   $env:DB_DATABASE='umucyo_test'; C:\xampp\php\php.exe tests\cross_tenant_test.php
//
// RESULT
//  PASS                      – isolation holds for that check.
//  FAIL [known: <audit id>]  – isolation is broken; already documented in
//                              docs/architecture/SYSTEM_AUDIT_2026-11-27.md.
//  FAIL                      – broken and NOT yet documented.
//  Exit code 0 only when every check passes. Known failures are real failures:
//  they turn green only when stage S1 fixes the code.
// ============================================================================

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('APP_DEBUG', false);

// ---- guard 1: refuse anything but a *_test database (before connecting) ----
$requestedDb = (string)(getenv('DB_DATABASE') ?: '');
if (!preg_match('/_test$/', $requestedDb)) {
    fwrite(STDERR, "REFUSED: set DB_DATABASE to a database ending in _test (got '"
        . ($requestedDb === '' ? '(unset, would default to bar_management_db)' : $requestedDb) . "').\n");
    exit(2);
}

$_SESSION = [];

require_once APP_PATH . '/config/connection.php';
require_once APP_PATH . '/Helpers/php_helper.php';
require_once APP_PATH . '/Helpers/app_helper.php';
require_once APP_PATH . '/Middleware/auth.php';
require_once APP_PATH . '/Helpers/tenant_context.php';
foreach (glob(APP_PATH . '/Models/*.php') ?: [] as $modelFile) {
    require_once $modelFile;
}
require_once APP_PATH . '/Services/cash_service.php';
require_once APP_PATH . '/Services/sync_service.php';

// ---- guard 2: the live connection really points at a *_test database ----
$liveDb = (string)(mysqli_fetch_row(mysqli_query($conn, 'SELECT DATABASE()'))[0] ?? '');
if (!preg_match('/_test$/', $liveDb)) {
    fwrite(STDERR, "REFUSED: connected database is '$liveDb', not *_test.\n");
    exit(2);
}

date_default_timezone_set('Africa/Kigali');

// ---------------------------------------------------------------- helpers ---

$results = ['pass' => 0, 'known' => 0, 'new' => 0];

/**
 * $ok is a bool or a callable returning bool. A callable runs inside try/catch:
 * an exception or PHP error becomes a FAIL carrying its message, and the
 * remaining checks still run.
 */
function check(string $name, bool|callable $ok, string $knownFinding = '', string $detail = ''): void
{
    global $results;
    if (is_callable($ok)) {
        try {
            $ok = (bool)$ok();
        } catch (Throwable $e) {
            $ok = false;
            $detail = get_class($e) . ': ' . $e->getMessage();
        }
    }
    if ($ok) {
        $results['pass']++;
        echo "PASS                 $name\n";
        return;
    }
    if ($knownFinding !== '') {
        $results['known']++;
        echo str_pad("FAIL [known: $knownFinding]", 21) . "$name" . ($detail !== '' ? "  ($detail)" : '') . "\n";
        return;
    }
    $results['new']++;
    echo "FAIL                 $name" . ($detail !== '' ? "  ($detail)" : '') . "\n";
}

/** Run a fixture INSERT and return its auto-increment id; abort on failure. */
function fixture(string $sql, array $params): int
{
    global $conn;
    $r = executeQuery($sql, $params, $conn);
    if (!$r['success']) {
        throw new RuntimeException("Fixture failed: $sql -> {$r['msg']} / " . mysqli_error($conn));
    }
    return (int)mysqli_insert_id($conn);
}

function scalar(string $sql, array $params = []): mixed
{
    global $conn;
    $r = executeQuery($sql, $params ?: null, $conn);
    return !empty($r['data'][0]) ? array_values($r['data'][0])[0] : null;
}

/** Collect every 'id' value found anywhere in a model result. */
function ids_in(mixed $result): array
{
    $ids = [];
    $walk = function ($node) use (&$walk, &$ids): void {
        if (!is_array($node)) {
            return;
        }
        if (array_key_exists('id', $node) && is_scalar($node['id'])) {
            $ids[] = (int)$node['id'];
        }
        foreach ($node as $child) {
            if (is_array($child)) {
                $walk($child);
            }
        }
    };
    $walk($result);
    return $ids;
}

function act_as(int $userId, int $orgId, string $role = 'owner'): void
{
    $_SESSION['user'] = [
        'id' => $userId, 'full_name' => 'Cross-tenant test', 'username' => 'xt',
        'role' => $role, 'organization_id' => $orgId, 'organization_name' => 'test',
    ];
}

// ------------------------------------------------------------------ run ---

echo "Cross-tenant test on database '$liveDb' (transaction, always rolled back)\n\n";

mysqli_begin_transaction($conn);
$exitCode = 1;

try {
    $sfx   = substr(bin2hex(random_bytes(4)), 0, 8);
    $today = date('Y-m-d');
    $dayA  = $today . ' 00:00:00';
    $dayB  = $today . ' 23:59:59';

    // ---- organization A = existing org 1 and one of its users ----
    $orgA  = 1;
    $userA = (int)scalar('SELECT id FROM users WHERE organization_id = ? ORDER BY id LIMIT 1', [$orgA]);
    if ($userA <= 0) {
        throw new RuntimeException('No user found in organization 1.');
    }
    $ownerRole = (int)scalar("SELECT id FROM roles WHERE name = 'owner'");

    // ---- baseline of what A sees BEFORE any B data exists ----
    act_as($userA, $orgA);
    $before = [
        'today'   => get_today_figures($conn),
        'stock'   => get_stock_totals($conn),
        'counts'  => get_dashboard_counts($conn),
        'daily'   => query_daily_sales($dayA, $dayB, $conn)['data'] ?? [],
        'balance' => count(query_stock_balance($conn)['data'] ?? []),
        'debts'   => count(query_customer_debts($conn)['data'] ?? []),
    ];
    $openBefore = get_open_cash_session($conn);

    // ---- organization B and its data (explicit org B, inside the transaction) ----
    $orgB  = fixture('INSERT INTO organizations (name, slug, status) VALUES (?, ?, ?)', ["XT Org $sfx", "xt-$sfx", 'active']);
    $userB = fixture(
        'INSERT INTO users (organization_id, role_id, full_name, username, email, password_hash, status) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$orgB, $ownerRole, 'XT User B', "xt_b_$sfx", "xt_b_$sfx@example.test", password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT), 'active']
    );
    $catB  = fixture('INSERT INTO categories (organization_id, name, status) VALUES (?, ?, ?)', [$orgB, "XT Cat $sfx", 'active']);
    $prodB = fixture(
        'INSERT INTO products (organization_id, product_code, category_id, name, barcode, base_unit, purchase_price, avg_cost, selling_price, quantity_in_stock, min_stock, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$orgB, "XT$sfx", $catB, "XT Product $sfx", "XTB$sfx", 'bottle', 700, 700, 1000, 50, 100, 'active']
    );
    fixture('INSERT INTO product_units (product_id, unit_name, conversion_factor, selling_price, is_base) VALUES (?, ?, ?, ?, ?)', [$prodB, 'bottle', 1, 1000, 1]);
    $custB = fixture(
        'INSERT INTO customers (organization_id, customer_code, full_name, credit_limit, current_debt, status) VALUES (?, ?, ?, ?, ?, ?)',
        [$orgB, "XTC$sfx", "XT Customer $sfx", 100000, 5000, 'active']
    );
    $supB  = fixture('INSERT INTO suppliers (organization_id, supplier_code, name, status) VALUES (?, ?, ?, ?)', [$orgB, "XTS$sfx", "XT Supplier $sfx", 'active']);
    $cashB = fixture('INSERT INTO cash_sessions (organization_id, opened_by, opening_balance, status) VALUES (?, ?, ?, ?)', [$orgB, $userB, 0, 'open']);
    $saleB = fixture(
        'INSERT INTO sales (organization_id, receipt_no, customer_id, cash_session_id, sale_date, subtotal, discount, total_amount, amount_paid, credit_amount, status, sold_by) VALUES (?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?)',
        [$orgB, "XTR$sfx", $custB, $cashB, 12345, 0, 12345, 12345, 0, 'completed', $userB]
    );
    $unitB = (int)scalar('SELECT id FROM product_units WHERE product_id = ?', [$prodB]);
    fixture('INSERT INTO sale_items (sale_id, product_id, unit_id, quantity, base_quantity, unit_price, unit_cost, subtotal, cost_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$saleB, $prodB, $unitB, 1, 1, 12345, 700, 12345, 700]);
    fixture('INSERT INTO payments (sale_id, method, amount, received_by) VALUES (?, ?, ?, ?)', [$saleB, 'cash', 12345, $userB]);
    $purB  = fixture(
        'INSERT INTO purchases (organization_id, reference_no, supplier_id, purchase_date, total_cost, amount_paid, balance, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$orgB, "XTP$sfx", $supB, $today, 7000, 0, 7000, 'draft', $userB]
    );
    $ecatB = fixture('INSERT INTO expense_categories (organization_id, name) VALUES (?, ?)', [$orgB, "XT ExpCat $sfx"]);
    $ecatA = fixture('INSERT INTO expense_categories (organization_id, name) VALUES (?, ?)', [$orgA, "XT ExpCat A $sfx"]);
    $expB  = fixture(
        'INSERT INTO expenses (organization_id, expense_code, expense_category_id, description, amount, payment_method, expense_date, recorded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$orgB, "XTE$sfx", $ecatB, 'XT expense', 2500, 'cash', $today, $userB]
    );
    $movB  = fixture(
        'INSERT INTO stock_movements (organization_id, product_id, movement_type, quantity_change, balance_after, unit_cost, reason, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$orgB, $prodB, 'purchase', 50, 50, 700, 'XT fixture', $userB]
    );
    $areaB = fixture('INSERT INTO bar_areas (organization_id, name, sort_order, active) VALUES (?, ?, ?, ?)', [$orgB, "XT Area $sfx", 99, 1]);
    $auditB = fixture('INSERT INTO audit_logs (organization_id, user_id, action, details) VALUES (?, ?, ?, ?)', [$orgB, $userB, 'xt_fixture', "XT $sfx"]);

    // ======================= 1. READS as a user of organization A ==========
    act_as($userA, $orgA);
    echo "-- Reads: an organization-A user must not see organization-B rows\n";

    check('find_category() hides org-B category', fn () => empty(find_category($catB, $conn)['data']));
    check('get_active_categories() excludes org-B category', fn () => !in_array($catB, ids_in(get_active_categories($conn)), true));
    check('find_product() hides org-B product', fn () => empty(find_product($prodB, $conn)['data']));
    check('search_products() excludes org-B product', fn () => !in_array($prodB, ids_in(search_products(['q' => '', 'category' => 0, 'status' => '', 'low' => false], 1, 1000, $conn)), true));
    check('find_customer() hides org-B customer', fn () => empty(find_customer($custB, $conn)['data']));
    check('search_customers() excludes org-B customer', fn () => !in_array($custB, ids_in(search_customers(['q' => '', 'status' => '', 'debt' => ''], 1, 1000, $conn)), true));
    check('find_supplier() hides org-B supplier', fn () => empty(find_supplier($supB, $conn)['data']));
    check('find_sale() hides org-B sale', fn () => empty(find_sale($saleB, $conn)['data']));
    check('search_sales() excludes org-B sale', fn () => !in_array($saleB, ids_in(search_sales(['q' => '', 'status' => '', 'from' => '', 'to' => ''], 1, 1000, $conn)), true));
    check('get_sale_items() hides org-B sale lines (P-031)', fn () => (get_sale_items($saleB, $conn)['data'] ?? null) === []);
    check('get_sale_payments() hides org-B payments (P-031)', fn () => (get_sale_payments($saleB, $conn)['data'] ?? null) === []);
    check('find_purchase() hides org-B purchase', fn () => empty(find_purchase($purB, $conn)['data']));
    check('search_purchases() excludes org-B purchase', fn () => !in_array($purB, ids_in(search_purchases(['q' => '', 'status' => '', 'supplier' => 0, 'from' => '', 'to' => ''], 1, 1000, $conn)), true));
    check('search_expenses() excludes org-B expense', fn () => !in_array($expB, ids_in(search_expenses(['category' => 0, 'from' => '', 'to' => ''], 1, 1000, $conn)), true));
    check('expense_category_in_organization() refuses an org-B category (P-025)', fn () => !expense_category_in_organization($ecatB, $conn));
    check('expense_category_in_organization() accepts an own category', fn () => expense_category_in_organization($ecatA, $conn));
    check('search_stock_movements() excludes org-B movement', fn () => !in_array($movB, ids_in(search_stock_movements(['product' => 0, 'type' => '', 'from' => '', 'to' => ''], 1, 1000, $conn)), true));
    check('search_audit_logs() excludes org-B audit row', fn () => !in_array($auditB, ids_in(search_audit_logs(['user' => 0, 'action' => '', 'from' => '', 'to' => ''], 1, 1000, $conn)), true), 'C4');
    check('get_all_users() excludes org-B user', fn () => !in_array($userB, ids_in(get_all_users($conn)), true));
    check('get_all_areas() excludes org-B area', fn () => !in_array($areaB, ids_in(get_all_areas(false, $conn)), true), 'C4');
    check('find_area() hides org-B area', fn () => empty(find_area($areaB, $conn)['data']), 'C4');

    $openAfter = get_open_cash_session($conn);
    $openAfterId = is_array($openAfter) ? (int)($openAfter['id'] ?? ($openAfter['data'][0]['id'] ?? 0)) : 0;
    check('get_open_cash_session() never returns the org-B session', $openAfterId !== $cashB, 'C4', "returned session id $openAfterId");

    echo "\n-- Dashboard, reports, offline snapshot, backup (organization-A view must not change)\n";
    check('dashboard get_today_figures() unchanged by org-B data', fn () => get_today_figures($conn) == $before['today'], 'C4');
    check('dashboard get_stock_totals() unchanged by org-B data', fn () => get_stock_totals($conn) == $before['stock'], 'C4');
    check('dashboard get_dashboard_counts() unchanged by org-B data', fn () => get_dashboard_counts($conn) == $before['counts'], 'C4');
    check('report query_daily_sales() unchanged by org-B sale', fn () => (query_daily_sales($dayA, $dayB, $conn)['data'] ?? []) == $before['daily'], 'C4');
    check('report query_stock_balance() unchanged by org-B product', fn () => count(query_stock_balance($conn)['data'] ?? []) === $before['balance'], 'C4');
    check('report query_customer_debts() unchanged by org-B customer', fn () => count(query_customer_debts($conn)['data'] ?? []) === $before['debts'], 'C4');

    $snapshot = sync_snapshot($conn);
    $snapProductIds  = array_map(fn ($p) => (int)($p['id'] ?? 0), $snapshot['products'] ?? []);
    $snapCustomerIds = array_map(fn ($c) => (int)($c['id'] ?? 0), $snapshot['customers'] ?? []);
    check('offline sync_snapshot() products exclude org-B product', fn () => !in_array($prodB, $snapProductIds, true));
    check('offline sync_snapshot() customers exclude org-B customer', fn () => !in_array($custB, $snapCustomerIds, true));
    $snapCash = (int)($snapshot['cash_session']['id'] ?? ($snapshot['cash']['id'] ?? 0));
    check('offline sync_snapshot() cash session is not org-B session', $snapCash !== $cashB, 'C4', "snapshot cash session id $snapCash");

    $backupProducts = ids_in(get_all_table_rows('products', $conn));
    check('backup export (get_all_table_rows) excludes org-B rows', fn () => !in_array($prodB, $backupProducts, true), 'C5');

    // ======================= 2. UPDATE by id across organizations ===========
    echo "\n-- Updates: an organization-A user must not change organization-B rows\n";
    check('set_category_status() cannot change org-B category', function () use ($catB, $conn): bool {
        set_category_status($catB, 'inactive', $conn);
        return scalar('SELECT status FROM categories WHERE id = ?', [$catB]) === 'active';
    }, 'C4');

    // ======================= 3. WRITES as a user of organization B ==========
    act_as($userB, $orgB);
    echo "\n-- Writes: new rows must carry the session's organization (B = $orgB)\n";

    /**
     * Run an app insert function, then return the organization_id of the new row.
     * The new id is captured immediately (a later SELECT resets mysqli_insert_id to 0)
     * and kept in $lastInsertId for follow-up checks.
     */
    $lastInsertId = 0;
    $orgOfNewRow = function (callable $insert, string $table) use ($conn, &$lastInsertId): int {
        $r = $insert();
        if (!($r['success'] ?? false)) {
            throw new RuntimeException("insert failed: " . ($r['msg'] ?? '?') . ' / ' . mysqli_error($conn));
        }
        $lastInsertId = (int)mysqli_insert_id($conn);
        return (int)scalar("SELECT organization_id FROM `$table` WHERE id = ?", [$lastInsertId]);
    };

    check('create_category() stores the session organization',
        fn () => $orgOfNewRow(fn () => create_category("XT Cat2 $sfx", null, $conn), 'categories') === $orgB);
    check('create_customer() stores the session organization',
        fn () => $orgOfNewRow(fn () => create_customer(['full_name' => "XT Cust2 $sfx", 'phone' => '', 'address' => '', 'credit_limit' => 0, 'status' => 'active'], $conn), 'customers') === $orgB);
    check('create_area() stores the session organization',
        fn () => $orgOfNewRow(fn () => create_area("XT Area2 $sfx", 98, $conn), 'bar_areas') === $orgB, 'C1');
    check('insert_audit_log() stores the session organization',
        fn () => $orgOfNewRow(fn () => insert_audit_log($userB, 'xt_write', null, null, "XT $sfx", $conn), 'audit_logs') === $orgB, 'C1');
    check('insert_sale() stores the session organization',
        fn () => $orgOfNewRow(fn () => insert_sale(["XTR2$sfx", null, $cashB, 1000, 0, 1000, 1000, 0, 'completed', $userB, null], $conn), 'sales') === $orgB, 'C1');
    $newSaleId = $lastInsertId;
    check('get_sale_items()/get_sale_payments() show an own sale (P-031, receipt lines and payments)',
        fn () => count(get_sale_items($saleB, $conn)['data'] ?? []) === 1 && count(get_sale_payments($saleB, $conn)['data'] ?? []) === 1);
    check('a sale just created by org B is visible to org B (find_sale)',
        fn () => $newSaleId > 0 && !empty(find_sale($newSaleId, $conn)['data']), 'C3');
    check('insert_stock_movement() stores the session organization',
        fn () => $orgOfNewRow(fn () => insert_stock_movement($prodB, 'adjustment', 1, 51, 700.0, 'test', null, 'XT write', $userB, $conn), 'stock_movements') === $orgB, 'C1');

    // ---- guard 3: the transaction must still be open (nothing committed) ----
    $stillOpen = (int)(mysqli_fetch_row(mysqli_query($conn, 'SELECT @@in_transaction'))[0] ?? 0) === 1;
    check('test transaction was never committed mid-way', $stillOpen);

    $exitCode = ($results['known'] + $results['new']) === 0 ? 0 : 1;
} catch (Throwable $e) {
    echo "\nERROR: " . get_class($e) . ': ' . $e->getMessage() . "\n";
    $exitCode = 3;
} finally {
    mysqli_rollback($conn);
    echo "\nRolled back: no data from this run was kept.\n";
}

printf("\nSummary: %d passed, %d failed (known audit findings), %d failed (new)\n",
    $results['pass'], $results['known'], $results['new']);
exit($exitCode);
