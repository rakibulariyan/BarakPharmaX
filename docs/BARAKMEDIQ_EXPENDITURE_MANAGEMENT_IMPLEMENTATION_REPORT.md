# BarakMediQ — Expenditure / Operating Expense Management Implementation Report

**Date:** 2026-11-29  
**Branch:** `main`  
**Scope:** Operating Expenses Module, Ledger Integration, RBAC Permissions, Dashboard Integration, Reports & Recurring Schedules

---

## 1. Database Design & Migration

- **Backup:** Full 22-table JSON snapshot saved to `data/backup_pre_expenses_20261129.json` prior to schema changes.
- **Migration:** `data/migrations/002_expenses_module.sql` (reversible via `data/migrations/002_expenses_module_rollback.sql`).
- **Tables Created:**
  1. `expense_categories` — Seeded with 14 default operating expense categories (`Shop Rent`, `Electricity`, `Water`, `Internet and Telephone`, `Employee Salary`, `Staff Allowances`, `Transportation`, `Maintenance and Repairs`, `Office Supplies`, `Software and Subscriptions`, `Marketing and Advertising`, `Bank and Payment Charges`, `Cleaning and Housekeeping`, `Other Expenses`). Foreign key `ON DELETE RESTRICT` prevents deleting categories referenced by expenses or recurring schedules.
  2. `expenses` — Tracks `expense_no` (`EXP-YYYY-NNNNN`), `category_id`, `expense_date`, `due_date`, `payee_name`, `amount`, `tax_amount`, `total_amount`, `paid_amount`, `balance_amount`, `payment_method`, `payment_account`, `payment_status`, `approval_status`, `recurring_id`, `recurrence_period` (unique key `uq_exp_rec_period`), and `ledger_posted`.
  3. `expense_payments` — Records each full, partial, or reversal (`amount < 0`, `entry_type = 'reversal'`) payment separately.
  4. `expense_ledger_entries` — Double-entry ledger table with `UNIQUE KEY uq_ele_pay_kind (payment_id, entry_kind)` preventing duplicate ledger posting.
  5. `recurring_expenses` — Supports `daily`, `weekly`, `monthly`, and `yearly` schedules with `start_date`, `end_date`, `next_due_date`, `auto_status` (`draft` or `pending_approval`), and `active`/`paused` status.
  6. `expense_attachments` — Metadata for uploaded receipts stored in `data/uploads/expenses/` (protected by `.htaccess` denying direct web access & script execution).
  7. `expense_approval_logs` — Immutable audit trail of creation, edits, approvals, rejections, payments, cancellations, reversals, and receipt uploads.

---

## 2. Payment, Approval & Ledger Integration

- **Statuses Supported:** `draft`, `pending_approval`, `approved`, `paid`, `partially_paid`, `overdue`, `rejected`, `cancelled`.
- **Workflow Controls:**
  - Pending or rejected expenses cannot be paid (`expRecordPayment()` requires `approval_status = 'approved'`).
  - Paid, partially paid, rejected, or cancelled expenses cannot be silently edited (`expUpdateExpense()` blocks modification).
  - Partial payments update `paid_amount` and `balance_amount` inside a `SELECT ... FOR UPDATE` transaction; overpayments are rejected.
- **Double-Entry Ledger Integration (`expense_ledger_entries` + `public/admin/ledger.php`):**
  - On payment: posts `expense_debit` (`Operating Expense - <Category>`) and `cash_credit` (`Cash in Hand` / `Bank Account` / `UPI` / `Card` / `Cheque`).
  - On cancellation/reversal of a paid expense: original ledger entries are **never deleted**; instead, a negative `reversal` payment and offsetting `reversal_credit` / `reversal_debit` ledger entries are posted.
  - Integrated into `public/admin/ledger.php` (`type=all` or `type=expense`).

---

## 3. Accounting Separation

- **Inventory Procurement (Purchase Orders / COGS)** remains completely separate from **Operating Expenditure (`expenses`)**.
- **Gross Profit (COGS)** = `Net Revenue - COGS` (using `sales_items.purchase_price` historical batch cost snapshot).
- **Operating Profit** = `Gross Profit - Operating Expenses` (displayed separately on the main Dashboard).

---

## 4. Permission Matrix (`EXPENSE_PERMISSIONS`)

Configured in `helpers/functions.php` and assignable per Staff user in `public/admin/users.php`:

| Permission | Description | Admin | Staff (Default) | Staff (Granted) |
|---|---|---|---|---|
| `expenses.view` | View Expenses, Details, Receipts & Reports | Yes | No | Yes |
| `expenses.create` | Create Expenses | Yes | No | Yes |
| `expenses.edit` | Edit Draft/Pending Unpaid Expenses | Yes | No | Yes |
| `expenses.delete` | Cancel / Reverse Expenses | Yes | No | Yes |
| `expenses.approve` | Approve / Reject Expenses | Yes | No | Yes |
| `expenses.record_payment` | Record Full / Partial Payments | Yes | No | Yes |
| `expenses.export` | Export Expenses CSV | Yes | No | Yes |
| `expenses.manage_categories` | Add / Edit / Deactivate Categories | Yes | No | Yes |
| `expenses.manage_recurring` | Manage & Generate Recurring Expenses | Yes | No | Yes |

---

## 5. Dashboard & Reports

- **Main Dashboard (`public/admin/dashboard.php` + `helpers/dashboard_analytics.php`):**
  - Displays **Operating Expenses** (with Paid vs Unpaid breakdown and comparison delta) and **Operating Profit (`Gross Profit - OpEx`)** synchronized with the dashboard date filter, alongside separate **Confirmed Received Purchases (Inventory)**.
- **Expenses Module (`public/admin/expenses.php`):**
  - **Expense Dashboard (`tab=overview`):** Today, This Month, This Year, Paid, Pending, Overdue, Highest Category, date presets + custom range, and 4 Chart.js charts (Trend, Category-wise, Payment-Method, Monthly Comparison).
  - **Reports (`tab=reports`):** Daily, Monthly, Annual, Category-wise, Payment-Method, Vendor/Payee-wise, Outstanding, and Recurring Expense reports.

---

## 6. Files Modified / Created

| File | Change |
|---|---|
| `data/migrations/002_expenses_module.sql` | Schema migration + 14 default categories |
| `data/migrations/002_expenses_module_rollback.sql` | Reversible rollback script |
| `data/uploads/expenses/.htaccess` | Protects receipt uploads from direct web/script execution |
| `helpers/expenses_helper.php` | Core expense, payment, ledger, reversal, upload, recurring & analytics engine |
| `public/admin/expenses.php` | Complete Expenses UI (List, Overview, Details, Categories, Recurring, Reports) |
| `public/admin/expense_receipt.php` | Permission-checked receipt download/preview endpoint |
| `public/admin/ledger.php` | Integrated `expense_ledger_entries` + `Operating Expenses` filter |
| `public/admin/users.php` | Staff permission checkboxes for all 9 `expenses.*` permissions |
| `helpers/functions.php` | `EXPENSE_PERMISSIONS`, `hasExpensePerm()`, `requireExpensePerm()` |
| `config/app.php` & `index.php` | Registered `expenses` and `expense_receipt` routes |
| `views/layout_admin.php` | Added `Expenses` under `FINANCE` navigation (permission-gated) |
| `helpers/dashboard_analytics.php` & `public/admin/dashboard.php` | Integrated Operating Expenses & Operating Profit into main Dashboard |

---

## 7. Test Results

- **PHP Syntax (`php -l`)**: All 11 modified/created PHP files passed with 0 errors.
- **15-Point Accounting & Workflow Test Suite**: `15 passed, 0 failed`:
  - Category creation, draft creation, draft editing & submission, approval, rejection & payment blocking, partial payment (`200/600`), remaining payment (`400/600 -> paid`), overpayment & silent-edit prevention, balanced double-entry ledger (`4` entries, `Dr 600 / Cr 600`), unique constraint blocking duplicate ledger posting, dashboard OpEx & Operating Profit reconciliation, auditable reversal (`6` entries, `Dr 1200 / Cr 1200`), recurring generation (`pending_approval`, never `paid`), duplicate recurring period prevention, and RBAC Admin vs Staff enforcement.
- **Headless Chrome UI Verification**: Verified `expenses_overview_1366.png` and `expenses_add_modal_1366.png` with `overflow: false`.

---

## 8. Remaining Accounting Risks

- **Accounts Payable Sub-ledger:** Unpaid approved expenses are tracked via `expenses.balance_amount` and the Outstanding Expense Report rather than posting an Accounts Payable liability row to `expense_ledger_entries` prior to cash disbursement (cash-basis ledger posting upon payment).
