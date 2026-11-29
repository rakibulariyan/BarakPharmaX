# BarakMediQ — Date-Wise Dashboard Analytics & Date Range Filter Implementation Report

**Date:** 2026-11-29  
**Branch:** `main`  
**Scope:** `helpers/dashboard_analytics.php`, `public/admin/dashboard.php`, `assets/css/erp-theme.css`

---

## 1. Date Picker Implementation

Added a responsive, keyboard-accessible date-range picker toolbar (`.dash-filter-bar`) directly below the dashboard header in `public/admin/dashboard.php`:

- **Supported Presets:** `Today`, `Yesterday`, `Last 7 Days`, `Last 30 Days` (default, preserving the existing 30-day analytics default), `This Week`, `Last Week`, `This Month`, `Last Month`, `This Year`, and `Custom`.
- **Custom Date Range:** Collapsible inline form (`#dashCustomForm`) with `Start Date`, `End Date`, `Apply Filter`, and `Reset Filter` controls.
- **Active-Range Indicator & Comparison Label:** Displays the active range pill (e.g., `Last 30 Days (2026-10-31 to 2026-11-29)`) alongside the equivalent previous comparison window (`vs 01 Oct 2026 – 30 Oct 2026`).
- **AJAX Refresh & URL Sync:** Preset switches, custom range submissions, and Recent Sales pagination update all date-filtered sections via `index.php?p=dashboard&ajax=1&...` with a loading indicator (`.dash-scope-loading` + spinner badge) and `history.replaceState` so reloads preserve the active filter.

---

## 2. Metrics Affected vs. Intentionally Not Date-Filtered

### Date-Filtered Metrics
- **Financial Overview:** Net Revenue, Gross Profit (COGS), Purchase Expenses (confirmed received POs), Processed Returns.
- **Sales Summary & Payment Breakdown:** Total Sales (Gross), Number of Sales, Net Sales, Average Sale Value, Cash Sales, UPI Sales, Card Sales, Credit / Due Sales.
- **Purchase Summary:** Total Purchase Orders (`po_date`), Confirmed Received Purchases (`DATE(COALESCE(received_at, po_date))`), Pending / In-Transit Purchases (`po_date`).
- **Analytics:** Revenue & Gross Profit Trend Chart (daily buckets for ranges `<= 31` days, monthly buckets for `> 31` days) and Top-Selling Medicines.
- **Recent Sales:** Filtered by `sale_date BETWEEN ? AND ?` with server-side pagination (`8` per page).

### Intentionally Not Date-Filtered (Current-State Metrics)
- **Live Inventory & Master Data:** Stock Units (`SUM(batches.quantity)`), Total Medicines (`COUNT(*)`), Customers (`COUNT(*)`), Suppliers (`COUNT(*)`).
- **Inventory Intelligence:** Low / Out-of-Stock Alerts and Expiry Alerts.

---

## 3. Financial Formulas

All calculations follow BarakMediQ's GST-inclusive retail accounting model (`finalize_sale.php`), without double-counting GST or discounts:

1. **Gross Sales** = `SUM(sales.grand_total + COALESCE(sales.discount_amount, 0))` (for `sale_date BETWEEN start AND end`).
2. **Net Sales** = `SUM(sales.grand_total)` (after invoice discounts, before returns).
3. **Processed Returns** = `SUM(returns.refund_amount)` where `returns.status = 'processed'` and `DATE(COALESCE(updated_at, created_at)) BETWEEN start AND end`. Pending and rejected returns are excluded.
4. **Net Revenue** = `Net Sales - Processed Returns`.
5. **COGS** = `SUM(COALESCE(NULLIF(si.purchase_price, 0), b.purchase_price, 0) * si.quantity)` for `sales_items` in the date range, minus the cost of restocked items (`return_items` joined with `returns` where `status = 'processed'` and `stock_adjusted = 1`).
6. **Gross Profit (COGS)** = `Net Revenue - COGS`. Purchase Expenses are **not** subtracted from Gross Profit.
7. **Purchase Expenses / Received Purchases** = `SUM(purchase_orders.total)` where `status = 'received'` and `DATE(COALESCE(received_at, po_date)) BETWEEN start AND end`.
8. **Period Comparison Delta** = `round(((current - previous) / abs(previous)) * 100, 1)` when `abs(previous) >= 0.0001`, otherwise `null` (rendered as `—`).

---

## 4. SQL & Query Optimization

- Replaced full-table `table('sales')` / `table('sales_items')` PHP loops on MySQL with parameterized PDO aggregation queries (`WHERE sale_date BETWEEN ? AND ?`).
- Uses existing indexed transaction-date columns (`sales.sale_date`, `purchase_orders.po_date`, `returns.created_at`, `returns.status`).
- Server-side `LIMIT` / `OFFSET` pagination for Recent Sales.
- Strict `Y-m-d` date validation (`dashValidDate()` with `DateTime::createFromFormat` round-trip check) and `start_date <= end_date` enforcement.
- Business timezone consistently enforced via `date_default_timezone_set('Asia/Kolkata')` in `config/app.php`.

---

## 5. Files Modified / Created

| File | Purpose |
|---|---|
| `helpers/dashboard_analytics.php` | Date parsing/validation, period comparison math, parameterized PDO aggregation, JsonDB fallback |
| `public/admin/dashboard.php` | Date picker toolbar, AJAX JSON endpoint, date-filtered KPIs/charts/tables, paginated Recent Sales |
| `assets/css/erp-theme.css` | Styles for `.dash-filter-bar`, `.dash-preset-btn`, `.dash-custom-box`, `.dash-delta`, `.dash-mini-grid`, `.dash-pay-list`, responsive mobile rules |

---

## 6. Tests Performed

1. **PHP Syntax (`php -l`)**: `helpers/dashboard_analytics.php` and `public/admin/dashboard.php` — 0 syntax errors.
2. **Backend Verification Suite (26/26 passed)**:
   - All 9 presets (`today`, `yesterday`, `last7`, `last30`, `this_week`, `last_week`, `this_month`, `last_month`, `this_year`) + `custom` range (`2026-01-01` to `2026-12-31`).
   - Verified `last_month` (`2026-10-01..2026-10-31`) compares against `2026-09-01..2026-09-30`.
   - Verified `Net Revenue` (`200.00`) matches raw SQL on `drxstore`.
   - Verified rejection of `start_date > end_date`, impossible calendar dates (`2026-02-30`), and SQL injection payload (`2026-01-01' OR 1=1--`).
   - Verified no-data period (`1999-01-01..1999-01-31`) returns clean zeros.
   - Verified `dashPeriodDelta(100, 0) === null` and `dashPeriodDelta(50, -100) === +150%`.
3. **Headless Chrome UI & AJAX Verification**:
   - Verified Light theme (`1366px`), Dark theme with Custom Date Range open (`1366px`), and Mobile (`390px`) with `overflow: false`.
   - Verified AJAX preset switching (`This Year`) updates active range, KPIs (`₹200.00`), and sales count (`1`) without full-page reload.

---

## 7. Screenshots

- `dashboard_date_light_1366.png` (Light theme, 1366px, Last 30 Days)
- `dashboard_date_dark_custom_1366.png` (Dark theme, 1366px, Custom Date Range open)
- `dashboard_date_mobile_390.png` (Mobile, 390px, responsive preset strip & stacked cards)

---

## 8. Remaining Limitations

- **Expenditure Module:** BarakMediQ does not currently have a standalone operating-expense/expenditure table in `schema.sql`, so operating expenses beyond confirmed received Purchase Orders are not included.
- **Historical Inventory Snapshots:** Because no daily stock-snapshot table exists, Stock Units, Total Medicines, Customers, Suppliers, and Low-Stock/Expiry alerts intentionally display current live state.
