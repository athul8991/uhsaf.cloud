<?php
/** UHSAF mobile app REST API — plain PHP 8 + MySQL, served at /api/*. */
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../lib/api.php';

// CORS (the Flutter app sends no Origin, browsers may).
if (!empty($_SERVER['HTTP_ORIGIN'])) {
    $origin = (string) $_SERVER['HTTP_ORIGIN'];
    $originHost = parse_url($origin, PHP_URL_HOST);
    $requestHost = explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0];
    if ($originHost && strcasecmp($originHost, $requestHost) === 0) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
    }
}
header('Access-Control-Allow-Headers: Authorization, Content-Type, X-CSRF-Token');
header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, DELETE, OPTIONS');
if (api_method() === 'OPTIONS') api_json([], 204);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/api', PHP_URL_PATH) ?: '/api';
$path = trim(substr($path, strlen('/api')), '/');
$parts = $path === '' ? [] : explode('/', $path);
$resource = $parts[0] ?? '';
$method = api_method();

function api_list(string $resource, array $filter = []): array
{
    try {
        return store()->list($resource, $filter, 5000);
    } catch (DatabaseUnavailableException $e) {
        error_log('UHSAF API database unavailable: ' . $e->getMessage());
        api_error('Database temporarily unavailable. Please try again later.', 503, 'DB_UNAVAILABLE');
    } catch (Throwable $e) {
        error_log('UHSAF API list error (' . $resource . '): ' . $e->getMessage());
        api_error('Database temporarily unavailable. Please try again later.', 500, 'DB_ERROR');
    }
}

function api_own_rows(string $resource, array $emp): array
{
    $rows = api_list($resource, ['_employeeMatch' => [
        'id' => (string) ($emp['id'] ?? ''),
        'code' => (string) ($emp['employee_id'] ?? ''),
    ]]);
    // Defense in depth: keep the PHP-side ownership check after SQL filtering.
    return array_values(array_filter($rows, fn($r) => api_matches_employee($r, $emp)));
}

function api_visit_payload(array $v, array $emp, ?array $coordinatorBySchool = null): array
{
    $photo = (string) ($v['photo_url'] ?? '');
    $schoolKey = strtolower(trim((string) ($v['school_name'] ?? '')));
    $schoolCoord = $coordinatorBySchool[$schoolKey] ?? ['name' => '', 'number' => ''];
    $coordName = trim((string) ($v['coordinator_name'] ?? '')) ?: (string) ($schoolCoord['name'] ?? '');
    $coordNumber = trim((string) ($v['coordinator_number'] ?? '')) ?: (string) ($schoolCoord['number'] ?? '');
    return [
        'id' => (string) ($v['id'] ?? ''),
        'visit_date' => (string) ($v['visit_date'] ?? ''),
        'school_name' => (string) ($v['school_name'] ?? ''),
        'school_code' => (string) ($v['school_code'] ?? ''),
        'school_phone' => (string) ($v['school_phone'] ?? ''),
        'area' => (string) ($v['area'] ?? ''),
        'city' => (string) ($v['city'] ?? ''),
        'purpose' => (string) ($v['purpose'] ?? ''),
        'visit_status' => (string) ($v['visit_status'] ?? ''),
        'remarks' => (string) ($v['remarks'] ?? ''),
        'applications_distributed' => $v['applications_distributed'] ?? null,
        'total_strength' => $v['total_strength'] ?? null,
        'coordinator_name' => $coordName,
        'coordinator_number' => $coordNumber,
        'coordinator_designation' => (string) ($v['coordinator_designation'] ?? ''),
        'conductor' => (string) ($v['conductor'] ?? ''),
        'favourite_date_1' => (string) ($v['favourite_date_1'] ?? ''),
        'favourite_date_2' => (string) ($v['favourite_date_2'] ?? ''),
        'favourite_date_3' => (string) ($v['favourite_date_3'] ?? ''),
        'gps_lat' => $v['gps_lat'] ?? null,
        'gps_lng' => $v['gps_lng'] ?? null,
        'gps_accuracy' => $v['gps_accuracy'] ?? null,
        'distance_from_previous_km' => $v['distance_from_previous_km'] ?? null,
        'minutes_since_previous_visit' => $v['minutes_since_previous_visit'] ?? null,
        'photo' => api_photo_list($photo),
        'photo_url' => $photo,
        'marketing_employee' => [
            'id' => (string) ($emp['id'] ?? ''),
            'employee_id' => (string) ($v['employee_id'] ?? $emp['employee_id'] ?? ''),
            'full_name' => (string) ($v['employee_name'] ?? $emp['full_name'] ?? ''),
            'phone' => (string) ($emp['phone'] ?? ''),
        ],
        'createdAt' => (string) ($v['created_at'] ?? $v['visit_date'] ?? ''),
    ];
}

/** Convert a TIME column value into a parseable date+time string for Flutter. */
function api_datetime_from_time($value, string $date): ?string
{
    $s = trim((string) ($value ?? ''));
    if ($s === '') return null;
    if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $s)) {
        return $date . ' ' . (strlen($s) === 5 ? $s . ':00' : $s);
    }
    return $s;
}

function api_attendance_payload(array $a, array $emp): array
{
    $photo = (string) ($a['photo_url'] ?? '');
    $date = substr((string) ($a['date'] ?? date('Y-m-d')), 0, 10);
    return [
        'id' => (string) ($a['id'] ?? ''),
        'date' => $date,
        'check_in_at' => api_datetime_from_time($a['check_in_at'] ?? null, $date),
        'check_out_at' => api_datetime_from_time($a['check_out_at'] ?? null, $date),
        'working_hours' => $a['working_hours'] ?? null,
        'address' => (string) ($a['address'] ?? ''),
        'check_out_address' => (string) ($a['check_out_address'] ?? ''),
        'status' => (string) ($a['status'] ?? ''),
        'gps_lat' => $a['gps_lat'] ?? null,
        'gps_lng' => $a['gps_lng'] ?? null,
        'gps_accuracy' => $a['gps_accuracy'] ?? null,
        'check_in_photo' => $photo ? ['url' => $photo, 'preview' => $photo] : null,
        'photo_url' => $photo,
        'check_out_photo_url' => (string) ($a['check_out_photo_url'] ?? ''),
        'marketing_employee' => [
            'id' => (string) ($emp['id'] ?? ''),
            'employee_id' => (string) ($a['employee_id'] ?? $emp['employee_id'] ?? ''),
            'full_name' => (string) ($a['employee_name'] ?? $emp['full_name'] ?? ''),
            'phone' => (string) ($emp['phone'] ?? ''),
        ],
    ];
}

function api_today_attendance(array $rows): ?array
{
    $today = date('Y-m-d');
    foreach ($rows as $r) {
        if (substr((string) ($r['date'] ?? ''), 0, 10) === $today) return $r;
    }
    return null;
}

try {
    api_authenticate_header();
    // ---------- Public health check ----------
    if ($resource === 'health' && $method === 'GET') {
        api_json(['status' => 'ok', 'service' => 'uhsaf-api', 'time' => date('c')]);
    }

    // ---------- Authentication ----------
    if ($resource === 'auth' && ($parts[1] ?? '') === 'login' && $method === 'POST') {
        $account = api_str(api_field('identifier'));
        if ($account === '') $account = api_str(api_field('email'));
        if ($account === '') $account = api_str(api_field('username'));
        if ($account === '') $account = api_str(api_field('account'));
        $password = (string) api_field('password', '');
        if ($account === '' || $password === '') {
            api_error('Enter your email/username and password.', 400, 'MISSING_CREDENTIALS');
        }
        $row = store()->findUserByAccount($account);
        if (!$row || !password_verify($password, (string) $row['password_hash'])) {
            api_error('Invalid username/email or password.', 401, 'INVALID_CREDENTIALS');
        }
        if (strtolower((string) ($row['status'] ?? '')) !== 'active') {
            api_error('Your account is inactive. Contact an administrator.', 401, 'ACCOUNT_INACTIVE');
        }
        $emp = api_linked_employee($row);
        if (!$emp || strtolower((string) ($emp['status'] ?? 'Active')) === 'inactive') {
            api_error('Your employee account is inactive. Contact an administrator.', 401, 'ACCOUNT_INACTIVE');
        }
        if (($row['role'] ?? '') !== 'employee') {
            api_error('Employee account required for the field app.', 403, 'FORBIDDEN');
        }
        $token = api_issue_token((string) $row['id'], (string) ($row['_account_table'] ?? 'users'));
        api_json([
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => 604800,
            'employee' => [
                'employee_id' => (string) ($emp['employee_id'] ?? ''),
                'full_name' => (string) ($emp['full_name'] ?? ''),
            ],
        ]);
    }

    if ($resource === 'auth' && ($parts[1] ?? '') === 'logout' && $method === 'POST') {
        api_require_user();
        api_revoke_token();
        api_json(['success' => true, 'message' => 'Signed out.']);
    }

    if ($resource === 'auth' && ($parts[1] ?? '') === 'refresh' && $method === 'POST') {
        $user = api_require_user();
        $token = api_issue_token((string) $user['id'], (string) ($user['_account_table'] ?? 'users'));
        api_json([
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => 604800,
            'employee' => [
                'employee_id' => (string) (api_employee()['employee_id'] ?? ''),
                'full_name' => (string) (api_employee()['full_name'] ?? ''),
            ],
        ]);
    }

    if (($resource === 'auth' && ($parts[1] ?? '') === 'change-password') && $method === 'POST') {
        $user = api_require_user();
        $current = (string) api_field('current_password', api_field('currentPassword', ''));
        $new = (string) api_field('new_password', api_field('newPassword', ''));
        if ($current === '' || $new === '') api_error('Current and new passwords are required.', 400, 'MISSING_FIELDS');
        if (strlen($new) < 6) api_error('New password must be at least 6 characters long.', 400, 'WEAK_PASSWORD');
        if (!password_verify($current, (string) $user['password_hash'])) api_error('Current password is incorrect.', 400, 'INVALID_CURRENT_PASSWORD');
        $table = (string) ($user['_account_table'] ?? 'users');
        store()->update($table, $user['id'], ['password_hash' => password_hash($new, PASSWORD_DEFAULT)]);
        api_json(['success' => true, 'message' => 'Password updated successfully.']);
    }

    if ((($resource === 'auth' && ($parts[1] ?? '') === 'me') || $resource === 'me') && $method === 'GET') {
        $emp = api_require_employee();
        api_json(api_employee_payload($emp) + ['employee' => api_employee_payload($emp)]);
    }

    // ---------- Profile photo (employee profile only) ----------
    if (in_array($resource, ['profile', 'me'], true) && ($parts[1] ?? '') === 'photo' && $method === 'POST') {
        $emp = api_require_employee();
        $photo = api_upload_photo('photo', 'profile');
        if (!$photo) api_error('Please select a profile photo.', 400, 'PHOTO_REQUIRED');
        $oldPhoto = public_file_url($emp['profile_image'] ?? '');
        try {
            store()->update('employees', $emp['id'], ['profile_image' => $photo]);
        } catch (Throwable $e) {
            delete_public_upload($photo);
            $msg = $e->getMessage();
            if (stripos($msg, 'profile_image') !== false && stripos($msg, 'Unknown column') !== false) {
                api_error('Database table `employees` is missing the `profile_image` column. Run: ALTER TABLE `employees` ADD COLUMN profile_image VARCHAR(255) DEFAULT NULL;', 500, 'PROFILE_IMAGE_COLUMN_MISSING');
            }
            throw $e;
        }
        if ($oldPhoto !== '' && $oldPhoto !== public_file_url($photo)) {
            delete_public_upload($oldPhoto);
        }
        $emp['profile_image'] = $photo;
        api_json([
            'success' => true,
            'message' => 'Profile photo updated.',
            'profile_image' => $photo,
            'profile_image_url' => $photo,
            'employee' => api_employee_payload($emp),
        ]);
    }

    // ---------- School visits ----------
    if ($resource === 'visits' && $method === 'GET') {
        $emp = api_require_employee();
        $rows = api_own_rows('visits', $emp);
        usort($rows, fn($a, $b) => strcmp(
            (string) ($b['visit_date'] ?? '') . (string) ($b['id'] ?? ''),
            (string) ($a['visit_date'] ?? '') . (string) ($a['id'] ?? '')
        ));
        $coordinatorBySchool = school_coordinator_map();
        $out = array_map(fn($v) => api_visit_payload($v, $emp, $coordinatorBySchool), $rows);
        api_json(api_paginate($out, api_int(api_field('page', 1), 1), api_int(api_field('pageSize', 100), 100)));
    }

    if ($resource === 'visits' && $method === 'POST') {
        $emp = api_require_employee();
        $photo = api_upload_photo();
        if (!$photo) api_error('A visit photo is required.', 400, 'PHOTO_REQUIRED');
        $school = api_str(api_field('school_name'));
        if ($school === '') api_error('School name is required.', 400, 'MISSING_SCHOOL');

        $lat = api_field('gps_lat');
        $lng = api_field('gps_lng');
        $coordinatorBySchool = school_coordinator_map();
        $schoolCoord = $coordinatorBySchool[strtolower($school)] ?? ['name' => '', 'number' => ''];
        $coordName = api_str(api_field('coordinator_name')) ?: (string) ($schoolCoord['name'] ?? '');
        $coordNumber = api_str(api_field('coordinator_number')) ?: (string) ($schoolCoord['number'] ?? '');
        $data = [
            'employee_record_id' => (string) ($emp['id'] ?? ''),
            'employee_id'        => (string) ($emp['employee_id'] ?? ''),
            'employee_name'      => (string) ($emp['full_name'] ?? ''),
            'visit_date'         => substr(api_str(api_field('visit_date')), 0, 10) ?: date('Y-m-d'),
            'school_name'        => $school,
            'school_phone'       => api_str(api_field('school_phone')),
            'coordinator_name'   => $coordName !== '' ? $coordName : null,
            'coordinator_number' => $coordNumber !== '' ? $coordNumber : null,
            'area'               => api_str(api_field('area')),
            'city'               => api_str(api_field('city')),
            'purpose'            => api_str(api_field('purpose')),
            'remarks'            => api_str(api_field('remarks')) ?: api_str(api_field('outcome')) ?: null,
            'visit_status'       => api_str(api_field('visit_status')) ?: 'confirmed',
            'applications_distributed' => api_field('applications_distributed'),
            'gps_lat'            => $lat !== '' && $lat !== null ? (float) $lat : null,
            'gps_lng'            => $lng !== '' && $lng !== null ? (float) $lng : null,
            'gps_accuracy'       => api_field('gps_accuracy') !== '' ? (float) api_field('gps_accuracy') : null,
            'photo_url'          => $photo,
        ];
        $created = store()->create('visits', api_pick_columns('visits', $data));
        $who = trim((string) ($emp['full_name'] ?? '') . (((string) ($emp['employee_id'] ?? '')) !== '' ? ' (' . $emp['employee_id'] . ')' : ''));
        notify_admins(
            'New School Visit',
            ($who !== '' ? $who : 'An employee') . ' submitted a school visit for ' . $school . '.',
            'visits'
        );
        api_json(api_visit_payload($created, $emp, $coordinatorBySchool), 201);
    }

    if ($resource === 'visits' && ($method === 'DELETE' || $method === 'PATCH') && isset($parts[1])) {
        $emp = api_require_employee();
        $id = (string) rawurldecode($parts[1]);
        $mine = array_values(array_filter(api_own_rows('visits', $emp), fn($v) => (string) $v['id'] === $id));
        if (!$mine) api_error('Visit not found.', 404, 'NOT_FOUND');
        if ($method === 'DELETE') {
            store()->destroy('visits', $id);
            api_json(['success' => true]);
        }
        $patch = api_pick_columns('visits', [
            'purpose' => api_str(api_field('purpose')),
            'remarks' => api_str(api_field('remarks')),
            'visit_status' => api_str(api_field('visit_status')),
        ]);
        $updated = store()->update('visits', $id, $patch);
        $who = trim((string) ($emp['full_name'] ?? '') . (((string) ($emp['employee_id'] ?? '')) !== '' ? ' (' . $emp['employee_id'] . ')' : ''));
        $visitSchool = trim((string) ($updated['school_name'] ?? ''));
        notify_admins(
            'School Visit Updated',
            ($who !== '' ? $who : 'An employee') . ' updated a school visit' . ($visitSchool !== '' ? ' for ' . $visitSchool : '') . '.',
            'visits'
        );
        api_json(api_visit_payload($updated, $emp));
    }

    // ---------- Attendance ----------
    if ($resource === 'attendance' && ($parts[1] ?? '') === 'today' && $method === 'GET') {
        $emp = api_require_employee();
        $today = api_today_attendance(api_own_rows('attendance', $emp));
        api_json($today ? api_attendance_payload($today, $emp) : [
            'date' => date('Y-m-d'),
            'check_in_at' => null,
            'check_out_at' => null,
            'status' => '',
            'check_in_photo' => null,
        ]);
    }

    if ($resource === 'attendance' && ($parts[1] ?? '') === 'dashboard' && $method === 'GET') {
        $emp = api_require_employee();
        $attendance = api_own_rows('attendance', $emp);
        $visits = api_own_rows('visits', $emp);
        $today = date('Y-m-d');
        $month = date('Y-m');

        $todayRows = array_values(array_filter($attendance, fn($a) => substr((string) ($a['date'] ?? ''), 0, 10) === $today));
        $todayVisits = array_values(array_filter($visits, fn($v) => substr((string) ($v['visit_date'] ?? ''), 0, 10) === $today));
        $monthRows = array_values(array_filter($attendance, fn($a) => substr((string) ($a['date'] ?? ''), 0, 7) === $month));

        $distance = static fn(array $rows): float => array_sum(array_map(
            fn($r) => (float) ($r['distance_from_previous_km'] ?? 0),
            $rows
        ));

        $firstCheckIn = '';
        foreach ($todayRows as $a) {
            $t = (string) ($a['check_in_at'] ?? '');
            if ($t !== '' && ($firstCheckIn === '' || $t < $firstCheckIn)) $firstCheckIn = $t;
        }

        api_json([
            'today_check_ins' => count(array_filter($todayRows, fn($a) => !empty($a['check_in_at']))),
            'today_check_outs' => count(array_filter($todayRows, fn($a) => !empty($a['check_out_at']))),
            'total_visits_today' => count($todayVisits),
            'distance_today_km' => round($distance($todayVisits), 1),
            'distance_this_month_km' => round($distance(array_filter($visits, fn($v) => substr((string)($v['visit_date'] ?? ''), 0, 7) === $month)), 1),
            'avg_distance_per_visit_km' => $visits ? round($distance($visits) / count($visits), 1) : 0.0,
            'first_check_in' => $firstCheckIn !== '' ? substr($firstCheckIn, 11, 5) : 'N/A',
            'total_visits' => count($visits),
            'total_attendance' => count($monthRows),
        ]);
    }

    if ($resource === 'attendance' && $method === 'GET') {
        $emp = api_require_employee();
        $rows = api_own_rows('attendance', $emp);
        usort($rows, fn($a, $b) => strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? '')));
        $out = array_map(fn($a) => api_attendance_payload($a, $emp), $rows);
        api_json(api_paginate($out, api_int(api_field('page', 1), 1), api_int(api_field('pageSize', 100), 100)));
    }

    if ($resource === 'attendance' && in_array(($parts[1] ?? ''), ['check-in', 'check-out'], true) && $method === 'POST') {
        $emp = api_require_employee();
        $photo = api_upload_photo();
        if (!$photo) api_error('A stamped photo is required.', 400, 'PHOTO_REQUIRED');
        $isOut = ($parts[1] ?? '') === 'check-out';
        $existing = api_today_attendance(api_own_rows('attendance', $emp));
        $rawTime = api_str(api_field($isOut ? 'check_out_at' : 'check_in_at'));
        $timestamp = $rawTime !== '' ? date('Y-m-d H:i:s', (int) strtotime($rawTime)) : date('Y-m-d H:i:s');
        $timeValue = substr($timestamp, 11); // attendance.check_in_at / check_out_at are TIME columns

        $fields = [
            'employee_record_id' => (string) ($emp['id'] ?? ''),
            'employee_id'        => (string) ($emp['employee_id'] ?? ''),
            'employee_name'      => (string) ($emp['full_name'] ?? ''),
            'date'               => date('Y-m-d'),
            'address'            => api_str(api_field('address')),
        ];
        foreach (['gps_lat', 'gps_lng', 'gps_accuracy'] as $gpsKey) {
            $gpsVal = api_field($gpsKey);
            if ($gpsVal !== '' && $gpsVal !== null) $fields[$gpsKey] = (float) $gpsVal;
        }

        if ($existing) {
            $patch = $fields;
            if ($isOut) {
                $patch['check_out_at'] = $timeValue;
                $patch['check_out_address'] = api_str(api_field('address'));
                $patch['check_out_photo_url'] = $photo;
                $in = api_datetime_from_time($existing['check_in_at'] ?? null, date('Y-m-d'));
                if ($in !== null) {
                    $diff = max(0, strtotime($timestamp) - strtotime($in));
                    $patch['working_hours'] = round($diff / 3600, 2);
                }
                $patch['status'] = 'Checked Out';
            } else {
                $patch['check_in_at'] = $timeValue;
                $patch['photo_url'] = $photo;
                $patch['status'] = 'Present';
            }
            $saved = store()->update('attendance', $existing['id'], api_pick_columns('attendance', $patch));
        } else {
            $create = $fields;
            $create['status'] = $isOut ? 'Checked Out' : 'Present';
            if ($isOut) {
                $create['check_out_at'] = $timeValue;
                $create['check_out_address'] = api_str(api_field('address'));
                $create['check_out_photo_url'] = $photo;
            } else {
                $create['check_in_at'] = $timeValue;
                $create['photo_url'] = $photo;
            }
            $saved = store()->create('attendance', api_pick_columns('attendance', $create));
        }
        $who = trim((string) ($emp['full_name'] ?? '') . (((string) ($emp['employee_id'] ?? '')) !== '' ? ' (' . $emp['employee_id'] . ')' : ''));
        notify_admins(
            $isOut ? 'Employee Check-Out' : 'Employee Check-In',
            $who . ($isOut ? ' checked out at ' : ' checked in at ') . date('H:i') . '.',
            'attendance'
        );
        api_json(api_attendance_payload($saved, $emp), 201);
    }

    // ---------- Leaves ----------
    if ($resource === 'leaves' && $method === 'GET') {
        $emp = api_require_employee();
        $rows = api_own_rows('leaves', $emp);
        $out = array_map(fn($l) => [
            'id' => (string) ($l['id'] ?? ''),
            'leave_type' => (string) ($l['leave_type'] ?? ''),
            'from_date' => (string) ($l['from_date'] ?? ''),
            'to_date' => (string) ($l['to_date'] ?? ''),
            'reason' => (string) ($l['reason'] ?? ''),
            'status' => (string) ($l['status'] ?? 'Pending'),
        ], $rows);
        api_json(api_paginate($out, api_int(api_field('page', 1), 1), api_int(api_field('pageSize', 100), 100)));
    }

    if ($resource === 'leaves' && $method === 'POST') {
        $emp = api_require_employee();
        $data = [
            'employee_record_id' => (string) ($emp['id'] ?? ''),
            'employee_id'        => (string) ($emp['employee_id'] ?? ''),
            'employee_name'      => (string) ($emp['full_name'] ?? ''),
            'leave_type'         => api_str(api_field('leave_type', api_field('type'))),
            'from_date'          => substr(api_str(api_field('from_date', api_field('from'))), 0, 10),
            'to_date'            => substr(api_str(api_field('to_date', api_field('to'))), 0, 10),
            'reason'             => api_str(api_field('reason')),
            'status'             => 'Pending',
        ];
        if ($data['leave_type'] === '' || $data['from_date'] === '') api_error('Leave type and from date are required.', 400, 'MISSING_FIELDS');
        $created = store()->create('leaves', api_pick_columns('leaves', $data));
        $who = trim((string) ($emp['full_name'] ?? '') . (((string) ($emp['employee_id'] ?? '')) !== '' ? ' (' . $emp['employee_id'] . ')' : ''));
        notify_admins(
            'New Leave Request',
            ($who !== '' ? $who : 'An employee') . ' requested ' . $data['leave_type'] . ' leave from ' . $data['from_date'] . ' to ' . ($data['to_date'] ?: $data['from_date']) . '.',
            'leaves'
        );
        api_json([
            'id' => (string) ($created['id'] ?? ''),
            'leave_type' => (string) ($created['leave_type'] ?? ''),
            'from_date' => (string) ($created['from_date'] ?? ''),
            'to_date' => (string) ($created['to_date'] ?? ''),
            'reason' => (string) ($created['reason'] ?? ''),
            'status' => (string) ($created['status'] ?? 'Pending'),
        ], 201);
    }

    // ---------- Notifications ----------
    if ($resource === 'notifications' && ($parts[1] ?? '') === 'unread-count' && $method === 'GET') {
        $emp = api_require_employee();
        $unread = count(array_filter(api_own_rows('notifications', $emp), fn($n) => empty($n['is_read'])));
        api_json(['unread_count' => $unread, 'count' => $unread]);
    }

    if ($resource === 'notifications' && isset($parts[1]) && ($parts[2] ?? '') === 'read' && $method === 'PATCH') {
        $emp = api_require_employee();
        $id = (string) rawurldecode($parts[1]);
        $mine = array_values(array_filter(api_own_rows('notifications', $emp), fn($n) => (string) $n['id'] === $id));
        if (!$mine) api_error('Notification not found.', 404, 'NOT_FOUND');
        $updated = store()->update('notifications', $id, ['is_read' => 1]);
        api_json([
            'id' => (string) ($updated['id'] ?? $id),
            'title' => (string) ($updated['title'] ?? ''),
            'body' => (string) ($updated['body'] ?? ''),
            'is_read' => true,
            'created_at' => (string) ($updated['created_at'] ?? ''),
            'link' => notification_link($updated),
        ]);
    }

    if ($resource === 'notifications' && $method === 'GET') {
        $emp = api_require_employee();
        $rows = api_own_rows('notifications', $emp);
        $out = array_map(fn($n) => [
            'id' => (string) ($n['id'] ?? ''),
            'title' => (string) ($n['title'] ?? ''),
            'body' => (string) ($n['body'] ?? ''),
            'is_read' => !empty($n['is_read']),
            'created_at' => (string) ($n['created_at'] ?? ''),
            'route' => '/notifications',
            'link' => notification_link($n),
        ], $rows);
        api_json(api_paginate($out, api_int(api_field('page', 1), 1), api_int(api_field('pageSize', 100), 100)));
    }

    // ---------- Tasks ----------
    if ($resource === 'tasks' && $method === 'GET') {
        $emp = api_require_employee();
        $rows = api_own_rows('tasks', $emp);
        $out = array_map(fn($t) => [
            'id' => (string) ($t['id'] ?? ''),
            'title' => (string) ($t['title'] ?? ''),
            'description' => (string) ($t['description'] ?? ''),
            'priority' => (string) ($t['priority'] ?? ''),
            'status' => (string) ($t['status'] ?? 'Pending'),
            'due_date' => (string) ($t['due_date'] ?? ''),
        ], $rows);
        api_json(api_paginate($out, api_int(api_field('page', 1), 1), api_int(api_field('pageSize', 100), 100)));
    }

    // The field app is read-only for tasks. Admins manage tasks in the web portal.
    if ($resource === 'tasks' && in_array($method, ['POST', 'PATCH', 'PUT', 'DELETE'], true)) {
        api_require_user();
        api_error('Only administrators can modify tasks in the web portal.', 403, 'FORBIDDEN');
    }

    // ---------- Grievances (employee submits, admin reviews) ----------
    if ($resource === 'grievances' && $method === 'GET') {
        $emp = api_require_employee();
        $rows = api_own_rows('grievances', $emp);
        usort($rows, fn($a, $b) => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));
        $out = array_map(fn($g) => [
            'id' => (string) ($g['id'] ?? ''),
            'subject' => (string) ($g['subject'] ?? ''),
            'message' => (string) ($g['message'] ?? ''),
            'status' => (string) ($g['status'] ?? 'Open'),
            'admin_remarks' => (string) ($g['admin_remarks'] ?? ''),
            'remarked_by' => (string) ($g['remarked_by'] ?? ''),
            'remarked_at' => (string) ($g['remarked_at'] ?? ''),
            'created_at' => (string) ($g['created_at'] ?? ''),
        ], $rows);
        api_json(api_paginate($out, api_int(api_field('page', 1), 1), api_int(api_field('pageSize', 100), 100)));
    }

    if ($resource === 'grievances' && $method === 'POST') {
        $emp = api_require_employee();
        $subject = api_str(api_field('subject'));
        $message = api_str(api_field('message'));
        if ($subject === '' || $message === '') api_error('Subject and message are required.', 400, 'MISSING_FIELDS');
        $created = store()->create('grievances', api_pick_columns('grievances', [
            'employee_record_id' => (string) ($emp['id'] ?? ''),
            'employee_id' => (string) ($emp['employee_id'] ?? ''),
            'employee_name' => (string) ($emp['full_name'] ?? ''),
            'subject' => $subject,
            'message' => $message,
            'status' => 'Pending',
        ]));
        $who = trim((string) ($emp['full_name'] ?? '') . (((string) ($emp['employee_id'] ?? '')) !== '' ? ' (' . $emp['employee_id'] . ')' : ''));
        notify_admins('New Grievance', ($who !== '' ? $who : 'An employee') . ' submitted a grievance: ' . $subject . '.', 'grievances');
        api_json([
            'id' => (string) ($created['id'] ?? ''),
            'subject' => (string) ($created['subject'] ?? $subject),
            'message' => (string) ($created['message'] ?? $message),
            'status' => (string) ($created['status'] ?? 'Pending'),
            'admin_remarks' => (string) ($created['admin_remarks'] ?? ''),
            'remarked_by' => (string) ($created['remarked_by'] ?? ''),
            'remarked_at' => (string) ($created['remarked_at'] ?? ''),
            'created_at' => (string) ($created['created_at'] ?? ''),
        ], 201);
    }

    // ---------- Device token registration (FCM push) ----------
    if ($resource === 'device-tokens' && $method === 'POST') {
        $emp = api_require_employee();
        $token = api_str(api_field('token'));
        $platform = api_str(api_field('platform'));
        if ($token === '') api_error('Device token is required.', 400, 'MISSING_TOKEN');
        $data = api_pick_columns('device_tokens', [
            'employee_record_id' => (string) ($emp['id'] ?? ''),
            'employee_id' => (string) ($emp['employee_id'] ?? ''),
            'token' => $token,
            'platform' => $platform,
        ]);
        try {
            $existing = store()->list('device_tokens', ['token' => $token], 1);
            if ($existing) {
                store()->update('device_tokens', $existing[0]['id'], $data);
            } else {
                store()->create('device_tokens', $data);
            }
        } catch (Throwable $e) {
            error_log('UHSAF device token save failed: ' . $e->getMessage());
        }
        api_json(['success' => true], 201);
    }

    // ---------- Crash / issue reports ----------
    if ($resource === 'crash-reports' && $method === 'POST') {
        $user = api_require_user();
        $emp = api_employee();
        $issue = api_str(api_field('issue'));
        if ($issue === '') api_error('Please describe the issue.', 400, 'MISSING_ISSUE');
        store()->create('crash_reports', api_pick_columns('crash_reports', [
            'name' => api_str(api_field('name')),
            'email' => api_str(api_field('email')),
            'issue' => $issue,
            'employee_record_id' => (string) ($emp['id'] ?? ''),
            'employee_id' => (string) ($emp['employee_id'] ?? ''),
        ]));
        api_json(['success' => true], 201);
    }

    api_error('Endpoint not found: ' . $method . ' /api/' . $path, 404, 'NOT_FOUND');
} catch (DatabaseUnavailableException $e) {
    error_log('UHSAF API database unavailable: ' . $e->getMessage());
    api_error('Database temporarily unavailable. Please try again later.', 503, 'DB_UNAVAILABLE');
} catch (Throwable $e) {
    error_log('UHSAF API server error: ' . $e->getMessage());
    api_error('Server temporarily unavailable. Please try again later.', 500, 'SERVER_ERROR');
}
