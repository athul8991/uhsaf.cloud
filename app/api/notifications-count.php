<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

$empty = ['unread' => 0, 'latest_id' => null, 'latest_title' => null, 'latest_link' => null];
if (!current_user()) { echo json_encode($empty); exit; }

try {
    if (!empty($GLOBALS['session_validation_failed'])) {
        http_response_code(503);
        echo json_encode(['error' => 'Notification count temporarily unavailable']);
        exit;
    }

    $where = '';
    $params = [];
    if (!is_admin()) {
        $recId = (string) (my_employee_record_id() ?? '');
        if ($recId === '') { echo json_encode($empty); exit; }
        $where = 'WHERE employee_record_id = ?';
        $params[] = $recId;
    }
    $andWhere = $where === '' ? 'WHERE' : 'AND';

    // Lightweight indexed aggregates instead of loading the entire notifications table.
    $unreadStmt = db()->prepare("SELECT COUNT(*) FROM notifications $where $andWhere (is_read = 0 OR is_read IS NULL)");
    $unreadStmt->execute($params);
    $unread = (int) $unreadStmt->fetchColumn();

    $latestStmt = db()->prepare("SELECT * FROM notifications $where ORDER BY id DESC LIMIT 1");
    $latestStmt->execute($params);
    $latest = $latestStmt->fetch() ?: null;

    echo json_encode([
        'unread' => $unread,
        'latest_id' => $latest ? (string) $latest['id'] : null,
        'latest_title' => $latest ? (string) ($latest['title'] ?? '') : null,
        'latest_link' => $latest ? notification_link($latest) : null,
    ]);
} catch (Throwable $e) {
    error_log('UHSAF notification count error: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode($empty + ['error' => 'Notification count temporarily unavailable']);
}
