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

date_default_timezone_set('Africa/Kigali');

echo "1 conn ok: " . ($conn ? 'yes' : 'no') . "\n";
echo "2 session status: " . session_status() . "\n";

Tenant::bootstrap($conn);
echo "3 bootstrap done\n";
Tenant::bootstrapAndAddOrganization($conn);
echo "4 te2 done\n";
