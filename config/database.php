<?php
/**
 * Centralised PDO connection manager.
 *
 * - Exceptions on error, associative fetches, native prepared statements, utf8mb4.
 * - Database::transaction() wraps a callable and always rolls back on failure.
 */
declare(strict_types=1);

final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo === null) {
            self::$pdo = self::connect();
        }
        return self::$pdo;
    }

    /** Opens a brand-new connection (used by tests that need two concurrent sessions). */
    public static function connect(): PDO
    {
        $cfg = app_config('db');
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $cfg['host'],
            $cfg['port'],
            $cfg['name'],
            $cfg['charset']
        );

        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);

        // Keep MySQL's NOW()/CURDATE() aligned with PHP's configured timezone.
        $offset = (new DateTimeImmutable('now'))->format('P');
        $pdo->exec("SET time_zone = '" . $offset . "'");
        $pdo->exec("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");

        return $pdo;
    }

    /**
     * Runs $fn inside a transaction. Commits on success, rolls back and rethrows on any Throwable.
     *
     * @template T
     * @param callable(PDO):T $fn
     * @return T
     */
    public static function transaction(callable $fn)
    {
        $pdo = self::connection();
        if ($pdo->inTransaction()) {
            // Nested call: participate in the outer transaction.
            return $fn($pdo);
        }

        $pdo->beginTransaction();
        try {
            $result = $fn($pdo);
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Convenience: run a prepared statement and return it. */
    public static function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::connection()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function fetch(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    /** @return mixed */
    public static function value(string $sql, array $params = [])
    {
        $val = self::run($sql, $params)->fetchColumn();
        return $val === false ? null : $val;
    }

    public static function lastId(): int
    {
        return (int) self::connection()->lastInsertId();
    }

    /** Builds "?,?,?" for an IN() list. */
    public static function placeholders(array $items): string
    {
        return implode(',', array_fill(0, max(1, count($items)), '?'));
    }

    /** Test hook: swap the shared connection. */
    public static function setConnection(?PDO $pdo): void
    {
        self::$pdo = $pdo;
    }
}
