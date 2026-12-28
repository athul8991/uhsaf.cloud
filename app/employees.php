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
            'full_name'         => trim((string) post('full_name', '')),
            'employee_id'       => trim((string) post('employee_id', '')),
            'email'             => trim((string) post('email', '')),
            'phone'             => trim((string) post('phone', '')),
            'department_name'   => trim((string) post('department_name', '')),
            'designation_name'  => trim((string) post('designation_name', '')),
            'joining_date'      => trim((string) post('joining_date', '')) ?: null,
            'status'            => trim((string) post('status', 'Active')),
            'background_verification' => trim((string) post('background_verification', '')) ?: null,
            'background_verification_notes' => trim((string) post('background_verification_notes', '')) ?: null,
        ];
        foreach (['aadhaar_file' => 'aadhaar_file', 'pan_file' => 'pan_file', 'certificate_file' => 'certificate_file'] as $field => $column) {
            $path = save_uploaded_document($field, ['application/pdf']);
            if ($path !== null) $data[$column] = $path;
        }
        $profileImage = save_uploaded_document('profile_image', ['image/jpeg', 'image/png', 'image/webp'], 5 * 1024 * 1024);
        if ($profileImage !== null) $data['profile_image'] = $profileImage;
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
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        redirect('employees');
    }
}

$rows = safe_list('employees');
$departments = safe_list('departments');
$designations = safe_list('designations');
$designationsByDept = [];
foreach ($designations as $d) {
    $name = trim((string) ($d['name'] ?? ''));
    $deptId = (string) ($d['department_id'] ?? '');
    if ($name === '' || $deptId === '') continue;
    $designationsByDept[$deptId][] = $name;
}
$deptNameById = [];
foreach ($departments as $d) {
    $deptNameById[(string) ($d['id'] ?? '')] = (string) ($d['name'] ?? '');
}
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
    ['label' => 'Total Employees', 'num' => $totalEmployees, 'ico' => '&#9673;', 'cls' => 'saffron'],
    ['label' => 'On Leave Today', 'num' => $onLeaveToday, 'ico' => '&#9788;', 'cls' => ''],
    ['label' => 'Checked In Today', 'num' => $checkedInToday, 'ico' => '&#10003;', 'cls' => 'green'],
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
render_header('Employees', 'employees');
?>
<div class="page-head">
  <div><h1>Employees</h1><div class="sub"><?= count($rows) ?> employee records</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>Refresh</button>
    <button class="btn primary" <?= modal_open_attrs('emp-modal', [], ['reset' => 1, 'title' => 'Add Employee', 'submit-label' => 'Save Employee']) ?>>+ Add Employee</button>
  </div>
</div>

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
    <thead><tr><th>Code</th><th>Photo</th><th>Name</th><th>Email</th><th>Phone</th><th>Joining</th><th>Status</th><th>Verification</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $e): $profileSrc = public_file_url($e['profile_image'] ?? ''); ?>
      <tr>
        <td><strong><?= h($e['employee_id'] ?: '-') ?></strong></td>
        <td>
          <?php if ($profileSrc !== ''): ?>
            <img src="<?= h($profileSrc) ?>" alt="Profile" style="width:38px;height:38px;border-radius:50%;object-fit:cover;border:1px solid var(--line);background:#fff">
          <?php else: ?>
            <div style="width:38px;height:38px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:rgba(15,118,110,.12);color:#0f766e;font-weight:700;font-size:13px;border:1px solid var(--line)">
              <?= h(strtoupper(u_substr((string) ($e['full_name'] ?? 'E'), 0, 1) ?: 'E')) ?>
            </div>
          <?php endif; ?>
        </td>
        <td><?= h($e['full_name'] ?: '-') ?></td>
        <td><?= h($e['email'] ?: '-') ?></td>
        <td><?= h($e['phone'] ?: '-') ?></td>
        <td><?= h(fmt_date($e['joining_date'] ?? null)) ?></td>
        <td><?= badge($e['status'] ?? 'Active') ?></td>
        <td><?= badge($e['background_verification'] ?? 'Pending') ?></td>
        <td class="row-actions">
          <?php $empFill = [
              'id' => $e['id'], 'full_name' => $e['full_name'] ?? '', 'employee_id' => $e['employee_id'] ?? '',
              'email' => $e['email'] ?? '', 'phone' => $e['phone'] ?? '',
              'department_name' => $e['department_name'] ?? '', 'designation_name' => $e['designation_name'] ?? '',
              'joining_date' => substr((string) ($e['joining_date'] ?? ''), 0, 10),
              'status' => $e['status'] ?? 'Active', 'username' => '', 'password' => '', 'password_confirm' => '',
              'background_verification' => $e['background_verification'] ?? '',
              'background_verification_notes' => $e['background_verification_notes'] ?? '',
          ];
          $viewFill = [
              '_ev_name' => (string) ($e['full_name'] ?? ''),
              '_ev_code' => (string) ($e['employee_id'] ?? ''),
              '_ev_email' => (string) ($e['email'] ?? ''),
              '_ev_phone' => (string) ($e['phone'] ?? ''),
              '_ev_dept' => (string) ($e['department_name'] ?? ''),
              '_ev_desig' => (string) ($e['designation_name'] ?? ''),
              '_ev_joining' => substr((string) ($e['joining_date'] ?? ''), 0, 10),
              '_ev_status' => (string) ($e['status'] ?? 'Active'),
              '_ev_bg' => (string) ($e['background_verification'] ?? 'Pending'),
              '_ev_bg_notes' => (string) ($e['background_verification_notes'] ?? ''),
              '_ev_photo' => public_file_url($e['profile_image'] ?? ''),
              '_ev_aadhaar' => public_file_url($e['aadhaar_file'] ?? ''),
              '_ev_pan' => public_file_url($e['pan_file'] ?? ''),
              '_ev_cert' => public_file_url($e['certificate_file'] ?? ''),
          ]; ?>
          <button class="btn sm blue" <?= modal_open_attrs('emp-view-modal', $viewFill, ['reset' => 1, 'title' => 'Employee Details']) ?>>View</button>
          <button class="btn sm ghost" <?= modal_open_attrs('emp-modal', $empFill, ['reset' => 1, 'mode' => 'edit', 'title' => 'Edit Employee', 'submit-label' => 'Save Employee']) ?>>Edit</button>
          <button class="btn sm ghost" <?= modal_open_attrs('emp-modal', $empFill, ['reset' => 1, 'mode' => 'reset', 'title' => 'Reset Employee Password', 'submit-label' => 'Reset Password', 'focus' => 'emp-new-password']) ?>>Reset Password</button>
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

<div class="modal-backdrop" id="emp-modal" hidden>
  <div class="modal">
    <header><h3>Add Employee</h3><button class="btn ghost sm" type="button" data-close-modal="emp-modal">X</button></header>
    <form method="post" action="<?= h(page_url('employees')) ?>" enctype="multipart/form-data">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="">
      <div class="body"><div class="form-grid">
        <label class="field">Full name <input name="full_name" required value=""></label>
        <label class="field">Employee ID <input name="employee_id" placeholder="UHSAF001" value=""></label>
        <label class="field full">Profile image <input name="profile_image" type="file" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"><div style="margin-top:4px;color:var(--text-muted);font-size:11px">JPG/PNG/WEBP. Leave blank to keep current photo.</div></label>
        <label class="field">Email <input name="email" type="email" value=""></label>
        <label class="field">Phone <input name="phone" value=""></label>
        <label class="field">Department
          <select name="department_name" id="emp-department">
            <option value="">- Select department -</option>
            <?php foreach ($departments as $d): $dname = (string) ($d['name'] ?? ''); if ($dname === '') continue; ?>
              <option value="<?= h($dname) ?>"><?= h($dname) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">Designation
          <select name="designation_name" id="emp-designation" data-current="">
            <option value="">- Select designation -</option>
          </select>
        </label>
        <label class="field">Joining date <input name="joining_date" type="date" value=""></label>
        <label class="field">Status <select name="status">
          <?php foreach (['Active', 'Inactive', 'On Leave'] as $s): ?>
            <option <?= $s === 'Active' ? 'selected' : '' ?>><?= $s ?></option>
          <?php endforeach; ?>
        </select></label>

        <div class="field full" style="margin-top:4px;color:var(--text-muted);font-size:12px">Documents (PDF). Uploading a new file replaces the existing one; leave blank to keep current.</div>
        <label class="field">Aadhaar (PDF) <input name="aadhaar_file" type="file" accept="application/pdf,.pdf"></label>
        <label class="field">PAN (PDF) <input name="pan_file" type="file" accept="application/pdf,.pdf"></label>
        <label class="field">Certificate (PDF) <input name="certificate_file" type="file" accept="application/pdf,.pdf"></label>
        <label class="field">Background verification
          <select name="background_verification">
            <option value="">- Select status -</option>
            <?php foreach (['Pending', 'In Progress', 'Verified', 'Failed', 'Not Required'] as $bv): ?>
              <option value="<?= h($bv) ?>"><?= h($bv) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field full">Background verification details
          <textarea name="background_verification_notes" rows="3" placeholder="Enter background verification notes/details..."></textarea>
        </label>

        <div class="field full" style="margin-top:4px;color:var(--text-muted);font-size:12px">Employee login / reset password (optional). Enter a new password to create or reset the portal login for this employee; leave blank to keep the current password.</div>
        <label class="field">Login username <input name="username" value="" placeholder="optional"></label>
        <label class="field">New portal password <input name="password" id="emp-new-password" type="password" minlength="6" autocomplete="new-password" placeholder="Set or reset employee password"></label>
        <label class="field">Confirm new password <input name="password_confirm" type="password" minlength="6" autocomplete="new-password" placeholder="Re-enter new password"></label>
      </div></div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="emp-modal">Cancel</button>
        <button class="btn primary" type="submit">Save Employee</button>
      </footer>
    </form>
  </div>
</div>
<div class="modal-backdrop" id="emp-view-modal" hidden>
  <div class="modal">
    <header><h3>Employee Details</h3><button class="btn ghost sm" type="button" data-close-modal="emp-view-modal">x</button></header>
    <div class="body">
      <div style="display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap">
        <img id="_ev_photo" alt="Profile" style="width:84px;height:84px;border-radius:14px;object-fit:cover;border:1px solid var(--line);display:none;background:#fff">
        <div id="_ev_photo_empty" style="width:84px;height:84px;border-radius:14px;display:flex;align-items:center;justify-content:center;background:rgba(15,118,110,.12);color:#0f766e;font-weight:700;font-size:24px;border:1px solid var(--line)">E</div>
        <div class="form-grid" style="flex:1;min-width:260px">
          <div class="field"><div style="font-size:12px;color:var(--text-muted)">Name</div><div id="_ev_name" style="font-weight:700"></div></div>
          <div class="field"><div style="font-size:12px;color:var(--text-muted)">Employee Code</div><div id="_ev_code"></div></div>
          <div class="field"><div style="font-size:12px;color:var(--text-muted)">Email</div><div id="_ev_email"></div></div>
          <div class="field"><div style="font-size:12px;color:var(--text-muted)">Phone</div><div id="_ev_phone"></div></div>
          <div class="field"><div style="font-size:12px;color:var(--text-muted)">Department</div><div id="_ev_dept"></div></div>
          <div class="field"><div style="font-size:12px;color:var(--text-muted)">Designation</div><div id="_ev_desig"></div></div>
          <div class="field"><div style="font-size:12px;color:var(--text-muted)">Joining Date</div><div id="_ev_joining"></div></div>
          <div class="field"><div style="font-size:12px;color:var(--text-muted)">Status</div><div id="_ev_status"></div></div>
          <div class="field"><div style="font-size:12px;color:var(--text-muted)">Background Verification</div><div id="_ev_bg"></div></div>
          <div class="field full"><div style="font-size:12px;color:var(--text-muted)">Verification Notes</div><div id="_ev_bg_notes" style="white-space:pre-wrap"></div></div>
        </div>
      </div>

      <div style="margin-top:18px">
        <div style="font-size:12px;color:var(--text-muted);margin-bottom:8px">Documents (Admin / Super Admin only)</div>
        <div class="form-grid">
          <div class="field"><div style="font-weight:600;margin-bottom:6px">Aadhaar</div><div id="_ev_aadhaar"></div></div>
          <div class="field"><div style="font-weight:600;margin-bottom:6px">PAN</div><div id="_ev_pan"></div></div>
          <div class="field"><div style="font-weight:600;margin-bottom:6px">Certificate</div><div id="_ev_cert"></div></div>
        </div>
      </div>
    </div>
    <footer><button class="btn ghost" type="button" data-close-modal="emp-view-modal">Close</button></footer>
  </div>
</div>

<script>
document.addEventListener('click', function (e) {
  const btn = e.target.closest('[data-open-modal="emp-view-modal"]');
  if (!btn) return;
  let fill = {};
  try { fill = JSON.parse(btn.dataset.fill || '{}'); } catch (_) {}
  setTimeout(function () {
    const setText = function (id, val) { const el = document.getElementById(id); if (el) el.textContent = (val && String(val).trim()) ? String(val) : '-'; };
    setText('_ev_name', fill._ev_name); setText('_ev_code', fill._ev_code); setText('_ev_email', fill._ev_email);
    setText('_ev_phone', fill._ev_phone); setText('_ev_dept', fill._ev_dept); setText('_ev_desig', fill._ev_desig);
    setText('_ev_joining', fill._ev_joining); setText('_ev_status', fill._ev_status); setText('_ev_bg', fill._ev_bg || 'Pending');
    setText('_ev_bg_notes', fill._ev_bg_notes);

    const photo = String(fill._ev_photo || '').trim();
    const img = document.getElementById('_ev_photo');
    const empty = document.getElementById('_ev_photo_empty');
    if (img) { img.src = photo; img.style.display = photo ? 'block' : 'none'; img.onerror = function(){ img.style.display='none'; if(empty) empty.style.display='flex'; }; }
    if (empty) empty.style.display = photo ? 'none' : 'flex';

    function docLinks(id, path) {
      const el = document.getElementById(id); if (!el) return;
      const p = String(path || '').trim();
      if (!p) { el.innerHTML = '<span style="color:var(--text-muted)">Not uploaded</span>'; return; }
      const view = '/download?file=' + encodeURIComponent(p);
      const dl = view + '&download=1';
      el.innerHTML = '<a class="btn sm ghost" href="' + view + '" target="_blank" rel="noopener">View</a> <a class="btn sm blue" href="' + dl + '">Download</a>';
    }
    docLinks('_ev_aadhaar', fill._ev_aadhaar);
    docLinks('_ev_pan', fill._ev_pan);
    docLinks('_ev_cert', fill._ev_cert);
  }, 0);
});
</script>

<script>
(function () {
  const map = <?= json_encode((object) array_map(function ($names) { $u = []; foreach ($names as $n) { if (!in_array($n, $u, true)) $u[] = $n; } sort($u, SORT_NATURAL | SORT_FLAG_CASE); return array_values($u); }, $designationsByDept ? array_combine(array_map(fn($id) => $deptNameById[$id] ?? '', array_keys($designationsByDept)), array_values($designationsByDept)) : []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  const dept = document.getElementById('emp-department');
  const des = document.getElementById('emp-designation');
  if (!dept || !des) return;

  function sync(current) {
    const deptName = dept.value || '';
    const names = map[deptName] || [];
    des.innerHTML = '<option value="">- Select designation -</option>';
    names.forEach(function (name) {
      const opt = document.createElement('option');
      opt.value = name;
      opt.textContent = name;
      if (current && current === name) opt.selected = true;
      des.appendChild(opt);
    });
    if (current && names.indexOf(current) === -1) {
      const opt = document.createElement('option');
      opt.value = current;
      opt.textContent = current + ' (current)';
      opt.selected = true;
      des.appendChild(opt);
    }
  }

  dept.addEventListener('change', function () { sync(''); });

  document.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-open-modal="emp-modal"]');
    if (!btn) return;
    let fill = {};
    try { fill = JSON.parse(btn.dataset.fill || '{}'); } catch (_) {}
    setTimeout(function () {
      // ensure department value is applied (portal.js fill also sets it)
      if (fill.department_name !== undefined) dept.value = String(fill.department_name || '');
      sync(String(fill.designation_name || ''));
    }, 0);
  });
})();
</script>
<?php render_footer(); ?>
