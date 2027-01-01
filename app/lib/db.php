<?php
/** PDO connection + simple Store for the standalone UHSAF portal (MySQL). */

final class DatabaseUnavailableException extends RuntimeException {}

/** Shared connection state (one PDO handle reused across all queries in a request). */
function &db_state(): array
{
    static $state = ['pdo' => null, 'failure' => null, 'attempt' => 0];
    return $state;
}

/** Drop the cached PDO handle so the next query can recover from a stale connection. */
function db_invalidate(): void
{
    $state = &db_state();
    $state['pdo'] = null;
    $state['failure'] = null;
}

function db(): PDO
{
    $state = &db_state();
    if ($state['pdo'] instanceof PDO) return $state['pdo'];
    // Do not repeatedly authenticate when multiple helpers run in the same failed request.
    if ($state['failure'] !== null) throw $state['failure'];

    $c = cfg()['db'];
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $c['host'], (int) $c['port'], $c['name'], $c['charset'] ?? 'utf8mb4');
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    // Persistent connections are reused per PHP worker/process (not globally), which
    // avoids a new MySQL handshake on every HTTP request on Hostinger's 500/hour cap.
    $persistent = (int) $state['attempt'] === 0;
    if ($persistent) $options[PDO::ATTR_PERSISTENT] = true;

    try {
        $pdo = new PDO($dsn, $c['user'], $c['pass'], $options);
        // A recycled worker can hand back a stale persistent handle; detect it now.
        $pdo->query('SELECT 1');
        $state['pdo'] = $pdo;
        return $pdo;
    } catch (PDOException $e) {
        error_log('UHSAF database ' . ($persistent ? 'persistent ' : '') . 'connection failed: ' . $e->getMessage());
        if ($persistent) {
            // One fresh non-persistent retry before reporting an outage.
            $state['attempt'] = 1;
            return db();
        }
        $state['failure'] = new DatabaseUnavailableException('Database temporarily unavailable. Please try again later.', 0, $e);
        throw $state['failure'];
    }
}

final class Store
{
    /** Per-request read cache: avoids repeating identical SELECTs in one PHP request. */
    private array $listCache = [];
    private array $getCache = [];
    private array $accountCache = [];

    private const TABLES = [
        'employees'     => 'employees',
        'tasks'         => 'tasks',
        'leaves'        => 'leaves',
        'attendance'    => 'attendance',
        'visits'        => 'visits',
        'schools'       => 'schools',
        'notifications' => 'notifications',
        'registrations' => 'registrations',
        'events'        => 'events',
        'our_events'    => 'our_events',
        'departments'   => 'departments',
        'designations'  => 'designations',
        'super_admins'  => 'super_admins',
        'admins'        => 'admins',
        'users'         => 'users',
        'api_tokens'    => 'api_tokens',
        'crash_reports' => 'crash_reports',
        'grievances'    => 'grievances',
        'device_tokens' => 'device_tokens',
    ];

    private function table(string $resource): string
    {
        if (!isset(self::TABLES[$resource])) throw new InvalidArgumentException("Unknown resource: $resource");
        return self::TABLES[$resource];
    }

    /** Run a prepared query, recovering once from a dropped persistent connection. */
    private function query(string $sql, array $params = []): PDOStatement
    {
        try {
            $stmt = db()->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch (PDOException $e) {
            $code = (string) ($e->errorInfo[1] ?? '');
            $msg = strtolower($e->getMessage());
            $recoverable = in_array($code, ['2006', '2013'], true)
                || str_contains($msg, 'server has gone away')
                || str_contains($msg, 'broken pipe');
            if (!$recoverable) throw $e;
            db_invalidate();
            $stmt = db()->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        }
    }

    private function clearCache(?string $resource = null): void
    {
        $this->listCache = [];
        $this->getCache = [];
        if ($resource === null || in_array($resource, ['super_admins', 'admins', 'users'], true)) {
            $this->accountCache = [];
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function list(string $resource, array $filter = [], int $limit = 1000, string $sort = ''): array
    {
        $cacheKey = $resource . '|' . serialize([$filter, $limit, $sort]);
        if (array_key_exists($cacheKey, $this->listCache)) return $this->listCache[$cacheKey];

        $table = $this->table($resource);
        [$where, $params] = $this->where($resource, $filter);
        $order = $this->orderBy($resource, $sort);
        $sql = "SELECT * FROM `$table` $where $order LIMIT " . max(1, min($limit, 5000));
        $stmt = $this->query($sql, $params);
        $rows = array_map(fn($r) => $this->normalize($resource, $r), $stmt->fetchAll());
        $this->listCache[$cacheKey] = $rows;
        return $rows;
    }

    public function get(string $resource, $id): ?array
    {
        $cacheKey = $resource . '|' . (string) $id;
        if (array_key_exists($cacheKey, $this->getCache)) return $this->getCache[$cacheKey];

        $table = $this->table($resource);
        $row = $this->query("SELECT * FROM `$table` WHERE id = ? LIMIT 1", [$id])->fetch();
        $result = $row ? $this->normalize($resource, $row) : null;
        $this->getCache[$cacheKey] = $result;
        return $result;
    }

    public function create(string $resource, array $data): array
    {
        $table = $this->table($resource);
        $data = $this->filterFields($resource, $data);
        if (!$data) throw new RuntimeException('No data to save.');
        $cols = array_keys($data);
        $sql = "INSERT INTO `$table` (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")";
        $this->query($sql, array_values($data));
        $id = (int) db()->lastInsertId();
        $this->clearCache($resource);
        return $this->get($resource, $id) ?? ($data + ['id' => $id]);
    }

    public function update(string $resource, $id, array $data): array
    {
        $table = $this->table($resource);
        $data = $this->filterFields($resource, $data);
        if ($data) {
            $sets = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($data)));
            $this->query("UPDATE `$table` SET $sets WHERE id = ?", [...array_values($data), $id]);
            $this->clearCache($resource);
        }
        return $this->get($resource, $id) ?? ($data + ['id' => $id]);
    }

    public function destroy(string $resource, $id): void
    {
        $table = $this->table($resource);
        $this->query("DELETE FROM `$table` WHERE id = ?", [$id]);
        $this->clearCache($resource);
    }

    /** Map a role to its dedicated MySQL account table. */
    public static function accountTable(string $role): string
    {
        return match ($role) {
            'super_admin' => 'super_admins',
            'admin'       => 'admins',
            default       => 'users', // employee accounts
        };
    }

    public function createAccount(string $role, array $data): array
    {
        return $this->create(self::accountTable($role), $data);
    }

    public function updateAccount(string $role, $id, array $data): array
    {
        return $this->update(self::accountTable($role), $id, $data);
    }

    public function destroyAccount(string $role, $id): void
    {
        $this->destroy(self::accountTable($role), $id);
    }

    /** Look up an account across super_admins, admins and users (employee accounts). */
    public function findUserByAccount(string $account, string $preferred = 'any'): ?array
    {
        $cacheKey = strtolower($account) . '|' . strtolower($preferred);
        if (array_key_exists($cacheKey, $this->accountCache)) return $this->accountCache[$cacheKey];

        $sources = [
            'super_admins' => 'super_admin',
            'admins'       => 'admin',
            'users'        => 'employee',
        ];
        if ($preferred === 'employee') {
            $sources = ['users' => 'employee', 'super_admins' => 'super_admin', 'admins' => 'admin'];
        } elseif ($preferred === 'admin') {
            $sources = ['super_admins' => 'super_admin', 'admins' => 'admin', 'users' => 'employee'];
        }
        $found = null;
        foreach ($sources as $table => $role) {
            $row = $this->query(
                "SELECT * FROM `$table` WHERE LOWER(email) = LOWER(?) OR LOWER(username) = LOWER(?) LIMIT 1",
                [$account, $account]
            )->fetch();
            if ($row) {
                $row['role'] = $role;
                $row['_account_table'] = $table;
                $found = $row;
                break;
            }
        }
        $this->accountCache[$cacheKey] = $found;
        return $found;
    }

    private function where(string $resource, array $filter): array
    {
        $allowed = array_flip($this->allowed($resource));
        $clauses = [];
        $params = [];
        foreach ($filter as $key => $value) {
            if ($value === '' || $value === null) continue;
            if ($key === '_employeeMatch' && is_array($value)) {
                // Filter by numeric employees.id and/or employee code in SQL so the
                // API only fetches rows belonging to the authenticated employee.
                $id = trim((string) ($value['id'] ?? ''));
                $code = trim((string) ($value['code'] ?? ''));
                $parts = [];
                if ($id !== '' && isset($allowed['employee_record_id'])) {
                    $parts[] = 'employee_record_id = ?';
                    $params[] = $id;
                }
                if ($code !== '' && isset($allowed['employee_id'])) {
                    $parts[] = 'employee_id = ?';
                    $params[] = $code;
                }
                $clauses[] = $parts ? '(' . implode(' OR ', $parts) . ')' : '1 = 0';
                continue;
            }
            if ($key === '_employeeRecordId') {
                // Match by numeric employees.id or human employee_id where those columns exist
                $parts = [];
                if (isset($allowed['employee_record_id'])) { $parts[] = 'employee_record_id = ?'; $params[] = $value; }
                if (isset($allowed['employee_id'])) { $parts[] = 'employee_id = ?'; $params[] = $value; }
                if ($parts) $clauses[] = '(' . implode(' OR ', $parts) . ')';
                continue;
            }
            // direct column filter, only for known safe columns of this table
            if (isset($allowed[$key])) {
                $clauses[] = "`$key` = ?";
                $params[] = $value;
            }
        }
        return [($clauses ? 'WHERE ' . implode(' AND ', $clauses) : ''), $params];
    }

    private function orderBy(string $resource, string $sort): string
    {
        $map = [
            'tasks' => 'id DESC',
            'notifications' => 'id DESC',
            'leaves' => 'id DESC',
            'attendance' => 'date DESC, id DESC',
            'visits' => 'visit_date DESC, id DESC',
            'events' => 'event_date DESC, event_time DESC, id DESC',
            'our_events' => 'id DESC',
            'departments' => 'id DESC',
            'designations' => 'department_id ASC, name ASC, id DESC',
            'employees' => 'id DESC',
            'schools' => 'school_name ASC',
            'registrations' => 'id DESC',
            'super_admins' => 'id DESC',
            'admins' => 'id DESC',
            'users' => 'id DESC',
            'grievances' => 'id DESC',
            'device_tokens' => 'id DESC',
        ];
        if ($sort === '-createdAt' || $sort === '-id') return 'ORDER BY id DESC';
        return 'ORDER BY ' . ($map[$resource] ?? 'id DESC');
    }

    private function allowed(string $resource): array
    {
        static $cols = [
            'employees' => ['employee_id','full_name','email','phone','department_name','designation_name','joining_date','status','aadhaar_file','pan_file','certificate_file','background_verification','background_verification_notes','profile_image'],
            'tasks' => ['title','description','priority','status','due_date','assigned_date','completed_date','employee_record_id','employee_id','employee_name','assigned_by_name','remarks'],
            'leaves' => ['employee_record_id','employee_id','employee_name','leave_type','from_date','to_date','reason','status','approval_date','comments','approved_by_name'],
            'attendance' => ['employee_record_id','employee_id','employee_name','date','check_in_at','check_out_at','working_hours','address','check_out_address','status','photo_url','check_out_photo_url','gps_lat','gps_lng','gps_accuracy'],
            'visits' => ['employee_record_id','employee_id','employee_name','visit_date','school_name','school_code','school_phone','area','city','purpose','outcome','visit_status','applications_distributed','total_strength','coordinator_name','coordinator_number','photo_url','gps_lat','gps_lng','gps_accuracy','distance_from_previous_km','minutes_since_previous_visit','conductor','coordinator_designation','favourite_date_1','favourite_date_2','favourite_date_3','remarks'],
            'schools' => ['school_code','school_name','city','area','total_strength','coordinator_name','coordinator_number','coordinator_designation','favourite_date_1','favourite_date_2','favourite_date_3','status','employee_record_id','employee_id','employee_name'],
            'notifications' => ['employee_record_id','title','body','link','is_read','created_at'],
            'registrations' => ['school_id','school_name','student_name','class','district','area','event_name','event_item','event_items','phone_number','amount','status'],
            'events' => ['event_name','event_date','event_time','location','hall_ticket_date','host_name','employee_record_id','employee_id','employee_name','coordinator_name','coordinator_number','feedback','feedback_by','feedback_at','event_items'],
            'our_events' => ['event_name','event_id','event_time','who','status','created_by'],
            'departments' => ['name','created_by'],
            'designations' => ['department_id','name'],
            'super_admins' => ['name','email','username','password_hash','status'],
            'admins' => ['name','email','username','password_hash','status'],
            'users' => ['name','email','username','password_hash','role','employee_id','status'],
            'api_tokens' => ['user_id','account_table','token_hash','last_used_at','revoked_at','revoked_reason'],
            'crash_reports' => ['name','email','issue','employee_record_id','employee_id'],
            'grievances' => ['employee_record_id','employee_id','employee_name','subject','message','status','admin_remarks','remarked_by','remarked_at'],
            'device_tokens' => ['employee_record_id','employee_id','token','platform'],
        ];
        return $cols[$resource] ?? [];
    }

    private function filterFields(string $resource, array $data): array
    {
        $allowed = array_flip($this->allowed($resource));
        $out = [];
        foreach ($data as $k => $v) {
            if (!isset($allowed[$k])) continue;
            if ($k === 'event_items' && is_array($v)) $v = json_encode(array_values($v));
            if ($v === '') $v = null;
            // normalize booleans for tinyint
            if ($k === 'is_read') $v = ($v === true || $v === 1 || $v === '1' || $v === 'true') ? 1 : 0;
            $out[$k] = $v;
        }
        return $out;
    }

    private function normalize(string $resource, array $row): array
    {
        $row['id'] = isset($row['id']) ? (string) $row['id'] : '';
        if ($resource === 'super_admins' || $resource === 'admins' || $resource === 'users') {
            $row['_account_table'] = $resource;
            $row['role'] = match ($resource) {
                'super_admins' => 'super_admin',
                'admins' => 'admin',
                default => 'employee',
            };
        }
        if (isset($row['employee_record_id']) && $row['employee_record_id'] !== null) $row['employee_record_id'] = (string) $row['employee_record_id'];
        if (isset($row['school_id']) && $row['school_id'] !== null) $row['school_id'] = (string) $row['school_id'];
        if (isset($row['event_id']) && $row['event_id'] !== null) $row['event_id'] = (string) $row['event_id'];
        if ($resource === 'notifications') $row['is_read'] = !empty($row['is_read']);
        if ($resource === 'leaves') {
            $row['employee'] = $row['employee_name'] ?? '';
            $row['type'] = $row['leave_type'] ?? '';
            $row['from'] = $row['from_date'] ?? '';
            $row['to'] = $row['to_date'] ?? '';
            $a = strtotime(substr((string) ($row['from_date'] ?? ''), 0, 10));
            $b = strtotime(substr((string) ($row['to_date'] ?? ''), 0, 10));
            $row['days'] = ($a && $b) ? max(1, (int) round(($b - $a) / 86400) + 1) : 1;
        }
        if ($resource === 'visits' || $resource === 'attendance') {
            // Provide marketing_employee shape some views expect
            $row['marketing_employee'] = [
                'id' => (string) ($row['employee_record_id'] ?? ''),
                'employee_id' => (string) ($row['employee_id'] ?? ''),
                'full_name' => (string) ($row['employee_name'] ?? ''),
            ];
        }
        if ($resource === 'tasks') {
            $row['assigned_by'] = $row['assigned_by_name'] ?? ($row['assigned_by'] ?? '');
        }
        return $row;
    }
}

function store(): Store
{
    static $s = null;
    if ($s === null) $s = new Store();
    return $s;
}
