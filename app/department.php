<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_admin();

$id = trim((string) get_param('id', ''));
$department = $id !== '' ? store()->get('departments', $id) : null;
if (!$department) {
    flash('error', 'Department not found.');
    redirect('departments');
}

$designations = array_values(array_filter(safe_list('designations'), fn($d) => (string) ($d['department_id'] ?? '') === (string) $department['id']));
usort($designations, fn($a, $b) => strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')));

$employees = safe_list('employees');
$deptName = strtolower(trim((string) ($department['name'] ?? '')));
$countFor = static function (string $designationName) use ($employees, $deptName): int {
    $des = strtolower(trim($designationName));
    $n = 0;
    foreach ($employees as $e) {
        $eDept = strtolower(trim((string) ($e['department_name'] ?? '')));
        $eDes = strtolower(trim((string) ($e['designation_name'] ?? '')));
        if ($eDept === $deptName && $des !== '' && $eDes === $des) $n++;
    }
    return $n;
};
$totalInDept = 0;
foreach ($employees as $e) {
    if (strtolower(trim((string) ($e['department_name'] ?? ''))) === $deptName) $totalInDept++;
}

render_header('Department', 'departments');
?>
<div class="page-head">
  <div>
    <h1><?= h($department['name'] ?? 'Department') ?></h1>
    <div class="sub">Designations and employee counts in this department</div>
  </div>
  <div class="actions">
    <a class="btn ghost" href="<?= h(page_url('departments')) ?>">← Back</a>
  </div>
</div>

<div class="stats">
  <div class="card tilt stat saffron">
    <div class="icon">◫</div>
    <div><div class="num"><?= count($designations) ?></div><div class="lbl">Designations</div></div>
  </div>
  <div class="card tilt stat green">
    <div class="icon">◎</div>
    <div><div class="num"><?= (int) $totalInDept ?></div><div class="lbl">Employees in Department</div></div>
  </div>
</div>

<div class="table-wrap">
<?php if (!$designations): ?>
  <div class="empty"><span class="em-ico">◫</span>No designations in this department yet.</div>
<?php else: ?>
  <table>
    <thead><tr><th>Designation</th><th>People in this Designation</th></tr></thead>
    <tbody>
    <?php foreach ($designations as $d): $name = (string) ($d['name'] ?? ''); ?>
      <tr>
        <td><strong><?= h($name) ?></strong></td>
        <td><?= $countFor($name) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
</div>

<?php render_footer(); ?>