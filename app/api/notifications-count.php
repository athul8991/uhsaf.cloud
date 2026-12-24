<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
header('Content-Type: application/json');
if (!current_user()) { echo json_encode(['unread' => 0]); exit; }
try {
    $rows = is_admin() ? noco()->list('notifications', [], 200, '-createdAt') : employee_owned_rows('notifications');
    $unread = 0;
    foreach ($rows as $r) if (empty($r['is_read'])) $unread++;
    echo json_encode(['unread' => $unread]);
} catch (Throwable $e) {
    echo json_encode(['unread' => 0, 'error' => 'Notification count temporarily unavailable']);
}
