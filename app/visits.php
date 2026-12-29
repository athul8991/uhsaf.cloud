<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_login();

$employees = is_admin() ? safe_list('employees') : [];
$schools = safe_list('schools');
$schoolCoordinators = school_coordinator_map();
$schoolNameOptions = array_keys($schoolCoordinators);
sort($schoolNameOptions, SORT_NATURAL | SORT_FLAG_CASE);
$error = '';

if (is_post()) {
    verify_csrf();
    try {
        $employeeId = trim((string) post('employee_id', ''));
        $employeeName = trim((string) post('employee_name', ''));
        $recId = my_employee_record_id();

        if (is_admin()) {
            if ($employeeId === '') throw new RuntimeException('Employee is required.');
            foreach ($employees as $e) {
                $code = (string) ($e['employee_id'] ?? '');
                if ($code === $employeeId || (string) ($e['id'] ?? '') === $employeeId) {
                    $recId = $e['id'] ?? $recId;
                    $employeeName = (string) ($e['full_name'] ?? $employeeName);
                    $employeeId = $code !== '' ? $code : (string) ($e['id'] ?? $employeeId);
                    break;
                }
            }
        } else {
            // employee submitting own visit
            $me = $employees; // not used
            $employeeName = my_name();
            $employeeId = my_employee_code();
        }

        $schoolName = trim((string) post('school_name', ''));
        // Coordinator details are optional; if left blank, take them from the selected school.
        $schoolCoord = $schoolCoordinators[strtolower($schoolName)] ?? ['name' => '', 'number' => ''];
        $coordName = trim((string) post('coordinator_name', '')) ?: (string) ($schoolCoord['name'] ?? '');
        $coordNumber = trim((string) post('coordinator_number', '')) ?: (string) ($schoolCoord['number'] ?? '');
        noco()->create('visits', [
            'visit_date'          => post('visit_date', '') ?: date('Y-m-d'),
            'school_name'         => $schoolName,
            'school_code'         => trim((string) post('school_code', '')),
            'coordinator_name'    => $coordName !== '' ? $coordName : null,
            'coordinator_number'  => $coordNumber !== '' ? $coordNumber : null,
            'area'                => trim((string) post('area', '')),
            'city'                => trim((string) post('city', '')),
            'visit_status'        => trim((string) post('visit_status', 'Completed')) ?: 'Completed',
            'remarks'             => trim((string) post('remarks', '')) ?: null,
            'photo_url'           => trim((string) post('photo_url', '')),
            'employee_id'         => $employeeId,
            'employee_name'       => $employeeName,
            'employee_record_id'  => $recId ? (string) $recId : null,
        ]);
        $who = trim($employeeName . ($employeeId !== '' ? " ($employeeId)" : ''));
        notify_admins(
            'New School Visit',
            ($who !== '' ? $who : 'An employee') . ' submitted a school visit for ' . ($schoolName !== '' ? $schoolName : 'a school') . '.',
            'visits'
        );
        flash('success', 'School visit saved.');
        redirect('visits');
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        redirect('visits');
    }
}

$filter = [];
if (is_employee() && !my_employee_record_id() && !my_employee_code()) $filter['employee_record_id'] = '__NO_LINKED_EMPLOYEE__';
elseif (is_employee()) $filter['_employeeRecordId'] = my_employee_record_id() ?: my_employee_code();
$allRows = safe_list('visits', $filter);
$rows = $allRows;
$totalVisits = count($allRows);
$confirmedVisits = count(array_filter($allRows, function ($v) {
    $s = strtolower(trim((string) ($v['visit_status'] ?? '')));
    return $s === 'confirmed' || str_contains($s, 'confirm');
}));
$visitStats = [
    ['label' => 'Total Visits', 'num' => $totalVisits, 'ico' => '◈', 'cls' => 'saffron'],
    ['label' => 'Confirmed', 'num' => $confirmedVisits, 'ico' => '✓', 'cls' => 'green'],
];

$q = strtolower(trim((string) get_param('q', '')));
if ($q !== '') {
    $rows = array_values(array_filter($rows, fn($v) =>
        str_contains(strtolower((string) ($v['school_name'] ?? '')), $q)
        || str_contains(strtolower((string) ($v['school_code'] ?? '')), $q)
        || str_contains(strtolower((string) ($v['employee_name'] ?? '')), $q)
        || str_contains(strtolower((string) ($v['city'] ?? '')), $q)
        || str_contains(strtolower((string) ($v['area'] ?? '')), $q)
        || str_contains(strtolower((string) ($v['visit_status'] ?? '')), $q)
        || str_contains(strtolower((string) ($v['coordinator_name'] ?? '')), $q)
        || str_contains(strtolower((string) ($v['coordinator_number'] ?? '')), $q)
        || str_contains(strtolower((string) ($v['remarks'] ?? '')), $q)
    ));
}

render_header('School Visits', 'visits');
?>
<div class="page-head">
  <div><h1>School Visits</h1><div class="sub">Field visit reports - <?= count($rows) ?> shown</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button>
    <button class="btn primary" <?= modal_open_attrs('visit-modal', [], ['reset' => 1, 'title' => 'Add School Visit', 'submit-label' => 'Save Visit']) ?>>+ Add Visit</button>
  </div>
</div>

<div class="stats">
<?php foreach ($visitStats as $s): ?>
  <div class="card tilt stat <?= h($s['cls']) ?>">
    <div class="icon"><?= $s['ico'] ?></div>
    <div><div class="num"><?= (int) $s['num'] ?></div><div class="lbl"><?= h($s['label']) ?></div></div>
  </div>
<?php endforeach; ?>
</div>

<form class="search-bar" method="get" action="<?= h(page_url('visits')) ?>">
  <input type="search" name="q" list="visits-suggestions" autocomplete="off" placeholder="Search school, code, employee, coordinator, city/area, remarks..." value="<?= h(get_param('q', '')) ?>">
  <?php suggestions_datalist($allRows, ['school_name', 'school_code', 'employee_name', 'coordinator_name', 'coordinator_number', 'city', 'area', 'visit_status', 'remarks'], 'visits-suggestions'); ?>
  <button class="btn blue sm" type="submit">Search</button>
  <a class="btn ghost sm" href="<?= h(page_url('visits')) ?>">Clear</a>
</form>

<div class="table-wrap">
<?php if (!$rows): ?><div class="empty"><span class="em-ico">*</span>No visits found.</div><?php else: ?>
  <table>
    <thead><tr><th>Date</th><th>School</th><th>School Code</th><th>City / Area</th><th>Employee</th><th>Coordinator</th><th>Status</th><th>Remarks</th><th>Action</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $v): $photo = trim((string) ($v['photo_url'] ?? '')); ?>
      <tr>
        <td><?= h(fmt_date($v['visit_date'] ?? null)) ?></td>
        <td><strong><?= h($v['school_name'] ?: '-') ?></strong></td>
        <td><?= h($v['school_code'] ?: '-') ?></td>
        <td><?= h(trim((string) ($v['city'] ?? '') . (($v['city'] ?? '') && ($v['area'] ?? '') ? ' / ' : '') . (string) ($v['area'] ?? '')) ?: '-') ?></td>
        <td><?= h($v['employee_name'] ?: $v['employee_id'] ?: '-') ?></td>
        <td>
          <?php $cName = trim((string) ($v['coordinator_name'] ?? '')); $cNum = trim((string) ($v['coordinator_number'] ?? '')); ?>
          <?= $cName !== '' || $cNum !== '' ? h(trim($cName . ($cName !== '' && $cNum !== '' ? ' · ' : '') . $cNum)) : '-' ?>
        </td>
        <td><?= badge($v['visit_status'] ?? 'Completed') ?></td>
        <td style="max-width:260px"><?= h(trim((string) ($v['remarks'] ?? '')) ?: '-') ?></td>
        <td>
          <button class="btn sm ghost" <?= modal_open_attrs('visit-view-modal', [
              '_vv_date' => fmt_date($v['visit_date'] ?? null),
              '_vv_school' => $v['school_name'] ?? '-',
              '_vv_code' => $v['school_code'] ?? '-',
              '_vv_city' => trim((string) ($v['city'] ?? '') . (($v['city'] ?? '') && ($v['area'] ?? '') ? ' / ' : '') . (string) ($v['area'] ?? '')) ?: '-',
              '_vv_employee' => $v['employee_name'] ?: ($v['employee_id'] ?? '-'),
              '_vv_coordinator_name' => $v['coordinator_name'] ?? '',
              '_vv_coordinator_number' => $v['coordinator_number'] ?? '',
              '_vv_status' => $v['visit_status'] ?? '-',
              '_vv_remarks' => $v['remarks'] ?? '-',
              '_vv_purpose' => $v['purpose'] ?? '-',
              '_vv_photo' => $photo,
          ], ['reset' => 1, 'title' => 'Visit Details']) ?>>View</button>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<div class="modal-backdrop" id="visit-modal" hidden>
  <div class="modal">
    <header><h3>Add School Visit</h3><button class="btn ghost sm" type="button" data-close-modal="visit-modal">X</button></header>
    <form method="post" action="<?= h(page_url('visits')) ?>">
      <?= csrf_field() ?>
      <div class="body"><div class="form-grid">
        <label class="field">Date <input name="visit_date" type="date" value="<?= h(date('Y-m-d')) ?>" required></label>
        <label class="field">School name <input name="school_name" id="visit-school-name" list="visit-school-options" autocomplete="off" placeholder="School name" required></label>
        <datalist id="visit-school-options">
          <?php foreach ($schoolNameOptions as $sn): ?><option value="<?= h($sn) ?>"></option><?php endforeach; ?>
        </datalist>
        <label class="field">School code <input name="school_code" id="visit-code" placeholder="SCH-001"></label>
        <label class="field">Coordinator name <span style="font-weight:400;color:var(--text-muted)">(optional)</span>
          <input name="coordinator_name" id="visit-coordinator-name" placeholder="From selected school">
        </label>
        <label class="field">Coordinator number <span style="font-weight:400;color:var(--text-muted)">(optional)</span>
          <input name="coordinator_number" id="visit-coordinator-number" placeholder="From selected school">
        </label>
        <label class="field">City <input name="city" id="visit-city"></label>
        <label class="field">Area <input name="area" id="visit-area"></label>
        <label class="field">Status
          <select name="visit_status">
            <?php foreach (['Completed', 'Pending', 'Follow Up', 'Cancelled'] as $st): ?>
              <option value="<?= h($st) ?>"><?= h($st) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">Photo URL <input name="photo_url" placeholder="https://... (optional)"></label>
        <label class="field full">Remarks <textarea name="remarks" rows="3" placeholder="Visit remarks..."></textarea></label>
        <?php if (is_admin()): ?>
          <label class="field full">Employee (from employees)
            <select name="employee_id" required>
              <option value="">- Select employee -</option>
              <?php foreach ($employees as $e): $code = (string) ($e['employee_id'] ?: $e['id']); ?>
                <option value="<?= h($code) ?>"><?= h(($e['full_name'] ?? 'Unnamed') . ' (' . ($e['employee_id'] ?: $e['id']) . ')') ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        <?php endif; ?>
      </div></div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="visit-modal">Cancel</button>
        <button class="btn primary" type="submit">Save Visit</button>
      </footer>
    </form>
  </div>
</div>

<div class="modal-backdrop" id="visit-view-modal" hidden>
  <div class="modal">
    <header><h3>Visit Details</h3><button class="btn ghost sm" type="button" data-close-modal="visit-view-modal">✕</button></header>
    <div class="body">
      <div class="form-grid">
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Date</div><div id="_vv_date"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Status</div><div id="_vv_status"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">School</div><div id="_vv_school" style="font-weight:700"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">School Code</div><div id="_vv_code"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">City / Area</div><div id="_vv_city"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Employee</div><div id="_vv_employee"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Coordinator Name</div><div id="_vv_coordinator_name"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Coordinator Number</div><div id="_vv_coordinator_number"></div></div>
        <div class="field full"><div style="font-size:12px;color:var(--text-muted)">Purpose</div><div id="_vv_purpose"></div></div>
        <div class="field full"><div style="font-size:12px;color:var(--text-muted)">Remarks</div><div id="_vv_remarks"></div></div>
        <div class="field full">
          <div style="font-size:12px;color:var(--text-muted)">Photo</div>
          <img id="_vv_photo" data-view-image alt="Visit photo" style="max-width:100%;max-height:320px;border-radius:10px;display:none;object-fit:cover;border:1px solid var(--line)">
          <div id="_vv_photo_empty" style="color:var(--text-muted)">-</div>
        </div>
      </div>
    </div>
    <footer><button class="btn ghost" type="button" data-close-modal="visit-view-modal">Close</button></footer>
  </div>
</div>

<script>
document.addEventListener('click', function (e) {
  const btn = e.target.closest('[data-open-modal="visit-view-modal"]');
  if (!btn) return;
  let fill = {};
  try { fill = JSON.parse(btn.dataset.fill || '{}'); } catch (_) {}
  setTimeout(function () {
    Object.keys(fill).forEach(function (k) {
      if (k.indexOf('_vv_') !== 0 || k === '_vv_photo') return;
      const el = document.getElementById(k);
      if (el) el.textContent = String(fill[k] || '-');
    });
    const src = String(fill._vv_photo || '').trim();
    const photoSrc = src && !/^https?:|^data:|^\//i.test(src) ? '/' + src : src;
    const img = document.getElementById('_vv_photo');
    const empty = document.getElementById('_vv_photo_empty');
    if (img) {
      if (photoSrc) {
        img.onerror = function () { img.style.display = 'none'; if (empty) { empty.style.display = 'block'; empty.textContent = 'Photo not found'; } };
        img.src = photoSrc;
        img.style.display = 'block';
      } else {
        img.removeAttribute('src');
        img.style.display = 'none';
      }
    }
    if (empty) { empty.style.display = photoSrc ? 'none' : 'block'; empty.textContent = '-'; }
  }, 0);
});
</script>
<script>
(function () {
  var schoolCoord = <?= json_encode($schoolCoordinators, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var schoolInput = document.getElementById('visit-school-name');
  var nameInput = document.getElementById('visit-coordinator-name');
  var numInput = document.getElementById('visit-coordinator-number');
  var lastAutoName = '';
  var lastAutoNumber = '';
  if (!schoolInput) return;
  function syncCoord() {
    var key = String(schoolInput.value || '').trim().toLowerCase();
    var info = Object.prototype.hasOwnProperty.call(schoolCoord, key) ? schoolCoord[key] : null;
    var newName = info ? String(info.name || '') : '';
    var newNumber = info ? String(info.number || '') : '';
    if (nameInput) {
      var curName = nameInput.value.trim();
      if (curName === '' || curName === lastAutoName) { nameInput.value = newName; lastAutoName = newName; }
    }
    if (numInput) {
      var curNumber = numInput.value.trim();
      if (curNumber === '' || curNumber === lastAutoNumber) { numInput.value = newNumber; lastAutoNumber = newNumber; }
    }
  }
  schoolInput.addEventListener('change', syncCoord);
  schoolInput.addEventListener('input', syncCoord);
})();
</script>
<?php render_footer(); ?>
