# BarakMediQ — Thermal POS Receipt Printing System Report

**Date:** 2026-11-28  
**Scope:** Dedicated Monochrome Thermal POS Receipt (`80mm` & `58mm`) alongside the unchanged A4 Tax Invoice.

---

## 1. Files Created and Modified

### Created
- [thermal_receipt.php](file:///c:/laragon/www/pharma/public/admin/thermal_receipt.php): Standalone monochrome thermal receipt endpoint (`requireStaff()` protected) supporting `?sale_id=<id>`, `?width=80|58`, and `?autoprint=1`.
- [thermal-receipt.css](file:///c:/laragon/www/pharma/assets/css/thermal-receipt.css): Dedicated monochrome thermal stylesheet (`#FFFFFF` background, `#000000` text, dashed/solid borders, millimeter-based `80mm` / `58mm` widths, `@media print` rules).

### Modified
- [index.php](file:///c:/laragon/www/pharma/index.php): Registered `'thermal_receipt' => 'admin/thermal_receipt'` route.
- [invoice.php](file:///c:/laragon/www/pharma/public/admin/invoice.php): Added separate **Print A4 Invoice** and **Print Thermal Receipt** (`index.php?p=thermal_receipt&sale_id=...&width=80&autoprint=1`) actions.
- [view_invoice.php](file:///c:/laragon/www/pharma/public/admin/view_invoice.php): Added separate **Print A4 Invoice** and **Print Thermal Receipt** actions.

---

## 2. Print CSS & Receipt Architecture

- **80mm Primary Target (`body.thermal-80`):** `@page { size: 80mm auto; margin: 2mm 3mm; }`, printable `.receipt-sheet` width `74mm` (`280px` rendered, `0` horizontal overflow).
- **58mm Secondary Target (`body.thermal-58`):** `@page { size: 58mm auto; margin: 2mm 2mm; }`, printable `.receipt-sheet` width `50mm` (`189px` rendered, `0` horizontal overflow), compact `9.5px` typography.
- **Receipt-Specific Item Layout:** Replaced wide desktop table columns with stacked 3-line item blocks (`Name`, `B:<Batch> | Exp:<Date>`, `<Qty> x <Rate> (GST %)   <Amount>`) so long medicine names and batch numbers wrap naturally without overlapping prices.
- **Page Break Safety:** `break-inside: avoid` applied to `.rcpt-item`, `.rcpt-totals`, and `.rcpt-footer`. Screen toolbar (`.rcpt-toolbar` / `.no-print`) is hidden during printing.
- **Historical Tax Integrity:** Uses `sales_items.gst_percent` captured at sale time; for legacy rows without a snapshot, displays `GST —` on the item and reads `sales.gst_amount` directly without recalculating from current `medicines.gst_percent`.

---

## 3. Functional & Financial Verification

- **PHP Syntax Check:** `php -l` passed with zero errors on `public/admin/thermal_receipt.php`, `public/admin/invoice.php`, `public/admin/view_invoice.php`, and `index.php`.
- **Headless Chrome (CDP) Verification:**
  - **80mm Receipt (`thermal_receipt_80mm.png`, `thermal_80mm.pdf`):** `widthPx: 280`, `overflowX: false`, `0` console errors.
  - **58mm Receipt (`thermal_receipt_58mm.png`, `thermal_58mm.pdf`):** `widthPx: 189`, `overflowX: false`, `0` console errors.
  - **Large 20-Item 80mm Receipt PDF:** Generated cleanly (`93,899` bytes).
  - **Financial Accuracy:** Verified `Subtotal (Incl. GST) ₹735.00`, `Discount -₹35.00`, `Taxable ₹649.67`, `CGST ₹42.67`, `SGST ₹42.66`, `Total GST ₹85.33`, `GRAND TOTAL ₹700.00`, `Amount Paid ₹600.00`, `Balance Due ₹100.00`, `Payment Status: PARTIAL`, and `Amount in Words`.

---

## 4. Physical Printer & Remaining Limitations

- **Physical Thermal Printer Testing:** **NOT TESTED** (no physical 80mm/58mm ESC/POS printer hardware is attached to this environment; verified via Chrome `Page.printToPDF` with CSS `@page` millimeter sizing).
- **Silent Printing:** Standard browsers require the user print dialog (`window.print()`). If one-click silent ESC/POS printing is required later, a local print bridge (e.g., QZ Tray / local daemon) or dedicated POS print service would be needed.
- **QR Code:** No QR generation library is bundled in the project and no verification URL exists; omitted rather than adding external dependencies or inventing a URL.
