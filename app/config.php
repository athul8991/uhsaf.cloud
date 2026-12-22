<?php
return [
    'app_name' => 'UHSAF Portal',
    'base_url' => '', // set '/uhsaf' if hosted in a subfolder

    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'uhsaf_portal',
        'user' => 'root',
        'pass' => '', // XAMPP default; change for production
        'charset' => 'utf8mb4',
    ],

    // Role labels (new standalone system)
    'admin_roles' => ['admin', 'super_admin'],
    'super_roles' => ['super_admin'],

    'notification_poll_ms' => 20000,

    // Temporary diagnostic key: set e.g. 'uhsaf-check-123', then open
    // https://yourdomain.com/app/check.php?key=uhsaf-check-123 (clear it after fixing).
    'diag_key' => '',
];
