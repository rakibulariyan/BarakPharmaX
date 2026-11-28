# BARAKMEDIQ — P0 CRITICAL SECURITY REMEDIATION REPORT

**Application:** BarakMediQ – Pharmacy Management System (`v2.0.0`)  
**Workspace:** `c:\laragon\www\pharma`  
**Scope:** Phase 1 — P0 Critical Security Remediation Only (Database Restore & Software Update ZIP Vulnerabilities + Activity Logging)

---

## 1. Vulnerabilities Identified & Root Causes

1. **Arbitrary SQL Execution via Web Database Restore (`public/admin/settings.php`)**
   - **Root Cause:** `restore_mysql` parsed uploaded `.sql` files and executed statements via `$pdo->exec($trimmed)`. Even with a keyword denylist, relying on denylists and permitting arbitrary `CREATE`/`INSERT` SQL from a web upload exposes the database if an admin session is compromised.
2. **Unsigned PHP Code Overwrite via Web Software Update (`public/admin/software_update.php`)**
   - **Root Cause:** `software_update.php` extracted uploaded `.zip` archives and copied `.php` files over `ROOT` without cryptographic signature verification against a trusted server-side public key, allowing arbitrary PHP code execution if an admin session is compromised.
3. **Database Error Detail Disclosure (`config/app.php`)**
   - **Root Cause:** `_drxFatalError()` rendered raw `$ex->getMessage()` strings in HTML on MySQL connection failures.

---

## 2. Backup Information

- **Backup Directory:** `backups\pre_p0_remediation_20261128_210145\`
- **Contents:** Full SQL dump (`drxstore_backup.sql`) and original copies of `config/app.php`, `helpers/functions.php`, `helpers/MySQLDB.php`, `data/schema.sql`, `public/admin/settings.php`, and `public/admin/software_update.php`.

---

## 3. Files Modified

| File | Security Measures Implemented |
| :--- | :--- |
| [config/app.php](file:///c:/laragon/www/pharma/config/app.php) | Added `ALLOW_DB_RESTORE` (`false`), `ALLOW_WEB_UPDATE` (`false`), and `UPDATE_SIGNING_PUBKEY_PATH` (`''`). Logged raw MySQL connection errors via `error_log()` instead of displaying them in `_drxFatalError()`. |
| [helpers/MySQLDB.php](file:///c:/laragon/www/pharma/helpers/MySQLDB.php) & [schema.sql](file:///c:/laragon/www/pharma/data/schema.sql) | Added `activity_logs` table (`user_id`, `role`, `action`, `status`, `details`, `ip`, `created_at`) and `idx_action_created` index; bumped migration marker to `.schema_v3`. |
| [helpers/functions.php](file:///c:/laragon/www/pharma/helpers/functions.php) | Added `logSecurityEvent(string $action, string $status, string $details = '')` to record security-sensitive actions without logging passwords, credentials, or secrets. |
| [public/admin/settings.php](file:///c:/laragon/www/pharma/public/admin/settings.php) | Removed arbitrary `$pdo->exec($trimmed)` restore path; gated `restore_mysql` behind `ALLOW_DB_RESTORE` (`false`), `requireAdmin()`, and `verifyCsrf()`; logged all `db_restore` and `db_backup` events to `activity_logs`; updated UI to instruct admins to restore via `phpMyAdmin` or `mysql` CLI. |
| [public/admin/software_update.php](file:///c:/laragon/www/pharma/public/admin/software_update.php) | Gated `upload_update` and `apply_update` behind `isWebUpdateEnabled()` (`ALLOW_WEB_UPDATE === true` + server-side `UPDATE_SIGNING_PUBKEY_PATH`) and `verifyCsrf()`; implemented `verifySignedUpdatePackage()` using `openssl_verify()` (`OPENSSL_ALGO_SHA256`) on `manifest.json` + `manifest.sig` against the server-side public key, SHA-256 verification of every file, strict approved-directory allowlisting (`assets/`, `config/`, `helpers/`, `public/`, `views/`, `index.php`, `.htaccess`), and `activity_logs` auditing. |

---

## 4. Temporarily Disabled Functionality

1. **Web-Based SQL Database Restore (`ALLOW_DB_RESTORE = false`):** Disabled in `settings.php` until a cryptographically signed, schema-verified restore pipeline is introduced. Database **Backup Download** (`backup_mysql`) remains enabled for admins and is logged to `activity_logs`.
2. **Web-Based ZIP Software Updates (`ALLOW_WEB_UPDATE = false`):** Disabled in `software_update.php` because no trusted update signing infrastructure/public key is currently configured on the server.

---

## 5. Tests Executed & Results

| # | Test Case | Result | Notes |
| :--- | :--- | :--- | :--- |
| 1 | `ALLOW_DB_RESTORE` is `false` by default | **PASS** | Verified in `p0_remediation_verify.php`. |
| 2 | `ALLOW_WEB_UPDATE` is `false` by default | **PASS** | Verified in `p0_remediation_verify.php`. |
| 3 | Arbitrary SQL execution path removed from `settings.php` | **PASS** | Verified `$pdo->exec($trimmed)` removed and `db_restore` logged as `blocked`. |
| 4 | `activity_logs` table created & `logSecurityEvent()` inserts | **PASS** | Tested inside rolled-back transaction in `drxstore`. |
| 5 | `software_update.php` enforces `isWebUpdateEnabled()`, `verifyCsrf()`, `openssl_verify()` | **PASS** | Verified in `p0_remediation_verify.php`. |
| 6 | Malformed ZIP rejected | **PASS** | `ZipArchive::open()` rejected invalid ZIP payload. |
| 7 | ZIP path traversal (`../evil.php`) rejected | **PASS** | Traversal entry detected and rejected. |
| 8 | Unauthenticated access to `?p=sw_update` and `?p=settings` | **PASS** | Live HTTP returned `302 -> index.php?p=login`. |
| 9 | Ephemeral OpenSSL keypair sign/verify + tamper test | **NOT TESTED** | `openssl_pkey_new()` returned `false` in Windows CLI without `OPENSSL_CONF` configured. |
| 10 | Authenticated `staff` vs `admin` live POST with invalid CSRF | **NOT TESTED** | Code-verified (`requireAdmin()` + `verifyCsrf()`); not executed via authenticated browser session. |

---

## 6. Deployment Requirements & Remaining Risks

- **Deployment Procedure (Until Signing Infrastructure Exists):** Deploy code updates exclusively via **Git** (`git pull`) or **SFTP/SSH** after backing up `drxstore` and application files. Keep `ALLOW_DB_RESTORE = false` and `ALLOW_WEB_UPDATE = false` in production.
- **Database Restore Procedure:** Download `.sql` backups from `Settings -> Download Full Backup (.sql)` and restore via **phpMyAdmin** or **`mysql` CLI** (`mysql -u <user> -p drxstore < backup.sql`).
- **Remaining P1/P2/P3 Risks:** P1 business logic items (COGS profit, `reports.php` JSON/summary return deductions, partial/credit payments, partial PO/return quantities, plaintext credential emails) remain deferred until your approval of Phase 2.
