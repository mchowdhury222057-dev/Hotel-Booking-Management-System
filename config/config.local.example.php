<?php
/**
 * Server-specific settings. Copy this file to config/config.local.php and fill it in.
 *
 * config.local.php is never committed (see .gitignore) and is blocked from web access by
 * config/.htaccess. Only the keys you set here override config/config.php; on hosts that
 * support environment variables you can use those instead (APP_ENV, DB_HOST, DB_PASS, ...).
 *
 * tools/build-deploy.php can generate this file for you:
 *   C:/xampp/php/php.exe tools/build-deploy.php --base-url= --db-host=sql000.example.com \
 *       --db-name=if0_000000_hotel --db-user=if0_000000 --db-pass=secret
 */
return [
    'app' => [
        'env'      => 'production',   // hides error details from visitors (they are logged instead)
        'base_url' => '',             // '' when the site is at the domain root; '/folder' when it lives in a sub-folder
        'demo'     => true,           // true: show demo sign-in accounts on the login page. false for a real hotel.
        'timezone' => 'Asia/Dhaka',
    ],
    'db' => [
        'host' => 'sql000.example.com',   // from your hosting control panel ("MySQL hostname")
        'port' => 3306,
        'name' => 'if0_000000_hotel',     // the database you created in the control panel
        'user' => 'if0_000000',
        'pass' => 'your-database-password',
    ],
];
