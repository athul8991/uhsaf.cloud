<?php
declare(strict_types=1);
// echo "hello";
// Keep this file PHP 7-compatible so it can explain a PHP version mismatch.
if (PHP_VERSION_ID < 80000) {
    http_response_code(500);
    echo 'UHSAF Portal requires PHP 8.0 or newer. Current PHP: ' . PHP_VERSION . '. In Hostinger hPanel open Advanced → PHP Configuration and select PHP 8.1 or PHP 8.2.';
    exit;
}
require_once __DIR__ . '/app/bootstrap.php';
redirect(current_user() ? 'app/dashboard.php' : 'app/login.php');
