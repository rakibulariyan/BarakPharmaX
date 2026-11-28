# BarakMediQ — Admin Dashboard UI/UX Refinement Report

**Date:** 2026-11-28  
**Scope:** Admin Dashboard (`public/admin/dashboard.php`) and supporting ERP theme styles (`assets/css/erp-theme.css`)  
**Backup Location:** `backups\pre_dash_refine_20261128_212312\`

---

## 1. Root Cause of the Narrow / Clipped Recent Sales Card

`assets/css/app.css` defines `.col-2 { grid-column: span 2 }` for use inside `.dash-grid`. However, Bootstrap 5 also defines `.col-2 { flex: 0 0 auto; width: 16.66666667%; }`. Because Bootstrap 5's `.col-2` rule overrode the grid span, cards using `.col-2` inside `.dash-grid` were constrained to `16.67%` width, compressing the Recent Sales table and clipping its columns.

### CSS Remediation (`assets/css/erp-theme.css`)
- Added `.dash-grid > .col-2` override (`width: auto; max-width: none; flex: none; grid-column: span 2;`, collapsing to `span 1` at `<=768px`) so any legacy `.dash-grid` usages remain intact.
- Added `.erp-section-label` for consistent section headers across dashboard bands.
- Added `.erp-kpi-card` (`height: 100%; display: flex; flex-direction: column; justify-content: space-between;`) for uniform KPI card heights across responsive rows.

---

## 2. Dashboard Layout & Component Refinements (`public/admin/dashboard.php`)

Rebuilt the dashboard presentation into a 12-column Bootstrap `row g-3` grid while preserving all existing database queries, business calculations, and routes:

1. **Dashboard Header**
   - Greeting, current date, reporting period context, and accessible `+ Add Stock` and `+ New Sale` quick action buttons.
2. **KPI Cards (`.erp-kpi-card`)**
   - **Financial Overview (4 columns desktop):** Net Revenue, Gross Profit (COGS), Purchase Expenses, Returns.
   - **Operational Metrics (4 columns desktop):** Stock Units, Medicines, Customers, Suppliers.
   - **Period Sales Highlights (2 columns desktop):** Today Net Sales, Monthly Net Sales.
3. **Analytics Section (`row g-3 mb-3`, two `col-12 col-lg-6` columns)**
   - **Revenue Analytics — Last 7 Days:** Responsive Chart.js canvas (`#revChartCanvas`) with dark/light theme awareness and `#revChartFallback` fallback container.
   - **Top Medicines (Last 30 Days):** Top 5 medicines with rank badge, proportional progress bar (`.prog` / `.prog-bar`), unit count chip, `Full Report` link (`index.php?p=reports`), and clean empty state when no sales exist.
4. **Inventory Intelligence (`row g-3 mb-3`, two `col-12 col-lg-6` columns)**
   - **Low / Out of Stock:** Reuses existing `$outStock` and `$lowStock` calculations, displaying medicine name, batch, available stock vs. minimum threshold, status warning, and `Manage Inventory` link (`index.php?p=batches`).
   - **Expiry Alerts:** Displays medicine name, batch number, expiry date, remaining quantity, urgency chip, and link to the expiry report.
5. **Recent Sales (`row g-3`, full-width `col-12`)**
   - Full-width 12-column card with `View All Sales` link (`index.php?p=sales_hist`).
   - Complete, unclipped table columns: `Invoice`, `Date`, `Customer`, `Items`, `Payment` (`payment_method` + `payment_status` chip: `PAID` / `PARTIAL` / `DUE`), `Total`, and `Action` (`View` button linking to `index.php?p=view_inv&sale_id=...`).

---

## 3. Verification & Known Limitations

- **PHP Syntax Check:** `php -l c:\laragon\www\pharma\public\admin\dashboard.php` → **Passed** (`No syntax errors detected`).
- **Structural & CSS Verification:** Confirmed `row g-3`, `erp-section-label`, `erp-kpi-card`, `col-12` Recent Sales wrapper, `payment_status` badge logic, and `.dash-grid > .col-2` CSS override are present in the target files.
- **HTTP Endpoint Check:** `http://localhost/pharma/public/admin/dashboard.php` → Returned `HTTP/1.1 302 Found` (expected unauthenticated redirect to login; no HTTP 500 or PHP fatal errors).
- **Browser / Visual Inspection Limitation:** Live Chrome DevTools screenshots and automated browser accessibility checks were **not** executed because Chrome remote debugging (`DevToolsActivePort`) is not enabled in this environment. Visual verification in a browser should be performed in Laragon after logging in as Admin.
