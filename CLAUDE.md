# CLAUDE.md — Aurelia Grand · Boutique Hotel & Residences

Permanent development reference for the Aurelia Grand Hotel Booking Management System.
Every change to this project must follow the conventions below.

---

## 1. Product summary

A database-driven boutique hotel platform:

- **Public site:** editorial landing page, accommodation catalog, an 8-step reservation checkout, digital "Brass Keycard" confirmation, and a guest dashboard.
- **Back office:** executive dashboard, reservation ledger, room matrix, housekeeping board, staff management and hotel settings.
- **Roles:** `admin`, `staff`, `guest`.

## 2. Stack and environment

| Item | Value |
|---|---|
| PHP | 8.2+ (XAMPP ships 8.2.12). Code must stay valid on 8.2 and 8.3: no typed class constants, no `json_validate()`, no `#[\Override]`. |
| DB | MySQL 8 / MariaDB 10.4+ (XAMPP ships MariaDB 10.4.32), InnoDB, utf8mb4 |
| DB access | PDO only, native prepared statements |
| Frontend | HTML5, Tailwind CSS v4 (CLI build), `assets/css/custom.css`, vanilla ES6+ (`assets/js/app.js`) |
| Fonts | Google Fonts: Cormorant Garamond (headings), DM Sans (body, nav, labels) |
| Icons | Inline Lucide SVG paths via `icon('name')` (`includes/partials/icons.php`). No icon CDN. |
| Charts | Hand-built SVG in `app.js`. No chart library. |
| Forbidden | Laravel, React, Vue, Node backend, Bootstrap, jQuery, any PHP framework |

**Location:** the source lives at `d:\HBMS\hotel-booking-management-system`, served through the junction `C:\xampp\htdocs\hotel-booking-management-system`.
URL: `http://localhost/hotel-booking-management-system/`

### Commands

```bash
# Tailwind build (Node only needed for CSS work; compiled.css is committed)
npm install
npm run build:css      # one-off minified build
npm run watch:css      # during UI work

# Syntax check every PHP file
find . -name "*.php" -not -path "./node_modules/*" -exec C:/xampp/php/php.exe -l {} \;

# Import database (schema.sql imports INTO an existing DB and replaces the app's tables)
C:/xampp/mysql/bin/mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS hotel_booking_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
C:/xampp/mysql/bin/mysql.exe -u root hotel_booking_db < database/schema.sql

# Deployment package for shared/free hosting (see DEPLOY.md)
C:/xampp/php/php.exe tools/build-deploy.php --base-url= --db-host=… --db-name=… --db-user=… --db-pass=…

# Service-level tests (real DB) and HTTP smoke tests (Apache running)
C:/xampp/php/php.exe tests/run.php      # re-imports schema.sql first (use --no-reset to keep data)
bash tests/http_smoke.sh                # run right after tests/run.php (needs the fresh seed)
```

## 3. Directory conventions

```
/                     public entry pages (thin controllers + views)
config/               bootstrap.php (include first), config.php (defaults + env), config.local.php (untracked server overrides), database.php (PDO), helpers.php
lib/                  ALL business logic, as static-method service classes (one class per file)
actions/              POST/fetch endpoints, grouped by area. They validate CSRF + role, call lib/, then redirect or return JSON.
admin/                back-office pages (admin + staff, role-checked per page)
includes/             header.php, footer.php, admin_sidebar.php, admin_header.php, admin_footer.php
includes/partials/    reusable view fragments (icons, keycard, room card, flash, error pages)
assets/               css, js, images (+ images/CREDITS.md), uploads/rooms (user uploads; PHP exec disabled)
storage/logs/         app.log, mail.log (web access denied)
database/schema.sql   full schema + seed
tests/                run.php (CLI, includes a two-process concurrency test), http_smoke.sh (curl)
tools/build-deploy.php builds build/ (upload folder + zip + schema.sql) for hosting; build/ is not committed
404.php               ErrorDocument target (missing or protected paths)
.htaccess             denies config/ lib/ includes/ database/ storage/ tests/ node_modules/, dotfiles, *.sql/*.md/*.log
```

Rules:

- **Every entry point** (page or action) starts with `require __DIR__ . '/config/bootstrap.php';` (adjust the relative path).
- **No business logic in pages or actions.** Availability, pricing, booking state, room status and housekeeping rules live only in `lib/`. Pages call services; actions call services.
- **No duplicated SQL** for the same concept. Reuse `Availability::overlapSql()` for every availability question.
- Views escape **every** dynamic value with `e()`.
- Keep files focused. A page file contains its controller logic at the top and markup below.

## 4. Naming

- PHP functions: `snake_case` helpers in `helpers.php`. Classes: `PascalCase`. Methods: `camelCase`.
- DB tables: plural `snake_case`. Columns: `snake_case`. FKs: `<singular>_id`.
- Booking reference: `AUR-YYMMDD-XXXXXX`, where X comes from the Crockford base32 alphabet via `random_bytes`.
- Payment reference: `PAY-…` / `RFD-…`.
- Action names (`?action=` / `action` field): `kebab-case`, e.g. `check-in`, `update-room-status`.
- CSS: Tailwind utilities first. Component classes in `custom.css` use the `ag-` prefix (e.g. `.ag-btn`, `.ag-input`, `.ag-label`).
- JS: modules namespaced inside `app.js` as `AG.<module>`. Data hooks use `data-ag-*` attributes.

## 5. Design system

### Tokens (also defined in `assets/css/tailwind.input.css` `@theme`)

| Token | Hex | Tailwind name |
|---|---|---|
| Obsidian Spruce | `#172B26` | `spruce` |
| Deep Forest | `#203A32` | `forest` |
| Antique Brass | `#D4B477` | `brass` |
| Champagne | `#E8D8B8` | `champagne` |
| Warm Ivory | `#F5F1E8` | `ivory` |
| Pure White | `#FFFFFF` | `white` |
| Charcoal | `#29251F` | `charcoal` |
| Muted Stone | `#89877F` | `stone` |
| Border | `#E4DED2` | `line` |

Status colours (admin only, muted to stay in palette): available `#5B7F6A`, occupied `#8C4A3C`, reserved `#B08A3E`, maintenance `#6B6F7A`, out of service `#3A3A3A`.

### Typography

- **Headings:** `font-display` (Cormorant Garamond), weights 400–600, large sizes, tight leading, often italic for accent words.
- **Body and nav:** `font-sans` (DM Sans) 400/500.
- **Eyebrow labels:** `.ag-eyebrow`, which is DM Sans 11–12px uppercase with `tracking-[0.22em]`.

### Principles

- Editorial and asymmetrical. Generous whitespace. Full-bleed photography with elegant cropping (`object-cover` with deliberate `object-position`).
- Thin 1px borders (`border-line`). Restrained shadows (`shadow-[0_1px_2px_rgba(23,43,38,.06)]`). Radius ≤ 2px (`rounded-sm`) or none.
- No gradients except the dark photo overlay. No generic card-grid repetition.
- Transitions are 200–500ms ease-out. Respect `prefers-reduced-motion`.
- Every list has a designed **empty state**. Every async action has **loading**, **success** and **error** states (toasts).
- Responsive targets: 1440 / 1024 / 768 / 390 / 360. No horizontal overflow. Tables become stacked cards or scroll inside a wrapper on mobile.

## 6. Security rules (non-negotiable)

1. **SQL:** prepared statements only. Never interpolate input. Dynamic `IN (...)` lists are built from placeholders. Dynamic `ORDER BY` uses a whitelist.
2. **Passwords:** `password_hash(PASSWORD_DEFAULT)` and `password_verify()`. Rehash when `password_needs_rehash()`.
3. **CSRF:** every state-changing request calls `csrf_verify()`. Forms use `<?= csrf_field() ?>`. Fetch sends the `X-CSRF-Token` header (meta tag `csrf-token`). A failed check returns **403** ("Session expired"). Never use non-standard codes such as 419: Apache rewrites unknown status codes to 500.
4. **XSS:** use `e()` (htmlspecialchars, ENT_QUOTES, UTF-8) on all output. JSON for JS uses `json_encode` with `JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT`.
5. **Sessions:**
   - Custom name, `use_strict_mode`, HttpOnly, SameSite=Lax, Secure under HTTPS.
   - `session_regenerate_id(true)` on login and on privilege change.
   - 2h idle timeout.
6. **Authorization is server-side:** `require_login()`, `require_role(['admin', ...])`, plus ownership checks (`BookingService::canView()`). A hidden button is never authorization.
7. **Login rate limit:** 5 failures per (email, IP) per 15 minutes (`RateLimiter`).
8. **Uploads** (`Upload::image()`):
   - finfo MIME whitelist (jpeg/png/webp) plus a `getimagesize()` check.
   - Maximum size 3 MB.
   - Files get a random name and are stored in `assets/uploads/rooms/`, where `.htaccess` blocks script execution.
9. **Redirects:** `redirect()` only accepts internal paths. `safe_redirect_target()` rejects schemes, `//` and backslashes.
10. **Errors:** log to `storage/logs/app.log`. Users see a generic message. Never show stack traces or SQL when `APP_ENV !== 'development'`. Even in development, actions return generic JSON errors.
11. **Transactions:** every multi-row write uses `Database::transaction()`, which rolls back on any throwable.
12. **Credentials:** development defaults live in `config/config.php`. Server values come from environment variables or the untracked `config/config.local.php`. All of `config/` is unreachable over the web (`.htaccess` deny).
13. **Payments:** the gateway is **simulated** (`SimulatedGateway`). Never collect, store or log card numbers or CVV. Never claim PCI compliance.
14. **Financial records** (`payments`, `bookings`) are never deleted. Refunds are new `payments` rows with `payment_type = 'refund'`. FKs from financial tables use `ON DELETE RESTRICT`.
15. **CSP:** `bootstrap.php` sends `script-src 'self'`. Never add inline `<script>` code, `on*=` attributes or `javascript:` URLs. JSON data blocks (`<script type="application/json">`) are fine. Inline `style=""` is allowed.
16. **Portable paths:** the app must work at a domain root (`base_url = ''`) and in a sub-folder.
    - Build URLs with `url()`/`asset()` in PHP and `appBase()` in `app.js`. Never concatenate the raw `app-base` meta, which is `/` at a root.
    - `schema.sql` must stay free of `CREATE DATABASE`/`USE` and set the charset on every table.

## 7. Booking engine rules

- **Date range semantics:** a stay occupies nights `check_in <= date < check_out`. Same-day turnover is allowed.
- **A room blocks a range** when a `booking_rooms` row links it to a booking with `b.check_in < :check_out AND b.check_out > :check_in` and
  `booking_status IN ('confirmed','checked_in')` **or** (`booking_status = 'pending' AND hold_expires_at > NOW()`).
- Rooms with `operational_status IN ('maintenance','out_of_service')` are never sellable.
- **Pending holds** expire after `pending_hold_minutes` (setting, default 30). `Availability::expireStaleHolds()` lazily marks them `expired`, but the predicate above already ignores stale holds.
- **`BookingService::create()`** runs entirely inside one transaction:
  1. Sweep expired holds.
  2. `SELECT … FROM rooms WHERE room_type_id IN (…) ORDER BY id FOR UPDATE`. Every connection runs at **READ COMMITTED** (`config/database.php`), so the re-check after the lock sees bookings committed by the request that held it.
  3. Re-validate availability of the chosen or auto-assigned rooms.
  4. Validate capacity.
  5. Price with `Pricing::quote()` from DB values only.
  6. Insert the booking, rooms, guests and services.
  7. Generate a unique reference (retry on 1062).
  8. Log and commit.
- **Client prices are display-only.** The server ignores any price sent by the client.

### Booking state machine (`BookingService::TRANSITIONS`)

| From → To | Who | Guard |
|---|---|---|
| pending → confirmed | admin; system after a successful payment | hold not expired, rooms still free |
| pending → expired | system | `hold_expires_at <= NOW()` |
| pending/confirmed → cancelled | admin; owning guest | now before check-in datetime |
| confirmed → checked_in | admin, staff | `check_in <= today < check_out`; rooms in service |
| checked_in → checked_out | admin, staff | balance settled (`payment_status = 'paid'`) |

- On check-in, each room's `operational_status` becomes `occupied`.
- On check-out, each room becomes `available`, its `housekeeping_status` becomes `dirty`, and a `checkout_clean` task is created.

### Cancellation policy (settings)

- More than `free_cancellation_hours` (48) before the check-in time: full refund.
- Otherwise: a fee of `cancellation_fee_percent` (50) % of the first night's room charge. The rest of any paid amount is refunded.
- Cancellation is not allowed after check-in time, for checked-in or completed stays, or for already cancelled or expired bookings.

### Pricing (`Pricing::quote()`)

- Room subtotal: Σ(room type `base_price` × nights) per room.
- Services, by unit:
  - `per_stay`: price × qty
  - `per_night`: price × nights × qty
  - `per_guest_per_night`: price × (adults + children) × nights
  - `per_person`: price × qty
- Discount: when nights ≥ `los_discount_nights`, take `los_discount_percent` % off the room subtotal.
- Tax: `tax_rate` % (VAT) on (room subtotal + services − discount).
- Total = subtotal + services − discount + tax. Everything is rounded to 2 decimals with DECIMAL storage.

## 8. Roles and permissions

| Capability | admin | staff | guest |
|---|---|---|---|
| Search, book, view own bookings, cancel own | ✓ | ✓ | ✓ |
| Back-office dashboard | ✓ | ✓ (operational view) | ✗ |
| Reservation ledger | all bookings | assigned + today's arrivals/departures/in-house | ✗ |
| Confirm / cancel any booking | ✓ | ✗ | ✗ |
| Check-in / check-out / record desk payment | ✓ | ✓ | ✗ |
| Room types & rooms CRUD, operational status | ✓ | ✗ | ✗ |
| Housekeeping status, own tasks, notes | ✓ | ✓ | ✗ |
| Assign tasks / inspect rooms | ✓ | supervisors (`staff.is_supervisor`) | ✗ |
| Staff management, hotel settings | ✓ | ✗ | ✗ |

## 9. Response conventions for actions

- In JS, read a form's URL with `form.getAttribute('action')`, never `form.action`. Our forms contain `<input name="action">`, which clobbers the property.
- Detect fetch requests with `is_ajax()` (header `X-Requested-With: fetch` or `Accept: application/json`).
- JSON responses look like `{ "ok": true|false, "message": "...", "data": {...} }`. Use HTTP 422 for validation errors, 403 for authorization, 409 for conflicts and 500 for unexpected errors.
- Non-AJAX requests get a flash message plus a redirect (PRG pattern).

## 10. Demo credentials (seed data; shown on the login page while `app.demo` is true)

| Role | Email | Password |
|---|---|---|
| Admin | admin@aureliagrand.test | Admin@12345 |
| Staff (front office) | rahim.front@aureliagrand.test | Staff@12345 |
| Staff (housekeeping supervisor) | nadia.hk@aureliagrand.test | Staff@12345 |
| Guest | guest@aureliagrand.test | Guest@12345 |

## 11. Working agreements

- Test each module before moving on. Run `php -l` after every edit batch.
- Don't fabricate statistics or availability. Everything comes from the DB.
- Preserve working behaviour when refactoring. Re-run `tests/run.php` and `tests/http_smoke.sh`.
- Report test results truthfully.
