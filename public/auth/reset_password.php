<?php
/**
 * BarakMediQ - Reset Password
 * Developed by Rakibul Ariyan
 */
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT . '/config/app.php';
startSession();

$token = trim(get('token', post('token', '')));
$reset = null;
$valid = false;
$error = '';

if ($token !== '') {
    $reset = $db->findOne('password_resets', fn($r) =>
        ($r['token'] ?? '') === $token &&
        empty($r['used_at'])
    );
    if ($reset && strtotime((string)($reset['expires_at'] ?? '')) > time()) {
        $valid = true;
    }
}

$portalMap = [
    'admin'    => ['table' => 'users',          'login' => 'login',      'color' => '#0a2342', 'title' => 'Admin Portal'],
    'customer' => ['table' => 'customers',      'login' => 'cust_login', 'color' => '#581c87', 'title' => 'Patient Portal'],
    'supplier' => ['table' => 'supplier_users', 'login' => 'sup_login',  'color' => '#166534', 'title' => 'Supplier Portal'],
];
$portal = $reset['portal'] ?? 'admin';
$meta   = $portalMap[$portal] ?? $portalMap['admin'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid) {
    verifyCsrf();
    $pw   = post('password');
    $conf = post('confirm');

    if (strlen($pw) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($pw !== $conf) {
        $error = 'Passwords do not match.';
    } else {
        $hash = password_hash($pw, PASSWORD_BCRYPT);
        $uid  = (int)$reset['user_id'];
        $db->update($meta['table'], fn($u) => (int)$u['id'] === $uid, [
            'password'   => $hash,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $db->update('password_resets', fn($r) => (int)$r['id'] === (int)$reset['id'], [
            'used_at' => date('Y-m-d H:i:s'),
        ]);
        clearAttempts($portal);
        setFlash('success', 'Your password has been reset. Please sign in with your new password.');
        header('Location: index.php?p=' . $meta['login']);
        exit;
    }
}

$cfg   = getSettings();
$store = storeName();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Reset Password &mdash; <?= e($store) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<script>(function(){try{var p=localStorage.getItem("barakmediq_theme")||"system";var d=(p==="dark"||(p==="system"&&window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches))?"dark":"light";document.documentElement.setAttribute("data-theme",d);}catch(e){}})();</script>
<link rel="stylesheet" href="<?= assetUrl('assets/css/app.css') ?>">
<link rel="stylesheet" href="<?= assetUrl('assets/css/erp-theme.css') ?>">
</head>
<body>
<div class="auth-page">
<div class="auth-card" style="max-width:420px">
  <div class="auth-logo">
    <div class="auth-logo-icon" style="background:<?= e($meta['color']) ?>">
      <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
    </div>
    <div class="auth-logo-text">
      <h1><?= e($store) ?></h1>
      <p><?= e($meta['title']) ?></p>
    </div>
  </div>

  <?php if (!$valid): ?>
    <h2 class="auth-h2">Link Invalid or Expired</h2>
    <p class="auth-sub">This password reset link is invalid, has already been used, or has expired.</p>
    <a href="index.php?p=forgot_password&portal=<?= e($portal) ?>" class="btn btn-primary btn-block btn-lg" style="background:<?= e($meta['color']) ?>;border:none">Request New Reset Link</a>
    <a href="index.php?p=<?= e($meta['login']) ?>" class="btn btn-ghost btn-block" style="margin-top:10px">Back to Sign In</a>
  <?php else: ?>
    <h2 class="auth-h2">Set New Password</h2>
    <p class="auth-sub">Choose a strong password for <strong><?= e($reset['email']) ?></strong>.</p>

    <?php if ($error): ?>
    <div class="alert alert-danger"><span class="alert-body"><?= e($error) ?></span></div>
    <?php endif; ?>

    <form method="POST" novalidate>
      <?= csrfField() ?>
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <div class="form-group">
        <label class="form-label">New Password</label>
        <input class="form-control" type="password" name="password" required autofocus minlength="6" placeholder="Min 6 characters" autocomplete="new-password">
      </div>
      <div class="form-group" style="margin-bottom:18px">
        <label class="form-label">Confirm Password</label>
        <input class="form-control" type="password" name="confirm" required minlength="6" placeholder="Re-enter password" autocomplete="new-password">
      </div>
      <button type="submit" class="btn btn-block btn-lg" style="background:<?= e($meta['color']) ?>;color:#fff;border:none;border-radius:var(--r);padding:10px;font-size:.9rem;font-weight:600;cursor:pointer">Update Password</button>
    </form>
  <?php endif; ?>

  <div class="auth-footer">Developed with &#x1FAC0; by <strong>Rakibul Ariyan</strong></div>
</div>
</div>
<script src="<?= assetUrl('assets/js/app.js') ?>"></script>
</body>
</html>
