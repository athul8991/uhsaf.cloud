<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_login();

$employees = is_admin() ? safe_list('employees') : [];
$error = '';

if (is_post()) {
    verify_csrf();
    $action = (string) post('action', 'checkin');
    try {
        if ($action === 'set_status' && is_admin()) {
            $id = (string) post('id', '');
            $status = (string) post('status', '');
            $allowed = ['Active', 'Inactive', 'Leave', 'Checked In', 'Checked Out'];
            if ($id === '' || !in_array($status, $allowed, true)) throw new RuntimeException('Invalid status update.');
            $attendanceRow = noco()->get('attendance', $id);
            store()->update('attendance', $id, ['status' => $status]);
            if ($attendanceRow) {
                notify_employee_row(
                    $attendanceRow['employee_record_id'] ?? null,
                    'Attendance Status Updated',
                    'Your attendance status for ' . date('Y-m-d') . ' was updated to ' . $status . '.',
                    $attendanceRow['employee_id'] ?? null
                );
            }
            flash('success', 'Attendance status updated.');
            redirect('attendance');
        }

        $recId = my_employee_record_id();
        if (is_admin() && post('employee_id')) {
            foreach ($employees as $e) {
                if ((string) ($e['employee_id'] ?? '') === post('employee_id') || (string) $e['id'] === post('employee_id')) {
                    $recId = $e['id'] ?? $recId;
                    break;
                }
            }
        }
        if (!$recId) throw new RuntimeException('No linked employee record found for your account.');

        $today = date('Y-m-d');
        $rows = noco()->list('attendance', ['_employeeRecordId' => $recId, 'date' => $today], 5);
        $existing = null;
        foreach ($rows as $r) if (substr((string) ($r['date'] ?? ''), 0, 10) === $today) { $existing = $r; break; }

        $empName = my_name();
        $empCode = my_employee_code();
        foreach ($employees as $e) {
            if ((string) ($e['id'] ?? '') === (string) $recId) { $empName = (string) ($e['full_name'] ?? $empName); $empCode = (string) ($e['employee_id'] ?? $empCode); break; }
        }
        $who = trim($empName . ($empCode !== '' ? " ($empCode)" : ''));

        if ($action === 'checkin') {
            if ($existing) throw new RuntimeException('You have already checked in today.');
            noco()->create('attendance', [
                'date'               => $today,
                'check_in_at'        => date('H:i:s'),
                'address'            => trim((string) post('address', '')),
                'status'             => 'Checked In',
                'employee_record_id' => (string) $recId,
            ]);
            notify_admins('Employee Check-In', $who . ' checked in at ' . date('H:i') . '.');
            flash('success', 'Checked in successfully.');
        } elseif ($action === 'checkout') {
            if (!$existing) throw new RuntimeException('No check-in found for today.');
            noco()->update('attendance', $existing['id'], [
                'check_out_at'      => date('H:i:s'),
                'check_out_address' => trim((string) post('address', '')),
                'status'            => 'Checked Out',
            ]);
            notify_admins('Employee Check-Out', $who . ' checked out at ' . date('H:i') . '.');
            flash('success', 'Checked out successfully.');
        }
        redirect('attendance');
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        redirect('attendance');
    }
}

$today = date('Y-m-d');
$rows = safe_list('attendance');
$leaves = safe_list('leaves');

// build employee lookup
$empById = [];
$empByCode = [];
foreach ($employees as $e) {
    $empById[(string) ($e['id'] ?? '')] = $e;
    $code = strtolower((string) ($e['employee_id'] ?? ''));
    if ($code !== '') $empByCode[$code] = $e;
}

$leaveToday = []; // recordId/code => leave row
foreach ($leaves as $l) {
    $status = strtolower((string) ($l['status'] ?? ''));
    if (!in_array($status, ['approved', 'pending'], true)) continue;
    $from = substr((string) ($l['from_date'] ?? ''), 0, 10);
    $to = substr((string) ($l['to_date'] ?? $l['from_date'] ?? ''), 0, 10);
    if ($from === '' ) continue;
    if ($to === '') $to = $from;
    if ($today >= $from && $today <= $to) {
        $rid = (string) ($l['employee_record_id'] ?? '');
        $code = strtolower((string) ($l['employee_id'] ?? ''));
        if ($rid !== '') $leaveToday['id:' . $rid] = $l;
        if ($code !== '') $leaveToday['code:' . $code] = $l;
    }
}

$attendanceToday = [];
foreach ($rows as $r) {
    if (substr((string) ($r['date'] ?? ''), 0, 10) !== $today) continue;
    $attendanceToday[] = $r;
}

// For admin: show all employees with today's status (attendance/leave/absent)
$display = [];
if (is_admin()) {
    $attByEmp = [];
    foreach ($attendanceToday as $r) {
        $rid = (string) ($r['employee_record_id'] ?? ($r['marketing_employee']['id'] ?? ''));
        $code = strtolower((string) ($r['employee_id'] ?? ($r['marketing_employee']['employee_id'] ?? '')));
        if ($rid !== '') $attByEmp['id:' . $rid] = $r;
        if ($code !== '') $attByEmp['code:' . $code] = $r;
    }
    foreach ($employees as $e) {
        $rid = (string) ($e['id'] ?? '');
        $code = strtolower((string) ($e['employee_id'] ?? ''));
        $att = $attByEmp['id:' . $rid] ?? $attByEmp['code:' . $code] ?? null;
        $leave = $leaveToday['id:' . $rid] ?? $leaveToday['code:' . $code] ?? null;
        $status = 'Inactive';
        if ($leave) $status = 'Leave';
        if ($att) $status = (string) ($att['status'] ?? 'Checked In');
        // normalize old values
        $sl = strtolower($status);
        if ($sl === 'checked_in') $status = 'Checked In';
        if ($sl === 'checked_out') $status = 'Checked Out';
        $display[] = [
            'attendance_id' => $att['id'] ?? '',
            'employee_code' => (string) ($e['employee_id'] ?? $e['id'] ?? ''),
            'employee_name' => (string) ($e['full_name'] ?? ''),
            'check_in_at' => $att['check_in_at'] ?? null,
            'check_out_at' => $att['check_out_at'] ?? null,
            'status' => $status,
            'on_leave' => $leave ? true : false,
        ];
    }
    // also include attendance rows for unknown employees
    foreach ($attendanceToday as $r) {
        $rid = (string) ($r['employee_record_id'] ?? ($r['marketing_employee']['id'] ?? ''));
        $code = strtolower((string) ($r['employee_id'] ?? ($r['marketing_employee']['employee_id'] ?? '')));
        if (($rid !== '' && isset($attByEmp['id:' . $rid]) && isset($empById[$rid])) ) continue;
        if ($rid !== '' && isset($empById[$rid])) continue;
        $name = (string) ($r['marketing_employee']['full_name'] ?? $r['employee_name'] ?? '');
        $display[] = [
            'attendance_id' => $r['id'] ?? '',
            'employee_code' => (string) ($r['employee_id'] ?? ($r['marketing_employee']['employee_id'] ?? '')),
            'employee_name' => $name,
            'check_in_at' => $r['check_in_at'] ?? null,
            'check_out_at' => $r['check_out_at'] ?? null,
            'status' => (string) ($r['status'] ?? 'Checked In'),
            'on_leave' => false,
        ];
    }
} else {
    // employee: own today's attendance rows
    $rec = (string) my_employee_record_id();
    $code = strtolower(my_employee_code());
    foreach ($attendanceToday as $r) {
        $ids = array_map('strtolower', [
            (string) ($r['marketing_employee']['id'] ?? ''),
            (string) ($r['employee_record_id'] ?? ''),
            (string) ($r['marketing_employee']['employee_id'] ?? ''),
            (string) ($r['employee_id'] ?? ''),
        ]);
        $mine = ($rec !== '' && in_array($rec, $ids, true)) || ($code !== '' && in_array($code, $ids, true));
        if (!$mine) continue;
        $status = (string) ($r['status'] ?? 'Checked In');
        $sl = strtolower($status); if ($sl === 'checked_in') $status = 'Checked In'; if ($sl === 'checked_out') $status = 'Checked Out';
        $display[] = [
            'attendance_id' => $r['id'] ?? '',
            'employee_code' => (string) ($r['employee_id'] ?? ($r['marketing_employee']['employee_id'] ?? my_employee_code())),
            'employee_name' => (string) ($r['marketing_employee']['full_name'] ?? my_name()),
            'check_in_at' => $r['check_in_at'] ?? null,
            'check_out_at' => $r['check_out_at'] ?? null,
            'status' => $status,
            'on_leave' => false,
        ];
    }
    if (!$display) {
        $leave = $leaveToday['id:' . $rec] ?? $leaveToday['code:' . $code] ?? null;
        $display[] = [
            'attendance_id' => '',
            'employee_code' => my_employee_code(),
            'employee_name' => my_name(),
            'check_in_at' => null,
            'check_out_at' => null,
            'status' => $leave ? 'Leave' : 'Inactive',
            'on_leave' => (bool) $leave,
        ];
    }
}

// search with suggestions
$allRows = $display;
$q = strtolower(trim((string) get_param('q', '')));
$statusFilter = trim((string) get_param('status', ''));
if ($q !== '') {
    $display = array_values(array_filter($display, fn($r) =>
        str_contains(strtolower((string) $r['employee_name']), $q)
        || str_contains(strtolower((string) $r['employee_code']), $q)
        || str_contains(strtolower((string) $r['status']), $q)
    ));
}
if ($statusFilter !== '') {
    $display = array_values(array_filter($display, fn($r) => strtolower((string) $r['status']) === strtolower($statusFilter)));
}

$checkedInToday = count(array_filter($display, fn($r) => in_array(strtolower((string)$r['status']), ['checked in','checked out','active'], true)));
$onLeaveToday = count(array_filter($display, fn($r) => strtolower((string)$r['status']) === 'leave'));

render_header('Attendance', 'attendance');
?>
<div class="page-head">
  <div><h1>Attendance</h1><div class="sub">Today's attendance & leaves - <?= $checkedInToday ?> present / <?= $onLeaveToday ?> on leave</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button>
    <button class="btn primary" <?= modal_open_attrs('att-modal', [], ['reset' => 1, 'title' => 'Check In / Check Out']) ?>>Check In / Out</button>
  </div>
</div>

<form class="search-bar" method="get" action="<?= h(page_url('attendance')) ?>">
  <input type="search" name="q" list="attendance-suggestions" autocomplete="off" placeholder="Search employee name, ID, status..." value="<?= h(get_param('q', '')) ?>">
  <?php suggestions_datalist($allRows, ['employee_name', 'employee_code', 'status'], 'attendance-suggestions'); ?>
  <select name="status">
    <option value="">All statuses</option>
    <?php foreach (['Active','Inactive','Leave','Checked In','Checked Out'] as $st): ?>
      <option value="<?= h($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= h($st) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn blue sm" type="submit">Search</button>
  <a class="btn ghost sm" href="<?= h(page_url('attendance')) ?>">Clear</a>
</form>

<div class="table-wrap">
<?php if (!$display): ?>
  <div class="empty"><span class="em-ico">*</span>No attendance records found for today.</div>
<?php else: ?>
  <table>
    <thead><tr><th>Employee ID</th><th>Employee Name</th><th>Check In</th><th>Check Out</th><th>Status</th><th>Action</th></tr></thead>
    <tbody>
    <?php foreach ($display as $r): $photo = trim((string) ($r['photo_url'] ?? '')); $photoOut = trim((string) ($r['check_out_photo_url'] ?? '')); ?>
      <tr>
        <td><strong><?= h($r['employee_code'] ?: '-') ?></strong></td>
        <td><?= h($r['employee_name'] ?: '-') ?></td>
        <td><?= h(fmt_time($r['check_in_at'] ?? null)) ?></td>
        <td><?= h(fmt_time($r['check_out_at'] ?? null)) ?></td>
        <td><?= badge($r['status'] ?: '-') ?></td>
        <td>
          <button class="btn sm ghost" <?= modal_open_attrs('att-view-modal', [
              '_att_name' => ($r['employee_name'] ?? '-') . ' (' . ($r['employee_code'] ?? '-') . ')',
              '_att_status' => $r['status'] ?? '-',
              '_att_date' => $today,
              '_att_in' => fmt_time($r['check_in_at'] ?? null),
              '_att_out' => fmt_time($r['check_out_at'] ?? null),
              '_att_addr_in' => $r['address'] ?? '',
              '_att_addr_out' => $r['check_out_address'] ?? '',
              '_att_photo_in' => $photo,
              '_att_photo_out' => $photoOut,
              'id' => $r['attendance_id'] ?? '',
              'status' => $r['status'] ?? 'Active',
              '_att_can_edit' => (is_admin() && !empty($r['attendance_id'])) ? '1' : '0',
          ], ['reset' => 1, 'title' => 'Attendance Details']) ?>>View</button>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<div class="modal-backdrop" id="att-modal" hidden>
  <div class="modal">
    <header><h3>Check In / Check Out</h3><button class="btn ghost sm" type="button" data-close-modal="att-modal">X</button></header>
    <form method="post" action="<?= h(page_url('attendance')) ?>">
      <?= csrf_field() ?>
      <div class="body">
        <div class="form-grid">
          <?php if (is_admin()): ?>
            <label class="field full">Employee
              <select name="employee_id">
                <?php foreach ($employees as $e): ?>
                  <option value="<?= h($e['employee_id'] ?: $e['id']) ?>"><?= h(($e['full_name'] ?? 'Unnamed') . ' (' . ($e['employee_id'] ?: $e['id']) . ')') ?></option>
                <?php endforeach; ?>
              </select>
            </label>
          <?php endif; ?>
          <label class="field full">Location / Address <input name="address" placeholder="Optional check-in / out address"></label>
        </div>
      </div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="att-modal">Cancel</button>
        <button class="btn primary" type="submit" name="action" value="checkin">Check In</button>
        <button class="btn blue" type="submit" name="action" value="checkout">Check Out</button>
      </footer>
    </form>
  </div>
</div>

<div class="modal-backdrop" id="att-view-modal" hidden>
  <div class="modal">
    <header><h3>Attendance Details</h3><button class="btn ghost sm" type="button" data-close-modal="att-view-modal">✕</button></header>
    <div class="body">
      <div class="form-grid">
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Employee</div><div id="_att_name" style="font-weight:700"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Status</div><div id="_att_status"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Date</div><div id="_att_date"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Check In</div><div id="_att_in"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Check Out</div><div id="_att_out"></div></div>
        <div class="field full"><div style="font-size:12px;color:var(--text-muted)">Check-in Address</div><div id="_att_addr_in"></div></div>
        <div class="field full"><div style="font-size:12px;color:var(--text-muted)">Check-out Address</div><div id="_att_addr_out"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Check-in Photo</div><img id="_att_photo_in" data-view-image alt="Check-in photo" style="max-width:100%;max-height:260px;border-radius:10px;display:none;object-fit:cover;border:1px solid var(--line)"><div id="_att_photo_in_empty" style="color:var(--text-muted)">-</div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Check-out Photo</div><img id="_att_photo_out" data-view-image alt="Check-out photo" style="max-width:100%;max-height:260px;border-radius:10px;display:none;object-fit:cover;border:1px solid var(--line)"><div id="_att_photo_out_empty" style="color:var(--text-muted)">-</div></div>
      </div>
    </div>
    <footer>
      <?php if (is_admin()): ?>
      <form method="post" action="<?= h(page_url('attendance')) ?>" id="att-status-form" style="display:none;gap:8px;align-items:center;margin-right:auto">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="set_status">
        <input type="hidden" name="id" id="_att_id" value="">
        <select name="status" id="_att_status_select" style="min-width:140px">
          <?php foreach (['Active','Inactive','Leave','Checked In','Checked Out'] as $st): ?>
            <option value="<?= h($st) ?>"><?= h($st) ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn sm primary" type="submit">Save Status</button>
      </form>
      <?php endif; ?>
      <button class="btn ghost" type="button" data-close-modal="att-view-modal">Close</button>
    </footer>
  </div>
</div>

<script>
document.addEventListener('click', function (e) {
  const btn = e.target.closest('[data-open-modal="att-view-modal"]');
  if (!btn) return;
  let fill = {};
  try { fill = JSON.parse(btn.dataset.fill || '{}'); } catch (_) {}
  setTimeout(function () {
    [['in', fill._att_photo_in], ['out', fill._att_photo_out]].forEach(function (pair) {
      const img = document.getElementById('_att_photo_' + pair[0]);
      const empty = document.getElementById('_att_photo_' + pair[0] + '_empty');
      const src = String(pair[1] || '').trim();
      if (img) { img.src = src; img.style.display = src ? 'block' : 'none'; }
      if (empty) empty.style.display = src ? 'none' : 'block';
    });
    const form = document.getElementById('att-status-form');
    const id = document.getElementById('_att_id');
    const sel = document.getElementById('_att_status_select');
    const canEdit = String(fill._att_can_edit || '') === '1' && String(fill.id || '') !== '';
    if (form) form.style.display = canEdit ? 'flex' : 'none';
    if (id) id.value = canEdit ? String(fill.id || '') : '';
    if (sel && fill.status) sel.value = String(fill.status);
  }, 0);
});
</script>
<?php render_footer(); ?>
