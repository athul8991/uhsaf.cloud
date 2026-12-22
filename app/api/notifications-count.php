<?php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
header('Content-Type: application/json');
if (!current_user()) { echo json_encode(['unread' => 0]); exit; }
try {
    $filter = is_employee() && my_employee_record_id() ? ['_employeeRecordId' => my_employee_record_id()] : [];
    $rows = noco()->list('notifications', $filter, 200, '-createdAt');
    $unread = 0;
    foreach ($rows as $r) if (empty($r['is_read'])) $unread++;
    echo json_encode(['unread' => $unread]);
} catch (Throwable $e) {
    echo json_encode(['unread' => 0, 'error' => $e->getMessage()]);
}
