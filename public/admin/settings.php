<?php
/**
 * BarakMediQ - Modular Enterprise Settings Centre
 * Developed by Rakibul Ariyan
 */
if (!defined('ROOT')) define('ROOT', dirname(dirname(dirname(__FILE__))));
require_once ROOT . '/config/app.php';
require_once ROOT . '/helpers/settings_helper.php';
require_once ROOT . '/views/layout_admin.php';
requireAdmin();

$pdo = ($db instanceof MySQLDB) ? $db->pdo() : null;
$uid = (int)($_SESSION['admin_id'] ?? 0);
$cfg = $db->findOne('settings', fn($x) => true) ?? [];
$appCfg = $pdo ? bmqLoadAppSettings($pdo) : [];
$errors = [];

$sections = [
    'store'        => ['label' => 'Store & Business',     'icon' => 'fa-store'],
    'tax'          => ['label' => 'Tax & Billing',        'icon' => 'fa-percent'],
    'invoice'      => ['label' => 'Invoice & Receipt',    'icon' => 'fa-receipt'],
    'inventory'    => ['label' => 'Inventory',            'icon' => 'fa-boxes-stacked'],
    'email'        => ['label' => 'Email & Notifications','icon' => 'fa-envelope'],
    'backup'       => ['label' => 'Backup & Restore',     'icon' => 'fa-database'],
    'system'       => ['label' => 'System & Maintenance', 'icon' => 'fa-server'],
    'integrations' => ['label' => 'Integrations',         'icon' => 'fa-plug'],
];
$sec = get('section', 'store');
if (!array_key_exists($sec, $sections)) $sec = 'store';

// ── Handle Downloads (SQL Backup, Full ZIP Backup, Verified Snapshot) ──────
if ($pdo && get('action') === 'backup_mysql') {
    $dbCfg = json_decode((string)@file_get_contents(DATA_DIR . '/db_config.json'), true) ?? [];
    $dbName = $dbCfg['name'] ?? 'drxstore';
    $lines = [
        "-- BarakMediQ MySQL Backup",
        "-- Generated: " . date('Y-m-d H:i:s'),
        "-- Database: {$dbName}",
        "SET FOREIGN_KEY_CHECKS = 0;",
    ];
    foreach ($pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN) as $tbl) {
        $create = $pdo->query("SHOW CREATE TABLE `{$tbl}`")->fetch(PDO::FETCH_NUM);
        $lines[] = "DROP TABLE IF EXISTS `{$tbl}`;";
        $lines[] = ($create[1] ?? '') . ";";
        $st = $pdo->query("SELECT * FROM `{$tbl}`");
        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $cols = '`' . implode('`,`', array_keys($row)) . '`';
            $vals = implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), array_values($row)));
            $lines[] = "INSERT INTO `{$tbl}` ({$cols}) VALUES ({$vals});";
        }
    }
    $lines[] = "SET FOREIGN_KEY_CHECKS = 1;";
    $out = implode("\n", $lines);
    $fname = 'BarakMediQ_SQL_' . date('Ymd_His') . '.sql';
    bmqLogBackup($pdo, 'sql_dump', $fname, strlen($out), hash('sha256', $out), 'completed', 'Full SQL dump', $uid);
    logSecurityEvent('db_backup', 'success', 'SQL backup exported');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    header('Content-Length: ' . strlen($out));
    echo $out;
    exit;
}

if ($pdo && get('action') === 'backup_snapshot') {
    $snap = bmqBuildJsonSnapshot($pdo);
    $fname = 'BarakMediQ_Snapshot_' . date('Ymd_His') . '.json';
    bmqLogBackup($pdo, 'json_snapshot', $fname, strlen($snap), hash('sha256', $snap), 'completed', 'Signed-hash JSON snapshot', $uid);
    logSecurityEvent('db_backup_snapshot', 'success', 'Verifiable JSON snapshot exported');
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    header('Content-Length: ' . strlen($snap));
    echo $snap;
    exit;
}

if ($pdo && get('action') === 'backup_full_zip') {
    $tmpZip = tempnam(sys_get_temp_dir(), 'bmq_full_') . '.zip';
    $zip = new ZipArchive();
    if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
        $snap = bmqBuildJsonSnapshot($pdo);
        $zip->addFromString('database_snapshot.json', $snap);
        $upRoot = DATA_DIR . '/uploads';
        if (is_dir($upRoot)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($upRoot, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile()) {
                    $rel = 'uploads/' . str_replace('\\', '/', substr($file->getPathname(), strlen($upRoot) + 1));
                    $zip->addFile($file->getPathname(), $rel);
                }
            }
        }
        $zip->close();
        $fname = 'BarakMediQ_FullBackup_' . date('Ymd_His') . '.zip';
        bmqLogBackup($pdo, 'full_zip', $fname, (int)filesize($tmpZip), hash_file('sha256', $tmpZip), 'completed', 'Database + Uploads ZIP', $uid);
        logSecurityEvent('db_backup_zip', 'success', 'Full DB + Uploads ZIP exported');
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $fname . '"');
        header('Content-Length: ' . filesize($tmpZip));
        readfile($tmpZip);
        @unlink($tmpZip);
        exit;
    }
}

// ── POST Handlers ──────────────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verifyCsrf();
    $act = post('action');

    if ($act === 'save_store') {
        $safeCurr = ['&#8377;', '$', '&euro;', '&pound;', '&#165;'];
        $curr = in_array(post('currency'), $safeCurr, true) ? post('currency') : '&#8377;';
        $legacyData = [
            'store_name'    => trim(post('store_name')),
            'store_address' => trim(post('store_address')),
            'store_phone'   => trim(post('store_phone')),
            'store_email'   => trim(post('store_email')),
            'store_gst'     => strtoupper(trim(post('store_gst'))),
            'store_dl'      => trim(post('store_dl')),
            'currency'      => $curr,
            'updated_at'    => date('Y-m-d H:i:s'),
        ];
        if ($legacyData['store_name'] === '') $errors[] = 'Store name is required.';
        if ($legacyData['store_email'] !== '' && !filter_var($legacyData['store_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Invalid store email address.';
        }
        if (empty($errors)) {
            if ($db->count('settings') > 0) $db->update('settings', fn($x) => true, $legacyData);
            else $db->insert('settings', $legacyData);

            $appVals = [
                'store_display_name' => trim(post('store_display_name')) ?: $legacyData['store_name'],
                'store_state'        => trim(post('store_state')),
                'store_pincode'      => trim(post('store_pincode')),
                'store_country'      => trim(post('store_country')) ?: 'India',
                'store_whatsapp'     => trim(post('store_whatsapp')),
                'timezone'           => in_array(post('timezone'), timezone_identifiers_list(), true) ? post('timezone') : 'Asia/Kolkata',
                'date_format'        => in_array(post('date_format'), ['d M Y', 'd-m-Y', 'Y-m-d', 'm/d/Y'], true) ? post('date_format') : 'd M Y',
                'fy_start_month'     => (string)max(1, min(12, postInt('fy_start_month', 4))),
                'invoice_prefix'     => preg_replace('/[^A-Za-z0-9\-]/', '', post('invoice_prefix', 'DRX')) ?: 'DRX',
            ];
            if ($pdo) bmqSaveAppSettings($pdo, 'store', $appVals, $uid);
            $GLOBALS['_settings_cache'] = null;
            logSecurityEvent('settings_store', 'success', 'Updated store & business settings');
            setFlash('success', 'Store & Business settings saved.');
            header('Location: index.php?p=settings&section=store');
            exit;
        }
        $sec = 'store';
    }

    if ($act === 'save_tax' && $pdo) {
        bmqSaveAppSettings($pdo, 'tax', [
            'tax_mode'           => post('tax_mode') === 'exclusive' ? 'exclusive' : 'inclusive',
            'default_gst_rate'   => (string)max(0, min(28, postFloat('default_gst_rate', 12))),
            'require_hsn'        => post('require_hsn') === '1' ? '1' : '0',
            'gst_split_mode'     => post('gst_split_mode') === 'igst' ? 'igst' : 'cgst_sgst',
            'enable_discounts'   => post('enable_discounts') === '1' ? '1' : '0',
            'round_off_enabled'  => post('round_off_enabled') === '1' ? '1' : '0',
            'default_pay_method' => in_array(post('default_pay_method'), ['cash', 'upi', 'card', 'credit'], true) ? post('default_pay_method') : 'cash',
            'allow_credit_sales' => post('allow_credit_sales') === '1' ? '1' : '0',
        ], $uid);
        logSecurityEvent('settings_tax', 'success', 'Updated tax & billing settings');
        setFlash('success', 'Tax & Billing settings saved.');
        header('Location: index.php?p=settings&section=tax');
        exit;
    }

    if ($act === 'save_invoice' && $pdo) {
        bmqSaveAppSettings($pdo, 'invoice', [
            'default_print_format' => in_array(post('default_print_format'), ['a5', '80mm', '58mm'], true) ? post('default_print_format') : 'a5',
            'auto_print_invoice'   => post('auto_print_invoice') === '1' ? '1' : '0',
            'inv_show_logo'        => post('inv_show_logo') === '1' ? '1' : '0',
            'inv_show_gst_breakup' => post('inv_show_gst_breakup') === '1' ? '1' : '0',
            'inv_show_batch_exp'   => post('inv_show_batch_exp') === '1' ? '1' : '0',
            'inv_show_customer'    => post('inv_show_customer') === '1' ? '1' : '0',
            'inv_footer_msg'       => trim(post('inv_footer_msg')),
            'inv_terms'            => trim(post('inv_terms')),
        ], $uid);
        logSecurityEvent('settings_invoice', 'success', 'Updated invoice & receipt settings');
        setFlash('success', 'Invoice & Receipt settings saved.');
        header('Location: index.php?p=settings&section=invoice');
        exit;
    }

    if ($act === 'save_inventory') {
        $lowQty  = max(1, postInt('low_qty', 10));
        $expDays = max(1, postInt('expiry_days', 90));
        $db->update('settings', fn($x) => true, [
            'low_qty'     => $lowQty,
            'expiry_days' => $expDays,
            'updated_at'  => date('Y-m-d H:i:s'),
        ]);
        if ($pdo) {
            bmqSaveAppSettings($pdo, 'inventory', [
                'fefo_enabled'         => post('fefo_enabled') === '1' ? '1' : '0',
                'block_expired_sale'   => post('block_expired_sale') === '1' ? '1' : '0',
                'block_negative_stock' => post('block_negative_stock') === '1' ? '1' : '0',
                'near_expiry_notify'   => post('near_expiry_notify') === '1' ? '1' : '0',
                'stock_adj_approval'   => post('stock_adj_approval') === '1' ? '1' : '0',
                'po_auto_update_mrp'   => post('po_auto_update_mrp') === '1' ? '1' : '0',
            ], $uid);
        }
        $GLOBALS['_settings_cache'] = null;
        logSecurityEvent('settings_inventory', 'success', 'Updated inventory configuration');
        setFlash('success', 'Inventory configuration saved.');
        header('Location: index.php?p=settings&section=inventory');
        exit;
    }

    if ($act === 'save_email') {
        $sData = [
            'smtp_host'   => trim(post('smtp_host')),
            'smtp_port'   => max(1, min(65535, postInt('smtp_port', 587))),
            'smtp_user'   => trim(post('smtp_user')),
            'smtp_from'   => trim(post('smtp_from')),
            'smtp_name'   => trim(post('smtp_name')),
            'smtp_secure' => in_array(post('smtp_secure'), ['tls', 'ssl', 'none'], true) ? post('smtp_secure') : 'tls',
            'updated_at'  => date('Y-m-d H:i:s'),
        ];
        $newPass = post('smtp_pass');
        if ($newPass !== '') {
            $sData['smtp_pass'] = bmqEncryptSecret($newPass);
        }
        $db->update('settings', fn($x) => true, $sData);
        if ($pdo) {
            bmqSaveAppSettings($pdo, 'email', [
                'notify_low_stock'       => post('notify_low_stock') === '1' ? '1' : '0',
                'notify_expiry_alerts'   => post('notify_expiry_alerts') === '1' ? '1' : '0',
                'notify_purchase_orders' => post('notify_purchase_orders') === '1' ? '1' : '0',
                'notify_payment_due'     => post('notify_payment_due') === '1' ? '1' : '0',
                'email_tpl_subject'      => trim(post('email_tpl_subject')),
            ], $uid);
        }
        $GLOBALS['_settings_cache'] = null;
        logSecurityEvent('settings_email', 'success', 'Updated SMTP & notification settings');
        setFlash('success', 'Email & Notification settings saved (SMTP password encrypted).');
        header('Location: index.php?p=settings&section=email');
        exit;
    }

    if ($act === 'smtp_test') {
        $to = trim(post('test_email'));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid email address for SMTP test.';
            $sec = 'email';
        } else {
            $fullCfg = getSettings();
            $smtpCfg = [
                'host'   => $fullCfg['smtp_host'] ?? '',
                'port'   => (int)($fullCfg['smtp_port'] ?? 587),
                'user'   => $fullCfg['smtp_user'] ?? '',
                'pass'   => $fullCfg['smtp_pass'] ?? '',
                'from'   => $fullCfg['smtp_from'] ?? storeEmail(),
                'name'   => $fullCfg['smtp_name'] ?? storeName(),
                'secure' => $fullCfg['smtp_secure'] ?? 'tls',
            ];
            $res = Mailer::test($to, $smtpCfg);
            logSecurityEvent('smtp_test', $res['success'] ? 'success' : 'failed', 'Test mail to ' . $to);
            setFlash($res['success'] ? 'success' : 'danger', $res['message']);
            header('Location: index.php?p=settings&section=email');
            exit;
        }
    }

    if ($act === 'verify_backup' && $pdo) {
        $f = $_FILES['backup_file'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            setFlash('danger', 'Please select a backup file to verify.');
        } else {
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            if ($ext !== 'json') {
                setFlash('danger', 'Arbitrary SQL files cannot be verified/restored via web UI. Upload a BarakMediQ JSON Snapshot (.json).');
            } else {
                $raw = file_get_contents($f['tmp_name']);
                $dec = json_decode((string)$raw, true);
                if (!is_array($dec) || ($dec['format'] ?? '') !== 'barakmediq_snapshot_v1' || empty($dec['tables']) || empty($dec['sha256'])) {
                    setFlash('danger', 'Invalid BarakMediQ snapshot structure.');
                } else {
                    $calc = hash('sha256', json_encode($dec['tables'], JSON_UNESCAPED_UNICODE));
                    if (hash_equals((string)$dec['sha256'], $calc)) {
                        setFlash('success', 'Backup verified! Format: barakmediq_snapshot_v1, Tables: ' . count($dec['tables']) . ', SHA-256: ' . substr($calc, 0, 16) . '...');
                    } else {
                        setFlash('danger', 'Backup checksum mismatch — file may be corrupted or tampered.');
                    }
                }
            }
        }
        header('Location: index.php?p=settings&section=backup');
        exit;
    }

    if ($act === 'safe_restore' && $pdo) {
        if (post('confirm_restore') !== '1') {
            setFlash('danger', 'Please confirm the restore checkbox before proceeding.');
            header('Location: index.php?p=settings&section=backup');
            exit;
        }
        $f = $_FILES['restore_file'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            setFlash('danger', 'Please select a verified BarakMediQ JSON snapshot (.json).');
        } else {
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            if ($ext !== 'json') {
                logSecurityEvent('db_restore', 'blocked', 'Rejected non-JSON/arbitrary SQL restore upload: ' . $ext);
                setFlash('danger', 'Security Policy: Arbitrary .sql uploads are blocked. Only SHA-256 verified BarakMediQ JSON snapshots are permitted.');
            } else {
                $res = bmqSafeRestoreSnapshot($pdo, (string)file_get_contents($f['tmp_name']), $uid);
                setFlash($res['ok'] ? 'success' : 'danger', $res['ok']
                    ? "Restore complete ({$res['rows']} rows). Pre-restore backup saved: {$res['pre_backup']}."
                    : $res['error']);
            }
        }
        header('Location: index.php?p=settings&section=backup');
        exit;
    }

    if ($act === 'save_system' && $pdo) {
        bmqSaveAppSettings($pdo, 'system', [
            'maintenance_mode' => post('maintenance_mode') === '1' ? '1' : '0',
            'maintenance_msg'  => trim(post('maintenance_msg')),
        ], $uid);
        logSecurityEvent('settings_system', 'success', 'Updated maintenance mode settings');
        setFlash('success', 'System maintenance settings saved.');
        header('Location: index.php?p=settings&section=system');
        exit;
    }

    if ($act === 'clear_cache') {
        $GLOBALS['_settings_cache'] = null;
        logSecurityEvent('clear_cache', 'success', 'Cleared settings runtime cache');
        setFlash('success', 'Application cache cleared.');
        header('Location: index.php?p=settings&section=system');
        exit;
    }

    if ($act === 'password') {
        $old = post('old_pw'); $new = post('new_pw'); $conf = post('conf_pw');
        $u = $db->findOne('users', fn($u) => (int)$u['id'] === $uid);
        if (!password_verify($old, $u['password'] ?? '')) $errors[] = 'Current password incorrect.';
        elseif (strlen($new) < 6) $errors[] = 'New password must be at least 6 characters.';
        elseif ($new !== $conf) $errors[] = 'Passwords do not match.';
        else {
            $db->update('users', fn($u) => (int)$u['id'] === $uid, ['password' => password_hash($new, PASSWORD_BCRYPT)]);
            logSecurityEvent('password_change', 'success', 'Admin password updated');
            setFlash('success', 'Admin password changed.');
            header('Location: index.php?p=settings&section=system');
            exit;
        }
        $sec = 'system';
    }

    if ($act === 'save_integrations' && $pdo) {
        bmqSaveAppSettings($pdo, 'integrations', [
            'barcode_scanner_mode'  => in_array(post('barcode_scanner_mode'), ['keyboard_wedge', 'camera', 'manual'], true) ? post('barcode_scanner_mode') : 'keyboard_wedge',
            'upi_vpa'               => trim(post('upi_vpa')),
            'whatsapp_api_url'      => trim(post('whatsapp_api_url')),
            'whatsapp_api_token'    => post('whatsapp_api_token'),
            'sms_gateway_url'       => trim(post('sms_gateway_url')),
            'sms_api_key'           => post('sms_api_key'),
            'accounting_export_fmt' => in_array(post('accounting_export_fmt'), ['csv_standard', 'tally_xml', 'xlsx'], true) ? post('accounting_export_fmt') : 'csv_standard',
        ], $uid);
        logSecurityEvent('settings_integrations', 'success', 'Updated integration settings');
        setFlash('success', 'Integration settings saved (API tokens encrypted).');
        header('Location: index.php?p=settings&section=integrations');
        exit;
    }
}

$cfg    = $db->findOne('settings', fn($x) => true) ?? [];
$appCfg = $pdo ? bmqLoadAppSettings($pdo) : [];

adminHeader('Settings', 'settings');
?>

<div class="page-hdr">
  <div>
    <div class="page-title">Settings</div>
    <div class="page-sub">Modular pharmacy ERP configuration, security, backups, and integrations</div>
  </div>
</div>

<?php foreach ($errors as $er): ?>
  <div class="alert alert-danger" role="alert"><span class="alert-body"><?= e($er) ?></span></div>
<?php endforeach; ?>

<div class="settings-shell">
  <!-- Left Modular Navigation -->
  <nav class="settings-nav" aria-label="Settings Sections">
    <?php foreach ($sections as $sKey => $sMeta): ?>
      <a href="index.php?p=settings&amp;section=<?= e($sKey) ?>"
         class="settings-nav-item<?= $sec === $sKey ? ' active' : '' ?>"
         data-sec-link="<?= e($sKey) ?>">
        <i class="fa-solid <?= e($sMeta['icon']) ?>"></i>
        <span><?= e($sMeta['label']) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>

  <!-- Right Settings Panel -->
  <div class="settings-panel">

    <?php if ($sec === 'store'): ?>
      <div class="card">
        <div class="card-hdr"><div class="card-title"><i class="fa-solid fa-store me-2"></i>Store &amp; Business Information</div></div>
        <div class="card-body">
          <form method="POST" class="settings-track-form">
            <?= csrfField() ?><input type="hidden" name="action" value="save_store">
            <div class="form-row-2">
              <div class="form-group"><label class="form-label" for="sName">Business Name <span class="req">*</span></label><input class="form-control" id="sName" name="store_name" value="<?= e($cfg['store_name'] ?? '') ?>" required></div>
              <div class="form-group"><label class="form-label" for="sDisp">Display Name</label><input class="form-control" id="sDisp" name="store_display_name" value="<?= e($appCfg['store_display_name'] ?? ($cfg['store_name'] ?? '')) ?>"></div>
            </div>
            <div class="form-group"><label class="form-label" for="sAddr">Full Address</label><textarea class="form-control" id="sAddr" name="store_address" rows="2"><?= e($cfg['store_address'] ?? '') ?></textarea></div>
            <div class="form-row-3">
              <div class="form-group"><label class="form-label" for="sState">State</label><input class="form-control" id="sState" name="store_state" value="<?= e($appCfg['store_state'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label" for="sPin">PIN Code</label><input class="form-control" id="sPin" name="store_pincode" value="<?= e($appCfg['store_pincode'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label" for="sCountry">Country</label><input class="form-control" id="sCountry" name="store_country" value="<?= e($appCfg['store_country'] ?? 'India') ?>"></div>
            </div>
            <div class="form-row-3">
              <div class="form-group"><label class="form-label" for="sPhone">Phone</label><input class="form-control" id="sPhone" name="store_phone" value="<?= e($cfg['store_phone'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label" for="sWa">WhatsApp</label><input class="form-control" id="sWa" name="store_whatsapp" value="<?= e($appCfg['store_whatsapp'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label" for="sEmail">Email</label><input class="form-control" id="sEmail" type="email" name="store_email" value="<?= e($cfg['store_email'] ?? '') ?>"></div>
            </div>
            <div class="form-row-2">
              <div class="form-group"><label class="form-label" for="sGst">GSTIN</label><input class="form-control" id="sGst" name="store_gst" value="<?= e($cfg['store_gst'] ?? '') ?>" placeholder="15-digit GSTIN"></div>
              <div class="form-group"><label class="form-label" for="sDl">Drug Licence (DL) Number</label><input class="form-control" id="sDl" name="store_dl" value="<?= e($cfg['store_dl'] ?? '') ?>"></div>
            </div>
            <div class="form-row-3">
              <div class="form-group"><label class="form-label" for="sCurr">Currency</label>
                <select class="form-control" id="sCurr" name="currency">
                  <?php $currOpts = ['&#8377;' => '₹ INR — Rupee', '$' => '$ USD — Dollar', '&euro;' => '€ EUR — Euro', '&pound;' => '£ GBP — Pound'];
                  $curSym = currencySymbol();
                  foreach ($currOpts as $sym => $lbl): ?>
                    <option value="<?= e($sym) ?>" <?= $curSym === $sym ? 'selected' : '' ?>><?= $lbl ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group"><label class="form-label" for="sTz">Time Zone</label>
                <select class="form-control" id="sTz" name="timezone">
                  <?php foreach (['Asia/Kolkata', 'UTC', 'Asia/Dubai', 'Asia/Dhaka', 'Europe/London', 'America/New_York'] as $tz): ?>
                    <option value="<?= $tz ?>" <?= ($appCfg['timezone'] ?? 'Asia/Kolkata') === $tz ? 'selected' : '' ?>><?= $tz ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group"><label class="form-label" for="sDf">Date Format</label>
                <select class="form-control" id="sDf" name="date_format">
                  <?php foreach (['d M Y' => '29 Nov 2026', 'd-m-Y' => '29-11-2026', 'Y-m-d' => '2026-11-29', 'm/d/Y' => '11/29/2026'] as $df => $ex): ?>
                    <option value="<?= $df ?>" <?= ($appCfg['date_format'] ?? 'd M Y') === $df ? 'selected' : '' ?>><?= $ex ?> (<?= $df ?>)</option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="form-row-2">
              <div class="form-group"><label class="form-label" for="sFy">Financial Year Start Month</label>
                <select class="form-control" id="sFy" name="fy_start_month">
                  <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= (int)($appCfg['fy_start_month'] ?? 4) === $m ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
                  <?php endfor; ?>
                </select>
              </div>
              <div class="form-group"><label class="form-label" for="sPref">Invoice Prefix</label><input class="form-control" id="sPref" name="invoice_prefix" value="<?= e($appCfg['invoice_prefix'] ?? 'DRX') ?>" maxlength="12"></div>
            </div>
            <div class="flex gap-2">
              <button type="submit" class="btn btn-primary">Save Store Settings</button>
              <button type="reset" class="btn btn-ghost">Reset</button>
            </div>
          </form>
        </div>
      </div>

    <?php elseif ($sec === 'tax'): ?>
      <div class="card">
        <div class="card-hdr"><div class="card-title"><i class="fa-solid fa-percent me-2"></i>Tax &amp; Billing Configuration</div></div>
        <div class="card-body">
          <form method="POST" class="settings-track-form">
            <?= csrfField() ?><input type="hidden" name="action" value="save_tax">
            <div class="form-row-2">
              <div class="form-group"><label class="form-label" for="tMode">Tax Calculation Mode</label>
                <select class="form-control" id="tMode" name="tax_mode">
                  <option value="inclusive" <?= ($appCfg['tax_mode'] ?? 'inclusive') === 'inclusive' ? 'selected' : '' ?>>GST Inclusive (MRP includes GST)</option>
                  <option value="exclusive" <?= ($appCfg['tax_mode'] ?? '') === 'exclusive' ? 'selected' : '' ?>>GST Exclusive</option>
                </select>
              </div>
              <div class="form-group"><label class="form-label" for="tRate">Default GST Rate (%)</label>
                <select class="form-control" id="tRate" name="default_gst_rate">
                  <?php foreach ([0, 5, 12, 18, 28] as $gr): ?><option value="<?= $gr ?>" <?= (float)($appCfg['default_gst_rate'] ?? 12) == $gr ? 'selected' : '' ?>><?= $gr ?>%</option><?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="form-row-2">
              <div class="form-group"><label class="form-label" for="tSplit">CGST / SGST / IGST Mode</label>
                <select class="form-control" id="tSplit" name="gst_split_mode">
                  <option value="cgst_sgst" <?= ($appCfg['gst_split_mode'] ?? 'cgst_sgst') === 'cgst_sgst' ? 'selected' : '' ?>>Intra-State (CGST + SGST)</option>
                  <option value="igst" <?= ($appCfg['gst_split_mode'] ?? '') === 'igst' ? 'selected' : '' ?>>Inter-State (IGST)</option>
                </select>
              </div>
              <div class="form-group"><label class="form-label" for="tPay">Default Payment Method</label>
                <select class="form-control" id="tPay" name="default_pay_method">
                  <?php foreach (['cash'=>'Cash','upi'=>'UPI','card'=>'Card','credit'=>'Credit / Due'] as $pk => $pl): ?>
                    <option value="<?= $pk ?>" <?= ($appCfg['default_pay_method'] ?? 'cash') === $pk ? 'selected' : '' ?>><?= $pl ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="d-flex flex-column gap-2 mb-3">
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="require_hsn" value="1" <?= ($appCfg['require_hsn'] ?? '0') === '1' ? 'checked' : '' ?>> Require HSN Code on medicine creation</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="enable_discounts" value="1" <?= ($appCfg['enable_discounts'] ?? '1') === '1' ? 'checked' : '' ?>> Enable POS invoice discounts</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="round_off_enabled" value="1" <?= ($appCfg['round_off_enabled'] ?? '1') === '1' ? 'checked' : '' ?>> Enable grand total round-off</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="allow_credit_sales" value="1" <?= ($appCfg['allow_credit_sales'] ?? '1') === '1' ? 'checked' : '' ?>> Allow Credit / Partial Due sales in POS</label>
            </div>
            <div class="flex gap-2"><button type="submit" class="btn btn-primary">Save Tax &amp; Billing</button><button type="reset" class="btn btn-ghost">Reset</button></div>
          </form>
        </div>
      </div>

    <?php elseif ($sec === 'invoice'): ?>
      <div class="card">
        <div class="card-hdr"><div class="card-title"><i class="fa-solid fa-receipt me-2"></i>Invoice &amp; Receipt Configuration</div></div>
        <div class="card-body">
          <form method="POST" class="settings-track-form">
            <?= csrfField() ?><input type="hidden" name="action" value="save_invoice">
            <div class="form-row-2">
              <div class="form-group"><label class="form-label" for="iFmt">Default Print Format</label>
                <select class="form-control" id="iFmt" name="default_print_format">
                  <option value="a5" <?= ($appCfg['default_print_format'] ?? 'a5') === 'a5' ? 'selected' : '' ?>>A5 Portrait Tax Invoice</option>
                  <option value="80mm" <?= ($appCfg['default_print_format'] ?? '') === '80mm' ? 'selected' : '' ?>>80mm Thermal Receipt</option>
                  <option value="58mm" <?= ($appCfg['default_print_format'] ?? '') === '58mm' ? 'selected' : '' ?>>58mm Thermal Receipt</option>
                </select>
              </div>
              <div class="form-group"><label class="form-label">Print Preview</label>
                <div class="flex gap-2"><a href="index.php?p=sales_hist" class="btn btn-ghost btn-sm">Open Sales History to Preview</a></div>
              </div>
            </div>
            <div class="d-flex flex-column gap-2 mb-3">
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="auto_print_invoice" value="1" <?= ($appCfg['auto_print_invoice'] ?? '0') === '1' ? 'checked' : '' ?>> Automatically trigger print dialog after sale finalization</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="inv_show_logo" value="1" <?= ($appCfg['inv_show_logo'] ?? '1') === '1' ? 'checked' : '' ?>> Show Store Logo &amp; Business Header on invoices</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="inv_show_gst_breakup" value="1" <?= ($appCfg['inv_show_gst_breakup'] ?? '1') === '1' ? 'checked' : '' ?>> Show CGST / SGST breakdown</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="inv_show_batch_exp" value="1" <?= ($appCfg['inv_show_batch_exp'] ?? '1') === '1' ? 'checked' : '' ?>> Show Batch Number &amp; Expiry Date</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="inv_show_customer" value="1" <?= ($appCfg['inv_show_customer'] ?? '1') === '1' ? 'checked' : '' ?>> Show Customer details on receipt</label>
            </div>
            <div class="form-group"><label class="form-label" for="iFoot">Invoice Footer Message</label><input class="form-control" id="iFoot" name="inv_footer_msg" value="<?= e($appCfg['inv_footer_msg'] ?? '') ?>"></div>
            <div class="form-group"><label class="form-label" for="iTerms">Terms &amp; Conditions</label><textarea class="form-control" id="iTerms" name="inv_terms" rows="2"><?= e($appCfg['inv_terms'] ?? '') ?></textarea></div>
            <div class="flex gap-2"><button type="submit" class="btn btn-primary">Save Invoice Settings</button><button type="reset" class="btn btn-ghost">Reset</button></div>
          </form>
        </div>
      </div>

    <?php elseif ($sec === 'inventory'): ?>
      <div class="card">
        <div class="card-hdr"><div class="card-title"><i class="fa-solid fa-boxes-stacked me-2"></i>Inventory Configuration</div></div>
        <div class="card-body">
          <form method="POST" class="settings-track-form">
            <?= csrfField() ?><input type="hidden" name="action" value="save_inventory">
            <div class="form-row-2">
              <div class="form-group"><label class="form-label" for="invLow">Low Stock Threshold (Units)</label><input class="form-control" id="invLow" type="number" min="1" name="low_qty" value="<?= (int)($cfg['low_qty'] ?? LOW_QTY) ?>"></div>
              <div class="form-group"><label class="form-label" for="invExp">Expiry Warning Window (Days)</label><input class="form-control" id="invExp" type="number" min="1" name="expiry_days" value="<?= (int)($cfg['expiry_days'] ?? EXPIRY_DAYS) ?>"></div>
            </div>
            <div class="d-flex flex-column gap-2 mb-3">
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="fefo_enabled" value="1" <?= ($appCfg['fefo_enabled'] ?? '1') === '1' ? 'checked' : '' ?>> Enable FEFO (First Expired, First Out) automatic batch selection in POS</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="block_expired_sale" value="1" <?= ($appCfg['block_expired_sale'] ?? '1') === '1' ? 'checked' : '' ?>> Prevent selling expired batches in POS</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="block_negative_stock" value="1" <?= ($appCfg['block_negative_stock'] ?? '1') === '1' ? 'checked' : '' ?>> Prevent negative stock deductions</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="near_expiry_notify" value="1" <?= ($appCfg['near_expiry_notify'] ?? '1') === '1' ? 'checked' : '' ?>> Enable daily near-expiry notifications</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="stock_adj_approval" value="1" <?= ($appCfg['stock_adj_approval'] ?? '0') === '1' ? 'checked' : '' ?>> Require admin approval for manual stock adjustments</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="po_auto_update_mrp" value="1" <?= ($appCfg['po_auto_update_mrp'] ?? '1') === '1' ? 'checked' : '' ?>> Update batch MRP &amp; selling price on Purchase Order receipt</label>
            </div>
            <div class="flex gap-2"><button type="submit" class="btn btn-primary">Save Inventory Settings</button><button type="reset" class="btn btn-ghost">Reset</button></div>
          </form>
        </div>
      </div>

    <?php elseif ($sec === 'email'): ?>
      <div class="card mb-3">
        <div class="card-hdr"><div class="card-title"><i class="fa-solid fa-envelope me-2"></i>SMTP &amp; Notification Configuration</div></div>
        <div class="card-body">
          <form method="POST" class="settings-track-form">
            <?= csrfField() ?><input type="hidden" name="action" value="save_email">
            <div class="form-row-3">
              <div class="form-group"><label class="form-label" for="smHost">SMTP Host</label><input class="form-control" id="smHost" name="smtp_host" value="<?= e($cfg['smtp_host'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label" for="smPort">SMTP Port</label><input class="form-control" id="smPort" type="number" name="smtp_port" value="<?= (int)($cfg['smtp_port'] ?? 587) ?>"></div>
              <div class="form-group"><label class="form-label" for="smSec">Encryption</label>
                <select class="form-control" id="smSec" name="smtp_secure">
                  <?php foreach (['tls'=>'STARTTLS (587)','ssl'=>'SSL/TLS (465)','none'=>'None'] as $sk => $sl): ?>
                    <option value="<?= $sk ?>" <?= ($cfg['smtp_secure'] ?? 'tls') === $sk ? 'selected' : '' ?>><?= $sl ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="form-row-2">
              <div class="form-group"><label class="form-label" for="smUser">SMTP Username</label><input class="form-control" id="smUser" name="smtp_user" value="<?= e($cfg['smtp_user'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label" for="smPass">SMTP Password</label><input class="form-control" id="smPass" type="password" name="smtp_pass" value="" placeholder="<?= !empty($cfg['smtp_pass']) ? '•••••••• (Encrypted — leave blank to keep)' : 'Enter SMTP password' ?>" autocomplete="new-password"></div>
            </div>
            <div class="form-row-2">
              <div class="form-group"><label class="form-label" for="smFrom">From Email</label><input class="form-control" id="smFrom" type="email" name="smtp_from" value="<?= e($cfg['smtp_from'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label" for="smName">Sender Name</label><input class="form-control" id="smName" name="smtp_name" value="<?= e($cfg['smtp_name'] ?? '') ?>"></div>
            </div>
            <div class="form-group"><label class="form-label" for="emTpl">Notification Subject Template</label><input class="form-control" id="emTpl" name="email_tpl_subject" value="<?= e($appCfg['email_tpl_subject'] ?? '[{store_name}] Notification Alert') ?>"></div>
            <div class="d-flex flex-column gap-2 mb-3">
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="notify_low_stock" value="1" <?= ($appCfg['notify_low_stock'] ?? '1') === '1' ? 'checked' : '' ?>> Low-stock email alerts</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="notify_expiry_alerts" value="1" <?= ($appCfg['notify_expiry_alerts'] ?? '1') === '1' ? 'checked' : '' ?>> Expiry warning alerts</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="notify_purchase_orders" value="1" <?= ($appCfg['notify_purchase_orders'] ?? '1') === '1' ? 'checked' : '' ?>> Purchase order supplier notifications</label>
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="notify_payment_due" value="1" <?= ($appCfg['notify_payment_due'] ?? '0') === '1' ? 'checked' : '' ?>> Customer payment due reminders</label>
            </div>
            <button type="submit" class="btn btn-primary">Save Email Settings</button>
          </form>
        </div>
      </div>

      <div class="card">
        <div class="card-hdr"><div class="card-title">Send Test Email</div></div>
        <div class="card-body">
          <form method="POST" class="flex gap-2 flex-wrap items-end">
            <?= csrfField() ?><input type="hidden" name="action" value="smtp_test">
            <div style="flex:1;min-width:220px"><label class="form-label" for="tEmail">Recipient Email</label><input class="form-control" id="tEmail" type="email" name="test_email" required placeholder="you@example.com"></div>
            <button type="submit" class="btn btn-ghost">Send Test Email</button>
          </form>
        </div>
      </div>

    <?php elseif ($sec === 'backup'):
      $bLogs = $pdo ? $pdo->query("SELECT * FROM backup_logs ORDER BY id DESC LIMIT 15")->fetchAll(PDO::FETCH_ASSOC) : [];
    ?>
      <div class="card mb-3">
        <div class="card-hdr"><div class="card-title"><i class="fa-solid fa-database me-2"></i>Database &amp; Files Backup</div></div>
        <div class="card-body">
          <div class="flex gap-2 flex-wrap">
            <a href="index.php?p=settings&amp;section=backup&amp;action=backup_mysql" class="btn btn-primary btn-sm"><i class="fa-solid fa-download me-1"></i> Full SQL Backup (.sql)</a>
            <a href="index.php?p=settings&amp;section=backup&amp;action=backup_snapshot" class="btn btn-ghost btn-sm"><i class="fa-solid fa-shield-halved me-1"></i> Verifiable Snapshot (.json)</a>
            <a href="index.php?p=settings&amp;section=backup&amp;action=backup_full_zip" class="btn btn-ghost btn-sm"><i class="fa-solid fa-file-zipper me-1"></i> Full Backup (DB + Uploads .zip)</a>
          </div>
        </div>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-md-6">
          <div class="card h-100"><div class="card-hdr"><div class="card-title">Verify Backup Integrity</div></div><div class="card-body">
            <form method="POST" enctype="multipart/form-data">
              <?= csrfField() ?><input type="hidden" name="action" value="verify_backup">
              <div class="form-group"><label class="form-label">Select Snapshot (.json)</label><input type="file" name="backup_file" class="form-control" accept=".json" required></div>
              <button type="submit" class="btn btn-ghost btn-sm">Verify SHA-256 Checksum</button>
            </form>
          </div></div>
        </div>
        <div class="col-md-6">
          <div class="card h-100"><div class="card-hdr"><div class="card-title">Safe Snapshot Restore</div></div><div class="card-body">
            <div class="alert alert-info mb-2"><span class="alert-body text-xs">Arbitrary .sql uploads are blocked. Only SHA-256 verified BarakMediQ JSON snapshots are permitted, with automatic pre-restore backup.</span></div>
            <form method="POST" enctype="multipart/form-data">
              <?= csrfField() ?><input type="hidden" name="action" value="safe_restore">
              <div class="form-group"><label class="form-label">Verified Snapshot (.json)</label><input type="file" name="restore_file" class="form-control" accept=".json" required></div>
              <label class="flex items-center gap-2 text-xs mb-2"><input type="checkbox" name="confirm_restore" value="1" required> I confirm restoring from this verified snapshot (creates pre-restore backup)</label>
              <button type="submit" class="btn btn-danger btn-sm">Restore Verified Snapshot</button>
            </form>
          </div></div>
        </div>
      </div>

      <div class="card">
        <div class="card-hdr"><div class="card-title">Backup &amp; Restore History</div></div>
        <div class="card-body p0">
          <?php if (empty($bLogs)): ?><div class="empty-state" style="padding:24px"><p>No backup or restore events recorded yet.</p></div>
          <?php else: ?><div class="table-wrap"><table class="tbl"><thead><tr><th>When</th><th>Type</th><th>File</th><th class="tr">Size</th><th>SHA-256</th><th>Status</th></tr></thead><tbody>
            <?php foreach ($bLogs as $bl): ?>
              <tr>
                <td class="text-xs"><?= dateTimeF((string)$bl['created_at']) ?></td>
                <td><span class="chip chip-blue"><?= e($bl['backup_type']) ?></span></td>
                <td class="text-sm"><?= e($bl['filename']) ?></td>
                <td class="tr text-xs"><?= round((int)$bl['file_size'] / 1024, 1) ?> KB</td>
                <td class="text-xs mono"><?= e(substr((string)$bl['sha256_hash'], 0, 12)) ?>...</td>
                <td><span class="chip <?= $bl['status'] === 'completed' ? 'chip-green' : 'chip-red' ?>"><?= e($bl['status']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody></table></div><?php endif; ?>
        </div>
      </div>

    <?php elseif ($sec === 'system'):
      $mysqlVer = $pdo ? (string)$pdo->query("SELECT VERSION()")->fetchColumn() : 'N/A';
      $secLogs = $db->table('activity_logs');
      usort($secLogs, fn($a, $b) => ($b['id'] ?? 0) <=> ($a['id'] ?? 0));
      $secLogs = array_slice($secLogs, 0, 10);
    ?>
      <div class="card mb-3">
        <div class="card-hdr"><div class="card-title"><i class="fa-solid fa-server me-2"></i>System Information &amp; Health</div></div>
        <div class="card-body">
          <div class="dash-mini-grid mb-3">
            <div class="dash-mini-stat"><div class="dash-mini-lbl">Application</div><div class="dash-mini-val"><?= APP_NAME ?> v<?= APP_VERSION ?></div></div>
            <div class="dash-mini-stat"><div class="dash-mini-lbl">PHP Version</div><div class="dash-mini-val"><?= PHP_VERSION ?></div></div>
            <div class="dash-mini-stat"><div class="dash-mini-lbl">MySQL Version</div><div class="dash-mini-val"><?= e($mysqlVer) ?></div></div>
            <div class="dash-mini-stat"><div class="dash-mini-lbl">Data Dir Writable</div><div class="dash-mini-val"><?= is_writable(DATA_DIR) ? 'Yes (OK)' : 'No' ?></div></div>
          </div>
          <div class="flex gap-2 flex-wrap">
            <form method="POST"><?= csrfField() ?><input type="hidden" name="action" value="clear_cache"><button type="submit" class="btn btn-ghost btn-sm">Clear Runtime Cache</button></form>
            <a href="index.php?p=software_update" class="btn btn-ghost btn-sm">Software Updates</a>
          </div>
        </div>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-md-6">
          <div class="card h-100"><div class="card-hdr"><div class="card-title">Maintenance Mode</div></div><div class="card-body">
            <form method="POST" class="settings-track-form">
              <?= csrfField() ?><input type="hidden" name="action" value="save_system">
              <label class="flex items-center gap-2 text-sm mb-2"><input type="checkbox" name="maintenance_mode" value="1" <?= ($appCfg['maintenance_mode'] ?? '0') === '1' ? 'checked' : '' ?>> Enable Maintenance Mode</label>
              <div class="form-group"><label class="form-label">Maintenance Notice</label><input class="form-control" name="maintenance_msg" value="<?= e($appCfg['maintenance_msg'] ?? '') ?>"></div>
              <button type="submit" class="btn btn-primary btn-sm">Save Maintenance Settings</button>
            </form>
          </div></div>
        </div>
        <div class="col-md-6">
          <div class="card h-100"><div class="card-hdr"><div class="card-title">Change Admin Password</div></div><div class="card-body">
            <form method="POST">
              <?= csrfField() ?><input type="hidden" name="action" value="password">
              <div class="form-group"><label class="form-label">Current Password</label><input class="form-control" type="password" name="old_pw" required></div>
              <div class="form-group"><label class="form-label">New Password (min 6 chars)</label><input class="form-control" type="password" name="new_pw" minlength="6" required></div>
              <div class="form-group"><label class="form-label">Confirm Password</label><input class="form-control" type="password" name="conf_pw" minlength="6" required></div>
              <button type="submit" class="btn btn-primary btn-sm">Update Password</button>
            </form>
          </div></div>
        </div>
      </div>

      <div class="card">
        <div class="card-hdr"><div class="card-title">Recent Security &amp; Audit Logs</div></div>
        <div class="card-body p0">
          <div class="table-wrap"><table class="tbl"><thead><tr><th>Time</th><th>Action</th><th>Status</th><th>Details</th></tr></thead><tbody>
            <?php foreach ($secLogs as $sl): ?>
              <tr><td class="text-xs"><?= dateTimeF((string)($sl['created_at'] ?? '')) ?></td><td class="text-sm fw-600"><?= e($sl['action'] ?? '') ?></td><td><span class="chip <?= ($sl['status'] ?? '') === 'success' ? 'chip-green' : 'chip-red' ?>"><?= e($sl['status'] ?? '') ?></span></td><td class="text-xs"><?= e($sl['details'] ?? '') ?></td></tr>
            <?php endforeach; ?>
          </tbody></table></div>
        </div>
      </div>

    <?php elseif ($sec === 'integrations'): ?>
      <div class="card">
        <div class="card-hdr"><div class="card-title"><i class="fa-solid fa-plug me-2"></i>Integrations</div></div>
        <div class="card-body">
          <form method="POST" class="settings-track-form">
            <?= csrfField() ?><input type="hidden" name="action" value="save_integrations">
            <div class="form-row-2">
              <div class="form-group"><label class="form-label">Barcode Scanner Mode</label>
                <select class="form-control" name="barcode_scanner_mode">
                  <option value="keyboard_wedge" <?= ($appCfg['barcode_scanner_mode'] ?? 'keyboard_wedge') === 'keyboard_wedge' ? 'selected' : '' ?>>USB / Bluetooth HID Wedge</option>
                  <option value="manual" <?= ($appCfg['barcode_scanner_mode'] ?? '') === 'manual' ? 'selected' : '' ?>>Manual Entry</option>
                </select>
              </div>
              <div class="form-group"><label class="form-label">UPI Merchant VPA</label><input class="form-control" name="upi_vpa" value="<?= e($appCfg['upi_vpa'] ?? '') ?>" placeholder="pharmacy@okaxis"></div>
            </div>
            <div class="form-row-2">
              <div class="form-group"><label class="form-label">WhatsApp API Endpoint</label><input class="form-control" name="whatsapp_api_url" value="<?= e($appCfg['whatsapp_api_url'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">WhatsApp API Token</label><input class="form-control" type="password" name="whatsapp_api_token" value="" placeholder="<?= !empty($appCfg['whatsapp_api_token_has_secret']) ? '•••••••• (Encrypted — leave blank to keep)' : 'Enter API token' ?>" autocomplete="new-password"></div>
            </div>
            <div class="form-row-2">
              <div class="form-group"><label class="form-label">SMS Gateway URL</label><input class="form-control" name="sms_gateway_url" value="<?= e($appCfg['sms_gateway_url'] ?? '') ?>"></div>
              <div class="form-group"><label class="form-label">SMS API Key</label><input class="form-control" type="password" name="sms_api_key" value="" placeholder="<?= !empty($appCfg['sms_api_key_has_secret']) ? '•••••••• (Encrypted — leave blank to keep)' : 'Enter API key' ?>" autocomplete="new-password"></div>
            </div>
            <div class="form-group"><label class="form-label">Accounting Export Format</label>
              <select class="form-control" name="accounting_export_fmt">
                <option value="csv_standard" <?= ($appCfg['accounting_export_fmt'] ?? 'csv_standard') === 'csv_standard' ? 'selected' : '' ?>>Standard CSV</option>
                <option value="xlsx" <?= ($appCfg['accounting_export_fmt'] ?? '') === 'xlsx' ? 'selected' : '' ?>>Excel (.xlsx)</option>
              </select>
            </div>
            <div class="flex gap-2"><button type="submit" class="btn btn-primary">Save Integrations</button><button type="reset" class="btn btn-ghost">Reset</button></div>
          </form>
        </div>
      </div>
    <?php endif; ?>

  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var isDirty = false;
  document.querySelectorAll('.settings-track-form').forEach(function (form) {
    form.addEventListener('input', function () { isDirty = true; });
    form.addEventListener('change', function () { isDirty = true; });
    form.addEventListener('submit', function () { isDirty = false; });
    form.addEventListener('reset', function () { isDirty = false; });
  });
  window.addEventListener('beforeunload', function (e) {
    if (isDirty) { e.preventDefault(); e.returnValue = ''; }
  });
  document.querySelectorAll('.settings-nav-item').forEach(function (lnk) {
    lnk.addEventListener('click', function (e) {
      if (isDirty && !confirm('You have unsaved changes. Leave this section without saving?')) {
        e.preventDefault();
      }
    });
  });
});
</script>

<?php adminFooter(); ?>
