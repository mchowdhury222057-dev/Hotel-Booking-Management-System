<?php
/**
 * Application bootstrap — include first from every entry point.
 * Sets up error handling, timezone, class loading, the secure session and
 * restores "remember me" logins.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

require __DIR__ . '/helpers.php';
require __DIR__ . '/database.php';

date_default_timezone_set((string) app_config('app', 'timezone'));
mb_internal_encoding('UTF-8');

// ---------------------------------------------------------------------------
// Errors: log everything, display nothing sensitive.
// ---------------------------------------------------------------------------
error_reporting(E_ALL);
ini_set('display_errors', is_dev() && PHP_SAPI === 'cli' ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', (string) app_config('app', 'log_file'));

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
        error_log(sprintf('[%s] Deprecated: %s in %s:%d', date('Y-m-d H:i:s'), $message, $file, $line));
        return true;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $e): void {
    $ref = strtoupper(bin2hex(random_bytes(4)));
    error_log(sprintf(
        "[%s] [ref %s] %s: %s in %s:%d\n%s",
        date('Y-m-d H:i:s'),
        $ref,
        get_class($e),
        $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
        $e->getTraceAsString()
    ));
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $e . PHP_EOL);
        exit(1);
    }
    $message = 'An unexpected error occurred. Please try again. (Reference ' . $ref . ')';
    if ($e instanceof PDOException && str_contains($e->getMessage(), 'SQLSTATE[HY000] [2002]')) {
        $message = 'The reservation system is temporarily unavailable. Please try again shortly. (Reference ' . $ref . ')';
    }
    abort(500, $message);
});

// ---------------------------------------------------------------------------
// Class loading for lib/ (one class per file).
// ---------------------------------------------------------------------------
spl_autoload_register(static function (string $class): void {
    if (!preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $class)) {
        return;
    }
    $file = APP_ROOT . '/lib/' . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});

// ---------------------------------------------------------------------------
// Security headers & hardened session (web only).
// ---------------------------------------------------------------------------
if (PHP_SAPI !== 'cli') {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    // Scripts only from this site; styles allow inline style="" attributes and Google Fonts.
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
        . "font-src 'self' https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self'; object-src 'none'; "
        . "base-uri 'self'; form-action 'self'; frame-ancestors 'self'");

    $https = is_https();
    if ($https) {
        header('Strict-Transport-Security: max-age=15552000');
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');

    // Keep sessions in the app's own protected folder. On shared hosting the server-wide session
    // directory is often unreadable, so PHP's periodic cleanup there raises a notice (→ error page).
    $sessionDir = APP_ROOT . '/storage/sessions';
    if ((is_dir($sessionDir) || @mkdir($sessionDir, 0700, true)) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
        ini_set('session.gc_maxlifetime', (string) max(1440, (int) app_config('session', 'idle_timeout')));
    }

    session_name((string) app_config('session', 'name'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => app_config('app', 'base_url') . '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    // Idle timeout.
    $idle = (int) app_config('session', 'idle_timeout');
    if (isset($_SESSION['_last_activity']) && (time() - (int) $_SESSION['_last_activity']) > $idle) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['_last_activity'] = time();

    // Old input is available for exactly one request after it was remembered.
    $_SESSION['_old_current'] = $_SESSION['_old'] ?? [];
    unset($_SESSION['_old']);

    Auth::restoreFromRememberCookie();
}
