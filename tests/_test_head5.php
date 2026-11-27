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

// small helpers (all reads through executeQuery, tenant-scoped)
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

// ---- seed a second organization + location -------------------------------

Tenant::bootstrap($conn);
$te2 = Tenant::bootstrapAndAddOrganization($conn);
echo "Second org id: $te2\n";

