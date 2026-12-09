# Trivyom DNJT — Cursor Build Plan

PHP + MySQL/MariaDB (phpMyAdmin) admin panel. Fully responsive, premium UI.
Language of UI: English. Currency: USD (`$`) everywhere unless stated otherwise (see §11).

> **How to use this file in Cursor**
> 1. Create the empty project folder, put this file at `docs/PLAN.md`.
> 2. Copy §1–§3 into `.cursor/rules/project.mdc` (alwaysApply: true) so every chat follows the stack, design system and conventions.
> 3. Run the phases in §9 **one by one**. Each phase has a copy-paste prompt and an acceptance checklist. Do not start the next phase until the checklist passes.

---

## 1. Stack and conventions

| Item | Decision |
|---|---|
| Language | PHP 8.2+, `declare(strict_types=1)` everywhere |
| Database | MySQL 8 / MariaDB 10.6 via XAMPP/WAMP, managed in phpMyAdmin. Charset `utf8mb4`, engine InnoDB |
| DB access | PDO only, prepared statements only, exceptions on |
| Architecture | Lightweight MVC without a framework: front controller + router + controllers + views |
| Front end | Vanilla JS (ES modules) + custom CSS (no Bootstrap, no build step). `fetch()` for AJAX JSON endpoints |
| Fonts / icons | Google Font **Outfit**; Lucide icons as an inline SVG sprite (no emoji icons) |
| Libraries (Composer) | `phpoffice/phpspreadsheet` (XLSX), `smalot/pdfparser` (PDF text). Optional fallback: `pdftotext -layout` if present on the server |
| Runs at | `http://localhost/Trivyom-DNJT/` (subfolder) **and** a domain root. Never hardcode the base path; use `BASE_URL` from `.env` |
| Config | `.env` (git-ignored) loaded by a tiny loader; `.env.example` committed |

**Code conventions**
- All user-facing text escaped with `e()`; all SQL parameterised.
- Every POST/PUT/DELETE requires a CSRF token (header `X-CSRF-Token`).
- JSON endpoints always answer `{ "ok": bool, "data": ..., "error": "..." , "meta": {page, per_page, total, pages} }`.
- Money columns are `DECIMAL(12,2)`. Never use floats for money in PHP; use integer cents or `bcmath` when summing.
- One responsibility per file. Controllers thin, logic in `app/Services`.

---

## 2. Folder structure

```
Trivyom-DNJT/
├─ public/                      # the only web-exposed folder (document root)
│  ├─ index.php                 # front controller
│  ├─ .htaccess                 # rewrite everything to index.php
│  └─ assets/
│     ├─ css/ (tokens.css, base.css, layout.css, components.css, pages.css)
│     ├─ js/  (app.js, api.js, ui/dialog.js, ui/toast.js, ui/searchSelect.js,
│     │        ui/pagination.js, ui/expandRow.js, pages/*.js)
│     └─ icons/sprite.svg
├─ app/
│  ├─ Core/ (Env.php, Router.php, Db.php, Auth.php, Csrf.php, Request.php, Response.php, View.php)
│  ├─ Controllers/ (AuthController, DashboardController, AuctionController,
│  │                CompanyController, InvoiceController, SettlementController, ProfileController)
│  ├─ Services/ (AuctionImportService, InvoicePdfParser, InvoiceService, SettlementService, Money)
│  ├─ Models/ (thin query classes, optional)
│  └─ Views/ (layouts/app.php, layouts/auth.php, auth/login.php, dashboard.php,
│             auctions/index.php, companies/index.php, invoices/index.php, settlements/index.php,
│             profile/password.php, partials/*)
├─ config/ (app.php, currency.php)
├─ database/
│  ├─ schema.sql                # full DDL (phpMyAdmin import-ready)
│  └─ seed_admin.php            # CLI: creates admin from .env
├─ storage/
│  ├─ Data/                     # uploaded auction XLSX files
│  ├─ Invoices/                 # uploaded invoice PDFs
│  └─ .htaccess                 # Require all denied (never publicly served)
├─ tests/ (InvoicePdfParserTest.php, AuctionImportTest.php, fixtures/ → redacted only)
├─ docs/PLAN.md
├─ composer.json
├─ .env.example
├─ .gitignore
└─ README.md
```

Files in `storage/` are served only through an authenticated controller route (`/invoices/{id}/pdf`, `/auctions/{id}/file`), never by direct URL.

---

## 3. Design system ("Ivory Luxe") — follow strictly

Look is taken from the existing screen the client already uses: warm ivory background, off-white cards, black pill buttons, outlined pill buttons, muted red delete, beige chips, big rounded cards, a circular chevron toggle centred at the bottom of an expandable card.

### 3.1 Tokens (`tokens.css`)
```css
:root{
  --bg:#EFE8DB; --bg-2:#F6F1E8;               /* page gradient: 160deg, --bg → --bg-2 */
  --card:#FDFCF5; --card-line:#E8DFCF;
  --ink:#17140F; --ink-2:#6F675C; --ink-3:#A39A8B;
  --chip:#F1EADF; --chip-line:#E4DAC9;
  --accent:#B08D57;                            /* gold, used sparingly: focus ring, active drawer item marker */
  --danger:#A63A36; --danger-bg:#F6E3E1;
  --success:#2F6B4F; --success-bg:#E3F0E8;
  --warn:#9A6A1A;   --warn-bg:#F7ECD5;
  --radius-card:20px; --radius-input:14px; --radius-pill:999px;
  --shadow-1:0 1px 2px rgba(60,45,20,.05), 0 8px 30px rgba(60,45,20,.08);
  --shadow-2:0 20px 60px rgba(60,45,20,.18);   /* dialogs */
  --ease:cubic-bezier(.2,.8,.2,1);
  --font:'Outfit',system-ui,sans-serif;
}
```
Dark mode is **not** required. Do not use purple/blue gradients, glassmorphism or stock admin-template looks.

### 3.2 Components (build once in `components.css`, reuse everywhere)
- **Card**: `--card` bg, 1px `--card-line`, radius 20, `--shadow-1`, padding 20–24.
- **Buttons** (all pill, height 44, 15px/500): `btn-primary` (ink bg, ivory text), `btn-outline` (1.5px ink border, transparent), `btn-danger` (danger bg, white), `btn-ghost`, `btn-icon` (44×44 circle). Hover: lift 1px + shadow; active: scale .98; focus-visible: 2px accent ring. Loading state shows an inline spinner and disables the button.
- **Chip**: `--chip` bg, 1px `--chip-line`, pill, 14px; used for company names, notes, tags.
- **Status badge**: pill with dot. Paid = success tones, Unpaid = danger tones, Pending = warn tones.
- **Inputs**: height 48, radius 14, 1.5px `--card-line`, focus → `--ink` border + accent ring. Floating-free simple label above the field.
- **Searchable select** (`searchSelect.js`): custom dropdown, type-to-filter (client side for small lists, `?q=` debounced 250 ms for server lists), keyboard (↑ ↓ Enter Esc), clear button, "No results" state, works inside dialogs, becomes a bottom sheet on mobile.
- **Dialog**: centred modal on desktop (max-width 560, 720 for wide), **bottom sheet on mobile** (slides up, drag handle, max-height 92vh, inner scroll). Esc / backdrop closes unless a form is dirty (then confirm). Focus trap.
- **Toast**: top-right (bottom on mobile), auto-dismiss 3.5 s.
- **Confirm dialog** for every delete.
- **Pagination bar**: "Showing 1–10 of 43", rows-per-page select (10 default, 25, 50), Prev / numbered pages with ellipsis / Next. State kept in the URL query (`?page=2&per_page=10&q=`).
- **Skeleton rows** while loading; **empty states** with an icon, one line of text and the primary action.
- **Expandable row-card** (see §6.3): chevron circle button centred at the bottom; clicking **anywhere** on the row (except buttons, links, inputs) toggles; smooth height animation (`grid-template-rows: 0fr → 1fr`, 280 ms); chevron rotates 180°. Action buttons call `stopPropagation()`.

### 3.3 Layout
- **Desktop ≥ 1024px**: fixed left **drawer** 264px (ivory card, brand mark "Trivyom DNJT" at top, items with icon + label, active item = black pill with ivory text, footer = user email + Change Password + Logout). Content max-width 1280, padding 32.
- **Tablet 768–1023px**: drawer collapses to an icon rail (72px) with tooltips.
- **Mobile < 768px**: drawer is off-canvas (hamburger in a sticky top bar, overlay scrim, swipe-close, closes on navigation). Content padding 16.
- **Tables on mobile (< 768px)** transform to stacked cards (label/value pairs); never horizontal-scroll the page. Wide data tables inside expanded areas may scroll horizontally *inside their own container* only.
- All tap targets ≥ 44px; inputs use 16px font to prevent iOS zoom; `viewport-fit=cover` and safe-area padding.
- Page header pattern: H1 (uppercase tracking .04em like "1. BRACELET" style), muted subtitle with count, primary action button on the right (full width under the title on mobile).

### 3.4 Motion and polish
Page content fade/slide-in 220 ms; dialogs scale .96→1 + fade; list rows stagger 20 ms (max 8). Respect `prefers-reduced-motion`.

---

## 4. Database schema (`database/schema.sql`)

Database name: `trivyom_dnjt`.

```sql
CREATE DATABASE IF NOT EXISTS trivyom_dnjt CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE trivyom_dnjt;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL DEFAULT 'Admin',
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,            -- password_hash(..., PASSWORD_ARGON2ID or BCRYPT)
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE companies (                          -- = "Supplier Name" in the Final sheet
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(60) NULL,
  email VARCHAR(190) NULL,
  address VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE auctions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  auction_no INT UNSIGNED NOT NULL UNIQUE,        -- numeric only
  file_name VARCHAR(255) NOT NULL,                -- original name
  file_path VARCHAR(255) NOT NULL,                -- relative to storage/Data
  total_lots INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- One row per lot = merge of sheet "Final sheet" + sheet "Upload Auction" on column Lot
CREATE TABLE auction_lots (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  auction_id INT UNSIGNED NOT NULL,
  lot_no INT UNSIGNED NOT NULL,
  company_id INT UNSIGNED NULL,                   -- from Supplier Name
  -- common columns (stored once)
  title VARCHAR(500) NULL,                        -- from "Upload Auction" (matches invoice style "$2800, 1.00ct ...")
  final_title VARCHAR(500) NULL,                  -- from "Final sheet" (differs, so kept separately)
  description MEDIUMTEXT NULL,
  video_url VARCHAR(600) NULL,
  -- Upload Auction only
  code VARCHAR(60) NULL,
  retail_value DECIMAL(12,2) NULL,
  appraised_value DECIMAL(12,2) NULL,
  start_bid DECIMAL(12,2) NULL,
  min_est_each DECIMAL(12,2) NULL,
  max_est_each DECIMAL(12,2) NULL,
  -- Final sheet only
  price DECIMAL(12,2) NULL,
  price_base DECIMAL(12,2) NULL,
  price_per_carat DECIMAL(12,2) NULL,
  img_url VARCHAR(600) NULL,
  stock_number VARCHAR(80) NULL,
  certificate_number VARCHAR(80) NULL,            -- may be blank in ~9% of rows
  certificate_url VARCHAR(600) NULL,
  vendor_phone VARCHAR(80) NULL,
  UNIQUE KEY uq_auction_lot (auction_id, lot_no),
  KEY idx_lot_company (company_id),
  CONSTRAINT fk_lot_auction FOREIGN KEY (auction_id) REFERENCES auctions(id) ON DELETE CASCADE,
  CONSTRAINT fk_lot_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE invoices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  auction_id INT UNSIGNED NOT NULL,
  bidcard_no VARCHAR(40) NOT NULL,
  client_name VARCHAR(190) NOT NULL,
  client_email VARCHAR(190) NULL,
  client_phone VARCHAR(60) NULL,
  client_address VARCHAR(500) NULL,
  sale_no INT UNSIGNED NULL,                      -- "#156" in the PDF header
  auction_date DATE NULL,
  hibid_invoice_no VARCHAR(60) NULL,              -- "Invoice Number: 193014-6482711" (only on paid)
  settlement_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  balance_amount DECIMAL(12,2) NOT NULL DEFAULT 0,-- 0 when "Paid in Full"
  status ENUM('paid','unpaid') NOT NULL DEFAULT 'unpaid',
  lot_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  buyers_premium_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  charges_total DECIMAL(12,2) NOT NULL DEFAULT 0, -- Charges (Shipping)
  receipts_total DECIMAL(12,2) NULL,              -- NULL when the PDF has no receipts (unpaid)
  surcharge_total DECIMAL(12,2) NULL,             -- Surcharge (payment charge)
  customer_balance DECIMAL(12,2) NOT NULL DEFAULT 0,
  pdf_name VARCHAR(255) NOT NULL,
  pdf_path VARCHAR(255) NOT NULL,                 -- relative to storage/Invoices
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_invoice (auction_id, bidcard_no),
  KEY idx_inv_status (status),
  CONSTRAINT fk_inv_auction FOREIGN KEY (auction_id) REFERENCES auctions(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE invoice_items (                      -- one per lot on an invoice
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id INT UNSIGNED NOT NULL,
  auction_lot_id INT UNSIGNED NULL,               -- NULL if the lot is missing in the auction sheet
  lot_no INT UNSIGNED NOT NULL,
  qty INT UNSIGNED NOT NULL DEFAULT 1,
  invoice_amount DECIMAL(12,2) NOT NULL,          -- "Hammer Price" on the invoice
  start_bid DECIMAL(12,2) NULL,                   -- snapshot from auction_lots.start_bid
  company_id INT UNSIGNED NULL,                   -- default = lot's company, editable
  certificate_number VARCHAR(80) NULL,            -- default = lot's certificate, editable
  company_price DECIMAL(12,2) NULL,               -- "Price" column (see §11 for currency)
  price_currency ENUM('USD','INR') NOT NULL DEFAULT 'USD',
  payment_status ENUM('unpaid','paid') NOT NULL DEFAULT 'unpaid',   -- paid TO THE COMPANY
  paid_at DATETIME NULL,
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_item (invoice_id, lot_no),
  KEY idx_item_company (company_id, payment_status),
  CONSTRAINT fk_item_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
  CONSTRAINT fk_item_lot FOREIGN KEY (auction_lot_id) REFERENCES auction_lots(id) ON DELETE SET NULL,
  CONSTRAINT fk_item_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE settlements (                        -- history of payments made to a company
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  invoice_id INT UNSIGNED NULL,                   -- the "bill no" picked in the dialog
  total_amount DECIMAL(12,2) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_set_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE RESTRICT,
  CONSTRAINT fk_set_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE settlement_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  settlement_id INT UNSIGNED NOT NULL,
  invoice_item_id INT UNSIGNED NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  CONSTRAINT fk_si_set FOREIGN KEY (settlement_id) REFERENCES settlements(id) ON DELETE CASCADE,
  CONSTRAINT fk_si_item FOREIGN KEY (invoice_item_id) REFERENCES invoice_items(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

**Derived numbers (never stored):** per company `total = SUM(company_price)`, `paid = SUM(... WHERE payment_status='paid')`, `pending = total − paid`, over `invoice_items` of that company.

---

## 5. Parsing rules (verified against the real sample files)

### 5.1 Auction XLSX (`AuctionImportService`)
Sample: one workbook, sheets **"HiBid Final sheet"** (13 cols) and **"Upload Auction"** (10 cols), 1,030 rows each, same 1,030 lot numbers, no duplicate lots, 6 suppliers, 91 rows with blank Certificate Number.

1. Read both sheets by **name** (case/space-insensitive); missing sheet → error "Sheet 'X' not found".
2. Header-row mapping by column title, not by position. Trim titles.
3. Join the sheets on `Lot` (integer). Lots present in only one sheet are still imported (the other side's columns stay NULL) and reported as warnings.
4. Column mapping:

| DB column | Source |
|---|---|
| `lot_no` | `Lot` (both) |
| `title` | Upload Auction → `Title` |
| `final_title` | Final sheet → `Title` |
| `description` | Upload Auction `Description`, fallback Final sheet `Description` (they are identical in the sample) |
| `video_url` | `Video URL` (either) |
| `code, retail_value, appraised_value, start_bid, min_est_each, max_est_each` | Upload Auction: `Code, Retail value, Appraised value, Start bid, Min Est each, Max Est each` |
| `price, price_base, price_per_carat, img_url, stock_number, certificate_number, certificate_url, vendor_phone` | Final sheet: `Price, Price Base, Price / carat, Img URL, Stock Number, Certificate Number, Certificate URL, Vendor Phone` |
| `company_id` | Final sheet `Supplier Name` → find-or-create in `companies` (case-insensitive, trimmed); also fill `companies.phone` from `Vendor Phone` if empty |

5. Cast certificate/stock numbers as **strings** (some are like `LG846647896`; never let Excel turn them into floats).
6. Empty cell → `NULL`; strip trailing spaces; keep newlines in `description`.
7. Everything inside **one DB transaction**; batch insert 200 rows at a time; `set_time_limit(300)`; read with `setReadDataOnly(true)`.
8. After success: save the original file to `storage/Data/{auction_no}_{YYYYmmdd-His}.xlsx`, insert `auctions` row (`total_lots`). On any failure → rollback and delete the saved file.
9. `auction_no` must be digits only and unique (friendly error "Auction #156 already exists").
10. Result toast: "Imported 1,030 lots · 6 companies (2 new)".

### 5.2 Invoice PDF (`InvoicePdfParser`)
Sample text structure (both PDFs are HiBid "Settlement" statements):

```
Settlement
Diam & Jewel Treasures
#156 High End Luxury Jewelry, Diamonds & Watches Sale
Auction Date: 12/8/2026
Bidcard #: 7001                      Settlement Amount:   $181.00
Dan Bariault                                              
dan@bariault.com                     Balance:   Paid in Full      (or "$1,083.75")
2063693912
24128 51st Ave. S.E.
Woodinville, WA 98072
Lot #  Title  Description  Qty Sold  Charge  Amount
679 ... Hammer Price $140.00         (one block per lot; unpaid sample has 2 lots: 489, 555)
...
Receipt  HiBid CC On File 9003 ...  Invoice Number: 193014-6482711   Global Payments ($186.43)   Surcharge $5.43   (paid only)
Lot Total / Buyers Premium Total / Charges Total / Receipts Total / Surcharge Total / Customer Balance
```

Extraction logic:
- Normalise text (try `smalot/pdfparser`; if the result lacks the word "Bidcard", fall back to `pdftotext -layout`). Collapse repeated spaces per line but keep line breaks.
- `sale_no` ← `^#(\d+)\s` line near the top. `auction_date` ← `Auction Date:\s*(\d{1,2}/\d{1,2}/\d{4})` (m/d/Y).
- `bidcard_no` ← `Bidcard #:\s*(\S+)`.
- Client block = lines after the Bidcard line until the line starting with `Lot #`: line 1 = **name**, line 2 = **email** (contains `@`), line 3 = **phone** (digits), remaining lines joined with `, ` = **address**. Strip any right-column text (`Settlement Amount`, `Balance`) that shares a line.
- `settlement_amount` ← `Settlement Amount:\s*\$?([\d,]+\.\d{2})`.
- **Status:** if `Balance:` is followed by `Paid in Full` → `status='paid'`, `balance_amount=0`. If followed by an amount → `status='unpaid'`, `balance_amount=amount`.
- **Lots:** inside the table region (between `Lot #` header and `Lot Total:`), collect lot numbers = tokens at line start matching `^\s*(\d{1,6})\s+\S` and amounts = every `Hammer Price\s+\$?([\d,]+\.\d{2})`. Pair them **in order**. The invoice's Title/Description are truncated with "..." — **ignore them**, the DB lot is the source of truth. `qty` ← the standalone `1` per lot (default 1).
- Totals by label (regex, allow `$`, commas, negative in parentheses): `Lot Total`, `Buyers Premium Total`, `Charges Total`, `Receipts Total`, `Surcharge Total`, `Customer Balance`. `(186.43)` → store **186.43** (absolute value). Missing label → `NULL` (e.g. unpaid sample has no Receipts/Surcharge).
- `hibid_invoice_no` ← `Invoice Number:\s*(\S+)` if present.

**Validation (return as warnings in the preview, do not hard-fail):**
1. Number of lots == number of hammer prices.
2. `SUM(hammer) == lot_total`.
3. `lot_total + buyers_premium + charges == settlement_amount` (sample: 140+21+20 = 181 ✔; 925+138.75+20 = 1083.75 ✔).
4. Paid: `lot_total + buyers_premium + charges + surcharge == receipts_total` (140+21+20+5.43 = 186.43 ✔).
5. `sale_no` equals the selected auction's `auction_no` (otherwise banner "This invoice is for sale #155 but you selected auction #156").
6. Every lot number exists in the selected auction (missing → red badge "Lot not in auction", item saved with `auction_lot_id = NULL`).

Fixtures: write unit tests with the two sample PDFs, expected values:

| | Invoice 7001 | Invoice 7000 |
|---|---|---|
| sale_no / date | 156 / 2026-12-08 | 155 / 2026-12-06 |
| client | Dan Bariault, dan@bariault.com, 2063693912, "24128 51st Ave. S.E., Woodinville, WA 98072" | Lynette Hill, Llbhill@yahoo.com, 2817309006, "28 Hawthorne St, New Waverly, TX 77358" |
| status | paid | unpaid |
| settlement / balance | 181.00 / 0 | 1083.75 / 1083.75 |
| lots (no → hammer) | 679 → 140.00 | 489 → 400.00, 555 → 525.00 |
| lot_total / premium / charges | 140 / 21 / 20 | 925 / 138.75 / 20 |
| receipts / surcharge | 186.43 / 5.43 | NULL / NULL |
| hibid invoice no | 193014-6482711 | NULL |

> ⚠️ **Privacy:** the sample PDFs and XLSX contain real client names, emails, phones and addresses. **Do not commit them.** Put redacted copies in `tests/fixtures/` (replace PII), keep the real ones only in `storage/` (git-ignored).

---

## 6. Screens and behaviour

### 6.1 Login (`/login`)
- Split layout: left brand panel (ivory gradient, large "Trivyom DNJT" wordmark, one line tagline), right card with Email + Password (show/hide eye) + "Sign in" primary button. On mobile only the card, centred.
- Server: `password_verify`, `session_regenerate_id(true)` on login, session cookie `HttpOnly; SameSite=Lax; Secure when HTTPS`, idle timeout 2 h, throttle: 5 failed attempts / 10 min per IP+email → friendly lockout message. Generic error "Invalid email or password".
- Seed admin: `database/seed_admin.php` reads `ADMIN_EMAIL`, `ADMIN_PASSWORD` from `.env` and stores `password_hash`. **The plain password is never written in code, SQL, README or git.** Client-provided credentials go only in the local `.env`:
  - `ADMIN_EMAIL=admin@admin.com`
  - `ADMIN_PASSWORD=<the password the client shared in chat>`

### 6.2 Dashboard (`/`)
Greeting + 4 stat cards (Auctions, Companies, Invoices, Unpaid invoices) + 2 money cards (Total receipts, Pending to companies) + "Recent invoices" list (5). All figures from SQL aggregates.

### 6.3 Drawer menu (in this order)
Dashboard (home) · **1. Auction** · **2. Company** · **3. Invoice** · **4. Settlement**. Footer: Change Password, Logout.

### 6.4 Change Password (`/profile/password`, also a dialog from the drawer footer)
Current password, new password (min 10 chars, 1 upper, 1 lower, 1 digit, 1 symbol, live strength meter), confirm. Verify current with `password_verify`, store new hash, regenerate session id, toast. Never log passwords.

### 6.5 Auction (`/auctions`)
- Header: "AUCTION" · count · **+ Add Auction** (top of table).
- Table: `#`, Auction No, Total lots, File name, Uploaded at, **Delete** (last column, danger icon button).
- Pagination: default **10 rows** (page 1 = rows 1–10), next/prev/number buttons, per-page selector, search by auction no.
- **Add Auction dialog:** `Auction No` (input `inputmode=numeric`, digits only, required) + XLSX dropzone (click or drag, accept `.xlsx`, shows file name/size, replace/remove). Submit → progress state "Reading sheets…" → success toast. Show validation errors inline (sheet missing, bad headers, duplicate auction no).
- Delete: confirm dialog; allowed only if the auction has **no invoices** (else message "N invoices are linked to this auction"). On delete remove lots (cascade) and the stored xlsx file.

### 6.6 Company (`/companies`)
- Header with **+ Add Company**. Table: `#`, Name, Phone, Email, Lots count, **Edit** and **Delete** icons. Paginated like Auction (10 default).
- Add/Edit dialog: Name (required, unique), Phone, Email, Address.
- Delete blocked while lots / invoice items reference the company (clear message), otherwise confirm.

### 6.7 Invoice (`/invoices`)
**List (each row is an expandable row-card)**
- Visible fields: **Auction No**, **Client Full Name**, **Receipts Total** (`—` when NULL), **Status badge** (Paid / Unpaid).
- Right side: **Edit** (pencil icon) and **Delete** (red icon). Below the data a **centred circular chevron button**; clicking the chevron **or anywhere on the row** expands/collapses, tapping again closes (use the `expandRow.js` component). Edit/Delete/links never trigger the toggle.
- Search (client name / bidcard / auction no), filter chips (All · Paid · Unpaid), pagination 10 default.

**+ Add Invoice dialog (wide, 2 steps)**
1. **Auction** — searchable dropdown ("Auction #156 · 1,030 lots"), type to filter, required. Auto-selects the auction matching the PDF's `#sale_no` after reading.
2. **PDF upload** (dropzone, `.pdf`, ≤ 10 MB) → button **Read PDF** → server parses and returns a **preview**: client block, settlement amount, status, totals, and a lots table (Lot No, DB title, Invoice amount, Start bid, Company, found/not-found badge) plus validation warnings (§5.2). User can fix client fields before saving.
3. **Save** → creates `invoices` + `invoice_items`:
   - for each lot: look up `auction_lots` by (`auction_id`, `lot_no`); set `start_bid` snapshot, `company_id` = lot's company, `certificate_number` = lot's certificate, `company_price` default (see §11), `invoice_amount` = hammer price;
   - move PDF to `storage/Invoices/{auction_no}/{bidcard}_{YYYYmmdd-His}.pdf`;
   - everything in one transaction; duplicate (auction, bidcard) → error "Invoice for bidcard 7001 already exists in auction #156".

**Edit (pencil) dialog (small):** only the **Status** select (Unpaid ⇄ Paid) + Save. When switched to Paid set `balance_amount = 0`; back to Unpaid restore `balance_amount = settlement_amount`.

**Expanded area — lots list** (inside the card, slides open)
Columns: **Lot No · Title · Description (2-line clamp, "more" toggle) · Invoice Amount ($) · Company (chip + inline dropdown to change) · Certificate Number · Price · Payment Status (Paid / Unpaid to company) · Edit button (last column)**.
- Company inline dropdown = searchable select; on change → `PATCH` immediately with toast + undo.
- Defaults come from the lot (company, certificate); the user can override.
- Under the product row, show **Notes as a chip** if present.
- Footer strip of the expanded card: Lot Total · Buyers Premium · Charges (Shipping) · Receipts Total · Surcharge Total · Customer Balance, plus "View PDF" button (authenticated stream).
- Mobile: each lot becomes a stacked card.

**Lot Edit dialog (opened by the Edit button in the lot row):** pre-filled fields — Company (searchable), Certificate Number, Price, Payment Status (Paid/Unpaid), Notes (textarea). Update → row refreshes in place.

**Delete invoice:** confirm → delete rows (cascade) + PDF file.

### 6.8 Settlement (`/settlements`)
- List of **all companies** (paginated, 10 default) with: Company, **Total**, **Paid**, **Pending** (warn colour when > 0), and a **Settle** button; whole row click also opens the dialog. Search by name.
- **Settle dialog:**
  1. **Bill No** — searchable dropdown of invoices that have unpaid items for this company (label "Bidcard 7000 · Auction #155 · Lynette Hill").
  2. **Lots** — multi-select list (checkbox list, search, "Select all") showing `Lot No · Title · Price`; only the company's **unpaid** lots of the chosen bill.
  3. Live "Selected total" line.
  4. **Submit** → transaction: set the chosen `invoice_items.payment_status='paid'`, `paid_at=NOW()`; insert `settlements` + `settlement_items`; company **Pending decreases and Paid increases by exactly that total**. The row in the list updates without a reload.
- Validation: at least one lot; re-check server-side that each lot is still unpaid and belongs to that company/bill (prevents double-pay).

---

## 7. Routes / API

| Method | Path | Purpose |
|---|---|---|
| GET/POST | `/login`, `/logout` | auth |
| POST | `/profile/password` | change password |
| GET | `/` | dashboard |
| GET | `/auctions` · `/api/auctions?page&per_page&q` | page / list JSON |
| POST | `/api/auctions` (multipart: `auction_no`, `file`) | import |
| DELETE | `/api/auctions/{id}` | delete |
| GET | `/api/auctions/options?q=` | dropdown source |
| GET | `/companies` · `/api/companies?page&per_page&q` | list |
| GET | `/api/companies/options?q=` | dropdown source |
| POST/PUT/DELETE | `/api/companies[/{id}]` | CRUD |
| GET | `/invoices` · `/api/invoices?page&per_page&q&status` | list |
| POST | `/api/invoices/parse` (multipart: `auction_id`, `pdf`) | preview only, nothing saved |
| POST | `/api/invoices` (multipart: `auction_id`, `pdf`, `client` overrides) | save |
| PATCH | `/api/invoices/{id}/status` | Paid/Unpaid |
| DELETE | `/api/invoices/{id}` | delete |
| GET | `/api/invoices/{id}/items` | expanded lots (lazy-loaded on first expand) |
| PATCH | `/api/invoice-items/{id}` | company / certificate / price / payment / notes |
| GET | `/invoices/{id}/pdf`, `/auctions/{id}/file` | authenticated file stream |
| GET | `/api/settlements/companies?page&per_page&q` | company totals |
| GET | `/api/settlements/companies/{id}/bills` | bills with unpaid items |
| GET | `/api/settlements/companies/{id}/items?invoice_id=` | unpaid lots of a bill |
| POST | `/api/settlements` (`company_id`, `invoice_id`, `item_ids[]`) | settle |

All `/api/*` require an authenticated session (401 JSON otherwise); all mutating routes require CSRF.

---

## 8. Security and storage checklist
- Passwords: `password_hash`, never stored or logged in clear.
- Prepared statements only; `e()` on output; strict `Content-Security-Policy`, `X-Content-Type-Options`, `X-Frame-Options: DENY`, `Referrer-Policy`.
- Upload checks: extension **and** MIME (`finfo`) **and** magic bytes (`PK` for xlsx, `%PDF` for pdf); size limits (xlsx 20 MB, pdf 10 MB); random server file names; never trust the client name; path built from sanitised parts only.
- `storage/` outside the web root or fully denied by `.htaccess`; `storage/Data` and `storage/Invoices` created with `.gitkeep`.
- `php.ini` hints in README: `upload_max_filesize=25M`, `post_max_size=30M`, `max_execution_time=300`, `memory_limit=512M` (for the 1,000-row XLSX import).
- Display errors off in production; log to `storage/logs/` (git-ignored).

---

## 9. Build phases (copy-paste prompts for Cursor)

### Phase 0 — Project bootstrap
> Read `docs/PLAN.md` fully. Create the folder structure from §2, `composer.json` (phpoffice/phpspreadsheet, smalot/pdfparser, phpunit dev), `.env.example` (APP_ENV, BASE_URL, DB_HOST, DB_NAME=trivyom_dnjt, DB_USER, DB_PASS, ADMIN_EMAIL, ADMIN_PASSWORD, SESSION_NAME), `.gitignore` (see §10), `README.md` with XAMPP setup steps (clone into htdocs, `composer install`, import `database/schema.sql` in phpMyAdmin, copy `.env.example` → `.env`, run `php database/seed_admin.php`, open the app). Create `storage/Data` and `storage/Invoices` with `.gitkeep` and a deny-all `.htaccess`.

**Done when:** `composer install` works, folders exist, `git status` shows no secrets.

### Phase 1 — Core + database
> Implement `Env`, `Db` (PDO singleton, exceptions, utf8mb4), `Router` (GET/POST/PUT/PATCH/DELETE with `{id}` params, JSON/HTML responders), `Request`, `Response`, `View`, `Csrf`, `Auth`, helpers `e()`, `url()`, `asset()`, `Money` (bcmath). Write `database/schema.sql` exactly as in §4 and `database/seed_admin.php`.

**Done when:** schema imports cleanly in phpMyAdmin; seed script creates one admin with a hashed password; unknown route → 404 page.

### Phase 2 — Design system, layout, login, dashboard, change password
> Build `tokens.css`, `base.css`, `layout.css`, `components.css` and the JS UI kit (dialog, toast, searchSelect, pagination, expandRow) exactly per §3. Build the app layout with the responsive drawer (§3.3), login page (§6.1), dashboard (§6.2) and change-password (§6.4). Create a hidden `/_kit` page (dev only) showing every component in every state.

**Done when:** login works with the seeded admin; drawer is off-canvas on mobile; `/_kit` renders buttons, chips, badges, inputs, dialog, bottom sheet, toast, searchSelect, pagination, expandable row, skeletons; Lighthouse accessibility ≥ 95.

### Phase 3 — Company module
> Implement §6.6 end to end (list + pagination + search, add/edit dialog, delete rules, options endpoint). Reuse the UI kit; no new styles unless a component is missing.

**Done when:** CRUD works, pagination shows 1–10 then next page, delete is blocked when referenced, mobile cards look right.

### Phase 4 — Auction module + XLSX import
> Implement §6.5 and §5.1. Write `AuctionImportService` with the merge rules and transaction. Add `tests/AuctionImportTest.php` using a redacted 5-row workbook. Save the original file in `storage/Data`.

**Done when:** importing the sample workbook produces 1,030 `auction_lots`, 6 `companies`, `title`/`final_title`/`description` stored once, blank certificates stored as NULL, duplicate auction no rejected, delete removes lots + file, import of 1,030 rows finishes in < 15 s.

### Phase 5 — Invoice PDF parser + Add Invoice
> Implement `InvoicePdfParser` per §5.2 with unit tests matching the fixture table. Implement `/api/invoices/parse`, `/api/invoices`, the Add Invoice dialog (searchable auction dropdown, dropzone, Read PDF preview with warnings, Save), PDF storage in `storage/Invoices`.

**Done when:** both sample PDFs parse to the exact expected values (all tests green); preview shows warnings correctly (e.g. sale #155 vs selected auction); saved invoice creates the right number of `invoice_items` with `start_bid`, company and certificate defaults.

### Phase 6 — Invoice list + expandable lots + lot edit
> Implement §6.7: list (Auction No, Client, Receipts Total, Status), status edit dialog, delete, expandable row-card (click anywhere / chevron toggles, tap again closes), lazy-loaded lots list with inline company dropdown, Lot Edit dialog, notes chip, totals footer, View PDF.

**Done when:** every row expands/collapses from any click except buttons; company change persists; lot edit updates the row without reload; notes show as a chip; mobile layout stacks correctly.

### Phase 7 — Settlement
> Implement §6.8 with `SettlementService` (transactional, re-validates unpaid state). Company totals via SQL aggregates.

**Done when:** settling lots with total $X moves exactly $X from Pending to Paid; settling the same lot twice is rejected; Paid status appears in the invoice expanded list.

### Phase 8 — QA and polish
> Run through the checklist: all screens at 360, 390, 768, 1024, 1440 widths; keyboard navigation; empty/loading/error states; double-submit prevention; CSRF failure handling; long text wrapping; 1,000+ row performance (indexes, pagination in SQL). Fix visual inconsistencies against §3.

**Done when:** no horizontal page scroll at 360px, no console errors, all acceptance lists above still pass.

### Phase 9 — Push to GitHub
> Confirm `.gitignore` is respected (no `.env`, no `vendor/`, no real xlsx/pdf, no storage contents). Then run:
> ```bash
> git init
> git branch -M main
> git remote add origin https://github.com/id-48/Trivyom-DNJT.git
> git add .
> git status            # review: no secrets, no sample PII
> git commit -m "Initial commit: Trivyom DNJT admin panel"
> git push -u origin main
> ```

**Done when:** repository on GitHub shows the code + `.gitignore`; `storage/Data/.gitkeep` and `storage/Invoices/.gitkeep` exist but no uploaded files.

---

## 10. `.gitignore`

```gitignore
# secrets / env
.env
.env.*
!.env.example

# dependencies
/vendor/
/node_modules/

# uploaded data (contains client PII)
/storage/Data/*
/storage/Invoices/*
/storage/logs/*
!/storage/Data/.gitkeep
!/storage/Invoices/.gitkeep
!/storage/logs/.gitkeep

# real samples
/tests/fixtures/real/
*.xlsx
*.pdf
!/tests/fixtures/redacted/*

# OS / IDE / tooling
.DS_Store
Thumbs.db
.idea/
.vscode/
*.log
.phpunit.result.cache
composer.phar
```

---

## 11. Assumptions and open questions (defaults are already built in; tell me to change any)

1. **Which sheet column is "Price"?** The Settlement/expanded list needs the amount owed to the company. Default: `Price Base` from the Final sheet (supplier cost). Alternative: `Price`. One-line change in `InvoiceService::defaultCompanyPrice()`.
2. **Currency:** you said one Price will be in INR and everything else in USD, and that you will tell us when INR starts. Until then all amounts are stored/displayed as **USD**. The DB already has `price_currency ENUM('USD','INR')` and `config/currency.php`; switching later needs no migration — only the rate/config and display.
3. **Unpaid invoices have no Receipts Total** in the PDF, so the list shows `—` (stored NULL), not `$0.00`.
4. **Lot title/description in invoices are truncated** ("Ova...") so the DB lot is used; the sample workbook is not auction #155/#156 (lot 489 differs), which is why the parser warns when `sale_no` ≠ selected auction.
5. **Bill No in Settlement** = the invoice (bidcard) the lots belong to.
6. **Payment status (to company)** can also be edited in the Lot Edit dialog; totals are always computed from `invoice_items`, so both paths stay consistent.
7. **Auction delete** is blocked while invoices exist (safer than cascade-deleting financial records).
8. Single admin user; no roles/registration.

Out of scope for v1: multi-user roles, email sending, INR conversion, viewing auction lots in a screen (can be added after Phase 8: `/auctions/{id}/lots`).
