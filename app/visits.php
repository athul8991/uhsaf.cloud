<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_login();

$employees = is_admin() ? safe_list('employees') : [];
$schools = safe_list('schools');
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
            $employeeId = (string) (current_user()['employee_code'] ?? current_user()['username'] ?? '');
        }

        noco()->create('visits', [
            'visit_date'          => post('visit_date', '') ?: date('Y-m-d'),
            'school_name'         => trim((string) post('school_name', '')),
            'school_code'         => trim((string) post('school_code', '')),
            'area'                => trim((string) post('area', '')),
            'city'                => trim((string) post('city', '')),
            'visit_status'        => trim((string) post('visit_status', 'Completed')) ?: 'Completed',
            'photo_url'           => trim((string) post('photo_url', '')),
            'employee_id'         => $employeeId,
            'employee_name'       => $employeeName,
            'employee_record_id'  => $recId ? (string) $recId : null,
        ]);
        flash('success', 'School visit saved.');
        redirect('visits');
    } catch (Throwable $e) { $error = $e->getMessage(); }
}

$filter = [];
if (is_employee() && my_employee_record_id()) $filter['_employeeRecordId'] = my_employee_record_id();
$rows = safe_list('visits', $filter);

$q = strtolower(trim((string) get_param('q', '')));
if ($q !== '') {
    $rows = array_values(array_filter($rows, fn($v) =>
        str_contains(strtolower((string) ($v['school_name'] ?? '')), $q)
        || str_contains(strtolower((string) ($v['school_code'] ?? '')), $q)
        || str_contains(strtolower((string) ($v['employee_name'] ?? '')), $q)
        || str_contains(strtolower((string) ($v['city'] ?? '')), $q)
        || str_contains(strtolower((string) ($v['area'] ?? '')), $q)
    ));
}

render_header('School Visits', 'visits');
?>
<div class="page-head">
  <div><h1>School Visits</h1><div class="sub">Field visit reports - <?= count($rows) ?> shown</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>Refresh</button>
    <button class="btn primary" type="button" onclick="openModal('visit-modal')">+ Add Visit</button>
  </div>
</div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>

<form class="search-bar" method="get" action="<?= h(page_url('visits')) ?>">
  <input type="search" name="q" placeholder="Search school, code, employee, city/area..." value="<?= h(get_param('q', '')) ?>">
  <button class="btn blue sm" type="submit">Search</button>
  <a class="btn ghost sm" href="<?= h(page_url('visits')) ?>">Clear</a>
</form>

<div class="table-wrap">
<?php if (!$rows): ?><div class="empty"><span class="em-ico">*</span>No visits found.</div><?php else: ?>
  <table>
    <thead><tr><th>Date</th><th>School</th><th>School Code</th><th>City / Area</th><th>Employee</th><th>Status</th><th>Photo</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $v): $photo = trim((string) ($v['photo_url'] ?? '')); ?>
      <tr>
        <td><?= h(fmt_date($v['visit_date'] ?? null)) ?></td>
        <td><strong><?= h($v['school_name'] ?: '-') ?></strong></td>
        <td><?= h($v['school_code'] ?: '-') ?></td>
        <td><?= h(trim((string) ($v['city'] ?? '') . (($v['city'] ?? '') && ($v['area'] ?? '') ? ' / ' : '') . (string) ($v['area'] ?? '')) ?: '-') ?></td>
        <td><?= h($v['employee_name'] ?: $v['employee_id'] ?: '-') ?></td>
        <td><?= badge($v['visit_status'] ?? 'Completed') ?></td>
        <td><?php if ($photo !== ''): ?><a class="btn sm ghost" href="<?= h($photo) ?>" target="_blank" rel="noopener">View</a><?php else: ?>-<?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<div class="modal-backdrop" id="visit-modal" <?= get_param('new') === '1' || is_post() ? '' : 'hidden' ?>>
  <div class="modal">
    <header><h3>Add School Visit</h3><button class="btn ghost sm" type="button" data-close-modal="visit-modal">X</button></header>
    <form method="post" action="<?= h(page_url('visits')) ?>">
      <?= csrf_field() ?>
      <div class="body"><div class="form-grid">
        <label class="field">Date <input name="visit_date" type="date" value="<?= h(date('Y-m-d')) ?>" required></label>
        <label class="field">School (pick to autofill)
          <select id="visit-school" onchange="applyVisitSchool()">
            <option value="">- Select school -</option>
            <?php foreach ($schools as $s): ?>
              <option value="<?= h($s['school_name'] ?? '') ?>"
                data-code="<?= h($s['school_code'] ?? '') ?>"
                data-city="<?= h($s['city'] ?? '') ?>"
                data-area="<?= h($s['area'] ?? '') ?>">
                <?= h(($s['school_name'] ?? '') . ' (' . ($s['school_code'] ?? $s['id']) . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">School name <input name="school_name" id="visit-school-name" placeholder="School name" required></label>
        <label class="field">School code <input name="school_code" id="visit-code" placeholder="SCH-001"></label>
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
<script>
function syncVisitSchoolName(v){ /* keep select/manual in sync lightly */ }
function applyVisitSchool(){
  var sel = document.getElementById('visit-school'); if(!sel) return;
  var o = sel.options[sel.selectedIndex];
  var set = function(id,val){ var el=document.getElementById(id); if(el && !el.value) el.value = val||''; };
  document.getElementById('visit-school-name').value = o.value || '';
  document.getElementById('visit-code').value = o.dataset.code || '';
  document.getElementById('visit-city').value = o.dataset.city || '';
  document.getElementById('visit-area').value = o.dataset.area || '';
}
// ensure manual name wins into posted school_name by copying on submit
document.addEventListener('DOMContentLoaded', function(){
  var form = document.querySelector('#visit-modal form');
  if(!form) return;
  form.addEventListener('submit', function(){
    var manual = document.getElementById('visit-school-name');
    var sel = document.getElementById('visit-school');
    if(manual && manual.value && sel){ sel.value = manual.value; }
  });
});
</script>
<?php render_footer(); ?>
