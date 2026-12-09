<?php
// Dev router for the PHP built-in server: serves static files directly,
// routes everything else through route.php (the .htaccess rewrite).
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$hasUrlParam = !empty($_GET['url']);
if ($uri !== '/' && $uri !== '' && file_exists(__DIR__ . $uri) && !is_dir(__DIR__ . $uri)) {
    return false;
}
// The built-in server does not read .htaccess, so apply the same rewrite here:
// /auth/login -> route.php?url=auth/login. Without it every page falls back to
// the dashboard and the login redirect loops.
if (!$hasUrlParam) {
    $_GET['url'] = ltrim($uri, '/');
}
require __DIR__ . '/route.php';
