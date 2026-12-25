<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_admin();

$error = '';
$employees = safe_list('employees');

$resolveEmployee = static function (string $code) use ($employees): ?array {
    foreach ($employees as $e) {
        if ((string) ($e['employee_id'] ?? '') === $code || (string) ($e['id'] ?? '') === $code) return $e;
    }
    return null;

};

if (is_post()) {
    verify_csrf();
    $action = (string) post('action', 'save');
    try {
        if ($action === 'save') {
            $eventName = trim((string) post('event_name', ''));
            if ($eventName === '') throw new RuntimeException('Event name is required.');

            $empCode = trim((string) post('employee_id', ''));
            $employee = $empCode !== '' ? $resolveEmployee($empCode) : null;
            $recordId = $employee ? (string) ($employee['id'] ?? '') : null;
            $empName = $employee ? (string) ($employee['full_name'] ?? '') : trim((string) post('employee_name', ''));

            $data = [
                'event_name'         => $eventName,
                'event_date'         => post('event_date') ?: null,
                'event_time'         => post('event_time') ?: null,
                'location'           => trim((string) post('location', '')),
                'host_name'          => trim((string) post('host_name', '')),
                'employee_record_id' => $recordId !== '' ? $recordId : null,
                'employee_id'        => $empCode,
                'employee_name'      => $empName,
            ];
            $id = post('id');
            if ($id) store()->update('events', $id, $data);
            else store()->create('events', $data);
            flash('success', $id ? 'Event updated.' : 'Event scheduled.');
            redirect('events');
        } elseif ($action === 'feedback') {
            $id = (string) post('id', '');
            if ($id === '') throw new RuntimeException('Missing event.');
            $feedback = trim((string) post('feedback', ''));
            store()->update('events', $id, [
                'feedback'    => $feedback,
                'feedback_by' => my_name(),
                'feedback_at' => date('Y-m-d H:i:s'),
            ]);
            flash('success', 'Feedback saved.');
            redirect('events');
        } elseif ($action === 'delete' && is_super()) {
            store()->destroy('events', post('id'));
            flash('success', 'Event deleted.');
            redirect('events');
        }
    } catch (Throwable $e) { $error = $e->getMessage(); }
}

$rows = safe_list('events');
$today = date('Y-m-d');
$totalEvents = count($rows);
$completedEvents = 0;
$pendingEvents = 0;
foreach ($rows as $ev) {
    $d = substr((string) ($ev['event_date'] ?? ''), 0, 10);
    if ($d !== '' && $d < $today) $completedEvents++;
    else $pendingEvents++; // today/future/unscheduled treated as pending
}
$eventStats = [
    ['label' => 'Total Events', 'num' => $totalEvents, 'ico' => '◈', 'cls' => 'saffron'],
    ['label' => 'Completed', 'num' => $completedEvents, 'ico' => '✓', 'cls' => 'green'],
    ['label' => 'Pending', 'num' => $pendingEvents, 'ico' => '◷', 'cls' => ''],
];
$empById = [];
$empByCode = [];
foreach ($employees as $e) {
    $empById[(string) ($e['id'] ?? '')] = $e;
    $code = (string) ($e['employee_id'] ?? '');
    if ($code !== '') $empByCode[strtolower($code)] = $e;
}
foreach ($rows as &$r) {
    $emp = $empById[(string) ($r['employee_record_id'] ?? '')] ?? $empByCode[strtolower((string) ($r['employee_id'] ?? ''))] ?? null;
    if ($emp) {
        $r['employee_name'] = $r['employee_name'] ?: ($emp['full_name'] ?? '');
        $r['employee_id'] = $r['employee_id'] ?: ($emp['employee_id'] ?? '');
        $r['_employee_label'] = ($emp['full_name'] ?? 'Unnamed') . ' (' . ($emp['employee_id'] ?: $emp['id']) . ')';
    } else {
        $r['_employee_label'] = trim((string) ($r['employee_name'] ?? ''));
        $code = trim((string) ($r['employee_id'] ?? ''));
        if ($code !== '') $r['_employee_label'] = trim($r['_employee_label'] . ' (' . $code . ')');
    }
}
unset($r);

$editing = null;
$feedbackFor = null;
if (get_param('edit')) {
    foreach ($rows as $r) if ((string) $r['id'] === (string) get_param('edit')) { $editing = $r; break; }
}
if (get_param('feedback')) {
    foreach ($rows as $r) if ((string) $r['id'] === (string) get_param('feedback')) { $feedbackFor = $r; break; }
}

// Event host options come from visited schools.
$visitedSchools = [];
foreach (safe_list('visits') as $v) {
    $name = trim((string) ($v['school_name'] ?? ''));
    if ($name !== '' && !in_array($name, $visitedSchools, true)) $visitedSchools[] = $name;
}
sort($visitedSchools, SORT_NATURAL | SORT_FLAG_CASE);
$currentHost = trim((string) ($editing['host_name'] ?? ''));
if ($currentHost !== '' && !in_array($currentHost, $visitedSchools, true)) $visitedSchools[] = $currentHost;

render_header('Events', 'events');
?>
<div class="page-head">
  <div><h1>Events</h1><div class="sub">Event schedule - Admin &amp; Super Admin</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button><div class="actions">
    <button class="btn primary" type="button" onclick="openModal('event-modal')">+ Schedule Event</button>
  </div>
</div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>

<div class="stats">
<?php foreach ($eventStats as $s): ?>
  <div class="card tilt stat <?= h($s['cls']) ?>">
    <div class="icon"><?= $s['ico'] ?></div>
    <div><div class="num"><?= (int) $s['num'] ?></div><div class="lbl"><?= h($s['label']) ?></div></div>
  </div>
<?php endforeach; ?>
</div>

<div class="table-wrap">
<?php if (!$rows): ?><div class="empty"><span class="em-ico">*</span>No events scheduled yet.</div><?php else: ?>
  <table>
    <thead><tr><th>Event</th><th>Date</th><th>Time</th><th>Location</th><th>Host</th><th>Employee</th><th>Feedback</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><strong><?= h($r['event_name'] ?: '') ?></strong></td>
        <td><?= h(fmt_date($r['event_date'] ?? null)) ?></td>
        <td><?= h(fmt_time($r['event_time'] ?? null)) ?></td>
        <td><?= h($r['location'] ?: '') ?></td>
        <td><?= h($r['host_name'] ?: '') ?></td>
        <td><?= h($r['_employee_label'] ?: '-') ?></td>
        <td style="max-width:260px">
          <?php if (!empty($r['feedback'])): ?>
            <div><?= h(u_strimwidth((string) $r['feedback'], 0, 90, '')) ?></div>
            <div style="font-size:11px;color:var(--text-muted)"><?= h($r['feedback_by'] ?: '') ?> <?= h($r['feedback_at'] ? fmt_date($r['feedback_at']) : '') ?></div>
          <?php else: ?>
            <span style="color:var(--text-muted)">No feedback</span>
          <?php endif; ?>
        </td>
        <td class="row-actions">
          <a class="btn sm ghost" href="<?= h(page_url('events', ['feedback' => $r['id']])) ?>">Feedback</a>
          <a class="btn sm ghost" href="<?= h(page_url('events', ['edit' => $r['id']])) ?>">Edit</a>
          <?php if (is_super()): ?>
            <form method="post" action="<?= h(page_url('events')) ?>" onsubmit="return confirm('Delete this event?')">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= h($r['id']) ?>">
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

<div class="modal-backdrop" id="event-modal" <?= $editing && !$feedbackFor ? '' : 'hidden' ?>>
  <div class="modal">
    <header><h3><?= $editing ? 'Edit Event' : 'Schedule Event' ?></h3><button class="btn ghost sm" type="button" data-close-modal="event-modal"></button></header>
    <form method="post" action="<?= h(page_url('events')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <?php if ($editing): ?><input type="hidden" name="id" value="<?= h($editing['id']) ?>"><?php endif; ?>
      <div class="body"><div class="form-grid">
        <label class="field full">Event name <input name="event_name" required value="<?= h($editing['event_name'] ?? '') ?>" placeholder="Event name"></label>
        <label class="field">Date <input name="event_date" type="date" value="<?= h(substr((string) ($editing['event_date'] ?? ''), 0, 10)) ?>"></label>
        <label class="field">Time <input name="event_time" type="time" value="<?= h(substr((string) ($editing['event_time'] ?? ''), 0, 5)) ?>"></label>
        <label class="field">Event location <input name="location" value="<?= h($editing['location'] ?? '') ?>" placeholder="Location"></label>
        <label class="field">Event host (visited schools)
          <select name="host_name" required>
            <option value="">- Select visited school -</option>
            <?php foreach ($visitedSchools as $school): ?>
              <option value="<?= h($school) ?>" <?= (($editing['host_name'] ?? '') === $school) ? 'selected' : '' ?>><?= h($school) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field full">Employee reference
                    <select name="employee_id">
            <option value="">-- Select employee --</option>
            <?php foreach ($employees as $e): $code = (string) ($e['employee_id'] ?: $e['id']); ?>
              <?php
                $selected = ((string) ($editing['employee_id'] ?? '') === $code)
                    || ((string) ($editing['employee_record_id'] ?? '') === (string) ($e['id'] ?? ''));
              ?>
              <option value="<?= h($code) ?>" <?= $selected ? 'selected' : '' ?>>
                <?= h(($e['full_name'] ?? 'Unnamed') . ' (' . ($e['employee_id'] ?: $e['id']) . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
      </div></div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="event-modal">Cancel</button>
        <button class="btn primary" type="submit"><?= $editing ? 'Save Changes' : 'Create Event' ?></button>
      </footer>
    </form>
  </div>
</div>

<div class="modal-backdrop" id="feedback-modal" <?= $feedbackFor ? '' : 'hidden' ?>>
  <div class="modal">
    <header><h3>Event Feedback</h3><button class="btn ghost sm" type="button" data-close-modal="feedback-modal"></button></header>
    <form method="post" action="<?= h(page_url('events')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="feedback">
      <input type="hidden" name="id" value="<?= h($feedbackFor['id'] ?? '') ?>">
      <div class="body"><div class="form-grid">
        <div class="field full" style="color:var(--text-muted);font-size:13px">
          <strong style="color:var(--strong)"><?= h($feedbackFor['event_name'] ?? '') ?></strong>
          <?= $feedbackFor ? ' - ' . h(fmt_date($feedbackFor['event_date'] ?? null)) . ' ' . h(fmt_time($feedbackFor['event_time'] ?? null)) : '' ?>
        </div>
        <label class="field full">Feedback
          <textarea name="feedback" rows="5" placeholder="Add feedback from admin..."><?= h($feedbackFor['feedback'] ?? '') ?></textarea>
        </label>
      </div></div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="feedback-modal">Cancel</button>
        <button class="btn primary" type="submit">Save Feedback</button>
      </footer>
    </form>
  </div>
</div>
<?php render_footer(); ?>

