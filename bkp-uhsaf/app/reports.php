<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_admin();

$employees = safe_list('employees');
$tasks = safe_list('tasks');
$leaves = safe_list('leaves');
$visits = safe_list('visits');
$attendance = safe_list('attendance');
$schools = safe_list('schools');
$regs = safe_list('registrations');

$taskByStatus = [];
foreach ($tasks as $t) { $k = $t['status'] ?: 'Pending'; $taskByStatus[$k] = ($taskByStatus[$k] ?? 0) + 1; }
$leaveByStatus = [];
foreach ($leaves as $l) { $k = $l['status'] ?: 'Pending'; $leaveByStatus[$k] = ($leaveByStatus[$k] ?? 0) + 1; }
$visitsByCity = [];
foreach ($visits as $v) { $k = $v['city'] ?: 'Unknown'; $visitsByCity[$k] = ($visitsByCity[$k] ?? 0) + 1; }
arsort($visitsByCity);
$attByStatus = [];
foreach ($attendance as $a) { $k = strtolower((string) ($a['status'] ?? '')) === 'checked_in' ? 'Checked In' : ($a['status'] ?: 'Completed'); $attByStatus[$k] = ($attByStatus[$k] ?? 0) + 1; }

function bar_chart(array $data, array $colors = []): string
{
    if (!$data) return '<div class="empty">No data</div>';
    $max = max(1, max($data));
    $out = '<div style="display:flex;flex-direction:column;gap:10px">';
    $i = 0;
    foreach ($data as $k => $v) {
        $pct = round($v / $max * 100);
        $color = $colors[$i++ % count($colors)] ?? 'var(--saffron)';
        $out .= '<div><div style="display:flex;justify-content:space-between;font-size:12.5px;margin-bottom:4px"><strong>' . h($k) . '</strong><span>' . (int) $v . '</span></div>'
              . '<div style="height:9px;border-radius:6px;background:var(--surface-alt);overflow:hidden"><div style="height:100%;width:' . $pct . '%;background:' . $color . ';border-radius:6px"></div></div></div>';
    }
    return $out . '</div>';
}

render_header('Reports', 'reports.php');
?>
<div class="page-head">
  <div><h1>Reports</h1><div class="sub">Live summary across all portal tables</div></div>
  <div class="actions"><button class="btn ghost" data-refresh>↻ Refresh</button></div>
</div>

<div class="stats">
  <div class="card tilt stat saffron"><div class="icon">♣</div><div><div class="num"><?= count($employees) ?></div><div class="lbl">Employees</div></div></div>
  <div class="card tilt stat green"><div class="icon">◈</div><div><div class="num"><?= count($visits) ?></div><div class="lbl">School Visits</div></div></div>
  <div class="card tilt stat"><div class="icon">✓</div><div><div class="num"><?= count($tasks) ?></div><div class="lbl">Tasks</div></div></div>
  <div class="card tilt stat saffron"><div class="icon">☘</div><div><div class="num"><?= count($leaves) ?></div><div class="lbl">Leave Requests</div></div></div>
  <div class="card tilt stat green"><div class="icon">◷</div><div><div class="num"><?= count($attendance) ?></div><div class="lbl">Attendance Logs</div></div></div>
  <div class="card tilt stat"><div class="icon">⌂</div><div><div class="num"><?= count($schools) ?></div><div class="lbl">Schools</div></div></div>
</div>

<div class="grid-2">
  <section class="card"><h2><span class="accent"></span>Tasks by Status</h2><?= bar_chart($taskByStatus, ['var(--saffron)', 'var(--forest)', 'var(--action)', 'var(--error)']) ?></section>
  <section class="card"><h2><span class="accent"></span>Leaves by Status</h2><?= bar_chart($leaveByStatus, ['var(--saffron)', 'var(--forest)', 'var(--error)']) ?></section>
  <section class="card"><h2><span class="accent"></span>Visits by City</h2><?= bar_chart(array_slice($visitsByCity, 0, 10, true), ['var(--action)', 'var(--saffron)', 'var(--forest)']) ?></section>
  <section class="card"><h2><span class="accent"></span>Attendance by Status</h2><?= bar_chart($attByStatus, ['var(--forest)', 'var(--saffron)']) ?></section>
</div>
<?php render_footer(); ?>
