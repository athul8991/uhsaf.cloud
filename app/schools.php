<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_admin();

$error = '';
$employees = safe_list('employees');
$visits = safe_list('visits');
$schoolRows = safe_list('schools');

$empById = [];
$empByCode = [];
foreach ($employees as $e) {
    $empById[(string) ($e['id'] ?? '')] = $e;
    $code = strtolower((string) ($e['employee_id'] ?? ''));
    if ($code !== '') $empByCode[$code] = $e;
}
$empLabel = static function (array $r) use ($empById, $empByCode): string {
    $emp = $empById[(string) ($r['employee_record_id'] ?? '')] ?? $empByCode[strtolower((string) ($r['employee_id'] ?? ''))] ?? null;
    if ($emp) return ($emp['full_name'] ?? 'Unnamed') . ' (' . ($emp['employee_id'] ?: $emp['id']) . ')';
    $name = trim((string) ($r['employee_name'] ?? ''));
    $code = trim((string) ($r['employee_id'] ?? ''));
    return trim($name . ($code !== '' ? ' (' . $code . ')' : ''));
};

if (is_post() && is_super()) {
    verify_csrf();
    try {
        $action = (string) post('action', 'save');
        if ($action === 'delete') {
            noco()->destroy('schools', post('id'));
            flash('success', 'School record deleted.');
            redirect('schools');
        }
        $schoolName = trim((string) post('school_name', ''));
        if ($schoolName === '') throw new RuntimeException('School name is required.');
        $schoolCode = trim((string) post('school_code', ''));
        $empCode = trim((string) post('employee_id', ''));
        $employee = $empCode !== '' ? (($empById[$empCode] ?? null) ?: ($empByCode[strtolower($empCode)] ?? null)) : null;
        // also resolve by employee_id field
        if (!$employee && $empCode !== '') {
            foreach ($employees as $e) { if ((string)($e['employee_id'] ?? '') === $empCode || (string)($e['id'] ?? '') === $empCode) { $employee = $e; break; } }
        }
        $data = [
            'school_name'        => $schoolName,
            'school_code'        => $schoolCode,
            'city'               => trim((string) post('city', '')),
            'area'               => trim((string) post('area', '')),
            'status'             => trim((string) post('status', 'Active')) ?: 'Active',
            'coordinator_name'   => trim((string) post('coordinator_name', '')),
            'coordinator_number' => trim((string) post('coordinator_number', '')),
            'coordinator_designation' => trim((string) post('coordinator_designation', '')),
            'favourite_date_1'   => trim((string) post('favourite_date_1', '')) ?: null,
            'favourite_date_2'   => trim((string) post('favourite_date_2', '')) ?: null,
            'favourite_date_3'   => trim((string) post('favourite_date_3', '')) ?: null,
            'employee_record_id' => $employee ? (string) ($employee['id'] ?? '') : null,
            'employee_id'        => $employee ? (string) ($employee['employee_id'] ?: $employee['id']) : $empCode,
            'employee_name'      => $employee ? (string) ($employee['full_name'] ?? '') : '',
        ];
        $id = (string) post('id', '');
        if ($id !== '') {
            noco()->update('schools', $id, $data);
            flash('success', 'School updated.');
        } else {
            // upsert by school_code or name
            $existingId = '';
            foreach ($schoolRows as $sr) {
                $sameCode = $schoolCode !== '' && strtolower((string)($sr['school_code'] ?? '')) === strtolower($schoolCode);
                $sameName = strtolower((string)($sr['school_name'] ?? '')) === strtolower($schoolName);
                if ($sameCode || ($schoolCode === '' && $sameName)) { $existingId = (string) ($sr['id'] ?? ''); break; }
            }
            if ($existingId !== '') { noco()->update('schools', $existingId, $data); flash('success', 'School updated.'); }
            else { noco()->create('schools', $data); flash('success', 'School saved.'); }
        }
        redirect('schools');
    } catch (Throwable $e) { $error = $e->getMessage(); }
} elseif (is_post()) {
    $error = 'Only Super Admin can edit schools.';
}

// index school master records by code/name
$schoolByCode = [];
$schoolByName = [];
foreach ($schoolRows as $sr) {
    $c = strtolower(trim((string) ($sr['school_code'] ?? '')));
    $n = strtolower(trim((string) ($sr['school_name'] ?? '')));
    if ($c !== '') $schoolByCode[$c] = $sr;
    if ($n !== '') $schoolByName[$n] = $sr;
}

// Build list from visited data (distinct schools)
$byKey = [];
foreach ($visits as $v) {
    $name = trim((string) ($v['school_name'] ?? ''));
    $code = trim((string) ($v['school_code'] ?? ''));
    if ($name === '' && $code === '') continue;
    $key = strtolower($code !== '' ? 'code:' . $code : 'name:' . $name);
    if (!isset($byKey[$key])) {
        $master = ($code !== '' ? ($schoolByCode[strtolower($code)] ?? null) : null) ?? $schoolByName[strtolower($name)] ?? [];
        $byKey[$key] = [
            'id' => (string) ($master['id'] ?? ''),
            'school_code' => $code ?: (string) ($master['school_code'] ?? ''),
            'school_name' => $name ?: (string) ($master['school_name'] ?? ''),
            'city' => (string) ($v['city'] ?? ($master['city'] ?? '')),
            'area' => (string) ($v['area'] ?? ($master['area'] ?? '')),
            'status' => (string) ($v['visit_status'] ?? $master['status'] ?? 'Active'),
            'coordinator_name' => (string) ($master['coordinator_name'] ?? ($v['coordinator_name'] ?? '')),
            'coordinator_number' => (string) ($master['coordinator_number'] ?? ($v['coordinator_number'] ?? '')),
            'coordinator_designation' => (string) ($master['coordinator_designation'] ?? ''),
            'employee_record_id' => (string) ($master['employee_record_id'] ?? ($v['employee_record_id'] ?? '')),
            'employee_id' => (string) ($master['employee_id'] ?? ($v['employee_id'] ?? '')),
            'employee_name' => (string) ($master['employee_name'] ?? ($v['employee_name'] ?? '')),
            'favourite_date_1' => (string) ($master['favourite_date_1'] ?? ''),
            'favourite_date_2' => (string) ($master['favourite_date_2'] ?? ''),
            'favourite_date_3' => (string) ($master['favourite_date_3'] ?? ''),
            'total_strength' => (string) ($master['total_strength'] ?? ($v['total_strength'] ?? '')),
        ];
    } else {
        // keep latest visit status for the school
        $visitStatus = trim((string) ($v['visit_status'] ?? ''));
        if ($visitStatus !== '') $byKey[$key]['status'] = $visitStatus;
    }
}
$rows = array_values($byKey);
foreach ($rows as &$s) {
    $s['_employee_label'] = $empLabel($s);
    $s['_fav_dates'] = implode(', ', array_filter([(string)($s['favourite_date_1'] ?? ''), (string)($s['favourite_date_2'] ?? ''), (string)($s['favourite_date_3'] ?? '')]));
}
unset($s);
usort($rows, fn($a,$b) => strcmp(strtolower($a['school_name']), strtolower($b['school_name'])));

$allRows = $rows;
$q = strtolower(trim((string) get_param('q', '')));
if ($q !== '') {
    $rows = array_values(array_filter($rows, fn($s) =>
        str_contains(strtolower((string) ($s['school_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($s['school_code'] ?? '')), $q) ||
        str_contains(strtolower((string) ($s['city'] ?? '')), $q) ||
        str_contains(strtolower((string) ($s['area'] ?? '')), $q) ||
        str_contains(strtolower((string) ($s['status'] ?? '')), $q) ||
        str_contains(strtolower((string) ($s['coordinator_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($s['coordinator_number'] ?? '')), $q) ||
        str_contains(strtolower((string) ($s['_fav_dates'] ?? '')), $q) ||
        str_contains(strtolower((string) ($s['_employee_label'] ?? '')), $q)
    ));
}
$editing = null;
$editKey = (string) get_param('edit', '');
if (is_super() && $editKey !== '') {
    foreach ($rows as $r) {
        $key = strtolower((string)($r['school_code'] ?? '') !== '' ? 'code:' . (string)$r['school_code'] : 'name:' . (string)$r['school_name']);
        if ($key === strtolower($editKey) || (string)($r['id'] ?? '') === $editKey) { $editing = $r; break; }
    }
}

render_header('Schools', 'schools');
?>
<div class="page-head">
  <div><h1>Schools</h1><div class="sub"><?= count($rows) ?> visited schools</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button>
  </div>
</div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>

<form class="search-bar" method="get" action="<?= h(page_url('schools')) ?>">
  <input type="search" name="q" list="schools-suggestions" autocomplete="off" placeholder="Search school, code, city/area, employee..." value="<?= h(get_param('q', '')) ?>">
  <?php suggestions_datalist($allRows, ['school_code', 'school_name', 'city', 'area', 'status', 'coordinator_name', 'coordinator_number', '_employee_label', '_fav_dates'], 'schools-suggestions'); ?>
  <button class="btn blue sm" type="submit">Search</button>
  <a class="btn ghost sm" href="<?= h(page_url('schools')) ?>">Clear</a>
</form>

<div class="table-wrap">
<?php if (!$rows): ?><div class="empty"><span class="em-ico">*</span>No visited schools found yet.</div><?php else: ?>
  <table>
    <thead><tr><th>School Code</th><th>School Name</th><th>Area</th><th>Status</th><th>Coordinator</th><th>Coordinator Phone</th><th>Employee</th><th>Favourable Date</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $s): $rowKey = strtolower((string)($s['school_code'] ?? '') !== '' ? 'code:' . (string)$s['school_code'] : 'name:' . (string)$s['school_name']); ?>
      <tr>
        <td><?= h($s['school_code'] ?: '-') ?></td>
        <td><strong><?= h($s['school_name'] ?: '-') ?></strong></td>
        <td><?= h(trim((string) ($s['area'] ?? '') . (($s['area'] ?? '') && ($s['city'] ?? '') ? ', ' : '') . (($s['city'] ?? '') ? (string) $s['city'] : '')) ?: ($s['area'] ?: '-')) ?></td>
        <td><?= badge($s['status'] ?? 'Active') ?></td>
        <td><?= h($s['coordinator_name'] ?: '-') ?></td>
        <td><?= h($s['coordinator_number'] ?: '-') ?></td>
        <td><?= h($s['_employee_label'] ?: '-') ?></td>
        <td><?= h($s['_fav_dates'] ?: '-') ?></td>
        <td class="row-actions">
          <button class="btn sm ghost" type="button"
            data-view-school="1"
            data-code="<?= h($s['school_code'] ?? '') ?>"
            data-name="<?= h($s['school_name'] ?? '') ?>"
            data-city="<?= h($s['city'] ?? '') ?>"
            data-area="<?= h($s['area'] ?? '') ?>"
            data-status="<?= h($s['status'] ?? 'Active') ?>"
            data-coordinator="<?= h($s['coordinator_name'] ?? '') ?>"
            data-phone="<?= h($s['coordinator_number'] ?? '') ?>"
            data-designation="<?= h($s['coordinator_designation'] ?? '') ?>"
            data-strength="<?= h((string) ($s['total_strength'] ?? '')) ?>"
            data-employee="<?= h($s['_employee_label'] ?? '') ?>"
            data-fav1="<?= h($s['favourite_date_1'] ?? '') ?>"
            data-fav2="<?= h($s['favourite_date_2'] ?? '') ?>"
            data-fav3="<?= h($s['favourite_date_3'] ?? '') ?>"
          >View</button>
          <?php if (is_super()): ?>
            <a class="btn sm ghost" href="<?= h(page_url('schools', ['edit' => $rowKey])) ?>">Edit</a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<div class="modal-backdrop" id="school-view-modal" hidden>
  <div class="modal">
    <header><h3>School Details</h3><button class="btn ghost sm" type="button" data-close-modal="school-view-modal">X</button></header>
    <div class="body">
      <div class="form-grid">
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">School Code</div><div id="sv-code" style="font-weight:700"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">School Name</div><div id="sv-name" style="font-weight:700"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Area</div><div id="sv-area"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">City</div><div id="sv-city"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Status</div><div id="sv-status"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Total Strength</div><div id="sv-strength"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Coordinator</div><div id="sv-coordinator"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Coordinator Phone</div><div id="sv-phone"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Coordinator Designation</div><div id="sv-designation"></div></div>
        <div class="field"><div style="font-size:12px;color:var(--text-muted)">Employee</div><div id="sv-employee"></div></div>
        <div class="field full"><div style="font-size:12px;color:var(--text-muted)">Favourable Dates</div><div id="sv-fav"></div></div>
      </div>
    </div>
    <footer><button class="btn ghost" type="button" data-close-modal="school-view-modal">Close</button></footer>
  </div>
</div>

<?php if (is_super()): ?>
<div class="modal-backdrop" id="school-modal" <?= $editing ? '' : 'hidden' ?>>
  <div class="modal">
    <header><h3>Edit School</h3><button class="btn ghost sm" type="button" data-close-modal="school-modal">X</button></header>
    <form method="post" action="<?= h(page_url('schools')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <?php if ($editing && !empty($editing['id'])): ?><input type="hidden" name="id" value="<?= h($editing['id']) ?>"><?php endif; ?>
      <div class="body"><div class="form-grid">
        <label class="field">School name <input name="school_name" required value="<?= h($editing['school_name'] ?? '') ?>"></label>
        <label class="field">School code <input name="school_code" value="<?= h($editing['school_code'] ?? '') ?>"></label>
        <label class="field">City <input name="city" value="<?= h($editing['city'] ?? '') ?>"></label>
        <label class="field">Area <input name="area" value="<?= h($editing['area'] ?? '') ?>"></label>
        <label class="field">Status
          <select name="status">
            <?php foreach (['Active', 'Inactive'] as $st): ?>
              <option value="<?= h($st) ?>" <?= (($editing['status'] ?? 'Active') === $st) ? 'selected' : '' ?>><?= h($st) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">Coordinator name <input name="coordinator_name" value="<?= h($editing['coordinator_name'] ?? '') ?>"></label>
        <label class="field">Coordinator number <input name="coordinator_number" value="<?= h($editing['coordinator_number'] ?? '') ?>"></label>
        <label class="field">Coordinator designation <input name="coordinator_designation" value="<?= h($editing['coordinator_designation'] ?? '') ?>"></label>
        <label class="field">Employee
          <select name="employee_id">
            <option value="">- Select employee -</option>
            <?php foreach ($employees as $e): $code = (string) ($e['employee_id'] ?: $e['id']); $selected = ((string)($editing['employee_id'] ?? '') === $code) || ((string)($editing['employee_record_id'] ?? '') === (string)($e['id'] ?? '')); ?>
              <option value="<?= h($code) ?>" <?= $selected ? 'selected' : '' ?>><?= h(($e['full_name'] ?? 'Unnamed') . ' (' . ($e['employee_id'] ?: $e['id']) . ')') ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">Favourable date 1 <input name="favourite_date_1" value="<?= h($editing['favourite_date_1'] ?? '') ?>"></label>
        <label class="field">Favourable date 2 <input name="favourite_date_2" value="<?= h($editing['favourite_date_2'] ?? '') ?>"></label>
        <label class="field">Favourable date 3 <input name="favourite_date_3" value="<?= h($editing['favourite_date_3'] ?? '') ?>"></label>
      </div></div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="school-modal">Cancel</button>
        <button class="btn primary" type="submit">Save School</button>
      </footer>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('click', function(e){
  var btn = e.target.closest('[data-view-school]');
  if (!btn) return;
  var get = function(k){ return btn.getAttribute('data-' + k) || '-'; };
  var set = function(id, v){ var el = document.getElementById(id); if (el) el.textContent = v && v !== '' ? v : '-'; };
  set('sv-code', get('code')); set('sv-name', get('name')); set('sv-city', get('city')); set('sv-area', get('area'));
  set('sv-status', get('status')); set('sv-strength', get('strength')); set('sv-coordinator', get('coordinator'));
  set('sv-phone', get('phone')); set('sv-designation', get('designation')); set('sv-employee', get('employee'));
  var fav = [get('fav1'), get('fav2'), get('fav3')].filter(function(v){ return v && v !== '-'; }).join(', ');
  set('sv-fav', fav || '-');
  var modal = document.getElementById('school-view-modal');
  if (modal) modal.hidden = false;
});
</script>
<?php render_footer(); ?>
