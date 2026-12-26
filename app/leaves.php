<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_login();

$employees = is_admin() ? safe_list('employees') : [];
$error = '';

if (is_post()) {
    verify_csrf();
    $action = (string) post('action', 'apply');
    try {
        if ($action === 'decision' && is_admin()) {
            $status = post('status', 'Approved');
            $patch = [
                'status'        => $status,
                'approval_date' => date('Y-m-d'),
                'comments'      => trim((string) post('comments', '')),
                'approved_by_name' => my_name(),
            ];
            noco()->update('leaves', post('id'), $patch);
            // Notify the employee immediately about the decision
            $row = noco()->get('leaves', post('id'));
            if ($row) {
                $comment = $patch['comments'] !== '' ? ' Note: ' . $patch['comments'] : '';
                notify_employee_row(
                    $row['employee_record_id'] ?? null,
                    'Leave ' . $status,
                    'Your leave request (' . ($row['leave_type'] ?? 'Leave') . ') was ' . $status . '.' . $comment,
                    $row['employee_id'] ?? null,
                    'leaves'
                );
            }
            flash('success', 'Leave ' . strtolower($status) . '.');
            redirect('leaves');
        }
        if ($action === 'delete' && is_super()) {
            noco()->destroy('leaves', post('id'));
            flash('success', 'Leave request deleted.');
            redirect('leaves');
        }

        // Apply leave
        $leaveType = trim((string) post('leave_type', 'Casual Leave'));
        $from = trim((string) post('from_date', ''));
        $to = trim((string) post('to_date', ''));
        $reason = trim((string) post('reason', ''));
        if (!$from || !$to) throw new RuntimeException('From date and to date are required.');
        if (strtotime($to) < strtotime($from)) throw new RuntimeException('To date cannot be before from date.');

        $recId = my_employee_record_id();
        $empCode = my_employee_code();
        $empName = my_name();
        if (is_admin() && post('employee_id')) {
            $selected = trim((string) post('employee_id'));
            foreach ($employees as $e) {
                if ((string) ($e['employee_id'] ?? '') === $selected || (string) $e['id'] === $selected) {
                    $recId = $e['id'] ?? null;
                    $empCode = (string) ($e['employee_id'] ?? $selected);
                    $empName = (string) ($e['full_name'] ?? $empName);
                    break;
                }
            }
        }
        noco()->create('leaves', [
            'leave_type'         => $leaveType ?: 'Casual Leave',
            'from_date'          => $from,
            'to_date'            => $to,
            'reason'             => $reason,
            'status'             => 'Pending',
            'employee_record_id' => $recId,
            'employee_id'        => $empCode,
        ]);
        $who = trim($empName . ($empCode !== '' ? " ($empCode)" : ''));
        notify_admins('New Leave Request', ($who !== '' ? $who : 'An employee') . " requested {$leaveType} leave from {$from} to {$to}.", 'leaves');
        flash('success', 'Leave request submitted.');
        redirect('leaves');
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        redirect('leaves');
    }
}

$leaves = safe_list('leaves');
if (is_employee()) {
    $rec = (string) my_employee_record_id();
    $code = strtolower(my_employee_code());
    $leaves = array_values(array_filter($leaves, function ($l) use ($rec, $code) {
        $ids = array_map('strtolower', [
            (string) ($l['employee_record_id'] ?? ''),
            (string) ($l['employee_id'] ?? ''),
        ]);
        return ($rec !== '' && in_array($rec, $ids, true)) || ($code !== '' && in_array($code, $ids, true));
    }));
}
$allLeaves = $leaves;
$q = strtolower(trim((string) get_param('q', '')));
if ($q !== '') {
    $leaves = array_values(array_filter($leaves, fn($l) =>
        str_contains(strtolower((string) ($l['employee_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($l['employee_id'] ?? '')), $q) ||
        str_contains(strtolower((string) ($l['leave_type'] ?? '')), $q) ||
        str_contains(strtolower((string) ($l['reason'] ?? '')), $q) ||
        str_contains(strtolower((string) ($l['status'] ?? '')), $q)
    ));
}
$statusFilter = (string) get_param('status', '');
if ($statusFilter !== '') {
    $leaves = array_values(array_filter($leaves, fn($l) => strtolower((string) ($l['status'] ?? '')) === strtolower($statusFilter)));
}

render_header('Leaves', 'leaves.php');
?>
<div class="page-head">
  <div><h1>Leaves</h1><div class="sub"><?= is_admin() ? 'Review and approve employee leave requests' : 'Apply for leave and track your requests' ?></div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button>
    <button class="btn primary" <?= modal_open_attrs('leave-modal', [], ['reset' => 1, 'title' => 'Apply for Leave', 'submit-label' => 'Submit Request']) ?>>+ Apply Leave</button>
  </div>
</div>

<form class="search-bar" method="get" action="<?= h(page_url('leaves')) ?>">
  <input type="search" name="q" list="leaves-suggestions" autocomplete="off" placeholder="Search employee, type, reason..." value="<?= h(get_param('q', '')) ?>">
  <?php suggestions_datalist($allLeaves, ['employee_name', 'employee_id', 'leave_type', 'reason', 'status'], 'leaves-suggestions'); ?>
  <select name="status">
    <option value="">All statuses</option>
    <?php foreach (['Pending', 'Approved', 'Rejected'] as $s): ?>
      <option value="<?= $s ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= $s ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn blue sm" type="submit">Filter</button>
  <a class="btn ghost sm" href="<?= h(page_url('leaves')) ?>">Clear</a>
</form>

<div class="table-wrap">
<?php if (!$leaves): ?>
  <div class="empty"><span class="em-ico">☘</span>No leave requests found.</div>
<?php else: ?>
  <table>
    <thead><tr><th>Employee</th><th>Type</th><th>From</th><th>To</th><th>Days</th><th>Reason</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($leaves as $l): ?>
      <tr>
        <td><strong><?= h($l['employee_name'] ?: $l['employee_id'] ?: '—') ?></strong></td>
        <td><?= h($l['leave_type'] ?: '—') ?></td>
        <td><?= h(fmt_date($l['from_date'] ?? null)) ?></td>
        <td><?= h(fmt_date($l['to_date'] ?? null)) ?></td>
        <td><?= (int) ($l['days'] ?? 1) ?></td>
        <td style="max-width:220px"><?= h($l['reason'] ?: '—') ?></td>
        <td><?= badge($l['status'] ?? 'Pending') ?></td>
        <td class="row-actions">
          <?php if (is_admin() && strtolower((string) ($l['status'] ?? '')) === 'pending'): ?>
            <form method="post" action="<?= h(page_url('leaves')) ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="decision"><input type="hidden" name="id" value="<?= h($l['id']) ?>"><input type="hidden" name="status" value="Approved">
              <button class="btn sm" type="submit">Approve</button>
            </form>
            <form method="post" action="<?= h(page_url('leaves')) ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="decision"><input type="hidden" name="id" value="<?= h($l['id']) ?>"><input type="hidden" name="status" value="Rejected">
              <button class="btn sm danger" type="submit">Reject</button>
            </form>
          <?php else: ?>
            <span style="color:var(--text-muted);font-size:12px"><?= h($l['approved_by_name'] ?: '') ?></span>
          <?php endif; ?>
          <?php if (is_super()): ?>
            <form method="post" action="<?= h(page_url('leaves')) ?>" onsubmit="return confirm('Delete this leave request?')">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= h($l['id']) ?>">
              <button class="btn sm ghost" type="submit">✕</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<div class="modal-backdrop" id="leave-modal" hidden>
  <div class="modal">
    <header><h3>Apply for Leave</h3><button class="btn ghost sm" type="button" data-close-modal="leave-modal">✕</button></header>
    <form method="post" action="<?= h(page_url('leaves')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="apply">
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
          <label class="field full">Leave type
            <select name="leave_type">
              <?php foreach (['Casual Leave', 'Sick Leave', 'Annual Leave', 'Emergency Leave', 'Unpaid Leave'] as $t): ?>
                <option value="<?= $t ?>"><?= $t ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field">From date <input name="from_date" type="date" required value="<?= h(post('from_date', '')) ?>"></label>
          <label class="field">To date <input name="to_date" type="date" required value="<?= h(post('to_date', '')) ?>"></label>
          <label class="field full">Reason <textarea name="reason" placeholder="Reason for leave…"><?= h(post('reason', '')) ?></textarea></label>
        </div>
      </div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="leave-modal">Cancel</button>
        <button class="btn primary" type="submit">Submit Request</button>
      </footer>
    </form>
  </div>
</div>
<?php render_footer(); ?>
