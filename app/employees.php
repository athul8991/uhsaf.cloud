<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_admin();

$error = '';
if (is_post()) {
    verify_csrf();
    $action = (string) post('action', 'save');
    try {
        if ($action === 'delete' && is_super()) {
            foreach (store()->list('users') as $u) {
                if ((string) ($u['employee_id'] ?? '') === (string) post('id')) {
                    store()->destroy('users', $u['id']);
                }
            }
            noco()->destroy('employees', post('id'));
            flash('success', 'Employee deleted.');
            redirect('employees');
        }
        $data = [
            'full_name'    => trim((string) post('full_name', '')),
            'employee_id'  => trim((string) post('employee_id', '')),
            'email'        => trim((string) post('email', '')),
            'phone'        => trim((string) post('phone', '')),
            'joining_date' => trim((string) post('joining_date', '')) ?: null,
            'status'       => trim((string) post('status', 'Active')),
        ];
        if ($data['full_name'] === '') throw new RuntimeException('Full name is required.');
        $id = (string) post('id', '');
        $password = (string) post('password', '');
        $passwordConfirm = (string) post('password_confirm', '');
        $username = trim((string) post('username', ''));
        if ($password !== '' || $passwordConfirm !== '') {
            if (strlen($password) < 6) throw new RuntimeException('Password must be at least 6 characters.');
            if ($password !== $passwordConfirm) throw new RuntimeException('Passwords do not match.');
        }

        if ($id !== '') {
            noco()->update('employees', $id, $data);
            // Keep the portal login status in sync: inactive employees cannot sign in.
            $accountStatus = strcasecmp($data['status'], 'Inactive') === 0 ? 'Inactive' : 'Active';
            $existing = null;
            foreach (store()->list('users') as $u) {
                if ((string) ($u['employee_id'] ?? '') === (string) $id ||
                    ($data['email'] !== '' && strcasecmp((string) ($u['email'] ?? ''), $data['email']) === 0)) {
                    $existing = $u; break;
                }
            }
            $accountPatch = ['status' => $accountStatus];
            if ($password !== '') {
                if (strlen($password) < 6) throw new RuntimeException('Password must be at least 6 characters.');
                $accountPatch['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                $accountPatch['name'] = $data['full_name'];
                if ($data['email'] !== '') $accountPatch['email'] = $data['email'];
                if ($username !== '') $accountPatch['username'] = $username;
            }
            if ($existing) {
                store()->update('users', $existing['id'], $accountPatch);
            } elseif ($password !== '') {
                if ($data['email'] === '' && $username === '') throw new RuntimeException('Email or username is required to create employee login.');
                $login = $data['email'] !== '' ? $data['email'] : $username;
                if (store()->findUserByAccount($login)) throw new RuntimeException('An account with that email/username already exists.');
                store()->create('users', [
                    'name' => $data['full_name'],
                    'email' => $data['email'] ?: ($username . '@uhsaf.local'),
                    'username' => $username ?: null,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'role' => 'employee',
                    'employee_id' => (int) $id,
                    'status' => $accountStatus,
                ]);
            }
            flash('success', $password !== '' ? 'Employee updated and login password reset.' : 'Employee updated.');
        } else {
            $created = noco()->create('employees', $data);
            $newId = (string) ($created['id'] ?? '');
            if ($password !== '') {
                if (strlen($password) < 6) throw new RuntimeException('Password must be at least 6 characters.');
                $accountEmail = $data['email'];
                if ($accountEmail === '' && $username === '') throw new RuntimeException('Email or username is required to create employee login.');
                $login = $accountEmail !== '' ? $accountEmail : $username;
                if (store()->findUserByAccount($login)) throw new RuntimeException('An account with that email/username already exists.');
                store()->create('users', [
                    'name' => $data['full_name'],
                    'email' => $accountEmail ?: ($username . '@uhsaf.local'),
                    'username' => $username ?: null,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'role' => 'employee',
                    'employee_id' => $newId !== '' ? (int) $newId : null,
                    'status' => strcasecmp($data['status'], 'Inactive') === 0 ? 'Inactive' : 'Active',
                ]);
                flash('success', 'Employee added with login account.');
            } else {
                flash('success', 'Employee added.');
            }
        }
        redirect('employees');
    } catch (Throwable $e) { $error = $e->getMessage(); }
}

$rows = safe_list('employees');
$q = strtolower(trim((string) get_param('q', '')));
// card data (from full table, not filtered)
$allEmployees = $rows;
$totalEmployees = count($allEmployees);
$today = date('Y-m-d');

// Employees on leave today (approved/pending, unique by employee)
$leaveEmpKeys = [];
foreach (safe_list('leaves') as $l) {
    $status = strtolower((string) ($l['status'] ?? ''));
    if (!in_array($status, ['approved', 'pending'], true)) continue;
    $from = substr((string) ($l['from_date'] ?? ''), 0, 10);
    $to = substr((string) ($l['to_date'] ?? $l['from_date'] ?? ''), 0, 10);
    if ($from === '') continue;
    if ($to === '') $to = $from;
    if ($today < $from || $today > $to) continue;
    $key = strtolower(trim((string) ($l['employee_id'] ?? ($l['employee_record_id'] ?? (string) ($l['id'] ?? '')))));
    if ($key !== '') $leaveEmpKeys[$key] = true;
}
$onLeaveToday = count($leaveEmpKeys);

// Employees checked in today (unique by employee)
$checkedInTodayKeys = [];
foreach (safe_list('attendance') as $a) {
    if (substr((string) ($a['date'] ?? ''), 0, 10) !== $today) continue;
    $st = strtolower((string) ($a['status'] ?? ''));
    if (!in_array($st, ['checked in', 'checked_in', 'checked out', 'checked_out', 'active'], true)) continue;
    $key = strtolower(trim((string) ($a['employee_record_id'] ?? ($a['marketing_employee']['id'] ?? ($a['employee_id'] ?? '')))));
    if ($key !== '') $checkedInTodayKeys[$key] = true;
}
$checkedInToday = count($checkedInTodayKeys);

$empStats = [
    ['label' => 'Total Employees', 'num' => $totalEmployees, 'ico' => '♣', 'cls' => 'saffron'],
    ['label' => 'On Leave Today', 'num' => $onLeaveToday, 'ico' => '☘', 'cls' => ''],
    ['label' => 'Checked In Today', 'num' => $checkedInToday, 'ico' => '◷', 'cls' => 'green'],
];

$allRows = $rows;
if ($q !== '') {
    $rows = array_values(array_filter($rows, fn($e) =>
        str_contains(strtolower((string) ($e['full_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($e['employee_id'] ?? '')), $q) ||
        str_contains(strtolower((string) ($e['email'] ?? '')), $q) ||
        str_contains(strtolower((string) ($e['phone'] ?? '')), $q) ||
        str_contains(strtolower((string) ($e['status'] ?? '')), $q)
    ));
}
$editing = null;
$editingUser = null;
if (get_param('edit')) {
    foreach (safe_list('employees') as $r) if ((string) $r['id'] === (string) get_param('edit')) { $editing = $r; break; }
    if ($editing) {
        foreach (store()->list('users') as $u) {
            if ((string) ($u['employee_id'] ?? '') === (string) $editing['id']) { $editingUser = $u; break; }
        }
    }
}

render_header('Employees', 'employees');
?>
<div class="page-head">
  <div><h1>Employees</h1><div class="sub"><?= count($rows) ?> employee records</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>Refresh</button>
    <button class="btn primary" type="button" onclick="openModal('emp-modal')">+ Add Employee</button>
  </div>
</div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>

<div class="stats">
<?php foreach ($empStats as $s): ?>
  <div class="card tilt stat <?= h($s['cls']) ?>">
    <div class="icon"><?= $s['ico'] ?></div>
    <div><div class="num"><?= (int) $s['num'] ?></div><div class="lbl"><?= h($s['label']) ?></div></div>
  </div>
<?php endforeach; ?>
</div>

<form class="search-bar" method="get" action="<?= h(page_url('employees')) ?>">
  <input type="search" name="q" list="employees-suggestions" autocomplete="off" placeholder="Search name, code, email..." value="<?= h(get_param('q', '')) ?>">
  <?php suggestions_datalist($allRows, ['employee_id', 'full_name', 'email', 'phone', 'status'], 'employees-suggestions'); ?>
  <button class="btn blue sm" type="submit">Search</button>
  <a class="btn ghost sm" href="<?= h(page_url('employees')) ?>">Clear</a>
</form>

<div class="table-wrap">
<?php if (!$rows): ?><div class="empty"><span class="em-ico">*</span>No employees found.</div><?php else: ?>
  <table>
    <thead><tr><th>Code</th><th>Name</th><th>Email</th><th>Phone</th><th>Joining</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $e): ?>
      <tr>
        <td><strong><?= h($e['employee_id'] ?: '-') ?></strong></td>
        <td><?= h($e['full_name'] ?: '-') ?></td>
        <td><?= h($e['email'] ?: '-') ?></td>
        <td><?= h($e['phone'] ?: '-') ?></td>
        <td><?= h(fmt_date($e['joining_date'] ?? null)) ?></td>
        <td><?= badge($e['status'] ?? 'Active') ?></td>
        <td class="row-actions">
          <a class="btn sm ghost" href="<?= h(page_url('employees', ['edit' => $e['id']])) ?>">Edit</a>
          <a class="btn sm ghost" href="<?= h(page_url('employees', ['edit' => $e['id'], 'reset' => 1])) ?>">Reset Password</a>
          <?php if (is_super()): ?>
            <form method="post" action="<?= h(page_url('employees')) ?>" onsubmit="return confirm('Delete this employee?')">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= h($e['id']) ?>">
              <button class="btn sm danger" type="submit">Delete</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<div class="modal-backdrop" id="emp-modal" <?= $editing || get_param('new') === '1' || is_post() ? '' : 'hidden' ?>>
  <div class="modal">
    <header><h3><?= $editing ? 'Edit Employee' : 'Add Employee' ?></h3><button class="btn ghost sm" type="button" data-close-modal="emp-modal">X</button></header>
    <form method="post" action="<?= h(page_url('employees')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <?php if ($editing): ?><input type="hidden" name="id" value="<?= h($editing['id']) ?>"><?php endif; ?>
      <div class="body"><div class="form-grid">
        <label class="field">Full name <input name="full_name" required value="<?= h($editing['full_name'] ?? '') ?>"></label>
        <label class="field">Employee ID <input name="employee_id" placeholder="UHSAF001" value="<?= h($editing['employee_id'] ?? '') ?>"></label>
        <label class="field">Email <input name="email" type="email" value="<?= h($editing['email'] ?? '') ?>"></label>
        <label class="field">Phone <input name="phone" value="<?= h($editing['phone'] ?? '') ?>"></label>
        <label class="field">Joining date <input name="joining_date" type="date" value="<?= h(substr((string) ($editing['joining_date'] ?? ''), 0, 10)) ?>"></label>
        <label class="field">Status <select name="status">
          <?php foreach (['Active', 'Inactive', 'On Leave'] as $s): ?>
            <option <?= (($editing['status'] ?? 'Active') === $s) ? 'selected' : '' ?>><?= $s ?></option>
          <?php endforeach; ?>
        </select></label>
        <div class="field full" style="margin-top:4px;color:var(--text-muted);font-size:12px">Employee login / reset password (optional). Enter a new password to create or reset the portal login for this employee; leave blank to keep the current password.</div>
        <label class="field">Login username <input name="username" value="<?= h($editingUser['username'] ?? '') ?>" placeholder="optional"></label>
        <label class="field">New portal password <input name="password" id="emp-new-password" type="password" minlength="6" autocomplete="new-password" placeholder="<?= $editingUser ? 'Leave blank to keep current' : 'Set employee password' ?>"></label>
        <label class="field">Confirm new password <input name="password_confirm" type="password" minlength="6" autocomplete="new-password" placeholder="Re-enter new password"></label>
      </div></div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="emp-modal">Cancel</button>
        <button class="btn primary" type="submit"><?= $editing && get_param('reset') ? 'Reset Password' : 'Save Employee' ?></button>
      </footer>
    </form>
  </div>
</div>
<?php if ($editing && get_param('reset')): ?>
<script>document.addEventListener('DOMContentLoaded', function(){ var el = document.getElementById('emp-new-password'); if (el) el.focus(); });</script>
<?php endif; ?>
<?php render_footer(); ?>
