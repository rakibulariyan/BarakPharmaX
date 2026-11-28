# BARAKMEDIQ — P0 SECURITY & DATA INTEGRITY IMPLEMENTATION REPORT

**Application:** BarakMediQ – Pharmacy Management System (`v2.0.0`)  
**Workspace:** `c:\laragon\www\pharma`  
**Backup Snapshot:** `backups\pre_p0_20261128_200422\` (includes `drxstore_backup.sql` and all original target PHP files)  
**Scope:** Phase 1 & Phase 2 P0 Security and Data Integrity Fixes Only (No P1 or UI redesign changes)

---

## 1. Files Modified

| File | Summary of Changes |
| :--- | :--- |
| [helpers/functions.php](file:///c:/laragon/www/pharma/helpers/functions.php) | Enforced `$_SESSION['admin_role'] === 'admin'` inside `requireAdmin()` (redirects non-admin staff to `index.php?p=dashboard` with a flash error). |
| [helpers/MySQLDB.php](file:///c:/laragon/www/pharma/helpers/MySQLDB.php) | Added `beginTransaction()`, `commit()`, `rollBack()`, `inTransaction()`, `transaction(callable $fn)`, and `lockForUpdate(string $t, int $id)` (`SELECT ... FOR UPDATE` with table allowlisting). Updated `PDO::MYSQL_ATTR_INIT_COMMAND` for PHP 8.5 compatibility. |
| [public/admin/get_batches.php](file:///c:/laragon/www/pharma/public/admin/get_batches.php) | Replaced `startSession()` with `requireStaff()`, and sorted available batches by `expiry_date ASC` (FEFO). |
| [public/admin/cart_add.php](file:///c:/laragon/www/pharma/public/admin/cart_add.php) | Added strict check `(int)$b['medicine_id'] === $mid` when loading a batch so mismatched `medicine_id`/`batch_id` pairs are rejected. |
| [public/admin/sales.php](file:///c:/laragon/www/pharma/public/admin/sales.php) | Moved the Payment Method selector (`payment_method`, `upi_ref`, `cheque_no`, `cheque_bank`, `cheque_date`) into the `index.php?p=finalize` form and removed the client-supplied `discount_amt` hidden field. |
| [public/admin/finalize_sale.php](file:///c:/laragon/www/pharma/public/admin/finalize_sale.php) | Rewrote checkout to run inside `$db->transaction(...)` with `lockForUpdate('batches', $bid)`, aggregate quantities per batch, verify `medicine_id` and `expiry_date`, recalculate `mrp`/`price`/GST/`discount_amt` (`discounts` table + `min_amount` + `discount_pct`) server-side, validate `payment_method`, and clear `$_SESSION['cart_disc']` and `$_SESSION['cart_disc_name']` after sale completion. |
| [public/admin/adjust_stock.php](file:///c:/laragon/www/pharma/public/admin/adjust_stock.php) | Wrapped batch lookup (`lockForUpdate`), quantity validation, `batches` update, and `stock_adjustments` insert inside `$db->transaction(...)`. |
| [public/admin/returns.php](file:///c:/laragon/www/pharma/public/admin/returns.php) | Wrapped return creation/update, `return_items` inserts, `batches` stock restoration (`lockForUpdate`), and `stock_adjustments` inserts inside `$db->transaction(...)`. |
| [public/admin/purchase.php](file:///c:/laragon/www/pharma/public/admin/purchase.php) | Wrapped `receive_po` (`lockForUpdate` on `purchase_orders` and existing `batches`, `batches` insert/update, `stock_adjustments` insert, `po_items` update) inside `$db->transaction(...)`. |
| [public/admin/settings.php](file:///c:/laragon/www/pharma/public/admin/settings.php) | Added a 20 MB upload limit and statement denylist (`GRANT`, `REVOKE`, `CREATE/DROP/ALTER USER`, `SET GLOBAL`, `CREATE FUNCTION/PROCEDURE/TRIGGER`, `INTO OUTFILE/DUMPFILE`, `LOAD_FILE`) in `restore_mysql`. |
| [public/admin/software_update.php](file:///c:/laragon/www/pharma/public/admin/software_update.php) | Added 50 MB ZIP size limit, 1,000-entry limit, and symlink rejection (`0xA000`) in `extractUpdateZip()`. |
| [public/supplier/orders.php](file:///c:/laragon/www/pharma/public/supplier/orders.php) | Added `if (!$po)` guard immediately after fetching the supplier-scoped PO, and enforced `supplier_id === $supId` on `purchase_orders` updates. |
| [public/customer/return_request.php](file:///c:/laragon/www/pharma/public/customer/return_request.php) | Filtered `$allItems` to only `sales_items` belonging to `$myOrderIds` (preventing cross-customer order leakage in `custItems` JS) and escaped `m.name` in `innerHTML`. |

---

## 2. Database Changes

- **Schema changes:** None required for P0 (all existing tables and columns in `drxstore` were preserved).
- **Backup created:** Full SQL dump saved to `backups\pre_p0_20261128_200422\drxstore_backup.sql` (19,746 bytes) before any edits or tests.
- **Data integrity:** No existing records were deleted or modified. Transaction/locking tests either rolled back automatically or performed read-only `FOR UPDATE` locks.

---

## 3. Security Fixes

1. **Admin RBAC Enforcement:** `requireAdmin()` now strictly requires `$_SESSION['admin_role'] === 'admin'`, blocking `staff` users from `users.php`, `settings.php`, `software_update.php`, `reports.php`, `ledger.php`, `discounts.php`, `suppliers.php`, and `adjust_stock.php`.
2. **Supplier IDOR Closed:** `public/supplier/orders.php` rejects any POST where `po_id` does not belong to the authenticated supplier's `supplier_id` before `save_prices` can execute.
3. **Customer Data Leakage & DOM XSS Closed:** `public/customer/return_request.php` no longer serializes other customers' `sales_items` into HTML/JS, and escapes medicine names before inserting into `innerHTML`.
4. **Batch API Authentication:** `public/admin/get_batches.php` now requires `requireStaff()`, returning HTTP `302` to `index.php?p=login` for unauthenticated requests.
5. **Database Restore & Software Update Hardening:** Both endpoints are now strictly restricted to verified `admin` sessions, `restore_mysql` enforces a 20 MB limit and blocks privilege/file/routine SQL statements, and `software_update.php` enforces a 50 MB / 1,000-file limit and rejects ZIP symlinks.

---

## 4. Business Logic Fixes

1. **POS Server-Side Price, GST & Discount Recalculation:** `finalize_sale.php` ignores client-supplied `discount_amt`, locks all cart batches `FOR UPDATE`, verifies `medicine_id` and `expiry_date`, recalculates `mrp`, `price`, `sub`, `gst_amount`, `discounts` table values (with `min_amount` enforcement), and `discount_pct` (after `$inclTotal` is computed).
2. **Payment Method Handling:** Payment inputs (`payment_method`, `upi_ref`, `cheque_no`, `cheque_bank`, `cheque_date`) now live inside the `index.php?p=finalize` form in `sales.php` and are validated against `['cash','upi','cheque','card','credit']` in `finalize_sale.php`.
3. **Session Discount Isolation:** `$_SESSION['cart_disc']` and `$_SESSION['cart_disc_name']` are now unset alongside `$_SESSION['cart_cust']` after sale finalization.
4. **Atomic Transactions & Stock Concurrency Protection:** `MySQLDB::transaction()` + `lockForUpdate('batches', ...)` now protect POS checkout (`finalize_sale.php`), manual stock adjustments (`adjust_stock.php`), sales returns (`returns.php`), and PO receiving (`purchase.php`).

---

## 5. Tests Executed

1. **PHP Syntax Verification (`php -l`)** across all 13 modified PHP files.
2. **Automated Verification Script (`p0_verify.php`)** testing:
   - `MySQLDB::transaction()` rollback on simulated mid-transaction `RuntimeException` (verifying `stock_adjustments` row count remained identical before and after).
   - `MySQLDB::lockForUpdate('batches', 1)` inside an active transaction.
   - Code/runtime assertions for `requireAdmin()` role check, `get_batches.php` `requireStaff()`, `supplier/orders.php` `if (!$po)` guard, `customer/return_request.php` `$myOrderIds` filtering, `finalize_sale.php` server-side discount/session/transaction logic, `sales.php` finalize form payment inputs, and `settings.php` / `software_update.php` hardening.
3. **Live HTTP Endpoint Checks (`curl.exe` against `http://localhost/pharma/index.php`)**:
   - Unauthenticated `GET ?p=get_batches&mid=1`
   - Unauthenticated `GET ?p=users`
   - Unauthenticated `GET ?p=settings`

---

## 6. Passed Tests

- `php -l` passed with `0` syntax errors on all 13 modified files.
- `1_transaction_rollback_after_failure`: **PASS** (simulated exception rolled back `stock_adjustments` insert; row count unchanged).
- `2_select_for_update_lock`: **PASS** (`lockForUpdate('batches', 1)` succeeded inside transaction).
- `3_requireAdmin_role_check`: **PASS**
- `4_get_batches_requires_staff`: **PASS** (and live HTTP check returned `302 -> http://localhost/pharma/index.php?p=login`).
- `5_supplier_orders_idor_guard`: **PASS**
- `6_customer_return_request_filter`: **PASS**
- `7_pos_server_discount_recalc`: **PASS**
- `8_pos_session_discount_unset`: **PASS**
- `9_pos_transaction_and_for_update`: **PASS**
- `10_pos_payment_in_finalize_form`: **PASS**
- `11_restore_mysql_hardened`: **PASS**
- `12_software_update_hardened`: **PASS**
- Live HTTP unauthenticated checks on `?p=users` and `?p=settings`: **PASS** (`HTTP 302 -> index.php?p=login`).

---

## 7. Failed Tests & Untested Workflows

- **Failed Tests:** None among the executed tests.
- **Not Executed Live (Authenticated Browser E2E):** Interactive authenticated browser flows (logging in as `staff` vs `admin`, submitting a live POS sale with `credit`/UPI/discount, simulating two simultaneous HTTP requests racing on `finalize_sale.php`, and live supplier/customer portal form submissions) were not executed via browser to avoid mutating production database records. These paths were verified via static inspection and transaction/lock unit tests.

---

## 8. Remaining Risks (Deferred to P1 / P2)

- **State-changing GET endpoints without CSRF** (`medicines.php`, `batches.php`, `users.php`, `discounts.php`, `customers.php`, `returns.php`, `cart_remove.php`, `cart_clear.php`).
- **Stored DOM XSS** in `purchase.php:411`, `returns.php:468,510`, `invoice.php:150`, `view_invoice.php:159`, and `software_update.php:412`.
- **Financial & reporting bugs** in `dashboard.php`, `reports.php`, and `ledger.php` (returns handling and COGS profit).
- **SQL identifier allowlisting & full-table scans** in `MySQLDB::find()` / `update()` / `delete()`, plus `restore_mysql` still accepting arbitrary `CREATE TABLE` / `INSERT` statements from an authenticated `admin`.
- **File upload MIME validation** (`finfo_file`) in `public/customer/messages.php` and `.htaccess` Nginx/subdirectory gaps.

---

## 9. Rollback Instructions

If you need to revert all P0 changes to their exact pre-P0 state:

1. **Restore Source Files** from `backups\pre_p0_20261128_200422\`:
   - Copy `functions.php` and `MySQLDB.php` back to `helpers\`.
   - Copy `get_batches.php`, `cart_add.php`, `finalize_sale.php`, `sales.php`, `adjust_stock.php`, `returns.php`, `purchase.php`, `settings.php`, `software_update.php` back to `public\admin\`.
   - Copy `orders.php` back to `public\supplier\`.
   - Copy `return_request.php` back to `public\customer\`.
2. **Restore Database (if needed):** Import `backups\pre_p0_20261128_200422\drxstore_backup.sql` into `drxstore` via phpMyAdmin or `mysql` CLI.
