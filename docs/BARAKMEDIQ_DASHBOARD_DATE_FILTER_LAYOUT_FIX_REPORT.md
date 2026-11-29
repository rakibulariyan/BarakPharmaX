# BarakMediQ — Dashboard Date Filter Layout Fix Report

**Date:** 2026-11-29  
**Branch:** `main`  
**Scope:** `helpers/functions.php`, `assets/css/erp-theme.css`, `public/admin/dashboard.php`

---

## 1. Root Cause of Vertical Layout Issue

1. **Missing CSS Cache-Busting (`assetUrl()`):** `helpers/functions.php` served `assets/css/erp-theme.css` without a `?v=<mtime>` query parameter, causing browsers with a cached `erp-theme.css` to miss the `.dash-date-popover { display: none; position: absolute; }` rules and render the From/To date form inline in normal document flow inside `.page-actions`.
2. **Header Flex Wrapping:** `.page-hdr` and `.page-actions` allowed wrapping on desktop, and lacked `align-items: center` and `flex-wrap: nowrap` on `.dash-page-hdr`.

---

## 2. Fixes Implemented

- **`helpers/functions.php` (`assetUrl()`):** Appended `?v=<filemtime>` to local asset URLs so updated CSS/JS is always fetched immediately after deployment.
- **`public/admin/dashboard.php`:**
  - Added `style="display:none"` defense-in-depth directly on `#dashDatePopover` (toggled via JS alongside `.open`), guaranteeing the popover never renders in document flow.
  - Updated the compact trigger to display `[Calendar] Today ▼` by default and `[Calendar] Custom: 06 Nov – 29 Nov ▼` when a custom range is active.
  - Added `.dash-page-hdr` class on the dashboard header row.
- **`assets/css/erp-theme.css`:**
  - Added `.dash-page-hdr { align-items: center; flex-wrap: nowrap; }` and `.dash-page-hdr .page-actions { flex-wrap: nowrap; flex-shrink: 0; }` on desktop, wrapping cleanly below `992px`.
  - Added `white-space: nowrap; max-width: 240px;` on `.dash-date-trigger`.

---

## 3. Regression Test Results (Headless Chrome)

| Check | Result |
|---|---|
| `1920px` Desktop Header | `45px` height, `sameRow: true`, `popDisplay: "none"`, `overflow: false` |
| `1366px` Desktop Header | `45px` height, `sameRow: true`, `popDisplay: "none"`, `overflow: false` |
| `768px` Tablet | `overflow: false` |
| `390px` Mobile | `overflow: false` |
| Today Default | `btnLbl: "Today"`, automatic Today figures |
| Popover Open / Escape / Outside Click | Opens (`block`), closes on `Escape` (`none`), closes on outside click (`none`) |
| Custom Range (`06 Nov – 29 Nov`) | `btnLbl: "Custom: 06 Nov – 29 Nov"`, `netRev: "₹200.00"`, popover closes |
| Reset | Restores `btnLbl: "Today"`, closes popover |
| Light & Dark Themes | Both verified |

### Screenshots
- `fix_dash_1366_light.png` (Compact `45px` header, `Today ▼`, Light theme, 1366px)
- `fix_dash_1366_dark_pop.png` (Anchored popover open, Dark theme, 1366px)
- `fix_dash_390_mobile.png` (Mobile 390px, zero horizontal overflow)

---

## 4. Remaining Issues

None. All 13 regression checks passed.
