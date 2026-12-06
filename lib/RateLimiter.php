<?php
declare(strict_types=1);

/**
 * Login throttling backed by the login_attempts table.
 * Locks an (email, IP) pair after N failures within the window, and an IP after 4N failures
 * across any emails (slows credential stuffing).
 */
final class RateLimiter
{
    public static function tooManyAttempts(string $email, string $ip): bool
    {
        $max = (int) app_config('security', 'login_max_attempts');
        $window = (int) app_config('security', 'login_window_minutes');

        $pair = (int) Database::value(
            'SELECT COUNT(*) FROM login_attempts
              WHERE email = ? AND ip_address = ? AND successful = 0
                AND attempted_at > (NOW() - INTERVAL ? MINUTE)',
            [mb_strtolower($email), $ip, $window]
        );
        if ($pair >= $max) {
            return true;
        }
        $byIp = (int) Database::value(
            'SELECT COUNT(*) FROM login_attempts
              WHERE ip_address = ? AND successful = 0
                AND attempted_at > (NOW() - INTERVAL ? MINUTE)',
            [$ip, $window]
        );
        return $byIp >= $max * 4;
    }

    public static function hit(string $email, string $ip, bool $successful): void
    {
        Database::run(
            'INSERT INTO login_attempts (email, ip_address, successful) VALUES (?, ?, ?)',
            [mb_strtolower(mb_substr($email, 0, 190)), $ip, $successful ? 1 : 0]
        );
        if ($successful) {
            Database::run(
                'DELETE FROM login_attempts WHERE email = ? AND ip_address = ? AND successful = 0',
                [mb_strtolower($email), $ip]
            );
        }
        // Housekeeping: drop rows older than a day.
        if (random_int(1, 50) === 1) {
            Database::run('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
        }
    }
}
