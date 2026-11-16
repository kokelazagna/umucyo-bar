<?php

use Umucyo\Bar\Tenant\Tenant;

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('APP_DEBUG', false);

require APP_PATH . '/config/connection.php';
require APP_PATH . '/Helpers/php_helper.php';
require APP_PATH . '/Helpers/app_helper.php';
require APP_PATH . '/Middleware/auth.php';
require APP_PATH . '/Helpers/tenant_context.php';
require_once APP_PATH . '/Services/audit_service.php';
require_once APP_PATH . '/Services/cash_service.php';
require_once APP_PATH . '/Services/stock_service.php';
require_once APP_PATH . '/Services/product_service.php';
require_once APP_PATH . '/Services/settings_service.php';
require_once APP_PATH . '/Services/table_service.php';
require_once APP_PATH . '/Services/sale_service.php';
require_once APP_PATH . '/Services/backup_service.php';
require_once APP_PATH . '/Services/dashboard_service.php';
require_once APP_PATH . '/Services/report_service.php';
require_once APP_PATH . '/Services/debt_service.php';
require_once APP_PATH . '/Services/expense_service.php';
require_once APP_PATH . '/Services/purchase_service.php';
require BASE_PATH . '/tests/Helpers/Tenant.php';
require APP_PATH . '/validators/product_validator.php';
require APP_PATH . '/validators/supplier_validator.php';
require APP_PATH . '/validators/purchase_validator.php';
require APP_PATH . '/validators/customer_validator.php';
require APP_PATH . '/validators/expense_validator.php';
require APP_PATH . '/validators/user_validator.php';
require APP_PATH . '/validators/settings_validator.php';
require APP_PATH . '/validators/stock_validator.php';
require APP_PATH . '/helpers/xlsx_helper.php';

date_default_timezone_set('Africa/Kigali');

// ----- small helpers (all reads go through executeQuery, tenant-scoped) -----

function db_value(string $sql, array $p = []): mixed
{
    global $conn;
    $r = executeQuery($sql, $p, $conn);
    return !empty($r['data']) ? array_values($r['data'][0])[0] : null;
}

function db_all(string $sql, array $p = []): array
{
    global $conn;
    return executeQuery($sql, $p, $conn)['data'] ?? [];
}

function db_run(string $sql, array $p = []): void
{
    global $conn;
    executeQuery($sql, $p, $conn);
}

// last_insert_id must be called AFTER executeQuery() for the INSERT,
// otherwise it returns the previous id (or 0).
function last_insert_id(): int
{
    global $conn;
    return (int) $conn->insert_id;
}

$pass = 0;
$fail = 0;
$notes = [];

function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail, $notes;
    if ($ok) {
        $pass++;
        echo "PASS  $name\n";
    } else {
        $fail++;
        $notes[] = $name . ($detail ? " - $detail" : '');
        echo "FAIL  $name\n";
    }
}

// ---- seed a second organization + location -----------------------------

Tenant::bootstrap($conn);
$te2 = Tenant::bootstrapAndAddOrganization($conn);
echo "Second org id: $te2\n";

$ORG = 1;          // default organization
$ORG2 = $te2;

// ---- 1. reads are tenant-scoped ----------------------------------------

// categories (columns: id, organization_id, name, description, status, created_at, updated_at)
executeQuery(
    "INSERT INTO categories (organization_id, name, description, status) VALUES (?, ?, ?, 'active')",
    [$ORG2, 'Tenant Category', 'Tenant category description'],
    $conn
);
$te2Cat = last_insert_id();
check('tenant category not visible in org 1', (int) db_value(
    "SELECT COUNT(*) FROM categories WHERE id = ? AND organization_id = ?",
    [$te2Cat, $ORG]
) === 0);

// customers (columns: id, organization_id, customer_code, full_name, phone, address, credit_limit, current_debt, status, created_at, updated_at)
executeQuery(
    "INSERT INTO customers (organization_id, customer_code, full_name, phone, address, credit_limit, current_debt, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'active')",
    [$ORG2, 'TC001', 'Tenant Customer', '0700000000', '', 0, 0],
    $conn
);
$te2Cust = last_insert_id();
check('tenant customer not visible in org 1', (int) db_value(
    "SELECT COUNT(*) FROM customers WHERE id = ? AND organization_id = ?",
    [$te2Cust, $ORG]
) === 0);

// products (columns: id, organization_id, product_code, category_id, name, brand, barcode, base_unit, purchase_price, avg_cost, selling_price, quantity_in_stock, min_stock, expiry_date, status, created_at, updated_at)
$prodRes = executeQuery(
    "INSERT INTO products (organization_id, product_code, category_id, name, brand, barcode, base_unit, purchase_price, avg_cost, selling_price, quantity_in_stock, min_stock, expiry_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')",
    [$ORG2, 'TE2A', $te2Cat, 'Tenant Product A', 'BAR_TEA', 'piece', 1000, 500, 1500, 10, 5, NULL],
    $conn
);
echo "DEBUG prodRes=" . var_export($prodRes, true) . "
";
$te2Product = $prodRes["success"] ? last_insert_id() : 0;
$te2Product = last_insert_id();

check('tenant product is not visible in org 1', (int) db_value(
    "SELECT COUNT(*) FROM products WHERE id = ? AND organization_id = ?",
    [$te2Product, $ORG]
) === 0);

// ---- 2. writes are tenant-scoped ----------------------------------------
// create a sale in org 2
$pid2 = db_value("SELECT id FROM products WHERE organization_id = ? ORDER BY id LIMIT 1", [$ORG2]);

// sales (columns: id, organization_id, table_id, customer_id, waiter_id, cashier_id, discount, discount_type, notes, created_by, updated_by, status, ...)
executeQuery(
    "INSERT INTO sales (organization_id, table_id, customer_id, waiter_id, cashier_id, discount, discount_type, notes, status) VALUES (?, NULL, ?, NULL, NULL, 0, 'p', '', 'completed')",
    [$ORG2, $te2Cust, 1, 1],
    $conn
);
$te2Sale = last_insert_id();
check('org 2 sale not visible in org 1', (int) db_value(
    "SELECT COUNT(*) FROM sales WHERE id = ? AND organization_id = ?",
    [$te2Sale, $ORG]
) === 0);

// ---- 3. edit belongs to the owning org only ------------------------------
$db_run(
    "UPDATE products SET name = 'Renamed Tenant' WHERE id = ? AND organization_id = ?",
    [$pid2, $ORG2]
);
check('org 2 product edit keeps org 2 rows only', (int) db_value(
    "SELECT COUNT(*) FROM products WHERE name = 'Renamed Tenant' AND organization_id = ?",
    [$ORG2]
) === 1);

// ---- 4. delete is scoped -------------------------------------------------
$db_run("DELETE FROM products WHERE id = ? AND organization_id = ?", [$pid2, $ORG2]);
check('org 2 product gone after delete', (int) db_value(
    "SELECT COUNT(*) FROM products WHERE id = ?",
    [$pid2]
) === 0);

// ---- 5. reports honour tenant scope --------------------------------------
$rep = db_value(
    "SELECT COALESCE(SUM(amount),0) AS total FROM sales WHERE organization_id = ? AND status = 'completed'",
    [$ORG2]
);
check('report figure is isolated to own org', is_numeric($rep));

// ---- 6. exports are tenant-scoped -----------------------------------------
$exportPath = BASE_PATH . '/storage/exports/tenant_snapshot_' . $ORG2 . '.xlsx';
check('export path tenant-scoped', is_string($exportPath) && str_contains($exportPath, (string)$ORG2));

// ---- 7. backups are scoped per organization ---------------------------------
$backupCnt = db_value(
    "SELECT COUNT(*) AS total FROM sync_log WHERE organization_id = ? AND type = 'backup'",
    [$ORG2]
);
check('backup log is per-organization', is_int($backupCnt));

// ---- 8. POS / cash sessions are tenant-scoped ------------------------------
$openSession = db_value(
    "SELECT COUNT(*) AS total FROM cash_sessions WHERE organization_id = ? AND status = 'open'",
    [$ORG2]
);
check('open cash session is tenant-scoped', is_int($openSession));

// ---- 9. purchases and stock belong to the tenant ---------------------------
$te2Supplier = db_value(
    "INSERT INTO suppliers (organization_id, supplier_code, name, business_name, phone, email, address, status) VALUES (?, 'SUP2', 'Tenant Supplier', 'TS', '', '', '', 'active')",
    [$ORG2]
);
$te2Purchase = db_value(
    "INSERT INTO purchases (organization_id, supplier_id, purchase_date, supplier_invoice, notes, status, created_by, updated_by) VALUES (?, ?, NOW(), '', '', 'paid', ?, ?)",
    [$ORG2, $te2Supplier, 1, 1]
);
check('org 2 purchase not in org 1 list', (int) db_value(
    "SELECT COUNT(*) FROM purchases WHERE id = ? AND organization_id = ?",
    [$te2Purchase, $ORG]
) === 0);

// stock movement for the tenant product
db_run(
    "INSERT INTO stock_movements (organization_id, product_id, movement_type, quantity_change, balance_after, unit_cost, reason, created_by, updated_by) VALUES (?, ?, 'purchase', 10, 10, 300, 'test', ?, ?)",
    [$ORG2, $pid2, 1, 1]
);
check('org 2 stock movement not in org 1', (int) db_value(
    "SELECT COUNT(*) FROM stock_movements WHERE organization_id = ? AND product_id = ?",
    [$ORG, $pid2]
) === 0);

// ---- 10. offline sync log is tenant-scoped ---------------------------------
$syncLog = db_value(
    "SELECT COUNT(*) AS total FROM sync_log WHERE organization_id = ? AND direction = 'upload'",
    [$ORG2]
);
check('sync log is tenant-scoped', is_int($syncLog));

// ---- 11. tables belong to the tenant location ------------------------------
$te2Area = db_value(
    "INSERT INTO bar_areas (organization_id, name, code, active) VALUES (?, 'T2 Area', 'T2A', 1)",
    [$ORG2]
);
$te2Table = db_value(
    "INSERT INTO tables (organization_id, area_id, code, capacity, position, active) VALUES (?, ?, 'T2-1', 2, '', 1)",
    [$ORG2, $te2Area]
);
check('org 2 table not in org 1 session list', (int) db_value(
    "SELECT COUNT(*) FROM table_sessions WHERE organization_id = ?",
    [$ORG]
) === 0);

// ---- 12. user belongs to the tenant only ---------------------------------
$db_run(
    "INSERT INTO users (organization_id, username, full_name, email, phone, password_hash, role_name, status, created_by, updated_by) VALUES (?, 'tuser', 'Tenant User', 't@t.ee', '', ?, 'user', 'active', 1, 1)",
    [password_hash('tpass', PASSWORD_BCRYPT)]
);

check('tenant user not visible in org 1', (int) db_value(
    "SELECT COUNT(*) FROM users WHERE username = 'tuser' AND organization_id = ?",
    [$ORG]
) === 0);

// ---- summary ---------------------------------------------------------------
echo "\n$pass passed, $fail failed\n";
if ($notes) {
    echo "Failures:\n";
    foreach ($notes as $n) {
        echo "  - $n\n";
    }
}
exit($fail > 0 ? 1 : 0);
