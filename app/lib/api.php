<?php
/** JSON REST API helpers for the UHSAF mobile app (/api/*). */
declare(strict_types=1);

function api_json(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_error(string $message, int $status = 400, string $code = 'BAD_REQUEST'): void
{
    api_json(['error' => ['code' => $code, 'message' => $message]], $status);
}

function api_method(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

function api_body(): array
{
    static $body = null;
    if ($body !== null) return $body;
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw ?: '[]', true);
    $body = is_array($decoded) ? $decoded : [];
    return $body;
}

function api_field(string $key, $default = '')
{
    $body = api_body();
    if (array_key_exists($key, $body)) return $body[$key];
    if (array_key_exists($key, $_POST)) return $_POST[$key];
    if (array_key_exists($key, $_GET)) return $_GET[$key];
    return $default;
}

function api_int(mixed $value, int $fallback = 0): int
{
    return is_numeric($value) ? (int) $value : $fallback;
}

function api_str(mixed $value): string
{
    return is_scalar($value) ? trim((string) $value) : '';
}

function api_bearer_token(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+(.+)$/i', trim($header), $m)) return null;
    return trim($m[1]);
}

/** Cached list of real column names (makes the API tolerant of older DB schemas). */
function api_columns(string $table): array
{
    static $cache = [];
    if (!isset($cache[$table])) {
        try {
            $cache[$table] = array_map(
                fn($r) => (string) $r['Field'],
                db()->query("SHOW COLUMNS FROM `$table`")->fetchAll()
            );
        } catch (Throwable) {
            $cache[$table] = [];
        }
    }
    return $cache[$table];
}

function api_has_column(string $table, string $column): bool
{
    return in_array($column, api_columns($table), true);
}

function api_pick_columns(string $table, array $data): array
{
    $cols = array_flip(api_columns($table));
    $out = [];
    foreach ($data as $k => $v) {
        if (isset($cols[$k])) $out[$k] = $v;
    }
    return $out;
}

function api_user(): ?array
{
    return $GLOBALS['api_user'] ?? null;
}

function api_employee(): ?array
{
    return $GLOBALS['api_employee'] ?? null;
}

function api_require_user(): array
{
    if (!empty($GLOBALS['api_inactive'])) {
        api_error('Your account is inactive. You have been logged out.', 401, 'ACCOUNT_INACTIVE');
    }
    return api_user() ?? api_error('Invalid or expired token. Please sign in again.', 401, 'UNAUTHORIZED');
}

function api_require_employee(): array
{
    api_require_user();
    $emp = api_employee();
    if (!$emp) api_error('No employee profile is linked to this account.', 403, 'NO_EMPLOYEE_PROFILE');
    return $emp;
}

function api_issue_token(string $userId, string $table): string
{
    $token = bin2hex(random_bytes(32));
    store()->create('api_tokens', [
        'user_id'    => (int) $userId,
        'account_table' => $table,
        'token_hash' => hash('sha256', $token),
    ]);
    return $token;
}

function api_revoke_token(): void
{
    $id = $GLOBALS['api_token_id'] ?? null;
    if ($id !== null) {
        store()->update('api_tokens', $id, ['revoked_at' => date('Y-m-d H:i:s')]);
    }
}

/** Resolve linked employee record for a users row. */
function api_linked_employee(array $row): ?array
{
    if (!empty($row['employee_id'])) {
        $emp = store()->get('employees', $row['employee_id']);
        if ($emp) return $emp;
    }
    if (!empty($row['email'])) {
        foreach (store()->list('employees') as $e) {
            if (strcasecmp((string) ($e['email'] ?? ''), (string) $row['email']) === 0) return $e;
        }
    }
    return null;
}

/** Authenticate the Bearer token on every protected API request. */
function api_authenticate_header(): void
{
    $token = api_bearer_token();
    if (!$token) return;

    $hash = hash('sha256', $token);
    $stmt = db()->prepare('SELECT * FROM `api_tokens` WHERE token_hash = ? LIMIT 1');
    $stmt->execute([$hash]);
    $tokenRow = $stmt->fetch();
    if (!$tokenRow) return;

    // A token revoked because of inactivity keeps returning 401 on every request.
    if (($tokenRow['revoked_reason'] ?? '') === 'inactive') {
        $GLOBALS['api_inactive'] = true;
        return;
    }
    if (!empty($tokenRow['revoked_at'])) return;

    $table = (string) $tokenRow['account_table'];
    if (!in_array($table, ['super_admins', 'admins', 'users'], true)) return;
    $user = store()->get($table, $tokenRow['user_id']);
    $deactivate = !$user || strtolower((string) ($user['status'] ?? '')) !== 'active';

    $employee = null;
    if ($user && ($user['role'] ?? '') === 'employee') {
        $employee = api_linked_employee($user);
        // Inactive employee records are always logged out immediately.
        if (!$employee || strtolower((string) ($employee['status'] ?? 'Active')) === 'inactive') {
            $deactivate = true;
        }
    }

    if ($deactivate) {
        store()->update('api_tokens', $tokenRow['id'], [
            'revoked_at' => date('Y-m-d H:i:s'),
            'revoked_reason' => 'inactive',
        ]);
        $GLOBALS['api_inactive'] = true;
        return;
    }

    $GLOBALS['api_user'] = $user;
    $GLOBALS['api_employee'] = $employee;
    $GLOBALS['api_token_id'] = (string) $tokenRow['id'];
    // Throttle last_used_at writes (once per minute per token) to reduce DB write
    // load from frequent polling without affecting authentication behavior.
    $lastUsed = strtotime((string) ($tokenRow['last_used_at'] ?? ''));
    if (!$lastUsed || (time() - $lastUsed) >= 60) {
        store()->update('api_tokens', $tokenRow['id'], ['last_used_at' => date('Y-m-d H:i:s')]);
    }
}

function api_employee_payload(array $emp): array
{
    return [
        'id' => (string) ($emp['id'] ?? ''),
        'employee_id' => (string) ($emp['employee_id'] ?? ''),
        'full_name' => (string) ($emp['full_name'] ?? ''),
        'email' => (string) ($emp['email'] ?? ''),
        'phone' => (string) ($emp['phone'] ?? ''),
        'joining_date' => (string) ($emp['joining_date'] ?? ''),
        'status' => (string) ($emp['status'] ?? 'Active'),
        'department_name' => (string) ($emp['department_name'] ?? ''),
        'designation_name' => (string) ($emp['designation_name'] ?? ''),
        'profile_image' => public_file_url($emp['profile_image'] ?? ''),
        'profile_image_url' => public_file_url($emp['profile_image'] ?? ''),
    ];
}

function api_matches_employee(array $row, array $emp): bool
{
    $id = (string) ($emp['id'] ?? '');
    $code = (string) ($emp['employee_id'] ?? '');
    if ($id !== '' && (string) ($row['employee_record_id'] ?? '') === $id) return true;
    if ($code !== '' && (string) ($row['employee_id'] ?? '') === $code) return true;
    return false;
}

function api_paginate(array $rows, int $page = 1, int $pageSize = 100): array
{
    $page = max(1, $page);
    $pageSize = max(1, min($pageSize, 500));
    $count = count($rows);
    $slice = array_slice($rows, ($page - 1) * $pageSize, $pageSize);
    return [
        'data' => array_values($slice),
        'meta' => [
            'count' => $count,
            'page' => $page,
            'pageSize' => $pageSize,
            'totalPage' => (int) max(1, ceil($count / $pageSize)),
        ],
    ];
}

/** Save a multipart image under public/uploads and return its public path. */
function api_upload_photo(string $field = 'photo', ?string $namePrefix = null): ?string
{
    if (empty($_FILES[$field]) || !is_array($_FILES[$field])) return null;
    $file = $_FILES[$field];
    if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return null;
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) return null;
    if ((int) ($file['size'] ?? 0) > 12 * 1024 * 1024) {
        api_error('Photo is too large (max 12 MB).', 400, 'PHOTO_TOO_LARGE');
    }

    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = (string) finfo_file($finfo, $tmp);
            finfo_close($finfo);
        }
    }
    if ($mime === '') $mime = function_exists('detect_file_mime') ? detect_file_mime($tmp) : '';
    if ($mime === '') $mime = (string) ($file['type'] ?? '');
    $ext = match ($mime) {
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
        default      => null,
    };
    if ($ext === null) api_error('Only JPG, PNG, WEBP or GIF photos are allowed.', 400, 'INVALID_PHOTO');

    $dir = dirname(__DIR__, 2) . '/public/uploads';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $prefix = $namePrefix !== null
        ? strtolower(trim(preg_replace('/[^A-Za-z0-9_-]+/', '_', $namePrefix) ?? '', '_')) . '_'
        : '';
    $name = $prefix . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($tmp, $dir . '/' . $name)) {
        api_error('Could not save uploaded photo.', 500, 'UPLOAD_FAILED');
    }
    return '/uploads/' . $name;
}

/** Normalize a photo path/URL into the shape Flutter expects. */
function api_photo_list(?string $path): array
{
    if (!$path) return [];
    if (!str_starts_with($path, 'http')) {
        $path = '/' . ltrim($path, '/');
    }
    return [['url' => $path, 'preview' => $path]];
}
