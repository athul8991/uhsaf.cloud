<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_admin();

$error = '';
$schools = safe_list('schools');
if (is_post()) {
    verify_csrf();
    try {
        if (post('action') === 'delete' && is_super()) {
            noco()->destroy('registrations', post('id'));
            flash('success', 'Registration deleted.');
            redirect('app/registrations.php');
        }
        noco()->create('registrations', [
            'student_name' => trim((string) post('student_name', '')),
            'class'        => trim((string) post('class', '')),
            'district'     => trim((string) post('district', '')),
            'event_name'   => trim((string) post('event_name', '')),
            'phone_number' => trim((string) post('phone_number', '')),
            'amount'       => post('amount', '') !== '' ? (float) post('amount') : null,
            'school_id'    => trim((string) post('school_id', '')) ?: null,
        ]);
        flash('success', 'Student registration added.');
        redirect('app/registrations.php');
    } catch (Throwable $e) { $error = $e->getMessage(); }
}

$rows = safe_list('registrations');
$q = strtolower(trim((string) get_param('q', '')));
if ($q !== '') {
    $rows = array_values(array_filter($rows, fn($r) =>
        str_contains(strtolower((string) ($r['student_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['school_name'] ?? '')), $q) ||
        str_contains(strtolower((string) ($r['event_name'] ?? '')), $q)
    ));
}
$totalAmount = array_sum(array_map(fn($r) => (float) ($r['amount'] ?? 0), $rows));

render_header('Student Registrations', 'registrations.php');
?>
<div class="page-head">
  <div><h1>Student Registrations</h1><div class="sub"><?= count($rows) ?> records · Total amount <?= number_format($totalAmount, 2) ?></div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button>
    <button class="btn primary" type="button" onclick="openModal('reg-modal')">+ Add Registration</button>
  </div>
</div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>

<form class="search-bar" method="get" action="<?= h(page_url('registrations.php')) ?>">
  <input type="search" name="q" placeholder="Search student, school, event…" value="<?= h(get_param('q', '')) ?>">
  <button class="btn blue sm" type="submit">Search</button>
  <a class="btn ghost sm" href="<?= h(page_url('registrations.php')) ?>">Clear</a>
</form>

<div class="table-wrap">
<?php if (!$rows): ?><div class="empty"><span class="em-ico">✎</span>No registrations found.</div><?php else: ?>
  <table>
    <thead><tr><th>Student</th><th>Class</th><th>District</th><th>School</th><th>Event</th><th>Phone</th><th>Amount</th><th>Created</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><strong><?= h($r['student_name'] ?: '—') ?></strong></td>
        <td><?= h($r['class'] ?: '—') ?></td>
        <td><?= h($r['district'] ?: '—') ?></td>
        <td><?= h($r['school_name'] ?: '—') ?></td>
        <td><?= h($r['event_name'] ?: '—') ?></td>
        <td><?= h($r['phone_number'] ?: '—') ?></td>
        <td><?= h($r['amount'] ?? '—') ?></td>
        <td><?= h(fmt_date($r['created_at'] ?? null)) ?></td>
        <td><?php if (is_super()): ?><form method="post" action="<?= h(page_url('registrations.php')) ?>" onsubmit="return confirm('Delete this registration?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= h($r['id']) ?>"><button class="btn sm danger" type="submit">✕</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<div class="modal-backdrop" id="reg-modal" <?= get_param('new') === '1' || is_post() ? '' : 'hidden' ?>>
  <div class="modal">
    <header><h3>Add Student Registration</h3><button class="btn ghost sm" type="button" data-close-modal="reg-modal">✕</button></header>
    <form method="post" action="<?= h(page_url('registrations.php')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <div class="body"><div class="form-grid">
        <label class="field">Student name <input name="student_name" required></label>
        <label class="field">Class <input name="class"></label>
        <label class="field">District <input name="district"></label>
        <label class="field">Event name <input name="event_name"></label>
        <label class="field">Phone number <input name="phone_number"></label>
        <label class="field">Amount <input name="amount" type="number" step="0.01"></label>
        <label class="field full">School
          <select name="school_id"><option value="">— None —</option>
            <?php foreach ($schools as $s): ?>
              <option value="<?= h($s['id']) ?>"><?= h(($s['school_name'] ?? 'Unnamed') . ($s['school_code'] ? ' (' . $s['school_code'] . ')' : '')) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div></div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="reg-modal">Cancel</button>
        <button class="btn primary" type="submit">Save</button>
      </footer>
    </form>
  </div>
</div>
<?php render_footer(); ?>
