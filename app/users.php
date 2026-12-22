<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_super();

$ROLE_TABLES = [
    'super_admin' => 'super_admins',
    'admin'       => 'admins',
    'employee'    => 'users',
];

$error = '';
if (is_post()) {
    verify_csrf();
    try {
        $action = (string) post('action', 'create');
        if ($action === 'create') {
            $email = trim((string) post('email', ''));
            $name = trim((string) post('name', ''));
            $password = (string) post('password', '');
            $role = (string) post('role', 'employee');
            if ($email === '' || $name === '') throw new RuntimeException('Name and email are required.');
            if (strlen($password) < 6) throw new RuntimeException('Password must be at least 6 characters.');
            if (!isset($ROLE_TABLES[$role])) throw new RuntimeException('Invalid account type.');
            if (store()->findUserByAccount($email)) throw new RuntimeException('An account with that email already exists.');
            $username = trim((string) post('username', '')) ?: null;
            if ($username !== null && store()->findUserByAccount($username)) throw new RuntimeException('An account with that username already exists.');
            store()->createAccount($role, [
                'name' => $name, 'email' => $email, 'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'status' => in_array(post('status', 'Active'), ['Active', 'Inactive'], true) ? post('status') : 'Active',
            ] + ($role === 'employee' ? ['employee_id' => post('employee_id', '') !== '' ? (int) post('employee_id') : null] : []));
            flash('success', 'Account created in ' . $ROLE_TABLES[$role] . '.');
        } elseif ($action === 'update') {
            $table = (string) post('account_table', '');
            $role = array_search($table, $ROLE_TABLES, true);
            if ($role === false) throw new RuntimeException('Invalid account table.');
            $patch = [];
            if (in_array((string) post('status', ''), ['Active', 'Inactive'], true)) $patch['status'] = post('status');
            if ($role === 'employee' && post('employee_id', null) !== null) {
                $patch['employee_id'] = post('employee_id') !== '' ? (int) post('employee_id') : null;
            }
            if ($patch) store()->update($table, post('id'), $patch);
            flash('success', 'Account updated.');
        } elseif ($action === 'delete') {
            $table = (string) post('account_table', '');
            $role = array_search($table, $ROLE_TABLES, true);
            if ($role === false) throw new RuntimeException('Invalid account table.');
            $id = (string) post('id');
            if ($id === (string) current_user()['id'] && $table === (current_user()['account_table'] ?? '')) {
                throw new RuntimeException('You cannot delete your own account.');
            }
            if ($table === 'super_admins' && count(store()->list('super_admins')) <= 1) {
                throw new RuntimeException('At least one Super Admin account is required.');
            }
            store()->destroy($table, $id);
            flash('success', 'Account deleted from ' . $table . '.');
        }
        redirect('app/users.php');
    } catch (Throwable $e) { $error = $e->getMessage(); }
}

$users = array_merge(
    store()->list('super_admins'),
    store()->list('admins'),
    store()->list('users')
);
$employees = safe_list('employees');
$empMap = [];
foreach ($employees as $e) $empMap[(string) $e['id']] = $e;

$editing = null;
if (get_param('edit')) {
    foreach ($users as $u) {
        if ((string) $u['id'] === (string) get_param('edit') && (string) $u['_account_table'] === (string) get_param('table')) {
            $editing = $u; break;
        }
    }
}

render_header('Users & Roles', 'users.php');
?>
<div class="page-head">
  <div><h1>Users &amp; Roles</h1><div class="sub">Super Admin · Separate account tables: <code>super_admins</code>, <code>admins</code>, <code>users</code> (employees)</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button>
    <button class="btn primary" type="button" onclick="openModal('user-modal')">+ Create Account</button>
  </div>
</div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>

<div class="table-wrap">
<?php if (!$users): ?><div class="empty"><span class="em-ico">⚙</span>No accounts found.</div><?php else: ?>
  <table>
    <thead><tr><th>ID</th><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>Table</th><th>Linked Employee</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($users as $u):
        $emp = ($u['role'] === 'employee' && !empty($u['employee_id'])) ? ($empMap[(string) $u['employee_id']] ?? null) : null;
    ?>
      <tr>
        <td><?= h($u['id']) ?></td>
        <td><strong><?= h($u['name'] ?: '—') ?></strong></td>
        <td><?= h($u['username'] ?: '—') ?></td>
        <td><?= h($u['email'] ?: '—') ?></td>
        <td><?= badge(role_label((string) $u['role'])) ?></td>
        <td><code><?= h($u['_account_table']) ?></code></td>
        <td><?= $emp ? h(($emp['full_name'] ?? '') . ' (' . ($emp['employee_id'] ?? $emp['id']) . ')') : '—' ?></td>
        <td><?= badge($u['status'] ?? 'Active') ?></td>
        <td class="row-actions">
          <a class="btn sm ghost" href="<?= h(page_url('users.php', ['edit' => $u['id'], 'table' => $u['_account_table']])) ?>">Edit</a>
          <?php if (!((string) $u['id'] === (string) current_user()['id'] && $u['_account_table'] === (current_user()['account_table'] ?? ''))): ?>
            <form method="post" action="<?= h(page_url('users.php')) ?>" onsubmit="return confirm('Delete this account?')">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= h($u['id']) ?>">
              <input type="hidden" name="account_table" value="<?= h($u['_account_table']) ?>">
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

<div class="modal-backdrop" id="user-modal" <?= $editing || is_post() ? '' : 'hidden' ?>>
  <div class="modal">
    <header><h3><?= $editing ? 'Edit Account' : 'Create Account' ?></h3><button class="btn ghost sm" type="button" data-close-modal="user-modal">✕</button></header>
    <form method="post" action="<?= h(page_url('users.php')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
      <?php if ($editing): ?>
        <input type="hidden" name="id" value="<?= h($editing['id']) ?>">
        <input type="hidden" name="account_table" value="<?= h($editing['_account_table']) ?>">
      <?php endif; ?>
      <div class="body"><div class="form-grid">
        <?php if (!$editing): ?>
          <label class="field">Account type (table)
            <select name="role" id="account-role">
              <option value="super_admin">Super Admin → super_admins</option>
              <option value="admin">Admin → admins</option>
              <option value="employee" selected>Employee → users</option>
            </select>
          </label>
          <label class="field">Full name <input name="name" required></label>
          <label class="field">Username <input name="username"></label>
          <label class="field">Email <input name="email" type="email" required></label>
          <label class="field">Password <input name="password" type="password" minlength="6" required></label>
          <label class="field full" id="linked-employee-field">Linked employee
            <select name="employee_id">
              <option value="">— None —</option>
              <?php foreach ($employees as $e): ?>
                <option value="<?= h($e['id']) ?>"><?= h(($e['full_name'] ?? 'Unnamed') . ' (' . ($e['employee_id'] ?? $e['id']) . ')') ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        <?php else: ?>
          <label class="field">Account type <input value="<?= h(role_label((string) $editing['role'])) ?> (<?= h($editing['_account_table']) ?>)" disabled></label>
          <label class="field">Name <input value="<?= h($editing['name']) ?>" disabled></label>
          <label class="field">Email <input value="<?= h($editing['email']) ?>" disabled></label>
        <?php endif; ?>
        <label class="field">Status
          <select name="status">
            <?php foreach (['Active', 'Inactive'] as $s): ?><option <?= (($editing['status'] ?? 'Active') === $s) ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
          </select>
        </label>
        <?php if ($editing && $editing['role'] === 'employee'): ?>
          <label class="field full">Linked employee
            <select name="employee_id">
              <option value="">— None —</option>
              <?php foreach ($employees as $e): ?>
                <option value="<?= h($e['id']) ?>" <?= (string) ($editing['employee_id'] ?? '') === (string) $e['id'] ? 'selected' : '' ?>>
                  <?= h(($e['full_name'] ?? 'Unnamed') . ' (' . ($e['employee_id'] ?? $e['id']) . ')') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
        <?php endif; ?>
      </div></div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="user-modal">Cancel</button>
        <button class="btn primary" type="submit"><?= $editing ? 'Save Changes' : 'Create Account' ?></button>
      </footer>
    </form>
  </div>
</div>
<script>
(function(){
  var sel = document.getElementById('account-role');
  var emp = document.getElementById('linked-employee-field');
  if (!sel || !emp) return;
  function sync(){ emp.style.display = sel.value === 'employee' ? '' : 'none'; }
  sel.addEventListener('change', sync); sync();
})();
</script>
<?php render_footer(); ?>
