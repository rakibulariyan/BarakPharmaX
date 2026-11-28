# BarakMediQ — POS Searchable Dropdown Rendering Fix Report

**Date:** 2026-11-28  
**Scope:** New Sale / POS Searchable Select Controls (`customer_id`, `medicine_id`, `batch_id`)

---

## 1. Root Cause

1. **Primary Cause — Bootstrap 5 `.placeholder` Class Collision:**
   - `views/layout_admin.php` loads Bootstrap 5.3.3 (`bootstrap.min.css`) before `assets/css/app.css` and `assets/css/erp-theme.css`.
   - `assets/js/app.js` assigned the `placeholder` class to `span.srch-sel-text` whenever a `<select data-searchable>` had an empty value (`sel.value === ''`).
   - Bootstrap 5 defines `.placeholder` as its skeleton loader utility (`background-color: currentcolor; opacity: .5; cursor: wait; min-height: 1em;`), while `assets/css/app.css` only overrode `color: var(--g5)`.
   - Consequently, the entire `flex: 1` text span inside `.srch-sel-display` rendered as a **solid grey rectangular bar** obscuring the placeholder text in both Light and Dark themes.

2. **Secondary Issues Identified & Fixed:**
   - **Dark Mode Inline Style Override (`assets/js/app.js`):** `applyDesktopStyle()`, `applyMobileStyle()`, and `renderOpts()` applied hardcoded light-mode inline styles (`#fff`, `#0a2342`, `#374151`, `#f0f4f8`), overriding `[data-theme="dark"]` rules in `assets/css/erp-theme.css`.
   - **Batch Re-initialization & DOM Leak (`assets/js/app.js`):** `buildSearchSelect()` did not store `sel._srchPanel = panel`, so `loadBatches()` leaked orphaned `.srch-sel-panel` elements in `document.body` on each medicine change, and `!med.value` / fetch error paths did not refresh the searchable select display.
   - **Keyboard Navigation, Disabled Options & ARIA (`assets/js/app.js`):** Added `ArrowDown`/`ArrowUp`/`Enter`/`Escape` keyboard navigation inside the open search input, `o.disabled` visual/interactive handling (`.srch-sel-opt.disabled`, `aria-disabled="true"`), and `aria-expanded` state updates on `.srch-sel-display`.
   - **F4 Shortcut (`assets/js/erp-theme.js`):** Updated `F4` to focus/open the Customer `.srch-sel-display` instead of the visually hidden `<select>`.

---

## 2. Files Modified

- [app.css](file:///c:/laragon/www/pharma/assets/css/app.css): Renamed placeholder state to `.srch-sel-placeholder` (with `.placeholder` safety reset `background: transparent; opacity: 1; cursor: inherit; min-height: 0;`), and moved panel, header, search input, option, hover/highlight, selected, and disabled styles into CSS classes.
- [erp-theme.css](file:///c:/laragon/www/pharma/assets/css/erp-theme.css): Added `[data-theme="dark"]` rules for `.srch-sel-display`, `.srch-sel-text`, `.srch-sel-panel`, `.srch-sel-input`, and `.srch-sel-opt` (including `.highlighted`, `.selected`, `.disabled`, and `.no-results`).
- [app.js](file:///c:/laragon/www/pharma/assets/js/app.js): Replaced `.placeholder` with `.srch-sel-placeholder`, removed inline light-mode `cssText` overrides, extracted `rebuildSearchSelect()` for `loadBatches()`, stored `sel._srchPanel`, and added keyboard navigation, disabled option handling, and `aria-expanded` toggling.
- [erp-theme.js](file:///c:/laragon/www/pharma/assets/js/erp-theme.js): Updated `F4` shortcut to target `.srch-sel-display` for `customer_id`.
- [sales.php](file:///c:/laragon/www/pharma/public/admin/sales.php): Updated `data-placeholder` attributes to `"Select customer (Walk-in)"`, `"Search or select medicine"`, and `"Select batch"`.

---

## 3. Tests Performed & Verification Results

- **PHP Syntax Check:** `php -l c:\laragon\www\pharma\public\admin\sales.php` → **Passed** (`No syntax errors detected`).
- **Headless Chrome (CDP) Visual & Functional Verification:**
  Executed against the exact production CSS/JS (`bootstrap@5.3.3`, `app.css`, `erp-theme.css`, `app.js`, `erp-theme.js`) in a local HTML verification harness replicating `public/admin/sales.php` markup (live admin session credentials were not provided):
  - **Light Mode Initial State:** `customer_id`, `medicine_id`, and `batch_id` all rendered with `textBg: "rgba(0, 0, 0, 0)"`, `textOpacity: "1"`, `dispBg: "rgb(255, 255, 255)"`, `dispHeight: 38`, and readable placeholder text.
  - **Customer Search & Selection:** Filtering `"Amina"` and selecting updated display text to `"Amina Begum — 9876543210"`.
  - **Empty Search:** Typing `"zzzzz"` displayed `"No results found"`.
  - **Medicine Keyboard Navigation & Batch Loading:** Filtering `"Para"` and pressing `ArrowDown` + `Enter` selected `"Paracetamol 500mg"` and populated the Batch dropdown.
  - **Batch Options & Disabled State:** Valid batch (`Batch B-2026A (Stock:45 Exp:12/2027)`) and disabled batch (`Batch B-OLD (Stock:0 — Out of stock)`, `disabled: true`, `opacity: "0.65"`) rendered distinctly; selecting the valid batch updated Stock (`45`) and MRP (`₹25.00`).
  - **Dark Mode (`data-theme="dark"`):** Verified `dispBg: "rgb(16, 36, 61)"`, `panelBg: "rgb(20, 44, 73)"`, and `textColor: "rgb(241, 245, 249)"`.
  - **Collapsed Sidebar:** Verified dropdowns remain aligned and readable.
  - **Console & Page Errors:** `0` console errors, `0` uncaught exceptions.

### Screenshots Captured
- `pos_dropdown_light_initial.png`
- `pos_dropdown_light_batch_open.png`
- `pos_dropdown_dark_open.png`
- `pos_dropdown_collapsed_sidebar.png`

---

## 4. Remaining Notes

- Live end-to-end verification inside an authenticated Admin session at `http://localhost/pharma/index.php?p=sales` should be confirmed after signing in, as the headless Chrome run used a local harness with production assets rather than an authenticated PHP session.
