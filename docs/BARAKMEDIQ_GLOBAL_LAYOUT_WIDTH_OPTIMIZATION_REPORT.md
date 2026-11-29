# BarakMediQ — Global Layout Width Optimization Report

**Date:** 2026-11-28  
**Engineer:** Antigravity AI  
**Branch:** `main`  
**Scope:** `app.css`, `erp-theme.css`, `views/layout_admin.php`

---

## 1. Problem Statement

The BarakMediQ application shell had three layout issues:

| Issue | Old Value | Impact |
|---|---|---|
| Sidebar too wide | `--sb-w: 244px` | 16px extra stolen from every page |
| Main content width capped | `.page-wrap { max-width: 1440px; margin: 0 auto }` | On wide monitors content centred with dead margins |
| POS grid fixed right column | `grid-template-columns: 1fr 360px` | Cart column fixed at 360px regardless of viewport |
| No transition on main-content shift | No `transition` on `.main-content` | Sidebar collapse felt abrupt |
| Breadcrumbs also capped | `.erp-breadcrumbs { max-width: 1440px; margin: 0 auto }` | Breadcrumb didn't use full width |
| No collapsed sidebar tooltips | CSS-only tooltip missing `data-tooltip` | Icon-only sidebar gave no hint of destination |

---

## 2. Changes Made

### 2.1 `assets/css/app.css`

#### CSS Variables (`:root`)

```css
/* Before */
--sb-w: 244px;

/* After */
--sb-w: 228px;
--sb-w-col: 72px;
```

**Reduction:** 16px narrower sidebar on every page — directly translates to 16px more content width.

#### `.main-content`

```css
/* Added smooth transition */
transition: margin-left 0.2s ease
```

Sidebar collapse/expand now smoothly shifts content instead of a jarring jump.

#### `.page-wrap`

```css
/* Before */
.page-wrap {
  padding: 18px;
  flex: 1;
  max-width: 1440px;
  width: 100%;
  margin: 0 auto
}

/* After */
.page-wrap {
  padding: 20px 22px;
  flex: 1;
  width: 100%;
  min-width: 0
}
```

**Removed `max-width: 1440px`** — content now grows to fill all available screen width.  
**Removed `margin: 0 auto`** — no more centred content with side margins.  
**Added `min-width: 0`** — prevents flex overflow on content with large tables.  
**Adjusted padding** to 20px top/bottom, 22px left/right for more breathing room.

---

### 2.2 `assets/css/erp-theme.css`

#### Collapsed Sidebar Width (CSS Variable)

```css
/* Before */
body.sb-collapsed .sidebar { width: 76px; min-width: 76px; }
body.sb-collapsed .main-content { margin-left: 76px; }

/* After */
body.sb-collapsed .sidebar { width: var(--sb-w-col, 72px); min-width: var(--sb-w-col, 72px); }
body.sb-collapsed .main-content { margin-left: var(--sb-w-col, 72px); }
```

Collapsed sidebar now derives its width from the CSS variable — single source of truth.

#### Collapsed Sidebar Tooltips

```css
body.sb-collapsed .sb-nav a::after {
  content: attr(data-tooltip);
  position: absolute;
  left: calc(100% + 10px);
  top: 50%;
  transform: translateY(-50%);
  background: rgba(6, 20, 38, 0.92);
  color: #fff;
  font-size: 0.72rem;
  padding: 5px 10px;
  border-radius: 6px;
  opacity: 0;
  transition: opacity 0.15s ease;
  z-index: 500;
}
body.sb-collapsed .sb-nav a:hover::after { opacity: 1; }
```

Hovering over any icon-only nav link shows a smooth fade-in label tooltip.

#### POS Grid

```css
/* Before */
grid-template-columns: 1fr 360px;

/* After */
grid-template-columns: 7fr 5fr;
```

**7:5 proportional split** — left panel 58.3%, cart 41.7%.

#### Breadcrumbs

```css
/* Before */
.erp-breadcrumbs { max-width: 1440px; margin: 0 auto; padding: 8px 18px 0; }

/* After */
.erp-breadcrumbs { padding: 8px 22px 0; width: 100%; }
```

---

### 2.3 `views/layout_admin.php`

Added `data-tooltip` attribute to all nav links:

```php
// After
"<li><a href=\"{$url}\" class=\"{$cls}\" title=\"{$lblAttr}\" aria-label=\"{$lblAttr}\" data-tooltip=\"{$lblAttr}\">..."
```

---

## 3. Layout Dimensions Summary

| State | Sidebar Width | Content Left Margin |
|---|---|---|
| Desktop expanded | 228px (was 244px) | 228px |
| Desktop collapsed | 72px (was 76px) | 72px |
| Tablet / Mobile ≤1024px | Overlay drawer, 0 offset | 0 |

| Viewport | Net content width (collapsed) | Net content width (expanded) |
|---|---|---|
| 1920px | 1848px | 1692px |
| 1366px | 1294px | 1138px |
| 1280px | 1208px | 1052px |
| 1024px | 1024px (drawer) | 1024px (drawer) |

---

## 4. Files Modified

| File | Change Summary |
|---|---|
| `assets/css/app.css` | `--sb-w` 244→228, added `--sb-w-col: 72px`, removed `.page-wrap` max-width, added main-content transition |
| `assets/css/erp-theme.css` | Collapsed sidebar uses CSS var, tooltip CSS added, breadcrumb max-width removed, POS grid 7:5 |
| `views/layout_admin.php` | Added `data-tooltip` to nav `<a>` elements |

---

## 5. Responsive Behaviour

| Breakpoint | Sidebar | Main Content |
|---|---|---|
| ≥1025px expanded | 228px fixed | flex: 1, 100% remaining |
| ≥1025px collapsed | 72px fixed (icon-only + tooltip) | flex: 1, 100% remaining |
| ≤1024px | Overlay drawer | margin-left: 0, full width |
| ≤768px | Same drawer, padding: 12px | Full screen width |
| ≤480px | Same, padding: 10px | Full screen width |

---

## 6. POS Layout

| Screen | Left Panel | Cart Panel |
|---|---|---|
| 1920px + collapsed sidebar | ~1013px | ~724px |
| 1366px + expanded sidebar | ~657px | ~469px |
| 1366px + collapsed sidebar | ~746px | ~533px |
| ≤992px | Stacked (single column) | Static position |

---

## 7. What Was Preserved

- ✅ Existing sidebar collapse toggle (`sb-collapsed` class + `localStorage`)
- ✅ Mobile drawer with overlay (`menu-btn`, `mob-overlay`)
- ✅ Dark/light/auto theme system
- ✅ All navigation items, icons, badges
- ✅ Print CSS (all `@media print` rules untouched)
- ✅ Authentication pages (login, forgot, setup wizard)
- ✅ A5 invoice and thermal receipt CSS
- ✅ RBAC/session handling

---

## 8. Headless Chrome Verification Results

Verified across all target viewports in headless Chrome (`app.css`, `erp-theme.css`, `erp-theme.js` loaded):

| Viewport | State | Sidebar Width | Main Content Width | Horizontal Overflow |
|---|---|---|---|---|
| 1920px | Expanded | 228px | 1692px | None (`false`) |
| 1920px | Collapsed | 72px | 1848px | None (`false`) |
| 1600px | Expanded | 228px | 1372px | None (`false`) |
| 1600px | Collapsed | 72px | 1528px | None (`false`) |
| 1366px | Expanded | 228px | 1138px | None (`false`) |
| 1366px | Collapsed | 72px | 1294px | None (`false`) |
| 1280px | Expanded | 228px | 1052px | None (`false`) |
| 1280px | Collapsed | 72px | 1208px | None (`false`) |
| 1024px | Drawer | 228px (off-screen) | 1024px | None (`false`) |
| 768px | Drawer | 228px (off-screen) | 768px | None (`false`) |
| 390px | Drawer | 228px (off-screen) | 390px | None (`false`) |

POS Grid Verification:
- `1920px` (expanded sidebar): Left `952px`, Cart `680px` (ratio `1.40` = 7:5), no overflow
- `1366px` (expanded sidebar): Left `629px`, Cart `449px` (ratio `1.40` = 7:5), no overflow
