<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_login();

$u = current_user();
$error = '';
$photoError = '';
if (is_post()) {
    verify_csrf();
    $action = (string) post('action', '');
    $hasPhoto = isset($_FILES['profile_image']) && (int) ($_FILES['profile_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if ($action === 'update_photo' || ($hasPhoto && $action !== 'change_password')) {
        $empId = my_employee_record_id();
        if (!$empId) {
            $photoError = 'Profile photo is available for employee accounts only.';
        } else {
            try {
                $path = save_uploaded_document(
                    'profile_image',
                    ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
                    5 * 1024 * 1024,
                    'profile'
                );
                if ($path === null) {
                    $photoError = 'Please select a profile photo.';
                } else {
                    $oldPhoto = '';
                    try {
                        $empRow = store()->get('employees', $empId) ?? [];
                        $oldPhoto = public_file_url($empRow['profile_image'] ?? '');
                        store()->update('employees', $empId, ['profile_image' => $path]);
                        $_SESSION['user']['profile_image'] = $path;
                        if ($oldPhoto !== '' && $oldPhoto !== public_file_url($path)) {
                            delete_public_upload($oldPhoto);
                        }
                        flash('success', 'Profile photo updated.');
                        redirect('profile');
                    } catch (Throwable $e) {
                        delete_public_upload($path); // remove newly uploaded file if DB update fails
                        $msg = $e->getMessage();
                        if (stripos($msg, 'profile_image') !== false && stripos($msg, 'Unknown column') !== false) {
                            $photoError = "Database table `employees` is missing the `profile_image` column. Run this in phpMyAdmin: ALTER TABLE `employees` ADD COLUMN profile_image VARCHAR(255) DEFAULT NULL;";
                        } else {
                            throw $e;
                        }
                    }
                }
            } catch (Throwable $e) {
                $photoError = $e->getMessage();
            }
        }
    } else {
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
}

$emp = my_employee_record_id() ? store()->get('employees', my_employee_record_id()) : null;
$profileSrc = $emp ? public_file_url($emp['profile_image'] ?? '') : '';
$canChangePhoto = $emp !== null;

render_header('Profile', 'profile');
?>
<div class="page-head">
  <div><h1>Profile</h1><div class="sub">Your UHSAF account, photo &amp; password</div></div>
</div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>
<?php if ($photoError): ?><div class="alert error"><?= h($photoError) ?></div><?php endif; ?>

<div class="grid-2">
  <section class="card">
    <h2><span class="accent"></span>Account</h2>
    <div style="display:flex;gap:16px;align-items:flex-start;margin-bottom:14px">
      <?php if ($canChangePhoto): ?>
      <label for="profile_image_input" title="Change profile photo" style="position:relative;width:84px;height:84px;flex:0 0 84px;cursor:pointer;display:block">
      <?php else: ?>
      <div style="position:relative;width:84px;height:84px;flex:0 0 84px">
      <?php endif; ?>
        <?php if ($profileSrc !== ''): ?>
          <img src="<?= h($profileSrc) ?>" alt="Profile" style="width:84px;height:84px;border-radius:16px;object-fit:cover;border:1px solid var(--line);background:#fff;display:block">
        <?php else: ?>
          <div style="width:84px;height:84px;border-radius:16px;display:flex;align-items:center;justify-content:center;background:rgba(15,118,110,.12);color:#0f766e;font-weight:700;font-size:28px;border:1px solid var(--line)">
            <?= h(strtoupper(u_substr(my_name(), 0, 1) ?: 'U')) ?>
          </div>
        <?php endif; ?>
        <?php if ($canChangePhoto): ?><span style="position:absolute;right:-6px;bottom:-6px;width:28px;height:28px;border-radius:999px;background:var(--brand,#0f766e);color:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;border:2px solid var(--surface,#fff);box-shadow:0 2px 6px rgba(0,0,0,.18)">&#128247;</span><?php endif; ?>
      <?php if ($canChangePhoto): ?></label><?php else: ?></div><?php endif; ?>
      <div style="display:grid;gap:8px;font-size:13.5px">
        <div>Name: <strong><?= h(my_name()) ?></strong></div>
        <div>Email: <strong><?= h($u['email'] ?: '-') ?></strong></div>
        <div>Portal role: <strong><?= h(role_label(role())) ?></strong></div>
        <div>Employee code: <strong><?= h(my_employee_code() ?: '-') ?></strong></div>
        <div>Account status: <strong><?= badge('Active') ?></strong></div>
      </div>
    </div>

    <?php if ($canChangePhoto): ?>
    <hr style="border:0;border-top:1px solid var(--divider);margin:16px 0">
    <h2><span class="accent"></span>Change Profile Photo</h2>
    <form method="post" action="<?= h(page_url('profile')) ?>" enctype="multipart/form-data" style="display:grid;gap:12px" id="profile-photo-form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_photo">
      <label class="field">Click the profile image above, or choose a file (JPG, PNG, WEBP or GIF, max 5 MB)
        <input id="profile_image_input" name="profile_image" type="file" accept="image/jpeg,image/png,image/webp,image/gif" required onchange="if(this.files.length){this.form.submit();}">
      </label>
      <button class="btn primary" type="submit" style="justify-self:start">Upload Photo</button>
    </form>
    <?php endif; ?>

    <?php if ($emp): ?>
      <hr style="border:0;border-top:1px solid var(--divider);margin:16px 0">
      <h2><span class="accent"></span>Linked Employee Record</h2>
      <div style="display:grid;gap:8px;font-size:13px">
        <div>Full name: <strong><?= h($emp['full_name'] ?: '-') ?></strong></div>
        <div>Department: <strong><?= h($emp['department_name'] ?: '-') ?></strong></div>
        <div>Designation: <strong><?= h($emp['designation_name'] ?: '-') ?></strong></div>
        <div>Phone: <strong><?= h($emp['phone'] ?: '-') ?></strong></div>
        <div>Status: <?= badge($emp['status'] ?? 'Active') ?></div>
        <div>Background verification: <?= badge($emp['background_verification'] ?? 'Pending') ?></div>
      </div>

      <hr style="border:0;border-top:1px solid var(--divider);margin:16px 0">
      <h2><span class="accent"></span>My Documents</h2>
      <div style="display:grid;gap:10px;font-size:13px">
        <?php
          $docs = [
            'Aadhaar' => public_file_url($emp['aadhaar_file'] ?? ''),
            'PAN' => public_file_url($emp['pan_file'] ?? ''),
          ];
          foreach ($docs as $label => $url):
            $view = $url !== '' ? page_url('download') . '?file=' . rawurlencode($url) : '';
            $dl = $view !== '' ? $view . '&download=1' : '';
        ?>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
            <strong><?= h($label) ?></strong>
            <div>
              <?php if ($view !== ''): ?>
                <a class="btn sm ghost" href="<?= h($view) ?>" target="_blank" rel="noopener">View</a>
                <a class="btn sm blue" href="<?= h($dl) ?>">Download</a>
              <?php else: ?>
                <span style="color:var(--text-muted)">Not uploaded</span>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
        <?php $certs = employee_certificate_items($emp['certificate_file'] ?? null); ?>
        <?php if (!$certs): ?>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
            <strong>Certificates</strong><span style="color:var(--text-muted)">Not uploaded</span>
          </div>
        <?php else: foreach ($certs as $cert):
          $curl = (string) ($cert['file'] ?? '');
          $view = $curl !== '' ? page_url('download') . '?file=' . rawurlencode($curl) : '';
          $dl = $view !== '' ? $view . '&download=1' : '';
        ?>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
            <strong><?= h(trim((string) ($cert['title'] ?? 'Certificate'))) ?></strong>
            <div>
              <?php if ($view !== ''): ?>
                <a class="btn sm ghost" href="<?= h($view) ?>" target="_blank" rel="noopener">View</a>
                <a class="btn sm blue" href="<?= h($dl) ?>">Download</a>
              <?php else: ?>
                <span style="color:var(--text-muted)">Not uploaded</span>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; endif; ?>
      </div>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2><span class="accent"></span>Change Password</h2>
    <form method="post" action="<?= h(page_url('profile')) ?>" style="display:grid;gap:13px">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="change_password">
      <label class="field">Current password <input name="current_password" type="password" required></label>
      <label class="field">New password <input name="new_password" type="password" minlength="6" required></label>
      <label class="field">Confirm new password <input name="confirm_password" type="password" minlength="6" required></label>
      <button class="btn primary" type="submit" style="justify-self:start">Update Password</button>
    </form>
  </section>
</div>
<?php render_footer(); ?>
