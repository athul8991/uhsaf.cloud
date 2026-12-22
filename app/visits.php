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
        $recId = my_employee_record_id();
        if (is_admin() && post('employee_id')) {
            foreach ($employees as $e) {
                if ((string) ($e['employee_id'] ?? '') === post('employee_id') || (string) $e['id'] === post('employee_id')) {
                    $recId = $e['id'] ?? $recId; break;
                }
            }
        }
        noco()->create('visits', [
            'visit_date'               => post('visit_date', '') ?: date('Y-m-d'),
            'school_name'              => trim((string) post('school_name', '')),
            'school_code'              => trim((string) post('school_code', '')),
            'school_phone'             => trim((string) post('school_phone', '')),
            'area'                     => trim((string) post('area', '')),
            'city'                     => trim((string) post('city', '')),
            'purpose'                  => trim((string) post('purpose', '')),
            'outcome'                  => trim((string) post('outcome', '')),
            'visit_status'             => trim((string) post('visit_status', 'Completed')),
            'applications_distributed' => post('applications_distributed', '') !== '' ? (int) post('applications_distributed') : null,
            'total_strength'           => post('total_strength', '') !== '' ? (int) post('total_strength') : null,
            'coordinator_name'         => trim((string) post('coordinator_name', '')),
            'coordinator_number'       => trim((string) post('coordinator_number', '')),
            'employee_record_id'       => $recId,
        ]);
        flash('success', 'School visit recorded.');
        redirect('app/visits.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$visits = safe_list('visits');
if (is_employee()) {
    $rec = (string) my_employee_record_id();
    $code = strtolower(my_employee_code());
    $visits = array_values(array_filter($visits, function ($v) use ($rec, $code) {
        $ids = array_map('strtolower', [
            (string) ($v['marketing_employee']['id'] ?? ''),
            (string) ($v['marketing_employee']['employee_id'] ?? ''),
            (string) ($v['employee_id'] ?? ''),
        ]);
        return ($rec !== '' && in_array($rec, $ids, true)) || ($code !== '' && in_array($code, $ids, true));
    }));
}
$q = strtolower(trim((string) get_param('q', '')));
if ($q !== '') {
    $visits = array_values(array_filter($visits, fn($v) =>
        str_contains(strtolower((string) ($v['school_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($v['city'] ?? '')), $q) ||
        str_contains(strtolower((string) ($v['area'] ?? '')), $q)
    ));
}

render_header('School Visits', 'visits.php');
?>
<div class="page-head">
  <div><h1>School Visits</h1><div class="sub">Field visit log · <?= count($visits) ?> records</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button>
    <button class="btn primary" type="button" onclick="openModal('visit-modal')">+ Add Visit</button>
  </div>
</div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>

<form class="search-bar" method="get" action="<?= h(page_url('visits.php')) ?>">
  <input type="search" name="q" placeholder="Search school, city, area…" value="<?= h(get_param('q', '')) ?>">
  <button class="btn blue sm" type="submit">Search</button>
  <a class="btn ghost sm" href="<?= h(page_url('visits.php')) ?>">Clear</a>
</form>

<div class="table-wrap">
<?php if (!$visits): ?><div class="empty"><span class="em-ico">◈</span>No school visits found.</div><?php else: ?>
  <table>
    <thead><tr><th>Date</th><th>School</th><th>City / Area</th><th>Employee</th><th>Applications</th><th>Purpose / Outcome</th><th>Photo</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($visits as $v): ?>
      <tr>
        <td><?= h(fmt_date($v['visit_date'] ?? $v['createdAt'] ?? null)) ?></td>
        <td><strong><?= h($v['school_name'] ?: $v['school_code'] ?: '—') ?></strong><?php if (!empty($v['school_code'])): ?><div style="font-size:11px;color:var(--text-muted)"><?= h($v['school_code']) ?></div><?php endif; ?></td>
        <td><?= h(trim(($v['city'] ?? '') . ($v['area'] ? ' / ' . $v['area'] : '')) ?: '—') ?></td>
        <td><?= h($v['marketing_employee']['full_name'] ?? $v['employee_id'] ?? '—') ?></td>
        <td><?= h($v['applications_distributed'] ?? '—') ?></td>
        <td style="max-width:220px"><?= h(u_strimwidth((string) ($v['purpose'] ?: $v['outcome'] ?: '—'), 0, 90, '…')) ?></td>
        <td><?php if (!empty($v['photo_url'])): ?><a href="<?= h($v['photo_url']) ?>" target="_blank" rel="noopener"><img class="photo-thumb" src="<?= h($v['photo_url']) ?>" alt="Visit"></a><?php else: ?>—<?php endif; ?></td>
        <td><?= badge($v['visit_status'] ?? 'Completed') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<div class="modal-backdrop" id="visit-modal" <?= get_param('new') === '1' || is_post() ? '' : 'hidden' ?>>
  <div class="modal">
    <header><h3>Record School Visit</h3><button class="btn ghost sm" type="button" data-close-modal="visit-modal">✕</button></header>
    <form method="post" action="<?= h(page_url('visits.php')) ?>">
      <?= csrf_field() ?>
      <div class="body">
        <div class="form-grid">
          <?php if (is_admin()): ?>
            <label class="field full">Employee
              <select name="employee_id">
                <?php foreach ($employees as $e): ?>
                  <option value="<?= h($e['employee_id'] ?: $e['id']) ?>"><?= h(($e['full_name'] ?? 'Unnamed') . ' (' . ($e['employee_id'] ?: $e['id']) . ')') ?></option>
                <?php endforeach; ?>
              </select>
            </label>
          <?php endif; ?>
          <label class="field">Visit date <input name="visit_date" type="date" value="<?= h(date('Y-m-d')) ?>"></label>
          <label class="field">Pick a school
            <select name="school_picker" onchange="var o=this.options[this.selectedIndex];document.querySelector('[name=school_name]').value=o.value;document.querySelector('[name=school_code]').value=o.dataset.code||'';document.querySelector('[name=city]').value=o.dataset.city||'';">
              <option value="">— Select school —</option>
              <?php foreach ($schools as $s): ?>
                <option value="<?= h($s['school_name'] ?? '') ?>" data-code="<?= h($s['school_code'] ?? '') ?>" data-city="<?= h($s['city'] ?? '') ?>">
                  <?= h(($s['school_name'] ?? 'Unnamed') . ($s['school_code'] ? ' (' . $s['school_code'] . ')' : '')) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field">School name (or type manually) <input name="school_name" placeholder="School name"></label>
          <label class="field">School code <input name="school_code"></label>
          <label class="field">City <input name="city"></label>
          <label class="field">Area <input name="area"></label>
          <label class="field">Applications distributed <input name="applications_distributed" type="number" min="0"></label>
          <label class="field">Total strength <input name="total_strength" type="number" min="0"></label>
          <label class="field">Coordinator name <input name="coordinator_name"></label>
          <label class="field">Coordinator number <input name="coordinator_number"></label>
          <label class="field">Purpose <input name="purpose"></label>
          <label class="field">Outcome <input name="outcome"></label>
          <label class="field">Visit status
            <select name="visit_status"><option>Completed</option><option>Pending</option><option>Scheduled</option><option>Cancelled</option></select>
          </label>
        </div>
      </div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="visit-modal">Cancel</button>
        <button class="btn primary" type="submit">Save Visit</button>
      </footer>
    </form>
  </div>
</div>
<?php render_footer(); ?>
