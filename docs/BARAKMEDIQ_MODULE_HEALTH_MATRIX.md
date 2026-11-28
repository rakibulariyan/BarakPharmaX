# BARAKMEDIQ — MODULE HEALTH MATRIX

| Module | Frontend | Backend | Database | Security | UI/UX | Test Status | Overall |
|---|---|---|---|---|---|---|---|
| **Authentication** | Good | Good | Good | Good | Good (Light+Dark) | HTTP `200` verified | **Healthy** |
| **Dashboard** | Good (Chart.js) | Needs COGS profit fix | Good | Good | Good (Glassmorphism) | PHP lint + code audit | **Needs P1** |
| **Settings** | Good | Good | Good | P0 (`restore_mysql` / ZIP) | Good | PHP lint + code audit | **Needs P0** |
| **Users and Roles** | Good | Plaintext email | Missing `UNIQUE` | Good (`requireAdmin()` fixed) | Good | HTTP `302` + lint | **Needs P1** |
| **Medicines** | Good | Regex XLSX fragile | Missing barcode/FK | Good (POST+CSRF) | Good | PHP lint + code audit | **Needs P2** |
| **Categories** | Good | Good | Good | Good | Good | Code audit | **Healthy** |
| **Suppliers** | Good | Plaintext email, N+1 | Missing FK/balance | Good | Unpaginated | PHP lint + code audit | **Needs P1** |
| **Customers** | Good | Good | Missing `UNIQUE` | Good (POST+CSRF) | Good | PHP lint + code audit | **Needs P2** |
| **POS** | Good (Shortcuts+A11y) | Good (Server calc) | Missing credit cols | Good (Tx+`FOR UPDATE`) | Good (`.pos-grid`) | PHP lint + code audit | **Needs P1** |
| **Sales** | Good | Good | Missing `sales_items.gst_percent` | Good | Good | PHP lint + code audit | **Needs P2** |
| **Purchases** | Good | Missing partial receive & `'shipped'` btn | Missing FK | Good (Tx+`FOR UPDATE`) | Good | PHP lint + code audit | **Needs P1** |
| **Inventory** | Good | Good (`adjust_stock` Tx) | Good | Good (`requireAdmin()`) | Capped at 50 | PHP lint + code audit | **Needs P2** |
| **Batches** | Good | Good (FEFO+expiry guard) | Missing `UNIQUE(med,batch)` | Good (`get_batches` auth) | Good | HTTP `302` + lint | **Needs P2** |
| **Returns** | Good | Missing partial qty & expired restock guard | Missing purchase returns | Good (Tx+`FOR UPDATE`) | Good | PHP lint + code audit | **Needs P1** |
| **Payments** | Basic | No partial/due tracking | Missing `paid_amount`/`due_amount` | Good | Good | Code audit | **Needs P1** |
| **Reports** | Good (Chart.js) | JSON/table omit returns | Good | Missing `csvSafe()` | Good | PHP lint + code audit | **Needs P1** |
| **Notifications** | Good | Good | Good | Good | Good (`Escape` closes) | Code audit | **Healthy** |
| **Customer Portal** | Good | Good | Good | Good (IDOR fixed) | Good | HTTP `200` + lint | **Healthy** |
| **Supplier Portal** | Good | Good | Good | Good (IDOR fixed) | Good | HTTP `200` + lint | **Healthy** |
| **Media / Uploads** | Good | Good (`finfo` MIME) | Good | Good (`nosniff` + `403`) | Good | HTTP `403` + lint | **Healthy** |
| **Theme System** | Good | N/A (`localStorage`) | N/A | Good | Good (No-flash) | `erp_verify.php` PASS | **Healthy** |
| **Responsive UI** | Good | N/A | N/A | N/A | Browser `axe-core` pending | CSS/JS verified; browser blocked | **Needs Live Test** |
