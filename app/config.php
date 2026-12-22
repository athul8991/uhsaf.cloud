<?php
return [
    'app_name' => 'UHSAF Portal',
    'base_url' => '', // set '/uhsaf' if hosted in a subfolder

    'db' => [
        'host' => 'srv1836.hstgr.io',
        'port' => 3306,
        'name' => 'u245114243_uhsaf_portal',
        'user' => 'u245114243_uhsaf_admin',
        'pass' => 'W!>0$BiW~f7', // XAMPP default; change for production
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
