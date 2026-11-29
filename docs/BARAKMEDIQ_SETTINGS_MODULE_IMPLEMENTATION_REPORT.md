# BarakMediQ — Settings Module Enterprise Redesign Implementation Report

**Date:** 29 November 2026  
**Module:** Administration → Settings (`public/admin/settings.php`)  
**Stack:** Core PHP 8.5+, MySQL PDO, Bootstrap 5, Font Awesome, Vanilla JS, BarakMediQ ERP Theme (Light / Dark / Auto)

---

## 1. Executive Summary

The BarakMediQ Settings module was redesigned from a single flat form into a modular, 8-section Enterprise Pharmacy ERP Configuration Centre. All legacy `settings` table fields remain backward-compatible while new modular settings are stored in `app_settings`, sensitive credentials are encrypted at rest with AES-256-GCM, arbitrary SQL web restores are blocked in favor of SHA-256 verified JSON snapshots with automatic pre-restore backups, and every backup/restore operation is recorded in `backup_logs`.

---

## 2. Architecture & Database Changes

### 2.1 Migrations
- **Forward Migration:** `data/migrations/004_settings_module.sql`
- **Rollback Migration:** `data/migrations/004_settings_module_rollback.sql`

Two new tables were added to `drxstore`:
1. **`app_settings`**: Key-value store for modular settings grouped by section (`setting_key`, `setting_group`, `setting_value`, `value_type`, `is_encrypted`, `updated_by`, `updated_at`).
2. **`backup_logs`**: Audit log for database/snapshot/ZIP backups, integrity verifications, and safe restores (`backup_type`, `filename`, `file_size`, `sha256_hash`, `status`, `notes`, `created_by`, `created_at`).

### 2.2 Core Helper (`helpers/settings_helper.php`)
- `bmqEncryptSecret(string $plain): string` / `bmqDecryptSecret(string $stored): string`: AES-256-GCM authenticated encryption using a 32-byte key stored in `data/.app_secret.key` (prefix `enc:v1:`). Legacy plaintext values pass through cleanly until re-saved.
- `bmqSettingDefaults(): array`: Central registry of defaults, groups, types, and `encrypted` flags across all modular sections.
- `bmqLoadAppSettings(PDO $pdo): array`: Loads defaults merged with `app_settings`. Encrypted secrets are **never** returned to the UI; instead, `<key>` is masked to `''` and `<key>_has_secret` is set to `true` when configured.
- `bmqSaveAppSettings(PDO $pdo, string $group, array $values, int $uid): void`: Upserts settings for the target group, encrypting secret fields before storage and preserving existing secrets if the submitted input is left blank.
- `bmqLogBackup(...)`: Records backup and restore events in `backup_logs`.
- `bmqBuildJsonSnapshot(PDO $pdo): string`: Generates a `barakmediq_snapshot_v1` JSON snapshot of core configuration and catalog tables with an embedded SHA-256 checksum.
- `bmqSafeRestoreSnapshot(PDO $pdo, string $rawContent, int $uid): array`: Enforces JSON-only verified restore:
  - Rejects non-JSON / arbitrary SQL payloads.
  - Verifies `format === 'barakmediq_snapshot_v1'` and recomputes/validates the SHA-256 checksum.
  - Creates an automatic pre-restore backup in `data/backups/pre_restore_*.json` before modifying data.
  - Restores rows inside a PDO transaction using parameterized `INSERT` statements.

### 2.3 Backward Compatibility (`helpers/functions.php`)
- `getSettings()` transparently decrypts `enc:v1:`-prefixed `smtp_pass` values from `settings` row `#1` so `Mailer` and existing callers continue working without modification.

---

## 3. Eight Modular Settings Sections (`public/admin/settings.php`)

1. **Store & Business Information (`section=store`)**: Business name, display name, full address, state, PIN code, country, phone, WhatsApp, email, GSTIN, Drug Licence (DL) number, currency, timezone, date format, financial year start month, and invoice prefix. Syncs core fields to legacy `settings` row `#1`.
2. **Tax & Billing Configuration (`section=tax`)**: GST enablement, default GST rate, tax calculation mode (inclusive/exclusive), CGST/SGST vs IGST interstate handling, invoice rounding, and default payment mode.
3. **Invoice & Receipt Configuration (`section=invoice`)**: Paper format, thermal printer width, header/footer toggles (GSTIN, DL, batch/expiry, customer details), footer message, and terms & conditions.
4. **Inventory Configuration (`section=inventory`)**: Low-stock threshold, expiry alert days, FEFO enforcement, block expired sales, block negative stock, near-expiry notifications, stock adjustment approval, and PO MRP auto-update.
5. **Email & Notifications (`section=email`)**: SMTP host, port, encryption, username, encrypted password (never echoed to HTML), From name/address, test email dispatch (`smtp_test`), notification toggles (low stock, expiry alerts, purchase orders, payment due), and subject template.
6. **Backup & Restore (`section=backup`)**:
   - Downloads: Full SQL Backup (`.sql`), Verifiable Snapshot (`.json`), Full Backup (DB + Uploads `.zip`).
   - Verify Backup Integrity: SHA-256 checksum verification for `.json` snapshots.
   - Safe Snapshot Restore: Arbitrary `.sql` uploads are blocked; only SHA-256 verified `barakmediq_snapshot_v1` JSON snapshots are accepted with mandatory confirmation checkbox and automatic pre-restore backup.
   - Backup & Restore History table from `backup_logs`.
7. **System & Maintenance (`section=system`)**: Maintenance mode toggle and banner message, cache clearing (`clear_cache`), environment diagnostics (PHP version, MySQL PDO status, `ZipArchive`, `OpenSSL`, disk free space), and admin password update (`password`).
8. **Integrations (`section=integrations`)**: Barcode scanner mode, UPI VPA, WhatsApp API URL & encrypted token, SMS gateway URL & encrypted API key, and accounting export format.

---

## 4. UI/UX & Theme Integration (`assets/css/erp-theme.css`)

- Added `.settings-shell`, `.settings-nav`, `.settings-nav-item`, and `.settings-panel` styles matching BarakMediQ's Navy (`#0B2545`) and Accent Blue (`#1688D4`) design tokens across Light and Dark themes.
- Responsive `@media (max-width: 992px)` collapses the left vertical navigation rail into a horizontal scrollable tab bar with zero horizontal page overflow.
- Added client-side unsaved-changes guard (`beforeunload`) on settings forms.

---

## 5. Verification Results

### 5.1 PHP Syntax Linting (`php -l`)
- `helpers/settings_helper.php`: **Passed** (0 syntax errors)
- `helpers/functions.php`: **Passed** (0 syntax errors)
- `public/admin/settings.php`: **Passed** (0 syntax errors)

### 5.2 Backend Security & Functional Tests (`test_settings_backend.php`)
All **16/16** assertions passed:
- AES-256-GCM encryption (`enc:v1:` prefix) and decryption round-trip, plus legacy plaintext passthrough.
- `bmqSaveAppSettings()` & `bmqLoadAppSettings()` round-trip; secret fields (`whatsapp_api_token`) stored encrypted in DB, masked to `''` in UI payload with `*_has_secret = true`.
- `getSettings()` transparent decryption of `enc:v1:` `smtp_pass`.
- `bmqBuildJsonSnapshot()` produces `barakmediq_snapshot_v1` JSON with valid `sha256`.
- `bmqSafeRestoreSnapshot()` rejects arbitrary SQL payloads and rejects tampered JSON with mismatched `sha256`.
- `bmqSafeRestoreSnapshot()` restores a verified snapshot cleanly and creates an automatic `data/backups/pre_restore_*.json` backup.
- `ZipArchive` extension verified available for full ZIP backups.

### 5.3 Headless Chrome UI & Security Verification (`verify_settings.mjs`)
Tested sections `store`, `email`, `backup`, `system`, and `integrations` across Light & Dark themes at `1366x900` and Mobile (`390x844`):
- `overflow: false` across all tested desktop and mobile viewports.
- `.settings-shell`, 8 `.settings-nav-item` links, and `.settings-panel` rendered cleanly.
- Zero `enc:v1:` or plaintext secret values exposed in rendered HTML/DOM (`input[type="password"]` values all empty `valLen: 0`).
