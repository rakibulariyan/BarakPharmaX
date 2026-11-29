<?php
/**
 * BarakMediQ - Enterprise Settings, Encryption & Backup/Restore Helper
 */

function bmqSecretKey(): string {
    $keyFile = DATA_DIR . '/.app_secret.key';
    if (is_file($keyFile)) {
        $raw = trim((string)@file_get_contents($keyFile));
        $bin = base64_decode($raw, true);
        if ($bin !== false && strlen($bin) === 32) return $bin;
    }
    $bin = random_bytes(32);
    @file_put_contents($keyFile, base64_encode($bin));
    @chmod($keyFile, 0600);
    return $bin;
}

function bmqEncryptSecret(string $plain): string {
    if ($plain === '') return '';
    if (!function_exists('openssl_encrypt')) {
        return 'b64:v1:' . base64_encode($plain);
    }
    $key = bmqSecretKey();
    $iv  = random_bytes(12);
    $tag = '';
    $ct  = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($ct === false) return '';
    return 'enc:v1:' . base64_encode($iv . $tag . $ct);
}

function bmqDecryptSecret(string $stored): string {
    if ($stored === '') return '';
    if (str_starts_with($stored, 'b64:v1:')) {
        $dec = base64_decode(substr($stored, 7), true);
        return $dec !== false ? $dec : '';
    }
    if (!str_starts_with($stored, 'enc:v1:') || !function_exists('openssl_decrypt')) {
        return $stored; // Legacy plaintext fallback
    }
    $raw = base64_decode(substr($stored, 7), true);
    if ($raw === false || strlen($raw) < 28) return '';
    $iv  = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $ct  = substr($raw, 28);
    $pt  = openssl_decrypt($ct, 'aes-256-gcm', bmqSecretKey(), OPENSSL_RAW_DATA, $iv, $tag);
    return $pt !== false ? $pt : '';
}

function bmqSettingDefaults(): array {
    return [
        // 1. Store & Business Information
        'store_display_name' => ['group' => 'store', 'default' => APP_NAME, 'type' => 'string'],
        'store_state'        => ['group' => 'store', 'default' => '', 'type' => 'string'],
        'store_pincode'      => ['group' => 'store', 'default' => '', 'type' => 'string'],
        'store_country'      => ['group' => 'store', 'default' => 'India', 'type' => 'string'],
        'store_whatsapp'     => ['group' => 'store', 'default' => '', 'type' => 'string'],
        'timezone'           => ['group' => 'store', 'default' => 'Asia/Kolkata', 'type' => 'string'],
        'date_format'        => ['group' => 'store', 'default' => 'd M Y', 'type' => 'string'],
        'fy_start_month'     => ['group' => 'store', 'default' => '4', 'type' => 'int'],
        'invoice_prefix'     => ['group' => 'store', 'default' => 'DRX', 'type' => 'string'],
        'store_logo'         => ['group' => 'store', 'default' => '', 'type' => 'string'],
        'store_favicon'      => ['group' => 'store', 'default' => '', 'type' => 'string'],

        // 2. Tax & Billing
        'tax_mode'           => ['group' => 'tax', 'default' => 'inclusive', 'type' => 'string'],
        'default_gst_rate'   => ['group' => 'tax', 'default' => '12', 'type' => 'string'],
        'require_hsn'        => ['group' => 'tax', 'default' => '0', 'type' => 'bool'],
        'gst_split_mode'     => ['group' => 'tax', 'default' => 'cgst_sgst', 'type' => 'string'],
        'enable_discounts'   => ['group' => 'tax', 'default' => '1', 'type' => 'bool'],
        'round_off_enabled'  => ['group' => 'tax', 'default' => '1', 'type' => 'bool'],
        'default_pay_method' => ['group' => 'tax', 'default' => 'cash', 'type' => 'string'],
        'allow_credit_sales' => ['group' => 'tax', 'default' => '1', 'type' => 'bool'],

        // 3. Invoice & Receipt
        'default_print_format' => ['group' => 'invoice', 'default' => 'a5', 'type' => 'string'],
        'auto_print_invoice'   => ['group' => 'invoice', 'default' => '0', 'type' => 'bool'],
        'inv_show_logo'        => ['group' => 'invoice', 'default' => '1', 'type' => 'bool'],
        'inv_show_gst_breakup' => ['group' => 'invoice', 'default' => '1', 'type' => 'bool'],
        'inv_show_batch_exp'   => ['group' => 'invoice', 'default' => '1', 'type' => 'bool'],
        'inv_show_customer'    => ['group' => 'invoice', 'default' => '1', 'type' => 'bool'],
        'inv_footer_msg'       => ['group' => 'invoice', 'default' => 'Thank you for choosing us. Get well soon!', 'type' => 'string'],
        'inv_terms'            => ['group' => 'invoice', 'default' => 'Medicines once sold cannot be returned without original invoice.', 'type' => 'string'],

        // 4. Inventory Configuration
        'fefo_enabled'           => ['group' => 'inventory', 'default' => '1', 'type' => 'bool'],
        'block_expired_sale'     => ['group' => 'inventory', 'default' => '1', 'type' => 'bool'],
        'block_negative_stock'   => ['group' => 'inventory', 'default' => '1', 'type' => 'bool'],
        'near_expiry_notify'     => ['group' => 'inventory', 'default' => '1', 'type' => 'bool'],
        'stock_adj_approval'     => ['group' => 'inventory', 'default' => '0', 'type' => 'bool'],
        'po_auto_update_mrp'     => ['group' => 'inventory', 'default' => '1', 'type' => 'bool'],

        // 5. Email & Notifications
        'notify_low_stock'       => ['group' => 'email', 'default' => '1', 'type' => 'bool'],
        'notify_expiry_alerts'   => ['group' => 'email', 'default' => '1', 'type' => 'bool'],
        'notify_purchase_orders' => ['group' => 'email', 'default' => '1', 'type' => 'bool'],
        'notify_payment_due'     => ['group' => 'email', 'default' => '0', 'type' => 'bool'],
        'email_tpl_subject'      => ['group' => 'email', 'default' => '[{store_name}] Notification Alert', 'type' => 'string'],

        // 7. System & Maintenance
        'maintenance_mode'       => ['group' => 'system', 'default' => '0', 'type' => 'bool'],
        'maintenance_msg'        => ['group' => 'system', 'default' => 'System is undergoing scheduled maintenance. Please check back shortly.', 'type' => 'string'],

        // 8. Integrations
        'barcode_scanner_mode'   => ['group' => 'integrations', 'default' => 'keyboard_wedge', 'type' => 'string'],
        'upi_vpa'                => ['group' => 'integrations', 'default' => '', 'type' => 'string'],
        'whatsapp_api_url'       => ['group' => 'integrations', 'default' => '', 'type' => 'string'],
        'whatsapp_api_token'     => ['group' => 'integrations', 'default' => '', 'type' => 'secret', 'encrypted' => true],
        'sms_gateway_url'        => ['group' => 'integrations', 'default' => '', 'type' => 'string'],
        'sms_api_key'            => ['group' => 'integrations', 'default' => '', 'type' => 'secret', 'encrypted' => true],
        'accounting_export_fmt'  => ['group' => 'integrations', 'default' => 'csv_standard', 'type' => 'string'],
    ];
}

function bmqLoadAppSettings(PDO $pdo): array {
    $defs = bmqSettingDefaults();
    $out  = [];
    foreach ($defs as $k => $meta) {
        $out[$k] = $meta['default'];
    }
    try {
        $rows = $pdo->query("SELECT setting_key, setting_value, is_encrypted FROM app_settings")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $k = $r['setting_key'];
            $v = (string)($r['setting_value'] ?? '');
            if ((int)$r['is_encrypted'] === 1) {
                $out[$k . '_has_secret'] = ($v !== '');
                $out[$k] = ''; // Never expose secret value directly to UI
            } else {
                $out[$k] = $v;
            }
        }
    } catch (Throwable $e) {}
    return $out;
}

function bmqSaveAppSettings(PDO $pdo, string $group, array $values, int $uid): void {
    $defs = bmqSettingDefaults();
    $stmt = $pdo->prepare("
        INSERT INTO app_settings (setting_key, setting_group, setting_value, value_type, is_encrypted, updated_by, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE setting_group = VALUES(setting_group), setting_value = VALUES(setting_value), value_type = VALUES(value_type), is_encrypted = VALUES(is_encrypted), updated_by = VALUES(updated_by), updated_at = NOW()
    ");
    foreach ($values as $k => $val) {
        if (!isset($defs[$k]) || $defs[$k]['group'] !== $group) continue;
        $isEnc = !empty($defs[$k]['encrypted']) ? 1 : 0;
        if ($isEnc) {
            $val = trim((string)$val);
            if ($val === '') continue; // Keep existing secret if left blank
            $val = bmqEncryptSecret($val);
        }
        $stmt->execute([$k, $group, (string)$val, $defs[$k]['type'], $isEnc, $uid]);
    }
}

function bmqLogBackup(PDO $pdo, string $type, string $filename, int $size, string $sha256, string $status, string $notes, int $uid): void {
    try {
        $stmt = $pdo->prepare("INSERT INTO backup_logs (backup_type, filename, file_size, sha256_hash, status, notes, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$type, substr($filename, 0, 255), $size, $sha256, $status, substr($notes, 0, 255), $uid]);
    } catch (Throwable $e) {}
}

function bmqBuildJsonSnapshot(PDO $pdo): string {
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    $data = [];
    foreach ($tables as $t) {
        $data[$t] = $pdo->query("SELECT * FROM `{$t}`")->fetchAll(PDO::FETCH_ASSOC);
    }
    $payloadJson = json_encode($data, JSON_UNESCAPED_UNICODE);
    $sha = hash('sha256', $payloadJson);
    return json_encode([
        'format'       => 'barakmediq_snapshot_v1',
        'app_version'  => APP_VERSION,
        'generated_at' => date('Y-m-d H:i:s'),
        'sha256'       => $sha,
        'tables'       => $data,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}

/**
 * Safe parameterized JSON Snapshot Restore (NO arbitrary SQL execution).
 * Automatically creates a pre-restore backup before modifying any table.
 */
function bmqSafeRestoreSnapshot(PDO $pdo, string $rawContent, int $uid): array {
    $decoded = json_decode($rawContent, true);
    if (!is_array($decoded) || ($decoded['format'] ?? '') !== 'barakmediq_snapshot_v1' || empty($decoded['tables']) || empty($decoded['sha256'])) {
        return ['ok' => false, 'error' => 'Invalid backup format. Only verified BarakMediQ JSON snapshots (barakmediq_snapshot_v1) are accepted for web restore.'];
    }
    $expectedSha = hash('sha256', json_encode($decoded['tables'], JSON_UNESCAPED_UNICODE));
    if (!hash_equals((string)$decoded['sha256'], $expectedSha)) {
        return ['ok' => false, 'error' => 'Backup integrity verification failed (SHA-256 checksum mismatch).'];
    }

    // 1. Mandatory pre-restore backup
    $backupDir = DATA_DIR . '/backups';
    if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);
    $preFile = 'pre_restore_' . date('Ymd_His') . '.json';
    $preSnap = bmqBuildJsonSnapshot($pdo);
    file_put_contents($backupDir . '/' . $preFile, $preSnap);
    bmqLogBackup($pdo, 'pre_restore', $preFile, strlen($preSnap), hash('sha256', $preSnap), 'completed', 'Automatic pre-restore safety snapshot', $uid);

    // 2. Whitelisted tables & columns restore using parameterized INSERTs
    $validTables = array_flip($pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN));
    $restoredRows = 0;

    try {
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        $pdo->beginTransaction();
        foreach ($decoded['tables'] as $tbl => $rows) {
            if (!isset($validTables[$tbl]) || !is_array($rows)) continue;
            $validCols = array_flip($pdo->query("SHOW COLUMNS FROM `{$tbl}`")->fetchAll(PDO::FETCH_COLUMN));
            $pdo->exec("DELETE FROM `{$tbl}`");
            foreach ($rows as $row) {
                if (!is_array($row)) continue;
                $filtered = array_intersect_key($row, $validCols);
                if (empty($filtered)) continue;
                $colsSql = implode(',', array_map(fn($c) => "`{$c}`", array_keys($filtered)));
                $phsSql  = implode(',', array_fill(0, count($filtered), '?'));
                $stmt = $pdo->prepare("INSERT INTO `{$tbl}` ({$colsSql}) VALUES ({$phsSql})");
                $stmt->execute(array_values($filtered));
                $restoredRows++;
            }
        }
        $pdo->commit();
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
        bmqLogBackup($pdo, 'restore', 'uploaded_snapshot.json', strlen($rawContent), $expectedSha, 'completed', "Restored {$restoredRows} row(s)", $uid);
        logSecurityEvent('db_restore', 'success', "Safe snapshot restore: {$restoredRows} rows");
        return ['ok' => true, 'rows' => $restoredRows, 'pre_backup' => $preFile];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
        bmqLogBackup($pdo, 'restore', 'uploaded_snapshot.json', strlen($rawContent), $expectedSha, 'failed', $e->getMessage(), $uid);
        return ['ok' => false, 'error' => 'Restore failed and was rolled back: ' . $e->getMessage()];
    }
}
