<?php
require dirname(__DIR__) . '/config/bootstrap.php';

$adminUser = require_role(['admin', 'staff']);
$isSupervisor = Auth::isSupervisor($adminUser);
$myStaffId = (int) ($adminUser['staff_id'] ?? 0);
Availability::expireStaleHolds();

$board = HousekeepingService::board();
$staffOptions = $isSupervisor ? HousekeepingService::staffOptions() : [];
$history = HousekeepingService::history(20);
$allRooms = Database::fetchAll('SELECT id, room_number FROM rooms ORDER BY room_number');

$filter = ($_GET['tasks'] ?? '') === 'mine' ? 'mine' : 'all';
$tasks = $board['tasks'];
if ($filter === 'mine') {
    $tasks = array_values(array_filter($tasks, static fn ($t) => (int) $t['assigned_staff_id'] === $myStaffId));
}

$columns = [
    'dirty'       => ['Dirty', 'Waiting for service'],
    'in_progress' => ['In progress', 'Being cleaned'],
    'clean'       => ['Clean', 'Awaiting inspection'],
    'inspected'   => ['Inspected', 'Ready to sell'],
    'maintenance' => ['Off line', 'Maintenance or out of service'],
];

$adminActive = 'housekeeping';
$pageTitle = 'Housekeeping';
$pageActions = $isSupervisor ? '<button type="button" class="ag-btn ag-btn--primary ag-btn--sm" data-ag-open="#new-task">' . icon('plus', 'h-4 w-4') . 'New task</button>' : '';
require dirname(__DIR__) . '/includes/admin_header.php';

$canTouch = static function (array $t) use ($isSupervisor, $myStaffId): bool {
    return $isSupervisor || ((int) $t['assigned_staff_id'] === $myStaffId && $myStaffId > 0);
};
$actionForm = static function (string $action, int $id, string $text, string $class = 'ag-btn ag-btn--ghost ag-btn--sm', string $extra = ''): string {
    return '<form method="post" action="' . e(url('actions/admin_action.php')) . '" data-ag-ajax-form data-ag-reload>'
        . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="id" value="' . $id . '">'
        . $extra
        . '<button type="submit" class="' . e($class) . '">' . e($text) . '</button></form>';
};
?>

<!-- ============ Turnover summary ============ -->
<section class="mb-8 grid gap-px overflow-hidden border border-line bg-line sm:grid-cols-5" aria-label="Rooms by housekeeping status">
    <?php foreach ($columns as $key => [$title, $sub]): ?>
        <a href="#col-<?= $key ?>" class="block bg-white px-5 py-4 transition hover:bg-[#FBF9F4]">
            <span class="flex items-center gap-2 text-[13px] text-stone"><span class="ag-dot ag-dot--<?= $key === 'maintenance' ? 'maintenance' : $key ?>"></span><?= e($title) ?></span>
            <span class="ag-kpi-value mt-1 block !text-[38px]"><?= count($board['columns'][$key]) ?></span>
        </a>
    <?php endforeach; ?>
</section>

<div class="grid gap-6 xl:grid-cols-[1fr_380px]">
    <!-- ============ Tasks ============ -->
    <section class="ag-panel" aria-labelledby="tasks-title">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-6 py-4">
            <h2 id="tasks-title" class="font-display text-[26px]">Open tasks</h2>
            <?php if ($myStaffId): ?>
            <div class="flex gap-1 text-[13px]">
                <a class="rounded-sm px-3 py-1.5 <?= $filter === 'all' ? 'bg-spruce text-ivory' : 'text-stone hover:text-charcoal' ?>" href="<?= e(url('admin/housekeeping.php')) ?>">Everyone</a>
                <a class="rounded-sm px-3 py-1.5 <?= $filter === 'mine' ? 'bg-spruce text-ivory' : 'text-stone hover:text-charcoal' ?>" href="<?= e(url('admin/housekeeping.php', ['tasks' => 'mine'])) ?>">Assigned to me</a>
            </div>
            <?php endif; ?>
        </div>
        <?php if (!$tasks): ?>
            <div class="px-6 py-14 text-center">
                <p class="font-display text-[26px]">All caught up</p>
                <p class="mt-1 text-[14px] text-stone"><?= $filter === 'mine' ? 'Nothing is assigned to you right now.' : 'There are no open housekeeping tasks.' ?></p>
            </div>
        <?php else: ?>
        <ul class="divide-y divide-line">
            <?php foreach ($tasks as $t): $mine = $canTouch($t); ?>
            <li class="px-6 py-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="flex flex-wrap items-center gap-2">
                            <span class="font-display text-[26px] leading-none">Room <?= e($t['room_number']) ?></span>
                            <span class="<?= e(status_badge($t['priority'])) ?>"><?= e(label($t['priority'])) ?></span>
                            <span class="<?= e(status_badge($t['status'])) ?>"><?= e(label($t['status'])) ?></span>
                        </p>
                        <p class="mt-1.5 text-[13px] text-stone">
                            <?= e(label($t['task_type'])) ?> · due <?= e($t['due_date'] === today() ? 'today' : format_date($t['due_date'], 'j M')) ?>
                            · <?= $t['staff_first_name'] ? e($t['staff_first_name'] . ' ' . $t['staff_last_name']) : '<span class="text-[#8C4A3C]">Unassigned</span>' ?>
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <?php if ($t['status'] === 'pending' && ($isSupervisor || $t['assigned_staff_id'] === null || (int) $t['assigned_staff_id'] === $myStaffId)): ?>
                            <?= $actionForm('task-start', (int) $t['id'], $t['assigned_staff_id'] === null && !$isSupervisor ? 'Claim and start' : 'Start', 'ag-btn ag-btn--primary ag-btn--sm') ?>
                        <?php endif; ?>
                        <?php if (in_array($t['status'], ['pending', 'in_progress'], true) && $mine): ?>
                            <?= $actionForm('task-complete', (int) $t['id'], $t['task_type'] === 'inspection' ? 'Mark inspected' : 'Complete', $t['status'] === 'in_progress' ? 'ag-btn ag-btn--primary ag-btn--sm' : 'ag-btn ag-btn--ghost ag-btn--sm') ?>
                        <?php endif; ?>
                        <?php if ($t['status'] === 'completed' && $isSupervisor): ?>
                            <?= $actionForm('task-inspect', (int) $t['id'], 'Inspect & release', 'ag-btn ag-btn--brass ag-btn--sm') ?>
                        <?php elseif ($t['status'] === 'completed'): ?>
                            <span class="text-[13px] text-stone">Waiting for a supervisor</span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($t['notes']): ?>
                    <p class="mt-3 whitespace-pre-line border-l-2 border-line pl-3 text-[13px] text-charcoal/75"><?= e($t['notes']) ?></p>
                <?php endif; ?>

                <?php if ($mine || $isSupervisor): ?>
                <details class="mt-3 text-[13px]">
                    <summary class="cursor-pointer text-stone hover:text-charcoal">More</summary>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="flex gap-2" data-ag-ajax-form data-ag-reload>
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="task-note"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                            <label class="sr-only" for="note-<?= (int) $t['id'] ?>">Add a note</label>
                            <input class="ag-input !min-h-[38px] text-sm" id="note-<?= (int) $t['id'] ?>" name="note" maxlength="500" required placeholder="Add a note (e.g. minibar restocked)">
                            <button class="ag-btn ag-btn--ghost ag-btn--sm shrink-0" type="submit">Add</button>
                        </form>
                        <?php if ($isSupervisor && in_array($t['status'], ['pending', 'in_progress'], true)): ?>
                        <div class="flex flex-wrap gap-2">
                            <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="flex flex-1 gap-2" data-ag-ajax-form data-ag-reload>
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="task-assign"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                                <label class="sr-only" for="assign-<?= (int) $t['id'] ?>">Assign to</label>
                                <select class="ag-select !min-h-[38px] text-sm" id="assign-<?= (int) $t['id'] ?>" name="staff_id">
                                    <option value="0">Unassigned</option>
                                    <?php foreach ($staffOptions as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $t['assigned_staff_id'] === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['first_name'] . ' ' . $s['last_name']) ?> (<?= e(label($s['department'])) ?>)</option><?php endforeach; ?>
                                </select>
                                <button class="ag-btn ag-btn--ghost ag-btn--sm shrink-0" type="submit">Assign</button>
                            </form>
                            <?= $actionForm('task-cancel', (int) $t['id'], 'Cancel task', 'ag-btn ag-btn--ghost ag-btn--sm !text-[#8C4A3C]') ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </details>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>

    <!-- ============ Today's movements ============ -->
    <aside class="space-y-6">
        <section class="ag-panel">
            <h2 class="border-b border-line px-5 py-4 font-display text-[22px]">Departing today</h2>
            <?php if (!$board['departures']): ?>
                <p class="px-5 py-6 text-[14px] text-stone">No departures today.</p>
            <?php else: ?>
            <ul class="divide-y divide-line text-[14px]">
                <?php foreach ($board['departures'] as $d): ?>
                    <li class="flex items-center justify-between gap-3 px-5 py-3">
                        <span><span class="font-medium">Room <?= e($d['room_number']) ?></span> <span class="text-stone">· <?= e($d['last_name']) ?></span></span>
                        <span class="<?= e(status_badge($d['booking_status'] === 'checked_out' ? $d['housekeeping_status'] : 'checked_in')) ?>"><?= $d['booking_status'] === 'checked_out' ? e(label($d['housekeeping_status'])) : 'Still in room' ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </section>
        <section class="ag-panel">
            <h2 class="border-b border-line px-5 py-4 font-display text-[22px]">Arriving today</h2>
            <?php if (!$board['arrivals']): ?>
                <p class="px-5 py-6 text-[14px] text-stone">No arrivals today.</p>
            <?php else: ?>
            <ul class="divide-y divide-line text-[14px]">
                <?php foreach ($board['arrivals'] as $a): $ready = in_array($a['housekeeping_status'], ['clean', 'inspected'], true) && !in_array($a['operational_status'], ['maintenance', 'out_of_service', 'occupied'], true); ?>
                    <li class="flex items-center justify-between gap-3 px-5 py-3">
                        <span><span class="font-medium">Room <?= e($a['room_number']) ?></span> <span class="text-stone">· <?= e($a['last_name']) ?></span></span>
                        <span class="ag-badge <?= $ready ? 'ag-badge--ok' : 'ag-badge--bad' ?>"><?= $a['booking_status'] === 'checked_in' ? 'Arrived' : ($ready ? 'Ready' : 'Not ready') ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </section>
    </aside>
</div>

<!-- ============ Board ============ -->
<section class="mt-10" aria-labelledby="board-title">
    <h2 id="board-title" class="mb-4 font-display text-[30px]">Room board</h2>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
        <?php foreach ($columns as $key => [$title, $sub]): ?>
        <div id="col-<?= $key ?>" class="border border-line bg-[#FBF9F4]">
            <div class="border-b border-line px-4 py-3">
                <p class="flex items-center gap-2 font-medium"><span class="ag-dot ag-dot--<?= $key ?>"></span><?= e($title) ?> <span class="text-stone"><?= count($board['columns'][$key]) ?></span></p>
                <p class="text-[12px] text-stone"><?= e($sub) ?></p>
            </div>
            <div class="space-y-2 p-3">
                <?php if (!$board['columns'][$key]): ?>
                    <p class="px-1 py-4 text-center text-[13px] text-stone">None</p>
                <?php endif; ?>
                <?php foreach ($board['columns'][$key] as $r): ?>
                <div class="border border-line bg-white p-3">
                    <div class="flex items-baseline justify-between">
                        <span class="font-display text-[24px] leading-none"><?= e($r['room_number']) ?></span>
                        <span class="text-[11px] text-stone"><?= e(label($r['display_status'])) ?></span>
                    </div>
                    <p class="mt-1 truncate text-[12px] text-stone"><?= e($r['type_name']) ?></p>
                    <?php if ($key !== 'maintenance'): ?>
                    <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="mt-2" data-ag-ajax-form data-ag-reload>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update-housekeeping">
                        <input type="hidden" name="room_id" value="<?= (int) $r['id'] ?>">
                        <label class="sr-only" for="hkb-<?= (int) $r['id'] ?>">Housekeeping status for room <?= e($r['room_number']) ?></label>
                        <select class="ag-select !min-h-[34px] !py-1 text-[13px]" id="hkb-<?= (int) $r['id'] ?>" name="status" data-ag-autosubmit>
                            <?php foreach (RoomService::HK_STATUSES as $hk): if ($hk === 'inspected' && !$isSupervisor && $r['housekeeping_status'] !== 'inspected') { continue; } ?>
                                <option value="<?= $hk ?>" <?= $r['housekeeping_status'] === $hk ? 'selected' : '' ?>><?= e(label($hk)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <?php elseif ($r['notes']): ?>
                        <p class="mt-2 text-[12px] italic text-stone"><?= e($r['notes']) ?></p>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</section>

<!-- ============ History ============ -->
<section class="ag-panel mt-10">
    <h2 class="border-b border-line px-6 py-4 font-display text-[24px]">Recent housekeeping activity</h2>
    <?php if (!$history): ?>
        <p class="px-6 py-8 text-[14px] text-stone">No housekeeping activity recorded yet.</p>
    <?php else: ?>
    <ol class="divide-y divide-line text-[14px]">
        <?php foreach ($history as $h): ?>
            <li class="flex gap-4 px-6 py-3"><span class="w-24 shrink-0 text-[12px] text-stone"><?= e(time_ago($h['created_at'])) ?></span><span class="flex-1"><?= e($h['description']) ?></span><span class="hidden text-[12px] text-stone sm:inline"><?= e($h['first_name'] ? $h['first_name'] . ' ' . $h['last_name'] : 'System') ?></span></li>
        <?php endforeach; ?>
    </ol>
    <?php endif; ?>
</section>

<?php if ($isSupervisor): ?>
<div class="ag-modal" id="new-task" role="dialog" aria-modal="true" aria-labelledby="nt-title" hidden <?= field_errors() ? 'data-ag-autoopen' : '' ?>>
    <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="space-y-4 p-7" data-ag-validate data-ag-loading novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="task-create">
        <div class="flex items-start justify-between">
            <h2 id="nt-title" class="font-display text-[30px] leading-tight">New housekeeping task</h2>
            <button type="button" class="ag-icon-btn" data-ag-close aria-label="Close"><?= icon('x', 'h-5 w-5') ?></button>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="ag-label" for="nt-room">Room</label>
                <select class="ag-select" id="nt-room" name="room_id" required <?= field_invalid('room_id') ?>>
                    <option value="">Choose…</option>
                    <?php foreach ($allRooms as $r): ?><option value="<?= (int) $r['id'] ?>" <?= old('room_id') === (string) $r['id'] ? 'selected' : '' ?>><?= e($r['room_number']) ?></option><?php endforeach; ?>
                </select>
                <?= field_error('room_id') ?>
            </div>
            <div>
                <label class="ag-label" for="nt-type">Task</label>
                <select class="ag-select" id="nt-type" name="task_type" required <?= field_invalid('task_type') ?>>
                    <?php foreach (HousekeepingService::TYPES as $tt): ?><option value="<?= $tt ?>" <?= old('task_type') === $tt ? 'selected' : '' ?>><?= e(label($tt)) ?></option><?php endforeach; ?>
                </select>
                <?= field_error('task_type') ?>
            </div>
            <div>
                <label class="ag-label" for="nt-priority">Priority</label>
                <select class="ag-select" id="nt-priority" name="priority">
                    <?php foreach (HousekeepingService::PRIORITIES as $p): ?><option value="<?= $p ?>" <?= (old('priority') ?: 'normal') === $p ? 'selected' : '' ?>><?= e(label($p)) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="ag-label" for="nt-due">Due</label>
                <input class="ag-input" type="date" id="nt-due" name="due_date" min="<?= e(today()) ?>" value="<?= e(old('due_date', today())) ?>" required <?= field_invalid('due_date') ?>>
                <?= field_error('due_date') ?>
            </div>
        </div>
        <div>
            <label class="ag-label" for="nt-staff">Assign to</label>
            <select class="ag-select" id="nt-staff" name="assigned_staff_id">
                <option value="0">Leave unassigned</option>
                <?php foreach ($staffOptions as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['first_name'] . ' ' . $s['last_name']) ?> — <?= e($s['position']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="ag-label" for="nt-notes">Instructions</label>
            <textarea class="ag-textarea" id="nt-notes" name="notes" rows="3" maxlength="1000"><?= e(old('notes')) ?></textarea>
        </div>
        <div class="flex justify-end gap-2 pt-2">
            <button type="button" class="ag-btn ag-btn--ghost" data-ag-close>Cancel</button>
            <button type="submit" class="ag-btn ag-btn--primary">Create task</button>
        </div>
    </form>
</div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/includes/admin_footer.php'; ?>
