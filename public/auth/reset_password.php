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
$showStoreSub = $store !== '' && strcasecmp($store, APP_NAME) !== 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Reset Password &mdash; <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="<?= assetUrl('assets/css/app.css') ?>">
<link rel="stylesheet" href="<?= assetUrl('assets/css/erp-theme.css') ?>">
<?= pwaHeadMeta($store) ?>
</head>
<body class="auth-split-body">
<div class="auth-split">
  <aside class="auth-brand-panel" aria-label="Password Reset Overview">
    <div class="auth-brand-inner">
      <div class="auth-prod-brand">
        <div class="auth-prod-mark" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
        </div>
        <div>
          <div class="auth-prod-name"><?= e(APP_NAME) ?></div>
          <div class="auth-prod-tag">Pharmacy Management System</div>
        </div>
      </div>

      <div class="auth-hero-copy">
        <h1 class="auth-hero-h1">Set a Strong New Password.</h1>
        <p class="auth-hero-desc">Choose a unique password with at least 6 characters to secure your BarakMediQ account.</p>
      </div>

      <div class="auth-brand-foot">
        <span><?= e(APP_NAME) ?> Enterprise ERP</span>
        <span>&bull;</span>
        <span><?= e($meta['title']) ?></span>
      </div>
    </div>
  </aside>

  <main class="auth-form-panel">
    <div class="auth-mobile-bar">
      <div class="auth-prod-mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
      </div>
      <div>
        <div class="auth-mobile-name"><?= e(APP_NAME) ?></div>
        <div class="auth-mobile-tag"><?= e($meta['title']) ?></div>
      </div>
    </div>

    <div class="auth-form-box">
      <div class="auth-store-ctx">
        <span class="auth-store-pill"><?= e($meta['title']) ?></span>
        <?php if ($showStoreSub): ?>
          <span class="auth-store-pill"><?= e($store) ?></span>
        <?php endif; ?>
      </div>

      <?php if (!$valid): ?>
        <h2 class="auth-welcome-h2">Link invalid or expired</h2>
        <p class="auth-welcome-sub">This password reset link is invalid, has already been used, or has expired.</p>
        <a href="index.php?p=forgot_password&amp;portal=<?= e($portal) ?>" class="auth-submit-btn" style="text-decoration:none">Request New Reset Link</a>
        <div class="auth-portal-sep"><span>Or</span></div>
        <a href="index.php?p=<?= e($meta['login']) ?>" class="auth-portal-btn" style="width:100%">Back to Sign In</a>
      <?php else: ?>
        <h2 class="auth-welcome-h2">Set new password</h2>
        <p class="auth-welcome-sub">Choose a strong password for <strong><?= e($reset['email']) ?></strong>.</p>

        <?php if ($error): ?>
          <div class="alert alert-danger" role="alert" aria-live="assertive"><span class="alert-body"><?= e($error) ?></span></div>
        <?php endif; ?>

        <form method="POST" novalidate>
          <?= csrfField() ?>
          <input type="hidden" name="token" value="<?= e($token) ?>">
          <div class="auth-field">
            <label class="auth-lbl" for="newPw">New Password</label>
            <input class="auth-inp" type="password" id="newPw" name="password" required aria-required="true" autofocus minlength="6" placeholder="Min 6 characters" autocomplete="new-password">
          </div>
          <div class="auth-field">
            <label class="auth-lbl" for="confPw">Confirm Password</label>
            <input class="auth-inp" type="password" id="confPw" name="confirm" required aria-required="true" minlength="6" placeholder="Re-enter password" autocomplete="new-password">
          </div>
          <button type="submit" class="auth-submit-btn">Update Password</button>
        </form>
      <?php endif; ?>

      <footer class="auth-split-footer">
        Powered by <strong><?= e(APP_NAME) ?></strong> &copy; <?= date('Y') ?>
      </footer>
    </div>
  </main>
</div>
</body>
</html>
