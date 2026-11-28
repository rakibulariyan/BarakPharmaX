# BARAKMEDIQ — COMPLETE FULL-STACK WEBSITE AUDIT & IMPROVEMENT REPORT

**Application:** BarakMediQ – Pharmacy Management System (`v2.0.0`)  
**Workspace:** `c:\laragon\www\pharma`  
**Environment Observed:** PHP `8.5.6`, MySQL `8.4.3` (`drxstore`), Laragon (Windows), Mailpit (`127.0.0.1:1025` / `:8025`)  
**Audit Mode:** Read-Only Inspection & Non-Destructive Verification (No source files modified; no database records altered)

---

## 1. Executive Summary

BarakMediQ is a zero-dependency, server-rendered **Vanilla PHP + MySQL (PDO) / JSON** Pharmacy Management System featuring three distinct portals: **Admin/Staff**, **Patient/Customer**, and **Supplier**. It covers core pharmacy workflows including medicine catalog management, batch/expiry tracking, supplier purchase orders, POS billing with GST and discounts, customer returns, ledger/reporting, and local/SMTP email notifications.

While the application is functional for single-operator local use and has clean visual styling, **it is not currently production-ready** due to several **Critical** security and data-integrity flaws:

1. **Broken Admin RBAC (`helpers/functions.php:178-181`)**: `requireAdmin()` only checks whether `$_SESSION['admin_id']` is non-empty and **never checks `$_SESSION['admin_role'] === 'admin'`**. Any logged-in `staff` user can access admin-only endpoints (`users.php`, `settings.php`, `software_update.php`, `ledger.php`, `reports.php`, `suppliers.php`, `adjust_stock.php`), enabling privilege escalation, database dump/SQL execution, and arbitrary PHP file overwrite via ZIP upload.
2. **POS Price/Discount Tampering & Missing Transactions (`public/admin/finalize_sale.php`)**: `finalize_sale.php:48` trusts client-submitted `discount_amt` without server-side recalculation, `discount_pct` (`lines 51-55`) is calculated before `$inclTotal` is initialized (always evaluating to `0`), and multi-table stock/sale writes run without database transactions (`beginTransaction`/`commit`/`rollBack`), risking overselling and partial writes.
3. **Cross-Portal IDOR & Unauthenticated Enumeration**:
   - `public/admin/get_batches.php:3` has no authentication check (`requireStaff()` is missing).
   - `public/supplier/orders.php:22-49` allows any authenticated supplier to overwrite another supplier's PO item prices and status when `$po` is `null` in the `save_prices` branch.
   - `public/customer/return_request.php:10, 154-155` embeds the entire `sales_items` table (all customers' orders) into client-side JavaScript.
4. **Financial & Inventory Calculation Bugs**: `reports.php` ignores processed returns, `ledger.php` counts pending/rejected returns as debits, `dashboard.php` mixes `processed` and `pending` returns across metrics and computes cash-flow rather than COGS profit, and `batches` lacks FEFO (`expiry_date ASC`) sorting.

---

## 2. Project Architecture Overview

- **Front Controller & Routing (`index.php`)**: Single entry point `index.php?p=<route>` mapping 35+ routes to files under `public/admin/`, `public/customer/`, `public/supplier/`, and `public/auth/`. Note: `setup => setup/wizard` is mapped (`index.php:56`) and redirected to when `settings` is empty (`index.php:38`), but `public/setup/wizard.php` **does not exist** in the repository.
- **Bootstrap (`config/app.php`)**: Defines constants (`APP_NAME`, `GST_RATE`, `LOW_QTY`, `EXPIRY_DAYS`, `MAX_ATTEMPTS`, `LOCKOUT_MIN`, `SESSION_TTL`, `STAFF_ALLOWED_PAGES`), loads helpers, checks `data/` writability, and instantiates `$db` (`MySQLDB` or `JsonDB` from `data/db_config.json`).
- **Database Abstraction (`helpers/MySQLDB.php`, `helpers/JsonDB.php`)**: Dual-driver adapter sharing `table()`, `find()`, `findOne()`, `insert()`, `update()`, `updateById()`, `delete()`, `deleteById()`, `count()`, `sum()`. `MySQLDB` auto-creates/migrates tables and indexes on boot via `migrate()`.
- **Views & Assets (`views/layout_admin.php`, `views/layout_portal.php`, `assets/css/app.css`, `assets/js/app.js`)**: Pure PHP templates with inline SVGs, custom CSS variables, and Vanilla JS (no Composer, npm, jQuery, or CSS framework).
- **Mail (`helpers/Mailer.php`)**: Socket-based SMTP client with TLS/SSL/unencrypted support (supporting local Mailpit on `127.0.0.1:1025`) and PHP `mail()` fallback.
- **Architectural & Maintainability Issues**:
  - **No MVC/Service separation**: Controllers in `public/*/*.php` mix HTTP request handling, business logic, SQL/DB calls, and HTML rendering in single files (e.g., `settings.php` is 808 lines).
  - **Duplicate & dead code**: `mailWrap()` aliases `mailTemplate()`, `storeCurrency()` aliases `currencySymbol()`, currency self-healing is duplicated in `functions.php:29-37` and `MySQLDB.php:355-366`, `MySQLDB::createTables()` duplicates `migrate()`, and `public/admin/import_medicines.php` is unrouted dead code.
  - **Unused functions**: `isAdmin()` (`functions.php:199`), `isStaff()` (`functions.php:200`), `attrFooter()` (`attribution.php:79`, which also decodes to `"Vineet"` instead of `"Rakibul Ariyan"`), `JsonDB::flush()`, and `MySQLDB::flush()`.
  - **Hardcoded invalid email**: `ADMIN_EMAIL` in `config/app.php:10` is `'psRakibul Ariyan@zohomail.in'` (contains a space; fails `filter_var(..., FILTER_VALIDATE_EMAIL)`).

---

## 3. Frontend Audit (UI/UX & Responsive Design)

### A. Overall UI Design
- **Strengths**: Clean navy/purple/green portal color coding, consistent `.card`, `.btn`, `.alert`, and `.auth-card` components, and zero third-party UI bloat.
- **Issues**:
  - **Double event binding (`views/layout_admin.php:169`, `assets/js/app.js:125-126`)**: `#menuBtn` has both inline `onclick`/`ontouchend` and `addEventListener` bindings.
  - **Broken HTML / Nested Forms**:
    - `public/admin/medicines.php:317-325` nests the `sample_csv` `<form>` inside the `import_preview` `<form>`, causing browsers to strip the inner form and break "Download Sample CSV".
    - `public/admin/medicines.php:382` has a missing closing `&quot;` in `data-confirm`.
  - **JavaScript SyntaxError (`public/admin/settings.php:773-775`)**: Unescaped literal newline inside `confirm('...')` breaks `testMigration()` and `startMigration()`.
  - **Searchable Select Bug (`assets/js/app.js:79-81`)**: `loadBatches()` removes all closed `.srch-sel-panel` elements in `document`, breaking other `<select data-searchable>` instances on the page.
  - **Loading & Confirmation States**: Only `public/customer/messages.php:243-247` disables submit buttons on submit. Critical actions like submitting a return (`return_request.php:117`), saving supplier PO prices (`supplier/orders.php:188`), and marking a PO shipped (`supplier/orders.php:199`) lack confirmation prompts.

### B. Responsive Design (`assets/css/app.css`)
Only 3 breakpoints exist (`1024px`, `768px`, `480px`):
- **Desktop (`1920px`, `1440px`)**: `.page-wrap` (`line 401`) lacks `max-width`, stretching forms/tables excessively. `.stats-row` (`line 471`) uses `auto-fill` instead of `auto-fit`, leaving empty column tracks on 5-card dashboards (`customer/dashboard.php:30`, `supplier/dashboard.php:19`).
- **Tablet (`768px`)**: `.stats-row` switches to `1fr 1fr` (`line 1637`), leaving the 5th stat card orphaned at 50% width.
- **Mobile (`390px`, `360px`)**:
  - `views/layout_admin.php:167-176`: `.topbar-right` packs alerts, notification badge, `+ New Sale`, and `.user-chip` into a non-wrapping `50px` `.topbar`, crowding `.topbar-title`.
  - `public/customer/orders.php:69`: Invoice "Bill To / Payment Details" uses inline `grid-template-columns:1fr 1fr` instead of `.form-row-2`, failing to stack on mobile.
  - `public/customer/messages.php:135` & `public/supplier/contact.php:89`: Message bubbles lack `overflow-wrap: anywhere` for long filenames/URLs.
  - Mobile sidebar (`#sidebar.open`) and notification dropdown (`#notifDrop`) do not close on `Escape`, and neither `openSidebar()` nor `openModal()` locks `body` scroll.

### C. Accessibility & UX
- **WCAG Contrast Failures (`assets/css/app.css`)**: `--g5: #a8b0c0` (`line 27`) on white/`#f8f9fb` yields ~2.15:1 contrast (below 4.5:1 AA) across `.stat-lbl`, `.form-hint`, `.tbl th`, `.text-muted`, `.auth-sub`, and `.empty-state`. Sidebar muted text (`.sb-section`, `.sb-portal`, `.sb-nav a`) also has low contrast.
- **Focus & ARIA**: `.btn`, `a`, `.menu-btn`, `.modal-x`, `.alert-close`, and `.pager a` lack `:focus-visible` styles. Icon buttons (`#menuBtn`, `#notifBtn`, `.alert-close`) lack `type="button"` and `aria-label`. Custom searchable select (`assets/js/app.js:216`) uses `<div class="srch-sel-display">` without `tabindex="0"`, `role="combobox"`, or keyboard navigation.
- **Pagination Gaps**: `customer/orders.php`, `customer/return_request.php`, `supplier/orders.php`, `suppliers.php`, and `adjust_stock.php` (capped at 50) lack pagination. `batches.php:101` drops `filter_med` in pagination links.

---

## 4. Backend Audit

- **Input Handling (`helpers/functions.php:64-65`)**: `post()` and `get()` cast directly to `(string)`; array query/POST params (e.g., `?p[]=x`) trigger `Array to string conversion` warnings.
- **Error Handling**: `MySQLDB::table()`, `count()`, and `sum()` swallow exceptions and silently return `[]`/`0`/`0.0`, while `insert()`, `update()`, `delete()` let `PDOException` bubble uncaught. `config/app.php:119,127` exposes raw MySQL error messages in HTML.
- **PHP 8.5 Deprecation**: `helpers/MySQLDB.php:18` uses `PDO::MYSQL_ATTR_INIT_COMMAND`, emitting a deprecation notice on PHP 8.5.6.
- **`JsonDB` Concurrency (`helpers/JsonDB.php:21-25`)**: No `flock()` locking and writes to a fixed `.tmp` filename before `rename()`, risking data loss/corruption under concurrent requests. `JsonDB::deleteById()` and `MySQLDB::deleteById()` also have inconsistent return values when no row matches.
- **Unused `permissions` Column**: `users.permissions` (`MySQLDB.php:68`) is never read or written by `users.php` or `functions.php`.

---

## 5. Database Audit

Inspection of `drxstore` (MySQL 8.4.3, 21 tables) and `helpers/MySQLDB.php` / `data/schema.sql`:
- **Primary Keys & Indexes**: All 21 tables have `INT AUTO_INCREMENT PRIMARY KEY` and basic secondary indexes (`indexDefinitions()`).
- **Missing Foreign Keys & Referential Integrity**: `information_schema.TABLE_CONSTRAINTS` confirms **0 foreign key constraints** in the database. Deleting a medicine (`medicines.php:101` only checks `batches`, not `sales_items`/`po_items`/`stock_adjustments`), batch (`batches.php:37`), or supplier (`suppliers.php:45-49`) can leave orphaned foreign IDs.
- **Missing Unique Constraints**: No `UNIQUE` constraints on `users.username`, `users.email`, `customers.email`, `supplier_users.username`, or `(batches.medicine_id, batches.batch_no)`.
- **Missing Transaction Support**: Neither `MySQLDB` nor `JsonDB` exposes `beginTransaction()`, `commit()`, or `rollBack()`.
- **Financial Precision & Missing Columns**:
  - `sales` uses `DECIMAL(12,2)` (good), but lacks `paid_amount`, `due_amount`, and `payment_status` for credit/partial payments.
  - `sales_items` lacks `gst_percent`, forcing invoices (`invoice.php:119`, `view_invoice.php:26`) to recalculate historical GST from the *current* `medicines.gst_percent`.
  - `medicines` lacks `composition`, `strength`, `barcode`, `min_stock`, and `status`.
- **Migration Risk**: `MySQLDB::migrate()` runs `SHOW COLUMNS` / `SHOW INDEX` on all 21 tables on **every single HTTP request** (`MySQLDB::__construct`), adding overhead and risking schema lock contention in production.

---

## 6. Pharmacy Module Audit

| Module | Status | Key Verified Findings & Gaps |
| :--- | :--- | :--- |
| **1. Dashboard** (`dashboard.php`) | Partial / Buggy | Uses real DB data, but mixes `processed` + `pending` returns in Today/Month metrics (`lines 22-33`), computes cash-flow (`rev - received POs`) instead of COGS profit (`line 34`), ignores DB `settings.low_qty`/`expiry_days` in favor of constants, and executes 15+ redundant full-table loads. |
| **2. Medicine Mgmt** (`medicines.php`) | Implemented | Supports `name`, `generic_name`, `company`, `category`, `hsn_code`, `gst_percent`, `description`, `rack_location`. Missing: `composition`, `strength`, `barcode`, `min_stock`, `status`, and manual duplicate check. XLSX regex import (`lines 148-183`) breaks on empty/decimal/inline-string cells. |
| **3. Batch & Expiry** (`batches.php`, `expiry_report.php`) | Partial | Tracks `batch_no`, `mfg_date`, `expiry_date`, `quantity`, `purchase_price`, `mrp`. **No FEFO sorting** (`expiry_date ASC`) in POS/batches; allows creating already-expired batches; editing quantity does not log to `stock_adjustments`; `qty <= 0` blocked on edit. |
| **4. Inventory & Stock** (`adjust_stock.php`) | Partial | Logs to `stock_adjustments`, but lacks DB transactions/locks; logs total medicine stock in `old_qty`/`new_qty` while adjusting a single batch. No stock transfer or opening-stock workflow. |
| **5. Sales & POS** (`sales.php`, `finalize_sale.php`, `cart_*.php`) | Buggy / Unsafe | Supports medicine search, cart, batch selection, GST, discounts, Cash/UPI/Card/Cheque/Credit, and printable GST invoices. **Bugs**: client-supplied `discount_amt` trusted (`finalize_sale.php:48`), custom `discount_pct` always `0`, `$_SESSION['cart_disc']` leaks across sales, payment method read from wrong form, no barcode scan, no partial/due tracking, no sales cancellation, and `sales_history.php:26` invoice search format (`8` digits) mismatches `invNo()` (`5` digits). |
| **6. Purchase Mgmt** (`purchase.php`, `view_po.php`) | Partial | Supports PO creation, supplier price updates, shipping, and receiving into `batches` + `stock_adjustments`. **Gaps**: no partial receive (`status` becomes `'received'` immediately), overwriting existing batch MRP/cost/expiry on merge, status workflow mismatch (`purchase.php:251` omits `'shipped'`), no purchase returns, no supplier payment/balance ledger. |
| **7. Customer Mgmt** (`customers.php`, `customer/*`) | Implemented | Supports CRUD, email verification, purchase history, messaging with prescription upload, and return requests. Missing customer credit/outstanding balance tracking. |
| **8. Supplier Mgmt** (`suppliers.php`, `supplier/*`) | Implemented | Supports supplier CRUD, portal login creation (only on Add, no duplicate check), PO portal, and messaging. Missing supplier payment history and balance tracking. |
| **9. Returns Mgmt** (`returns.php`, `return_request.php`) | Partial | Supports full-item customer sales returns with proportional discount refund and stock restoration. Missing: partial-quantity returns, expired-batch restock guard, DB transactions, and purchase returns. |
| **10. Discounts** (`discounts.php`) | Partial | Supports percentage and fixed invoice-level discounts. `min_amount` is stored but **never enforced** in POS. No product-level discounts or discount limits. |
| **11. Reports & Ledger** (`reports.php`, `ledger.php`) | Buggy | `reports.php` ignores all returns in revenue/GST totals. `ledger.php` counts pending/rejected returns as debits and `credit` sales as immediate income. |
| **12. Users & Auth** (`users.php`, `auth/*`) | Broken RBAC | Admin, Staff, Supplier, Patient logins + Brute-force lockout + Forgot/Reset Password (with Mailpit). `requireAdmin()` fails to check `admin_role === 'admin'`; `permissions` column unused. |

---

## 7. Authentication & Authorization Audit

- **Broken Admin RBAC (`helpers/functions.php:178-181`)**: `requireAdmin()` checks `empty($_SESSION['admin_id'])` only—not `$_SESSION['admin_role'] === 'admin'`. Staff users can access `users.php`, `settings.php`, `software_update.php`, `reports.php`, `ledger.php`, `discounts.php`, `suppliers.php`, and `adjust_stock.php`.
- **Missing Auth (`public/admin/get_batches.php:3`)**: No `requireStaff()` or `requireAdmin()` check.
- **Session Fixation on Expiry (`helpers/functions.php:169-174`)**: Expired sessions call `session_destroy()` and `startSession()` without `session_regenerate_id(true)`.
- **HTTPS Cookie Flag (`helpers/functions.php:152`)**: Does not check `HTTP_X_FORWARDED_PROTO`, leaving `secure` cookie flag `false` behind TLS proxies.
- **IP Spoofing (`helpers/functions.php:122-128`)**: `clientIp()` trusts `HTTP_X_FORWARDED_FOR` / `HTTP_CLIENT_IP`, allowing attackers to bypass `isLockedOut()`.

---

## 8. Security Audit (OWASP)

1. **Broken Access Control / IDOR (Critical)**:
   - `requireAdmin()` allows `staff` role (`helpers/functions.php:178-181`).
   - `public/supplier/orders.php:22-49` allows supplier A to overwrite supplier B's PO prices/status.
   - `public/customer/return_request.php:10, 154-155` leaks all customers' `sales_items` in HTML JS.
   - `public/admin/get_batches.php:3` is unauthenticated.
2. **Arbitrary SQL & RCE Vectors (Critical)**:
   - `public/admin/settings.php:269-481` (`restore_mysql`) executes arbitrary SQL statements from uploaded `.sql` files.
   - `public/admin/software_update.php` overwrites core PHP files from an uploaded ZIP without signature verification (exposed to staff via broken `requireAdmin()`).
   - `helpers/MySQLDB.php` interpolates table/column names directly inside backticks without allowlisting.
3. **CSRF on State-Changing GET Endpoints (High)**:
   - Delete/toggle/reject/backup actions via GET in `medicines.php:99`, `batches.php:37`, `customers.php:19-20`, `discounts.php:16-17`, `returns.php:15-26`, `users.php:153-200`, `cart_remove.php:4-5`, `cart_clear.php:4`, and `settings.php:159`.
4. **XSS & Formula Injection (High/Medium)**:
   - Stored DOM XSS in `purchase.php:411`, `returns.php:468,510`, `return_request.php:170`, `software_update.php:412`, `invoice.php:150`, `view_invoice.php:159`.
   - Unescaped HTML in emails (`register.php:31`, `resend_verify.php:23`, `suppliers.php:37`, `purchase.php:20`, `functions.php:221,310`).
   - CSV/XLS formula injection (`=`, `+`, `-`, `@`) in `medicines.php`, `expiry_report.php`, `reports.php`, `ledger.php`.
5. **File Upload & Direct Access Risks (High)**:
   - `public/customer/messages.php:33-81`: Extension-only upload check (no `finfo_file`/magic-byte check), `webp` mismatch with `serve_file.php`, filename collisions within the same second.
   - `serve_file.php:30-43`: Serves inline without `X-Content-Type-Options: nosniff`.
   - `.htaccess`: Uses Apache 2.2 `Order allow,deny`, `RewriteBase /` (breaks in subdirectories), does not block extensionless dotfiles (`data/.attr_marker`) or `public/` direct access, and provides zero protection on Nginx/PHP built-in servers (`data/db_config.json` exposure risk).
6. **Sensitive Data in Emails & SSRF**:
   - Plaintext passwords emailed in `users.php:64,75` and `suppliers.php:37`.
   - SSRF/port probing via `settings.php:73-81` (`test_migration`).
   - Host header injection in `siteUrl()` (`functions.php:279`).

---

## 9. Performance Audit

- **Full-Table Scans in `MySQLDB` (`helpers/MySQLDB.php:434-470`)**: `find()`, `findOne()`, `delete()`, and callable `count()`/`sum()` load entire tables via `SELECT *` into PHP memory.
- **N+1 Query Hotspots**:
  - `dashboard.php`: 7 `sales` scans for the 7-day chart (`lines 53-57`), 8 `sales_items` scans for recent sales (`line 205`), 7 `batches` loads, 5 `purchase_orders` loads.
  - `medicines.php:370`: 25 `sum('batches')` scans per page.
  - `suppliers.php:133-134`: 2 `count()` scans per supplier.
  - `customer/orders.php:153`: 1 `count('sales_items')` per order.
  - `returns.php` & `customers.php`: N+1 lookups inside loops.
- **Per-Request Schema Migration (`MySQLDB::__construct`)**: Executes `CREATE TABLE IF NOT EXISTS`, `SHOW COLUMNS`, and `SHOW INDEX` across all 21 tables on every request.
- **Frontend Payloads**: `purchase.php:362-376` and `return_request.php:154` serialize entire tables into inline `<script>` tags.
- **No Server-Side Caching**: `getSettings()` caches per-request statically, but `dashboard.php` and `layout_admin.php` re-query `batches` multiple times per request.

---

## 10. Functional Testing Results (Observed & Read-Only)

> **Rule Compliance**: Only read-only environment/DB checks and previously executed email tests were run. No destructive mutations or dummy data were created.

| Workflow / Check | Tested? | Result / Finding |
| :--- | :--- | :--- |
| **Environment & DB Connectivity** | Executed (Read-Only) | PHP `8.5.6`, MySQL `8.4.3` (`drxstore`), 21 tables present, `0` negative batches, `0` orphan records, `0` FK constraints. |
| **Mailpit Integration & `sendMail()`** | Executed | Confirmed Mailpit listening on `127.0.0.1:1025` & `:8025`; `sendMail()` delivered test message (`Mailpit total messages: 1`). |
| **Setup Wizard (`p=setup`)** | Inspected | **Missing**: `public/setup/wizard.php` does not exist on disk. |
| **Admin Login/Logout, Medicine/Batch CRUD, Opening Stock, Purchase->Receive->Sale->Return->Reports** | **Not Executed** (Code-Audited Only) | Could not execute live mutating E2E tests under read-only audit rules. Code inspection identified critical defects in `finalize_sale.php` (discount tampering, missing transactions), `purchase.php` (no partial receive, `'shipped'` button missing), `reports.php` (ignores returns), and `ledger.php` (counts pending returns). |

---

## 11. Critical Bugs Summary

1. `requireAdmin()` does not check `$_SESSION['admin_role'] === 'admin'` (`helpers/functions.php:178-181`).
2. `finalize_sale.php:48` trusts client `discount_amt`; `discount_pct` (`lines 51-55`) computes `$discAmt` before `$inclTotal` is set.
3. `finalize_sale.php:63-67` reads payment method from the wrong form/cart item, and `$_SESSION['cart_disc']` leaks to the next sale.
4. `public/supplier/orders.php:22-49` allows cross-supplier PO price/status modification (`save_prices` missing `if ($po)`).
5. `public/customer/return_request.php:10,154` leaks all customers' `sales_items` in HTML JS.
6. `public/admin/get_batches.php:3` lacks authentication.
7. `public/admin/settings.php:773-775` has a JS `SyntaxError` breaking migration buttons.
8. `public/admin/medicines.php:317-325` nests `<form>` tags, breaking Sample CSV download.
9. `reports.php` ignores returns; `ledger.php` includes pending/rejected returns; `dashboard.php` mixes `pending` and `processed` returns.
10. `public/setup/wizard.php` is missing despite being routed in `index.php:38,56`.

---

## 12. Missing Features

- **Database transactions** (`beginTransaction`/`commit`/`rollBack`) for POS sales, stock adjustments, PO receiving, and returns.
- **FEFO (First Expiry, First Out)** batch ordering in POS and batch selection.
- **Partial PO receiving** and **Purchase Returns** to suppliers.
- **Partial/Credit payment tracking** (`paid_amount`, `due_amount`, `payment_status`) and customer/supplier ledger balances.
- **Barcode/SKU** support, **composition/strength**, **per-medicine min stock**, and **medicine active/inactive status**.
- **Partial-quantity sales returns** and **sales cancellation**.
- **Granular Staff RBAC** utilizing the existing `users.permissions` column.
- **Setup Wizard** (`public/setup/wizard.php`).

---

## 13. UI/UX Improvement Recommendations

- Add `max-width: 1440px; margin: 0 auto;` to `.page-wrap`, switch `.stats-row` to `auto-fit`, and add `.topbar` wrapping/compactness at `360px`–`390px`.
- Darken `--g5` (e.g., to `#5c6475`) and sidebar muted text to meet WCAG AA 4.5:1 contrast; add `:focus-visible` outlines and `aria-label`/`for` attributes.
- Fix `#menuBtn` double-binding, close sidebar/notifications on `Escape`, and scope `.srch-sel-panel` cleanup in `loadBatches()` to the target select only.
- Add `data-confirm` prompts and submit-button loading states to critical forms (`return_request.php`, `supplier/orders.php`, `finalize_sale.php`), and paginate `customer/orders.php`, `suppliers.php`, and `adjust_stock.php`.

---

## 14. Database Improvement Recommendations

- Add `beginTransaction()` / `commit()` / `rollBack()` to `MySQLDB` and wrap multi-table writes (`finalize_sale.php`, `returns.php`, `purchase.php`, `adjust_stock.php`) with `SELECT ... FOR UPDATE`.
- Add `UNIQUE` indexes on `users(username)`, `users(email)`, `customers(email)`, `supplier_users(username)`, and `batches(medicine_id, batch_no)`.
- Add foreign key constraints (or strict pre-delete dependency checks across `sales_items`, `po_items`, `stock_adjustments`, `batches`).
- Add `sales_items.gst_percent`, `sales.paid_amount`/`due_amount`/`payment_status`, and `medicines.barcode`/`composition`/`strength`/`min_stock`/`status`.
- Move `MySQLDB::migrate()` behind a version/schema flag or CLI/admin trigger instead of running `SHOW COLUMNS`/`SHOW INDEX` on every request.

---

## 15. Technical Debt

- Monolithic page scripts mixing SQL, business logic, and HTML.
- Dual `MySQLDB`/`JsonDB` maintenance burden with behavioral drift (`deleteById`, `sanitize`, no `flock` in `JsonDB`).
- `MySQLDB::find()`/`findOne()`/`delete()` doing `SELECT *` table scans despite the class docblock claiming SQL-level optimization.
- Deprecated Apache 2.2 `.htaccess` directives, PHP 8.5 `PDO::MYSQL_ATTR_INIT_COMMAND` deprecation, and `attribution.php` disk I/O on every request.

---

## 16. Summary Issues Table

| Issue | Category | Severity | Priority | File/Module | Recommendation |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `requireAdmin()` ignores `admin_role` | Security / Auth | Critical | P0 | `helpers/functions.php:178-181` | Enforce `$_SESSION['admin_role'] === 'admin'` and implement `users.permissions`. |
| Client `discount_amt` trusted & `discount_pct` broken | Security / POS | Critical | P0 | `public/admin/finalize_sale.php:48-55` | Recalculate all discounts server-side from `discounts` table after `$inclTotal` is computed; enforce `min_amount`. |
| No DB transactions on POS/Stock/PO/Returns | DB / Integrity | Critical | P0 | `helpers/MySQLDB.php`, `finalize_sale.php`, `adjust_stock.php`, `returns.php` | Add `beginTransaction`/`commit`/`rollBack` and `SELECT ... FOR UPDATE` locks. |
| Supplier IDOR on `save_prices` | Security / IDOR | Critical | P0 | `public/supplier/orders.php:22-49` | Check `if ($po && ...)` before updating `po_items` and `purchase_orders`. |
| Unauthenticated batch enumeration | Security / Auth | High | P0 | `public/admin/get_batches.php:3` | Add `requireStaff();` at top of file. |
| Cross-customer `sales_items` leak & DOM XSS | Security / IDOR | High | P0 | `public/customer/return_request.php:10,154,170` | Filter `$allItems` by `$myOrders` server-side and escape `m.name` in JS. |
| Arbitrary SQL restore & ZIP code overwrite | Security / RCE | High | P1 | `public/admin/settings.php`, `software_update.php` | Restrict to verified `admin`, validate SQL/ZIP signatures, and remove SSRF `test_migration` exposure. |
| State-changing GET endpoints without CSRF | Security / CSRF | High | P1 | `medicines.php`, `batches.php`, `users.php`, `discounts.php`, `customers.php`, `returns.php` | Convert delete/toggle/backup actions to POST forms with `verifyCsrf()`. |
| Stored DOM XSS in modals & invoices | Security / XSS | High | P1 | `purchase.php:411`, `returns.php:468,510`, `invoice.php:150`, `view_invoice.php:159` | Escape all dynamic values in JS `innerHTML` and HTML/email templates via `e()`. |
| `MySQLDB` identifier interpolation & full scans | DB / Performance | High | P1 | `helpers/MySQLDB.php:372-470` | Allowlist table/column names against `tableSchema()` and add `WHERE`/`LIMIT` SQL support. |
| Financial bugs in Dashboard, Reports & Ledger | Business Logic | High | P1 | `dashboard.php`, `reports.php`, `ledger.php` | Exclude pending/rejected returns from reports/ledger; compute COGS profit; align `invNo()` search digits. |
| Weak prescription upload validation & `.htaccess` | Security / Files | High | P1 | `public/customer/messages.php`, `serve_file.php`, `.htaccess` | Validate MIME via `finfo_file()`, add `nosniff`, upgrade `.htaccess` to Apache 2.4, block `data/` on Nginx. |
| Missing FEFO sorting & expired batch guard | Pharmacy Logic | Medium | P1 | `get_batches.php`, `batches.php` | Sort available batches by `expiry_date ASC`; block creating expired batches; log `batches.php` qty edits. |
| Nested `<form>` & JS `SyntaxError` | Frontend Bugs | Medium | P1 | `medicines.php:317-325`, `settings.php:773-775` | Separate nested forms and escape `\n` in JS `confirm()`. |
| `JsonDB` lacks `flock()` | Reliability | Medium | P2 | `helpers/JsonDB.php:21-25` | Add `LOCK_EX` and unique temp filenames, or deprecate JSON driver in production. |
| Low WCAG contrast, missing ARIA & mobile crowding | UI/UX | Medium | P2 | `assets/css/app.css`, `views/layout_*.php` | Darken `--g5`, add `:focus-visible` and `aria-label`, fix mobile topbar & `auto-fit` grids. |
| Missing Setup Wizard (`public/setup/wizard.php`) | Completeness | Medium | P2 | `index.php:38,56` | Implement `public/setup/wizard.php` or remove dead route/redirect. |
| CSV formula injection & plaintext password emails | Security | Medium | P2 | `medicines.php`, `reports.php`, `ledger.php`, `users.php`, `suppliers.php` | Prefix `=+-@` cells with `'` on export; send reset links instead of plaintext passwords. |

---

## 17. Prioritized Development Roadmap

1. **P0 — Immediate Hotfixes (Before Any Live Use)**:
   - Fix `requireAdmin()` role check in `helpers/functions.php`.
   - Fix `finalize_sale.php` server-side discount calculation, payment form mismatch, and `$_SESSION['cart_disc']` cleanup.
   - Add `requireStaff()` to `get_batches.php`, `if ($po)` check to `supplier/orders.php`, and filter `sales_items` in `customer/return_request.php`.
   - Wrap POS, returns, stock adjustments, and PO receiving in `MySQLDB` transactions with `FOR UPDATE`.
2. **P1 — Pre-Production Hardening**:
   - Convert all GET state-changing actions to CSRF-protected POSTs; escape all DOM/HTML/email XSS vectors; add `finfo_file` upload validation and `nosniff`.
   - Fix `dashboard.php`, `reports.php`, and `ledger.php` return/profit math; fix `medicines.php` nested form and `settings.php` JS syntax error.
   - Add FEFO sorting (`expiry_date ASC`) and allowlist SQL identifiers in `MySQLDB`.
3. **P2 — Quality, Performance & UX Polish**:
   - Eliminate N+1 queries on Dashboard/Medicines/Suppliers/Orders; gate `MySQLDB::migrate()` behind a schema version check.
   - Fix WCAG contrast, `:focus-visible`, ARIA labels, and 360px/768px/1920px responsive issues.
   - Add `UNIQUE` constraints, pre-delete dependency checks, and `public/setup/wizard.php`.
4. **P3 — Future Enhancements**:
   - Barcode scanner input, partial PO receiving & purchase returns, partial-qty sales returns, customer/supplier credit ledgers, and granular `users.permissions` UI.

---

## 18. Overall Scorecard & Final Recommendations

| Dimension | Score (/100) | Evidence & Limitations |
| :--- | :---: | :--- |
| **Frontend UI/UX** | **64 / 100** | Clean visual theme and mobile table wrappers, lowered by WCAG contrast failures (`--g5`), missing `:focus-visible`/ARIA, mobile topbar crowding, nested `<form>`, and JS `SyntaxError`. |
| **Backend Architecture** | **52 / 100** | Simple zero-dependency routing and dual DB abstraction, lowered by monolithic files, missing transactions, `requireAdmin()` RBAC bug, duplicate/dead code, and missing `setup/wizard.php`. |
| **Database Design** | **58 / 100** | Clean core tables and `DECIMAL(12,2)` money columns, lowered by 0 foreign keys, missing `UNIQUE` constraints, missing `sales_items.gst_percent`/credit columns, and full-table scans in `MySQLDB`. |
| **Security** | **38 / 100** | Uses `bcrypt`, `htmlspecialchars`, and POST CSRF tokens, but critically undermined by broken `requireAdmin()`, client-trusted POS discounts, supplier/customer IDORs, unauthenticated `get_batches.php`, GET deletes, and arbitrary SQL/ZIP endpoints. |
| **Pharmacy Functionality** | **66 / 100** | Covers core catalog, batch, POS, PO, returns, and 3 portals, lowered by missing FEFO, broken custom discounts, no partial PO/return qty, and inaccurate profit/return reporting. |
| **Performance** | **55 / 100** | Lightweight assets and SQL aggregation in `reports.php`, lowered by `SELECT *` full-table scans in `MySQLDB`, N+1 loops on Dashboard/Medicines/Suppliers, and per-request schema migration. |
| **Maintainability** | **54 / 100** | Readable procedural PHP, lowered by lack of separation of concerns, `JsonDB`/`MySQLDB` drift, unused functions, and inline JS/HTML mixing. |
| **Production Readiness** | **40 / 100** | Suitable for local single-user testing (with Mailpit), **not ready for multi-user or public production** until P0/P1 security, RBAC, and transaction fixes are applied. |

*Limitation note: Functional tests of mutating flows (POS checkout, PO receiving, returns) were evaluated via static code inspection only, per the read-only audit constraint.*

### Next Step
Please review this report. Once you approve which priority tier (**P0**, **P1**, **P2**) you would like to tackle first, we can begin implementing the fixes incrementally without disrupting your working local setup.
