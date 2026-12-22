<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_login();

$employees = is_admin() ? safe_list('employees') : [];
$error = '';

if (is_post()) {
    verify_csrf();
    $action = (string) post('action', 'read');
    try {
        if ($action === 'read') {
            noco()->update('notifications', post('id'), ['is_read' => true, 'status' => 'Read']);
            flash('success', 'Marked as read.');
        } elseif ($action === 'send' && is_admin()) {
            $rec = trim((string) post('employee_id', ''));
            if ($rec === '') throw new RuntimeException('Select an employee.');
            noco()->create('notifications', [
                'title'              => trim((string) post('title', 'Notification')),
                'body'               => trim((string) post('body', '')),
                'employee_record_id' => $rec,
                'is_read'            => false,
                'created_at'         => gmdate('c'),
            ]);
            flash('success', 'Notification sent to employee.');
        }
        redirect('app/notifications.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$rows = safe_list('notifications');
if (is_employee()) {
    $rec = (string) my_employee_record_id();
    $rows = array_values(array_filter($rows, fn($n) => $rec !== '' && (string) ($n['employee_record_id'] ?? '') === $rec));
}
$unread = count(array_filter($rows, fn($n) => empty($n['is_read'])));

render_header('Notifications', 'notifications.php');
?>
<div class="page-head">
  <div><h1>Notifications</h1><div class="sub"><?= $unread ?> unread · Shared with the UHSAF mobile app</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button>
    <?php if (is_admin()): ?><button class="btn primary" type="button" onclick="openModal('notif-modal')">+ Send Notification</button><?php endif; ?>
  </div>
</div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>

<div class="card">
<?php if (!$rows): ?><div class="empty"><span class="em-ico">✉</span>No notifications yet.</div><?php else: ?>
  <div class="activity">
  <?php foreach ($rows as $n): ?>
    <div class="item" style="justify-content:space-between;align-items:center">
      <div style="display:flex;gap:11px;align-items:flex-start">
        <span class="dot" style="background:<?= empty($n['is_read']) ? 'var(--saffron)' : 'var(--border)' ?>"></span>
        <div>
          <strong><?= h($n['title'] ?: 'Notification') ?> <?= empty($n['is_read']) ? badge('Unread') : '' ?></strong>
          <span><?= h($n['body'] ?: '') ?></span><br>
          <span style="font-size:11px"><?= h(fmt_date($n['created_at'] ?? null, 'd M Y H:i')) ?></span>
        </div>
      </div>
      <?php if (empty($n['is_read'])): ?>
        <form method="post" action="<?= h(page_url('notifications.php')) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="read"><input type="hidden" name="id" value="<?= h($n['id']) ?>">
          <button class="btn sm ghost" type="submit">Mark read</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
</div>

<?php if (is_admin()): ?>
<div class="modal-backdrop" id="notif-modal" <?= is_post() ? '' : 'hidden' ?>>
  <div class="modal">
    <header><h3>Send Notification</h3><button class="btn ghost sm" type="button" data-close-modal="notif-modal">✕</button></header>
    <form method="post" action="<?= h(page_url('notifications.php')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="send">
      <div class="body">
        <div class="form-grid">
          <label class="field full">Employee
            <select name="employee_id" required>
              <option value="">Select employee</option>
              <?php foreach ($employees as $e): ?>
                <option value="<?= h($e['id']) ?>"><?= h(($e['full_name'] ?? 'Unnamed') . ' (' . ($e['employee_id'] ?? $e['id']) . ')') ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field full">Title <input name="title" required value="UHSAF Notice"></label>
          <label class="field full">Message <textarea name="body" required></textarea></label>
        </div>
      </div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="notif-modal">Cancel</button>
        <button class="btn primary" type="submit">Send</button>
      </footer>
    </form>
  </div>
</div>
<?php endif; ?>
<?php render_footer(); ?>
