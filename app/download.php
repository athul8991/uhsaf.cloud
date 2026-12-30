<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_login();

$path = trim((string) get_param('file', ''));
$download = (string) get_param('download', '') === '1';
if ($path === '' || !preg_match('#^/uploads/[A-Za-z0-9._/-]+$#', $path) || str_contains($path, '..')) {
    http_response_code(400);
    exit('Invalid file.');
}

$rel = ltrim($path, '/'); // uploads/...
$base = realpath(__DIR__ . '/../public/uploads');
$full = realpath(__DIR__ . '/../public/' . $rel);
if ($base === false || $full === false || strpos($full, $base) !== 0 || !is_file($full)) {
    http_response_code(404);
    exit('File not found.');
}

// Employees may access only their own linked employee documents/images.
if (!is_admin()) {
    $emp = my_employee_record_id() ? store()->get('employees', my_employee_record_id()) : null;
    $allowed = [];
    if ($emp) {
        foreach (['profile_image', 'aadhaar_file', 'pan_file'] as $k) {
            $u = public_file_url($emp[$k] ?? '');
            if ($u !== '') $allowed[$u] = true;
        }
        foreach (employee_certificate_paths($emp['certificate_file'] ?? null) as $u) {
            $allowed[$u] = true;
        }
    }
    if (!isset($allowed[$path])) {
        http_response_code(403);
        exit('Not authorized.');
    }
}

$mime = 'application/octet-stream';
if (function_exists('finfo_open')) {
    $f = finfo_open(FILEINFO_MIME_TYPE);
    if ($f) { $mime = (string) finfo_file($f, $full); finfo_close($f); }
}
$name = basename($full);
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($full));
header('X-Content-Type-Options: nosniff');
$disp = $download ? 'attachment' : 'inline';
header('Content-Disposition: ' . $disp . '; filename="' . str_replace('"', '', $name) . '"');
readfile($full);
exit;
