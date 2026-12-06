<?php
/**
 * Application configuration.
 *
 * DEVELOPMENT DEFAULTS for local XAMPP. Every value can be overridden with an
 * environment variable (set them in Apache `SetEnv` or the host environment) so
 * production credentials never need to be written into this file.
 * This directory is blocked from web access by the root .htaccess.
 */
declare(strict_types=1);

$env = static function (string $key, $default) {
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
};

return [
    'app' => [
        'name'      => 'Aurelia Grand',
        'env'       => $env('APP_ENV', 'development'),           // development | production
        'base_url'  => rtrim($env('APP_BASE_URL', '/hotel-booking-management-system'), '/'),
        'timezone'  => $env('APP_TIMEZONE', 'Asia/Dhaka'),
        'log_file'  => dirname(__DIR__) . '/storage/logs/app.log',
        'mail_log'  => dirname(__DIR__) . '/storage/logs/mail.log',
    ],
    'db' => [
        'host'     => $env('DB_HOST', '127.0.0.1'),
        'port'     => (int) $env('DB_PORT', 3306),
        'name'     => $env('DB_NAME', 'hotel_booking_db'),
        'user'     => $env('DB_USER', 'root'),
        'pass'     => $env('DB_PASS', ''),
        'charset'  => 'utf8mb4',
    ],
    'session' => [
        'name'          => 'AURELIA_SID',
        'idle_timeout'  => 7200,            // seconds
        'remember_days' => 30,
    ],
    'security' => [
        'login_max_attempts'   => 5,
        'login_window_minutes' => 15,
        'upload_max_bytes'     => 3 * 1024 * 1024,
        'password_min_length'  => 8,
        'reset_token_minutes'  => 60,
    ],
];
