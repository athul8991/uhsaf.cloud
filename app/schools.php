<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_admin();

$error = '';
if (is_post()) {
    verify_csrf();
    try {
        if (post('action') === 'delete' && is_super()) {
            noco()->destroy('schools', post('id'));
            flash('success', 'School deleted.');
            redirect('app/schools.php');
        }
        $data = [
            'school_name'          => trim((string) post('school_name', '')),
            'school_code'          => trim((string) post('school_code', '')),
            'city'                 => trim((string) post('city', '')),
            'area'                 => trim((string) post('area', '')),
            'coordinator_name'     => trim((string) post('coordinator_name', '')),
            'coordinator_number'   => trim((string) post('coordinator_number', '')),
            'coordinator_designation' => trim((string) post('coordinator_designation', '')),
            'total_strength'       => post('total_strength', '') !== '' ? (int) post('total_strength') : null,
            'favourite_date_1'     => trim((string) post('favourite_date_1', '')) ?: null,
            'favourite_date_2'     => trim((string) post('favourite_date_2', '')) ?: null,
            'favourite_date_3'     => trim((string) post('favourite_date_3', '')) ?: null,
        ];
        if ($data['school_name'] === '') throw new RuntimeException('School name is required.');
        $id = (string) post('id', '');
        if ($id !== '') { noco()->update('schools', $id, $data); flash('success', 'School updated.'); }
        else { noco()->create('schools', $data); flash('success', 'School added.'); }
        redirect('app/schools.php');
    } catch (Throwable $e) { $error = $e->getMessage(); }
}

$rows = safe_list('schools');
$q = strtolower(trim((string) get_param('q', '')));
if ($q !== '') {
    $rows = array_values(array_filter($rows, fn($s) =>
        str_contains(strtolower((string) ($s['school_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($s['school_code'] ?? '')), $q) ||
        str_contains(strtolower((string) ($s['city'] ?? '')), $q)
    ));
}
$editing = null;
if (get_param('edit')) foreach ($rows as $r) if ((string) $r['id'] === (string) get_param('edit')) { $editing = $r; break; }

render_header('Schools', 'schools.php');
?>
<div class="page-head">
  <div><h1>Schools</h1><div class="sub"><?= count($rows) ?> schools</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button>
    <button class="btn primary" type="button" onclick="openModal('school-modal')">+ Add School</button>
  </div>
</div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>

<form class="search-bar" method="get" action="<?= h(page_url('schools.php')) ?>">
  <input type="search" name="q" placeholder="Search school, code, city…" value="<?= h(get_param('q', '')) ?>">
  <button class="btn blue sm" type="submit">Search</button>
  <a class="btn ghost sm" href="<?= h(page_url('schools.php')) ?>">Clear</a>
</form>

<div class="table-wrap">
<?php if (!$rows): ?><div class="empty"><span class="em-ico">⌂</span>No schools found.</div><?php else: ?>
  <table>
    <thead><tr><th>Code</th><th>School</th><th>City / Area</th><th>Strength</th><th>Coordinator</th><th>Contact</th><th>Favourable dates</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $s): ?>
      <tr>
        <td><?= h($s['school_code'] ?: '—') ?></td>
        <td><strong><?= h($s['school_name'] ?: '—') ?></strong></td>
        <td><?= h(trim(($s['city'] ?? '') . ($s['area'] ? ' / ' . $s['area'] : '')) ?: '—') ?></td>
        <td><?= h($s['total_strength'] ?? '—') ?></td>
        <td><?= h($s['coordinator_name'] ?: '—') ?></td>
        <td><?= h($s['coordinator_number'] ?: '—') ?></td>
        <td><?= h(implode(', ', array_filter([$s['favourite_date_1'] ?? '', $s['favourite_date_2'] ?? '', $s['favourite_date_3'] ?? ''])) ?: '—') ?></td>
        <td class="row-actions">
          <a class="btn sm ghost" href="<?= h(page_url('schools.php', ['edit' => $s['id']])) ?>">Edit</a>
          <?php if (is_super()): ?>
            <form method="post" action="<?= h(page_url('schools.php')) ?>" onsubmit="return confirm('Delete this school?')">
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

<div class="modal-backdrop" id="school-modal" <?= $editing || get_param('new') === '1' || is_post() ? '' : 'hidden' ?>>
  <div class="modal">
    <header><h3><?= $editing ? 'Edit School' : 'Add School' ?></h3><button class="btn ghost sm" type="button" data-close-modal="school-modal">✕</button></header>
    <form method="post" action="<?= h(page_url('schools.php')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <?php if ($editing): ?><input type="hidden" name="id" value="<?= h($editing['id']) ?>"><?php endif; ?>
      <div class="body"><div class="form-grid">
        <label class="field">School name <input name="school_name" required value="<?= h($editing['school_name'] ?? '') ?>"></label>
        <label class="field">School code <input name="school_code" value="<?= h($editing['school_code'] ?? '') ?>"></label>
        <label class="field">City <input name="city" value="<?= h($editing['city'] ?? '') ?>"></label>
        <label class="field">Area / District <input name="area" value="<?= h($editing['area'] ?? '') ?>"></label>
        <label class="field">Total strength <input name="total_strength" type="number" min="0" value="<?= h($editing['total_strength'] ?? '') ?>"></label>
        <label class="field">Coordinator name <input name="coordinator_name" value="<?= h($editing['coordinator_name'] ?? '') ?>"></label>
        <label class="field">Coordinator number <input name="coordinator_number" value="<?= h($editing['coordinator_number'] ?? '') ?>"></label>
        <label class="field">Coordinator designation <input name="coordinator_designation" value="<?= h($editing['coordinator_designation'] ?? '') ?>"></label>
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
<?php render_footer(); ?>
