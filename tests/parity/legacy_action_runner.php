<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; } // command-line only

// ============================================================================
// Runs ONE legacy controller action, exactly as route.php would after its
// session and CSRF checks, and prints the outcome as JSON on the last line.
// Used by tests/legacy_master_data_reference.php (one child process per
// action, because the legacy controllers end with redirect() → exit).
//
// Input (argv[1]): a JSON file {user: {id, role, organization_id}, module,
// action, post: {...}}. Output: {"code": int|false, "flash": [...], "errors": [...]}
// SAFETY: refuses unless DB_DATABASE (env) and the connected database end in _test.
// ============================================================================

define('BASE_PATH', dirname(__DIR__, 2));
define('APP_PATH', BASE_PATH . '/app');
define('APP_DEBUG', false);

if (!preg_match('/_test$/', (string)(getenv('DB_DATABASE') ?: ''))) {
    fwrite(STDERR, "REFUSED: set DB_DATABASE to a database ending in _test.\n");
    exit(2);
}
$job = json_decode((string)file_get_contents($argv[1] ?? ''), true);
if (!is_array($job)) {
    fwrite(STDERR, "Usage: legacy_action_runner.php <job.json>\n");
    exit(2);
}

$_SESSION = [];
require_once BASE_PATH . '/app/config/connection.php';
require_once BASE_PATH . '/app/Middleware/auth.php';
require_once BASE_PATH . '/app/Helpers/php_helper.php';
require_once BASE_PATH . '/app/Helpers/app_helper.php';
require_once BASE_PATH . '/app/Helpers/tenant_context.php';
$liveDb = (string)(mysqli_fetch_row(mysqli_query($conn, 'SELECT DATABASE()'))[0] ?? '');
if (!preg_match('/_test$/', $liveDb)) {
    fwrite(STDERR, "REFUSED: connected database is '$liveDb'.\n");
    exit(2);
}
date_default_timezone_set('Africa/Kigali');

$_SESSION['user'] = [
    'id' => (int)$job['user']['id'], 'full_name' => 'Parity ' . $job['user']['role'], 'username' => 'parity',
    'role' => $job['user']['role'], 'organization_id' => (int)$job['user']['organization_id'], 'organization_name' => '',
];
// Optional session values a page would have set before the POST (B7: the POS
// one-time token `pos_token`, set by pos/index; B8: the per-form one-time
// tokens `table_tokens` [action => token], set by table/index and
// table/session). Only whitelisted keys.
foreach ((array)($job['session'] ?? []) as $key => $value) {
    if (!in_array($key, ['pos_token', 'table_tokens'], true)) {
        fwrite(STDERR, "REFUSED session key: $key\n");
        exit(2);
    }
    $_SESSION[$key] = $key === 'table_tokens' ? array_map('strval', (array)$value) : (string)$value;
}
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = $job['post'] ?? [];
$_GET = [];

ob_start();
register_shutdown_function(function (): void {
    $html = (string)ob_get_clean();
    $errors = [];
    if (preg_match('/<div class="alert alert-danger">(.*?)<\/div>/s', $html, $m)
        && preg_match_all('/<li>(.*?)<\/li>/s', $m[1], $items)) {
        $errors = array_map(fn ($s) => html_entity_decode(trim($s), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $items[1]);
    }
    // JSON endpoints (json_response, e.g. pos/checkout) answer with a JSON body.
    $json = json_decode(trim($html), true);
    echo "\n" . json_encode([
        'code' => http_response_code(),
        'flash' => $_SESSION['_flash'] ?? [],
        'errors' => $errors,
        'json' => is_array($json) ? $json : null,
        'session_pos_token' => $_SESSION['pos_token'] ?? null,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
});

// Optional "preload": legacy files the controller forgets to include (B5 found two:
// stock_controller → sale_model.php update_product_stock; purchase_controller →
// supplier_validator.php validate_cancel_reason). Through route.php those actions
// end in a fatal error; preloading measures the intended legacy behaviour. Only
// files under app/Models or app/validators are accepted.
foreach ((array)($job['preload'] ?? []) as $file) {
    if (!preg_match('#^app/(Models|validators)/[a-z_]+\.php$#', (string)$file)) {
        fwrite(STDERR, "REFUSED preload: $file
");
        exit(2);
    }
    require_once BASE_PATH . '/' . $file;
}

$module = (string)$job['module'];
require_once APP_PATH . "/Controllers/{$module}_controller.php";
$handler = 'handle' . ucfirst($module) . 'Request';
$handler((string)$job['action'], [], $conn);
