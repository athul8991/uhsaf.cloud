<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_admin();

$rawId = get_param('id', '');
$id = is_scalar($rawId) ? trim((string) $rawId) : '';
$employee = $id !== '' ? store()->get('employees', $id) : null;
if (!$employee) {
    flash('error', 'Employee not found.');
    redirect('employees');
}

$empId = (string) ($employee['id'] ?? '');
$empCode = trim((string) ($employee['employee_id'] ?? ''));
$empCodeLower = strtolower($empCode);
$empName = trim((string) ($employee['full_name'] ?? ''));

$matchesEmployee = static function (array $row) use ($empId, $empCodeLower): bool {
    $marketing = $row['marketing_employee'] ?? null;
    if (is_string($marketing)) {
        $decoded = json_decode($marketing, true);
        if (is_array($decoded)) $marketing = $decoded;
    }
    $candidates = [
        $row['employee_record_id'] ?? '',
        is_array($marketing) ? ($marketing['id'] ?? '') : '',
        $row['employee_id'] ?? '',
        is_array($marketing) ? ($marketing['employee_id'] ?? '') : '',
    ];
    foreach ($candidates as $c) {
        if (!is_scalar($c)) continue;
        $c = trim((string) $c);
        if ($c === '') continue;
        if ($empId !== '' && $c === $empId) return true;
        if ($empCodeLower !== '' && strtolower($c) === $empCodeLower) return true;
    }
    return false;
};

$attendanceRows = array_values(array_filter(safe_list('attendance'), $matchesEmployee));
usort($attendanceRows, static function (array $a, array $b): int {
    $ad = substr((string) ($a['date'] ?? ''), 0, 10);
    $bd = substr((string) ($b['date'] ?? ''), 0, 10);
    $cmp = strcmp($bd, $ad);
    if ($cmp !== 0) return $cmp;
    $at = substr((string) ($a['check_in_at'] ?? ''), 0, 8);
    $bt = substr((string) ($b['check_in_at'] ?? ''), 0, 8);
    $cmp = strcmp($bt, $at);
    if ($cmp !== 0) return $cmp;
    return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
});

$leaveRows = array_values(array_filter(safe_list('leaves'), $matchesEmployee));
usort($leaveRows, static function (array $a, array $b): int {
    $af = substr((string) ($a['from_date'] ?? ''), 0, 10);
    $bf = substr((string) ($b['from_date'] ?? ''), 0, 10);
    $cmp = strcmp($bf, $af);
    if ($cmp !== 0) return $cmp;
    return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
});

$today = date('Y-m-d');
$presentDays = 0;
$checkedInCount = 0;
$checkedOutCount = 0;
$todayAttendance = null;
$lastAttendance = $attendanceRows[0] ?? null;
foreach ($attendanceRows as $a) {
    $st = strtolower(trim((string) ($a['status'] ?? '')));
    $hasIn = trim((string) ($a['check_in_at'] ?? '')) !== '';
    $hasOut = trim((string) ($a['check_out_at'] ?? '')) !== '';
    if ($hasIn || in_array($st, ['checked in', 'checked_in', 'checked out', 'checked_out', 'active', 'present'], true)) $presentDays++;
    if (in_array($st, ['checked in', 'checked_in', 'active'], true) && !$hasOut) $checkedInCount++;
    if (in_array($st, ['checked out', 'checked_out'], true) || $hasOut) $checkedOutCount++;
    if ($todayAttendance === null && substr((string) ($a['date'] ?? ''), 0, 10) === $today) $todayAttendance = $a;
}

$totalLeaves = count($leaveRows);
$approvedLeaves = 0;
$pendingLeaves = 0;
$rejectedLeaves = 0;
$leaveDays = 0;
foreach ($leaveRows as $l) {
    $st = strtolower(trim((string) ($l['status'] ?? 'Pending')));
    if ($st === 'approved') $approvedLeaves++;
    elseif ($st === 'rejected') $rejectedLeaves++;
    else $pendingLeaves++;
    $from = substr((string) ($l['from_date'] ?? ''), 0, 10);
    $to = substr((string) ($l['to_date'] ?? $l['from_date'] ?? ''), 0, 10);
    if ($from !== '') {
        $fromTs = strtotime($from);
        $toTs = strtotime($to !== '' ? $to : $from);
        if ($fromTs !== false && $toTs !== false && $toTs >= $fromTs) {
            $leaveDays += (int) floor(($toTs - $fromTs) / 86400) + 1;
        }
    }
}

$lastCheckIn = '-';
$lastCheckOut = '-';
if ($todayAttendance) {
    $lastCheckIn = fmt_time($todayAttendance['check_in_at'] ?? null);
    $lastCheckOut = fmt_time($todayAttendance['check_out_at'] ?? null);
} elseif ($lastAttendance) {
    $lastCheckIn = fmt_time($lastAttendance['check_in_at'] ?? null) . ' (' . fmt_date($lastAttendance['date'] ?? null) . ')';
    $lastCheckOut = fmt_time($lastAttendance['check_out_at'] ?? null) . ($lastAttendance['check_out_at'] ? ' (' . fmt_date($lastAttendance['date'] ?? null) . ')' : '');
}

$certificates = employee_certificate_items($employee['certificate_file'] ?? null);
$photo = public_file_url($employee['profile_image'] ?? '');

render_header($empName !== '' ? $empName : 'Employee Details', 'employees');
?>
<div class="page-head">
  <div>
    <h1><?= h($empName !== '' ? $empName : 'Employee') ?></h1>
    <div class="sub">Employee details, attendance and leave summary</div>
  </div>
  <div class="actions">
    <a class="btn ghost" href="<?= h(page_url('employees')) ?>">&larr; Back to Employees</a>
  </div>
</div>

<div class="card" style="margin-bottom:18px">
  <div style="display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap">
    <?php if ($photo !== ''): ?>
      <img src="<?= h($photo) ?>" alt="Profile" style="width:84px;height:84px;border-radius:14px;object-fit:cover;border:1px solid var(--line);background:#fff">
    <?php else: ?>
      <div style="width:84px;height:84px;border-radius:14px;display:flex;align-items:center;justify-content:center;background:rgba(15,118,110,.12);color:#0f766e;font-weight:700;font-size:24px;border:1px solid var(--line)">
        <?= h(strtoupper(u_substr($empName !== '' ? $empName : 'E', 0, 1) ?: 'E')) ?>
      </div>
    <?php endif; ?>
    <div class="form-grid" style="flex:1;min-width:260px">
      <div class="field"><div style="font-size:12px;color:var(--text-muted)">Name</div><div style="font-weight:700"><?= h($empName !== '' ? $empName : '-') ?></div></div>
      <div class="field"><div style="font-size:12px;color:var(--text-muted)">Employee Code</div><div><?= h($empCode !== '' ? $empCode : '-') ?></div></div>
      <div class="field"><div style="font-size:12px;color:var(--text-muted)">Email</div><div><?= h((string) ($employee['email'] ?? '') ?: '-') ?></div></div>
      <div class="field"><div style="font-size:12px;color:var(--text-muted)">Phone</div><div><?= h((string) ($employee['phone'] ?? '') ?: '-') ?></div></div>
      <div class="field"><div style="font-size:12px;color:var(--text-muted)">Department</div><div><?= h((string) ($employee['department_name'] ?? '') ?: '-') ?></div></div>
      <div class="field"><div style="font-size:12px;color:var(--text-muted)">Designation</div><div><?= h((string) ($employee['designation_name'] ?? '') ?: '-') ?></div></div>
      <div class="field"><div style="font-size:12px;color:var(--text-muted)">Status</div><div><?= badge((string) ($employee['status'] ?? 'Active')) ?></div></div>
      <div class="field"><div style="font-size:12px;color:var(--text-muted)">Background Verification</div><div><?= badge((string) ($employee['background_verification'] ?? 'Pending')) ?></div></div>
    </div>
  </div>
</div>

<div class="stats">
  <div class="card tilt stat green"><div class="icon">&#10003;</div><div><div class="num"><?= $presentDays ?></div><div class="lbl">Attendance Records</div></div></div>
  <div class="card tilt stat"><div class="icon">&#9654;</div><div><div class="num"><?= h($lastCheckIn) ?></div><div class="lbl">Check-in Time<?= $todayAttendance ? ' (Today)' : ($lastAttendance ? ' (Last)' : '') ?></div></div></div>
  <div class="card tilt stat"><div class="icon">&#9632;</div><div><div class="num"><?= h($lastCheckOut) ?></div><div class="lbl">Check-out Time<?= $todayAttendance ? ' (Today)' : ($lastAttendance ? ' (Last)' : '') ?></div></div></div>
  <div class="card tilt stat saffron"><div class="icon">&#9788;</div><div><div class="num"><?= $totalLeaves ?></div><div class="lbl">Total Leaves (<?= $leaveDays ?> days)</div></div></div>
  <div class="card tilt stat green"><div class="icon">&#10003;</div><div><div class="num"><?= $approvedLeaves ?></div><div class="lbl">Approved Leaves</div></div></div>
  <div class="card tilt stat"><div class="icon">&#9679;</div><div><div class="num"><?= $pendingLeaves ?></div><div class="lbl">Pending Leaves</div></div></div>
</div>

<div class="card" style="margin-bottom:18px">
  <h2 style="margin-bottom:12px">Documents</h2>
  <div class="form-grid">
    <div class="field"><div style="font-weight:600;margin-bottom:6px">Aadhaar</div>
      <?php $aadhaar = public_file_url($employee['aadhaar_file'] ?? ''); ?>
      <?php if ($aadhaar !== ''): ?><a class="btn sm ghost" href="<?= h(page_url('download', ['file' => $aadhaar])) ?>" target="_blank" rel="noopener">View</a> <a class="btn sm blue" href="<?= h(page_url('download', ['file' => $aadhaar, 'download' => '1'])) ?>">Download</a><?php else: ?><span style="color:var(--text-muted)">Not uploaded</span><?php endif; ?>
    </div>
    <div class="field"><div style="font-weight:600;margin-bottom:6px">PAN</div>
      <?php $pan = public_file_url($employee['pan_file'] ?? ''); ?>
      <?php if ($pan !== ''): ?><a class="btn sm ghost" href="<?= h(page_url('download', ['file' => $pan])) ?>" target="_blank" rel="noopener">View</a> <a class="btn sm blue" href="<?= h(page_url('download', ['file' => $pan, 'download' => '1'])) ?>">Download</a><?php else: ?><span style="color:var(--text-muted)">Not uploaded</span><?php endif; ?>
    </div>
    <div class="field full"><div style="font-weight:600;margin-bottom:6px">Certificates</div>
      <?php if (!$certificates): ?><span style="color:var(--text-muted)">Not uploaded</span><?php else: ?>
        <div style="display:flex;flex-direction:column;gap:8px">
          <?php foreach ($certificates as $cert): $cpath = (string) ($cert['file'] ?? ''); $ctitle = trim((string) ($cert['title'] ?? 'Certificate')); ?>
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
              <strong style="min-width:120px"><?= h($ctitle) ?></strong>
              <a class="btn sm ghost" href="<?= h(page_url('download', ['file' => $cpath])) ?>" target="_blank" rel="noopener">View</a>
              <a class="btn sm blue" href="<?= h(page_url('download', ['file' => $cpath, 'download' => '1'])) ?>">Download</a>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<h2 style="font-size:16px;font-weight:800;color:var(--strong);margin:4px 0 12px;display:flex;align-items:center;gap:8px">
  <span style="width:4px;height:18px;border-radius:3px;background:var(--saffron);display:inline-block"></span>
  Attendance (<?= count($attendanceRows) ?>)
</h2>
<div class="table-wrap" style="margin-bottom:20px">
<?php if (!$attendanceRows): ?>
  <div class="empty"><span class="em-ico">&#9673;</span>No attendance records found for this employee.</div>
<?php else: ?>
  <table>
    <thead><tr><th>Date</th><th>Check In</th><th>Check Out</th><th>Status</th><th>Address</th><th>Check-out Address</th></tr></thead>
    <tbody>
    <?php foreach ($attendanceRows as $a): ?>
      <tr>
        <td><?= h(fmt_date($a['date'] ?? null)) ?></td>
        <td><?= h(fmt_time($a['check_in_at'] ?? null)) ?></td>
        <td><?= h(fmt_time($a['check_out_at'] ?? null)) ?></td>
        <td><?= badge((string) ($a['status'] ?? '-')) ?></td>
        <td style="white-space:normal;min-width:160px"><?= h(trim((string) ($a['address'] ?? '')) ?: '-') ?></td>
        <td style="white-space:normal;min-width:160px"><?= h(trim((string) ($a['check_out_address'] ?? '')) ?: '-') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<h2 style="font-size:16px;font-weight:800;color:var(--strong);margin:4px 0 12px;display:flex;align-items:center;gap:8px">
  <span style="width:4px;height:18px;border-radius:3px;background:var(--forest);display:inline-block"></span>
  Leaves (<?= $totalLeaves ?>)
</h2>
<div class="table-wrap">
<?php if (!$leaveRows): ?>
  <div class="empty"><span class="em-ico">&#9788;</span>No leave records found for this employee.</div>
<?php else: ?>
  <table>
    <thead><tr><th>Type</th><th>From</th><th>To</th><th>Reason</th><th>Status</th><th>Comments</th></tr></thead>
    <tbody>
    <?php foreach ($leaveRows as $l): ?>
      <tr>
        <td><?= h((string) ($l['leave_type'] ?? '-') ?: '-') ?></td>
        <td><?= h(fmt_date($l['from_date'] ?? null)) ?></td>
        <td><?= h(fmt_date($l['to_date'] ?? null)) ?></td>
        <td style="white-space:normal;min-width:180px"><?= h(trim((string) ($l['reason'] ?? '')) ?: '-') ?></td>
        <td><?= badge((string) ($l['status'] ?? 'Pending')) ?></td>
        <td style="white-space:normal;min-width:160px"><?= h(trim((string) ($l['comments'] ?? '')) ?: '-') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<?php render_footer(); ?>
