# BARAKMEDIQ — BUG FIX PRIORITY ROADMAP

**Based on:** [BARAKMEDIQ_SECOND_ROUND_COMPLETE_AUDIT_REPORT.md](file:///c:/laragon/www/pharma/BARAKMEDIQ_SECOND_ROUND_COMPLETE_AUDIT_REPORT.md)

---

## Phase 1: P0 — Critical Security Hardening
1. **Harden `software_update.php` & `restore_mysql` (`public/admin/software_update.php`, `public/admin/settings.php`)**
   - Add SHA-256 checksum/signature verification or disable ZIP code overwrite in production via a `config/app.php` constant (`ALLOW_WEB_UPDATE = false`).
   - Restrict `restore_mysql` to `INSERT`/`CREATE TABLE` for allowlisted `MySQLDB::tableSchema()` tables only.
   - **Completion Criteria:** Unverified ZIPs and non-schema SQL statements are rejected with HTTP `403`/flash error.

---

## Phase 2: P1 — Business Logic & Financial Accuracy
*Depends on: Existing `MySQLDB::transaction()` (already implemented).*

1. **Eliminate Plaintext Password Emails (`public/admin/users.php:64,75`, `public/admin/suppliers.php:37`)**
   - Generate a `password_resets` token and email a one-time "Set Your Password" link instead of cleartext passwords.
2. **Fix COGS Profit & `reports.php` Return Deductions (`public/admin/dashboard.php:36`, `public/admin/reports.php:133,142-154`)**
   - Store `purchase_price` on `sales_items` (or join `batches.purchase_price`) to compute true COGS gross profit.
   - Subtract `status = 'processed'` returns in `reports.php` Monthly Summary table, 12-month chart, and JSON fallback.
3. **Partial / Credit Payment Tracking (`helpers/MySQLDB.php`, `public/admin/sales.php`, `finalize_sale.php`, `invoice.php`)**
   - Add `paid_amount`, `due_amount`, `payment_status` (`paid` | `partial` | `due`) to `sales` and display actual status on invoices.
4. **Partial PO Receiving, `'shipped'` UI Fix & Purchase Returns (`public/admin/purchase.php`, `public/admin/returns.php`)**
   - Show Receive button for `'shipped'` POs in `purchase.php:251`; support partial `received_qty` tracking (`partial` status).
   - Block `restock=yes` on expired batches in `returns.php`; add partial-quantity sales returns.
   - **Completion Criteria:** Purchase -> Partial/Full Receive -> Sale (with Credit/Partial) -> Partial Return -> COGS Profit & Reports reconcile to the exact paisa.

---

## Phase 3: P2 — Database Constraints, Performance & Accessibility
*Depends on: Phase 2 schema additions.*

1. **Database Constraints & Historical GST (`helpers/MySQLDB.php`, `data/schema.sql`)**
   - Add `UNIQUE` indexes on `users(username)`, `users(email)`, `customers(email)`, `supplier_users(username)`, `batches(medicine_id, batch_no)`.
   - Add `sales_items.gst_percent` and pre-delete dependency checks across `sales_items`, `po_items`, and `stock_adjustments`.
2. **CSV Formula Safety & Proxy Security (`reports.php`, `ledger.php`, `helpers/functions.php`)**
   - Apply `csvSafe()` to `reports.php` and `ledger.php` exports.
   - Validate `HTTP_HOST` in `siteUrl()`, prioritize `REMOTE_ADDR` in `clientIp()`, check `HTTP_X_FORWARDED_PROTO` in `startSession()`, and call `session_regenerate_id(true)` on `SESSION_TTL` expiry.
3. **Keyboard-Accessible Searchable Select & Live `axe-core` Audit (`assets/js/app.js`)**
   - Upgrade `.srch-sel-display` to `tabindex="0"`, `role="combobox"`, `aria-expanded`, and arrow-key selection.
   - Enable Chrome remote debugging (`chrome://inspect/#remote-debugging`) and run `axe-core` + 200% zoom across Light and Dark modes on all 4 portals.
4. **Eliminate Remaining N+1s (`suppliers.php`, `returns.php`, `adjust_stock.php`, `ledger.php`)**
   - Add SQL pagination and pre-aggregated counts.

---

## Phase 4: P3 — Technical Debt & Polish
- Remove dead code (`import_medicines.php`, `attrFooter()`, `isAdmin()`, `isStaff()`), fix `ADMIN_EMAIL` in `config/app.php`, fix `amountInWords()` paise rounding, and convert `backup_mysql` to POST.
