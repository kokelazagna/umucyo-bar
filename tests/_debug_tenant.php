<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // S0 safety: command-line only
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

function db_value(string $sql, array $p = []): mixed
{
    global $conn;
    $r = executeQuery($sql, $p, $conn);
    return !empty($r['data']) ? array_values($r['data'][0])[0] : null;
}

function db_run(string $sql, array $p = []): void
{
    global $conn;
    executeQuery($sql, $p, $conn);
}

Tenant::bootstrap($conn);
$te2 = Tenant::bootstrapAndAddOrganization($conn);
echo "Second org id: $te2\n";
$ORG = 1;
$ORG2 = $te2;

// 1. product insert
echo "1 before product insert\n";
$te2Product = db_value(
    "INSERT INTO products (organization_id, product_code, name, barcode, category_id, base_unit, uom, default_price, buying_price, min_stock, status, created_by, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
    [$ORG2, 'TE2A', 'Tenant Product A', 'BAR_TEA', 1, 'pce', 'piece', 1500, 1000, 5, 'active', 1, 1]
);
echo "2 after product insert, te2Product: " . var_export($te2Product, true) . "\n";
