# BarakMediQ v3.2.0 — Enterprise Pharmacy Management System
**Developed by Rakibul Ariyan | connect@barakwebsoft.com**

---

## Quick Start (Laragon / XAMPP / Shared Hosting / Any PHP Server)

1. Place the project in your web root (e.g. `c:\laragon\www\pharma`)
2. Open browser → `http://localhost/pharma/`
3. The **Setup Wizard** launches automatically on first run
4. Complete 4 steps: Store Info → Admin Account → Storage (MySQL / JSON) → Confirm
5. Login with your credentials

---

## Key Features

### Admin & Staff ERP Portal
| Module | Features |
|---|---|
| Dashboard | 12-column responsive ERP grid, Financial & Operational KPIs, 7-day Revenue Chart, Top Medicines, Low/Out-of-Stock & Expiry Intelligence, Full-Width Recent Sales |
| Medicines | CRUD, search, dosage forms, HSN, GST%, rack location |
| Import CSV | Bulk import from CSV with preview & duplicate detection |
| Batches & Stock | Batch-wise inventory, expiry tracking, status filters |
| Stock Adjustment | Add/Remove stock with reason & audit trail |
| Suppliers | CRUD, auto-create portal accounts, email credentials |
| Purchase Orders | Create POs, notify supplier by email, receive into batches |
| New Sale / POS | Searchable Customer/Medicine/Batch dropdowns, live stock & MRP, keyboard shortcuts (`F2`–`F9`), cart management |
| Payment Methods | Cash, UPI (ref no.), Cheque (no. + bank + date), Card, Credit & Partial Payments |
| Discounts | Percentage or flat discounts applied per sale |
| A5 Tax Invoice | Minimal light-themed **A5 Portrait (`148 × 210 mm`)** GST Tax Invoice with CGST/SGST breakdown, Amount in Words, and multi-page print support |
| Thermal Receipt | Dedicated monochrome **Thermal POS Receipt** (`80mm` & `58mm` configurable widths) with natural item wrapping and `@page` print isolation |
| Sales History | Date/customer filters, A5 invoice view, thermal receipt print |
| Returns | Process returns, restock batches, refund tracking |
| Customers | CRUD, purchase history, total spent, due balance tracking |
| Ledger | Income/expense/return entries with date filter |
| Analytics | 12-month revenue chart, top medicines, top customers, payment breakdown |
| Expiry Report | Expired / 30d / 90d / Good tiers with stock valuation |
| Users & Settings | Role-based access (`admin`/`staff`), store settings, Light/Dark/System ERP theme |

### Supplier Portal
- Dashboard with purchase order summary
- View purchase orders and update status (`confirmed` → `shipped` → `received`)
- Contact store via message form (email notifications)
- Profile & password management

### Customer / Patient Portal
- Self-registration with **email verification**
- View purchase history and printable invoices
- Submit return requests and message the pharmacy
- Password reset flow (`public/auth/forgot_password.php`, `reset_password.php`)

### Security
- BCrypt password hashing (`password_hash` / `password_verify`)
- CSRF token verification on all state-changing forms
- Brute-force login protection (5 attempts → 15-minute lockout)
- Session timeout & role-based portal isolation (`requireAdmin`, `requireStaff`)
- PDO prepared statements (`MySQLDB`) & output escaping (`e()`)
- Protected `data/` directory

---

## Setup Requirements
- PHP 8.0+ (tested on PHP 8.5.6; compatible with PHP 7.4+)
- MySQL 8.0+ (PDO) or JSON file storage
- Apache / Nginx / Laragon / Shared Hosting
- Write permission on `data/` folder

---

## Storage Options
- **MySQL (PDO)** — Recommended for production (`drxstore` schema in `data/schema.sql`)
- **JSON** — Zero-configuration file storage fallback

---

## Project Structure
```text
pharma/
├── index.php                       ← Front controller & router (?p=pagename)
├── .gitignore                      ← Ignores backups/, logs, vendor, editor artifacts
├── config/app.php                  ← Bootstrap, DB/storage & security config
├── helpers/
│   ├── MySQLDB.php                 ← PDO MySQL database adapter
│   ├── JsonDB.php                  ← JSON storage engine
│   ├── Mailer.php                  ← SMTP / mail helper
│   └── functions.php               ← Utility, formatting, CSRF & auth helpers
├── views/
│   ├── layout_admin.php            ← Admin ERP layout (collapsible sidebar, topbar, modals)
│   ├── layout_portal.php           ← Customer & Supplier portal layout
│   └── invoice_document.php        ← Shared minimal light A5 Tax Invoice template
├── assets/
│   ├── css/
│   │   ├── app.css                 ← Core application styles
│   │   ├── erp-theme.css           ← Enterprise ERP theme (Light/Dark, A5 print, POS)
│   │   └── thermal-receipt.css     ← Monochrome 80mm / 58mm thermal receipt styles
│   └── js/
│       ├── app.js                  ← Searchable selects, batch loader, modals
│       └── erp-theme.js            ← Theme switcher, sidebar collapse, POS shortcuts
├── data/                           ← Schema & local data files
└── public/
    ├── admin/                      ← Admin & POS pages (incl. thermal_receipt.php)
    ├── auth/                       ← Password reset endpoints
    ├── supplier/                   ← Supplier portal pages
    ├── customer/                   ← Customer/patient portal pages
    └── setup/                      ← First-launch setup wizard
```

---

## Contact
**Developer:** Rakibul Ariyan  
**Email:** connect@barakwebsoft.com  

---

*BarakMediQ v3.2.0 — Built with care by Rakibul Ariyan*
