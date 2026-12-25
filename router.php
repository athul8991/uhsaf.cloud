<?php
// Local dev router for: php -S localhost:8000 router.php
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$uri = rtrim($uri, '/');
if ($uri === '') $uri = '/';

// Never execute archived versions, even during local development.
$decodedUri = rawurldecode($uri);
if (preg_match('#^/(?:\.git|bkp-old)(?:/|$)#i', $decodedUri)
    || preg_match('#^/(?:app/)?tasks-(?:dl|bkp(?:\s+copy)?)(?:\.php)?$#i', $decodedUri)) {
    http_response_code(403);
    return true;
}

// Serve existing static files directly.
$file = __DIR__ . $uri;
if ($uri !== '/' && is_file($file)) {
    return false;
}

if ($uri === '/api/notifications-count') {
    require __DIR__ . '/app/api/notifications-count.php';
    return true;
}
if (preg_match('#^/api(?:/.*)?$#i', $uri)) {
    require __DIR__ . '/app/api/index.php';
    return true;
}

if (preg_match('#^/([a-z0-9_-]+)$#i', $uri, $m)) {
    $target = __DIR__ . '/app/' . $m[1] . '.php';
    if (is_file($target)) { require $target; return true; }
}

require __DIR__ . '/index.php';
return true;
