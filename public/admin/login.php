<?php
/**
 * BarakMediQ - Admin Login
 * Developed by Rakibul Ariyan | psRakibul Ariyan@zohomail.in
 */
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT . '/config/app.php';
startSession();
if (!empty($_SESSION['admin_id'])) { header('Location: index.php?p=dashboard'); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $ctx   = 'admin';
    $login = post('login');
    $pw    = post('password');

    if (isLockedOut($ctx)) {
        $error = 'Too many failed attempts. Please wait ' . LOCKOUT_MIN . ' minutes.';
    } elseif (!$login || !$pw) {
        $error = 'Please enter your credentials.';
    } else {
        $user = $db->findOne('users', fn($u) =>
            in_array($u['role'] ?? '', ['admin','staff']) &&
            (strtolower($u['email'] ?? '') === strtolower($login) || strtolower($u['username'] ?? '') === strtolower($login)) &&
            ($u['active'] ?? true)
        );
        if ($user && password_verify($pw, $user['password'])) {
            clearAttempts($ctx);
            session_regenerate_id(true);
            $_SESSION['admin_id']   = $user['id'];
            $_SESSION['admin_name'] = $user['name'];
            $_SESSION['admin_role'] = $user['role'];
            $db->update('users', fn($u) => $u['id'] === $user['id'], ['last_login' => date('Y-m-d H:i:s')]);
            setFlash('success', 'Welcome, ' . $user['name'] . '!');
            header('Location: index.php?p=dashboard'); exit;
        } else {
            recordAttempt($ctx);
            $error = 'Incorrect username/email or password.';
        }
    }
}
$cfg = getSettings();
$flash = getFlash();
$storeName = trim((string)($cfg['store_name'] ?? ''));
$showStoreSub = $storeName !== '' && strcasecmp($storeName, APP_NAME) !== 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Sign In &mdash; <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<script>(function(){try{var p=localStorage.getItem("barakmediq_theme")||"light";if(p==="system"){p=(window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches)?"dark":"light";}document.documentElement.setAttribute("data-theme",p);}catch(e){}})();</script>
<link rel="stylesheet" href="<?= assetUrl('assets/css/app.css') ?>">
<link rel="stylesheet" href="<?= assetUrl('assets/css/erp-theme.css') ?>"><?= attrMeta() ?>
<?= pwaHeadMeta() ?>
</head>
<body class="auth-split-body">
<div class="auth-split">
  <!-- Left Brand & Product Panel (60% Desktop) -->
  <aside class="auth-brand-panel" aria-label="Product Overview">
    <div class="auth-glow-orb" aria-hidden="true"></div>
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
        <div class="auth-hero-eyebrow">Enterprise Pharmacy ERP</div>
        <h1 class="auth-hero-h1">Smarter <span class="auth-hero-accent">Pharmacy Management.</span></h1>
        <p class="auth-hero-desc">One intelligent platform to manage inventory, streamline billing, control purchases and understand your pharmacy business.</p>

        <div class="auth-feat-grid">
          <div class="auth-feat-card">
            <span class="auth-feat-ico" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
            </span>
            <div>
              <strong>Smart Inventory Management</strong>
              <span>Batch-level stock, expiry monitoring &amp; supplier POs</span>
            </div>
          </div>

          <div class="auth-feat-card">
            <span class="auth-feat-ico" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
            </span>
            <div>
              <strong>Smart POS &amp; Billing</strong>
              <span>Fast counter checkout, GST, A5 &amp; thermal receipts</span>
            </div>
          </div>

          <div class="auth-feat-card">
            <span class="auth-feat-ico" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
            </span>
            <div>
              <strong>Business Analytics</strong>
              <span>Revenue insights, COGS gross profit &amp; ledger</span>
            </div>
          </div>

          <div class="auth-feat-card">
            <span class="auth-feat-ico" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            </span>
            <div>
              <strong>Secure Multi-Portal Access</strong>
              <span>Admin &amp; staff, supplier portal &amp; patient portal</span>
            </div>
          </div>
        </div>

        <!-- Lightweight Pharmacy Ecosystem SVG Visual -->
        <div class="auth-eco-visual" aria-hidden="true">
          <svg viewBox="0 0 460 76" width="100%" height="76" fill="none">
            <line x1="72" y1="38" x2="185" y2="38" stroke="#38BDF8" stroke-opacity="0.4" stroke-width="1.5" stroke-dasharray="4 4"/>
            <line x1="275" y1="38" x2="388" y2="38" stroke="#67E8F9" stroke-opacity="0.4" stroke-width="1.5" stroke-dasharray="4 4"/>
            <rect x="14" y="16" width="112" height="44" rx="10" fill="rgba(255,255,255,0.05)" stroke="rgba(56,189,248,0.35)"/>
            <text x="70" y="36" text-anchor="middle" fill="#7DD3FC" font-size="10" font-weight="700" font-family="Inter,sans-serif">BATCHES</text>
            <text x="70" y="50" text-anchor="middle" fill="rgba(255,255,255,0.72)" font-size="9" font-family="Inter,sans-serif">Expiry &amp; Stock</text>

            <rect x="174" y="10" width="112" height="56" rx="12" fill="rgba(22,136,212,0.2)" stroke="rgba(103,232,249,0.55)"/>
            <text x="230" y="35" text-anchor="middle" fill="#FFFFFF" font-size="11" font-weight="800" font-family="Inter,sans-serif">POS &amp; GST</text>
            <text x="230" y="51" text-anchor="middle" fill="#BAE6FD" font-size="9" font-family="Inter,sans-serif">A5 &amp; 80mm/58mm</text>

            <rect x="334" y="16" width="112" height="44" rx="10" fill="rgba(255,255,255,0.05)" stroke="rgba(56,189,248,0.35)"/>
            <text x="390" y="36" text-anchor="middle" fill="#7DD3FC" font-size="10" font-weight="700" font-family="Inter,sans-serif">ANALYTICS</text>
            <text x="390" y="50" text-anchor="middle" fill="rgba(255,255,255,0.72)" font-size="9" font-family="Inter,sans-serif">COGS &amp; Ledger</text>
          </svg>
        </div>
      </div>

      <div class="auth-brand-foot">
        <span><?= e(APP_NAME) ?> Enterprise ERP</span>
        <span>&bull;</span>
        <span>Secure Role-Based Access</span>
      </div>
    </div>
  </aside>

  <!-- Right Login Form Panel (40% Desktop) -->
  <main class="auth-form-panel">
    <!-- Compact Mobile Header -->
    <div class="auth-mobile-bar">
      <div class="auth-prod-mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
      </div>
      <div>
        <div class="auth-mobile-name"><?= e(APP_NAME) ?></div>
        <div class="auth-mobile-tag">Pharmacy Management System</div>
      </div>
    </div>

    <div class="auth-form-box">
      <?php if (!empty($cfg['store_logo']) || $showStoreSub): ?>
        <div class="auth-store-ctx">
          <?php if (!empty($cfg['store_logo'])): ?>
            <img src="<?= e($cfg['store_logo']) ?>" alt="<?= e($storeName ?: APP_NAME) ?>" class="auth-store-logo">
          <?php endif; ?>
          <?php if ($showStoreSub): ?>
            <span class="auth-store-pill"><?= e($storeName) ?></span>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <h2 class="auth-welcome-h2">Welcome back</h2>
      <p class="auth-welcome-sub">Sign in to access your pharmacy dashboard.</p>

      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>" role="status"><span class="alert-body"><?= e($flash['msg']) ?></span></div>
      <?php endif; ?>
      <?php if ($error): ?>
        <div class="alert alert-danger" role="alert" aria-live="assertive"><span class="alert-body"><?= e($error) ?></span></div>
      <?php endif; ?>
      <div id="clientLoginErr" class="alert alert-danger" role="alert" aria-live="assertive" style="display:none"><span class="alert-body"></span></div>

      <form method="POST" id="adminLoginForm" novalidate>
        <?= csrfField() ?>
        <div class="auth-field">
          <label class="auth-lbl" for="loginInput">Username or Email</label>
          <input class="auth-inp" type="text" id="loginInput" name="login" value="<?= e(post('login')) ?>" required aria-required="true" autofocus autocomplete="username" placeholder="Enter username or email">
        </div>

        <div class="auth-field">
          <div class="auth-lbl-row">
            <label class="auth-lbl" for="passwordInput">Password</label>
            <a href="index.php?p=forgot_password&amp;portal=admin" class="auth-forgot-link">Forgot password?</a>
          </div>
          <div class="auth-pw-wrap">
            <input class="auth-inp auth-pw-inp" type="password" id="passwordInput" name="password" required aria-required="true" autocomplete="current-password" placeholder="Enter your password">
            <button type="button" class="auth-pw-toggle" id="pwToggleBtn" aria-label="Show password" aria-pressed="false" title="Show password">
              <svg id="pwEyeShow" viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
              <svg id="pwEyeHide" viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:none"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
            </button>
          </div>
        </div>

        <button type="submit" class="auth-submit-btn" id="loginSubmitBtn">
          <span class="auth-btn-label">Sign In</span>
        </button>
      </form>

      <div class="auth-portal-sep"><span>Other Portals</span></div>
      <div class="auth-portal-grid">
        <a href="index.php?p=sup_login" class="auth-portal-btn">
          <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13" rx="1"/><path d="M16 8h4l3 3v5h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
          Supplier Login
        </a>
        <a href="index.php?p=cust_login" class="auth-portal-btn">
          <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          Patient Login
        </a>
      </div>

      <div style="margin-top:12px;text-align:center">
        <button type="button" id="pwaInstallBtn" class="auth-portal-btn" style="display:none;width:100%;justify-content:center" data-display="inline-flex">
          <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
          Install App (Desktop / Mobile)
        </button>
      </div>

      <footer class="auth-split-footer">
        <div>Powered by <strong><?= e(APP_NAME) ?></strong> &copy; <?= date('Y') ?></div>
        <div class="auth-split-credit">Developed with &#x1FAC0; by <a href="https://www.barakwebsoft.com" target="_blank" rel="noopener noreferrer" class="bmq-credit-link">Barak Websoft</a></div>
      </footer>
    </div>
  </main>
</div>

<script>
(function () {
  var pwInput = document.getElementById('passwordInput');
  var pwBtn   = document.getElementById('pwToggleBtn');
  var eyeShow = document.getElementById('pwEyeShow');
  var eyeHide = document.getElementById('pwEyeHide');
  if (pwBtn && pwInput) {
    pwBtn.addEventListener('click', function () {
      var isHidden = pwInput.type === 'password';
      pwInput.type = isHidden ? 'text' : 'password';
      pwBtn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
      pwBtn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
      pwBtn.title = isHidden ? 'Hide password' : 'Show password';
      if (eyeShow) eyeShow.style.display = isHidden ? 'none' : '';
      if (eyeHide) eyeHide.style.display = isHidden ? '' : 'none';
    });
  }

  var form = document.getElementById('adminLoginForm');
  var loginInput = document.getElementById('loginInput');
  var errBox = document.getElementById('clientLoginErr');
  var submitBtn = document.getElementById('loginSubmitBtn');
  if (form && loginInput && pwInput && submitBtn) {
    form.addEventListener('submit', function (e) {
      var u = loginInput.value.trim();
      var p = pwInput.value;
      if (!u || !p) {
        e.preventDefault();
        if (errBox) {
          errBox.querySelector('.alert-body').textContent = 'Please enter both username/email and password.';
          errBox.style.display = 'flex';
        }
        (!u ? loginInput : pwInput).focus();
        return;
      }
      if (errBox) errBox.style.display = 'none';
      submitBtn.disabled = true;
      submitBtn.classList.add('is-loading');
      submitBtn.querySelector('.auth-btn-label').textContent = 'Signing in\u2026';
    });
  }
})();
</script>
<script src="<?= assetUrl('assets/js/app.js') ?>"></script>
</body>
</html>
