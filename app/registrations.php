<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_admin();

$error = '';

$allEvents = safe_list('events');
$parentEventById = [];
$eventHostMap = [];
foreach ($allEvents as $ev) {
    $en = trim((string) ($ev['event_name'] ?? ''));
    $pid = (string) ($ev['id'] ?? '');
    if ($pid !== '') $parentEventById[$pid] = $ev;
    $host = trim((string) ($ev['host_name'] ?? ($ev['school_name'] ?? ($ev['location'] ?? ''))));
    if ($en !== '' && $host !== '' && !isset($eventHostMap[strtolower($en)])) $eventHostMap[strtolower($en)] = $host;
}

$allOurEvents = safe_list('our_events');
$ourEvents = array_values(array_filter($allOurEvents, fn($e) => strtolower(trim((string) ($e['status'] ?? 'Active'))) === 'active'));
usort($ourEvents, fn($a, $b) => strcasecmp((string) ($a['event_name'] ?? ''), (string) ($b['event_name'] ?? '')));
$itemsById = [];
foreach ($allOurEvents as $oe) {
    $oid = (string) ($oe['id'] ?? '');
    if ($oid !== '') $itemsById[$oid] = $oe;
}

$deriveRegistrationStatus = static function (?float $amount): string {
    return ($amount !== null && $amount > 0) ? 'Pending' : 'Registered';
};
$resolveRegStatus = static function (array $r) use ($deriveRegistrationStatus): string {
    $amountRaw = $r['amount'] ?? null;
    $amount = ($amountRaw === null || $amountRaw === '') ? null : (float) $amountRaw;
    $existing = strtolower(trim((string) ($r['status'] ?? '')));
    if (in_array($existing, ['pending', 'registered'], true)) return ucfirst($existing);
    return $deriveRegistrationStatus($amount);
};

/** Resolve the events.id for a registration row (registrations stores event_name + school_name, not event_id). */
$findEventIdForRegistration = static function (array $r) use ($allEvents): string {
    $en = strtolower(trim((string) ($r['event_name'] ?? '')));
    if ($en === '') return '';
    $host = strtolower(trim((string) ($r['school_name'] ?? '')));
    $fallback = '';
    foreach ($allEvents as $ev) {
        if (strtolower(trim((string) ($ev['event_name'] ?? ''))) !== $en) continue;
        $pid = (string) ($ev['id'] ?? '');
        if ($pid === '') continue;
        $evHost = strtolower(trim((string) ($ev['host_name'] ?? ($ev['school_name'] ?? ''))));
        if ($host !== '' && $evHost !== '' && $host === $evHost) return $pid;
        if ($fallback === '') $fallback = $pid;
    }
    return $fallback;
};

if (is_post()) {
    verify_csrf();
    try {
        $action = (string) post('action', 'save');
        if ($action === 'delete' && is_super()) {
            noco()->destroy('registrations', post('id'));
            flash('success', 'Registration deleted.');
            redirect('registrations');
        }
        if ($action !== 'save') throw new RuntimeException('Unsupported action.');

        $id = trim((string) post('id', ''));
        $existing = null;
        if ($id !== '') {
            $existing = store()->get('registrations', $id);
            if (!$existing) throw new RuntimeException('Registration not found.');
        }

        $eventId = trim((string) post('event_id', ''));
        if ($eventId === '' || !isset($parentEventById[$eventId])) throw new RuntimeException('Select a valid event.');
        $selectedEvent = $parentEventById[$eventId];
        $eventName = trim((string) ($selectedEvent['event_name'] ?? ''));

        // Never trust browser IDs: validate existence, ownership (event_id) and Active status.
        $submittedIds = parse_registration_item_selection(post('event_items', []));
        [$validatedIds, $selectedItemNames] = validate_registration_event_items($submittedIds, $eventId, $ourEvents);
        $eventItemsJson = json_encode(array_values($validatedIds), JSON_UNESCAPED_UNICODE);

        $studentName = trim((string) post('student_name', ''));
        if ($studentName === '') throw new RuntimeException('Student name is required.');
        $class = trim((string) post('class', ''));
        $allowedClasses = array_map('strval', range(1, 10));
        if (!in_array($class, $allowedClasses, true)) throw new RuntimeException('Select student class (1 to 10).');
        $amountRaw = post('amount', '');
        if ($amountRaw !== '' && $amountRaw !== null && (!is_numeric($amountRaw) || (float) $amountRaw < 0)) {
            throw new RuntimeException('Enter a valid non-negative amount.');
        }
        $amount = ($amountRaw === '' || $amountRaw === null) ? null : (float) $amountRaw;
        $status = $deriveRegistrationStatus($amount);
        $hostSchool = trim((string) ($selectedEvent['host_name'] ?? ($selectedEvent['school_name'] ?? ($selectedEvent['location'] ?? ''))));
        if ($hostSchool === '') $hostSchool = $eventHostMap[strtolower($eventName)] ?? '';

        $data = [
            'student_name' => $studentName,
            'district'     => trim((string) post('district', '')),
            'area'         => trim((string) post('area', '')),
            'event_name'   => $eventName,
            'event_item'   => $selectedItemNames[0] ?? null, // legacy column kept in sync (first selected item)
            'event_items'  => $eventItemsJson,               // JSON array of our_events.id values, e.g. [3,4,6]
            'class'        => $class,
            'phone_number' => trim((string) post('phone_number', '')),
            'amount'       => $amount,
            'status'       => $status,
            'school_name'  => $hostSchool,
            'school_id'    => null,
        ];
        if ($existing !== null) {
            store()->update('registrations', $id, $data);
            flash('success', 'Student registration updated.');
        } else {
            store()->create('registrations', $data);
            flash('success', 'Student registration added.');
        }
        redirect('registrations');
    } catch (Throwable $e) {
        $msg = $e->getMessage();
        if (str_contains($msg, 'event_items') && (str_contains($msg, 'Unknown column') || str_contains($msg, '1054'))) {
            $msg = 'Database column registrations.event_items is missing. Please run migration_registration_event_items.sql in phpMyAdmin first.';
        }
        flash('error', $msg);
        redirect('registrations');
    }
}

$rows = safe_list('registrations');
foreach ($rows as &$rowRef) {
    $rowRef['status'] = $resolveRegStatus($rowRef);
    $evName = trim((string) ($rowRef['event_name'] ?? ''));
    if (($rowRef['school_name'] ?? '') === '' && $evName !== '' && isset($eventHostMap[strtolower($evName)])) {
        $rowRef['school_name'] = $eventHostMap[strtolower($evName)];
    }
    $names = registration_item_names($rowRef, $itemsById);
    $rowRef['_item_names'] = $names;
    $rowRef['_item_names_label'] = implode(', ', $names);
}
unset($rowRef);
$allRows = $rows;
$registeredCount = count($allRows);
$pendingCount = count(array_filter($allRows, fn($r) => strtolower((string) ($r['status'] ?? '')) === 'pending'));
$registeredOnlyCount = $registeredCount - $pendingCount;
$regStats = [
    ['label' => 'Total Students', 'num' => $registeredCount, 'ico' => '&#9673;', 'cls' => 'saffron'],
    ['label' => 'Pending', 'num' => $pendingCount, 'ico' => '&#9788;', 'cls' => 'blue'],
    ['label' => 'Registered', 'num' => $registeredOnlyCount, 'ico' => '&#10003;', 'cls' => 'green'],
];
$q = strtolower(trim((string) get_param('q', '')));
if ($q !== '') {
    $rows = array_values(array_filter($rows, fn($r) =>
        str_contains(strtolower((string) ($r['student_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['school_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['event_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['event_item'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['_item_names_label'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['class'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['district'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['area'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['phone_number'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['status'] ?? '')), $q)
    ));
}
$totalAmount = array_sum(array_map(fn($r) => (float) ($r['amount'] ?? 0), $rows));

$suggestionRows = $allRows;
foreach ($allRows as $sr) {
    foreach (($sr['_item_names'] ?? []) as $iname) {
        $suggestionRows[] = ['event_item' => $iname];
    }
}

render_header('Student Registrations', 'registrations');
?>
<div class="page-head">
  <div><h1>Student Registrations</h1><div class="sub"><?= count($rows) ?> records - Total amount <?= number_format($totalAmount, 2) ?></div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>Refresh</button>
    <button class="btn primary" <?= modal_open_attrs('reg-modal', ['id' => '', '_event_items_ids' => []], ['reset' => 1, 'title' => 'Add Registration', 'submit-label' => 'Save Registration']) ?>>+ Add Registration</button>
  </div>
</div>


<div class="stats">
<?php foreach ($regStats as $s): ?>
  <div class="card tilt stat <?= h($s['cls']) ?>">
    <div class="icon"><?= $s['ico'] ?></div>
    <div><div class="num"><?= (int) $s['num'] ?></div><div class="lbl"><?= h($s['label']) ?></div></div>
  </div>
<?php endforeach; ?>
</div>

<form class="search-bar" method="get" action="<?= h(page_url('registrations')) ?>">
  <input type="search" name="q" list="registrations-suggestions" autocomplete="off" placeholder="Search student, school, event, item, district, area..." value="<?= h(get_param('q', '')) ?>">
  <?php suggestions_datalist($suggestionRows, ['student_name', 'school_name', 'event_name', 'event_item', 'class', 'district', 'area', 'phone_number', 'status'], 'registrations-suggestions'); ?>
  <button class="btn blue sm" type="submit">Search</button>
  <a class="btn ghost sm" href="<?= h(page_url('registrations')) ?>">Clear</a>
</form>

<div class="table-wrap">
<?php if (!$rows): ?><div class="empty"><span class="em-ico">*</span>No registrations found.</div><?php else: ?>
  <table>
    <thead><tr><th>Student</th><th>District</th><th>Area</th><th>Event Name</th><th>Event Items</th><th>Status</th><th>Phone</th><th>Amount</th><th>School (Event Host)</th><th>Created</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
      $rowEventId = $findEventIdForRegistration($r);
      $checkedIds = registration_checked_item_ids($r, $allOurEvents);
      $amountVal = ($r['amount'] === null || $r['amount'] === '') ? '' : (string) $r['amount'];
    ?>
      <tr>
        <td><strong><?= h($r['student_name'] ?: '-') ?></strong></td>
        <td><?= h($r['district'] ?: '-') ?></td>
        <td><?= h($r['area'] ?: '-') ?></td>
        <td><?= h($r['event_name'] ?: '-') ?></td>
        <td style="white-space:normal;min-width:150px"><?= h(($r['_item_names_label'] ?? '') !== '' ? $r['_item_names_label'] : '-') ?></td>
        <td><?= badge($r['status'] ?? 'Registered') ?></td>
        <td><?= h($r['phone_number'] ?: '-') ?></td>
        <td><?= $amountVal !== '' ? h($amountVal) : '-' ?></td>
        <td><?= h($r['school_name'] ?: '-') ?></td>
        <td><?= h(fmt_date($r['created_at'] ?? null)) ?></td>
        <td class="row-actions">
          <button class="btn sm ghost" <?= modal_open_attrs('reg-modal', [
              'id' => (string) ($r['id'] ?? ''),
              'student_name' => $r['student_name'] ?? '',
              'district' => $r['district'] ?? '',
              'area' => $r['area'] ?? '',
              'event_id' => $rowEventId,
              'class' => (string) ($r['class'] ?? ''),
              'phone_number' => $r['phone_number'] ?? '',
              'amount' => $amountVal,
              '_event_items_ids' => $checkedIds,
          ], ['reset' => 1, 'mode' => 'edit', 'title' => 'Edit Registration', 'submit-label' => 'Save Changes']) ?>>Edit</button>
          <?php if (is_super()): ?>
            <form method="post" action="<?= h(page_url('registrations')) ?>" onsubmit="return confirm('Delete this registration?')">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= h($r['id']) ?>">
              <button class="btn sm danger" type="submit">X</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<div class="modal-backdrop" id="reg-modal" hidden>
  <div class="modal">
    <header><h3>Add Student Registration</h3><button class="btn ghost sm" type="button" data-close-modal="reg-modal">X</button></header>
    <form method="post" action="<?= h(page_url('registrations')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value=""><input type="hidden" id="_event_items_ids" value="">
      <div class="body"><div class="form-grid">
        <label class="field">Student name <input name="student_name" required></label>
        <label class="field">District <input name="district"></label>
        <label class="field">Area <input name="area"></label>
        <label class="field full">Event
          <select name="event_id" id="reg_event_id" required>
            <option value="">- Select event -</option>
            <?php foreach ($allEvents as $ev): $pid = (string) ($ev['id'] ?? ''); $en = trim((string) ($ev['event_name'] ?? '')); if ($pid === '' || $en === '') continue; ?>
              <option value="<?= h($pid) ?>"><?= h($en) ?><?= !empty($ev['event_date']) ? ' (' . h(fmt_date($ev['event_date'])) . ')' : '' ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <div class="field full">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px">
            <span>Event items <span style="font-weight:400;color:var(--text-muted)">(select one or more)</span></span>
            <button class="btn ghost sm" type="button" id="reg_items_clear" style="padding:2px 8px;font-size:11px">Clear</button>
          </div>
          <div id="reg_event_items_box" style="border:1px solid var(--border);border-radius:10px;background:var(--surface);padding:10px;max-height:210px;overflow-y:auto;display:grid;grid-template-columns:repeat(auto-fill,minmax(165px,1fr));gap:8px">
            <?php foreach ($ourEvents as $ev):
              $iid = (string) ($ev['id'] ?? '');
              $peid = (string) ($ev['event_id'] ?? '');
              if ($iid === '' || $peid === '') continue;
            ?>
              <label class="reg-item-option" data-event-id="<?= h($peid) ?>" style="display:none;align-items:center;gap:8px;padding:8px 10px;border:1px solid var(--border);border-radius:8px;background:var(--surface-alt);font-size:13px;font-weight:600;cursor:pointer">
                <input type="checkbox" class="reg-item-checkbox" name="event_items[]" value="<?= h($iid) ?>" disabled style="width:auto;margin:0">
                <span><?= h($ev['event_name'] ?? '') ?></span>
              </label>
            <?php endforeach; ?>
          </div>
          <div id="reg_event_items_empty" style="font-size:12.5px;color:var(--text-muted)">Select an event above to see its active event items.</div>
          <div id="reg_event_items_selected" style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;font-size:12.5px;color:var(--text-muted)"></div>
        </div>
        <label class="field">Student class
          <select name="class" required>
            <option value="">- Select class -</option>
            <?php for ($c = 1; $c <= 10; $c++): ?>
              <option value="<?= $c ?>">Class <?= $c ?></option>
            <?php endfor; ?>
          </select>
        </label>
        <label class="field">Phone number <input name="phone_number"></label>
        <label class="field">Amount <input name="amount" type="number" step="0.01" min="0"></label>
        <div class="field full" style="font-size:12px;color:var(--text-muted)">Status is set automatically: <strong>Pending</strong> if amount &gt; 0, otherwise <strong>Registered</strong>. School will be saved from the selected event's host.</div>
      </div></div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="reg-modal">Cancel</button>
        <button class="btn primary" type="submit">Save</button>
      </footer>
    </form>
  </div>
</div>
<script>
(function () {
  const eventSelect = document.getElementById('reg_event_id');
  const box = document.getElementById('reg_event_items_box');
  const emptyNote = document.getElementById('reg_event_items_empty');
  const selectedWrap = document.getElementById('reg_event_items_selected');
  const presetInput = document.getElementById('_event_items_ids');
  const clearBtn = document.getElementById('reg_items_clear');
  if (!eventSelect || !box || !selectedWrap) return;

  function renderSelectedSummary() {
    const names = [];
    Array.from(box.querySelectorAll('.reg-item-checkbox')).forEach(function (cb) {
      if (cb.checked && !cb.disabled) {
        const label = cb.closest('label');
        const textEl = label ? label.querySelector('span') : null;
        names.push(textEl ? textEl.textContent : String(cb.value));
      }
    });
    selectedWrap.textContent = '';
    const caption = document.createElement('span');
    caption.textContent = names.length ? ('Selected (' + names.length + '):') : 'No event items selected';
    selectedWrap.appendChild(caption);
    names.forEach(function (name) {
      const badge = document.createElement('span');
      badge.className = 'badge ok';
      badge.textContent = name;
      selectedWrap.appendChild(badge);
    });
  }

  function filterItems(presetIds) {
    const selectedEvent = eventSelect.value;
    let visibleCount = 0;
    Array.from(box.querySelectorAll('.reg-item-option')).forEach(function (label) {
      const cb = label.querySelector('input[type="checkbox"]');
      const match = selectedEvent !== '' && label.dataset.eventId === selectedEvent;
      label.style.display = match ? 'flex' : 'none';
      if (cb) {
        cb.disabled = !match;
        if (!match) cb.checked = false;
      }
      if (match) visibleCount++;
    });
    if (Array.isArray(presetIds) && presetIds.length) {
      const wanted = presetIds.map(function (v) { return String(v); });
      Array.from(box.querySelectorAll('.reg-item-checkbox')).forEach(function (cb) {
        if (!cb.disabled && wanted.indexOf(String(cb.value)) !== -1) cb.checked = true;
      });
    }
    if (emptyNote) {
      if (!selectedEvent) {
        emptyNote.textContent = 'Select an event above to see its active event items.';
        emptyNote.style.display = '';
      } else if (visibleCount === 0) {
        emptyNote.textContent = 'No active event items found for this event. Add items in Our Events.';
        emptyNote.style.display = '';
      } else {
        emptyNote.style.display = 'none';
      }
    }
    renderSelectedSummary();
  }

  eventSelect.addEventListener('change', function () { filterItems(); });
  box.addEventListener('change', function (e) {
    if (e.target && e.target.classList.contains('reg-item-checkbox')) renderSelectedSummary();
  });
  if (clearBtn) clearBtn.addEventListener('click', function () {
    Array.from(box.querySelectorAll('.reg-item-checkbox')).forEach(function (cb) {
      if (!cb.disabled) cb.checked = false;
    });
    renderSelectedSummary();
  });

  document.querySelectorAll('[data-open-modal="reg-modal"]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      // Runs after portal.js modal fill/reset has executed.
      setTimeout(function () {
        const preset = (presetInput && presetInput.value)
          ? presetInput.value.split(',').map(function (s) { return s.trim(); }).filter(Boolean)
          : [];
        filterItems(preset);
      }, 0);
    });
  });
  filterItems();
})();
</script>
<?php render_footer(); ?>
