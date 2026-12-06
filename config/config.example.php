<?php
/**
 * Production configuration reference.
 *
 * Do NOT put production secrets in config.php. Instead, provide them as
 * environment variables, e.g. in the Apache virtual host:
 *
 *   SetEnv APP_ENV        production
 *   SetEnv APP_BASE_URL   ""                 # empty when served from the domain root
 *   SetEnv APP_TIMEZONE   Asia/Dhaka
 *   SetEnv DB_HOST        127.0.0.1
 *   SetEnv DB_PORT        3306
 *   SetEnv DB_NAME        hotel_booking_db
 *   SetEnv DB_USER        aurelia_app        # least-privilege account (SELECT/INSERT/UPDATE/DELETE only)
 *   SetEnv DB_PASS        <strong secret>
 *
 * Production checklist:
 *  - Serve over HTTPS (session cookies automatically become Secure).
 *  - APP_ENV=production hides all error detail from users (errors are logged to storage/logs/app.log).
 *  - Change every development account password listed in CLAUDE.md, or remove the seed accounts.
 *  - Replace SimulatedGateway (lib/PaymentGateway.php) with a real, PCI-compliant hosted payment provider.
 *  - Configure a real mail transport in Mailer::send() (lib/Mailer.php).
 */
return require __DIR__ . '/config.php';
