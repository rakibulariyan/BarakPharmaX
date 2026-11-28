# BARAKMEDIQ — SIDEBAR COLLAPSE FIX REPORT

**Scope:** Fix desktop collapsed sidebar (`body.sb-collapsed`) icon-only rail rendering.

---

## 1. Root Cause

In [views/layout_admin.php](file:///c:/laragon/www/pharma/views/layout_admin.php#L61-L68), `_navItem()` rendered:
```html
<li><a href="..." class="..."><span class="ni"><svg>...</svg></span>Dashboard<span class="sb-badge">...</span></a></li>
```
Because the icon `<span class="ni">` was a `<span>` while the text label (`Dashboard`) was an unwrapped text node, the CSS selector in [assets/css/erp-theme.css](file:///c:/laragon/www/pharma/assets/css/erp-theme.css) (`body.sb-collapsed .sb-nav a span { display: none; }`) **hid the `<span class="ni">` icons** and left the unwrapped text labels visible, causing text wrapping and clipping inside the collapsed rail.

---

## 2. Files Modified

| File | Changes |
| :--- | :--- |
| [views/layout_admin.php](file:///c:/laragon/www/pharma/views/layout_admin.php#L64-L68) | Wrapped the menu label in `<span class="sb-lbl">` and added `title` and `aria-label` attributes on each `<a ...>` for accessible tooltips and screen-reader labels when collapsed. |
| [assets/css/erp-theme.css](file:///c:/laragon/www/pharma/assets/css/erp-theme.css#L171-L220) | Updated `@media (min-width: 1025px)` `body.sb-collapsed` rules: set sidebar to `76px` (`min-width: 76px`, `margin-left: 76px` on `.main-content`), centered `.sb-head` logo, hid `.sb-lbl` / `.sb-badge` / `.sb-title` / `.sb-portal` / `.sb-group-btn` / `.sb-foot` (instead of `.sb-nav a span`), forced `.sb-nav a .ni` visible (`display: flex !important`), centered `44px x 40px` icon buttons with `white-space: nowrap; overflow: hidden`, and preserved `.sb-nav.collapsed` icons when collapsed. |

---

## 3. CSS Selectors Corrected

- **Removed:** `body.sb-collapsed .sb-nav a span` (which accidentally matched `.ni` icon spans).
- **Added / Updated:**
  - `body.sb-collapsed .sidebar` (`width: 76px; min-width: 76px; overflow-x: hidden; overflow-y: auto;`)
  - `body.sb-collapsed .main-content` (`margin-left: 76px;`)
  - `body.sb-collapsed .sb-head` (`justify-content: center; padding: 16px 0 14px;`)
  - `body.sb-collapsed .sb-lbl` (hides only the text label, leaving `.ni` visible)
  - `body.sb-collapsed .sb-nav a` (`44px x 40px`, centered flex, `white-space: nowrap; overflow: hidden;`)
  - `body.sb-collapsed .sb-nav a .ni` (`display: flex !important; width: 20px; height: 20px; flex-shrink: 0; opacity: 1;`)

---

## 4. Verification & Limitations

- **Executed & Passed:**
  - `php -l views/layout_admin.php`: `0` syntax errors.
  - `sidebar_verify.php`: Verified `_navItem()` outputs `<span class="ni">...</span><span class="sb-lbl">Dashboard</span>`, `title="Dashboard"`, `aria-label="Dashboard"`, and `erp-theme.css` targets `.sb-lbl` + `76px` rail without hiding `.ni`.
- **Not Executed (Browser Screenshots):**
  - Live Chrome screenshots of the expanded/collapsed states could not be captured from this environment because Chrome remote debugging (`DevToolsActivePort`) is not enabled. Please hard-refresh (`Ctrl+F5`) the dashboard in your browser to visually confirm the `76px` icon-only rail in both Light and Dark themes.
