<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_admin();

if (is_post()) {
    verify_csrf();
    $action = (string) post('action', '');
    try {
        if ($action === 'save_department') {
            $name = trim((string) post('name', ''));
            if ($name === '') throw new RuntimeException('Department name is required.');
            $id = trim((string) post('id', ''));
            $data = ['name' => $name];
            if ($id !== '') {
                store()->update('departments', $id, $data);
                flash('success', 'Department updated.');
            } else {
                $data['created_by'] = my_name() ?: 'Admin';
                store()->create('departments', $data);
                flash('success', 'Department added.');
            }
            redirect('departments');
        }

        if ($action === 'delete_department') {
            $id = trim((string) post('id', ''));
            if ($id === '') throw new RuntimeException('Department ID is required.');
            foreach (store()->list('designations') as $d) {
                if ((string) ($d['department_id'] ?? '') === $id) {
                    store()->destroy('designations', $d['id']);
                }
            }
            store()->destroy('departments', $id);
            flash('success', 'Department deleted.');
            redirect('departments');
        }

        if ($action === 'save_designation') {
            $departmentId = trim((string) post('department_id', ''));
            $name = trim((string) post('name', ''));
            if ($departmentId === '') throw new RuntimeException('Department is required.');
            if ($name === '') throw new RuntimeException('Designation name is required.');
            $dept = store()->get('departments', $departmentId);
            if (!$dept) throw new RuntimeException('Department not found.');
            store()->create('designations', ['department_id' => $departmentId, 'name' => $name]);
            flash('success', 'Designation added.');
            redirect('departments');
        }

        if ($action === 'delete_designation') {
            $id = trim((string) post('id', ''));
            if ($id !== '') store()->destroy('designations', $id);
            flash('success', 'Designation deleted.');
            redirect('departments');
        }

        throw new RuntimeException('Invalid action.');
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        redirect('departments');
    }
}

$departments = safe_list('departments');
$designations = safe_list('designations');
$byDept = [];
foreach ($designations as $d) {
    $deptId = (string) ($d['department_id'] ?? '');
    if ($deptId === '') continue;
    $byDept[$deptId][] = $d;
}
$allRows = $departments;
$q = strtolower(trim((string) get_param('q', '')));
if ($q !== '') {
    $departments = array_values(array_filter($departments, function ($d) use ($q) {
        return str_contains(strtolower((string) ($d['name'] ?? '')), $q)
            || str_contains(strtolower((string) ($d['created_by'] ?? '')), $q);
    }));
}

render_header('Departments', 'departments');
?>
<div class="page-head">
  <div><h1>Departments</h1><div class="sub">Manage departments and designations</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button>
    <button class="btn primary" <?= modal_open_attrs('department-modal', [], ['reset' => 1, 'title' => 'Add Department', 'submit-label' => 'Save Department']) ?>>+ Add Department</button>
  </div>
</div>

<form class="search-bar" method="get" action="<?= h(page_url('departments')) ?>">
  <input type="search" name="q" list="departments-suggestions" autocomplete="off" placeholder="Search department..." value="<?= h(get_param('q', '')) ?>">
  <?php suggestions_datalist($allRows, ['name', 'created_by'], 'departments-suggestions'); ?>
  <button class="btn blue sm" type="submit">Search</button>
  <a class="btn ghost sm" href="<?= h(page_url('departments')) ?>">Clear</a>
</form>

<div class="table-wrap">
<?php if (!$departments): ?>
  <div class="empty"><span class="em-ico">◫</span>No departments yet.</div>
<?php else: ?>
  <table>
    <thead><tr><th>Department Name</th><th>Designations</th><th>Created By</th><th>Created Date</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($departments as $d): $deptId = (string) ($d['id'] ?? ''); $items = $byDept[$deptId] ?? []; ?>
      <tr>
        <td><a href="<?= h(page_url('department', ['id' => $deptId])) ?>" style="color:inherit;text-decoration:none"><strong><?= h($d['name'] ?? '') ?></strong></a></td>
        <td style="min-width:220px">
          <?php if (!$items): ?>
            <span style="color:var(--text-muted)">No designations</span>
          <?php else: ?>
            <div style="display:flex;flex-wrap:wrap;gap:6px">
              <?php foreach ($items as $des): ?>
                <span class="badge" style="display:inline-flex;align-items:center;gap:6px">
                  <?= h($des['name'] ?? '') ?>
                  <form method="post" action="<?= h(page_url('departments')) ?>" style="display:inline" onsubmit="return confirm('Delete this designation?')">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete_designation"><input type="hidden" name="id" value="<?= h($des['id'] ?? '') ?>">
                    <button type="submit" style="border:0;background:none;color:inherit;cursor:pointer;padding:0;line-height:1" title="Delete designation">×</button>
                  </form>
                </span>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </td>
        <td><?= h($d['created_by'] ?? '-') ?></td>
        <td><?= h(fmt_date($d['created_at'] ?? null)) ?></td>
        <td class="row-actions">
          <button class="btn sm ghost" <?= modal_open_attrs('designation-modal', ['department_id' => $deptId, '_dept_label' => $d['name'] ?? ''], ['reset' => 1, 'title' => 'Add Designation', 'submit-label' => 'Add Designation']) ?>>+ Designation</button>
          <button class="btn sm ghost" <?= modal_open_attrs('department-modal', ['id' => $deptId, 'name' => $d['name'] ?? ''], ['reset' => 1, 'mode' => 'edit', 'title' => 'Edit Department', 'submit-label' => 'Save Changes']) ?>>Edit</button>
          <form method="post" action="<?= h(page_url('departments')) ?>" onsubmit="return confirm('Delete this department and its designations?')">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete_department"><input type="hidden" name="id" value="<?= h($deptId) ?>">
            <button class="btn sm danger" type="submit">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<div class="modal-backdrop" id="department-modal" hidden>
  <div class="modal">
    <header><h3>Add Department</h3><button class="btn ghost sm" type="button" data-close-modal="department-modal">✕</button></header>
    <form method="post" action="<?= h(page_url('departments')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_department">
      <input type="hidden" name="id" value="">
      <div class="body"><div class="form-grid">
        <label class="field full">Department name <input name="name" required maxlength="160" placeholder="e.g. Sales"></label>
      </div></div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="department-modal">Cancel</button>
        <button class="btn primary" type="submit">Save Department</button>
      </footer>
    </form>
  </div>
</div>

<div class="modal-backdrop" id="designation-modal" hidden>
  <div class="modal">
    <header><h3>Add Designation</h3><button class="btn ghost sm" type="button" data-close-modal="designation-modal">✕</button></header>
    <form method="post" action="<?= h(page_url('departments')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_designation">
      <input type="hidden" name="department_id" value="">
      <div class="body"><div class="form-grid">
        <div class="field full" style="color:var(--text-muted);font-size:13px">Department: <strong id="_dept_label" style="color:var(--strong)"></strong></div>
        <label class="field full">Designation name <input name="name" required maxlength="160" placeholder="e.g. Field Officer"></label>
      </div></div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="designation-modal">Cancel</button>
        <button class="btn primary" type="submit">Add Designation</button>
      </footer>
    </form>
  </div>
</div>

<?php render_footer(); ?>