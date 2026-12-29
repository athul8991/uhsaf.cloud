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
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        redirect('events');
    }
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
$registrations = safe_list('registrations');
$totalStudents = count($registrations);
$participatedStudents = 0;
$waitingStudents = 0;
$regByEvent = [];
$isParticipated = static function (array $r): bool {
    $st = strtolower(trim((string) ($r['status'] ?? ($r['participation_status'] ?? ($r['participated'] ?? '')))));
    return in_array($st, ['participated', 'present', 'attended', 'yes', '1', 'true'], true);
};
foreach ($registrations as $r) {
    $st = strtolower(trim((string) ($r['status'] ?? ($r['participation_status'] ?? ($r['participated'] ?? '')))));
    if ($isParticipated($r)) $participatedStudents++;
    else $waitingStudents++;
    $en = trim((string) ($r['event_name'] ?? ''));
    if ($en !== '') {
        $key = strtolower($en);
        if (!isset($regByEvent[$key])) $regByEvent[$key] = ['total' => 0, 'participated' => 0, 'waiting' => 0];
        $regByEvent[$key]['total']++;
        if ($isParticipated($r)) $regByEvent[$key]['participated']++;
        else $regByEvent[$key]['waiting']++;
    }
}
$pendingRegStudents = count(array_filter($registrations, fn($r) => ((float) ($r['amount'] ?? 0) > 0) || strtolower((string) ($r['status'] ?? '')) === 'pending'));
$registeredRegStudents = $totalStudents - $pendingRegStudents;
$eventStats = [
    ['label' => 'Total Events', 'num' => $totalEvents, 'ico' => '&#9673;', 'cls' => 'saffron'],
    ['label' => 'Completed', 'num' => $completedEvents, 'ico' => '&#10003;', 'cls' => 'green'],
    ['label' => 'Pending', 'num' => $pendingEvents, 'ico' => '&#9788;', 'cls' => ''],
    ['label' => 'Total Students', 'num' => $totalStudents, 'ico' => '&#9786;', 'cls' => 'saffron'],
    ['label' => 'Pending Students', 'num' => $pendingRegStudents, 'ico' => '&#9788;', 'cls' => 'blue'],
    ['label' => 'Registered Students', 'num' => $registeredRegStudents, 'ico' => '&#10003;', 'cls' => 'green'],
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

// Event host options come from visited schools.
$visitedSchools = [];
foreach (safe_list('visits') as $v) {
    $name = trim((string) ($v['school_name'] ?? ''));
    if ($name !== '' && !in_array($name, $visitedSchools, true)) $visitedSchools[] = $name;
}
sort($visitedSchools, SORT_NATURAL | SORT_FLAG_CASE);

render_header('Events', 'events');
?>
<div class="page-head">
  <div><h1>Events</h1><div class="sub">Event schedule - Admin &amp; Super Admin</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button>
    <button class="btn primary" <?= modal_open_attrs('event-modal', [], ['reset' => 1, 'title' => 'Schedule Event', 'submit-label' => 'Create Event']) ?>>+ Schedule Event</button>
  </div>
</div>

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
    <thead><tr><th>Event</th><th>Students (Total / Part. / Wait.)</th><th>Date</th><th>Time</th><th>Location</th><th>Host</th><th>Employee</th><th>Feedback</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><strong><?= h($r['event_name'] ?: '') ?></strong></td>
        <?php $rc = $regByEvent[strtolower(trim((string) ($r['event_name'] ?? '')))] ?? ['total' => 0, 'participated' => 0, 'waiting' => 0]; ?>
        <td><?= (int) $rc['total'] ?> <span class="muted">(<?= (int) $rc['participated'] ?> / <?= (int) $rc['waiting'] ?>)</span></td>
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
          <button class="btn sm ghost" <?= modal_open_attrs('feedback-modal', [
              'id' => $r['id'], 'feedback' => $r['feedback'] ?? '',
              '_feedback_event' => trim(($r['event_name'] ?? '') . ' - ' . fmt_date($r['event_date'] ?? null) . ' ' . fmt_time($r['event_time'] ?? null)),
          ], ['reset' => 1, 'title' => 'Event Feedback']) ?>>Feedback</button>
          <button class="btn sm ghost" <?= modal_open_attrs('event-modal', [
              'id' => $r['id'], 'event_name' => $r['event_name'] ?? '',
              'event_date' => substr((string) ($r['event_date'] ?? ''), 0, 10),
              'event_time' => substr((string) ($r['event_time'] ?? ''), 0, 5),
              'location' => $r['location'] ?? '', 'host_name' => $r['host_name'] ?? '',
              'employee_id' => $r['employee_id'] ?? '',
          ], ['reset' => 1, 'mode' => 'edit', 'title' => 'Edit Event', 'submit-label' => 'Save Changes']) ?>>Edit</button>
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

<div class="modal-backdrop" id="event-modal" hidden>
  <div class="modal">
    <header><h3>Schedule Event</h3><button class="btn ghost sm" type="button" data-close-modal="event-modal">✕</button></header>
    <form method="post" action="<?= h(page_url('events')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="">
      <div class="body"><div class="form-grid">
        <label class="field full">Event name <input name="event_name" required value="" placeholder="Event name"></label>
        <label class="field">Date <input name="event_date" type="date" value=""></label>
        <label class="field">Time <input name="event_time" type="time" value=""></label>
        <label class="field">Event location <input name="location" value="" placeholder="Location"></label>
        <label class="field">Event host (visited schools)
          <select name="host_name" required>
            <option value="">- Select visited school -</option>
            <?php foreach ($visitedSchools as $school): ?>
              <option value="<?= h($school) ?>"><?= h($school) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field full">Employee reference
          <select name="employee_id">
            <option value="">-- Select employee --</option>
            <?php foreach ($employees as $e): $code = (string) ($e['employee_id'] ?: $e['id']); ?>
              <option value="<?= h($code) ?>">
                <?= h(($e['full_name'] ?? 'Unnamed') . ' (' . ($e['employee_id'] ?: $e['id']) . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
      </div></div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="event-modal">Cancel</button>
        <button class="btn primary" type="submit">Create Event</button>
      </footer>
    </form>
  </div>
</div>

<div class="modal-backdrop" id="feedback-modal" hidden>
  <div class="modal">
    <header><h3>Event Feedback</h3><button class="btn ghost sm" type="button" data-close-modal="feedback-modal">✕</button></header>
    <form method="post" action="<?= h(page_url('events')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="feedback">
      <input type="hidden" name="id" value="">
      <div class="body"><div class="form-grid">
        <div class="field full" id="_feedback_event" style="color:var(--text-muted);font-size:13px"></div>
        <label class="field full">Feedback
          <textarea name="feedback" rows="5" placeholder="Add feedback from admin..."></textarea>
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

