<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/partials/layout.php';
require_super();

$cfg = cfg();
$tables = ['super_admins', 'admins', 'users', 'employees', 'tasks', 'leaves', 'attendance', 'visits', 'events', 'our_events', 'schools', 'notifications', 'registrations'];
$counts = [];
foreach ($tables as $t) {
    try { $counts[$t] = (int) db()->query("SELECT COUNT(*) FROM `$t`")->fetchColumn(); }
    catch (Throwable $e) { $counts[$t] = 'ERR: ' . $e->getMessage(); }
}

render_header('Settings', 'settings.php');
?>
<div class="page-head">
  <div><h1>Settings</h1><div class="sub">Super Admin · Standalone UHSAF Portal database &amp; theme</div></div>
  <div class="actions"><button class="btn ghost" data-refresh>↻ Re-check</button></div>
</div>

<div class="grid-2">
  <section class="card">
    <h2><span class="accent"></span>Database Connection</h2>
    <div style="display:grid;gap:9px;font-size:13px">
      <div>Host: <strong><?= h($cfg['db']['host'] . ':' . $cfg['db']['port']) ?></strong></div>
      <div>Database: <strong><?= h($cfg['db']['name']) ?></strong> (MySQL / MariaDB)</div>
      <div>User: <strong><?= h($cfg['db']['user']) ?></strong></div>
      <div>Base URL: <strong><?= h($cfg['base_url'] ?: '/') ?></strong></div>
      <div>Notification poll: <strong><?= (int) ($cfg['notification_poll_ms'] ?? 20000) / 1000 ?>s</strong></div>
    </div>
  </section>
  <section class="card">
    <h2><span class="accent"></span>Theme (exact UHSAF app theme)</h2>
    <p style="color:var(--text-muted);font-size:13px;margin-bottom:14px">
      Saffron #E99A27 · Forest Green #176B45 · Navy #082E56 · Blue #007BFF.
      Matches <code>field_app/lib/theme/app_theme.dart</code> light &amp; dark palettes.
    </p>
    <div class="chips">
      <button class="btn sm primary" onclick="document.documentElement.setAttribute('data-theme','dark');localStorage.setItem('uhsaf-theme','dark')">Dark palette</button>
      <button class="btn sm ghost" onclick="document.documentElement.setAttribute('data-theme','light');localStorage.setItem('uhsaf-theme','light')">Light palette</button>
    </div>
  </section>
</div>

<section class="card" style="margin-top:16px">
  <h2><span class="accent"></span>Table Status</h2>
  <div class="table-wrap"><table>
    <thead><tr><th>Table</th><th>Status</th><th>Rows</th></tr></thead>
    <tbody>
    <?php foreach ($counts as $t => $c): ?>
      <tr>
        <td><code><?= h($t) ?></code></td>
        <td><?= is_int($c) ? badge('Connected') : badge('Error') ?></td>
        <td><?= is_int($c) ? $c : h($c) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php render_footer(); ?>
