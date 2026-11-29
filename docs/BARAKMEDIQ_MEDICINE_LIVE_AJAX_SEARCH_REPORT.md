# BarakMediQ — Medicine Live AJAX Search & Auto-Filtering Report

**Date:** 2026-11-29  
**Branch:** `main`  
**Scope:** `public/admin/medicines.php`, `assets/css/erp-theme.css`

---

## 1. AJAX Endpoint

- **Endpoint:** `index.php?p=medicines&ajax=1&q=...&fcat=...&fstatus=...&per_page=...&page=...`
- **Authorization:** Protected by `requireStaff()` at the top of `public/admin/medicines.php`.
- **Response Format (JSON):**
  - `ok`, `q`, `fcat`, `fstatus`, `total`, `page`, `pages`, `per_page`, `start_rec`, `end_rec`, `empty`, `tbody_html` (with fresh `csrfField()` tokens for Archive/Delete actions), `pager_html`, `export_qs`.

---

## 2. Searchable Fields & Filtering

Searches across **8 fields** using case-insensitive `LIKE ?` PDO prepared statements (whitespace normalized via `preg_replace('/\s+/', ' ', ...)`):
1. `name` (Medicine Name)
2. `generic_name` (Generic Name)
3. `composition` (Composition)
4. `strength` (Strength)
5. `company` (Manufacturer)
6. `barcode` (Barcode)
7. `sku` (SKU)
8. `hsn_code` (HSN Code)

Automatically combines Search (`#lsearch`) + Category (`#medFilterCat`) + Status (`#medFilterStatus`) + Page Size (`#medPerPage`) + Pagination (`#medPagerControls`), and syncs Export CSV/XLSX links dynamically.

---

## 3. Debounce, Request Cancellation & History

- **300ms Debounce:** Typing in `#lsearch` waits `300ms` after the last keystroke before sending `fetch()`.
- **`AbortController` + Sequence ID (`reqSeq`):** Aborts any in-flight request when new input arrives and ignores any out-of-order response (`mySeq !== reqSeq`).
- **Browser History:** Updates URL query parameters via `history.pushState` / `replaceState` and handles `popstate` for Back/Forward navigation.

---

## 4. SQL Optimization & Security

- Server-side `COUNT(*)` + `ORDER BY name ASC, id ASC LIMIT ? OFFSET ?` with bound `PDO::PARAM_INT` values.
- Aggregated batch-stock query scoped only to the visible page's `medicine_id`s (zero N+1 queries).
- `EXPLAIN` verified (`estimated rows = 25` with `LIMIT 25`).
- No raw SQL interpolation; internal DB errors are never exposed to the browser.

---

## 5. Test Results

- **PHP Syntax (`php -l`)**: `public/admin/medicines.php` — 0 syntax errors.
- **Backend AJAX & EXPLAIN Tests (`7/7` passed, `0` failed)**:
  - All records: `total=1374`, `pages=55`.
  - Partial search `'  Para  '`: `92` matches.
  - Strength search `'500'`: `193` matches.
  - Manufacturer search `'Abbott'`: `75` matches.
  - No-results `'__ZZZ_NO_MATCH_999__'`: `empty=true`, `total=0`.
  - Combined `q=Para` + `fcat=Tablet` + `fstatus=active` + `per_page=50`: `page=1`, `per_page=50`.
- **Headless Chrome Live Typing Test**:
  - Typing `'Para'` auto-updated table (`92 result(s)`, `Showing 1–25 of 92 medicines`), showed clear icon, and synced URL.
  - Empty search showed `No medicines found matching your search.` + `Clear Search`.
  - Clicking clear icon restored all `1,374 result(s)`.
  - `overflow1366: false`, `overflow390: false`.

---

## 6. Remaining Issues

None.
