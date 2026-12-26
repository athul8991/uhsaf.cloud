<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
if (!current_user()) { echo json_encode(['unread' => 0, 'latest_id' => null, 'latest_title' => null, 'latest_link' => null]); exit; }
try {
    if (!empty($GLOBALS['session_validation_failed'])) {
        http_response_code(503);
        echo json_encode(['error' => 'Notification count temporarily unavailable']);
        exit;
    }
    $rows = is_admin() ? safe_list('notifications') : employee_owned_rows('notifications');
    if (!empty($GLOBALS['page_error'])) {
        http_response_code(503);
        echo json_encode(['error' => 'Notification count temporarily unavailable']);
        exit;
    }
    $unread = 0;
    $latestId = null;
    $latestTs = -1;
    $latestRow = null;
    foreach ($rows as $r) {
        if (empty($r['is_read'])) $unread++;
        $id = (string) ($r['id'] ?? '');
        $ts = strtotime((string) ($r['created_at'] ?? '')) ?: 0;
        if ($id !== '' && ($ts > $latestTs || ($ts === $latestTs && (int) $id > (int) ($latestId ?? 0)))) {
            $latestTs = $ts;
            $latestId = $id;
            $latestRow = $r;
        }
    }
    echo json_encode([
        'unread' => $unread,
        'latest_id' => $latestId,
        'latest_title' => $latestRow ? (string) ($latestRow['title'] ?? '') : null,
        'latest_link' => $latestRow ? notification_link($latestRow) : null,
    ]);
} catch (Throwable $e) {
    http_response_code(503);
    echo json_encode(['unread' => 0, 'latest_id' => null, 'error' => 'Notification count temporarily unavailable']);
}
