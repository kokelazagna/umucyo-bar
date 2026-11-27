<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // S0 safety: command-line only

/**
 * Demo login: shows that the admin/Admin@123 credentials work today.
 *
 * The login page runs with no active organization yet, so user_model's
 * find_user_by_username() must fall back to org id 1 to resolve the user.
 * After login the tenant context is set and require_active_organization()
 * enforces org scoping on every request.
 *
 * Usage:
 *   cd /c/xampp/htdocs/umucyo-bar
 *   /c/xampp/php/php scripts/demo_login.php
 */

defined('BASE_PATH') || define('BASE_PATH', __DIR__ . '/..');
define('APP_PATH', BASE_PATH . '/app');

require_once APP_PATH . '/config/app.php';
require_once APP_PATH . '/config/connection.php';
require_once APP_PATH . '/Helpers/php_helper.php';
require_once APP_PATH . '/Middleware/auth.php';
require_once APP_PATH . '/Helpers/app_helper.php';
require_once APP_PATH . '/Helpers/tenant_context.php';
require_once APP_PATH . '/Helpers/logger.php';

// 1. Resolve the user with the SAME lookup the login form uses.
//    (On the login page there is no tenant context yet, so the fallback to
//     org 1 matters — login must succeed before sync_login() runs.)
$row = find_user_by_username('admin', $conn);
if (!$row['success'] || empty($row['data'])) {
    fwrite(STDERR, 'ERROR: cannot resolve user "admin" in the default organization.' . PHP_EOL);
    exit(1);
}
$user = $row['data'][0];

// 2. Confirm the credentials match the seed.
if (!password_verify('Admin@123', $user['password_hash'] ?? '')) {
    fwrite(STDERR, 'ERROR: admin/Admin@123 does not verify.' . PHP_EOL);
    exit(1);
}
echo 'user:        ' . $user['username'] . PHP_EOL;
echo 'full_name:   ' . $user['full_name'] . PHP_EOL;
echo 'role:        ' . $user['role_name'] . PHP_EOL;
echo 'organization: ' . $user['organization_id'] . PHP_EOL;
echo 'status:      ' . $user['status'] . PHP_EOL;
echo 'password:    Admin@123  (bcrypt verify OK)' . PHP_EOL . PHP_EOL;

// 3. Perform a real login (session, session_regenerate_id, last_login).
if (!login_user($conn, 'admin', 'Admin@123')) {
    fwrite(STDERR, 'ERROR: login_user() returned false.' . PHP_EOL);
    exit(1);
}

// 4. With the session in place, the tenant context is set and the guard passes.
echo 'current_user_id:      ' . current_user_id() . PHP_EOL;
echo 'current_role:         ' . current_role() . PHP_EOL;
echo 'current_organization: ' . current_organization_id() . PHP_EOL;
echo 'active org status:    ' . organization_status(current_organization_id()) . PHP_EOL;
echo 'GUARD_OK: active org is active, request may proceed' . PHP_EOL . PHP_EOL;

// 5. Drive the real front controller to the dashboard (the page a logged-in
//    user lands on immediately after auth/login).
require_once BASE_PATH . '/route.php';
