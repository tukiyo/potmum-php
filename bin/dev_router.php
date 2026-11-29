<?php
declare(strict_types=1);

/**
 * Local development router for PHP built-in server:
 *   php -S 127.0.0.1:8080 -t public bin/dev_router.php
 */
$uriPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
$publicFile = dirname(__DIR__) . '/public' . rawurldecode($uriPath);

// Always route article attachments through PHP authentication check
if (str_starts_with($uriPath, '/uploads/attachment_files/')) {
    require dirname(__DIR__) . '/public/index.php';
    return true;
}

if ($uriPath !== '/' && is_file($publicFile)) {
    return false;
}

require dirname(__DIR__) . '/public/index.php';
