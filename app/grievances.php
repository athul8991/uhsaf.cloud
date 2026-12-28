<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_login();

$error = '';

if (is_post()) {
    verify_csrf();
    $action = (string) post('action', 'remark');
    try {
        if ($action === 'remark' && is_admin()) {
            $id = trim((string) post('id', ''));
            if ($id === '') throw new RuntimeException('Grievance not found.');
            $row = noco()->get('grievances', $id);
            if (!$row) throw new RuntimeException('Grievance not found.');
            $remarks = trim((string) post('admin_remarks', ''));
            $status = trim((string) post('status', ''));
            $update = [];
            if ($status !== '' && in_array($status, ['Pending', 'Open', 'In Review', 'Reviewed', 'Resolved', 'Closed'], true)) {
                $update['status'] = $status;
            }
            if ($remarks !== '') {
                $update['admin_remarks'] = $remarks;
            }
            if (!$update) throw new RuntimeException('Select a status or enter remarks to update.');
            $update['remarked_by'] = my_name();
            $update['remarked_at'] = date('Y-m-d H:i:s');
            noco()->update('grievances', $id, $update);
            notify_employee_row(
                $row['employee_record_id'] ?? null,
                'Grievance Update',
                'Your grievance "' . (string) ($row['subject'] ?? 'Grievance') . '" was updated' . (isset($update['status']) ? ' (' . $update['status'] . ')' : '') . (isset($update['admin_remarks']) ? ': ' . u_strimwidth($update['admin_remarks'], 0, 120, '...') : '.'),
                $row['employee_id'] ?? null,
                'grievances'
            );
            flash('success', 'Grievance updated.');
            redirect('grievances');
        }

        if ($action === 'submit' && !is_admin()) {
            $subject = trim((string) post('subject', ''));
            $message = trim((string) post('message', ''));
            if ($subject === '' || $message === '') throw new RuntimeException('Subject and message are required.');
            $emp = my_employee_record_id() ? store()->get('employees', my_employee_record_id()) : null;
            $empId = (string) ($emp['id'] ?? (my_employee_record_id() ?? ''));
            $empCode = (string) ($emp['employee_id'] ?? my_employee_code());
            $empName = (string) ($emp['full_name'] ?? my_name());
            store()->create('grievances', [
                'employee_record_id' => $empId !== '' ? $empId : null,
                'employee_id'        => $empCode,
                'employee_name'      => $empName,
                'subject'            => $subject,
                'message'            => $message,
                'status'             => 'Pending',
            ]);
            $who = trim($empName . ($empCode !== '' ? " ($empCode)" : ''));
            notify_admins('New Grievance', ($who !== '' ? $who : 'An employee') . ' submitted a grievance: ' . $subject . '.', 'grievances');
            flash('success', 'Grievance submitted.');
            redirect('grievances');
        }

        throw new RuntimeException('Not authorized.');
    } catch (Throwable $e) {
        error_log('UHSAF grievance action failed: ' . $e->getMessage());
        flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Unable to submit grievance.');
        redirect('grievances');
    }
}

$rows = is_admin() ? safe_list('grievances') : employee_owned_rows('grievances');
$allRows = $rows;
$q = strtolower(trim((string) get_param('q', '')));
if ($q !== '') {
    $rows = array_values(array_filter($rows, fn($g) =>
        str_contains(strtolower((string) ($g['employee_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($g['employee_id'] ?? '')), $q) ||
        str_contains(strtolower((string) ($g['subject'] ?? '')), $q) ||
        str_contains(strtolower((string) ($g['message'] ?? '')), $q) ||
        str_contains(strtolower((string) ($g['status'] ?? '')), $q) ||
        str_contains(strtolower((string) ($g['admin_remarks'] ?? '')), $q)
    ));
}
$statusFilter = (string) get_param('status', '');
if ($statusFilter !== '') {
    $rows = array_values(array_filter($rows, fn($g) => strtolower((string) ($g['status'] ?? '')) === strtolower($statusFilter)));
}
$total = count($allRows);
$open = count(array_filter($allRows, fn($g) => in_array(strtolower((string) ($g['status'] ?? 'Pending')), ['pending', 'open'], true)));
$resolved = count(array_filter($allRows, fn($g) => in_array(strtolower((string) ($g['status'] ?? '')), ['resolved', 'closed'], true)));
$inReview = count(array_filter($allRows, fn($g) => in_array(strtolower((string) ($g['status'] ?? '')), ['in review', 'reviewed'], true)));

$grievanceStats = [
    ['label' => 'Total', 'num' => $total, 'ico' => '&#9673;', 'cls' => 'saffron'],
    ['label' => 'Pending / Open', 'num' => $open, 'ico' => '&#9788;', 'cls' => ''],
    ['label' => 'In Review / Reviewed', 'num' => $inReview, 'ico' => '&#9998;', 'cls' => 'green'],
    ['label' => 'Resolved / Closed', 'num' => $resolved, 'ico' => '&#10003;', 'cls' => 'blue'],
];

render_header('Grievances', 'grievances');
?>
<div class="page-head">
  <div><h1>Grievances</h1><div class="sub"><?= is_admin() ? 'Review employee grievances and add remarks' : 'Submit a grievance and track admin remarks' ?></div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>Refresh</button>
    <?php if (!is_admin()): ?>
      <button class="btn primary" <?= modal_open_attrs('grievance-add-modal', [], ['reset' => 1, 'title' => 'New Grievance', 'submit-label' => 'Submit Grievance']) ?>>+ New Grievance</button>
    <?php endif; ?>
  </div>
</div>

<div class="stats">
<?php foreach ($grievanceStats as $s): ?>
  <div class="card tilt stat <?= h($s['cls']) ?>">
    <div class="icon"><?= $s['ico'] ?></div>
    <div><div class="num"><?= (int) $s['num'] ?></div><div class="lbl"><?= h($s['label']) ?></div></div>
  </div>
<?php endforeach; ?>
</div>

<form class="search-bar" method="get" action="<?= h(page_url('grievances')) ?>">
  <input type="search" name="q" list="grievance-suggestions" autocomplete="off" placeholder="Search employee, subject, message, status..." value="<?= h(get_param('q', '')) ?>">
  <?php suggestions_datalist($allRows, ['employee_name', 'employee_id', 'subject', 'status', 'admin_remarks'], 'grievance-suggestions'); ?>
  <select name="status">
    <option value="">All statuses</option>
    <?php foreach (['Pending', 'Open', 'In Review', 'Reviewed', 'Resolved', 'Closed'] as $s): ?>
      <option value="<?= $s ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= $s ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn blue sm" type="submit">Filter</button>
  <a class="btn ghost sm" href="<?= h(page_url('grievances')) ?>">Clear</a>
</form>

<div class="table-wrap">
<?php if (!$rows): ?>
  <div class="empty"><span class="em-ico">!</span>No grievances found.</div>
<?php else: ?>
  <table>
    <thead><tr>
      <?php if (is_admin()): ?><th>Employee</th><?php endif; ?>
      <th>Action</th>
      <th>Subject</th><th>Message</th><th>Status</th><th>Admin Remarks</th><th>Remarked By</th><th>Date</th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $g): ?>
      <tr>
        <?php if (is_admin()): ?>
          <td><?= h($g['employee_name'] ?? '') ?><div class="muted" style="font-size:11px"><?= h($g['employee_id'] ?? '') ?></div></td>
        <?php endif; ?>
        <?php
          $gFill = [
              'id' => (string) ($g['id'] ?? ''),
              '_g_employee' => trim((string) ($g['employee_name'] ?? '') . ' ' . ((string) ($g['employee_id'] ?? '') !== '' ? '(' . $g['employee_id'] . ')' : '')),
              '_g_subject' => (string) ($g['subject'] ?? ''),
              '_g_message' => (string) ($g['message'] ?? ''),
              '_g_status_current' => (string) ($g['status'] ?? 'Pending'),
              '_g_current_remarks' => (string) ($g['admin_remarks'] ?? ''),
          ];
          $empViewFill = [
              '_gv_subject' => (string) ($g['subject'] ?? ''),
              '_gv_message' => (string) ($g['message'] ?? ''),
              '_gv_status' => (string) ($g['status'] ?? 'Pending'),
              '_gv_remarks' => (string) (($g['admin_remarks'] ?? '') ?: 'No remarks yet.'),
              '_gv_remarked_by' => trim((string) ($g['remarked_by'] ?? '') . ((string) ($g['remarked_at'] ?? '') !== '' ? ' (' . fmt_date($g['remarked_at'] ?? null, 'd M Y H:i') . ')' : '')),
              '_gv_date' => fmt_date($g['created_at'] ?? null, 'd M Y'),
          ];
        ?>
        <td class="row-actions">
          <?php if (is_admin()): ?>
            <button class="btn sm ghost" <?= modal_open_attrs('grievance-modal', $gFill, ['reset' => 1, 'title' => 'View Grievance', 'submit-label' => 'Save']) ?>>View</button>
            <button class="btn sm blue" <?= modal_open_attrs('grievance-modal', $gFill, ['reset' => 1, 'title' => 'Add Remarks / Status', 'submit-label' => 'Save', 'focus' => 'g_admin_remarks']) ?>>Add Remarks</button>
          <?php else: ?>
            <button class="btn sm ghost" <?= modal_open_attrs('grievance-view-modal', $empViewFill, ['reset' => 1, 'title' => 'Grievance Details']) ?>>View</button>
          <?php endif; ?>
        </td>
        <td><strong><?= h($g['subject'] ?? '') ?></strong></td>
        <td style="max-width:260px;white-space:normal"><?= h(u_substr((string) ($g['message'] ?? ''), 0, 80)) ?><?= mb_strlen((string) ($g['message'] ?? '')) > 80 ? '...' : '' ?></td>
        <td><?= badge($g['status'] ?? 'Pending') ?></td>
        <td style="max-width:260px;white-space:normal"><?= h(($g['admin_remarks'] ?? '') ?: '-') ?></td>
        <td><?= h(($g['remarked_by'] ?? '') ?: '-') ?><div class="muted" style="font-size:11px"><?= h(fmt_date($g['remarked_at'] ?? null, 'd M Y H:i')) ?></div></td>
        <td><?= h(fmt_date($g['created_at'] ?? null, 'd M Y')) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<?php if (is_admin()): ?>
<div class="modal-backdrop" id="grievance-modal" hidden>
  <div class="modal">
    <header><h3>Review Grievance</h3><button class="btn ghost sm" type="button" data-close-modal="grievance-modal">x</button></header>
    <form method="post" action="<?= h(page_url('grievances')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="remark"><input type="hidden" name="id" id="g_id">
      <div class="body">
        <div class="form-grid">
          <div class="field full"><div style="font-size:12px;color:var(--text-muted)">Employee</div><div id="_g_employee" style="font-weight:700"></div></div>
          <div class="field full"><div style="font-size:12px;color:var(--text-muted)">Subject</div><div id="_g_subject" style="font-weight:700"></div></div>
          <div class="field full"><div style="font-size:12px;color:var(--text-muted)">Message</div><div id="_g_message" style="white-space:pre-wrap"></div></div>
          <div class="field"><div style="font-size:12px;color:var(--text-muted)">Current Status</div><div id="_g_status_current"></div></div>
          <div class="field full"><div style="font-size:12px;color:var(--text-muted)">Current Remarks</div><div id="_g_current_remarks" style="white-space:pre-wrap"></div></div>
          <label class="field">Update Status (optional)
            <select name="status" id="g_status">
              <option value="">- Keep current -</option>
              <?php foreach (['Pending', 'Open', 'In Review', 'Reviewed', 'Resolved', 'Closed'] as $s): ?><option value="<?= $s ?>"><?= $s ?></option><?php endforeach; ?>
            </select>
          </label>
          <label class="field full">Add Remarks (optional) <textarea name="admin_remarks" id="g_admin_remarks" style="min-height:100px" placeholder="Write new remarks for the employee (leave blank to keep current remarks)..."></textarea></label>
        </div>
      </div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="grievance-modal">Cancel</button>
        <button class="btn primary" type="submit">Save</button>
      </footer>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if (!is_admin()): ?>
<div class="modal-backdrop" id="grievance-view-modal" hidden>
  <div class="modal">
    <header><h3>Grievance Details</h3><button class="btn ghost sm" type="button" data-close-modal="grievance-view-modal">x</button></header>
    <div class="body">
      <div class="form-grid">
        <div class="field full"><div style="font-size:12px;color:var(--text-muted)">Subject</div><div id="_gv_subject" style="font-weight:700"></div></div>
        <div class="field full"><div style="font-size:12px;color:var(--text-muted)">Message</div><div id="_gv_message" style="white-space:pre-wrap"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Status</div><div id="_gv_status"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Submitted</div><div id="_gv_date"></div></div>
        <div class="field full"><div style="font-size:12px;color:var(--text-muted)">Admin / Super Admin Remarks</div><div id="_gv_remarks" style="white-space:pre-wrap"></div></div>
        <div class="field full"><div style="font-size:12px;color:var(--text-muted)">Remarked By</div><div id="_gv_remarked_by"></div></div>
      </div>
    </div>
    <footer><button class="btn ghost" type="button" data-close-modal="grievance-view-modal">Close</button></footer>
  </div>
</div>

<div class="modal-backdrop" id="grievance-add-modal" hidden>
  <div class="modal">
    <header><h3>New Grievance</h3><button class="btn ghost sm" type="button" data-close-modal="grievance-add-modal">x</button></header>
    <form method="post" action="<?= h(page_url('grievances')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="submit">
      <div class="body">
        <div class="form-grid">
          <label class="field full">Subject <input name="subject" required placeholder="Enter grievance subject"></label>
          <label class="field full">Message <textarea name="message" required style="min-height:120px" placeholder="Describe your grievance..."></textarea></label>
        </div>
      </div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="grievance-add-modal">Cancel</button>
        <button class="btn primary" type="submit">Submit Grievance</button>
      </footer>
    </form>
  </div>
</div>
<?php endif; ?>
<?php render_footer(); ?>
