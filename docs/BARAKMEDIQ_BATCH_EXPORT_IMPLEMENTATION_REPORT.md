# BarakMediQ — Batches & Stock PDF & Excel Export Implementation Report

**Date:** 2026-11-29  
**Branch:** `main`  
**Scope:** `helpers/batch_export.php`, `public/admin/batches.php`

---

## 1. Files Modified / Created

| File | Purpose |
|---|---|
| `helpers/batch_export.php` | Shared filtered batch query (`batchFetchFiltered`), genuine 2-sheet `.xlsx` exporter (`batchExportXlsx`), and pure-PHP A4 Landscape PDF 1.4 exporter (`batchExportPdf`) |
| `public/admin/batches.php` | Added `Export` dropdown (`Export as PDF`, `Export as Excel (.xlsx)`) beside `+ Add Batch`, added `In Stock` & `Supplier` filters, unified screen & export filtering via `batchFetchFiltered()` |

---

## 2. Export Architecture

- **Zero External Dependencies (Shared-Hosting Compatible):**
  - **Excel (`.xlsx`):** Built with PHP `ZipArchive` + OpenXML (`xl/workbook.xml`, `xl/styles.xml`, `xl/sharedStrings.xml`, `xl/worksheets/sheet1.xml`, `xl/worksheets/sheet2.xml`).
    - *Sheet 1 (`Batches & Stock`):* All 18 fields, bold white-on-navy (`#0B2545`) headers, frozen top row (`state="frozen"`), AutoFilter (`<autoFilter>`), explicit column widths, numeric currency formatting (`#,##0.00`), integer stock formatting (`#,##0`), and text preservation (`t="s"`) for `Batch Number`.
    - *Sheet 2 (`Summary`):* Store name, generation timestamp, applied filters, total batches, total stock units, status counts (`In Stock`, `Low Stock`, `Out of Stock`, `Near Expiry`, `Expired`), and purchase/MRP inventory valuations.
  - **PDF (`.pdf`):** Pure-PHP PDF 1.4 generator in **A4 Landscape** (`841.89 x 595.28 pt`) with a clean white background, BarakMediQ + dynamic `storeName()` navy header bar, applied filters summary, KPI totals strip, repeating column headers across pages, soft red/amber row highlighting for expired/near-expiry batches, and `Page X of Y` footers.

---

## 3. Database Query & Filter Integration

- `batchFetchFiltered($db, $q, $fst, $fmid, $fsup)` executes a single parameterized PDO `SELECT ... FROM batches b LEFT JOIN medicines m ... LEFT JOIN suppliers s ...` query (with `JsonDB` fallback).
- Respects search (`q` across medicine name, batch number, generic, barcode, SKU), stock/expiry status (`in_stock`, `low`, `out`, `expiring`, `expired`), medicine filter (`filter_med`), and supplier filter (`supplier_id`), exporting **all** matching records across pagination pages without modifying stock or creating ledger/adjustment entries.

---

## 4. Field Mapping (18 Fields)

1. Serial Number (`S.No`)
2. Medicine Name (`m.name`)
3. Generic Name (`m.generic_name`)
4. Composition (`m.composition`)
5. Strength (`m.strength`)
6. Manufacturer (`m.company`)
7. Dosage Form (`m.dosage_form`)
8. Batch Number (`b.batch_no`)
9. Manufacturing Date (`b.mfg_date`)
10. Expiry Date (`b.expiry_date`)
11. Available Stock Quantity (`b.quantity`)
12. Purchase Price (`b.purchase_price`)
13. MRP (`b.mrp`)
14. Selling Price (`b.selling_price` falling back to `b.mrp`)
15. GST Rate (`m.gst_percent`)
16. Supplier Name (`s.name`)
17. Rack / Storage Location (`m.rack_location`)
18. Batch Status (`In Stock`, `Low Stock`, `Out of Stock`, `Near Expiry`, `Expired`)

---

## 5. Security & Test Results

- **Auth & SQLi:** Enforces `requireStaff()`, uses PDO prepared statements, `csvSafe()` formula-injection neutralization, and streams temporary `.xlsx` files via `readfile()` + `@unlink()` without accepting user file paths.
- **PHP Syntax (`php -l`)**: `helpers/batch_export.php` and `public/admin/batches.php` — 0 syntax errors.
- **Regression Suite (`6/6` passed)**:
  1. Valid `%PDF-1.4` A4 Landscape PDF with dynamic store name and `Page 1 of`.
  2. Genuine `PK` 2-sheet `.xlsx` with frozen header, `<autoFilter>`, `#,##0.00` currency format, and `Summary` worksheet.
  3. Empty filtered PDF (`No batch records match...`).
  4. Empty filtered `.xlsx`.
  5. 60-row multi-page PDF pagination (`Page 1 of 3` through `Page 3 of 3` with repeated headers).
  6. Unauthenticated request blocked.

---

## 6. Remaining Limitations

- Built-in PDF Type1 `Helvetica` transliterates non-ASCII currency symbols (e.g., `₹` → `Rs.`) for universal viewer compatibility without embedding large external TTF font files.
