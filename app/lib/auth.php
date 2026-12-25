<?php
/** Authentication against the portal's separate super_admins / admins / users (employee) tables. */

function authenticate_portal(string $account, string $password, string $portal = 'admin'): array
{
    $account = trim($account);
    if ($account === '' || $password === '') {
        return ['ok' => false, 'message' => 'Enter your email/username and password.', 'user' => null];
    }

    $row = store()->findUserByAccount($account);
    if (!$row || !password_verify($password, (string) $row['password_hash'])) {
        return ['ok' => false, 'message' => 'Invalid email/username or password.', 'user' => null];
    }
    if (strtolower((string) $row['status']) !== 'active') {
        return ['ok' => false, 'message' => 'Your account is inactive. Contact an administrator.', 'user' => null];
    }

    $role = (string) $row['role'];
    // Employee accounts can never enter the admin portal; admin accounts use the Admin tab.
    if ($portal === 'admin' && $role === 'employee') {
        return ['ok' => false, 'message' => 'Admin access required. Employee accounts cannot sign in to the admin portal.', 'user' => null];
    }
    if ($portal === 'employee' && $role !== 'employee') {
        return ['ok' => false, 'message' => 'Please sign in from the Admin tab.', 'user' => null];
    }

    $employee = null;
    if (!empty($row['employee_id'])) {
        $employee = store()->get('employees', $row['employee_id']);
    }
    if (!$employee && !empty($row['email'])) {
        foreach (store()->list('employees', ['email' => $row['email']]) as $e) {
            if (strcasecmp((string) ($e['email'] ?? ''), (string) $row['email']) === 0) { $employee = $e; break; }
        }
    }
    // An inactive employee record must never be able to sign in, even if the
    // login account's status was not updated.
    if ($employee && strtolower((string) ($employee['status'] ?? 'Active')) === 'inactive') {
        return ['ok' => false, 'message' => 'Your employee account is inactive. Contact an administrator.', 'user' => null];
    }

    $sessionUser = [
        'id'                 => (string) $row['id'],
        'name'               => (string) ($employee['full_name'] ?? $row['name']),
        'email'              => (string) $row['email'],
        'role'               => in_array($role, ['super_admin', 'admin', 'employee'], true) ? $role : 'employee',
        'roles'              => [$role],
        'account_table'      => (string) ($row['_account_table'] ?? Store::accountTable($role)),
        'employee_record_id' => $employee['id'] ?? null,
        'employee_id'        => (string) ($employee['employee_id'] ?? ''),
    ];

    session_regenerate_id(true);
    $_SESSION['user'] = $sessionUser;
    return ['ok' => true, 'message' => '', 'user' => $sessionUser];
}

/** Clear the session completely; optionally show a message on the login screen. */
function logout_user(?string $message = null): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    if ($message !== null) {
        session_start();
        flash('error', $message);
    }
}

/** Resolve the linked employee record for a user/employee account row. */
function linked_employee_for_account(array $row): ?array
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

/**
 * Verify the signed-in account is still active on every request.
 * Inactive employees are logged out immediately before any data is read/written.
 */
function enforce_active_session(): void
{
    $u = current_user();
    if (!$u) return;
    try {
        $table = (string) ($u['account_table'] ?? Store::accountTable((string) ($u['role'] ?? 'employee')));
        $row = store()->get($table, (string) ($u['id'] ?? ''));
        if (!$row || strtolower((string) ($row['status'] ?? '')) !== 'active') {
            logout_user('Your account is inactive. You have been logged out. Contact an administrator.');
            redirect('login');
        }
        if (($u['role'] ?? '') === 'employee') {
            $emp = !empty($u['employee_record_id']) ? store()->get('employees', $u['employee_record_id']) : null;
            $emp = $emp ?: linked_employee_for_account($row);
            if ($emp && strtolower((string) ($emp['status'] ?? 'Active')) === 'inactive') {
                logout_user('Your employee account is inactive. You have been logged out. Contact an administrator.');
                redirect('login');
            }
        }
    } catch (Throwable $e) {
        // Do not apply permissions from an account we could not verify on this request.
        $GLOBALS['session_validation_failed'] = true;
        if (!($e instanceof DatabaseUnavailableException)) {
            error_log('UHSAF session validation failed: ' . $e->getMessage());
        }
    }
}

function role_label(string $r): string
{
    return match ($r) {
        'super_admin' => 'Super Admin',
        'admin'       => 'Admin',
        'employee'    => 'Employee',
        default       => 'Guest',
    };
}

function change_account_password(string $account, string $current, string $new): array
{
    $row = store()->findUserByAccount($account);
    if (!$row || !password_verify($current, (string) $row['password_hash'])) {
        return ['ok' => false, 'message' => 'Current password is incorrect.'];
    }
    $table = (string) ($row['_account_table'] ?? Store::accountTable((string) $row['role']));
    store()->update($table, $row['id'], ['password_hash' => password_hash($new, PASSWORD_DEFAULT)]);
    return ['ok' => true, 'message' => 'Password updated successfully.'];
}
