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
    try {
        $action = (string) post('action', 'save');
        if ($action === 'delete' && is_super()) {
            noco()->destroy('schools', post('id'));
            flash('success', 'School deleted.');
            redirect('schools');
        }
        if ($action === 'save' && is_super()) {
            $empCode = trim((string) post('employee_id', ''));
            $employee = $empCode !== '' ? $resolveEmployee($empCode) : null;
            $data = [
                'school_name'             => trim((string) post('school_name', '')),
                'school_code'             => trim((string) post('school_code', '')),
                'city'                    => trim((string) post('city', '')),
                'area'                    => trim((string) post('area', '')),
                'status'                  => trim((string) post('status', 'Active')) ?: 'Active',
                'coordinator_name'        => trim((string) post('coordinator_name', '')),
                'coordinator_number'      => trim((string) post('coordinator_number', '')),
                'coordinator_designation' => trim((string) post('coordinator_designation', '')),
                'total_strength'          => post('total_strength', '') !== '' ? (int) post('total_strength') : null,
                'favourite_date_1'        => trim((string) post('favourite_date_1', '')) ?: null,
                'favourite_date_2'        => trim((string) post('favourite_date_2', '')) ?: null,
                'favourite_date_3'        => trim((string) post('favourite_date_3', '')) ?: null,
                'employee_record_id'      => $employee ? (string) ($employee['id'] ?? '') : null,
                'employee_id'             => $empCode,
                'employee_name'           => $employee ? (string) ($employee['full_name'] ?? '') : '',
            ];
            if ($data['school_name'] === '') throw new RuntimeException('School name is required.');
            $id = (string) post('id', '');
            if ($id !== '') { noco()->update('schools', $id, $data); flash('success', 'School updated.'); }
            else { noco()->create('schools', $data); flash('success', 'School added.'); }
            redirect('schools');
        }
        if ($action === 'save' && !is_super()) {
            throw new RuntimeException('Only Super Admin can add or edit schools.');
        }
    } catch (Throwable $e) { $error = $e->getMessage(); }
}

$rows = safe_list('schools');
$empById = [];
$empByCode = [];
foreach ($employees as $e) {
    $empById[(string) ($e['id'] ?? '')] = $e;
    $code = strtolower((string) ($e['employee_id'] ?? ''));
    if ($code !== '') $empByCode[$code] = $e;
}
foreach ($rows as &$s) {
    $emp = $empById[(string) ($s['employee_record_id'] ?? '')] ?? $empByCode[strtolower((string) ($s['employee_id'] ?? ''))] ?? null;
    if ($emp) {
        $s['_employee_label'] = ($emp['full_name'] ?? 'Unnamed') . ' (' . ($emp['employee_id'] ?: $emp['id']) . ')';
    } else {
        $name = trim((string) ($s['employee_name'] ?? ''));
        $code = trim((string) ($s['employee_id'] ?? ''));
        $s['_employee_label'] = trim($name . ($code !== '' ? ' (' . $code . ')' : ''));
    }
    $s['_fav_dates'] = implode(', ', array_filter([(string) ($s['favourite_date_1'] ?? ''), (string) ($s['favourite_date_2'] ?? ''), (string) ($s['favourite_date_3'] ?? '')]));
}
unset($s);

$q = strtolower(trim((string) get_param('q', '')));
if ($q !== '') {
    $rows = array_values(array_filter($rows, fn($s) =>
        str_contains(strtolower((string) ($s['school_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($s['school_code'] ?? '')), $q) ||
        str_contains(strtolower((string) ($s['city'] ?? '')), $q) ||
        str_contains(strtolower((string) ($s['area'] ?? '')), $q) ||
        str_contains(strtolower((string) ($s['_employee_label'] ?? '')), $q)
    ));
}
$editing = null;
if (is_super() && get_param('edit')) foreach ($rows as $r) if ((string) $r['id'] === (string) get_param('edit')) { $editing = $r; break; }

render_header('Schools', 'schools');
?>
<div class="page-head">
  <div><h1>Schools</h1><div class="sub"><?= count($rows) ?> schools</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>Refresh</button>
    <?php if (is_super()): ?><button class="btn primary" type="button" onclick="openModal('school-modal')">+ Add School</button><?php endif; ?>
  </div>
</div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>

<form class="search-bar" method="get" action="<?= h(page_url('schools')) ?>">
  <input type="search" name="q" placeholder="Search school, code, city/area, employee..." value="<?= h(get_param('q', '')) ?>">
  <button class="btn blue sm" type="submit">Search</button>
  <a class="btn ghost sm" href="<?= h(page_url('schools')) ?>">Clear</a>
</form>

<div class="table-wrap">
<?php if (!$rows): ?><div class="empty"><span class="em-ico">*</span>No schools found.</div><?php else: ?>
  <table>
    <thead><tr><th>School Code</th><th>School Name</th><th>Area</th><th>Status</th><th>Coordinator</th><th>Coordinator Phone</th><th>Employee</th><th>Favourable Date</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $s): ?>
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
            <a class="btn sm ghost" href="<?= h(page_url('schools', ['edit' => $s['id']])) ?>">Edit</a>
            <form method="post" action="<?= h(page_url('schools')) ?>" onsubmit="return confirm('Delete this school?')">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= h($s['id']) ?>">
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
<div class="modal-backdrop" id="school-modal" <?= $editing || get_param('new') === '1' || is_post() ? '' : 'hidden' ?>>
  <div class="modal">
    <header><h3><?= $editing ? 'Edit School' : 'Add School' ?></h3><button class="btn ghost sm" type="button" data-close-modal="school-modal">X</button></header>
    <form method="post" action="<?= h(page_url('schools')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <?php if ($editing): ?><input type="hidden" name="id" value="<?= h($editing['id']) ?>"><?php endif; ?>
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
        <label class="field">Total strength <input name="total_strength" type="number" min="0" value="<?= h($editing['total_strength'] ?? '') ?>"></label>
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
        <label class="field full">Favourable date 3 <input name="favourite_date_3" value="<?= h($editing['favourite_date_3'] ?? '') ?>"></label>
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
  set('sv-code', get('code'));
  set('sv-name', get('name'));
  set('sv-city', get('city'));
  set('sv-area', get('area'));
  set('sv-status', get('status'));
  set('sv-strength', get('strength'));
  set('sv-coordinator', get('coordinator'));
  set('sv-phone', get('phone'));
  set('sv-designation', get('designation'));
  set('sv-employee', get('employee'));
  var fav = [get('fav1'), get('fav2'), get('fav3')].filter(function(v){ return v && v !== '-'; }).join(', ');
  set('sv-fav', fav || '-');
  var modal = document.getElementById('school-view-modal');
  if (modal) modal.hidden = false;
});
</script>
<?php render_footer(); ?>
