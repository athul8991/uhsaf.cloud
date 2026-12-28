<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

$portal = get_param('portal', 'admin');
if (!in_array($portal, ['admin', 'employee'], true)) $portal = 'admin';
if (current_user()) redirect('dashboard');

$error = '';
if (is_post()) {
    verify_csrf();
    $account = (string) post('account', '');
    $password = (string) post('password', '');
    $portal = (string) post('portal', 'admin');
    try {
        $auth = authenticate_portal($account, $password, $portal);
    } catch (Throwable $e) {
        error_log('UHSAF login error: ' . $e->getMessage());
        $auth = ['ok' => false, 'message' => 'Sign in is temporarily unavailable. Please try again later.', 'user' => null];
    }
    if ($auth['ok']) {
        flash('success', 'Welcome back, ' . $auth['user']['name'] . '!');
        redirect('dashboard');
    }
    $error = $auth['message'];
}
?>
<!doctype html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign in · UHSAF Portal</title>
  <link rel="stylesheet" href="<?= h(asset('css/portal.css')) ?>">
</head>
<body>
<div id="ambient" aria-hidden="true">
  <div class="orb one"></div><div class="orb two"></div>
  <canvas id="ambient-canvas"></canvas>
</div>
<div id="cursor-glow" aria-hidden="true"></div>

<div class="login-wrap">
  <div style="position:fixed;top:18px;right:18px;z-index:5">
    <button class="btn ghost sm" data-theme-toggle></button>
  </div>
  <div class="login-card">
    <div class="logo">U</div>
    <h1 class="grad-text">UHSAF Portal</h1>

    <?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>
    <?php $logoutMsg = flash('error'); if ($logoutMsg): ?><div class="alert error"><?= h($logoutMsg) ?></div><?php endif; ?>
    <?php $m = flash('success'); if ($m): ?><div class="alert success"><?= h($m) ?></div><?php endif; ?>

    <form method="post" action="<?= h(page_url('login', ['portal' => $portal])) ?>">
      <?= csrf_field() ?>
      <div class="portal-switch">
        <button type="button" data-portal="admin" class="<?= $portal === 'admin' ? 'active' : '' ?>">Admin</button>
        <button type="button" data-portal="employee" class="<?= $portal === 'employee' ? 'active' : '' ?>">Employee</button>
      </div>
      <input type="hidden" name="portal" id="portal-input" value="<?= h($portal) ?>">
      <div class="field">
        <label class="field" for="account">Email or Username</label>
        <input id="account" name="account" type="text" required autocomplete="username" placeholder="you@uhsaf.org" value="<?= h(post('account', '')) ?>">
      </div>
      <div class="field">
        <label class="field" for="password">Password</label>
        <input id="password" name="password" type="password" required autocomplete="current-password" placeholder="••••••••">
      </div>
      <button class="btn primary" style="width:100%;padding:11px" type="submit">Sign In →</button>
    </form>
  </div>
</div>
<script>
  document.querySelectorAll('[data-portal]').forEach(b => b.addEventListener('click', () => {
    document.querySelectorAll('[data-portal]').forEach(x => x.classList.remove('active'));
    b.classList.add('active');
    document.getElementById('portal-input').value = b.dataset.portal;
  }));
</script>
<script src="<?= h(asset('js/portal.js') . '?v=20261228-viewfix1') ?>"></script>
</body>
</html>
