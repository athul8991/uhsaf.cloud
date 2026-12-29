<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_admin();

$error = '';
$parentEvents = safe_list('events');
$parentEventById = [];
foreach ($parentEvents as $pe) {
    $pid = (string) ($pe['id'] ?? '');
    if ($pid !== '') $parentEventById[$pid] = $pe;
}

if (is_post()) {
    verify_csrf();
    try {
        $action = (string) post('action', 'save');
        if ($action === 'delete' && is_super()) {
            $deleteId = (string) post('id', '');
            $existingItem = $deleteId !== '' ? store()->get('our_events', $deleteId) : null;
            noco()->destroy('our_events', $deleteId);
            if ($existingItem && !empty($existingItem['event_id'])) {
                sync_event_items_json_for_events([(int) $existingItem['event_id']]);
            }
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
        if ($name === '') throw new RuntimeException('Event item name is required.');
        $eventId = trim((string) post('event_id', ''));
        if ($eventId === '' || !isset($parentEventById[$eventId])) throw new RuntimeException('Select the parent event for this event item.');
        $data = [
            'event_name' => $name,
            'event_id'   => (int) $eventId,
            'status'     => in_array((string) post('status', 'Active'), ['Active','Inactive'], true) ? post('status', 'Active') : 'Active',
        ];
        $id = (string) post('id', '');
        $oldEventId = 0;
        if ($id !== '') {
            $existingItem = store()->get('our_events', $id);
            if ($existingItem && !empty($existingItem['event_id'])) $oldEventId = (int) $existingItem['event_id'];
            store()->update('our_events', $id, $data);
            flash('success', 'Event item updated.');
        } else {
            $data['created_by'] = my_name();
            store()->create('our_events', $data);
            flash('success', 'Event item saved.');
        }
        sync_event_items_json_for_events(array_filter([$oldEventId, (int) $eventId]));
        redirect('our-events');
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        redirect('our-events');
    }
}

$rows = safe_list('our_events');
$allRegistrations = safe_list('registrations');
$regByItemId = [];
$legacyRegByItemName = [];
foreach ($allRegistrations as $r) {
    $ids = registration_event_item_ids($r);
    if ($ids !== null) {
        foreach ($ids as $iid) {
            $k = (string) $iid;
            $regByItemId[$k] = ($regByItemId[$k] ?? 0) + 1;
        }
        continue;
    }
    $item = trim((string) ($r['event_item'] ?? ($r['event_name'] ?? '')));
    if ($item === '') continue;
    $key = strtolower($item);
    $legacyRegByItemName[$key] = ($legacyRegByItemName[$key] ?? 0) + 1;
}
$totalStudents = count($allRegistrations);
$activeItems = count(array_filter($rows, fn($r) => strtolower((string) ($r['status'] ?? 'Active')) === 'active'));
$inactiveItems = count($rows) - $activeItems;
$ourEventStats = [
    ['label' => 'Total Event Items', 'num' => count($rows), 'ico' => '&#9673;', 'cls' => 'saffron'],
    ['label' => 'Active Items', 'num' => $activeItems, 'ico' => '&#10003;', 'cls' => 'green'],
    ['label' => 'Inactive Items', 'num' => $inactiveItems, 'ico' => '&#9788;', 'cls' => 'blue'],
    ['label' => 'Total Students', 'num' => $totalStudents, 'ico' => '&#9786;', 'cls' => 'saffron'],
];

render_header('Event - Items', 'our-events');
?>
<div class="page-head">
  <div><h1>Our Events</h1><div class="sub">Event items linked to parent Events (used in Student Registration)</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>Refresh</button>
    <button class="btn primary" <?= modal_open_attrs('ourevent-modal', [], ['reset' => 1, 'title' => 'Add Event Item', 'submit-label' => 'Save']) ?>>+ Add Event Item</button>
  </div>
</div>

<div class="stats">
<?php foreach ($ourEventStats as $st): ?>
  <div class="card tilt stat <?= h($st['cls']) ?>">
    <div class="icon"><?= $st['ico'] ?></div>
    <div><div class="num"><?= (int) $st['num'] ?></div><div class="lbl"><?= h($st['label']) ?></div></div>
  </div>
<?php endforeach; ?>
</div>

<div class="table-wrap">
<?php if (!$rows): ?><div class="empty"><span class="em-ico">*</span>No event items saved yet.</div><?php else: ?>
  <table>
    <thead><tr><th>Event</th><th>Event Item</th><th>Total Students</th><th>Created Date</th><th>Created By</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <?php $parentEvent = $parentEventById[(string) ($r['event_id'] ?? '')] ?? null; ?>
      <tr>
        <td><?= h($parentEvent ? ($parentEvent['event_name'] ?? '-') : '-') ?></td>
        <td><strong><?= h($r['event_name'] ?: '-') ?></strong></td>
        <td><strong><?= (int) (($regByItemId[(string) ($r['id'] ?? '')] ?? 0) + ($legacyRegByItemName[strtolower(trim((string) ($r['event_name'] ?? '')))] ?? 0)) ?></strong></td>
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
          <button class="btn sm ghost" <?= modal_open_attrs('ourevent-modal', [
              'id' => $r['id'], 'event_name' => $r['event_name'] ?? '', 'event_id' => (string) ($r['event_id'] ?? ''), 'status' => $r['status'] ?? 'Active',
          ], ['reset' => 1, 'mode' => 'edit', 'title' => 'Edit Event Item', 'submit-label' => 'Save']) ?>>Edit</button>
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

<div class="modal-backdrop" id="ourevent-modal" hidden>
  <div class="modal">
    <header><h3>Add Event Item</h3><button class="btn ghost sm" type="button" data-close-modal="ourevent-modal">X</button></header>
    <form method="post" action="<?= h(page_url('our-events')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="">
      <div class="body"><div class="form-grid">
        <label class="field full">Event
        </label>
        <label class="field full">Event item <input name="event_name" required value="" placeholder="e.g. Drawing"></label>
        <label class="field">Status
          <select name="status">
            <?php foreach (['Active','Inactive'] as $s): ?>
              <option value="<?= h($s) ?>" <?= $s === 'Active' ? 'selected' : '' ?>><?= h($s) ?></option>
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
