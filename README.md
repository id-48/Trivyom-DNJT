# Trivyom DNJT

PHP + MySQL admin panel for HiBid auction lots, invoices, and company settlements.

**Document root:** `public/`  
**Currency:** USD (`$`)  
**UI:** English

## Local setup

1. Copy `.env.example` → `.env` and set DB + admin credentials.
2. Install dependencies:
   ```bash
   php composer.phar install
   ```
3. Import `database/schema.sql` in phpMyAdmin (or `mysql < database/schema.sql`).
4. Seed admin:
   ```bash
   php database/seed_admin.php
   ```
5. Point a vhost / XAMPP to `public/`, or run:
   ```bash
   php -S localhost:8080 -t public
   ```
6. Open the app and sign in with `ADMIN_EMAIL` / `ADMIN_PASSWORD` from `.env`.

## Hostinger shared hosting (upload checklist)

1. Upload the project (include `vendor/` after running `composer install` locally).
2. In hPanel, set the domain **document root** to the `public/` folder.
3. Create a MySQL database + user in hPanel.
4. Import `database/schema.sql` via phpMyAdmin.
5. Copy `.env.example` → `.env` on the server and fill:
   - `BASE_URL=/` (or `/subfolder/` if needed)
   - `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`
   - `ADMIN_EMAIL`, `ADMIN_PASSWORD`
   - `APP_ENV=production`, `APP_DEBUG=0`
6. Run once (SSH or local against remote DB if needed):
   ```bash
   php database/seed_admin.php
   ```
7. Ensure PHP 8.2+ is selected. Limits are in `public/.user.ini` (`upload_max_filesize`, `memory_limit`, etc.). Adjust in hPanel if needed for large XLSX imports.

## Modules

- **Auction** — upload Final sheet + Upload Auction workbook
- **Company** — suppliers from the sheet / manual CRUD
- **Invoice** — HiBid settlement PDF parse + expandable lot cards
- **Settlement** — pay companies (Total / Paid / Pending), multi-select lots
- **Expense** — read-only Check entries from the expense MySQL database (all names)

## Default admin (local `.env.example`)

- Email: `admin@admin.com`
- Password: set in `.env` as `ADMIN_PASSWORD` (never commit the real password)

## Tests

```bash
php vendor/bin/phpunit
```

## Security notes

- Never commit `.env`, real invoices, or auction XLSX (PII).
- Uploads live under `storage/` and are not publicly served.
- Company settlement price defaults from Excel **Price Base** (`InvoiceService::defaultCompanyPrice()`).
