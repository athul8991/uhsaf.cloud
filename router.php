<?php
// Local dev router for: php -S localhost:8000 router.php
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$uri = rtrim($uri, '/');
if ($uri === '') $uri = '/';

// Serve existing static files directly.
$file = __DIR__ . $uri;
if ($uri !== '/' && is_file($file)) {
    return false;
}

if (preg_match('#^/api/([a-z0-9_-]+)$#i', $uri, $m)) {
    $target = __DIR__ . '/app/api/' . $m[1] . '.php';
    if (is_file($target)) { require $target; return true; }
}

if (preg_match('#^/([a-z0-9_-]+)$#i', $uri, $m)) {
    $target = __DIR__ . '/app/' . $m[1] . '.php';
    if (is_file($target)) { require $target; return true; }
}

require __DIR__ . '/index.php';
return true;
