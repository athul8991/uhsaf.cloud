<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_admin();

$error = '';
$employees = safe_list('employees');
$allOurEvents = safe_list('our_events');
$itemsById = [];
foreach ($allOurEvents as $oe) {
    $oid = (string) ($oe['id'] ?? '');
    if ($oid !== '') $itemsById[$oid] = $oe;
}
$eventItemOptions = array_values(array_filter($allOurEvents, static function ($oe) {
    return strtolower(trim((string) ($oe['status'] ?? 'Active'))) === 'active';
}));
usort($eventItemOptions, static fn($a, $b) => strcasecmp((string) ($a['event_name'] ?? ''), (string) ($b['event_name'] ?? '')));
$itemLabels = [];
foreach ($allOurEvents as $oe) {
    $oid = (string) ($oe['id'] ?? '');
    if ($oid !== '') $itemLabels[$oid] = (string) ($oe['event_name'] ?? '');
}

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

            $id = trim((string) post('id', ''));
            $existingEvent = null;
            if ($id !== '') {
                $existingEvent = store()->get('events', $id);
                if (!$existingEvent) throw new RuntimeException('Event not found.');
            }
            $alreadySelectedIds = $existingEvent ? event_row_selected_item_ids($existingEvent, $allOurEvents) : [];
            $submittedItems = post('event_items', []);
            if (!is_array($submittedItems)) $submittedItems = ($submittedItems === '' || $submittedItems === null) ? [] : [$submittedItems];
            // Never trust browser values: every ID must exist in our_events and be Active (or already on this event).
            [$validItemIds, $selectedItemNames] = validate_event_dropdown_item_ids($submittedItems, $allOurEvents, $id, $alreadySelectedIds);

            $hostName = trim((string) post('host_name', ''));
            $coordName = trim((string) post('coordinator_name', ''));
            $coordNumber = trim((string) post('coordinator_number', ''));

            $hallTicketDate = trim((string) post('hall_ticket_date', ''));
            if ($hallTicketDate !== '') {
                $dt = DateTime::createFromFormat('Y-m-d', $hallTicketDate);
                if (!$dt || $dt->format('Y-m-d') !== $hallTicketDate) {
                    throw new RuntimeException('Hall ticket distribution date must be a valid date.');
                }
            } else {
                $hallTicketDate = null;
            }

            $data = [
                'event_name'         => $eventName,
                'event_date'         => post('event_date') ?: null,
                'event_time'         => post('event_time') ?: null,
                'hall_ticket_date'   => $hallTicketDate,
                'host_name'          => $hostName,
                'employee_record_id' => $recordId !== '' ? $recordId : null,
                'employee_id'        => $empCode,
                'employee_name'      => $empName,
                'coordinator_name'   => $coordName !== '' ? $coordName : null,
                'coordinator_number' => $coordNumber !== '' ? $coordNumber : null,
                'event_items'        => json_encode(array_values($validItemIds), JSON_UNESCAPED_UNICODE),
            ];
            if ($id !== '') {
                store()->update('events', $id, $data);
                $savedEventId = (int) $id;
            } else {
                $created = store()->create('events', $data);
                $savedEventId = (int) ($created['id'] ?? 0);
            }
            // Keep the host school's coordinator details (and field_app visit data) in sync when provided.
            sync_event_coordinator_to_school_visits($hostName, $coordName, $coordNumber);
            // Keep our_events.event_id in sync so these items appear under this Event in Student Registration.
            $otherAffectedEventIds = $savedEventId > 0
                ? sync_our_events_for_event($savedEventId, $validItemIds, $allOurEvents)
                : [];
            if ($otherAffectedEventIds) sync_event_items_json_for_events($otherAffectedEventIds);
            flash('success', $id !== '' ? 'Event updated.' : 'Event scheduled.');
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
        $msg = $e->getMessage();
        if (str_contains($msg, 'hall_ticket_date') && (str_contains($msg, 'Unknown column') || str_contains($msg, '1054'))) {
            $msg = 'Database column events.hall_ticket_date is missing. Please run migration_event_hall_ticket_date.sql in phpMyAdmin first.';
        } elseif ((str_contains($msg, 'coordinator_name') || str_contains($msg, 'coordinator_number')) && (str_contains($msg, 'Unknown column') || str_contains($msg, '1054'))) {
            $msg = 'Database columns events.coordinator_name / events.coordinator_number are missing. Please run migration_event_coordinator.sql in phpMyAdmin first.';
        } elseif (str_contains($msg, 'event_items') && (str_contains($msg, 'Unknown column') || str_contains($msg, '1054'))) {
            $msg = 'Database column events.event_items is missing. Please run migration_event_items.sql in phpMyAdmin first.';
        }
        flash('error', $msg);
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
        $r['employee_name'] = ($r['employee_name'] ?? '') ?: ($emp['full_name'] ?? '');
        $r['employee_id'] = ($r['employee_id'] ?? '') ?: ($emp['employee_id'] ?? '');
        $r['_employee_label'] = ($emp['full_name'] ?? 'Unnamed') . ' (' . ($emp['employee_id'] ?: $emp['id']) . ')';
    } else {
        $r['_employee_label'] = trim((string) ($r['employee_name'] ?? ''));
        $code = trim((string) ($r['employee_id'] ?? ''));
        if ($code !== '') $r['_employee_label'] = trim($r['_employee_label'] . ' (' . $code . ')');
    }
    $itemIds = event_row_selected_item_ids($r, $allOurEvents);
    $itemNames = event_row_item_names($r, $itemsById, $allOurEvents);
    $r['_item_ids'] = $itemIds;
    $r['_item_names'] = $itemNames;
    $r['_item_names_label'] = implode(', ', $itemNames);
}
unset($r);
$allRows = $rows;
$q = strtolower(trim((string) get_param('q', '')));
if ($q !== '') {
    $rows = array_values(array_filter($rows, static fn($r) =>
        str_contains(strtolower((string) ($r['event_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['_item_names_label'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['host_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['coordinator_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['coordinator_number'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['hall_ticket_date'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['_employee_label'] ?? '')), $q)
    ));
}
$suggestionRows = $allRows;
foreach ($allRows as $sr) {
    foreach (($sr['_item_names'] ?? []) as $iname) {
        $suggestionRows[] = ['event_item' => $iname];
    }
}

// Event host options come from visited schools; coordinator details come from each selected school.
$coordinatorBySchool = school_coordinator_map();
$visitedSchools = [];
foreach (safe_list('visits') as $v) {
    $name = trim((string) ($v['school_name'] ?? ''));
    if ($name !== '' && !in_array($name, $visitedSchools, true)) $visitedSchools[] = $name;
}
sort($visitedSchools, SORT_NATURAL | SORT_FLAG_CASE);

render_header('Events', 'events');
?>
<div class="page-head">
  <div><h1>Events</h1><div class="sub">Event schedule</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button>
    <button class="btn primary" <?= modal_open_attrs('event-modal', ['id' => '', '_selected_event_item_ids' => []], ['reset' => 1, 'title' => 'Schedule Event', 'submit-label' => 'Create Event']) ?>>+ Schedule Event</button>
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

<form class="search-bar" method="get" action="<?= h(page_url('events')) ?>">
  <input type="search" name="q" list="events-suggestions" autocomplete="off" placeholder="Search event, event item, host, hall ticket date..." value="<?= h(get_param('q', '')) ?>">
  <?php suggestions_datalist($suggestionRows, ['event_name', 'event_item', 'host_name', 'coordinator_name', 'coordinator_number', 'hall_ticket_date'], 'events-suggestions'); ?>
  <button class="btn blue sm" type="submit">Search</button>
  <a class="btn ghost sm" href="<?= h(page_url('events')) ?>">Clear</a>
</form>

<div class="table-wrap">
<?php if (!$rows): ?><div class="empty"><span class="em-ico">*</span><?= $q !== '' ? 'No matching events found.' : 'No events scheduled yet.' ?></div><?php else: ?>
  <table>
    <thead><tr><th>Event</th><th>Event Items</th><th>Students (Total / Part. / Wait.)</th><th>Date</th><th>Time</th><th>Hall Ticket Distribution</th><th>Host</th><th>Employee</th><th>Feedback</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="<?= h(page_url('view-event', ['id' => $r['id']])) ?>" style="color:inherit;text-decoration:none"><strong><?= h($r['event_name'] ?: '') ?></strong></a></td>
        <td><?= !empty($r['_item_names_label']) ? h($r['_item_names_label']) : '<span class="muted">-</span>' ?></td>
        <?php $rc = $regByEvent[strtolower(trim((string) ($r['event_name'] ?? '')))] ?? ['total' => 0, 'participated' => 0, 'waiting' => 0]; ?>
        <td><?= (int) $rc['total'] ?> <span class="muted">(<?= (int) $rc['participated'] ?> / <?= (int) $rc['waiting'] ?>)</span></td>
        <td><?= h(fmt_date($r['event_date'] ?? null)) ?></td>
        <td><?= h(fmt_time($r['event_time'] ?? null)) ?></td>
        <td><?= h(fmt_date($r['hall_ticket_date'] ?? null)) ?></td>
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
          <a class="btn sm ghost" href="<?= h(page_url('view-event', ['id' => $r['id']])) ?>">View</a>
          <button class="btn sm ghost" <?= modal_open_attrs('feedback-modal', [
              'id' => $r['id'], 'feedback' => $r['feedback'] ?? '',
              '_feedback_event' => trim(($r['event_name'] ?? '') . ' - ' . fmt_date($r['event_date'] ?? null) . ' ' . fmt_time($r['event_time'] ?? null)),
          ], ['reset' => 1, 'title' => 'Event Feedback']) ?>>Feedback</button>
          <button class="btn sm ghost" <?= modal_open_attrs('event-modal', [
              'id' => $r['id'], 'event_name' => $r['event_name'] ?? '',
              'event_date' => substr((string) ($r['event_date'] ?? ''), 0, 10),
              'event_time' => substr((string) ($r['event_time'] ?? ''), 0, 5),
              'hall_ticket_date' => substr((string) ($r['hall_ticket_date'] ?? ''), 0, 10),
              'host_name' => $r['host_name'] ?? '',
              'employee_id' => $r['employee_id'] ?? '',
              'coordinator_name' => $r['coordinator_name'] ?? '',
              'coordinator_number' => $r['coordinator_number'] ?? '',
              '_selected_event_item_ids' => $r['_item_ids'] ?? [],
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
      <input type="hidden" id="_selected_event_item_ids" value="">
      <div class="body"><div class="form-grid">
        <label class="field full">Event name <input name="event_name" required value="" placeholder="Event name"></label>
        <div class="field full">
          <label for="event_item_picker">Event items <span style="font-weight:400;color:var(--text-muted)">(select one by one)</span></label>
          <select id="event_item_picker">
            <option value="">- Select event item -</option>
            <?php foreach ($eventItemOptions as $oe):
              $iid = (string) ($oe['id'] ?? '');
              if ($iid === '') continue;
            ?>
              <option value="<?= h($iid) ?>"><?= h($oe['event_name'] ?? '') ?></option>
            <?php endforeach; ?>
          </select>
          <div style="font-size:11px;color:var(--text-muted);margin-top:4px">Pick an item from the dropdown to add it. If it is already in the selected list, nothing is added.</div>
          <div id="event_items_hidden_inputs"></div>
          <div id="event_items_selected_summary" style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:8px;font-size:12px"></div>
        </div>
        <label class="field">Date <input name="event_date" type="date" value=""></label>
        <label class="field">Time <input name="event_time" type="time" value=""></label>
        <label class="field">Hall ticket distribution date <input name="hall_ticket_date" type="date" value=""></label>
        <label class="field">Event host (visited schools)
          <select name="host_name" required>
            <option value="">- Select visited school -</option>
            <?php foreach ($visitedSchools as $school): ?>
              <option value="<?= h($school) ?>"><?= h($school) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">Coordinator name <span style="font-weight:400;color:var(--text-muted)">(optional)</span>
          <input name="coordinator_name" value="" placeholder="School coordinator name">
        </label>
        <label class="field">Coordinator number <span style="font-weight:400;color:var(--text-muted)">(optional)</span>
          <input name="coordinator_number" value="" placeholder="School coordinator phone">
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
<script>
(function () {
  var picker = document.getElementById('event_item_picker');
  var hiddenWrap = document.getElementById('event_items_hidden_inputs');
  var presetInput = document.getElementById('_selected_event_item_ids');
  var summary = document.getElementById('event_items_selected_summary');
  if (!picker || !hiddenWrap) return;

  var labels = <?= json_encode($itemLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var selectedIds = [];

  function labelFor(id) {
    if (Object.prototype.hasOwnProperty.call(labels, id)) return String(labels[id]);
    return '';
  }

  function render() {
    hiddenWrap.textContent = '';
    selectedIds.forEach(function (id) {
      var inp = document.createElement('input');
      inp.type = 'hidden';
      inp.setAttribute('name', 'event_items[]');
      inp.value = id;
      hiddenWrap.appendChild(inp);
    });
    if (!summary) return;
    summary.textContent = '';
    var caption = document.createElement('span');
    caption.className = 'selected-count-label';
    caption.textContent = selectedIds.length ? ('Selected (' + selectedIds.length + '):') : 'No event items selected';
    summary.appendChild(caption);
    selectedIds.forEach(function (id) {
      var badge = document.createElement('span');
      badge.className = 'badge ok selected-item-badge';
      badge.setAttribute('data-item-id', id);
      var nameSpan = document.createElement('span');
      nameSpan.textContent = labelFor(id);
      badge.appendChild(nameSpan);
      var removeBtn = document.createElement('button');
      removeBtn.type = 'button';
      removeBtn.className = 'remove-selected-item';
      removeBtn.setAttribute('data-remove-item', id);
      removeBtn.title = 'Remove ' + labelFor(id);
      removeBtn.style.cssText = 'border:0;background:transparent;color:inherit;cursor:pointer;padding:0 0 0 4px;font-size:14px;line-height:1';
      removeBtn.textContent = '×';
      removeBtn.addEventListener('click', function () { removeItem(id); });
      badge.appendChild(removeBtn);
      summary.appendChild(badge);
    });
  }

  function addItem(id) {
    id = String(id || '').trim();
    if (id === '') return;
    if (selectedIds.indexOf(id) !== -1) return; // already in our array: do nothing
    if (!labelFor(id)) return; // unknown/deleted item: ignore
    selectedIds.push(id); // not in our array: add
    render();
  }

  function removeItem(id) {
    id = String(id);
    selectedIds = selectedIds.filter(function (v) { return v !== id; });
    render();
  }

  function setSelected(ids) {
    selectedIds = [];
    (ids || []).forEach(function (v) {
      var s = String(v).trim();
      if (s !== '' && labelFor(s) !== '' && selectedIds.indexOf(s) === -1) selectedIds.push(s);
    });
    render();
  }

  picker.addEventListener('change', function () {
    addItem(picker.value);
    picker.value = ''; // reset dropdown so next item can be picked one by one
  });

  document.querySelectorAll('[data-open-modal="event-modal"]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      setTimeout(function () {
        var raw = presetInput ? presetInput.value : '';
        var ids = raw ? raw.split(',').map(function (s) { return s.trim(); }).filter(Boolean) : [];
        setSelected(ids);
        picker.value = '';
      }, 0);
    });
  });

  var schoolCoords = <?= json_encode($coordinatorBySchool, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var hostSelect = document.querySelector('#event-modal [name="host_name"]');
  var coordNameInput = document.querySelector('#event-modal [name="coordinator_name"]');
  var coordNumberInput = document.querySelector('#event-modal [name="coordinator_number"]');
  var lastAutoName = '';
  var lastAutoNumber = '';
  if (hostSelect) {
    hostSelect.addEventListener('change', function () {
      var key = String(hostSelect.value || '').trim().toLowerCase();
      var info = Object.prototype.hasOwnProperty.call(schoolCoords, key) ? schoolCoords[key] : null;
      var newName = info ? String(info.name || '') : '';
      var newNumber = info ? String(info.number || '') : '';
      if (coordNameInput) {
        var cur = coordNameInput.value.trim();
        if (cur === '' || cur === lastAutoName) { coordNameInput.value = newName; lastAutoName = newName; }
      }
      if (coordNumberInput) {
        var curNum = coordNumberInput.value.trim();
        if (curNum === '' || curNum === lastAutoNumber) { coordNumberInput.value = newNumber; lastAutoNumber = newNumber; }
      }
    });
  }

  render();
})();
</script>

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

