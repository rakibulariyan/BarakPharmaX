# BarakMediQ — Animated Gradient Login Left Panel Redesign Report

**Date:** 2026-11-28  
**Scope:** Left Brand & Promotional Panel (`public/admin/login.php` and `assets/css/erp-theme.css`)

---

## 1. Visual & Animation Implementation

1. **Multi-Layer Animated Gradient Background (`.auth-brand-panel`):**
   - Deep navy base gradient: `linear-gradient(135deg, #061426 0%, #0B2545 48%, #044A85 100%)`.
   - Technology dot-matrix overlay (`::before` `radial-gradient` at `26px` grid).
   - Two pre-baked radial-gradient ambient glow orbs (`::after` and `.auth-glow-orb`) animated smoothly using GPU-composited `transform: translate3d(...) scale(...)` (`authOrbFloat` 18s and `authOrbDrift` 22s, `ease-in-out infinite alternate`) — avoiding continuous `filter: blur()` repaints.
   - Respects `@media (prefers-reduced-motion: reduce)` by disabling orb animations and hover transitions.
2. **Hero Content & 2×2 Feature Card Grid (`.auth-feat-grid`):**
   - Headline: `"Smarter "` + `<span class="auth-hero-accent">Pharmacy Management.</span>` (`#38BDF8` accent).
   - Supporting description: `"One intelligent platform to manage inventory, streamline billing, control purchases and understand your pharmacy business."`
   - Four translucent feature cards (`rgba(255, 255, 255, 0.05)` with `rgba(148, 190, 230, 0.16)` border):
     1. **Smart Inventory Management**
     2. **Smart POS & Billing**
     3. **Business Analytics**
     4. **Secure Multi-Portal Access**
3. **Lightweight Ecosystem SVG Visual (`.auth-eco-visual`):**
   - Inline `<svg>` showing connected `BATCHES (Expiry & Stock)` → `POS & GST (A5 & 80mm/58mm)` → `ANALYTICS (COGS & Ledger)` nodes with dashed cyan connectors.
4. **Right-Side Login Form Preserved:**
   - All existing right-side fields, show/hide password toggle, Forgot Password, Supplier/Patient portal buttons, CSRF protection, and PHP authentication logic remain unchanged.

---

## 2. Files Modified

- [login.php](file:///c:/laragon/www/pharma/public/admin/login.php)
- [erp-theme.css](file:///c:/laragon/www/pharma/assets/css/erp-theme.css)

---

## 3. Verification Results

- **PHP Syntax Check:** `php -l c:\laragon\www\pharma\public\admin\login.php` → **Passed** (`No syntax errors detected`).
- **Live Laragon + Headless Chrome (CDP):**
  - **Desktop (`1440×900`, `login_desktop.png`):** `brandWidth: 825`, `formPanelWidth: 597`, `overflowX: false`, `hasCsrf: true`, `0` console errors.
  - **Tablet (`820×1024`, `login_tablet.png`):** 1-column feature list, ecosystem SVG hidden for clean vertical fit, `overflowX: false`.
  - **Mobile (`390×844`):** Compact `#0B2545` top bar, `brandPanelHidden: true`, `overflowX: false`.
  - **200% Zoom (`720×450`, `2x`):** `overflowX: false`.
  - **Interactions & Routes:** Password visibility toggle, empty-submit validation, `forgot_password&portal=admin`, `sup_login`, and `cust_login` (`HTTP 200`) all verified with `0` console errors.
