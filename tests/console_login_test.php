<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // S0 safety: command-line only

// ============================================================================
// Console login test for Umucyo Bar.
//
// Verifies that a user can log in and reach the dashboard (not just the
// login page). Runs entirely from the command line against the local
// Apache listener; no browser needed.
//
// Credentials verified against database/seed.sql:
//   username : password
//   -------  ----------------
//   admin    Admin@123
//   manager  Admin@123
//   cashier  Admin@123
//   stock    Admin@123
// ============================================================================

define('BASE_PATH', __DIR__ . '/..');
define('APP_PATH', BASE_PATH . '/app');
define('APP_ENV', 'testing');
define('APP_DEBUG', false);

require_once APP_PATH . '/config/app.php';
require __DIR__ . '/require_test_database.php'; // writes rows: *_test databases only
require_once APP_PATH . '/config/connection.php';
require_test_database_connected($conn);
require_once APP_PATH . '/Helpers/php_helper.php';
require_once APP_PATH . '/Helpers/app_helper.php';
require_once APP_PATH . '/Middleware/auth.php';
require_once APP_PATH . '/Helpers/tenant_context.php';
require_once APP_PATH . '/Helpers/app_helper.php';
require_once APP_PATH . '/config/connection.php';
require_once APP_PATH . '/Helpers/logger.php';
require_once APP_PATH . '/Helpers/php_helper.php';

$results = ['pass' => 0, 'fail' => 0, 'notes' => []];   // counters start at 0 (an undefined 'fail' key printed a warning)

function check(string $name, bool $ok, string $detail = ''): void
{
    global $results;
    if ($ok) {
        $results['pass']++;
        echo "PASS  $name\n";
    } else {
        $results['fail']++;
        $results['notes'][] = $name . ($detail ? " - $detail" : '');
        echo "FAIL  $name\n";
    }
}

// 1. Database connects.
check('database connects', isset($conn) && $conn instanceof mysqli && mysqli_ping($conn));

// 2. Credentials resolve to an active user in the default organization.
$row = find_user_by_username('admin', $conn);
check('find_user_by_username admin', $row['success'] && !empty($row['data']));
if ($row['success'] && !empty($row['data'])) {
    $u = $row['data'][0];
    check('admin is active', ($u['status'] ?? '') === 'active');
    check('admin has a role', !empty($u['role_name']));
    check('admin belongs to default organization', (int)($u['organization_id'] ?? 0) === 1);
    check('admin password verifies', password_verify('Admin@123', $u['password_hash'] ?? ''));
}

// 3. Perform a real login and confirm the session is populated.
$loggedIn = login_user($conn, 'admin', 'Admin@123');
check('login_user returns true', $loggedIn);
if ($loggedIn) {
    check('session has user', isset($_SESSION['user']));
    check('session user id is 1', (int)($_SESSION['user']['id'] ?? 0) === 1);
    check('session role is owner', $_SESSION['user']['role'] ?? '' === 'owner');
    check('session organization id is 1', (int)($_SESSION['user']['organization_id'] ?? 0) === 1);

    // 4. Require the active organization (the guard wired into route.php).
    ob_start();
    try {
        $orgId = current_organization_id();
        check('current_organization_id() in session', $orgId === 1);
        $status = organization_status($orgId);
        check('organization is active', $status === 'active');
    } catch (Throwable $e) {
        check('require_active_organization() passes', false, $e->getMessage());
    }
    ob_end_clean();

    // 5. Hit the dashboard through the real front controller.
    $dashboard = @file_get_contents('http://localhost/route.php?url=dashboard');
    $ok = $dashboard !== false && strlen($dashboard) > 500 && strpos($dashboard, 'Umucyo Bar') !== false;
    check('dashboard loads', $ok);
    if (!$ok) {
        echo '--- dashboard body (first 1000 chars) ---' . PHP_EOL;
        echo (substr($dashboard ?? '', 0, 1000)) . PHP_EOL;
    }

    // 6. A non-logged-in user is redirected to the login page.
    $noSession = @file_get_contents('http://localhost/route.php?url=dashboard');
    $redirected = $noSession !== false && strpos($noSession, 'auth/login') !== false;
    check('anonymous user redirected to login', $redirected);
}

// ---- summary ---------------------------------------------------------------
echo PHP_EOL;
echo $results['pass'] . ' passed, ' . $results['fail'] . ' failed' . PHP_EOL;
if (!empty($results['notes'])) {
    echo 'Failures:' . PHP_EOL;
    foreach ($results['notes'] as $note) {
        echo '  - ' . $note . PHP_EOL;
    }
}
exit($results['fail'] > 0 ? 1 : 0);
