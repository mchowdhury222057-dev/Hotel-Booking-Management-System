<?php
/**
 * Shared helper functions (output, routing, CSRF, flash, auth guards, formatting, input).
 * Business rules do NOT belong here — see lib/.
 */
declare(strict_types=1);

// ---------------------------------------------------------------------------
// Configuration & environment
// ---------------------------------------------------------------------------

/** @return mixed */
function app_config(string $section, ?string $key = null)
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/config.php';
    }
    $value = $config[$section] ?? null;
    if ($key === null) {
        return $value;
    }
    return is_array($value) ? ($value[$key] ?? null) : null;
}

/** True when the request arrived over HTTPS, including behind a TLS-terminating proxy (common on shared hosting). */
function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443) {
        return true;
    }
    return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on';
}

/** Demo installations show the demo accounts and explain that emails are not sent. */
function is_demo(): bool
{
    return (bool) app_config('app', 'demo');
}

function is_dev(): bool
{
    return app_config('app', 'env') === 'development';
}

/** Hotel setting from the database (cached per request). */
function setting(string $key, $default = null)
{
    return Settings::get($key, $default);
}

// ---------------------------------------------------------------------------
// Output escaping
// ---------------------------------------------------------------------------

function e($value): string
{
    if ($value === null) {
        return '';
    }
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** JSON safe to embed inside a <script> block or a data-attribute. */
function json_attr($value): string
{
    return (string) json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}

// ---------------------------------------------------------------------------
// URLs & redirects
// ---------------------------------------------------------------------------

function url(string $path = '', array $query = []): string
{
    $base = app_config('app', 'base_url');
    $path = ltrim($path, '/');
    $url = $base . '/' . $path;
    if ($query) {
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
    }
    return $url;
}

/** Asset URL with a filemtime cache-buster. */
function asset(string $path): string
{
    $path = ltrim($path, '/');
    $file = APP_ROOT . '/' . $path;
    $v = is_file($file) ? (string) filemtime($file) : '1';
    return url($path) . '?v=' . $v;
}

/**
 * Returns a safe internal path for post-login/post-action redirects.
 * Rejects absolute URLs, protocol-relative URLs, backslashes and control chars.
 */
function safe_redirect_target(?string $target, string $fallback = ''): string
{
    $target = trim((string) $target);
    if (
        $target === ''
        || preg_match('#^[a-z][a-z0-9+.-]*:#i', $target)   // scheme
        || str_starts_with($target, '//')
        || str_contains($target, '\\')
        || preg_match('/[\x00-\x1F\x7F]/', $target)
    ) {
        return $fallback;
    }
    $base = app_config('app', 'base_url');
    if ($base !== '' && str_starts_with($target, $base . '/')) {
        $target = substr($target, strlen($base) + 1);
    }
    return ltrim($target, '/');
}

/** Redirect to an internal path (relative to the app base). Never accepts external URLs. */
function redirect(string $path = '', array $query = []): never
{
    $path = safe_redirect_target($path, '');
    header('Location: ' . url($path, $query), true, 303);
    exit;
}

function redirect_back(string $fallback = ''): never
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $target = '';
    if ($ref !== '') {
        $parts = parse_url($ref);
        $host = $parts['host'] ?? '';
        if ($host === '' || strcasecmp($host, (string) ($_SERVER['HTTP_HOST'] ?? '')) === 0 || strcasecmp($host . ':' . ($parts['port'] ?? ''), (string) ($_SERVER['HTTP_HOST'] ?? '')) === 0) {
            $target = ($parts['path'] ?? '') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        }
    }
    redirect(safe_redirect_target($target, $fallback));
}

function current_path(): string
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    return safe_redirect_target($uri, '');
}

// ---------------------------------------------------------------------------
// Request helpers
// ---------------------------------------------------------------------------

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function is_ajax(): bool
{
    $xrw = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
    return $xrw === 'fetch' || $xrw === 'xmlhttprequest' || str_contains($accept, 'application/json');
}

function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_ok(string $message = '', array $data = []): never
{
    json_response(['ok' => true, 'message' => $message, 'data' => $data]);
}

function json_fail(string $message, int $status = 422, array $data = []): never
{
    json_response(['ok' => false, 'message' => $message, 'data' => $data], $status);
}

/**
 * Responds to an action outcome: JSON for fetch requests, flash + redirect otherwise.
 */
function respond(bool $ok, string $message, string $redirectTo, array $data = [], int $failStatus = 422): never
{
    if (is_ajax()) {
        $ok ? json_ok($message, $data) : json_fail($message, $failStatus, $data);
    }
    flash($ok ? 'success' : 'error', $message);
    redirect($redirectTo);
}

/** Stops with an error page (or JSON for fetch requests). */
function abort(int $status, string $message = '', string $title = ''): never
{
    // Only standard status codes: Apache rewrites unknown ones (e.g. 419) to 500.
    $titles = [400 => 'Bad request', 403 => 'Access denied', 404 => 'Page not found', 405 => 'Method not allowed', 409 => 'Conflict', 422 => 'Invalid request', 429 => 'Too many attempts', 500 => 'Something went wrong'];
    $title = $title !== '' ? $title : ($titles[$status] ?? 'Error');
    if ($message === '') {
        $message = [
            403 => 'You do not have permission to view this page.',
            404 => 'The page you were looking for has moved or no longer exists.',
            429 => 'Too many attempts. Please wait a few minutes before trying again.',
            500 => 'An unexpected error occurred. Our team has been notified.',
        ][$status] ?? $title;
    }
    if (!headers_sent()) {
        http_response_code($status);
    }
    if (is_ajax()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => $message]);
        exit;
    }
    $errorStatus = $status;
    $errorTitle = $title;
    $errorMessage = $message;
    require APP_ROOT . '/includes/partials/error.php';
    exit;
}

function require_post(): void
{
    if (!is_post()) {
        abort(405);
    }
}

// ---------------------------------------------------------------------------
// Input
// ---------------------------------------------------------------------------

/** Trimmed string input with control characters stripped and length capped. */
function input_str(array $src, string $key, int $max = 255): string
{
    $v = $src[$key] ?? '';
    if (!is_scalar($v)) {
        return '';
    }
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', trim((string) $v)) ?? '';
    return mb_substr($v, 0, $max);
}

function input_int(array $src, string $key, int $default = 0, ?int $min = null, ?int $max = null): int
{
    $v = $src[$key] ?? null;
    if (!is_scalar($v) || filter_var($v, FILTER_VALIDATE_INT) === false) {
        $v = $default;
    }
    $v = (int) $v;
    if ($min !== null && $v < $min) {
        $v = $min;
    }
    if ($max !== null && $v > $max) {
        $v = $max;
    }
    return $v;
}

function input_decimal(array $src, string $key): ?float
{
    $v = $src[$key] ?? null;
    if (!is_scalar($v) || !is_numeric($v)) {
        return null;
    }
    return round((float) $v, 2);
}

/** Validates a Y-m-d date string; returns it normalised or null. */
function input_date(array $src, string $key): ?string
{
    $v = $src[$key] ?? '';
    if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
    return ($d && $d->format('Y-m-d') === $v) ? $v : null;
}

/** Array of positive ints from input (e.g. checkbox lists). */
function input_int_list(array $src, string $key): array
{
    $v = $src[$key] ?? [];
    if (!is_array($v)) {
        $v = $v === '' ? [] : explode(',', (string) $v);
    }
    $out = [];
    foreach ($v as $item) {
        if (is_scalar($item) && filter_var($item, FILTER_VALIDATE_INT) !== false && (int) $item > 0) {
            $out[] = (int) $item;
        }
    }
    return array_values(array_unique($out));
}

/** Request body for JSON fetch calls merged with $_POST. */
function request_data(): array
{
    static $data = null;
    if ($data !== null) {
        return $data;
    }
    $data = $_POST;
    $type = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
    if (str_contains($type, 'application/json')) {
        $raw = file_get_contents('php://input', false, null, 0, 1024 * 256);
        $json = json_decode((string) $raw, true);
        if (is_array($json)) {
            $data = array_merge($data, $json);
        }
    }
    return $data;
}

// ---------------------------------------------------------------------------
// Old input (re-populating forms after validation errors)
// ---------------------------------------------------------------------------

function remember_input(array $data, array $except = ['password', 'password_confirm', 'csrf_token']): void
{
    foreach ($except as $k) {
        unset($data[$k]);
    }
    $_SESSION['_old'] = $data;
}

function old(string $key, string $default = ''): string
{
    $v = $_SESSION['_old_current'][$key] ?? $default;
    return is_scalar($v) ? (string) $v : $default;
}

/** Field errors stored by the previous request (read once). */
function field_errors(): array
{
    static $errors = null;
    if ($errors === null) {
        $errors = is_array($_SESSION['_errors'] ?? null) ? $_SESSION['_errors'] : [];
        unset($_SESSION['_errors']);
    }
    return $errors;
}

/** Renders a field error paragraph (and returns aria attributes via field_invalid()). */
function field_error(string $field): string
{
    $errors = field_errors();
    return isset($errors[$field]) ? '<p class="ag-field-error" id="err-' . e($field) . '">' . e($errors[$field]) . '</p>' : '';
}

function field_invalid(string $field): string
{
    return isset(field_errors()[$field]) ? 'aria-invalid="true" aria-describedby="err-' . e($field) . '"' : '';
}

// ---------------------------------------------------------------------------
// CSRF
// ---------------------------------------------------------------------------

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Aborts with 403 ("Session expired") unless the request carries a valid CSRF token (form field or X-CSRF-Token header). */
function csrf_verify(): void
{
    $data = request_data();
    $sent = (string) ($data['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    $known = (string) ($_SESSION['_csrf'] ?? '');
    if ($known === '' || $sent === '' || !hash_equals($known, $sent)) {
        abort(403, 'Your session has expired or the form is invalid. Please refresh the page and try again.', 'Session expired');
    }
}

// ---------------------------------------------------------------------------
// Flash messages
// ---------------------------------------------------------------------------

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

// ---------------------------------------------------------------------------
// Authentication guards
// ---------------------------------------------------------------------------

function current_user(): ?array
{
    return Auth::user();
}

function is_logged_in(): bool
{
    return Auth::user() !== null;
}

function user_role(): ?string
{
    return Auth::user()['role'] ?? null;
}

function has_role(string ...$roles): bool
{
    $role = user_role();
    return $role !== null && in_array($role, $roles, true);
}

function require_login(): array
{
    $user = Auth::user();
    if ($user === null) {
        if (is_ajax()) {
            json_fail('Please sign in to continue.', 401);
        }
        flash('info', 'Please sign in to continue.');
        redirect('login.php', ['redirect' => current_path()]);
    }
    return $user;
}

/** Requires an authenticated user holding one of the given roles. */
function require_role(array $roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        ActivityLog::record('security.denied', 'user', (int) $user['id'], 'Access denied to ' . current_path());
        abort(403);
    }
    return $user;
}

// ---------------------------------------------------------------------------
// Formatting
// ---------------------------------------------------------------------------

function money($amount, bool $withDecimals = false): string
{
    $symbol = (string) setting('currency_symbol', '৳');
    $amount = (float) $amount;
    $neg = $amount < 0;
    $formatted = number_format(abs($amount), $withDecimals ? 2 : 0, '.', ',');
    return ($neg ? '−' : '') . $symbol . "\u{00A0}" . $formatted;
}

function format_date(?string $date, string $format = 'D, j M Y'): string
{
    if ($date === null || $date === '') {
        return '—';
    }
    try {
        return (new DateTimeImmutable($date))->format($format);
    } catch (Exception $e) {
        return '—';
    }
}

function format_datetime(?string $dt, string $format = 'j M Y, g:i a'): string
{
    return format_date($dt, $format);
}

function nights_between(string $checkIn, string $checkOut): int
{
    $a = new DateTimeImmutable($checkIn);
    $b = new DateTimeImmutable($checkOut);
    return (int) $a->diff($b)->format('%r%a');
}

function time_ago(?string $dt): string
{
    if (!$dt) {
        return '';
    }
    $diff = time() - strtotime($dt);
    if ($diff < 60) {
        return 'just now';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' min ago';
    }
    if ($diff < 86400) {
        return floor($diff / 3600) . ' h ago';
    }
    if ($diff < 604800) {
        return floor($diff / 86400) . ' d ago';
    }
    return format_date($dt, 'j M Y');
}

function today(): string
{
    return (new DateTimeImmutable('today'))->format('Y-m-d');
}

/** Human label for enum-ish values: "checked_in" → "Checked in". */
function label(string $value): string
{
    return ucfirst(str_replace('_', ' ', $value));
}

/** Badge CSS modifier for a status value. */
function status_badge(string $status): string
{
    $map = [
        'pending' => 'warn', 'confirmed' => 'ok', 'checked_in' => 'info', 'checked_out' => 'muted',
        'cancelled' => 'bad', 'expired' => 'muted',
        'unpaid' => 'warn', 'partially_paid' => 'warn', 'paid' => 'ok', 'refunded' => 'muted',
        'available' => 'ok', 'occupied' => 'bad', 'reserved' => 'warn', 'maintenance' => 'muted', 'out_of_service' => 'dark',
        'clean' => 'ok', 'dirty' => 'bad', 'in_progress' => 'warn', 'inspected' => 'info',
        'completed' => 'ok', 'failed' => 'bad',
        'low' => 'muted', 'normal' => 'muted', 'high' => 'warn', 'urgent' => 'bad',
    ];
    return 'ag-badge ag-badge--' . ($map[$status] ?? 'muted');
}

// ---------------------------------------------------------------------------
// References
// ---------------------------------------------------------------------------

/** Random string from the Crockford base32 alphabet (no I, L, O, U). */
function random_code(int $length): string
{
    $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    $bytes = random_bytes($length);
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[ord($bytes[$i]) % 32];
    }
    return $out;
}

/** AUR-YYMMDD-XXXXXX */
function generate_booking_reference(): string
{
    return 'AUR-' . date('ymd') . '-' . random_code(6);
}

function generate_payment_reference(string $prefix = 'PAY'): string
{
    return $prefix . '-' . date('ymdHis') . '-' . random_code(5);
}

// ---------------------------------------------------------------------------
// Icons (inline Lucide SVG)
// ---------------------------------------------------------------------------

function icon(string $name, string $class = 'w-5 h-5', string $label = ''): string
{
    static $icons = null;
    if ($icons === null) {
        $icons = require APP_ROOT . '/includes/partials/icons.php';
    }
    $paths = $icons[$name] ?? $icons['sparkles'];
    $aria = $label !== '' ? 'role="img" aria-label="' . e($label) . '"' : 'aria-hidden="true"';
    return '<svg xmlns="http://www.w3.org/2000/svg" class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" ' . $aria . '>' . $paths . '</svg>';
}
