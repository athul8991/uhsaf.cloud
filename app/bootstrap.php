<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';

// An inactive account is logged out before any page can view, edit or upload data.
// Pure /api/* routes authenticate via Bearer token (api_authenticate_header()), so
// skip PHP-session verification there to avoid one needless DB connection per poll.
$requestPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '');
$isMobileApi = (bool) preg_match('#^/api(?:/|$)#i', $requestPath)
    && !preg_match('#^/api/notifications-count(?:/|$)#i', $requestPath);
if (!$isMobileApi) enforce_active_session();
