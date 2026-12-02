<?php
/**
 * BarakMediQ - Initial Setup Wizard
 * Only accessible when settings table is empty (setup_done = 0).
 */
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT . '/config/app.php';
startSession();

$alreadySetup = false;
try {
    $alreadySetup = $db->count('settings') > 0;
} catch (Exception $e) {
    $alreadySetup = false;
}
if ($alreadySetup) {
    header('Location: index.php?p=login');
    exit;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $storeName  = post('store_name');
    $storeEmail = post('store_email');
    $adminName  = post('admin_name');
    $adminUser  = post('admin_username');
    $adminEmail = post('admin_email');
    $adminPass  = post('admin_password');

    if (!$storeName) $errors[] = 'Store name is required.';
    if (!$storeEmail || !filter_var($storeEmail, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid store email is required.';
    if (!$adminName || !$adminUser) $errors[] = 'Admin name and username are required.';
    if (!$adminEmail || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid admin email is required.';
    if (strlen($adminPass) < 6) $errors[] = 'Admin password must be at least 6 characters.';

    if (empty($errors)) {
        try {
            $now = date('Y-m-d H:i:s');
            $db->insert('settings', [
                'store_name'  => $storeName,
                'store_email' => $storeEmail,
                'currency'    => '&#8377;',
                'low_qty'     => 10,
                'expiry_days' => 90,
                'setup_done'  => 1,
                'storage'     => ($db instanceof MySQLDB) ? 'mysql' : 'json',
                'created_at'  => $now,
            ]);
            if ($db->count('users') === 0) {
                $db->insert('users', [
                    'name'       => $adminName,
                    'username'   => $adminUser,
                    'email'      => $adminEmail,
                    'password'   => password_hash($adminPass, PASSWORD_BCRYPT),
                    'role'       => 'admin',
                    'active'     => 1,
                    'created_at' => $now,
                ]);
            }
            setFlash('success', 'Setup complete! Please sign in.');
            header('Location: index.php?p=login');
            exit;
        } catch (Throwable $e) {
            error_log('BarakMediQ setup wizard error: ' . $e->getMessage());
            $errors[] = 'Setup failed: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Setup Wizard &mdash; <?= e(APP_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="<?= assetUrl('assets/css/app.css') ?>">
<link rel="stylesheet" href="<?= assetUrl('assets/css/erp-theme.css') ?>">
<?= pwaHeadMeta() ?>
</head>
<body class="auth-split-body">
<div class="auth-split">
  <aside class="auth-brand-panel" aria-label="Setup Overview">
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
        <h1 class="auth-hero-h1">First-Time Store Setup.</h1>
        <p class="auth-hero-desc">Configure your pharmacy profile and primary administrator account in less than a minute.</p>

        <ul class="auth-feature-list">
          <li>
            <span class="auth-feat-ico" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
            </span>
            <div>
              <strong>Store Identity</strong>
              <span>Set pharmacy name and primary contact email</span>
            </div>
          </li>
          <li>
            <span class="auth-feat-ico" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            </span>
            <div>
              <strong>Administrator Account</strong>
              <span>BCrypt-secured root admin credentials</span>
            </div>
          </li>
          <li>
            <span class="auth-feat-ico" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
            </span>
            <div>
              <strong>Ready for Operations</strong>
              <span>Locks automatically once setup completes</span>
            </div>
          </li>
        </ul>
      </div>

      <div class="auth-brand-foot">
        <span><?= e(APP_NAME) ?> Enterprise ERP</span>
        <span>&bull;</span>
        <span>Initial Setup Wizard</span>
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
        <div class="auth-mobile-tag">Initial Setup Wizard</div>
      </div>
    </div>

    <div class="auth-form-box" style="max-width:440px">
      <div class="auth-store-ctx"><span class="auth-store-pill">Setup Wizard</span></div>
      <h2 class="auth-welcome-h2">Initial Store Setup</h2>
      <p class="auth-welcome-sub">Configure your pharmacy store and administrator account.</p>

      <?php foreach ($errors as $er): ?>
        <div class="alert alert-danger" role="alert"><span class="alert-body"><?= e($er) ?></span></div>
      <?php endforeach; ?>

      <form method="POST" id="setupWizardForm" novalidate>
        <?= csrfField() ?>
        <div class="auth-field">
          <label class="auth-lbl" for="wizStoreName">Store Name <span class="req">*</span></label>
          <input class="auth-inp" type="text" id="wizStoreName" name="store_name" value="<?= e(post('store_name')) ?>" required aria-required="true" autofocus placeholder="e.g. City Care Pharmacy">
        </div>
        <div class="auth-field">
          <label class="auth-lbl" for="wizStoreEmail">Store Email <span class="req">*</span></label>
          <input class="auth-inp" type="email" id="wizStoreEmail" name="store_email" value="<?= e(post('store_email')) ?>" required aria-required="true" placeholder="store@example.com">
        </div>
        <div class="auth-portal-grid" style="gap:12px">
          <div class="auth-field">
            <label class="auth-lbl" for="wizAdminName">Admin Full Name <span class="req">*</span></label>
            <input class="auth-inp" type="text" id="wizAdminName" name="admin_name" value="<?= e(post('admin_name')) ?>" required aria-required="true" placeholder="Full name">
          </div>
          <div class="auth-field">
            <label class="auth-lbl" for="wizAdminUser">Admin Username <span class="req">*</span></label>
            <input class="auth-inp" type="text" id="wizAdminUser" name="admin_username" value="<?= e(post('admin_username')) ?>" required aria-required="true" autocomplete="username" placeholder="Username">
          </div>
        </div>
        <div class="auth-field">
          <label class="auth-lbl" for="wizAdminEmail">Admin Email <span class="req">*</span></label>
          <input class="auth-inp" type="email" id="wizAdminEmail" name="admin_email" value="<?= e(post('admin_email')) ?>" required aria-required="true" autocomplete="email" placeholder="admin@example.com">
        </div>
        <div class="auth-field">
          <label class="auth-lbl" for="wizAdminPass">Admin Password <span class="req">*</span></label>
          <input class="auth-inp" type="password" id="wizAdminPass" name="admin_password" required aria-required="true" minlength="6" autocomplete="new-password" placeholder="Min 6 characters">
        </div>
        <button type="submit" class="auth-submit-btn" id="setupSubmitBtn">
          <span class="auth-btn-label">Complete Setup</span>
        </button>
      </form>

      <footer class="auth-split-footer">
        Powered by <strong><?= e(APP_NAME) ?></strong> &copy; <?= date('Y') ?>
      </footer>
    </div>
  </main>
</div>
<script>
(function () {
  var form = document.getElementById('setupWizardForm');
  var btn  = document.getElementById('setupSubmitBtn');
  if (form && btn) {
    form.addEventListener('submit', function () {
      btn.disabled = true;
      btn.querySelector('.auth-btn-label').textContent = 'Completing setup\u2026';
    });
  }
})();
</script>
</body>
</html>
