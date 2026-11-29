# BarakMediQ — Medicine Sample CSV, Import & Export Update Report

**Date:** 2026-11-29  
**Branch:** `main`  
**Scope:** `public/admin/medicines.php`

---

## 1. Final CSV Headers

### Sample CSV & Import Headers (13 columns)
```csv
name,generic,composition,strength,company,dosage_form,hsn,barcode,gst,rack,min_stock,status,description
```

### Export CSV / XLSX Headers (17 columns)
```csv
medicine_id,name,generic,composition,strength,manufacturer,dosage_form,hsn,gst,barcode,rack,current_stock,min_stock,status,description,created_at,updated_at
```

---

## 2. Import Field Mappings

| CSV Header | Accepted Aliases | Database Column | Validation / Rule |
|---|---|---|---|
| `name` | `medicine_name`, `medicine` | `medicines.name` | Required |
| `generic` | `generic_name` | `medicines.generic_name` | Optional |
| `composition` | — | `medicines.composition` | Optional |
| `strength` | — | `medicines.strength` | Optional |
| `company` | `manufacturer` | `medicines.company` | Optional |
| `dosage_form` | `form`, `category` | `medicines.dosage_form` | Validated against `DOSAGE_FORMS` when non-empty |
| `hsn` | `hsn_code` | `medicines.hsn_code` | Optional |
| `barcode` | `sku` | `medicines.barcode` | Unique across DB & file when non-empty |
| `gst` | `gst_percent`, `gst_rate` | `medicines.gst_percent` | Numeric, `0 <= gst <= 28` |
| `rack` | `rack_location` | `medicines.rack_location` | Optional |
| `min_stock` | — | `medicines.min_stock` | Non-negative integer (`>= 0`) |
| `status` | — | `medicines.status` | `active` or `inactive` (defaults to `active`) |
| `description` | — | `medicines.description` | Optional |

---

## 3. Export Field Mappings & Filter Behavior

- **Shared Filter Helper (`_medFilteredAll()`):** Export CSV and Export XLSX respect active `q` (search keyword), `fcat` (category / dosage form), and `fstatus` (status) filters and export **all** matching records across all pagination pages.
- **Current Stock (`_medStockMap()`):** Calculated dynamically from `batches` (`quantity > 0` and non-expired) — matching the Medicine Master List table.
- **Inventory Rule:** `current_stock` is **never** imported as a medicine master field; import never silently creates stock without batch/cost/MRP/expiry records.

---

## 4. Security Measures

- **UTF-8 BOM (`\xEF\xBB\xBF`):** Prepended to Sample CSV and Export CSV for Microsoft Excel compatibility.
- **Formula-Injection Protection:** `csvSafe()` applied to all text fields in both CSV and XLSX exports.
- **No Internal Notes / Sensitive Fields:** `notes` (internal notes), passwords, and session fields are excluded from exports.
- **Transactional Import:** `import_confirm` runs inside `$db->pdo()->beginTransaction()` / `commit()` / `rollBack()`.

---

## 5. Files Modified

- `public/admin/medicines.php` (Sample CSV, `mapImportRow()`, `import_preview`, `import_confirm`, `_medStockMap()`, `_medFilteredAll()`, `export_csv`, `export_xlsx`, and filtered Export menu URLs).

---

## 6. Test Results

- **PHP Syntax (`php -l`)**: `public/admin/medicines.php` — 0 syntax errors.
- **Import / Export / Security Suite (`6/6` grouped assertions passed, `0` failed)**:
  - Sample CSV outputs UTF-8 BOM, exact 13 headers, and 3 example rows.
  - Import preview validates valid rows (including optional-only rows) and rejects invalid GST (`45`), invalid `dosage_form` (`LiquidRocket`), and negative `min_stock` (`-5`), while ignoring `current_stock`.
  - Export CSV outputs UTF-8 BOM, exact 17 headers, `current_stock`, and excludes internal `notes`.
  - Export CSV respects `q` search filter.
  - Export XLSX produces valid `PK` Zip/OOXML archive.
  - `csvSafe()` neutralizes `=`, `+`, `-`, `@` formula prefixes.
