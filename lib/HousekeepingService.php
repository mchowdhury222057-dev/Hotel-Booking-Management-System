<?php
declare(strict_types=1);

/**
 * Housekeeping turnover board and task workflow.
 *
 * Task flow: pending → in_progress → completed → inspected  (or cancelled)
 *   start     — assignee, or any staff claiming an unassigned task, or a supervisor; room → in_progress (cleaning tasks)
 *   complete  — assignee or supervisor; room → clean (cleaning tasks)
 *   inspect   — supervisor/admin only; room → inspected
 * Every change is written to activity_logs (entity 'housekeeping_task'), which is the task history.
 */
final class HousekeepingService
{
    public const TYPES = ['checkout_clean', 'stayover_clean', 'deep_clean', 'inspection', 'maintenance', 'turndown'];
    public const CLEANING = ['checkout_clean', 'stayover_clean', 'deep_clean', 'turndown'];
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    public static function board(): array
    {
        $rooms = RoomService::matrix();
        $columns = ['dirty' => [], 'in_progress' => [], 'clean' => [], 'inspected' => [], 'maintenance' => []];
        foreach ($rooms as $r) {
            if (in_array($r['operational_status'], ['maintenance', 'out_of_service'], true)) {
                $columns['maintenance'][] = $r;
            } else {
                $columns[$r['housekeeping_status']][] = $r;
            }
        }

        $departures = Database::fetchAll(
            "SELECT b.id, b.booking_reference, b.booking_status, b.check_out, u.first_name, u.last_name,
                    r.id AS room_id, r.room_number, r.housekeeping_status, r.operational_status
               FROM bookings b
               JOIN users u ON u.id = b.user_id
               JOIN booking_rooms br ON br.booking_id = b.id
               JOIN rooms r ON r.id = br.room_id
              WHERE b.check_out = CURDATE() AND b.booking_status IN ('checked_in','checked_out')
              ORDER BY b.booking_status DESC, r.room_number"
        );
        $arrivals = Database::fetchAll(
            "SELECT b.id, b.booking_reference, b.booking_status, b.check_in, u.first_name, u.last_name,
                    r.id AS room_id, r.room_number, r.housekeeping_status, r.operational_status
               FROM bookings b
               JOIN users u ON u.id = b.user_id
               JOIN booking_rooms br ON br.booking_id = b.id
               JOIN rooms r ON r.id = br.room_id
              WHERE b.check_in = CURDATE() AND " . Availability::BLOCKING_SQL . "
              ORDER BY r.room_number"
        );

        return [
            'columns' => $columns,
            'departures' => $departures,
            'arrivals' => $arrivals,
            'tasks' => self::openTasks(),
        ];
    }

    public static function openTasks(?int $staffId = null): array
    {
        $sql = "SELECT t.*, r.room_number, r.housekeeping_status, r.operational_status,
                       su.first_name AS staff_first_name, su.last_name AS staff_last_name
                  FROM housekeeping_tasks t
                  JOIN rooms r ON r.id = t.room_id
                  LEFT JOIN staff s ON s.id = t.assigned_staff_id
                  LEFT JOIN users su ON su.id = s.user_id
                 WHERE t.status IN ('pending','in_progress','completed')";
        $params = [];
        if ($staffId !== null) {
            $sql .= ' AND t.assigned_staff_id = ?';
            $params[] = $staffId;
        }
        $sql .= " ORDER BY FIELD(t.priority,'urgent','high','normal','low'), t.due_date, t.id";
        return Database::fetchAll($sql, $params);
    }

    public static function find(int $id): ?array
    {
        $t = Database::fetch(
            'SELECT t.*, r.room_number, su.first_name AS staff_first_name, su.last_name AS staff_last_name
               FROM housekeeping_tasks t JOIN rooms r ON r.id = t.room_id
               LEFT JOIN staff s ON s.id = t.assigned_staff_id LEFT JOIN users su ON su.id = s.user_id
              WHERE t.id = ?',
            [$id]
        );
        if ($t) {
            $t['history'] = ActivityLog::forEntity('housekeeping_task', $id, 50);
        }
        return $t;
    }

    public static function history(int $limit = 25): array
    {
        return Database::fetchAll(
            "SELECT l.*, u.first_name, u.last_name FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id
              WHERE l.entity_type = 'housekeeping_task' OR l.action IN ('room.housekeeping','booking.check_out')
              ORDER BY l.created_at DESC, l.id DESC LIMIT " . max(1, min(100, $limit))
        );
    }

    public static function staffOptions(): array
    {
        return Database::fetchAll(
            "SELECT s.id, s.department, s.position, u.first_name, u.last_name
               FROM staff s JOIN users u ON u.id = s.user_id
              WHERE s.is_active = 1 AND u.account_status = 'active'
              ORDER BY FIELD(s.department,'housekeeping','maintenance','front_office','concierge','management'), u.first_name"
        );
    }

    // ------------------------------------------------------------------
    // Workflow
    // ------------------------------------------------------------------

    /** @throws AppException */
    public static function create(array $in, array $actor): int
    {
        self::requireSupervisor($actor);
        $roomId = input_int($in, 'room_id', 0);
        $type = (string) ($in['task_type'] ?? '');
        $priority = (string) ($in['priority'] ?? 'normal');
        $staffId = input_int($in, 'assigned_staff_id', 0);
        $due = input_date($in, 'due_date') ?? today();
        $notes = input_str($in, 'notes', 1000);

        $room = Database::fetch('SELECT id, room_number FROM rooms WHERE id = ?', [$roomId]);
        if (!$room) {
            throw new AppException('Please choose a room.', 422, ['room_id' => 'Please choose a room.']);
        }
        if (!in_array($type, self::TYPES, true)) {
            throw new AppException('Please choose a task type.', 422, ['task_type' => 'Please choose a task type.']);
        }
        if (!in_array($priority, self::PRIORITIES, true)) {
            $priority = 'normal';
        }
        if ($due < today()) {
            throw new AppException('The due date cannot be in the past.', 422, ['due_date' => 'The due date cannot be in the past.']);
        }
        if ($staffId > 0 && !Database::value('SELECT id FROM staff WHERE id = ? AND is_active = 1', [$staffId])) {
            throw new AppException('Please choose an active staff member.');
        }
        Database::run(
            'INSERT INTO housekeeping_tasks (room_id, assigned_staff_id, task_type, priority, status, notes, due_date, created_by)
             VALUES (?, ?, ?, ?, \'pending\', ?, ?, ?)',
            [$roomId, $staffId > 0 ? $staffId : null, $type, $priority, $notes !== '' ? $notes : null, $due, $actor['id']]
        );
        $id = Database::lastId();
        ActivityLog::record('housekeeping.create', 'housekeeping_task', $id, label($type) . " task created for room {$room['room_number']}", ['priority' => $priority], (int) $actor['id']);
        return $id;
    }

    /** @throws AppException */
    public static function assign(int $taskId, ?int $staffId, array $actor): void
    {
        self::requireSupervisor($actor);
        if ($staffId !== null && !Database::value('SELECT id FROM staff WHERE id = ? AND is_active = 1', [$staffId])) {
            throw new AppException('Please choose an active staff member.');
        }
        self::mutate($taskId, $actor, static function (PDO $pdo, array $t) use ($staffId) {
            if (!in_array($t['status'], ['pending', 'in_progress'], true)) {
                throw new AppException('Only open tasks can be reassigned.', 409);
            }
            $pdo->prepare('UPDATE housekeeping_tasks SET assigned_staff_id = ? WHERE id = ?')->execute([$staffId, $t['id']]);
            $name = $staffId ? (string) Database::value('SELECT CONCAT(u.first_name, \' \', u.last_name) FROM staff s JOIN users u ON u.id = s.user_id WHERE s.id = ?', [$staffId]) : 'unassigned';
            return "Room {$t['room_number']} task assigned to {$name}";
        }, 'housekeeping.assign');
    }

    /** @throws AppException */
    public static function start(int $taskId, array $actor): void
    {
        self::mutate($taskId, $actor, static function (PDO $pdo, array $t) use ($actor) {
            if ($t['status'] !== 'pending') {
                throw new AppException('Only pending tasks can be started.', 409);
            }
            $staffId = isset($actor['staff_id']) ? (int) $actor['staff_id'] : 0;
            if (!Auth::isSupervisor($actor)) {
                if ($t['assigned_staff_id'] !== null && (int) $t['assigned_staff_id'] !== $staffId) {
                    throw new AppException('This task is assigned to a colleague.', 403);
                }
            }
            $assignee = $t['assigned_staff_id'] ?? ($staffId > 0 ? $staffId : null);
            $pdo->prepare("UPDATE housekeeping_tasks SET status = 'in_progress', started_at = NOW(), assigned_staff_id = ? WHERE id = ?")->execute([$assignee, $t['id']]);
            if (in_array($t['task_type'], self::CLEANING, true)) {
                $pdo->prepare("UPDATE rooms SET housekeeping_status = 'in_progress' WHERE id = ?")->execute([$t['room_id']]);
            }
            return "Started " . label($t['task_type']) . " in room {$t['room_number']}";
        }, 'housekeeping.start');
    }

    /** @throws AppException */
    public static function complete(int $taskId, array $actor, string $note = ''): void
    {
        self::mutate($taskId, $actor, static function (PDO $pdo, array $t) use ($actor, $note) {
            if (!in_array($t['status'], ['pending', 'in_progress'], true)) {
                throw new AppException('This task is already finished.', 409);
            }
            self::assertAssigneeOrSupervisor($t, $actor);
            if ($t['task_type'] === 'inspection') {
                self::requireSupervisor($actor);
                $pdo->prepare("UPDATE housekeeping_tasks SET status = 'inspected', completed_at = NOW(), inspected_at = NOW(), inspected_by = ? WHERE id = ?")->execute([$actor['id'], $t['id']]);
                $pdo->prepare("UPDATE rooms SET housekeeping_status = 'inspected' WHERE id = ? AND housekeeping_status IN ('clean','inspected')")->execute([$t['room_id']]);
            } else {
                $pdo->prepare("UPDATE housekeeping_tasks SET status = 'completed', completed_at = NOW(), started_at = COALESCE(started_at, NOW()) WHERE id = ?")->execute([$t['id']]);
                if (in_array($t['task_type'], self::CLEANING, true)) {
                    $pdo->prepare("UPDATE rooms SET housekeeping_status = 'clean' WHERE id = ?")->execute([$t['room_id']]);
                }
            }
            if ($note !== '') {
                self::appendNote($pdo, $t, $actor, $note);
            }
            return 'Completed ' . label($t['task_type']) . " in room {$t['room_number']}";
        }, 'housekeeping.complete');
    }

    /** @throws AppException */
    public static function inspect(int $taskId, array $actor): void
    {
        self::requireSupervisor($actor);
        self::mutate($taskId, $actor, static function (PDO $pdo, array $t) use ($actor) {
            if ($t['status'] !== 'completed') {
                throw new AppException('Only completed tasks can be inspected.', 409);
            }
            $pdo->prepare("UPDATE housekeeping_tasks SET status = 'inspected', inspected_at = NOW(), inspected_by = ? WHERE id = ?")->execute([$actor['id'], $t['id']]);
            if (in_array($t['task_type'], self::CLEANING, true)) {
                $pdo->prepare("UPDATE rooms SET housekeeping_status = 'inspected' WHERE id = ? AND housekeeping_status = 'clean'")->execute([$t['room_id']]);
            }
            return "Inspected room {$t['room_number']}";
        }, 'housekeeping.inspect');
    }

    /** @throws AppException */
    public static function cancel(int $taskId, array $actor): void
    {
        self::requireSupervisor($actor);
        self::mutate($taskId, $actor, static function (PDO $pdo, array $t) {
            if (!in_array($t['status'], ['pending', 'in_progress'], true)) {
                throw new AppException('Only open tasks can be cancelled.', 409);
            }
            $pdo->prepare("UPDATE housekeeping_tasks SET status = 'cancelled' WHERE id = ?")->execute([$t['id']]);
            return 'Cancelled ' . label($t['task_type']) . " for room {$t['room_number']}";
        }, 'housekeeping.cancel');
    }

    /** @throws AppException */
    public static function addNote(int $taskId, array $actor, string $note): void
    {
        $note = trim($note);
        if ($note === '' || mb_strlen($note) > 500) {
            throw new AppException('Notes must be between 1 and 500 characters.');
        }
        self::mutate($taskId, $actor, static function (PDO $pdo, array $t) use ($actor, $note) {
            self::assertAssigneeOrSupervisor($t, $actor);
            self::appendNote($pdo, $t, $actor, $note);
            return "Note on room {$t['room_number']}: " . mb_substr($note, 0, 120);
        }, 'housekeeping.note');
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    private static function mutate(int $taskId, array $actor, callable $fn, string $action): void
    {
        Database::transaction(static function (PDO $pdo) use ($taskId, $actor, $fn, $action) {
            $stmt = $pdo->prepare('SELECT t.*, r.room_number FROM housekeeping_tasks t JOIN rooms r ON r.id = t.room_id WHERE t.id = ? FOR UPDATE');
            $stmt->execute([$taskId]);
            $t = $stmt->fetch();
            if (!$t) {
                throw new AppException('Task not found.', 404);
            }
            $description = $fn($pdo, $t);
            ActivityLog::record($action, 'housekeeping_task', $taskId, $description, [], (int) $actor['id']);
        });
    }

    private static function appendNote(PDO $pdo, array $t, array $actor, string $note): void
    {
        $line = '[' . date('j M H:i') . ' · ' . $actor['first_name'] . '] ' . mb_substr($note, 0, 500);
        $pdo->prepare("UPDATE housekeeping_tasks SET notes = TRIM(CONCAT(COALESCE(notes, ''), '\n', ?)) WHERE id = ?")->execute([$line, $t['id']]);
    }

    private static function assertAssigneeOrSupervisor(array $t, array $actor): void
    {
        if (Auth::isSupervisor($actor)) {
            return;
        }
        $staffId = isset($actor['staff_id']) ? (int) $actor['staff_id'] : 0;
        if ($t['assigned_staff_id'] === null || (int) $t['assigned_staff_id'] !== $staffId) {
            throw new AppException('Only the assigned colleague or a supervisor can update this task.', 403);
        }
    }

    private static function requireSupervisor(array $actor): void
    {
        if (!Auth::isSupervisor($actor)) {
            throw new AppException('Only a housekeeping supervisor or administrator can do this.', 403);
        }
    }
}
