<?php
declare(strict_types=1);

// Router for local PHP built-in development server: php -S 127.0.0.1:8080 router.php
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Mirror .htaccess restrictions locally
if (
    preg_match('#^/(data|deploy|includes)(/|$)#', $uriPath) ||
    preg_match('#/\.#', $uriPath) ||
    preg_match('#^/uploads/.*\.(php|phtml|phar)$#i', $uriPath) ||
    preg_match('#\.(sqlite|sqlite3|sqlite-wal|sqlite-shm|db|htpasswd)$#i', $uriPath) ||
    $uriPath === '/router.php' ||
    $uriPath === '/config.local.php'
) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo '403 Forbidden';
    exit;
}

$filePath = __DIR__ . $uriPath;
if ($uriPath !== '/' && is_file($filePath)) {
    return false;
}

if ($uriPath === '/admin' || $uriPath === '/admin/') {
    require __DIR__ . '/admin/index.php';
    return;
}

require __DIR__ . '/index.php';
