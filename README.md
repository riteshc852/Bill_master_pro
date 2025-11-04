## BillMaster Pro (PHP + SQLite)

A simple billing/point-of-sale system for small businesses. It includes a clean frontend (single HTML file) and a lightweight PHP backend with SQLite. You can manage products, create invoices, view reports, handle users, and download/restore backups.

### Features
- Products: add, edit, delete, stock tracking
- Billing/POS: build a cart and generate printable invoices
- Invoices: list and reprint past invoices
- Reports: totals, transactions, items sold, basic profit
- Users and roles: admin, manager, cashier
- Backup & restore: export/import JSON data
- Auth: simple JWT-based endpoints for the API

### Quick start (Windows + XAMPP)
1. Install XAMPP and start Apache from the XAMPP Control Panel.
2. Put this folder at `C:\xampp\htdocs\php_project` (so the entry file is `C:\xampp\htdocs\php_project\index.php`).
3. Ensure Apache rewrite is enabled (mod_rewrite is on by default in XAMPP). The included `.htaccess` routes requests to `index.php`.
4. Open your browser and go to `http://localhost/php_project/`.
   - First load will create `storage\database.sqlite` and add demo data.

Optional: set a stronger JWT secret before starting Apache.
- Windows (set system/user env var): `JWT_SECRET=change-this-to-a-long-random-string`
- If not set, the app uses a default secret.

### Demo logins
- admin / admin123
- manager / manager123
- cashier / cashier123

### How it works
- Frontend: `public/index.html` is a single-page UI (no frameworks). It shows login, dashboard, POS, products, invoices, reports, users, backup.
- Backend API: `index.php` handles routing, JSON responses, CORS, and serves `public/` files. Data is stored in SQLite at `storage/database.sqlite`.
- On first run, the database and demo rows are created automatically (users, products, a few invoices).

### API overview
Base URL: `http://localhost/php_project`
- Auth
  - POST `/api/auth/login` — returns JWT for valid credentials
  - POST `/api/auth/logout` — placeholder (requires token)
- Users (admin)
  - GET `/api/users`
  - POST `/api/users`
  - PUT `/api/users/{id}`
  - DELETE `/api/users/{id}`
- Products (admin/manager for write; any logged-in for read)
  - GET `/api/products`
  - GET `/api/products/{id}`
  - POST `/api/products`
  - PUT `/api/products/{id}`
  - DELETE `/api/products/{id}`
- Invoices (logged-in)
  - GET `/api/invoices`
  - POST `/api/invoices` — creates invoice, updates stock
- Reports (logged-in)
  - GET `/api/reports/dashboard`
  - GET `/api/reports/sales?period=monthly&startDate=YYYY-MM-DD&endDate=YYYY-MM-DD`
- Backup (admin)
  - GET `/api/backup` — download JSON
  - POST `/api/restore` — restore from JSON body

Auth header for protected routes:
```
Authorization: Bearer <token>
```

### Project structure
- `index.php` — Front controller, routes, CORS, static serving
- `src/Core/Database.php` — SQLite connection, migrations, demo seed
- `src/Core/Jwt.php` — Minimal HS256 JWT sign/verify
- `src/Core/Router.php` — Tiny regex-based router
- `src/helpers.php` — `json_body()` and `json_response()` helpers
- `public/index.html` — All-in-one UI (login, POS, products, invoices, reports, users, backup)
- `storage/database.sqlite` — Auto-created database file
- `.htaccess` — Sends all non-file requests to `index.php`

### Notes
- Data is stored locally in `storage/database.sqlite`. Back it up if needed.
- Prices/taxes/discounts are basic examples and can be adjusted in code.
- For production, use a strong `JWT_SECRET`, restrict CORS, and consider moving to MySQL/PostgreSQL.



