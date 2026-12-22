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

        if ($action === 'checkin') {
            if ($existing) throw new RuntimeException('You have already checked in today.');
            noco()->create('attendance', [
                'date'               => $today,
                'check_in_at'        => date('H:i:s'),
                'address'            => trim((string) post('address', '')),
                'status'             => 'checked_in',
                'employee_record_id' => (string) $recId,
            ]);
            flash('success', 'Checked in successfully.');
        } elseif ($action === 'checkout') {
            if (!$existing) throw new RuntimeException('No check-in found for today.');
            noco()->update('attendance', $existing['id'], [
                'check_out_at'      => date('H:i:s'),
                'check_out_address' => trim((string) post('address', '')),
                'status'            => 'checked_out',
            ]);
            flash('success', 'Checked out successfully.');
        }
        redirect('app/attendance.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$rows = safe_list('attendance');
if (is_employee()) {
    $rec = (string) my_employee_record_id();
    $code = strtolower(my_employee_code());
    $rows = array_values(array_filter($rows, function ($r) use ($rec, $code) {
        $ids = array_map('strtolower', [
            (string) ($r['marketing_employee']['id'] ?? ''),
            (string) ($r['marketing_employee']['employee_id'] ?? ''),
            (string) ($r['employee_id'] ?? ''),
        ]);
        return ($rec !== '' && in_array($rec, $ids, true)) || ($code !== '' && in_array($code, $ids, true));
    }));
}
$dateFilter = (string) get_param('date', '');
if ($dateFilter !== '') {
    $rows = array_values(array_filter($rows, fn($r) => substr((string) ($r['date'] ?? ''), 0, 10) === $dateFilter));
}
$today = date('Y-m-d');
$checkedInToday = count(array_filter($rows, fn($r) => substr((string) ($r['date'] ?? ''), 0, 10) === $today));

render_header('Attendance', 'attendance.php');
?>
<div class="page-head">
  <div><h1>Attendance</h1><div class="sub">Check-in / check-out logs · <?= $checkedInToday ?> checked in today</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button>
    <button class="btn primary" type="button" onclick="openModal('att-modal')">◷ Check In / Out</button>
  </div>
</div>

<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>

<form class="search-bar" method="get" action="<?= h(page_url('attendance.php')) ?>">
  <input type="date" name="date" value="<?= h($dateFilter) ?>">
  <button class="btn blue sm" type="submit">Filter</button>
  <a class="btn ghost sm" href="<?= h(page_url('attendance.php')) ?>">All</a>
</form>

<div class="table-wrap">
<?php if (!$rows): ?>
  <div class="empty"><span class="em-ico">◷</span>No attendance records found.</div>
<?php else: ?>
  <table>
    <thead><tr><th>Date</th><th>Employee</th><th>Check In</th><th>Check Out</th><th>Working Hours</th><th>Address</th><th>Photos</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= h(fmt_date($r['date'] ?? null)) ?></td>
        <td><?= h($r['marketing_employee']['full_name'] ?? $r['employee_id'] ?? '—') ?></td>
        <td><?= h(fmt_time($r['check_in_at'] ?? null)) ?></td>
        <td><?= h(fmt_time($r['check_out_at'] ?? null)) ?></td>
        <td><?= h($r['working_hours'] ?: '—') ?></td>
        <td style="max-width:220px"><?= h($r['address'] ?: '—') ?></td>
        <td>
          <?php if (!empty($r['photo_url'])): ?><a href="<?= h($r['photo_url']) ?>" target="_blank" rel="noopener"><img class="photo-thumb" src="<?= h($r['photo_url']) ?>" alt="Check-in"></a><?php endif; ?>
          <?php if (!empty($r['check_out_photo_url'])): ?><a href="<?= h($r['check_out_photo_url']) ?>" target="_blank" rel="noopener"><img class="photo-thumb" src="<?= h($r['check_out_photo_url']) ?>" alt="Check-out"></a><?php endif; ?>
          <?php if (empty($r['photo_url']) && empty($r['check_out_photo_url'])): ?>—<?php endif; ?>
        </td>
        <td><?= badge(strtolower((string) ($r['status'] ?? '')) === 'checked_in' ? 'Checked In' : ($r['status'] ?? '—')) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<div class="modal-backdrop" id="att-modal" <?= get_param('checkin') === '1' || is_post() ? '' : 'hidden' ?>>
  <div class="modal">
    <header><h3>Check In / Check Out</h3><button class="btn ghost sm" type="button" data-close-modal="att-modal">✕</button></header>
    <form method="post" action="<?= h(page_url('attendance.php')) ?>">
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
<?php render_footer(); ?>
