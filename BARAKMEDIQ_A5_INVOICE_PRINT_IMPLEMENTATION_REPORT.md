# BarakMediQ — A5 Portrait Invoice Print Implementation Report

**Date:** 2026-11-28  
**Scope:** Converted the BarakMediQ tax invoice print format from A4 (`210 × 297 mm`) to **A5 portrait (`148 × 210 mm`)** while keeping the dedicated **Thermal POS Receipt (`80mm` / `58mm`)** completely unchanged.

---

## 1. Files Modified

- [invoice_document.php](file:///c:/laragon/www/pharma/views/invoice_document.php):
  - Switched wrapper class from `inv-a4` to `inv-a5`.
  - Optimized the medicine table to 8 A5-friendly columns (`#`, `Medicine Name` with generic/HSN/expiry subline, `Batch`, `Qty`, `Unit Price`, `GST %`, `Tax Amt`, `Line Total`) so long medicine names and batch numbers remain readable without horizontal clipping.
- [erp-theme.css](file:///c:/laragon/www/pharma/assets/css/erp-theme.css):
  - Updated `.inv-wrap.inv-a5` (`max-width: 620px;`, pure white `#FFFFFF`, `#0B2545` navy headings, `#172B4D` primary text, `#64748B` secondary text, `#E5E7EB` dividers, `#F8FAFC` subtle surfaces).
  - Updated `@media print` to `@page { size: A5 portrait; margin: 8mm 7mm; }` with compact A5 print typography (`7.5pt` table, `12pt` store heading), `thead { display: table-header-group; }`, `break-inside: avoid` on table rows/totals/footer, and `overflow: visible` so multi-page A5 invoices paginate cleanly.
- [invoice.php](file:///c:/laragon/www/pharma/public/admin/invoice.php) & [view_invoice.php](file:///c:/laragon/www/pharma/public/admin/view_invoice.php):
  - Updated primary print button label to **Print A5 Invoice** (`window.print()`).
  - Preserved **Print Thermal Receipt** (`index.php?p=thermal_receipt&sale_id=...&width=80&autoprint=1`) untouched.

### Thermal Receipt Protection
- `public/admin/thermal_receipt.php` and `assets/css/thermal-receipt.css` were **not modified**.

---

## 2. A5 Print & Thermal Regression Verification

- **PHP Syntax Check:** `php -l` passed with zero errors on `views/invoice_document.php`, `public/admin/invoice.php`, `public/admin/view_invoice.php`, and `public/admin/thermal_receipt.php`.
- **A5 Portrait Layout (`invoice_a5_light.png`):**
  - `classes: "inv-wrap inv-a5"`, `width: 620px`, `overflowX: false`, `statusBadge: "PARTIAL"`, `0` console errors.
- **Multi-Page A5 PDF (`Page.printToPDF`, 22 items, `preferCSSPageSize: true`):**
  - Generated `invoice_multipage_a5.pdf` (`200,715` bytes) spanning **5 A5 portrait pages** cleanly without clipping or shrinking to illegibility.
- **Thermal Regression Check:**
  - **80mm Receipt:** `widthPx: 280`, `overflowX: false`, `0` console errors.
  - **58mm Receipt:** `widthPx: 189`, `overflowX: false`, `0` console errors.
  - **20-Item 80mm PDF:** `93,899` bytes.

---

## 3. Physical Printer & Remaining Limitations

- **Physical A5 & Thermal Printer Hardware:** **NOT TESTED** (no physical A5 or thermal printer hardware is attached to this environment; verified via Chrome `Page.printToPDF` with CSS `@page { size: A5 portrait; }`).
- **Live Authenticated Session:** Browser verification was performed via headless Chrome against PHP-rendered HTML and production CSS; live session print preview at `http://localhost/pharma/index.php?p=view_inv&sale_id=...` should be confirmed after signing in as Admin/Staff.
