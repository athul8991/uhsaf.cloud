<?php
/** PDO connection + simple Store for the standalone UHSAF portal (MySQL). */

final class DatabaseUnavailableException extends RuntimeException {}

function db(): PDO
{
    static $pdo = null;
    static $failure = null;
    if ($pdo instanceof PDO) return $pdo;
    // Do not repeatedly authenticate when multiple helpers run in the same failed request.
    if ($failure !== null) throw $failure;
    $c = cfg()['db'];
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $c['host'], (int) $c['port'], $c['name'], $c['charset'] ?? 'utf8mb4');
    try {
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $e) {
        error_log('UHSAF database connection failed: ' . $e->getMessage());
        $failure = new DatabaseUnavailableException('Database temporarily unavailable. Please try again later.', 0, $e);
        throw $failure;
    }
    return $pdo;
}

final class Store
{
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
    ];

    private function table(string $resource): string
    {
        if (!isset(self::TABLES[$resource])) throw new InvalidArgumentException("Unknown resource: $resource");
        return self::TABLES[$resource];
    }

    /** @return array<int,array<string,mixed>> */
    public function list(string $resource, array $filter = [], int $limit = 1000, string $sort = ''): array
    {
        $table = $this->table($resource);
        [$where, $params] = $this->where($resource, $filter);
        $order = $this->orderBy($resource, $sort);
        $sql = "SELECT * FROM `$table` $where $order LIMIT " . max(1, min($limit, 5000));
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        return array_map(fn($r) => $this->normalize($resource, $r), $rows);
    }

    public function get(string $resource, $id): ?array
    {
        $table = $this->table($resource);
        $stmt = db()->prepare("SELECT * FROM `$table` WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ? $this->normalize($resource, $row) : null;
    }

    public function create(string $resource, array $data): array
    {
        $table = $this->table($resource);
        $data = $this->filterFields($resource, $data);
        if (!$data) throw new RuntimeException('No data to save.');
        $cols = array_keys($data);
        $sql = "INSERT INTO `$table` (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")";
        $stmt = db()->prepare($sql);
        $stmt->execute(array_values($data));
        $id = (int) db()->lastInsertId();
        return $this->get($resource, $id) ?? ($data + ['id' => $id]);
    }

    public function update(string $resource, $id, array $data): array
    {
        $table = $this->table($resource);
        $data = $this->filterFields($resource, $data);
        if ($data) {
            $sets = implode(', ', array_map(fn($c) => "`$c` = ?", array_keys($data)));
            $stmt = db()->prepare("UPDATE `$table` SET $sets WHERE id = ?");
            $stmt->execute([...array_values($data), $id]);
        }
        return $this->get($resource, $id) ?? ($data + ['id' => $id]);
    }

    public function destroy(string $resource, $id): void
    {
        $table = $this->table($resource);
        $stmt = db()->prepare("DELETE FROM `$table` WHERE id = ?");
        $stmt->execute([$id]);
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
    public function findUserByAccount(string $account): ?array
    {
        $sources = [
            'super_admins' => 'super_admin',
            'admins'       => 'admin',
            'users'        => 'employee',
        ];
        foreach ($sources as $table => $role) {
            $stmt = db()->prepare("SELECT * FROM `$table` WHERE LOWER(email) = LOWER(?) OR LOWER(username) = LOWER(?) LIMIT 1");
            $stmt->execute([$account, $account]);
            $row = $stmt->fetch();
            if ($row) {
                $row['role'] = $role;
                $row['_account_table'] = $table;
                return $row;
            }
        }
        return null;
    }

    private function where(string $resource, array $filter): array
    {
        $allowed = array_flip($this->allowed($resource));
        $clauses = [];
        $params = [];
        foreach ($filter as $key => $value) {
            if ($value === '' || $value === null) continue;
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
        ];
        if ($sort === '-createdAt' || $sort === '-id') return 'ORDER BY id DESC';
        return 'ORDER BY ' . ($map[$resource] ?? 'id DESC');
    }

    private function allowed(string $resource): array
    {
        static $cols = [
            'employees' => ['employee_id','full_name','email','phone','department_name','designation_name','joining_date','status'],
            'tasks' => ['title','description','priority','status','due_date','assigned_date','completed_date','employee_record_id','employee_id','employee_name','assigned_by_name','remarks'],
            'leaves' => ['employee_record_id','employee_id','employee_name','leave_type','from_date','to_date','reason','status','approval_date','comments','approved_by_name'],
            'attendance' => ['employee_record_id','employee_id','employee_name','date','check_in_at','check_out_at','working_hours','address','check_out_address','status','photo_url','check_out_photo_url','gps_lat','gps_lng','gps_accuracy'],
            'visits' => ['employee_record_id','employee_id','employee_name','visit_date','school_name','school_code','school_phone','area','city','purpose','outcome','visit_status','applications_distributed','total_strength','coordinator_name','coordinator_number','photo_url','gps_lat','gps_lng','gps_accuracy','distance_from_previous_km','minutes_since_previous_visit','conductor','coordinator_designation','favourite_date_1','favourite_date_2','favourite_date_3','remarks'],
            'schools' => ['school_code','school_name','city','area','total_strength','coordinator_name','coordinator_number','coordinator_designation','favourite_date_1','favourite_date_2','favourite_date_3','status','employee_record_id','employee_id','employee_name'],
            'notifications' => ['employee_record_id','title','body','link','is_read','created_at'],
            'registrations' => ['school_id','school_name','student_name','class','district','area','event_name','phone_number','amount'],
            'events' => ['event_name','event_date','event_time','location','host_name','employee_record_id','employee_id','employee_name','feedback','feedback_by','feedback_at'],
            'our_events' => ['event_name','event_time','who','status','created_by'],
            'departments' => ['name','created_by'],
            'designations' => ['department_id','name'],
            'super_admins' => ['name','email','username','password_hash','status'],
            'admins' => ['name','email','username','password_hash','status'],
            'users' => ['name','email','username','password_hash','role','employee_id','status'],
            'api_tokens' => ['user_id','account_table','token_hash','last_used_at','revoked_at','revoked_reason'],
            'crash_reports' => ['name','email','issue','employee_record_id','employee_id'],
        ];
        return $cols[$resource] ?? [];
    }

    private function filterFields(string $resource, array $data): array
    {
        $allowed = array_flip($this->allowed($resource));
        $out = [];
        foreach ($data as $k => $v) {
            if (!isset($allowed[$k])) continue;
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
