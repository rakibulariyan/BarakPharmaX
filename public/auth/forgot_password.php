<?php
/**
 * BarakMediQ - Forgot Password (Admin, Patient, Supplier)
 * Developed by Rakibul Ariyan
 */
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT . '/config/app.php';
startSession();

$portal = get('portal', post('portal', 'admin'));
if (!in_array($portal, ['admin', 'customer', 'supplier'], true)) {
    $portal = 'admin';
}

$portalMeta = [
    'admin'    => ['title' => 'Admin Portal',    'login' => 'login',      'color' => '#0a2342', 'label' => 'Username or Email'],
    'customer' => ['title' => 'Patient Portal',  'login' => 'cust_login', 'color' => '#581c87', 'label' => 'Email Address'],
    'supplier' => ['title' => 'Supplier Portal', 'login' => 'sup_login',  'color' => '#166534', 'label' => 'Username or Email'],
];
$meta = $portalMeta[$portal];

$msg = '';
$msgType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $ctx = 'forgot_' . $portal;
    $identifier = trim(post('identifier'));

    if (isLockedOut($ctx)) {
        $msg = 'Too many reset requests. Please wait ' . LOCKOUT_MIN . ' minutes.';
        $msgType = 'danger';
    } elseif ($identifier === '') {
        $msg = 'Please enter your ' . strtolower($meta['label']) . '.';
        $msgType = 'danger';
    } else {
        recordAttempt($ctx);
        $user = null;
        if ($portal === 'admin') {
            $user = $db->findOne('users', fn($u) =>
                in_array($u['role'] ?? '', ['admin', 'staff'], true) &&
                (strtolower($u['email'] ?? '') === strtolower($identifier) || strtolower($u['username'] ?? '') === strtolower($identifier)) &&
                ($u['active'] ?? true)
            );
        } elseif ($portal === 'customer') {
            $user = $db->findOne('customers', fn($c) =>
                strtolower($c['email'] ?? '') === strtolower($identifier) &&
                ($c['active'] ?? true) &&
                !empty($c['password'])
            );
        } elseif ($portal === 'supplier') {
            $user = $db->findOne('supplier_users', fn($u) =>
                (strtolower($u['email'] ?? '') === strtolower($identifier) || strtolower($u['username'] ?? '') === strtolower($identifier)) &&
                ($u['active'] ?? true)
            );
        }

        if ($user && !empty($user['email']) && filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
            $token = secureToken();
            $now   = date('Y-m-d H:i:s');
            $exp   = date('Y-m-d H:i:s', time() + 3600); // 1 hour expiry

            $db->insert('password_resets', [
                'portal'     => $portal,
                'user_id'    => (int)$user['id'],
                'email'      => $user['email'],
                'token'      => $token,
                'expires_at' => $exp,
                'used_at'    => null,
                'created_at' => $now,
            ]);

            $store    = storeName();
            $resetUrl = siteUrl('reset_password', ['token' => $token]);
            $name     = e($user['name'] ?? ($user['username'] ?? 'User'));
            $body     = mailWrap(
                'Reset Your Password',
                "<p>Dear {$name},</p>"
                . "<p>We received a request to reset your password for the <strong>{$store}</strong> ({$meta['title']}).</p>"
                . "<p>Click the button below to choose a new password (valid for 1 hour):</p>"
                . "<a href='{$resetUrl}' class='btn'>Reset Password</a>"
                . "<p>Or copy and paste this link into your browser:<br><code>{$resetUrl}</code></p>"
                . "<p>If you did not request a password reset, you can safely ignore this email.</p>"
            );
            sendMail($user['email'], "Password Reset — {$store}", $body);
        }

        // Always show a generic message to prevent account enumeration
        $msg = 'If a matching account with a valid email exists, a password reset link has been sent. Please check your inbox.';
        $msgType = 'success';
    }
}

$cfg   = getSettings();
$store = storeName();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Forgot Password &mdash; <?= e($store) ?></title>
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
      <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
    </div>
    <div class="auth-logo-text">
      <h1><?= e($store) ?></h1>
      <p><?= e($meta['title']) ?></p>
    </div>
  </div>
  <h2 class="auth-h2">Forgot Password</h2>
  <p class="auth-sub">Enter your <?= e(strtolower($meta['label'])) ?> and we'll send you a reset link.</p>

  <?php if ($msg): ?>
  <div class="alert alert-<?= e($msgType) ?>"><span class="alert-body"><?= e($msg) ?></span></div>
  <?php endif; ?>

  <?php if ($msgType !== 'success'): ?>
  <form method="POST" novalidate>
    <?= csrfField() ?>
    <input type="hidden" name="portal" value="<?= e($portal) ?>">
    <div class="form-group" style="margin-bottom:18px">
      <label class="form-label"><?= e($meta['label']) ?></label>
      <input class="form-control" type="<?= $portal === 'customer' ? 'email' : 'text' ?>" name="identifier" value="<?= e(post('identifier')) ?>" required autofocus placeholder="<?= $portal === 'customer' ? 'your@email.com' : 'Username or email' ?>">
    </div>
    <button type="submit" class="btn btn-block btn-lg" style="background:<?= e($meta['color']) ?>;color:#fff;border:none;border-radius:var(--r);padding:10px;font-size:.9rem;font-weight:600;cursor:pointer">Send Reset Link</button>
  </form>
  <?php endif; ?>

  <div class="auth-divider" style="margin-top:16px">remembered your password?</div>
  <a href="index.php?p=<?= e($meta['login']) ?>" class="btn btn-ghost btn-block">Back to Sign In</a>
  <div class="auth-footer">Developed with &#x1FAC0; by <strong>Rakibul Ariyan</strong></div>
</div>
</div>
<script src="<?= assetUrl('assets/js/app.js') ?>"></script>
</body>
</html>
