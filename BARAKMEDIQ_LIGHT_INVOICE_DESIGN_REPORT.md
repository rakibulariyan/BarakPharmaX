# BarakMediQ — Minimal Light Professional Tax Invoice Design Report

**Date:** 2026-11-28  
**Scope:** Minimal Light A4 Tax Invoice & Thermal 80mm Receipt ([invoice_document.php](file:///c:/laragon/www/pharma/views/invoice_document.php), [invoice.php](file:///c:/laragon/www/pharma/public/admin/invoice.php), [view_invoice.php](file:///c:/laragon/www/pharma/public/admin/view_invoice.php), [erp-theme.css](file:///c:/laragon/www/pharma/assets/css/erp-theme.css))

---

## 1. Design Direction & Palette

Transitioned the invoice from a dark-navy-header layout to a **minimal, pure-white professional tax invoice**:
- **Page / Document Background:** `#FFFFFF`
- **Primary Text:** `#172B4D`
- **Secondary Text:** `#64748B`
- **Brand Navy Headings & Grand Total:** `#0B2545`
- **Accent Blue:** `#1688D4`
- **Borders & Dividers:** `#E5E7EB`
- **Subtle Surfaces (Table Header, Totals Card, Amount in Words):** `#F8FAFC`
- **Status Badges:** Restrained semantic pills (`PAID` green `#15803D` on `#ECFDF5`, `PARTIAL` amber `#B45309` on `#FFFBEB`, `DUE` red `#B91C1C` on `#FEF2F2`).
- **Removed:** Dark navy header block, dark navy Grand Total block, decorative card shadows, and gradients.

---

## 2. Structural & Print Highlights

- **White Header (`inv-doc-hdr`):**
  - Left: Dynamic store logo (or light `#F8FAFC`/`#1688D4` medical cross crest), bold `#0B2545` store name, address, phone, email, website (if configured), and `GSTIN` / `DL No` pills.
  - Right: `TAX INVOICE` heading with `#1688D4` underline, Invoice Number, Date, Time, dynamic Payment Status badge, and optional UPI/Cheque reference.
  - Separated from the body by a clean `1px solid #E5E7EB` divider.
- **Two-Column Bill To & Payment Details (`inv-info-grid`):** Uppercase `#64748B` labels with crisp `#172B4D` values.
- **10-Column White Medicine Table (`inv-table`):** `#F8FAFC` subtle header, thin `1px solid #E5E7EB` horizontal dividers, right-aligned monetary values, and readable medicine names & batch numbers.
- **Totals & Terms (`inv-summary-grid`):** Subtotal (Incl. GST), Discount, Taxable Amount, CGST & SGST breakdown, Total GST, prominent `#0B2545` Grand Total (`border-top: 2px solid #0B2545` on `#F8FAFC`), Paid Amount, Balance Due, Amount in Words, compact Terms & Conditions, and centered footer with store contact/website and Authorized Signatory area.
- **Print & PDF (`@media print`):** A4 portrait (`12mm 10mm` margins), pure white background, hidden app nav/buttons, `thead { display: table-header-group; }`, `break-inside: avoid` on rows/totals/footer, and separate `?mode=thermal` (`80mm`) receipt layout.

---

## 3. Verification Results

- **PHP Syntax Check:** `php -l` passed with zero errors on `views/invoice_document.php`, `public/admin/invoice.php`, and `public/admin/view_invoice.php`.
- **Headless Chrome (CDP) Visual & Print Verification:**
  - **Light & Dark App Themes (`invoice_a4_light.png`, `invoice_a4_dark.png`):** Invoice renders as a crisp `#FFFFFF` document with `860px` width, `0` horizontal overflow, and `0` console errors.
  - **Financial Accuracy (Discounted Partial-Payment UPI Invoice):**
    - `Subtotal (Incl. GST)`: `₹735.00` | `Discount`: `-₹35.00` | `Taxable`: `₹649.67` | `CGST`: `₹42.67` | `SGST`: `₹42.66` | `Total GST`: `₹85.33` | `Grand Total`: `₹700.00` | `Paid`: `₹600.00` | `Balance Due`: `₹100.00`.
  - **Multi-Page A4 PDF (`Page.printToPDF`, 28 items):** Generated `invoice_multipage_a4.pdf` (`239,334` bytes) across **4 A4 pages** cleanly without clipping.
  - **Thermal 80mm Mode (`invoice_thermal.png`):** Verified 5-column compact receipt (`#`, `Medicine Name`, `Qty`, `MRP / Unit`, `Line Total`) fitting cleanly within the `80mm` layout.
