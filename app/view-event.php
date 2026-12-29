<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_admin();

$rawId = get_param('id', '');
$id = is_scalar($rawId) ? trim((string) $rawId) : '';
$event = $id !== '' ? store()->get('events', $id) : null;
if (!$event) {
    flash('error', 'Event not found.');
    redirect('events');
}

// Preload once (no N+1 queries in loops).
$employees = safe_list('employees');
$allOurEvents = safe_list('our_events');
$allRegistrations = safe_list('registrations');

$itemsById = [];
foreach ($allOurEvents as $oe) {
    $oid = (string) ($oe['id'] ?? '');
    if ($oid !== '') $itemsById[$oid] = $oe;
}
$empById = [];
$empByCode = [];
foreach ($employees as $e) {
    $empById[(string) ($e['id'] ?? '')] = $e;
    $code = strtolower(trim((string) ($e['employee_id'] ?? '')));
    if ($code !== '') $empByCode[$code] = $e;
}

// Coordinator = employee referenced on the event.
$coordRecordId = trim((string) ($event['employee_record_id'] ?? ''));
$coordCode = trim((string) ($event['employee_id'] ?? ''));
$coordinator = ($coordRecordId !== '' ? ($empById[$coordRecordId] ?? null) : null)
    ?? ($coordCode !== '' ? ($empByCode[strtolower($coordCode)] ?? null) : null);

$coordName = $coordinator
    ? trim((string) ($coordinator['full_name'] ?? ''))
    : trim((string) ($event['employee_name'] ?? ''));
$coordNumber = $coordinator ? trim((string) ($coordinator['phone'] ?? '')) : '';
$coordEmpCode = $coordinator
    ? trim((string) ($coordinator['employee_id'] ?? '')) ?: (string) ($coordinator['id'] ?? '')
    : $coordCode;

$schoolName = trim((string) ($event['host_name'] ?? ''));
$eventName = trim((string) ($event['event_name'] ?? ''));
$eventNameKey = strtolower($eventName);

// Students registered for this event (registrations.event_name matches events.event_name).
$eventRegs = [];
foreach ($allRegistrations as $r) {
    if ($eventNameKey === '') break;
    if (strtolower(trim((string) ($r['event_name'] ?? ''))) !== $eventNameKey) continue;
    $checkedIds = registration_checked_item_ids($r, $allOurEvents);
    $itemNames = registration_item_names($r, $itemsById);
    $r['_checked_item_ids'] = $checkedIds;
    $r['_item_names_label'] = implode(', ', $itemNames);
    $eventRegs[] = $r;
}
usort($eventRegs, static fn($a, $b) => strcasecmp((string) ($a['student_name'] ?? ''), (string) ($b['student_name'] ?? '')));

if ($schoolName === '') {
    foreach ($eventRegs as $r) {
        $sn = trim((string) ($r['school_name'] ?? ''));
        if ($sn !== '') { $schoolName = $sn; break; }
    }
}
$totalStudents = count($eventRegs);

// Cards: Total Students first, then one card per event item with its student count.
$itemCardIds = event_row_selected_item_ids($event, $allOurEvents);
$itemCounts = [];
foreach ($itemCardIds as $iid) $itemCounts[$iid] = 0;

// Also include any other valid items actually chosen by these students (e.g. after later event edits).
$extraItemIds = [];
foreach ($eventRegs as $r) {
    foreach ($r['_checked_item_ids'] as $iid) {
        if (!isset($itemsById[(string) $iid])) continue; // skip deleted items
        if (!in_array($iid, $itemCardIds, true) && !in_array($iid, $extraItemIds, true)) {
            $extraItemIds[] = $iid;
            $itemCounts[$iid] = 0;
        }
        $itemCounts[$iid] = ($itemCounts[$iid] ?? 0) + 1;
    }
}
usort($extraItemIds, static fn($a, $b) => strcasecmp(
    (string) ($itemsById[(string) $a]['event_name'] ?? ''),
    (string) ($itemsById[(string) $b]['event_name'] ?? '')
));
foreach ($extraItemIds as $iid) $itemCardIds[] = $iid;

render_header($eventName !== '' ? $eventName : 'View Event', 'events');
?>
<div class="page-head">
  <div>
    <h1><?= h($eventName !== '' ? $eventName : 'Event') ?></h1>
    <div class="sub">Event details, item-wise student counts and registered students</div>
  </div>
  <div class="actions">
    <a class="btn ghost" href="<?= h(page_url('events')) ?>">&larr; Back to Events</a>
    <a class="btn primary" href="<?= h(page_url('registrations', ['q' => $eventName])) ?>">Student Registrations</a>
  </div>
</div>

<div class="stats">
  <div class="card tilt stat saffron">
    <div class="icon">&#9786;</div>
    <div><div class="num"><?= $totalStudents ?></div><div class="lbl">Total Students</div></div>
  </div>
  <?php foreach ($itemCardIds as $iid): $it = $itemsById[(string) $iid] ?? null; if (!$it) continue; ?>
    <div class="card tilt stat green" data-item-card="<?= (int) $iid ?>">
      <div class="icon">&#10022;</div>
      <div>
        <div class="num"><?= (int) ($itemCounts[$iid] ?? 0) ?></div>
        <div class="lbl"><?= h((string) ($it['event_name'] ?? '')) ?></div>
        <div style="font-size:11px;color:var(--text-muted)">students in this item</div>
      </div>
    </div>
  <?php endforeach; ?>
  <?php if (!$itemCardIds): ?>
    <div class="card tilt stat">
      <div class="icon">&#10022;</div>
      <div><div class="num">0</div><div class="lbl">No event items linked</div></div>
    </div>
  <?php endif; ?>
</div>

<div class="stats">
  <div class="card tilt stat">
    <div class="icon">&#8962;</div>
    <div style="min-width:0">
      <div class="num" style="font-size:18px;line-height:1.3;overflow-wrap:anywhere"><?= h($schoolName !== '' ? $schoolName : '-') ?></div>
      <div class="lbl">School Name</div>
    </div>
  </div>
  <div class="card tilt stat">
    <div class="icon">&#9823;</div>
    <div style="min-width:0">
      <div class="num" style="font-size:18px;line-height:1.3;overflow-wrap:anywhere"><?= h($coordName !== '' ? $coordName : '-') ?></div>
      <div class="lbl">Coordinator Name<?= $coordEmpCode !== '' ? ' (' . h($coordEmpCode) . ')' : '' ?></div>
    </div>
  </div>
  <div class="card tilt stat">
    <div class="icon">&#9742;</div>
    <div style="min-width:0">
      <div class="num" style="font-size:18px;line-height:1.3;overflow-wrap:anywhere"><?= h($coordNumber !== '' ? $coordNumber : '-') ?></div>
      <div class="lbl">Coordinator Number</div>
    </div>
  </div>
  <div class="card tilt stat">
    <div class="icon">&#9634;</div>
    <div style="min-width:0">
      <div class="num" style="font-size:18px;line-height:1.3;overflow-wrap:anywhere"><?= h(fmt_date($event['event_date'] ?? null)) ?></div>
      <div class="lbl">Event Date<?= !empty($event['event_time']) ? ' &middot; ' . h(fmt_time($event['event_time'])) : '' ?></div>
    </div>
  </div>
</div>

<h2 style="font-size:16px;font-weight:800;color:var(--strong);margin:4px 0 12px;display:flex;align-items:center;gap:8px">
  <span style="width:4px;height:18px;border-radius:3px;background:var(--saffron);display:inline-block"></span>
  Students related to this event (<?= $totalStudents ?>)
</h2>

<div class="table-wrap">
<?php if (!$eventRegs): ?>
  <div class="empty"><span class="em-ico">&#9786;</span>No students registered for this event yet.</div>
<?php else: ?>
  <table>
    <thead><tr><th>#</th><th>Student Name</th><th>Class</th><th>Event Items</th><th>School Name</th><th>Phone</th><th>Amount</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($eventRegs as $i => $r):
      $regSchool = trim((string) ($r['school_name'] ?? '')) ?: $schoolName;
      $amountVal = ($r['amount'] ?? null) === null || ($r['amount'] ?? '') === '' ? '-' : (string) $r['amount'];
    ?>
      <tr>
        <td><?= $i + 1 ?></td>
        <td><strong><?= h((string) ($r['student_name'] ?? '') ?: '-') ?></strong></td>
        <td><?= h(trim((string) ($r['class'] ?? '')) !== '' ? (string) $r['class'] : '-') ?></td>
        <td style="white-space:normal;min-width:150px"><?= h(($r['_item_names_label'] ?? '') !== '' ? $r['_item_names_label'] : '-') ?></td>
        <td><?= h($regSchool !== '' ? $regSchool : '-') ?></td>
        <td><?= h(trim((string) ($r['phone_number'] ?? '')) !== '' ? (string) $r['phone_number'] : '-') ?></td>
        <td><?= h($amountVal) ?></td>
        <td><?= badge((string) ($r['status'] ?? 'Registered')) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<?php render_footer(); ?>
