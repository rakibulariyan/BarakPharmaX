# BarakMediQ — Professional Pharmacy Tax Invoice Redesign Report

**Date:** 2026-11-28  
**Scope:** Sales Invoice (`public/admin/invoice.php`), Historical Invoice View (`public/admin/view_invoice.php`), Shared Invoice Document (`views/invoice_document.php`), and Print/Screen Styles (`assets/css/erp-theme.css`)

---

## 1. Key Design & Engineering Improvements

1. **Unified Shared Template ([invoice_document.php](file:///c:/laragon/www/pharma/views/invoice_document.php)):**
   - Eliminated 130+ lines of duplicated invoice HTML between `invoice.php` and `view_invoice.php`.
   - Both post-checkout (`$_SESSION['last_invoice']`) and historical DB invoices (`sales` + `sales_items`) now render through the exact same template.

2. **Enterprise Tax Invoice Header:**
   - **Left:** Dynamic store logo (`store_logo` if configured, or dynamic pharmacy `+` crest), store name, address, phone, email, website (if configured), and `GSTIN` / `DL No` pills. Zero hardcoded store details.
   - **Right:** `TAX INVOICE` heading with `#1688D4` accent rule, Invoice Number, Date, Time, and optional UPI / Cheque reference.

3. **Balanced Bill To & Payment Details Grid:**
   - **Bill To:** Customer name, Customer ID (`#<id>`), phone, email, and address (or `Walk-in Customer` / `Retail / OTC Sale`).
   - **Payment Details:** Method (`Cash`, `UPI`, `Cheque`, `Card`, `Credit`), dynamic status badge (`PAID` / `PARTIAL` / `DUE` — never hardcoded), Paid Amount, and Balance Due when applicable.

4. **10-Column Medicine Item Table:**
   - Columns: `#`, `Medicine Name` (with generic name & HSN), `Batch No.`, `Expiry`, `Qty`, `MRP / Unit`, `GST %`, `Taxable`, `GST Amt`, `Line Total`.
   - Right-aligned financial columns, consistent 2-decimal formatting, `white-space: nowrap` on numeric/batch/expiry columns, and subtle `#F1F5F9` header with `#0B2545` bottom rule.
   - Uses historical `gst_percent` stored in `sales_items` at sale time (falling back to medicine `gst_percent` only if a legacy row lacks a snapshot).

5. **Totals, Amount in Words & Compact Terms:**
   - Prominent Totals card: `Subtotal (Incl. GST)`, `Discount` (when `> 0`), `Taxable Amount`, `CGST` & `SGST` (split cleanly as `round(totalGst / 2, 2)` and `totalGst - cgst` when `store_gst` is configured and `totalGst > 0`), `Total GST`, prominent `#0B2545` `Grand Total`, `Paid Amount`, and `Balance Due`.
   - Compact `Amount in Words` box + store-configured `invoice_terms` (or concise default pharmacy terms), followed by a clean footer with thank-you message, computer-generated notice, and Authorized Signatory line.

6. **A4 Print, Multi-Page PDF & Thermal 80mm Mode:**
   - Overrode `app.css`'s `overflow: hidden` / `page-break-inside: avoid` on `.inv-wrap` in `@media print` so multi-page invoices paginate cleanly without clipping.
   - Configured `@page { size: A4 portrait; margin: 12mm 10mm; }`, `thead { display: table-header-group; }`, and `break-inside: avoid` on table rows, summary totals, and footer.
   - Added `?mode=thermal` toggle (`Thermal 80mm` / `A4 Tax Invoice`) in both `invoice.php` and `view_invoice.php` without forcing A4 layout into thermal width.

---

## 2. Files Modified / Created

- [invoice_document.php](file:///c:/laragon/www/pharma/views/invoice_document.php) *(created)*
- [invoice.php](file:///c:/laragon/www/pharma/public/admin/invoice.php) *(updated)*
- [view_invoice.php](file:///c:/laragon/www/pharma/public/admin/view_invoice.php) *(updated)*
- [erp-theme.css](file:///c:/laragon/www/pharma/assets/css/erp-theme.css) *(updated with `.inv-*`, `.inv-thermal`, and `@media print` rules)*

---

## 3. Verification & Financial Accuracy

- **PHP Syntax Check:** `php -l` passed with zero errors on `views/invoice_document.php`, `public/admin/invoice.php`, and `public/admin/view_invoice.php`.
- **Headless Chrome (CDP) Verification** (rendered via PHP CLI with production CSS):
  - **Financial Accuracy (3-item discounted partial-payment UPI test):**
    - `Subtotal (Incl. GST)`: `₹735.00` (`649.67 + 85.33`)
    - `Discount (Senior Citizen (Flat ₹35))`: `-₹35.00`
    - `Taxable Amount`: `₹649.67`
    - `CGST`: `₹42.67`, `SGST`: `₹42.66` (`42.67 + 42.66 = ₹85.33` Total GST, zero rounding drift)
    - `Grand Total`: `₹700.00`, `Paid Amount`: `₹600.00`, `Balance Due`: `₹100.00`, Status: `PARTIAL`
  - **Multi-Page A4 Print / PDF (`Page.printToPDF`, 28 items):** Generated `invoice_multipage_a4.pdf` (`236,671` bytes) spanning **4 A4 pages** cleanly with `0` console errors.
  - **Themes & Modes:** Visually verified in Light theme (`invoice_a4_light.png`), Dark theme (`invoice_a4_dark.png`), and Thermal 80mm mode (`invoice_thermal.png`).

---

## 4. Remaining Limitations

- If a historical `sales_items` record from an older version lacks a stored `gst_percent` snapshot, `view_invoice.php` falls back to the medicine's current `gst_percent` (or `18%`).
- Live browser print-preview verification inside an authenticated Admin session at `http://localhost/pharma/index.php?p=view_inv&sale_id=...` should be confirmed after signing in.
