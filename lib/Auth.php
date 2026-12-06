<?php
declare(strict_types=1);

/**
 * Authentication: login/logout, registration, remember-me tokens, password reset.
 * Authorization helpers live in config/helpers.php (require_role etc.).
 */
final class Auth
{
    private const REMEMBER_COOKIE = 'AURELIA_REMEMBER';

    private static ?array $user = null;
    private static bool $loaded = false;

    // ------------------------------------------------------------------
    // Current user
    // ------------------------------------------------------------------

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        $id = (int) ($_SESSION['user_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        $user = self::findById($id);
        if ($user === null || $user['account_status'] !== 'active') {
            unset($_SESSION['user_id']);
            return null;
        }
        self::$user = $user;
        return $user;
    }

    public static function findById(int $id): ?array
    {
        return Database::fetch(
            'SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.account_status, u.created_at,
                    r.name AS role, s.id AS staff_id, s.department, s.position,
                    COALESCE(s.is_supervisor, 0) AS is_supervisor
               FROM users u
               JOIN roles r ON r.id = u.role_id
               LEFT JOIN staff s ON s.user_id = u.id AND s.is_active = 1
              WHERE u.id = ?',
            [$id]
        );
    }

    /** Admins and housekeeping supervisors may assign tasks and inspect rooms. */
    public static function isSupervisor(?array $user): bool
    {
        if (!$user) {
            return false;
        }
        return $user['role'] === 'admin' || ($user['role'] === 'staff' && (int) $user['is_supervisor'] === 1);
    }

    public static function homeFor(array $user): string
    {
        return in_array($user['role'], ['admin', 'staff'], true) ? 'admin/index.php' : 'my-bookings.php';
    }

    // ------------------------------------------------------------------
    // Login / logout
    // ------------------------------------------------------------------

    /**
     * @throws AppException on invalid credentials or throttling
     */
    public static function attempt(string $email, string $password, bool $remember): array
    {
        $email = mb_strtolower(trim($email));
        $ip = client_ip();

        if ($email === '' || $password === '') {
            throw new AppException('Please enter your email and password.');
        }
        if (RateLimiter::tooManyAttempts($email, $ip)) {
            ActivityLog::record('security.throttled', 'user', null, 'Login throttled for ' . $email);
            throw new AppException('Too many sign-in attempts. Please wait 15 minutes and try again.', 429);
        }

        $row = Database::fetch('SELECT id, password_hash, account_status FROM users WHERE email = ?', [$email]);
        // Verify against a dummy hash when the user doesn't exist to keep timing uniform.
        $hash = $row['password_hash'] ?? '$2y$10$43n6eFM55X0fkmAPzetLTefRDLVLsYAatUx9lGrN39zO3g8kPctn.';
        $valid = password_verify($password, $hash) && $row !== null;

        if (!$valid) {
            RateLimiter::hit($email, $ip, false);
            throw new AppException('The email or password you entered is incorrect.', 401);
        }
        if ($row['account_status'] !== 'active') {
            RateLimiter::hit($email, $ip, false);
            throw new AppException('This account has been suspended. Please contact the hotel.', 403);
        }

        RateLimiter::hit($email, $ip, true);

        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
            Database::run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $row['id']]);
        }

        self::login((int) $row['id'], $remember);
        return self::user();
    }

    public static function login(int $userId, bool $remember = false): void
    {
        // Session fixation protection + fresh CSRF token on privilege change.
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        $_SESSION['_last_activity'] = time();
        self::$loaded = false;
        self::$user = null;

        Database::run('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$userId]);
        ActivityLog::record('auth.login', 'user', $userId, 'Signed in', [], $userId);

        if ($remember) {
            self::issueRememberToken($userId);
        }
    }

    public static function logout(): void
    {
        $user = self::user();
        if ($user) {
            ActivityLog::record('auth.logout', 'user', (int) $user['id'], 'Signed out', [], (int) $user['id']);
        }
        self::forgetRememberToken();

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $p['path'],
                'domain' => $p['domain'],
                'secure' => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
        self::$user = null;
        self::$loaded = true;
    }

    // ------------------------------------------------------------------
    // Remember me (selector/validator; only a SHA-256 of the validator is stored)
    // ------------------------------------------------------------------

    private static function issueRememberToken(int $userId): void
    {
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $days = (int) app_config('session', 'remember_days');
        $expires = (new DateTimeImmutable("+{$days} days"));

        Database::run(
            'INSERT INTO remember_tokens (user_id, selector, validator_hash, expires_at) VALUES (?, ?, ?, ?)',
            [$userId, $selector, hash('sha256', $validator), $expires->format('Y-m-d H:i:s')]
        );
        self::setRememberCookie($selector . ':' . $validator, $expires->getTimestamp());
    }

    private static function setRememberCookie(string $value, int $expires): void
    {
        if (headers_sent()) {
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        setcookie(self::REMEMBER_COOKIE, $value, [
            'expires' => $expires,
            'path' => app_config('app', 'base_url') . '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private static function forgetRememberToken(): void
    {
        $cookie = (string) ($_COOKIE[self::REMEMBER_COOKIE] ?? '');
        if ($cookie !== '' && str_contains($cookie, ':')) {
            [$selector] = explode(':', $cookie, 2);
            Database::run('DELETE FROM remember_tokens WHERE selector = ?', [$selector]);
        }
        self::setRememberCookie('', time() - 3600);
        unset($_COOKIE[self::REMEMBER_COOKIE]);
    }

    public static function restoreFromRememberCookie(): void
    {
        if (!empty($_SESSION['user_id'])) {
            return;
        }
        $cookie = (string) ($_COOKIE[self::REMEMBER_COOKIE] ?? '');
        if (!preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $cookie, $m)) {
            return;
        }
        $row = Database::fetch('SELECT * FROM remember_tokens WHERE selector = ? AND expires_at > NOW()', [$m[1]]);
        if (!$row || !hash_equals($row['validator_hash'], hash('sha256', $m[2]))) {
            self::forgetRememberToken();
            return;
        }
        // Rotate the token on every use.
        Database::run('DELETE FROM remember_tokens WHERE id = ?', [$row['id']]);
        $status = Database::value('SELECT account_status FROM users WHERE id = ?', [$row['user_id']]);
        if ($status !== 'active') {
            self::setRememberCookie('', time() - 3600);
            return;
        }
        self::login((int) $row['user_id'], true);
    }

    // ------------------------------------------------------------------
    // Registration
    // ------------------------------------------------------------------

    /**
     * Validates and creates a guest account.
     *
     * @throws AppException with field errors
     */
    public static function register(array $in): int
    {
        $data = self::validateProfile($in, true);

        $exists = Database::value('SELECT id FROM users WHERE email = ?', [$data['email']]);
        if ($exists) {
            throw new AppException('Please correct the highlighted fields.', 422, ['email' => 'An account with this email already exists.']);
        }

        $roleId = (int) Database::value("SELECT id FROM roles WHERE name = 'guest'");
        try {
            Database::run(
                'INSERT INTO users (role_id, first_name, last_name, email, phone, password_hash) VALUES (?, ?, ?, ?, ?, ?)',
                [$roleId, $data['first_name'], $data['last_name'], $data['email'], $data['phone'], password_hash($data['password'], PASSWORD_DEFAULT)]
            );
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new AppException('Please correct the highlighted fields.', 422, ['email' => 'An account with this email already exists.']);
            }
            throw $e;
        }
        $id = Database::lastId();
        ActivityLog::record('auth.register', 'user', $id, 'New guest account registered', [], $id);
        return $id;
    }

    /**
     * Shared profile validation (registration and staff creation).
     *
     * @throws AppException
     */
    public static function validateProfile(array $in, bool $requireTerms): array
    {
        $errors = [];
        $data = [
            'first_name' => input_str($in, 'first_name', 80),
            'last_name'  => input_str($in, 'last_name', 80),
            'email'      => mb_strtolower(input_str($in, 'email', 190)),
            'phone'      => input_str($in, 'phone', 30),
            'password'   => is_string($in['password'] ?? null) ? $in['password'] : '',
        ];
        $confirm = is_string($in['password_confirm'] ?? null) ? $in['password_confirm'] : '';

        if ($data['first_name'] === '' || !preg_match("/^[\p{L}][\p{L} '\-.]{0,79}$/u", $data['first_name'])) {
            $errors['first_name'] = 'Please enter your first name (letters only).';
        }
        if ($data['last_name'] === '' || !preg_match("/^[\p{L}][\p{L} '\-.]{0,79}$/u", $data['last_name'])) {
            $errors['last_name'] = 'Please enter your last name (letters only).';
        }
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        }
        if ($data['phone'] === '' || !preg_match('/^\+?[0-9 ()\-]{7,20}$/', $data['phone'])) {
            $errors['phone'] = 'Please enter a valid phone number, e.g. +880 1711 000000.';
        }
        $pwError = self::passwordError($data['password']);
        if ($pwError) {
            $errors['password'] = $pwError;
        } elseif (!hash_equals($data['password'], $confirm)) {
            $errors['password_confirm'] = 'Passwords do not match.';
        }
        if ($requireTerms && empty($in['terms'])) {
            $errors['terms'] = 'Please accept the terms and privacy policy.';
        }

        if ($errors) {
            throw new AppException('Please correct the highlighted fields.', 422, $errors);
        }
        return $data;
    }

    public static function passwordError(string $password): ?string
    {
        $min = (int) app_config('security', 'password_min_length');
        if (mb_strlen($password) < $min) {
            return "Use at least {$min} characters.";
        }
        if (strlen($password) > 72) {
            return 'Passwords can be at most 72 characters.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            return 'Include at least one letter and one number.';
        }
        return null;
    }

    // ------------------------------------------------------------------
    // Password reset
    // ------------------------------------------------------------------

    /** Always behaves the same whether or not the email exists (no account enumeration). */
    public static function requestPasswordReset(string $email): void
    {
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new AppException('Please enter a valid email address.', 422, ['email' => 'Please enter a valid email address.']);
        }
        $ip = client_ip();
        if (RateLimiter::tooManyAttempts('reset:' . $email, $ip)) {
            throw new AppException('Too many requests. Please wait 15 minutes and try again.', 429);
        }
        RateLimiter::hit('reset:' . $email, $ip, false);

        $user = Database::fetch("SELECT id, first_name FROM users WHERE email = ? AND account_status = 'active'", [$email]);
        if (!$user) {
            return;
        }
        $token = bin2hex(random_bytes(32));
        $minutes = (int) app_config('security', 'reset_token_minutes');
        Database::run('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [$user['id']]);
        Database::run(
            'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL ? MINUTE)',
            [$user['id'], hash('sha256', $token), $minutes]
        );

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $link = $scheme . '://' . $host . url('reset-password.php', ['token' => $token]);
        Mailer::send(
            $email,
            'Reset your Aurelia Grand password',
            "Dear {$user['first_name']},\n\nUse the link below to choose a new password. It expires in {$minutes} minutes.\n\n{$link}\n\nIf you did not request this, you can ignore this message.\n\n— Aurelia Grand"
        );
        ActivityLog::record('auth.reset_requested', 'user', (int) $user['id'], 'Password reset requested', [], (int) $user['id']);
    }

    public static function findResetToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        return Database::fetch(
            'SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()',
            [hash('sha256', $token)]
        );
    }

    /** @throws AppException */
    public static function resetPassword(string $token, string $password, string $confirm): void
    {
        $row = self::findResetToken($token);
        if (!$row) {
            throw new AppException('This reset link is invalid or has expired. Please request a new one.', 410);
        }
        $err = self::passwordError($password);
        if ($err) {
            throw new AppException($err, 422, ['password' => $err]);
        }
        if (!hash_equals($password, $confirm)) {
            throw new AppException('Passwords do not match.', 422, ['password_confirm' => 'Passwords do not match.']);
        }
        Database::transaction(static function (PDO $pdo) use ($row, $password) {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $row['user_id']]);
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?')->execute([$row['id']]);
            $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$row['user_id']]);
        });
        ActivityLog::record('auth.reset_completed', 'user', (int) $row['user_id'], 'Password reset completed', [], (int) $row['user_id']);
    }
}
