# BarakMediQ — Compact Dashboard Date Filter Report

**Date:** 2026-11-29  
**Branch:** `main`  
**Scope:** `public/admin/dashboard.php`, `assets/css/erp-theme.css`

---

## 1. Original Dashboard UI Restored

Restored the exact original dashboard layout, card dimensions, grid structure, typography, and spacing from `HEAD:public/admin/dashboard.php`:
- Original **Financial Overview** (4 equal cards: Net Revenue, Gross Profit (COGS), Purchase Expenses, Returns).
- Original **Operational Metrics** (4 equal cards: Stock Units, Medicines, Customers, Suppliers — current state, never date-filtered).
- Original **Period Sales Highlights** (2 cards: Selected Net Sales + Monthly Net Sales).
- Original **Analytics** (2 equal cards: Revenue Analytics Chart.js + Top Medicines).
- Original **Inventory Intelligence** (2 equal cards: Low / Out of Stock + Expiry Alerts — current state).
- Original **Recent Sales** (full-width 12-column table).

Removed all preset date buttons, permanent date-input panels, extra rows, and comparison badges.

---

## 2. Compact Custom Date Picker

- **Default Behavior:** Opens on **Today** (`Today` indicator in subtitle, `[Calendar Icon] Custom Date` button in `.page-actions`).
- **Popover Controls:** Clicking `Custom Date` opens a compact `.dash-date-popover` (`280px` wide) containing only:
  - `From Date`
  - `To Date`
  - `Reset` button (restores Today's figures and closes popover)
  - `Apply` button (validates `From Date <= To Date`, refreshes date-filtered metrics via AJAX, updates active label to `Custom: DD MMM YYYY – DD MMM YYYY`, and closes popover)
- **Keyboard & Theme Support:** Closes on `Escape` or outside click; supports both Light and Dark themes and responsive mobile alignment.

---

## 3. Backend & Financial Integrity

- Reuses `parseDashboardDateRange()` and `getDashboardPeriodData()` in `helpers/dashboard_analytics.php` (parameterized PDO queries, `Asia/Kolkata` timezone, strict `Y-m-d` validation, `start_date <= end_date` check).
- Date-filtered: Net Revenue, Gross Profit (COGS), Purchase Expenses (received POs), Returns, Selected Net Sales, Revenue Analytics chart, Top Medicines, Recent Sales, and Operating Expenses note.
- Current-state (never date-filtered): Stock Units, Medicines, Customers, Suppliers, Low/Out of Stock, and Expiry Alerts.

---

## 4. Files Changed

| File | Change |
|---|---|
| `public/admin/dashboard.php` | Restored original dashboard UI; defaulted to `today`; added compact `Custom Date` popover + AJAX refresh |
| `assets/css/erp-theme.css` | Added `.dash-date-wrap`, `.dash-date-trigger`, `.dash-date-popover` styles for Light/Dark & mobile |

---

## 5. Verification Results (Headless Chrome)

1. **Default Today state (`1366px`, Light)**: `periodSub = "Today"`, `btnLbl = "Custom Date"`, `popOpen = false`, `presetBtns = 0`, `overflow = false`.
2. **Invalid range (`2026-12-31` to `2026-01-01`)**: Inline error `"From Date cannot be later than To Date."`, popover stays open, no unnecessary refresh.
3. **Valid custom range (`2026-01-01` to `2026-12-31`)**: Updates label to `"Custom: 01 Jan 2026 – 31 Dec 2026"`, Net Revenue updates to `"₹200.00"`, popover closes.
4. **Reset**: Restores `"Today"`, `"Custom Date"`, and closes popover.
5. **Mobile (`390px`, Light)**: `overflow = false`.

### Screenshots
- `compact_dash_light_1366.png` (Default Today, Light theme, 1366px)
- `compact_dash_dark_popover_1366.png` (Custom Date popover open, Dark theme, 1366px)
- `compact_dash_mobile_390.png` (Mobile responsive, 390px)
