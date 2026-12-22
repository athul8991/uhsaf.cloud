<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_login();

$u = current_user();
$error = '';
if (is_post()) {
    verify_csrf();
    $current = (string) post('current_password', '');
    $new = (string) post('new_password', '');
    $confirm = (string) post('confirm_password', '');
    if (strlen($new) < 6) $error = 'New password must be at least 6 characters.';
    elseif ($new !== $confirm) $error = 'New passwords do not match.';
    else {
        $account = $u['email'] ?: $u['name'];
        $res = change_account_password($account, $current, $new);
        if ($res['ok']) flash('success', $res['message']);
        else $error = $res['message'];
    }
}

$emp = my_employee_record_id() ? noco()->get('employees', my_employee_record_id()) : null;

render_header('Profile', 'profile.php');
?>
<div class="page-head">
  <div><h1>Profile</h1><div class="sub">Your UHSAF account &amp; password</div></div>
</div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>

<div class="grid-2">
  <section class="card">
    <h2><span class="accent"></span>Account</h2>
    <div style="display:grid;gap:10px;font-size:13.5px">
      <div>Name: <strong><?= h(my_name()) ?></strong></div>
      <div>Email: <strong><?= h($u['email'] ?: '—') ?></strong></div>
      <div>Portal role: <strong><?= h(role_label(role())) ?></strong></div>
      <div>Employee code: <strong><?= h(my_employee_code() ?: '—') ?></strong></div>
      <div>Account ID: <strong><?= h($u['id'] ?? '—') ?></strong></div>
      <div>Account status: <strong><?= badge('Active') ?></strong></div>
    </div>
    <?php if ($emp): ?>
      <hr style="border:0;border-top:1px solid var(--divider);margin:16px 0">
      <h2><span class="accent"></span>Linked Employee Record</h2>
      <div style="display:grid;gap:8px;font-size:13px">
        <div>Full name: <strong><?= h($emp['full_name'] ?: '—') ?></strong></div>
        <div>Department: <strong><?= h($emp['department_name'] ?: '—') ?></strong></div>
        <div>Designation: <strong><?= h($emp['designation_name'] ?: '—') ?></strong></div>
        <div>Phone: <strong><?= h($emp['phone'] ?: '—') ?></strong></div>
        <div>Status: <?= badge($emp['status'] ?? 'Active') ?></div>
      </div>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2><span class="accent"></span>Change Password</h2>
    <form method="post" action="<?= h(page_url('profile.php')) ?>" style="display:grid;gap:13px">
      <?= csrf_field() ?>
      <label class="field">Current password <input name="current_password" type="password" required></label>
      <label class="field">New password <input name="new_password" type="password" minlength="6" required></label>
      <label class="field">Confirm new password <input name="confirm_password" type="password" minlength="6" required></label>
      <button class="btn primary" type="submit" style="justify-self:start">Update Password</button>
    </form>
  </section>
</div>
<?php render_footer(); ?>
