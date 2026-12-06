<?php
declare(strict_types=1);

/** Append-only audit trail (activity_logs). */
final class ActivityLog
{
    public static function record(
        string $action,
        string $entityType,
        ?int $entityId,
        string $description,
        array $details = [],
        ?int $userId = null
    ): void {
        if ($userId === null) {
            $u = PHP_SAPI === 'cli' ? null : Auth::user();
            $userId = $u ? (int) $u['id'] : null;
        }
        Database::run(
            'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, description, details, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $userId,
                mb_substr($action, 0, 60),
                mb_substr($entityType, 0, 40),
                $entityId,
                mb_substr($description, 0, 255),
                $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
                PHP_SAPI === 'cli' ? '127.0.0.1' : client_ip(),
            ]
        );
    }

    public static function recent(int $limit = 12): array
    {
        return Database::fetchAll(
            'SELECT l.*, u.first_name, u.last_name
               FROM activity_logs l
               LEFT JOIN users u ON u.id = l.user_id
              WHERE l.action NOT LIKE \'security.%\'
              ORDER BY l.created_at DESC, l.id DESC
              LIMIT ' . max(1, min(100, $limit))
        );
    }

    public static function forEntity(string $entityType, int $entityId, int $limit = 30): array
    {
        return Database::fetchAll(
            'SELECT l.*, u.first_name, u.last_name
               FROM activity_logs l
               LEFT JOIN users u ON u.id = l.user_id
              WHERE l.entity_type = ? AND l.entity_id = ?
              ORDER BY l.created_at DESC, l.id DESC
              LIMIT ' . max(1, min(200, $limit)),
            [$entityType, $entityId]
        );
    }
}
