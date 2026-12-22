<?php
// PHP 7-compatible diagnostic page (no match/arrow functions) so it still runs
// even if Hostinger is using an older PHP version.
$cfg = require __DIR__ . '/config.php';
$remote = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
$local = ($remote === '127.0.0.1' || $remote === '::1');
$diagKey = isset($cfg['diag_key']) ? (string) $cfg['diag_key'] : '';
$givenKey = isset($_GET['key']) ? (string) $_GET['key'] : '';
if (!$local && ($diagKey === '' || !hash_equals($diagKey, $givenKey))) {
    http_response_code(404);
    exit('Not found. Add a diag_key in app/config.php and open check.php?key=YOUR_KEY');
}

header('Content-Type: text/plain; charset=utf-8');
function line($label, $value) { echo $label . ': ' . $value . PHP_EOL; }

line('PHP version', PHP_VERSION . (PHP_VERSION_ID >= 80000 ? ' (OK)' : ' (REQUIRED: 8.0+)'));
line('pdo_mysql', extension_loaded('pdo_mysql') ? 'enabled (OK)' : 'MISSING (enable in hPanel → PHP Configuration)');
line('session save path', session_save_path() ?: '(default)');
line('base_url', isset($cfg['base_url']) ? (string) $cfg['base_url'] : '(not set)');
line('db.host', $cfg['db']['host'] . ':' . $cfg['db']['port']);
line('db.name', $cfg['db']['name']);
line('db.user', $cfg['db']['user']);

echo PHP_EOL . 'Required files:' . PHP_EOL;
$files = [
    'app/config.php', 'app/bootstrap.php', 'app/lib/helpers.php',
    'app/lib/db.php', 'app/lib/auth.php', 'app/partials/layout.php',
    'app/login.php', 'app/dashboard.php', 'public/assets/css/portal.css',
    'public/assets/js/portal.js',
];
$missing = [];
foreach ($files as $f) {
    $ok = is_file(__DIR__ . '/../' . $f);
    if (!$ok) $missing[] = $f;
    echo '  ' . ($ok ? 'OK  ' : 'MISS') . '  ' . $f . PHP_EOL;
}

echo PHP_EOL . 'Database:' . PHP_EOL;
if (!extension_loaded('pdo_mysql')) {
    echo '  SKIPPED - pdo_mysql is disabled' . PHP_EOL;
} else {
    try {
        $dsn = 'mysql:host=' . $cfg['db']['host'] . ';port=' . (int) $cfg['db']['port'] . ';dbname=' . $cfg['db']['name'] . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $cfg['db']['user'], $cfg['db']['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $tables = [];
        foreach ($pdo->query('SHOW TABLES') as $row) $tables[] = $row[0];
        line('  Connection', 'OK');
        line('  Tables (' . count($tables) . ')', implode(', ', $tables));
        foreach (['super_admins', 'admins', 'users', 'employees', 'tasks'] as $t) {
            if (!in_array($t, $tables, true)) echo '  MISSING TABLE: ' . $t . ' (import hostinger_clean.sql)' . PHP_EOL;
        }
    } catch (Throwable $e) {
        echo '  FAILED: ' . $e->getMessage() . PHP_EOL;
        echo '  Fix: check db.name (must include Hostinger u123456789_ prefix), db.user, db.pass, and All Privileges.' . PHP_EOL;
    }
}
