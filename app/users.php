<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_super();

$error = '';
if (is_post()) {
    verify_csrf();
    try {
        $action = (string) post('action', 'create');
        if ($action === 'create') {
            $email = trim((string) post('email', ''));
            $name = trim((string) post('name', ''));
            $password = (string) post('password', '');
            if ($email === '' || $name === '') throw new RuntimeException('Name and email are required.');
            if (strlen($password) < 6) throw new RuntimeException('Password must be at least 6 characters.');
            if (store()->findUserByAccount($email)) throw new RuntimeException('An account with that email already exists.');
            $username = trim((string) post('username', '')) ?: null;
            if ($username !== null && store()->findUserByAccount($username)) throw new RuntimeException('An account with that username already exists.');
            store()->createAccount('admin', [
                'name' => $name,
                'email' => $email,
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'status' => in_array(post('status', 'Active'), ['Active', 'Inactive'], true) ? post('status') : 'Active',
            ]);
            flash('success', 'Admin account created.');
        } elseif ($action === 'update') {
            $id = (string) post('id');
            $patch = [];
            if (in_array((string) post('status', ''), ['Active', 'Inactive'], true)) $patch['status'] = post('status');
            $password = (string) post('password', '');
            $confirm = (string) post('password_confirm', '');
            if ($password !== '' || $confirm !== '') {
                if (strlen($password) < 6) throw new RuntimeException('Password must be at least 6 characters.');
                if ($password !== $confirm) throw new RuntimeException('Passwords do not match.');
                $patch['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            }
            if ($patch) store()->update('admins', $id, $patch);
            flash('success', $password !== '' ? 'Admin password reset.' : 'Admin account updated.');
        } elseif ($action === 'delete') {
            store()->destroy('admins', post('id'));
            flash('success', 'Admin account deleted.');
        }
        redirect('users');
    } catch (Throwable $e) { $error = $e->getMessage(); }
}

$admins = store()->list('admins');
$editing = null;
if (get_param('edit')) {
    foreach ($admins as $u) {
        if ((string) $u['id'] === (string) get_param('edit')) { $editing = $u; break; }
    }
}

render_header('Admin Accounts', 'users');
?>
<div class="page-head">
  <div>
    <h1>Admin Accounts</h1>
    <div class="sub">Super Admin only · Register and manage Admin accounts</div>
  </div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button>
    <button class="btn primary" type="button" onclick="openModal('user-modal')">+ Register Admin</button>
  </div>
</div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>

<div class="table-wrap">
<?php if (!$admins): ?><div class="empty"><span class="em-ico">⚙</span>No admin accounts yet. Register the first admin.</div><?php else: ?>
  <table>
    <thead><tr><th>ID</th><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($admins as $u): ?>
      <tr>
        <td><?= h($u['id']) ?></td>
        <td><strong><?= h($u['name'] ?: '—') ?></strong></td>
        <td><?= h($u['username'] ?: '—') ?></td>
        <td><?= h($u['email'] ?: '—') ?></td>
        <td><?= badge('Admin') ?></td>
        <td><?= badge($u['status'] ?? 'Active') ?></td>
        <td class="row-actions">
          <a class="btn sm ghost" href="<?= h(page_url('users', ['edit' => $u['id']])) ?>">Edit</a>
          <a class="btn sm ghost" href="<?= h(page_url('users', ['edit' => $u['id'], 'reset' => 1])) ?>">Reset Password</a>
          <form method="post" action="<?= h(page_url('users')) ?>" onsubmit="return confirm('Delete this admin account?')">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= h($u['id']) ?>">
            <button class="btn sm danger" type="submit">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<div class="modal-backdrop" id="user-modal" <?= $editing || is_post() ? '' : 'hidden' ?>>
  <div class="modal">
    <header><h3><?= $editing ? 'Edit Admin Account' : 'Register Admin' ?></h3><button class="btn ghost sm" type="button" data-close-modal="user-modal">✕</button></header>
    <form method="post" action="<?= h(page_url('users')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
      <?php if ($editing): ?><input type="hidden" name="id" value="<?= h($editing['id']) ?>"><?php endif; ?>
      <div class="body"><div class="form-grid">
        <?php if (!$editing): ?>
          <label class="field">Full name <input name="name" required></label>
          <label class="field">Username <input name="username"></label>
          <label class="field">Email <input name="email" type="email" required></label>
          <label class="field">Password <input name="password" type="password" minlength="6" required></label>
        <?php else: ?>
          <label class="field">Name <input value="<?= h($editing['name']) ?>" disabled></label>
          <label class="field">Email <input value="<?= h($editing['email']) ?>" disabled></label>
          <div class="field full" style="margin-top:4px;color:var(--text-muted);font-size:12px">Reset password (optional) — leave blank to keep the current password.</div>
          <label class="field">New password <input name="password" id="admin-new-password" type="password" minlength="6" autocomplete="new-password" placeholder="Enter new password"></label>
          <label class="field">Confirm new password <input name="password_confirm" type="password" minlength="6" autocomplete="new-password" placeholder="Re-enter new password"></label>
        <?php endif; ?>
        <label class="field">Status
          <select name="status">
            <?php foreach (['Active', 'Inactive'] as $s): ?><option <?= (($editing['status'] ?? 'Active') === $s) ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
          </select>
        </label>
      </div></div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="user-modal">Cancel</button>
        <button class="btn primary" type="submit"><?= $editing ? (get_param('reset') ? 'Reset Password' : 'Save Changes') : 'Create Admin Account' ?></button>
      </footer>
    </form>
  </div>
</div>
<?php if ($editing && get_param('reset')): ?>
<script>document.addEventListener('DOMContentLoaded', function(){ var el = document.getElementById('admin-new-password'); if (el) el.focus(); });</script>
<?php endif; ?>
<?php render_footer(); ?>
