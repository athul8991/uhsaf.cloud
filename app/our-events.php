<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_admin();

$error = '';
if (is_post()) {
    verify_csrf();
    try {
        $action = (string) post('action', 'save');
        if ($action === 'delete' && is_super()) {
            noco()->destroy('our_events', post('id'));
            flash('success', 'Event item deleted.');
            redirect('our-events');
        }
        if ($action === 'toggle') {
            $id = (string) post('id', '');
            $status = (string) post('status', 'Active') === 'Active' ? 'Active' : 'Inactive';
            if ($id !== '') store()->update('our_events', $id, ['status' => $status]);
            flash('success', 'Event status updated.');
            redirect('our-events');
        }
        $name = trim((string) post('event_name', ''));
        if ($name === '') throw new RuntimeException('Event name is required.');
        $data = [
            'event_name' => $name,
            'feedback'   => trim((string) post('feedback', '')),
            'status'     => in_array((string) post('status', 'Active'), ['Active','Inactive'], true) ? post('status', 'Active') : 'Active',
        ];
        $id = (string) post('id', '');
        if ($id !== '') {
            store()->update('our_events', $id, $data);
            flash('success', 'Event item updated.');
        } else {
            $data['created_by'] = my_name();
            store()->create('our_events', $data);
            flash('success', 'Event item saved.');
        }
        redirect('our-events');
    } catch (Throwable $e) { $error = $e->getMessage(); }
}

$rows = safe_list('our_events');
$editing = null;
if (get_param('edit')) {
    foreach ($rows as $r) if ((string) $r['id'] === (string) get_param('edit')) { $editing = $r; break; }
}

render_header('Our Events', 'our-events');
?>
<div class="page-head">
  <div><h1>Our Events</h1><div class="sub">Event master list (used in Student Registration)</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>Refresh</button>
    <button class="btn primary" type="button" onclick="openModal('ourevent-modal')">+ Add Event Item</button>
  </div>
</div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>

<div class="table-wrap">
<?php if (!$rows): ?><div class="empty"><span class="em-ico">*</span>No event items saved yet.</div><?php else: ?>
  <table>
    <thead><tr><th>Event Name</th><th>Feedback</th><th>Created Date</th><th>Created By</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><strong><?= h($r['event_name'] ?: '-') ?></strong></td>
        <td style="max-width:320px"><?= h(trim((string) ($r['feedback'] ?? '')) !== '' ? u_strimwidth((string) $r['feedback'], 0, 120, '...') : '-') ?></td>
        <td><?= h(fmt_date($r['created_at'] ?? null)) ?></td>
        <td><?= h($r['created_by'] ?? $r['who'] ?? '-') ?></td>
        <td><?= badge($r['status'] ?? 'Active') ?></td>
        <td class="row-actions">
          <form method="post" action="<?= h(page_url('our-events')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="toggle">
            <input type="hidden" name="id" value="<?= h($r['id']) ?>">
            <input type="hidden" name="status" value="<?= (($r['status'] ?? 'Active') === 'Active') ? 'Inactive' : 'Active' ?>">
            <button class="btn sm ghost" type="submit"><?= (($r['status'] ?? 'Active') === 'Active') ? 'Set Inactive' : 'Set Active' ?></button>
          </form>
          <a class="btn sm ghost" href="<?= h(page_url('our-events', ['edit' => $r['id']])) ?>">Edit</a>
          <?php if (is_super()): ?>
            <form method="post" action="<?= h(page_url('our-events')) ?>" onsubmit="return confirm('Delete this event item?')">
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

<div class="modal-backdrop" id="ourevent-modal" <?= $editing || is_post() ? '' : 'hidden' ?>>
  <div class="modal">
    <header><h3><?= $editing ? 'Edit Event Item' : 'Add Event Item' ?></h3><button class="btn ghost sm" type="button" data-close-modal="ourevent-modal">X</button></header>
    <form method="post" action="<?= h(page_url('our-events')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <?php if ($editing): ?><input type="hidden" name="id" value="<?= h($editing['id']) ?>"><?php endif; ?>
      <div class="body"><div class="form-grid">
        <label class="field full">Event name <input name="event_name" required value="<?= h($editing['event_name'] ?? '') ?>" placeholder="e.g. Drawing"></label>
        <label class="field full">Feedback <textarea name="feedback" rows="4" placeholder="Event feedback..."><?= h($editing['feedback'] ?? '') ?></textarea></label>
        <label class="field">Status
          <select name="status">
            <?php foreach (['Active','Inactive'] as $s): ?>
              <option value="<?= h($s) ?>" <?= (($editing['status'] ?? 'Active') === $s) ? 'selected' : '' ?>><?= h($s) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div></div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="ourevent-modal">Cancel</button>
        <button class="btn primary" type="submit">Save</button>
      </footer>
    </form>
  </div>
</div>
<?php render_footer(); ?>
