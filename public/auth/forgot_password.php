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
$showStoreSub = $store !== '' && strcasecmp($store, APP_NAME) !== 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Forgot Password &mdash; <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="<?= assetUrl('assets/css/app.css') ?>">
<link rel="stylesheet" href="<?= assetUrl('assets/css/erp-theme.css') ?>">
<?= pwaHeadMeta($store) ?>
</head>
<body class="auth-split-body">
<div class="auth-split">
  <aside class="auth-brand-panel" aria-label="Account Recovery Overview">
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
        <h1 class="auth-hero-h1">Account Recovery &amp; Security.</h1>
        <p class="auth-hero-desc">Request a secure, time-limited password reset link for your BarakMediQ pharmacy account.</p>

        <ul class="auth-feature-list">
          <li>
            <span class="auth-feat-ico" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            </span>
            <div>
              <strong>Single-Use Reset Tokens</strong>
              <span>Links expire automatically after 1 hour</span>
            </div>
          </li>
          <li>
            <span class="auth-feat-ico" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            </span>
            <div>
              <strong>Rate-Limited Protection</strong>
              <span>Brute-force and enumeration safeguards enabled</span>
            </div>
          </li>
          <li>
            <span class="auth-feat-ico" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
            </span>
            <div>
              <strong>Multi-Portal Support</strong>
              <span>Admin, Staff, Supplier &amp; Patient portals</span>
            </div>
          </li>
        </ul>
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

      <h2 class="auth-welcome-h2">Forgot password</h2>
      <p class="auth-welcome-sub">Enter your <?= e(strtolower($meta['label'])) ?> and we'll send you a reset link.</p>

      <?php if ($msg): ?>
        <div class="alert alert-<?= e($msgType) ?>" role="<?= $msgType === 'danger' ? 'alert' : 'status' ?>" aria-live="polite"><span class="alert-body"><?= e($msg) ?></span></div>
      <?php endif; ?>

      <?php if ($msgType !== 'success'): ?>
      <form method="POST" id="forgotForm" novalidate>
        <?= csrfField() ?>
        <input type="hidden" name="portal" value="<?= e($portal) ?>">
        <div class="auth-field">
          <label class="auth-lbl" for="identifierInput"><?= e($meta['label']) ?></label>
          <input class="auth-inp" type="<?= $portal === 'customer' ? 'email' : 'text' ?>" id="identifierInput" name="identifier" value="<?= e(post('identifier')) ?>" required aria-required="true" autofocus placeholder="<?= $portal === 'customer' ? 'your@email.com' : 'Enter username or email' ?>">
        </div>
        <button type="submit" class="auth-submit-btn" id="forgotSubmitBtn">
          <span class="auth-btn-label">Send Reset Link</span>
        </button>
      </form>
      <?php endif; ?>

      <div class="auth-portal-sep"><span>Remembered your password?</span></div>
      <a href="index.php?p=<?= e($meta['login']) ?>" class="auth-portal-btn" style="width:100%">
        Back to Sign In
      </a>

      <footer class="auth-split-footer">
        Powered by <strong><?= e(APP_NAME) ?></strong> &copy; <?= date('Y') ?>
      </footer>
    </div>
  </main>
</div>
<script>
(function () {
  var form = document.getElementById('forgotForm');
  var btn  = document.getElementById('forgotSubmitBtn');
  if (form && btn) {
    form.addEventListener('submit', function () {
      btn.disabled = true;
      btn.querySelector('.auth-btn-label').textContent = 'Sending\u2026';
    });
  }
})();
</script>
</body>
</html>
