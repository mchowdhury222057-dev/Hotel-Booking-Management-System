<?php
declare(strict_types=1);

/** Staff accounts and employment profiles (admin only). */
final class StaffService
{
    public const DEPARTMENTS = ['front_office', 'housekeeping', 'maintenance', 'concierge', 'management'];

    public static function all(): array
    {
        return Database::fetchAll(
            "SELECT s.*, u.first_name, u.last_name, u.email, u.phone, u.account_status, u.last_login_at, r.name AS role,
                    (SELECT COUNT(*) FROM housekeeping_tasks t WHERE t.assigned_staff_id = s.id AND t.status IN ('pending','in_progress')) AS open_tasks
               FROM staff s JOIN users u ON u.id = s.user_id JOIN roles r ON r.id = u.role_id
              ORDER BY s.is_active DESC, FIELD(s.department,'management','front_office','housekeeping','maintenance','concierge'), u.first_name"
        );
    }

    /** @throws AppException */
    public static function create(array $in, array $actor): int
    {
        $profile = Auth::validateProfile($in, false);
        $dept = (string) ($in['department'] ?? '');
        $position = input_str($in, 'position', 80);
        if (!in_array($dept, self::DEPARTMENTS, true)) {
            throw new AppException('Please choose a department.', 422, ['department' => 'Please choose a department.']);
        }
        if ($position === '') {
            throw new AppException('Please enter a position title.', 422, ['position' => 'Please enter a position title.']);
        }
        if (Database::value('SELECT id FROM users WHERE email = ?', [$profile['email']])) {
            throw new AppException('An account with this email already exists.', 422, ['email' => 'An account with this email already exists.']);
        }
        $supervisor = empty($in['is_supervisor']) ? 0 : 1;

        return Database::transaction(static function (PDO $pdo) use ($profile, $dept, $position, $supervisor, $actor) {
            $roleId = (int) $pdo->query("SELECT id FROM roles WHERE name = 'staff'")->fetchColumn();
            $pdo->prepare('INSERT INTO users (role_id, first_name, last_name, email, phone, password_hash) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$roleId, $profile['first_name'], $profile['last_name'], $profile['email'], $profile['phone'], password_hash($profile['password'], PASSWORD_DEFAULT)]);
            $userId = (int) $pdo->lastInsertId();
            $prefix = ['front_office' => 'FO', 'housekeeping' => 'HK', 'maintenance' => 'MT', 'concierge' => 'CO', 'management' => 'MG'][$dept];
            $code = 'AG-' . $prefix . '-' . str_pad((string) $userId, 3, '0', STR_PAD_LEFT);
            $pdo->prepare('INSERT INTO staff (user_id, employee_code, department, position, is_supervisor, hire_date) VALUES (?, ?, ?, ?, ?, CURDATE())')
                ->execute([$userId, $code, $dept, $position, $supervisor]);
            $staffId = (int) $pdo->lastInsertId();
            ActivityLog::record('staff.create', 'staff', $staffId, "Added staff member {$profile['first_name']} {$profile['last_name']} ({$code})", [], (int) $actor['id']);
            return $staffId;
        });
    }

    /** @throws AppException */
    public static function update(int $staffId, array $in, array $actor): void
    {
        $s = Database::fetch('SELECT s.*, u.first_name, u.last_name FROM staff s JOIN users u ON u.id = s.user_id WHERE s.id = ?', [$staffId]);
        if (!$s) {
            throw new AppException('Staff member not found.', 404);
        }
        $dept = (string) ($in['department'] ?? $s['department']);
        $position = input_str($in, 'position', 80);
        if (!in_array($dept, self::DEPARTMENTS, true) || $position === '') {
            throw new AppException('Please choose a department and enter a position.');
        }
        $active = empty($in['is_active']) ? 0 : 1;
        if (!$active && (int) $s['user_id'] === (int) $actor['id']) {
            throw new AppException('You cannot deactivate your own account.', 409);
        }
        Database::transaction(static function (PDO $pdo) use ($staffId, $s, $dept, $position, $in, $active, $actor) {
            $pdo->prepare('UPDATE staff SET department = ?, position = ?, is_supervisor = ?, is_active = ? WHERE id = ?')
                ->execute([$dept, $position, empty($in['is_supervisor']) ? 0 : 1, $active, $staffId]);
            $pdo->prepare('UPDATE users SET account_status = ? WHERE id = ?')->execute([$active ? 'active' : 'suspended', $s['user_id']]);
            if (!$active) {
                $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$s['user_id']]);
                $pdo->prepare("UPDATE housekeeping_tasks SET assigned_staff_id = NULL WHERE assigned_staff_id = ? AND status IN ('pending','in_progress')")->execute([$staffId]);
            }
            ActivityLog::record('staff.update', 'staff', $staffId, "Updated {$s['first_name']} {$s['last_name']}" . ($active ? '' : ' (deactivated)'), [], (int) $actor['id']);
        });
    }
}
