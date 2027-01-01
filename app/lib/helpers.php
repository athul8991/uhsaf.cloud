<?php
/** Shared helpers for the UHSAF PHP portal (standalone MySQL). */

function cfg(): array
{
    static $cfg = null;
    if ($cfg === null) $cfg = require __DIR__ . '/../config.php';
    return $cfg;
}

/** Compatibility alias: pages call noco()->list/get/create/update/destroy(). */
function noco(): Store
{
    return store();
}

function h($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function asset(string $path): string
{
    return base_url('public/assets/' . ltrim($path, '/'));
}

function base_url(string $path = ''): string
{
    $b = rtrim(cfg()['base_url'], '/');
    $p = '/' . ltrim($path, '/');
    return $b . ($path === '' ? '/' : $p);
}

/** Clean route helper: page_url('dashboard') => /dashboard */
function page_url(string $page, array $query = []): string
{
    $page = trim($page, '/');
    $page = preg_replace('/\.php$/i', '', $page) ?? $page;
    $url = base_url($page === '' ? '/' : $page);
    if ($query) $url .= '?' . http_build_query($query);
    return $url;
}

function redirect(string $path): void
{
    if (str_starts_with($path, 'http') || str_starts_with($path, '/')) {
        header('Location: ' . $path);
        exit;
    }
    // Allow legacy "app/login.php" style calls.
    $path = preg_replace('#^app/#', '', trim($path)) ?? trim($path);
    header('Location: ' . page_url($path));
    exit;
}

function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }
function post(string $key, $default = '') { return $_POST[$key] ?? $default; }
function get_param(string $key, $default = '') { return $_GET[$key] ?? $default; }

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . h(csrf_token()) . '">'; }
function verify_csrf(): void
{
    $token = (string) post('_csrf', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals(csrf_token(), $token)) { http_response_code(403); exit('Invalid session token. Please refresh and try again.'); }
}

/** Unique, sorted suggestion values drawn from real table rows. */
function search_suggestions(array $rows, array $keys, int $limit = 400): array
{
    $values = [];
    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        foreach ($keys as $key) {
            $value = trim((string) ($row[$key] ?? ''));
            if ($value !== '' && !isset($values[strtolower($value)])) {
                $values[strtolower($value)] = $value;
            }
        }
    }
    $out = array_values($values);
    sort($out, SORT_NATURAL | SORT_FLAG_CASE);
    return array_slice($out, 0, $limit);
}

/** Render a <datalist> so search boxes suggest values from the underlying table. */
function suggestions_datalist(array $rows, array $keys, string $id = 'search-suggestions'): void
{
    echo '<datalist id="' . h($id) . '">';
    foreach (search_suggestions($rows, $keys) as $value) {
        echo '<option value="' . h($value) . '"></option>';
    }
    echo '</datalist>';
}

function flash(string $key, ?string $msg = null)
{
    if ($msg === null) { $m = $_SESSION['flash'][$key] ?? null; unset($_SESSION['flash'][$key]); return $m; }
    $_SESSION['flash'][$key] = $msg; return null;
}

function current_user(): ?array { return $_SESSION['user'] ?? null; }
function role(): string { return (string) (current_user()['role'] ?? 'guest'); }
function is_employee(): bool { return role() === 'employee'; }
function is_admin(): bool { return in_array(role(), ['admin', 'super_admin'], true); }
function is_super(): bool { return role() === 'super_admin'; }

function require_login(): void
{
    if (!current_user()) { flash('error', 'Please sign in to continue.'); redirect('login'); }
    if (!empty($GLOBALS['session_validation_failed'])) {
        http_response_code(503);
        header('Cache-Control: no-store');
        exit('Unable to verify your account temporarily. Please try again later.');
    }
}
function require_admin(): void { require_login(); if (!is_admin()) { flash('error', 'Admin access required.'); redirect('dashboard'); } }
function require_super(): void { require_login(); if (!is_super()) { flash('error', 'Super admin access required.'); redirect('dashboard'); } }

function my_employee_record_id() { return current_user()['employee_record_id'] ?? null; }
function my_employee_code(): string { return (string) (current_user()['employee_id'] ?? ''); }
function my_name(): string { return (string) (current_user()['name'] ?? ''); }

function fmt_date($v, string $format = 'd M Y'): string
{
    if (!$v) return '—';
    $s = substr((string) $v, 0, 10);
    $t = strtotime($s);
    return $t ? date($format, $t) : (string) $v;
}
function fmt_time($v): string
{
    if (!$v) return '—';
    $s = (string) $v;
    if (preg_match('/(\d{2}:\d{2})/', $s, $m)) return $m[1];
    return substr($s, 0, 16);
}

function badge(string $status): string
{
    $s = strtolower(trim((string) $status));
    $class = match (true) {
        str_contains($s, 'approve'), str_contains($s, 'active'), str_contains($s, 'complete'),
        str_contains($s, 'done'), str_contains($s, 'checked'), str_contains($s, 'read') => 'ok',
        str_contains($s, 'pending'), str_contains($s, 'progress'), str_contains($s, 'open'),
        str_contains($s, 'unread'), str_contains($s, 'high') => 'warn',
        str_contains($s, 'reject'), str_contains($s, 'cancel'), str_contains($s, 'inactive'),
        str_contains($s, 'absent'), str_contains($s, 'low') => 'bad',
        default => 'muted',
    };
    return '<span class="badge ' . $class . '">' . h($status ?: '—') . '</span>';
}

function safe_list(string $resource, array $filter = []): array
{
    try { return store()->list($resource, $filter); }
    catch (Throwable $e) { $GLOBALS['page_error'] = $e->getMessage(); return []; }
}

function e($v): string { return h($v); }

/** UTF-8-safe helpers that work even when PHP's mbstring extension is disabled. */
function u_substr(string $s, int $start, ?int $length = null): string
{
    if (function_exists('mb_substr')) return mb_substr($s, $start, $length, 'UTF-8');
    if ($length === null) return substr($s, $start);
    return substr($s, $start, $length);
}

function u_strimwidth(string $s, int $start, int $width, string $marker = '…'): string
{
    if (function_exists('mb_strimwidth')) return mb_strimwidth($s, $start, $width, $marker, 'UTF-8');
    if (strlen($s) <= $width) return $s;
    return substr($s, $start, max(0, $width - strlen($marker))) . $marker;
}

/** Server-side employee ownership scope. Missing linkage means no records. */
function employee_owned_rows(string $resource): array
{
    $recordId = (string) (my_employee_record_id() ?? '');
    $code = (string) my_employee_code();
    if ($recordId === '' && $code === '') return [];
    $filters = [];
    if ($recordId !== '') $filters[] = ['employee_record_id' => $recordId];
    if ($code !== '' && $resource !== 'notifications') $filters[] = ['employee_id' => $code];
    $result = [];
    foreach ($filters as $filter) {
        foreach (safe_list($resource, $filter) as $row) {
            // Defense in depth: never expose rows if a data-layer filter is unsupported or ignored.
            $column = array_key_first($filter);
            if ((string) ($row[$column] ?? '') !== (string) $filter[$column]) continue;
            $result[(string) ($row['id'] ?? count($result))] = $row;
        }
    }
    return array_values($result);
}

/** Resolve an employee's numeric record id from a record id or employee code. */
function notification_employee_record_id($employeeRecordId, $employeeCode = null): ?string
{
    $recId = trim((string) ($employeeRecordId ?? ''));
    if ($recId !== '') return $recId;
    $code = trim((string) ($employeeCode ?? ''));
    if ($code === '') return null;
    try {
        foreach (store()->list('employees') as $e) {
            if ((string) ($e['id'] ?? '') === $code || strcasecmp((string) ($e['employee_id'] ?? ''), $code) === 0) {
                return (string) $e['id'];
            }
        }
    } catch (Throwable) {}
    return null;
}

/** Resolve a safe internal portal page for a notification (fallback for older rows). */
function notification_link(array $n): string
{
    $allowed = [
        'dashboard', 'tasks', 'leaves', 'attendance', 'visits', 'schools',
        'events', 'our-events', 'employees', 'departments', 'registrations', 'notifications', 'grievances',
    ];
    $link = trim((string) ($n['link'] ?? ''));
    if ($link !== '' && !str_starts_with($link, '//')) {
        $slug = trim((string) (parse_url($link, PHP_URL_PATH) ?? $link), '/');
        $slug = preg_replace('/\.php$/i', '', $slug) ?? $slug;
        if (in_array($slug, $allowed, true)) return page_url($slug);
    }
    $text = strtolower((string) ($n['title'] ?? '') . ' ' . (string) ($n['body'] ?? ''));
    if (str_contains($text, 'leave')) return page_url('leaves');
    if (str_contains($text, 'visit')) return page_url('visits');
    if (str_contains($text, 'check-in') || str_contains($text, 'check out') || str_contains($text, 'checkout') || str_contains($text, 'attendance')) return page_url('attendance');
    if (str_contains($text, 'task')) return page_url('tasks');
    if (str_contains($text, 'grievance')) return page_url('grievances');
    return page_url('notifications');
}

/** Create an in-app notification row (used by tasks/leaves/attendance). */
function notify_employee_row($employeeRecordId, string $title, string $body, $employeeCode = null, ?string $link = null): bool
{
    $recId = notification_employee_record_id($employeeRecordId, $employeeCode);
    $title = trim($title);
    $body = trim($body);
    $link = $link !== null ? trim($link) : null;
    if ($recId === null || $title === '' || $body === '') return false;
    try {
        noco()->create('notifications', [
            'employee_record_id' => $recId,
            'title'              => $title,
            'body'               => $body,
            'link'               => $link,
            'is_read'            => false,
            'created_at'         => gmdate('Y-m-d H:i:s'),
        ]);
        return true;
    } catch (Throwable $e) {
        error_log('notify_employee_row failed: ' . $e->getMessage());
        return false;
    }
}

/** Build attributes for a button that opens a modal client-side (no query params). */
function modal_open_attrs(string $modalId, array $fill = [], array $opts = []): string
{
    $attrs = ['type="button"', 'data-open-modal="' . h($modalId) . '"'];
    if ($fill) {
        $attrs[] = 'data-fill="' . h(json_encode($fill, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)) . '"';
    }
    foreach (['mode', 'mode-only', 'action-value', 'title', 'submit-label', 'focus'] as $key) {
        if (isset($opts[$key])) $attrs[] = 'data-' . $key . '="' . h((string) $opts[$key]) . '"';
    }
    if (!empty($opts['reset'])) $attrs[] = 'data-reset="1"';
    return implode(' ', $attrs);
}

/** Notify admins (single notification row visible to admin dashboard; employees won't match it). */
function notify_admins(string $title, string $body, ?string $link = null): void
{
    $title = trim($title);
    $body = trim($body);
    $link = $link !== null ? trim($link) : null;
    if ($title === '' || $body === '') return;
    try {
        noco()->create('notifications', [
            'employee_record_id' => null,
            'title'              => $title,
            'body'               => $body,
            'link'               => $link,
            'is_read'            => false,
            'created_at'         => gmdate('c'),
        ]);
    } catch (Throwable $e) {
        error_log('notify_admins failed: ' . $e->getMessage());
    }
}

/** Normalize a stored upload path (/uploads/...) for safe use in links/src. */
function public_file_url($path): string
{
    $p = trim((string) ($path ?? ''));
    if ($p === '') return '';
    return preg_match('#^(?:https?:|data:|/)#i', $p) ? $p : '/' . $p;
}

/** Delete a local uploaded file under public/uploads (safe no-op for empty/remote/missing paths). */
function delete_public_upload($path): void
{
    $url = public_file_url($path);
    if ($url === '' || !str_starts_with($url, '/uploads/')) return;
    $rel = ltrim($url, '/'); // uploads/...
    $base = realpath(__DIR__ . '/../../public/uploads');
    $full = realpath(__DIR__ . '/../../public/' . $rel);
    if ($base === false || $full === false) return;
    $base = rtrim(str_replace('\\', '/', $base), '/') . '/';
    $fullNorm = str_replace('\\', '/', $full);
    if (!str_starts_with($fullNorm, $base) || !is_file($full)) return;
    @unlink($full);
}

/** Detect MIME from file magic bytes (fallback when finfo/mime_content_type are unavailable). */
function detect_file_mime(string $tmp): string
{
    $fh = @fopen($tmp, 'rb');
    if (!$fh) return '';
    $head = (string) fread($fh, 16);
    fclose($fh);
    if (str_starts_with($head, '%PDF-')) return 'application/pdf';
    if (str_starts_with($head, "\xFF\xD8\xFF")) return 'image/jpeg';
    if (str_starts_with($head, "\x89PNG\r\n\x1A\n")) return 'image/png';
    if (strlen($head) >= 12 && str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP') return 'image/webp';
    if (str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a')) return 'image/gif';
    return '';
}

/** Save an uploaded document (PDF/image) under public/uploads and return its public path. */
function save_uploaded_document(string $field, array $allowedMimes = ['application/pdf'], int $maxBytes = 10 * 1024 * 1024, ?string $namePrefix = null): ?string
{
    if (empty($_FILES[$field]) || !is_array($_FILES[$field])) return null;
    $file = $_FILES[$field];
    $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) return null;
    if ($err !== UPLOAD_ERR_OK) throw new RuntimeException('Unable to upload ' . $field . '.');
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) throw new RuntimeException('Invalid upload for ' . $field . '.');
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) throw new RuntimeException('File too large for ' . $field . ' (max ' . (int) ($maxBytes / 1048576) . ' MB).');

    $mime = '';
    if (function_exists('finfo_open')) {
        $f = finfo_open(FILEINFO_MIME_TYPE);
        if ($f) { $mime = (string) finfo_file($f, $tmp); finfo_close($f); }
    }
    if ($mime === '' && function_exists('mime_content_type')) $mime = (string) mime_content_type($tmp);
    if ($mime === '') $mime = detect_file_mime($tmp);
    if (!in_array($mime, $allowedMimes, true)) {
        throw new RuntimeException('Invalid file type for ' . $field . '.');
    }
    $ext = match ($mime) {
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        default => 'bin',
    };

    $dir = realpath(__DIR__ . '/../../public') ?: (__DIR__ . '/../../public');
    $dir .= '/uploads/documents';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $base = trim((string) ($namePrefix ?? $field));
    $base = preg_replace('/[^A-Za-z0-9_-]+/', '_', $base) ?: $field;
    $base = trim($base, '_');
    if ($base === '') $base = $field;
    $name = strtolower($base) . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($tmp, $dir . '/' . $name)) throw new RuntimeException('Failed to save ' . $field . '.');
    return '/uploads/documents/' . $name;
}

/** Normalize employee certificate storage to a list of ['title'=>..., 'file'=>...]. */
function employee_certificate_items($raw): array
{
    $value = $raw;
    if (is_string($value)) {
        $trimmed = trim($value);
        if ($trimmed === '') return [];
        $decoded = json_decode($trimmed, true);
        $value = is_array($decoded) ? $decoded : $trimmed;
    }
    $items = [];
    if (is_string($value)) {
        $path = public_file_url($value);
        if ($path !== '') $items[] = ['title' => 'Certificate', 'file' => $path];
        return $items;
    }
    if (!is_array($value)) return [];
    $isAssoc = array_keys($value) !== range(0, count($value) - 1);
    if ($isAssoc && isset($value['file'])) $value = [$value];
    foreach ($value as $item) {
        $title = '';
        $file = '';
        if (is_string($item)) {
            $file = public_file_url($item);
            $title = 'Certificate' . (count($items) + 1 > 1 ? ' ' . (count($items) + 1) : '');
        } elseif (is_array($item)) {
            $file = public_file_url($item['file'] ?? ($item['path'] ?? ($item['url'] ?? '')));
            $title = trim((string) ($item['title'] ?? ($item['name'] ?? ($item['label'] ?? ''))));
        }
        if ($file === '') continue;
        if ($title === '') $title = 'Certificate';
        $items[] = ['title' => $title, 'file' => $file];
    }
    return $items;
}

function employee_certificate_paths($raw): array
{
    $paths = [];
    foreach (employee_certificate_items($raw) as $item) {
        $p = (string) ($item['file'] ?? '');
        if ($p !== '') $paths[] = $p;
    }
    return $paths;
}

/** Save titled certificate uploads (certificate_titles[] + certificate_files[]). */
function save_employee_certificate_uploads(array $existingItems = []): array
{
    $titles = $_POST['certificate_titles'] ?? [];
    if (!is_array($titles)) $titles = [$titles];
    $files = $_FILES['certificate_files'] ?? null;
    if (!$files || !is_array($files) || !isset($files['name'])) return $existingItems;

    $names = is_array($files['name']) ? $files['name'] : [$files['name']];
    $count = max(count($titles), count($names));
    $items = array_values($existingItems);
    $defaultNum = count($items) + 1;

    for ($i = 0; $i < $count; $i++) {
        $title = trim((string) ($titles[$i] ?? ''));
        $name = $names[$i] ?? '';
        $err = is_array($files['error'] ?? null) ? (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) : (int) ($files['error'] ?? UPLOAD_ERR_NO_FILE);
        $hasFile = $err !== UPLOAD_ERR_NO_FILE && trim((string) $name) !== '';
        if (!$hasFile) {
            // If a title was entered but no file chosen, ignore silently (optional upload row).
            continue;
        }
        if ($title === '') $title = 'Certificate ' . $defaultNum;
        $singleField = '__cert_' . $i;
        $_FILES[$singleField] = [
            'name' => $name,
            'type' => is_array($files['type'] ?? null) ? ($files['type'][$i] ?? '') : ($files['type'] ?? ''),
            'tmp_name' => is_array($files['tmp_name'] ?? null) ? ($files['tmp_name'][$i] ?? '') : ($files['tmp_name'] ?? ''),
            'error' => $err,
            'size' => is_array($files['size'] ?? null) ? ($files['size'][$i] ?? 0) : ($files['size'] ?? 0),
        ];
        $path = save_uploaded_document($singleField, ['application/pdf'], 10 * 1024 * 1024, $title);
        unset($_FILES[$singleField]);
        if ($path !== null) {
            $items[] = ['title' => $title, 'file' => $path];
            $defaultNum++;
        }
    }
    return $items;
}

/** Normalize a browser/JSON event item selection into unique positive integer IDs. */
function parse_registration_item_selection($raw): array
{
    if ($raw === null || $raw === '') return [];
    if (!is_array($raw)) $raw = [$raw];
    $ids = [];
    foreach ($raw as $v) {
        if (is_int($v)) {
            $iv = $v;
        } elseif (is_string($v) && preg_match('/^\d+$/', trim($v))) {
            $iv = (int) trim($v);
        } else {
            continue;
        }
        if ($iv > 0 && !in_array($iv, $ids, true)) $ids[] = $iv;
    }
    return array_values($ids);
}

/**
 * Decode registrations.event_items JSON to int IDs.
 * Returns null when the column is NULL/empty (legacy row: fall back to event_item text);
 * returns [] when explicitly saved as an empty selection.
 */
function registration_event_item_ids(array $row): ?array
{
    $raw = $row['event_items'] ?? null;
    if ($raw === null) return null;
    if (is_string($raw)) {
        $raw = trim($raw);
        if ($raw === '') return null;
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) return null;
        return parse_registration_item_selection($decoded);
    }
    if (is_array($raw)) return parse_registration_item_selection($raw);
    return null;
}

/**
 * Resolve selected event item names for display using a preloaded id => item map (no queries in loops).
 * Skips deleted item IDs safely and falls back to legacy event_item text when event_items is NULL.
 */
function registration_item_names(array $row, array $itemsById): array
{
    $ids = registration_event_item_ids($row);
    if ($ids !== null) {
        $names = [];
        foreach ($ids as $id) {
            $item = $itemsById[(string) $id] ?? null;
            if (!$item) continue; // item deleted from our_events
            $name = trim((string) ($item['event_name'] ?? ''));
            if ($name !== '' && !in_array($name, $names, true)) $names[] = $name;
        }
        return $names;
    }
    $legacy = trim((string) ($row['event_item'] ?? ''));
    return $legacy !== '' ? [$legacy] : [];
}

/** Item IDs that should be pre-checked in the Edit form (supports legacy single event_item rows). */
function registration_checked_item_ids(array $row, array $allItems): array
{
    $ids = registration_event_item_ids($row);
    if ($ids !== null) return $ids;
    $legacy = strtolower(trim((string) ($row['event_item'] ?? '')));
    if ($legacy === '') return [];
    $matched = [];
    foreach ($allItems as $item) {
        if (strtolower(trim((string) ($item['event_name'] ?? ''))) === $legacy) {
            $iid = (int) ($item['id'] ?? 0);
            if ($iid > 0 && !in_array($iid, $matched, true)) $matched[] = $iid;
        }
    }
    return $matched;
}

/**
 * Validate submitted event item IDs server-side: each must exist in our_events, belong to
 * the selected main event (our_events.event_id = events.id), and be Active.
 * Returns [int[] $validIds, string[] $itemNames] preserving submitted order.
 */
function validate_registration_event_items(array $ids, string $eventId, array $activeItems): array
{
    $ids = parse_registration_item_selection($ids);
    if (!$ids) return [[], []];
    $byId = [];
    foreach ($activeItems as $item) {
        $key = (string) ($item['id'] ?? '');
        if ($key !== '') $byId[$key] = $item;
    }
    $validIds = [];
    $names = [];
    foreach ($ids as $id) {
        $item = $byId[(string) $id] ?? null;
        if (!$item) {
            throw new RuntimeException('One or more selected event items are invalid or no longer available.');
        }
        if ((int) ($item['event_id'] ?? 0) !== (int) $eventId) {
            throw new RuntimeException('Selected event items must belong to the selected event.');
        }
        if (strtolower(trim((string) ($item['status'] ?? 'Active'))) !== 'active') {
            throw new RuntimeException('Only active event items can be selected.');
        }
        $validIds[] = $id;
        $names[] = trim((string) ($item['event_name'] ?? ''));
    }
    return [$validIds, $names];
}

/** Decode events.event_items JSON (array of our_events.id values) into positive unique ints. */
function decode_event_item_ids($raw): array
{
    if ($raw === null || $raw === '') return [];
    if (is_string($raw)) {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) return [];
        return parse_registration_item_selection($decoded);
    }
    return parse_registration_item_selection($raw);
}

/**
 * Validate event item IDs chosen in the Add/Edit Event dropdown.
 * IDs must exist in our_events and either be Active or already linked to / saved on the event being edited.
 */
function validate_event_dropdown_item_ids(array $ids, array $allItems, string $currentEventId = '', array $alreadySelectedIds = []): array
{
    $ids = parse_registration_item_selection($ids);
    if (!$ids) return [[], []];
    $byId = [];
    foreach ($allItems as $item) {
        $key = (string) ($item['id'] ?? '');
        if ($key !== '') $byId[$key] = $item;
    }
    $alreadyMap = array_fill_keys(array_map('intval', $alreadySelectedIds), true);
    $validIds = [];
    $names = [];
    foreach ($ids as $id) {
        $item = $byId[(string) $id] ?? null;
        if (!$item) {
            throw new RuntimeException('One or more selected event items are invalid or no longer available.');
        }
        $isActive = strtolower(trim((string) ($item['status'] ?? 'Active'))) === 'active';
        $alreadyLinked = $currentEventId !== '' && (string) ($item['event_id'] ?? '') === $currentEventId;
        $wasSelected = isset($alreadyMap[(int) $id]);
        if (!$isActive && !$alreadyLinked && !$wasSelected) {
            throw new RuntimeException('Only active event items can be selected.');
        }
        $validIds[] = $id;
        $names[] = trim((string) ($item['event_name'] ?? ''));
    }
    return [$validIds, $names];
}

/** Item IDs selected in an event row (explicit JSON if set, otherwise items linked via our_events.event_id). */
function event_row_selected_item_ids(array $eventRow, array $allItems): array
{
    $raw = $eventRow['event_items'] ?? null;
    if ($raw !== null && trim((string) $raw) !== '') {
        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
        if (is_array($decoded)) return decode_event_item_ids($raw);
    }
    $eventId = (string) ($eventRow['id'] ?? '');
    if ($eventId === '') return [];
    $ids = [];
    foreach ($allItems as $item) {
        if ((string) ($item['event_id'] ?? '') === $eventId) {
            $iid = (int) ($item['id'] ?? 0);
            if ($iid > 0 && !in_array($iid, $ids, true)) $ids[] = $iid;
        }
    }
    sort($ids, SORT_NUMERIC);
    return $ids;
}

/** Resolve display names for an event's items without running queries per row. */
function event_row_item_names(array $eventRow, array $itemsById, array $allItems): array
{
    $ids = event_row_selected_item_ids($eventRow, $allItems);
    $names = [];
    foreach ($ids as $id) {
        $item = $itemsById[(string) $id] ?? null;
        if (!$item) continue;
        $name = trim((string) ($item['event_name'] ?? ''));
        if ($name !== '' && !in_array($name, $names, true)) $names[] = $name;
    }
    return $names;
}

/**
 * Sync our_events.event_id after an event is saved with a set of selected item IDs.
 * Selected items are linked to $eventId; items previously linked to $eventId that are
 * no longer selected are unlinked (NULL). Items belonging to other events are only
 * touched if explicitly selected here. Returns other event IDs affected by moved items.
 */
function sync_our_events_for_event(int $eventId, array $itemIds, ?array $allItems = null): array
{
    if ($eventId <= 0) return [];
    $allItems = $allItems ?? store()->list('our_events');
    $wanted = array_fill_keys(array_map('intval', $itemIds), true);
    $otherAffected = [];
    foreach ($allItems as $item) {
        $iid = (int) ($item['id'] ?? 0);
        if ($iid <= 0) continue;
        $cur = ($item['event_id'] === null || $item['event_id'] === '') ? null : (int) $item['event_id'];
        if (isset($wanted[$iid]) && $cur !== $eventId) {
            store()->update('our_events', (string) $iid, ['event_id' => $eventId]);
            if ($cur !== null && $cur !== $eventId) $otherAffected[$cur] = $cur;
        } elseif (!isset($wanted[$iid]) && $cur === $eventId) {
            store()->update('our_events', (string) $iid, ['event_id' => null]);
        }
    }
    return array_values($otherAffected);
}

/**
 * Rebuild events.event_items JSON from current our_events.event_id links
 * (used when items are added/edited/deleted directly on Our Events page).
 * Non-fatal if the events.event_items column has not been migrated yet.
 */
function sync_event_items_json_for_events(array $eventIds, ?array $allItems = null): void
{
    $unique = [];
    foreach ($eventIds as $eid) {
        $eid = (int) $eid;
        if ($eid > 0 && !isset($unique[$eid])) $unique[$eid] = true;
    }
    if (!$unique) return;
    try {
        $allItems = $allItems ?? store()->list('our_events');
        foreach (array_keys($unique) as $eid) {
            $event = store()->get('events', (string) $eid);
            if (!$event) continue;
            $existingRaw = $event['event_items'] ?? null;
            $existingIds = ($existingRaw !== null && trim((string) $existingRaw) !== '')
                ? decode_event_item_ids($existingRaw)
                : [];
            $linkedItems = [];
            foreach ($allItems as $item) {
                if ($item['event_id'] !== null && $item['event_id'] !== '' && (int) $item['event_id'] === $eid) {
                    $iid = (int) ($item['id'] ?? 0);
                    if ($iid > 0) $linkedItems[$iid] = $item;
                }
            }
            $ids = [];
            // Keep explicit selections that are still linked, then append newly linked Active items.
            foreach ($existingIds as $iid) {
                if (isset($linkedItems[$iid]) && !in_array($iid, $ids, true)) $ids[] = $iid;
            }
            foreach ($linkedItems as $iid => $item) {
                $isActive = strtolower(trim((string) ($item['status'] ?? 'Active'))) === 'active';
                if ($isActive && !in_array($iid, $ids, true)) $ids[] = $iid;
            }
            $json = json_encode(array_values($ids));
            if ((string) ($event['event_items'] ?? '') !== $json) {
                store()->update('events', (string) $eid, ['event_items' => $json]);
            }
        }
    } catch (Throwable $e) {
        error_log('sync_event_items_json_for_events failed: ' . $e->getMessage());
    }
}

/**
 * School coordinator lookup keyed by lowercase school name, built from schools master + visits.
 * The master record takes precedence; visits supply a fallback for schools without a master row.
 */
function school_coordinator_map(): array
{
    $map = [];
    try {
        foreach (store()->list('visits') as $v) {
            $key = strtolower(trim((string) ($v['school_name'] ?? '')));
            if ($key === '') continue;
            $map[$key] = [
                'name' => trim((string) ($v['coordinator_name'] ?? '')),
                'number' => trim((string) ($v['coordinator_number'] ?? '')),
            ];
        }
        foreach (store()->list('schools') as $s) {
            $key = strtolower(trim((string) ($s['school_name'] ?? '')));
            if ($key === '') continue;
            $prev = $map[$key] ?? ['name' => '', 'number' => ''];
            $mName = trim((string) ($s['coordinator_name'] ?? ''));
            $mNumber = trim((string) ($s['coordinator_number'] ?? ''));
            $map[$key] = [
                'name' => $mName !== '' ? $mName : $prev['name'],
                'number' => $mNumber !== '' ? $mNumber : $prev['number'],
            ];
        }
    } catch (Throwable $e) {
        error_log('school_coordinator_map failed: ' . $e->getMessage());
    }
    return $map;
}

/**
 * Propagate optional coordinator fields saved on an Event to the host school's
 * master record and visit rows so field_app (/api/visits) shows the updated values.
 * Blank fields are never propagated, so optional values do not erase existing data.
 */
function sync_event_coordinator_to_school_visits(string $schoolName, string $coordinatorName, string $coordinatorNumber): void
{
    $key = strtolower(trim($schoolName));
    $patch = [];
    if ($coordinatorName !== '') $patch['coordinator_name'] = $coordinatorName;
    if ($coordinatorNumber !== '') $patch['coordinator_number'] = $coordinatorNumber;
    if ($key === '' || !$patch) return;

    try {
        foreach (['schools', 'visits'] as $resource) {
            foreach (store()->list($resource) as $row) {
                if (strtolower(trim((string) ($row['school_name'] ?? ''))) !== $key) continue;
                $update = [];
                foreach ($patch as $col => $value) {
                    if (trim((string) ($row[$col] ?? '')) !== $value) $update[$col] = $value;
                }
                if ($update) store()->update($resource, (string) $row['id'], $update);
            }
        }
    } catch (Throwable $e) {
        error_log('sync_event_coordinator_to_school_visits failed: ' . $e->getMessage());
    }
}
