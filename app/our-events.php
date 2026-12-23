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
            flash('success', 'Event deleted.');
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
            'event_time' => post('event_time') ?: null,
            'who'        => trim((string) post('who', '')),
            'status'     => in_array((string) post('status', 'Active'), ['Active','Inactive'], true) ? post('status', 'Active') : 'Active',
            'feedback'   => trim((string) post('feedback', '')),
        ];
        $id = (string) post('id', '');
        if ($id !== '') { store()->update('our_events', $id, $data); flash('success', 'Event updated.'); }
        else { store()->create('our_events', $data); flash('success', 'Event saved.'); }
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
    <button class="btn primary" type="button" onclick="openModal('ourevent-modal')">+ Add Event</button>
  </div>
</div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>

<div class="table-wrap">
<?php if (!$rows): ?><div class="empty"><span class="em-ico">*</span>No events saved yet.</div><?php else: ?>
  <table>
    <thead><tr><th>Event Name</th><th>Time</th><th>cordinator</th><th>Feedback</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><strong><?= h($r['event_name'] ?: '-') ?></strong></td>
        <td><?= h(fmt_time($r['event_time'] ?? null)) ?></td>
        <td><?= h($r['who'] ?: '-') ?></td>
        <td style="max-width:260px"><?= h(trim((string) ($r['feedback'] ?? '')) !== '' ? u_strimwidth((string) $r['feedback'], 0, 90, '...') : '-') ?></td>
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
            <form method="post" action="<?= h(page_url('our-events')) ?>" onsubmit="return confirm('Delete this event?')">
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
    <header><h3><?= $editing ? 'Edit Event' : 'Add Event' ?></h3><button class="btn ghost sm" type="button" data-close-modal="ourevent-modal">X</button></header>
    <form method="post" action="<?= h(page_url('our-events')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <?php if ($editing): ?><input type="hidden" name="id" value="<?= h($editing['id']) ?>"><?php endif; ?>
      <div class="body"><div class="form-grid">
        <label class="field full">Event name <input name="event_name" required value="<?= h($editing['event_name'] ?? '') ?>" placeholder="e.g. Drawing"></label>
        <label class="field">Time <input name="event_time" type="time" value="<?= h(substr((string) ($editing['event_time'] ?? ''), 0, 5)) ?>"></label>
        <label class="field">Cordinator <input name="who" value="<?= h($editing['who'] ?? '') ?>" placeholder="Who / coordinator"></label>
        <label class="field">Status
          <select name="status">
            <?php foreach (['Active','Inactive'] as $s): ?>
              <option value="<?= h($s) ?>" <?= (($editing['status'] ?? 'Active') === $s) ? 'selected' : '' ?>><?= h($s) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field full">Event feedback <textarea name="feedback" rows="3" placeholder="Feedback..."><?= h($editing['feedback'] ?? '') ?></textarea></label>
      </div></div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="ourevent-modal">Cancel</button>
        <button class="btn primary" type="submit">Save</button>
      </footer>
    </form>
  </div>
</div>
<?php render_footer(); ?>
