<?php
/** Temporary DB diagnostic page. Delete after resolving the connection issue. */
declare(strict_types=1);

$diagKey = 'uhsaf-db-check-2026';
$givenKey = (string) ($_GET['key'] ?? '');
if (!hash_equals($diagKey, $givenKey)) {
    http_response_code(404);
    exit('Not found.');
}

header('Content-Type: text/plain; charset=utf-8');
$cfg = require __DIR__ . '/config.php';

echo 'PHP: ' . PHP_VERSION . PHP_EOL;
echo 'pdo_mysql: ' . (extension_loaded('pdo_mysql') ? 'enabled' : 'MISSING') . PHP_EOL;
echo 'db.host: ' . $cfg['db']['host'] . ':' . $cfg['db']['port'] . PHP_EOL;
echo 'db.name: ' . $cfg['db']['name'] . PHP_EOL;
echo 'db.user: ' . $cfg['db']['user'] . PHP_EOL;
echo PHP_EOL . 'Connection:' . PHP_EOL;

if (!extension_loaded('pdo_mysql')) {
    echo 'FAILED - enable pdo_mysql in hPanel -> PHP Configuration' . PHP_EOL;
    exit;
}

$dsn = sprintf(
    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
    $cfg['db']['host'],
    (int) $cfg['db']['port'],
    $cfg['db']['name'],
    $cfg['db']['charset'] ?? 'utf8mb4'
);

try {
    $pdo = new PDO($dsn, $cfg['db']['user'], $cfg['db']['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    echo 'OK' . PHP_EOL;
    $tables = [];
    foreach ($pdo->query('SHOW TABLES') as $row) $tables[] = (string) $row[0];
    echo 'Tables (' . count($tables) . '): ' . implode(', ', $tables) . PHP_EOL;
    foreach (['api_tokens', 'departments', 'designations', 'super_admins', 'admins', 'users', 'employees'] as $t) {
        if (!in_array($t, $tables, true)) echo 'MISSING TABLE: ' . $t . PHP_EOL;
    }
    $cols = [];
    foreach ($pdo->query('SHOW COLUMNS FROM notifications') as $row) $cols[] = (string) $row['Field'];
    echo 'notifications.link column: ' . (in_array('link', $cols, true) ? 'OK' : 'MISSING (run create_api_tables.sql)') . PHP_EOL;
} catch (Throwable $e) {
    echo 'FAILED: ' . $e->getMessage() . PHP_EOL;
    echo 'Fix: check db.host, db.name, db.user, db.pass and All Privileges in Hostinger hPanel -> Databases.' . PHP_EOL;
}
