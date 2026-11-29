# BarakMediQ — Medicine Variants, Multiple Strengths & POS Integration Report

**Date:** 2026-11-29  
**Branch:** `main`  
**Scope:** `medicines`, `batches`, `helpers/functions.php`, `public/admin/medicines.php`, `public/admin/sales.php`, `public/admin/purchase.php`, `public/admin/get_batches.php`

---

## 1. Historical Data Inspection & Backup

- **Database Backup:** Full 29-table snapshot saved to `data/backup_pre_variants_20261129.json` prior to schema changes.
- **Pre-Migration Inspection:**
  - `medicines`: 1 existing record (`id=1`, `Test Medicine`, `200mg`, `Capsule`, `Abott`) — zero ambiguous duplicates.
  - `sales_items` & `batches`: 1 existing linked item — preserved untouched.

---

## 2. Schema Changes & Migration Safety

- **Migration:** `data/migrations/003_medicine_variants.sql` (reversible via `data/migrations/003_medicine_variants_rollback.sql`).
- **`medicines` Table:**
  - Added `sku VARCHAR(100) DEFAULT NULL` after `barcode` (no duplicate columns created).
  - Added search indexes `idx_medicines_sku`, `idx_medicines_generic`, `idx_medicines_strength`.
  - **No unique constraint** on `name` or `generic_name`, allowing multiple strengths, dosage forms, and manufacturers of the same medicine/generic.
- **`batches` Table:**
  - Added `selling_price DECIMAL(10,2) DEFAULT NULL` after `purchase_price`.
  - Added `po_id INT DEFAULT NULL` after `supplier_id` with `idx_batches_po` for full purchase-order traceability.

---

## 3. Medicine Identity & Duplicate Validation (`public/admin/medicines.php`)

- Removed the blind uniqueness block on `medicines.name`.
- Added separate `sku` input field in Section 3 (Inventory Identification) of the Add/Edit Medicine modal, with hard uniqueness checks only on non-empty `barcode` and `sku`.
- Added **composite variant identity warning** (`name` + `generic_name` + `strength` + `dosage_form` + `company`): warns when an identical variant already exists and provides a `confirm_duplicate` checkbox if the user intentionally wants to proceed, while allowing different strengths (`500 mg` vs `650 mg`), dosage forms (`Tablet` vs `Syrup`), and manufacturers (`Sun Pharma` vs `Cipla`) without friction.

---

## 4. POS & Purchase Integration

- **Shared Helpers (`helpers/functions.php`):**
  - `medVariantLabel(array $m)`: Builds unambiguous variant display names (e.g., `Paracetamol 500 mg Tablet`, `Paracetamol 120 mg/5 ml Syrup`) without duplicating strength/form if already present in `name`.
  - `medVariantSearchText(array $m)`: Indexes `name`, `generic_name`, `composition`, `strength`, `dosage_form`, `company`, `barcode`, and `sku`.
- **POS (`public/admin/sales.php` & `public/admin/get_batches.php`):**
  - Uses `medVariantLabel()` and `medVariantSearchText()` in the searchable Medicine dropdown.
  - `get_batches.php` loads only active, non-expired (`expiry_date >= CURDATE()`), in-stock (`quantity > 0`) batches belonging strictly to the selected `medicine_id`, sorted by FEFO (`expiry_date ASC`).
- **Purchases (`public/admin/purchase.php`):**
  - PO creation dropdown uses `medVariantLabel()` so the exact variant is ordered.
  - Stock receiving (`receive_po`) creates/updates batches strictly for `po_items.medicine_id`, recording `po_id` and `selling_price`.

---

## 5. Test Results

- **PHP Syntax (`php -l`)**: `helpers/functions.php`, `public/admin/medicines.php`, `public/admin/sales.php`, `public/admin/purchase.php`, `public/admin/get_batches.php` — 0 syntax errors.
- **12-Point Variant & FEFO Test Suite (`9/9` assertions passed, `0` failed)**:
  1. Same generic with `500 mg` and `650 mg` stored as distinct medicine IDs.
  2. Same generic with `Tablet` and `Syrup` stored separately with clean `medVariantLabel()`.
  3. Same strength from two manufacturers (`Sun Pharma` vs `Cipla`) stored separately.
  4. Multiple batches per variant isolated from other variants.
  5. POS search text indexes generic, strength, dosage form, SKU, and manufacturer.
  6. Variant-isolated batch loading + FEFO selection (`B-EARLY` selected before `B-LATE`).
  7. Purchase receiving traces `po_id` and `selling_price` to exact variant.
  8. Variant stock calculation (`500mg = 40`, `650mg = 50`).
  9. Historical `sales_items` references preserved intact.
