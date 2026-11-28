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
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Setup Wizard &mdash; <?= e(APP_NAME) ?></title>
<script>(function(){try{var p=localStorage.getItem("barakmediq_theme")||"system";var d=(p==="dark"||(p==="system"&&window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches))?"dark":"light";document.documentElement.setAttribute("data-theme",d);}catch(e){}})();</script>
<link rel="stylesheet" href="<?= assetUrl('assets/css/app.css') ?>">
<link rel="stylesheet" href="<?= assetUrl('assets/css/erp-theme.css') ?>">
</head>
<body>
<div class="auth-page">
<div class="auth-card" style="max-width:460px">
  <h2 class="auth-h2">Initial Store Setup</h2>
  <p class="auth-sub">Configure your pharmacy store and administrator account.</p>
  <?php foreach ($errors as $er): ?>
  <div class="alert alert-danger"><span class="alert-body"><?= e($er) ?></span></div>
  <?php endforeach; ?>
  <form method="POST" novalidate>
    <?= csrfField() ?>
    <div class="form-group"><label class="form-label">Store Name <span class="req">*</span></label><input class="form-control" type="text" name="store_name" value="<?= e(post('store_name')) ?>" required></div>
    <div class="form-group"><label class="form-label">Store Email <span class="req">*</span></label><input class="form-control" type="email" name="store_email" value="<?= e(post('store_email')) ?>" required></div>
    <div class="form-group"><label class="form-label">Admin Full Name <span class="req">*</span></label><input class="form-control" type="text" name="admin_name" value="<?= e(post('admin_name')) ?>" required></div>
    <div class="form-group"><label class="form-label">Admin Username <span class="req">*</span></label><input class="form-control" type="text" name="admin_username" value="<?= e(post('admin_username')) ?>" required></div>
    <div class="form-group"><label class="form-label">Admin Email <span class="req">*</span></label><input class="form-control" type="email" name="admin_email" value="<?= e(post('admin_email')) ?>" required></div>
    <div class="form-group" style="margin-bottom:18px"><label class="form-label">Admin Password <span class="req">*</span></label><input class="form-control" type="password" name="admin_password" required minlength="6"></div>
    <button type="submit" class="btn btn-primary btn-block btn-lg">Complete Setup</button>
  </form>
</div>
</div>
</body>
</html>
