<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_login();

$canManageTasks = is_admin(); // Admin and Super Admin.

/** Resolve an employee code to the numeric portal employees.id. */
function resolve_employee_record(array $employees, string $code): ?array
{
    // Prefer the employee code when a numeric code and a row ID overlap.
    foreach ($employees as $e) {
        if ((string) ($e['employee_id'] ?? '') === $code) return $e;
    }
    foreach ($employees as $e) {
        if ((string) ($e['id'] ?? '') === $code) return $e;
    }
    return null;
}

if (is_post()) {
    verify_csrf();
    if (!$canManageTasks) { http_response_code(403); exit('Only administrators can modify tasks.'); }
    $action = post('action', 'save');
    try {
        if (!is_string($action) || !in_array($action, ['save', 'status', 'delete'], true)) {
            throw new RuntimeException('Invalid task action.');
        }
        $id = post('id', '');
        if (!is_string($id) || ($id !== '' && (!ctype_digit($id) || ltrim($id, '0') === ''))) {
            throw new RuntimeException('Invalid task ID.');
        }
        if ($action !== 'save' && $id === '') throw new RuntimeException('Task ID is required.');
        if ($action === 'delete') {
            if (!noco()->get('tasks', $id)) throw new RuntimeException('Task not found.');
            noco()->destroy('tasks', $id);
            flash('success', 'Task deleted.');
            redirect('tasks');
        }
        if ($action === 'status') {
            $status = post('status', 'Completed');
            if (!is_string($status) || !in_array($status, ['Pending', 'In Progress', 'Completed', 'Cancelled'], true)) {
                throw new RuntimeException('Invalid task status.');
            }
            $task = noco()->get('tasks', $id);
            if (!$task) throw new RuntimeException('Task not found.');
            $patch = ['status' => $status];
            if (strtolower($status) === 'completed') $patch['completed_date'] = date('Y-m-d');
            noco()->update('tasks', $id, $patch);
            if ($task) {
                $title = (string) ($task['title'] ?? 'Task');
                notify_employee_row(
                    $task['employee_record_id'] ?? null,
                    strtolower($status) === 'completed' ? 'Task Completed' : 'Task Status Updated',
                    "Your task \"{$title}\" is now {$status}.",
                    $task['employee_id'] ?? null,
                    'tasks'
                );
            }
            flash('success', 'Task status updated.');
            redirect('tasks');
        }

        // Create or update task (exact admin portal form fields, no Status field)
        foreach (['title', 'employee_id', 'due_date', 'priority', 'description'] as $field) {
            if (!is_string(post($field, ''))) throw new RuntimeException('Invalid task form data.');
        }
        $title = trim((string) post('title', ''));
        $empCode = trim((string) post('employee_id', ''));
        $dueDate = trim((string) post('due_date', ''));
        $priority = trim((string) post('priority', 'Medium'));
        $description = trim((string) post('description', ''));
        if ($title === '' || $empCode === '') throw new RuntimeException('Task title and employee are required.');
        if (!in_array($priority, ['High', 'Medium', 'Low'], true)) $priority = 'Medium';

        // Fetch employees only for assignment/edit; do not hide a failed lookup.
        $employees = noco()->list('employees');
        $emp = resolve_employee_record($employees, $empCode);
        if (!$emp || empty($emp['id'])) throw new RuntimeException('Select a valid employee.');
        $empName = (string) ($emp['full_name'] ?? '');
        $recordId = $emp['id'];
        $empCode = (string) (($emp['employee_id'] ?? '') ?: $recordId);
        $assignedByName = my_name() ?: 'Admin';

        $data = [
            'title'            => $title,
            'due_date'         => $dueDate ?: null,
            'priority'         => $priority,
            'description'      => $description,
            'employee_id'      => $empCode,
            'employee_name'    => $empName,
            'assigned_by_name' => $assignedByName,
            'assigned_by'      => $assignedByName,
            'employee_record_id' => $recordId,
        ];
        $due = $dueDate ? " (Due: {$dueDate})" : '';
        if ($id !== '') {
            $previous = noco()->get('tasks', $id);
            if (!$previous) throw new RuntimeException('Task not found.');
            // Preserve the original assignment date instead of trusting the hidden form field.
            noco()->update('tasks', $id, $data);
            // Notify whenever a task is (re)assigned or its details change.
            $reassigned = $previous && (
                (string) ($previous['employee_id'] ?? '') !== $empCode
                || (string) ($previous['employee_record_id'] ?? '') !== (string) ($recordId ?? '')
            );
            $changed = $previous && (
                (string) ($previous['title'] ?? '') !== $title
                || (string) ($previous['due_date'] ?? '') !== $dueDate
                || (string) ($previous['priority'] ?? '') !== $priority
                || (string) ($previous['description'] ?? '') !== $description
            );
            if ($reassigned || $changed) {
                notify_employee_row(
                    $recordId,
                    $reassigned ? 'New Task Assigned' : 'Task Updated',
                    ($reassigned ? 'You have been assigned a task' : 'Your task was updated') . ": \"{$title}\"{$due}.",
                    $empCode,
                    'tasks'
                );
            }
            flash('success', 'Task updated.');
        } else {
            $data['status'] = 'Pending';
            $data['assigned_date'] = date('Y-m-d');
            $created = noco()->create('tasks', $data);

            // Notify the assigned employee immediately on assignment.
            $notified = notify_employee_row(
                $created['employee_record_id'] ?? $recordId,
                'New Task Assigned',
                "You have been assigned a new task: \"{$title}\"{$due}.",
                $empCode,
                'tasks'
            );
            flash('success', 'Task assigned' . ($notified ? ' and employee notified' : '') . '.');
            if (!$notified) flash('info', 'Task assigned, but the notification could not be sent.');
        }
        redirect('tasks');
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        redirect('tasks');
    }
}

$employees = $canManageTasks ? safe_list('employees') : [];
$tasks = $canManageTasks ? safe_list('tasks') : employee_owned_rows('tasks');
$allRows = $tasks;
$totalTasks = count($allRows);
$completedTasks = 0;
$pendingTasks = 0;
foreach ($allRows as $t) {
    $st = strtolower(trim((string) ($t['status'] ?? '')));
    if (in_array($st, ['completed', 'done'], true)) $completedTasks++;
    else $pendingTasks++; // pending/in progress/overdue/anything else
}
$taskStats = [
    ['label' => 'Total Tasks', 'num' => $totalTasks, 'ico' => '◈', 'cls' => 'saffron'],
    ['label' => 'Pending', 'num' => $pendingTasks, 'ico' => '◷', 'cls' => ''],
    ['label' => 'Completed', 'num' => $completedTasks, 'ico' => '✓', 'cls' => 'green'],
];
$q = strtolower(trim((string) get_param('q', '')));
$statusFilter = (string) get_param('status', '');
if ($q !== '') {
    $tasks = array_values(array_filter($tasks, function ($t) use ($q) {
        return str_contains(strtolower((string) ($t['title'] ?? '')), $q)
            || str_contains(strtolower((string) ($t['employee_name'] ?? '')), $q)
            || str_contains(strtolower((string) ($t['employee_id'] ?? '')), $q)
            || str_contains(strtolower((string) ($t['assigned_by_name'] ?? '')), $q)
            || str_contains(strtolower((string) ($t['status'] ?? '')), $q)
            || str_contains(strtolower((string) ($t['priority'] ?? '')), $q);
    }));
}
if ($statusFilter !== '') {
    $tasks = array_values(array_filter($tasks, fn($t) => strtolower((string) ($t['status'] ?? '')) === strtolower($statusFilter)));
}

render_header('Tasks', 'tasks');
?>
<div class="page-head">
  <div><h1>Tasks</h1><div class="sub">Assign, track and complete field tasks</div></div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button>
    <?php if ($canManageTasks): ?><button class="btn primary" <?= modal_open_attrs('task-modal', [], ['reset' => 1, 'title' => 'Assign New Task', 'submit-label' => 'Assign Task & Notify']) ?>>+ Assign Task</button><?php endif; ?>
  </div>
</div>

<div class="stats">
<?php foreach ($taskStats as $s): ?>
  <div class="card tilt stat <?= h($s['cls']) ?>">
    <div class="icon"><?= $s['ico'] ?></div>
    <div><div class="num"><?= (int) $s['num'] ?></div><div class="lbl"><?= h($s['label']) ?></div></div>
  </div>
<?php endforeach; ?>
</div>

<form class="search-bar" method="get" action="<?= h(page_url('tasks')) ?>">
  <input type="search" name="q" list="tasks-suggestions" autocomplete="off" placeholder="Search title, employee, assigner…" value="<?= h(get_param('q', '')) ?>">
  <?php suggestions_datalist($allRows, ['title', 'employee_name', 'employee_id', 'assigned_by_name', 'status', 'priority'], 'tasks-suggestions'); ?>
  <select name="status">
    <option value="">All statuses</option>
    <?php foreach (['Pending', 'In Progress', 'Completed', 'Cancelled'] as $s): ?>
      <option value="<?= $s ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= $s ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn blue sm" type="submit">Filter</button>
  <a class="btn ghost sm" href="<?= h(page_url('tasks')) ?>">Clear</a>
</form>

<div class="table-wrap">
<?php if (!$tasks): ?>
  <div class="empty"><span class="em-ico">✓</span>No tasks found.</div>
<?php else: ?>
  <table>
    <thead><tr><th>Task</th><th>Employee</th><th>Due</th><th>Assigned by</th><th>Priority</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($tasks as $t): ?>
      <tr>
        <td><strong><?= h(($t['title'] ?? '') ?: 'Untitled') ?></strong>
          <?php if (!empty($t['description'])): ?><div style="font-size:11.5px;color:var(--text-muted);max-width:320px"><?= h(u_strimwidth((string) $t['description'], 0, 110, '…')) ?></div><?php endif; ?>
        </td>
        <td><?= h(($t['employee_name'] ?? '') ?: ($t['employee_id'] ?? '') ?: '—') ?></td>
        <td><?= h(fmt_date($t['due_date'] ?? null)) ?></td>
        <td><?= h(($t['assigned_by_name'] ?? '') ?: ($t['assigned_by'] ?? '') ?: 'Admin') ?></td>
        <td><?= badge($t['priority'] ?? '') ?></td>
        <td><?= badge($t['status'] ?? 'Pending') ?></td>
        <td class="row-actions">
          <?php if ($canManageTasks): ?><button class="btn sm ghost" <?= modal_open_attrs('task-modal', [
              'id' => $t['id'], 'title' => $t['title'] ?? '', 'employee_id' => $t['employee_id'] ?? '',
              'due_date' => substr((string) ($t['due_date'] ?? ''), 0, 10),
              'priority' => $t['priority'] ?? 'Medium', 'description' => $t['description'] ?? '',
              'assigned_date' => $t['assigned_date'] ?? '',
          ], ['reset' => 1, 'mode' => 'edit', 'title' => 'Edit Task', 'submit-label' => 'Save Changes']) ?>>Edit</button><?php endif; ?>
          <?php if ($canManageTasks && strtolower((string) ($t['status'] ?? '')) !== 'completed'): ?>
            <form method="post" action="<?= h(page_url('tasks')) ?>" onsubmit="return confirm('Mark this task completed?')">
              <?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= h($t['id']) ?>"><input type="hidden" name="status" value="Completed">
              <button class="btn sm" type="submit">Complete</button>
            </form>
          <?php endif; ?>
          <?php if ($canManageTasks): ?>
            <form method="post" action="<?= h(page_url('tasks')) ?>" onsubmit="return confirm('Delete this task?')">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= h($t['id']) ?>">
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

<!-- Task form dialog: Task title, Employee dropdown, Due date, Assigned by (disabled), Priority, Description. No Status field. -->
<?php if ($canManageTasks): ?>
<div class="modal-backdrop" id="task-modal" hidden>
  <div class="modal">
    <header>
      <h3>Assign New Task</h3>
      <button class="btn ghost sm" type="button" data-close-modal="task-modal">✕</button>
    </header>
    <form method="post" action="<?= h(page_url('tasks')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="">
      <input type="hidden" name="assigned_date" value="">
      <div class="body">
        <div class="form-grid">
          <label class="field full">Task title
            <input name="title" required maxlength="255" placeholder="e.g. Verify school visit reports" value="">
          </label>
          <label class="field">Employee
            <select name="employee_id" required>
              <option value="">Select employee</option>
              <?php foreach ($employees as $e): ?>
                <option value="<?= h(($e['employee_id'] ?? '') ?: $e['id']) ?>">
                  <?= h(($e['full_name'] ?? 'Unnamed') . ' (' . (($e['employee_id'] ?? '') ?: $e['id']) . ')') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field">Due date
            <input name="due_date" type="date" value="">
          </label>
          <label class="field">Assigned by
            <input value="<?= h(my_name() ?: 'Admin') ?>" disabled>
            <input type="hidden" name="assigned_by_name" value="<?= h(my_name() ?: 'Admin') ?>">
          </label>
          <label class="field">Priority
            <select name="priority">
              <?php foreach (['High', 'Medium', 'Low'] as $p): ?>
                <option value="<?= $p ?>" <?= $p === 'Medium' ? 'selected' : '' ?>><?= $p ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field full">Description
            <textarea name="description" placeholder="Task details…"></textarea>
          </label>
        </div>
      </div>
      <footer>
        <button class="btn ghost" type="button" data-close-modal="task-modal">Cancel</button>
        <button class="btn primary" type="submit">Assign Task &amp; Notify</button>
      </footer>
    </form>
  </div>
</div>
<?php endif; ?>
<?php render_footer(); ?>
