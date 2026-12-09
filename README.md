# Aurelia Grand — Hotel Booking Management System

A database-driven boutique hotel platform built with plain PHP, MySQL/MariaDB, Tailwind CSS and vanilla JavaScript.

- **Public site:** editorial landing page with live availability search, room catalogue with filters, an 8-stage reservation checkout, a printable "Brass Keycard" confirmation, and a guest dashboard (My stays) with policy-based cancellation.
- **Back office:** dashboard with KPIs and SVG charts, reservation ledger (check-in, check-out, desk payments, cancellations, room moves), room matrix with category and room management (including photo uploads), housekeeping board, staff management and hotel settings.
- **Roles:** `admin`, `staff` (with housekeeping supervisors), `guest`. Every permission is enforced on the server.

> Payments are **simulated**. No card data is collected or stored, and the project does not claim PCI compliance. Emails are written to `storage/logs/mail.log` instead of being sent.

## Requirements

- PHP 8.2+ (developed on XAMPP's PHP 8.2.12)
- MySQL 8 or MariaDB 10.4+
- Apache with `mod_rewrite`/`.htaccess` support (XAMPP works out of the box)
- Node.js, only if you want to rebuild the CSS (`assets/css/compiled.css` is committed)

## Setup (XAMPP on Windows)

1. Place the project at `C:\xampp\htdocs\hotel-booking-management-system`.
   If it lives elsewhere, create a junction:
   `New-Item -ItemType Junction -Path C:\xampp\htdocs\hotel-booking-management-system -Target <project path>`
2. Start Apache and MySQL from the XAMPP control panel.
3. Create the database and import the schema with seed data (re-importing replaces the app's tables):
   - phpMyAdmin → New → `hotel_booking_db` (utf8mb4_unicode_ci) → Import → `database/schema.sql`, or
   - `C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS hotel_booking_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"`
     then `C:\xampp\mysql\bin\mysql.exe -u root hotel_booking_db < database/schema.sql`
4. Open <http://localhost/hotel-booking-management-system/>.

Database settings default to `root` with an empty password on `127.0.0.1` (`config/config.php`). Override them with environment variables, or with an untracked `config/config.local.php` (start from `config/config.local.example.php`).

## Deploying

`tools/build-deploy.php` builds an upload-ready package with the right paths and an optional server config. Step-by-step instructions for free PHP hosting (InfinityFree and other cPanel-style hosts) are in [DEPLOY.md](DEPLOY.md).

## Demo logins

These come from the seed data. With demo mode on (the default), they are listed on the login page. Change or remove them for a real hotel.

| Role | Email | Password |
|---|---|---|
| Admin | admin@aureliagrand.test | Admin@12345 |
| Staff (front office) | rahim.front@aureliagrand.test | Staff@12345 |
| Staff (housekeeping supervisor) | nadia.hk@aureliagrand.test | Staff@12345 |
| Guest | guest@aureliagrand.test | Guest@12345 |

## How double booking is prevented

`BookingService::create()` runs in a single transaction. It releases expired unpaid holds, locks every room of the requested categories with `SELECT … FOR UPDATE` (always in the same order), re-checks availability inside the lock, and recalculates the price on the server from database values. Any error rolls the whole transaction back. Connections use `READ COMMITTED`, so a request that waited for the lock sees the booking that the first request just saved and is rejected with a 409.

## Tests

```bash
# Service tests against the real database (re-imports schema.sql first)
C:/xampp/php/php.exe tests/run.php

# HTTP smoke tests through Apache; run right after tests/run.php
bash tests/http_smoke.sh

# Syntax check
find . -name "*.php" -not -path "./node_modules/*" -exec C:/xampp/php/php.exe -l {} \;
```

`tests/run.php` covers pricing, availability edge cases, a two-process concurrency race, the booking state machine, cancellation policy, housekeeping permissions, uploads and security helpers. `tests/http_smoke.sh` walks through registration, login, search, booking, cancellation, admin and staff actions, authorization failures, CSRF rejection, rate limiting and logout.

Both suites modify data. Re-import `database/schema.sql` afterwards for a clean seed.

## Rebuilding the CSS

```bash
npm install
npm run build:css   # or: npm run watch:css
```

## Project layout

```
*.php              public pages (thin controllers + views)
actions/           POST/fetch endpoints (CSRF + role checks, then call lib/)
admin/             back-office pages
lib/               all business logic (availability, pricing, bookings, rooms, housekeeping, auth)
config/            bootstrap, configuration, PDO wrapper, helpers
includes/          layouts and partials
assets/            CSS, JS, images (credits in assets/images/CREDITS.md)
database/schema.sql
tests/
```

Conventions, security rules and the booking state machine are documented in `CLAUDE.md`.

## Known limitations

- Payments go through a simulated gateway (`lib/SimulatedGateway.php`) behind a `PaymentGateway` interface, ready for a real provider.
- No SMTP: outgoing mail (confirmations, password reset links) is logged to `storage/logs/mail.log`.
- Fonts are loaded from Google Fonts.
- Developed and tested on PHP 8.2; not yet run on 8.3.

Photography from [Unsplash](https://unsplash.com) (see `assets/images/CREDITS.md`).
