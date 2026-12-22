<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_login();

$mine = is_employee() && my_employee_record_id();
$scope = $mine ? ['_employeeRecordId' => my_employee_record_id()] : [];

$employees = is_admin() ? safe_list('employees') : [];
$tasks     = safe_list('tasks', $scope);
$leaves    = safe_list('leaves', $mine ? [] : $scope);
$visits    = safe_list('visits', $scope);
$attendance= safe_list('attendance', $scope);
$notifs    = safe_list('notifications', $scope);
$schools   = is_admin() ? safe_list('schools') : [];
$regs      = is_admin() ? safe_list('registrations') : [];

// Employee-scoped leaves/visits/attendance are filtered by matching employee code/record id.
if ($mine) {
    $empCode = strtolower(my_employee_code());
    $recId = (string) my_employee_record_id();
    $matchEmp = function ($row) use ($empCode, $recId) {
        $ids = [
            (string) ($row['employee_record_id'] ?? ''),
            (string) ($row['employee_id'] ?? ''),
            (string) ($row['marketing_employee']['id'] ?? ''),
            (string) ($row['marketing_employee']['employee_id'] ?? ''),
        ];
        return in_array($recId, $ids, true) || ($empCode !== '' && in_array($empCode, array_map('strtolower', $ids), true));
    };
    $leaves = array_values(array_filter($leaves, $matchEmp));
    $visits = array_values(array_filter($visits, $matchEmp));
    $attendance = array_values(array_filter($attendance, $matchEmp));
    $notifs = array_values(array_filter($notifs, $matchEmp));
}

$activeEmployees = count(array_filter($employees, fn($e) => strtolower((string) ($e['status'] ?? '')) === 'active'));
$openTasks = count(array_filter($tasks, fn($t) => !in_array(strtolower((string) ($t['status'] ?? '')), ['completed', 'done', 'cancelled'], true)));
$pendingLeaves = count(array_filter($leaves, fn($l) => strtolower((string) ($l['status'] ?? '')) === 'pending'));
$unreadNotifs = count(array_filter($notifs, fn($n) => empty($n['is_read'])));
$today = date('Y-m-d');
$todayAttendance = count(array_filter($attendance, fn($a) => substr((string) ($a['date'] ?? ''), 0, 10) === $today));

$stats = [
    ['label' => is_admin() ? 'Total Employees' : 'My Tasks', 'num' => is_admin() ? count($employees) : count($tasks), 'ico' => '♣', 'cls' => 'saffron'],
    ['label' => is_admin() ? 'Active Employees' : 'Open Tasks', 'num' => is_admin() ? $activeEmployees : $openTasks, 'ico' => '✓', 'cls' => 'green'],
    ['label' => is_admin() ? 'Open Tasks' : 'Pending Leaves', 'num' => is_admin() ? $openTasks : $pendingLeaves, 'ico' => '◷', 'cls' => ''],
    ['label' => is_admin() ? 'Pending Leaves' : 'Unread Alerts', 'num' => is_admin() ? $pendingLeaves : $unreadNotifs, 'ico' => '☘', 'cls' => 'saffron'],
];
if (is_admin()) {
    $stats[] = ['label' => 'School Visits', 'num' => count($visits), 'ico' => '◈', 'cls' => 'green'];
    $stats[] = ['label' => 'Schools', 'num' => count($schools), 'ico' => '⌂', 'cls' => ''];
}

render_header('Dashboard', 'dashboard.php');
?>
<div class="page-head">
  <div>
    <h1>Dashboard</h1>
    <div class="sub">Welcome, <?= h(my_name()) ?> · <?= h(role_label(role())) ?> · Live data from your portal database</div>
  </div>
  <div class="actions">
    <button class="btn ghost" data-refresh>↻ Refresh</button>
    <?php if (is_admin()): ?>
      <a class="btn primary" href="<?= h(page_url('tasks.php', ['new' => 1])) ?>">+ Assign Task</a>
      <a class="btn" href="<?= h(page_url('employees.php', ['new' => 1])) ?>">+ Employee</a>
    <?php else: ?>
      <a class="btn primary" href="<?= h(page_url('leaves.php', ['new' => 1])) ?>">+ Apply Leave</a>
      <a class="btn" href="<?= h(page_url('attendance.php', ['checkin' => 1])) ?>">◷ Check In</a>
    <?php endif; ?>
  </div>
</div>

<div class="stats">
<?php foreach ($stats as $s): ?>
  <div class="card tilt stat <?= h($s['cls']) ?>">
    <div class="icon"><?= $s['ico'] ?></div>
    <div><div class="num"><?= (int) $s['num'] ?></div><div class="lbl"><?= h($s['label']) ?></div></div>
  </div>
<?php endforeach; ?>
</div>

<div class="grid-2">
  <section class="card">
    <h2><span class="accent"></span>Recent Tasks</h2>
    <?php if (!$tasks): ?>
      <div class="empty"><span class="em-ico">✓</span>No tasks found.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table><thead><tr><th>Title</th><th>Employee</th><th>Priority</th><th>Due</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($tasks, 0, 7) as $t): ?>
          <tr>
            <td><strong><?= h($t['title'] ?: 'Untitled') ?></strong></td>
            <td><?= h($t['employee_name'] ?: $t['employee_id'] ?: '—') ?></td>
            <td><?= badge($t['priority'] ?? '') ?></td>
            <td><?= h(fmt_date($t['due_date'] ?? null)) ?></td>
            <td><?= badge($t['status'] ?? 'Pending') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody></table>
      </div>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2><span class="accent"></span>Recent Activity</h2>
    <?php
      $items = [];
      foreach (array_slice($notifs, 0, 5) as $n) {
          $items[] = ['title' => (string) ($n['title'] ?? 'Notification'), 'sub' => (string) ($n['body'] ?? ''), 'time' => fmt_date($n['created_at'] ?? null)];
      }
      foreach (array_slice($leaves, 0, 3) as $l) {
          $items[] = ['title' => 'Leave · ' . ($l['employee_name'] ?? 'Employee'), 'sub' => ($l['leave_type'] ?? '') . ' ' . fmt_date($l['from_date'] ?? null) . ' – ' . fmt_date($l['to_date'] ?? null), 'time' => (string) ($l['status'] ?? '')];
      }
    ?>
    <?php if (!$items): ?><div class="empty"><span class="em-ico">✉</span>No recent activity.</div><?php endif; ?>
    <div class="activity">
      <?php foreach ($items as $i): ?>
        <div class="item"><span class="dot"></span><div><strong><?= h($i['title']) ?></strong><span><?= h($i['sub']) ?> · <?= h($i['time']) ?></span></div></div>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<?php if (is_admin()): ?>
<div class="grid-2" style="margin-top:16px">
  <section class="card">
    <h2><span class="accent"></span>Pending Leave Requests</h2>
    <?php $pl = array_values(array_filter($leaves, fn($l) => strtolower((string) ($l['status'] ?? '')) === 'pending')); ?>
    <?php if (!$pl): ?><div class="empty"><span class="em-ico">☘</span>No pending leave requests.</div><?php else: ?>
      <div class="table-wrap"><table><thead><tr><th>Employee</th><th>Type</th><th>From</th><th>To</th><th></th></tr></thead><tbody>
      <?php foreach (array_slice($pl, 0, 6) as $l): ?>
        <tr><td><?= h($l['employee_name'] ?: $l['employee_id'] ?: '—') ?></td><td><?= h($l['leave_type'] ?? '—') ?></td>
        <td><?= h(fmt_date($l['from_date'] ?? null)) ?></td><td><?= h(fmt_date($l['to_date'] ?? null)) ?></td>
        <td><a class="btn sm blue" href="<?= h(page_url('leaves.php')) ?>">Review</a></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
  </section>
  <section class="card">
    <h2><span class="accent"></span>Quick Actions</h2>
    <div class="chips">
      <a class="btn sm ghost" href="<?= h(page_url('tasks.php', ['new' => 1])) ?>">+ Assign Task</a>
      <a class="btn sm ghost" href="<?= h(page_url('leaves.php')) ?>">☘ Review Leaves</a>
      <a class="btn sm ghost" href="<?= h(page_url('attendance.php')) ?>">◷ Attendance</a>
      <a class="btn sm ghost" href="<?= h(page_url('visits.php')) ?>">◈ School Visits</a>
      <a class="btn sm ghost" href="<?= h(page_url('schools.php')) ?>">⌂ Schools</a>
      <a class="btn sm ghost" href="<?= h(page_url('registrations.php')) ?>">✎ Registrations</a>
      <a class="btn sm ghost" href="<?= h(page_url('reports.php')) ?>">▤ Reports</a>
      <?php if (is_super()): ?><a class="btn sm primary" href="<?= h(page_url('users.php')) ?>">⚙ Users &amp; Roles</a><?php endif; ?>
    </div>
    <div style="margin-top:14px;color:var(--text-muted);font-size:12.5px">
      Checked-in today: <strong style="color:var(--strong)"><?= $todayAttendance ?></strong> ·
      Unread notifications: <strong style="color:var(--strong)"><?= $unreadNotifs ?></strong>
    </div>
  </section>
</div>
<?php endif; ?>

<?php if (is_super()): ?>
<div class="grid-2" style="margin-top:16px">
  <section class="card">
    <h2><span class="accent"></span>Separate Account Tables (Super Admin)</h2>
    <div class="table-wrap"><table>
      <thead><tr><th>Table</th><th>Role</th><th>Accounts</th></tr></thead>
      <tbody>
        <tr><td><code>super_admins</code></td><td><?= badge('Super Admin') ?></td><td><?= count(safe_list('super_admins')) ?></td></tr>
        <tr><td><code>admins</code></td><td><?= badge('Admin') ?></td><td><?= count(safe_list('admins')) ?></td></tr>
        <tr><td><code>users</code></td><td><?= badge('Employee') ?></td><td><?= count(safe_list('users')) ?></td></tr>
      </tbody>
    </table></div>
  </section>
  <section class="card">
    <h2><span class="accent"></span>Super Admin Controls</h2>
    <p style="color:var(--text-muted);font-size:13px">Only Super Admin can manage accounts in <code>super_admins</code>, <code>admins</code> and <code>users</code>, and view database Settings.</p>
    <div class="chips">
      <a class="btn sm primary" href="<?= h(page_url('users.php')) ?>">⚙ Users &amp; Roles</a>
      <a class="btn sm ghost" href="<?= h(page_url('settings.php')) ?>">▤ Settings</a>
      <a class="btn sm ghost" href="<?= h(page_url('reports.php')) ?>">▤ Reports</a>
    </div>
  </section>
</div>
<?php elseif (is_admin()): ?>
<div class="grid-2" style="margin-top:16px">
  <section class="card">
    <h2><span class="accent"></span>Admin Scope (admins table)</h2>
    <p style="color:var(--text-muted);font-size:13px">
      Signed in from the <code>admins</code> table. Manage Employees, Tasks, Leaves, Attendance,
      School Visits, Schools, Registrations, Notifications and Reports.
      Account management and Settings are restricted to Super Admin.
    </p>
  </section>
</div>
<?php endif; ?>
<?php render_footer(); ?>
