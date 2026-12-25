<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
if (!current_user()) { echo json_encode(['unread' => 0, 'latest_id' => null]); exit; }
try {
    $rows = is_admin() ? safe_list('notifications') : employee_owned_rows('notifications');
    $unread = 0;
    $latestId = null;
    $latestTs = -1;
    foreach ($rows as $r) {
        if (empty($r['is_read'])) $unread++;
        $id = (string) ($r['id'] ?? '');
        $ts = strtotime((string) ($r['created_at'] ?? '')) ?: 0;
        if ($id !== '' && ($ts > $latestTs || ($ts === $latestTs && (int) $id > (int) ($latestId ?? 0)))) {
            $latestTs = $ts;
            $latestId = $id;
        }
    }
    echo json_encode(['unread' => $unread, 'latest_id' => $latestId]);
} catch (Throwable $e) {
    echo json_encode(['unread' => 0, 'latest_id' => null, 'error' => 'Notification count temporarily unavailable']);
}
