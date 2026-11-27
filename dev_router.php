<?php
// Dev router for the PHP built-in server: serves static files directly,
// routes everything else through route.php (the .htaccess rewrite).
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$hasUrlParam = !empty($_GET['url']);
if ($uri !== '/' && $uri !== '' && file_exists(__DIR__ . $uri) && !is_dir(__DIR__ . $uri)) {
    return false;
}
// Barrier: /route.php itself must also be routed through route.php when a
// ?url= query is present (the built-in server does not read .htaccess).
if ($hasUrlParam) {
    require __DIR__ . '/route.php';
    exit;
}
require __DIR__ . '/route.php';
