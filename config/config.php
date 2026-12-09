<?php
/**
 * Application configuration.
 *
 * DEVELOPMENT DEFAULTS for local XAMPP. Values can be overridden in two ways:
 *   1. Environment variables (Apache `SetEnv` or the host environment).
 *   2. config/config.local.php, an untracked file returning an array of overrides.
 *      Use this on shared/free hosting, where environment variables are not available.
 *      Start from config/config.local.example.php.
 * This directory is blocked from web access by the root .htaccess.
 */
declare(strict_types=1);

$env = static function (string $key, $default) {
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
};

$config = [
    'app' => [
        'name'      => 'Aurelia Grand',
        'env'       => $env('APP_ENV', 'development'),           // development | production
        // Demo mode shows the demo sign-in accounts on the login page and explains that
        // emails are not sent. Turn it off for a real hotel.
        'demo'      => filter_var($env('APP_DEMO', '1'), FILTER_VALIDATE_BOOLEAN),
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

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $overrides = require $local;
    if (is_array($overrides)) {
        $config = array_replace_recursive($config, $overrides);
        $config['app']['base_url'] = rtrim((string) $config['app']['base_url'], '/');
    }
}

return $config;
