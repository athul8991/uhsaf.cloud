<?php
/** Shared portal layout (AppTheme saffron app bar + dark/light palette). */

function render_header(string $title, string $active = '', array $extra = []): void
{
    $u = current_user();
    $cfg = cfg();
    // Pages may pass 'dashboard' or legacy 'dashboard.php'; normalize for active matching.
    $active = preg_replace('/\.php$/i', '', $active) ?? $active;

    // Each menu entry: route, icon, label, minimum role.
    $nav = [
        'OVERVIEW' => [
            ['dashboard', '&#9632;', 'Dashboard', 'all'],
            ['notifications', '&#9993;', 'Notifications', 'all'],
        ],
        'EMPLOYEE MANAGEMENT' => [
            ['departments', '&#9638;', 'Departments', 'admin'],
            ['employees', '&#9823;', 'Employees', 'admin'],
            ['attendance', '&#9673;', 'Attendance', 'all'],
            ['leaves', '&#9788;', 'Leaves', 'all'],
            ['tasks', '&#10003;', 'Tasks', 'all'],
            ['grievances', '&#9878;', 'Grievances', 'all'],
        ],
        'SCHOOL MANAGEMENT' => [
            ['schools', '&#8962;', 'Schools', 'admin'],
            ['registrations', '&#9998;', 'Registrations', 'admin'],
            ['visits', '&#9672;', 'School Visits', 'all'],
        ],
        'EVENT MANAGEMENT' => [
            ['events', '&#9733;', 'Events', 'admin'],
            ['our-events', '&#10022;', 'Event Items', 'admin'],
        ],
        'ADMINISTRATION' => [
            ['reports', '&#9636;', 'Reports', 'admin'],
            ['users', '&#9881;', 'Admins', 'super'],
            ['settings', '&#9881;', 'Settings', 'super'],
        ],
        'ACCOUNT' => [
            ['profile', '&#9679;', 'Profile', 'all'],
        ],
    ];

    // Preserve the existing role checks and omit empty sections.
    $canAdmin = is_admin();
    $canSuper = is_super();

    $unread = 0;
    try {
        $ns = $canAdmin ? safe_list('notifications') : employee_owned_rows('notifications');
        foreach ($ns as $n) if (empty($n['is_read'])) $unread++;
    } catch (Throwable) {}
?>
<!doctype html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($title) ?> · UHSAF Portal</title>
  <link rel="stylesheet" href="<?= h(asset('css/portal.css')) ?>">
  <link rel="icon" type="image/x-icon" href="/favicon.ico">
</head>
<body>
<div id="ambient" aria-hidden="true">
  <div class="orb one"></div><div class="orb two"></div>
  <canvas id="ambient-canvas"></canvas>
</div>
<div id="cursor-glow" aria-hidden="true"></div>

<header class="topbar">
  <button class="icon-btn" data-sidebar-toggle title="Toggle menu">☰</button>
  <a class="brand" href="<?= h(page_url('dashboard')) ?>">
    <span class="brand-mark">U</span>
    <span>UHSAF <span style="font-weight:500;opacity:.9">Portal</span></span>
  </a>
  <span class="spacer"></span>
  <button class="icon-btn" data-theme-toggle></button>
  <a class="icon-btn" href="<?= h(page_url('notifications')) ?>" title="Notifications">
    ✉ <span class="badge-count" id="notif-count" <?= $unread ? '' : 'hidden' ?>><?= (int) $unread ?></span>
  </a>
  <a class="user-chip" href="<?= h(page_url('profile')) ?>">
    <span class="avatar" style="background:rgba(255,255,255,.25);color:#fff"><?= h(strtoupper(u_substr(my_name(), 0, 1) ?: 'U')) ?></span>
    <span class="user-name"><?= h(my_name()) ?></span>
    <span style="opacity:.8;font-size:11px"><?= h(role_label(role())) ?></span>
  </a>
  <a class="icon-btn" href="<?= h(page_url('logout')) ?>" title="Sign out">↪</a>
</header>

<div class="shell">
  <aside class="sidebar" id="sidebar">
<?php foreach ($nav as $section => $items):
    $visibleItems = array_filter($items, static function (array $item) use ($canAdmin, $canSuper): bool {
        if ($item[3] === 'admin') return $canAdmin;
        if ($item[3] === 'super') return $canSuper;
        return $item[3] === 'all';
    });
    if (!$visibleItems) continue;
?>
    <div class="section-label"><?= h($section) ?></div>
<?php foreach ($visibleItems as [$file, $ico, $label, $minRole]): ?>
    <a class="<?= $active === $file ? 'active' : '' ?>" href="<?= h(page_url($file)) ?>"<?= $active === $file ? ' aria-current="page"' : '' ?>>
      <span class="ico" aria-hidden="true"><?= $ico ?></span><span><?= h($label) ?></span>
    </a>
<?php endforeach; ?>
<?php endforeach; ?>
    <div class="role-tag">
      Signed in as
      <strong><?= h(my_name()) ?></strong>
      <?= h(role_label(role())) ?><?= my_employee_code() ? ' · ' . h(my_employee_code()) : '' ?>
    </div>
  </aside>
  <main class="main">
<?php foreach (['error', 'success', 'info'] as $k):
    $msg = flash($k);
    if ($msg): ?>
    <div class="alert <?= $k ?>"><?= h($msg) ?></div>
<?php endif; endforeach;
if (!empty($GLOBALS['page_error'])): ?>
    <div class="alert error">Database: <?= h($GLOBALS['page_error']) ?></div>
<?php endif;
if (!empty($extra['alert'])): ?>
    <div class="alert info"><?= h($extra['alert']) ?></div>
<?php endif; ?>
<?php
}

function render_footer(): void
{
    $cfg = cfg();
?>
  </main>
</div>
<script>
  window.UHSAF_NOTIF_URL = <?= json_encode(page_url('api/notifications-count')) ?>;
  window.UHSAF_NOTIF_PAGE = <?= json_encode(page_url('notifications')) ?>;
  window.UHSAF_POLL_MS = <?= (int) max(10000, (int) ($cfg['notification_poll_ms'] ?? 15000)) ?>;
</script>
<script src="<?= h(asset('js/portal.js') . '?v=20261228-viewfix1') ?>"></script>
</body>
</html>
<?php
}
