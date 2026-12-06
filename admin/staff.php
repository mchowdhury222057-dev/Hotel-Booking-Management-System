<?php
require dirname(__DIR__) . '/config/bootstrap.php';

$adminUser = require_role(['admin']);
$staff = StaffService::all();
$hasErrors = (bool) field_errors();

$adminActive = 'staff';
$pageTitle = 'Staff';
$pageActions = '<button type="button" class="ag-btn ag-btn--primary ag-btn--sm" data-ag-open="#new-staff">' . icon('plus', 'h-4 w-4') . 'Add staff member</button>';
require dirname(__DIR__) . '/includes/admin_header.php';
?>

<p class="mb-6 max-w-2xl text-[14px] text-stone">Staff accounts sign in to the back office. Front-office staff see their assigned reservations and today's movements. Housekeeping supervisors can assign tasks and inspect rooms. Deactivating an account signs it out everywhere and releases its open tasks.</p>

<?php if (!$staff): ?>
    <div class="ag-panel px-6 py-16 text-center"><p class="font-display text-[28px]">No staff yet</p><p class="mt-2 text-[14px] text-stone">Add the first team member to share the workload.</p></div>
<?php else: ?>
<div class="ag-panel relative overflow-x-auto">
    <table class="ag-table ag-table--stack md:min-w-[820px]">
        <thead><tr><th scope="col">Name</th><th scope="col">Department</th><th scope="col">Position</th><th scope="col">Open tasks</th><th scope="col">Last sign-in</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Edit</span></th></tr></thead>
        <tbody>
        <?php foreach ($staff as $s): ?>
            <tr class="<?= $s['is_active'] ? '' : 'opacity-60' ?>">
                <td data-label="Name">
                    <span class="block font-medium"><?= e($s['first_name'] . ' ' . $s['last_name']) ?></span>
                    <span class="block text-[12px] text-stone"><?= e($s['employee_code']) ?> · <?= e($s['email']) ?></span>
                </td>
                <td data-label="Department"><?= e(label($s['department'])) ?></td>
                <td data-label="Position"><?= e($s['position']) ?><?php if ($s['is_supervisor']): ?> <span class="ag-badge ag-badge--info ml-1">Supervisor</span><?php endif; ?></td>
                <td data-label="Open tasks"><?= (int) $s['open_tasks'] ?></td>
                <td data-label="Last sign-in" class="text-[13px] text-stone"><?= $s['last_login_at'] ? e(time_ago($s['last_login_at'])) : 'Never' ?></td>
                <td data-label="Status"><span class="ag-badge <?= $s['is_active'] ? 'ag-badge--ok' : 'ag-badge--muted' ?>"><?= $s['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                <td class="md:text-right"><button type="button" class="ag-btn ag-btn--ghost ag-btn--sm" data-ag-open="#staff-<?= (int) $s['id'] ?>">Edit</button></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php foreach ($staff as $s): ?>
<div class="ag-modal" id="staff-<?= (int) $s['id'] ?>" role="dialog" aria-modal="true" aria-labelledby="st-<?= (int) $s['id'] ?>" hidden>
    <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="space-y-4 p-7" data-ag-loading>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="staff-update">
        <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
        <div class="flex items-start justify-between">
            <h2 id="st-<?= (int) $s['id'] ?>" class="font-display text-[30px] leading-tight"><?= e($s['first_name'] . ' ' . $s['last_name']) ?></h2>
            <button type="button" class="ag-icon-btn" data-ag-close aria-label="Close"><?= icon('x', 'h-5 w-5') ?></button>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="ag-label" for="sd-<?= (int) $s['id'] ?>">Department</label>
                <select class="ag-select" id="sd-<?= (int) $s['id'] ?>" name="department">
                    <?php foreach (StaffService::DEPARTMENTS as $d): ?><option value="<?= $d ?>" <?= $s['department'] === $d ? 'selected' : '' ?>><?= e(label($d)) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="ag-label" for="sp-<?= (int) $s['id'] ?>">Position</label>
                <input class="ag-input" id="sp-<?= (int) $s['id'] ?>" name="position" value="<?= e($s['position']) ?>" required maxlength="80">
            </div>
        </div>
        <label class="ag-check"><input type="checkbox" name="is_supervisor" value="1" <?= $s['is_supervisor'] ? 'checked' : '' ?>><span>Supervisor (can assign tasks and inspect rooms)</span></label>
        <label class="ag-check"><input type="checkbox" name="is_active" value="1" <?= $s['is_active'] ? 'checked' : '' ?> <?= (int) $s['user_id'] === (int) $adminUser['id'] ? 'disabled' : '' ?>><span>Account active</span></label>
        <?php if ((int) $s['user_id'] === (int) $adminUser['id']): ?><input type="hidden" name="is_active" value="1"><?php endif; ?>
        <div class="flex justify-end gap-2 pt-2">
            <button type="button" class="ag-btn ag-btn--ghost" data-ag-close>Cancel</button>
            <button type="submit" class="ag-btn ag-btn--primary">Save</button>
        </div>
    </form>
</div>
<?php endforeach; ?>
<?php endif; ?>

<div class="ag-modal" id="new-staff" role="dialog" aria-modal="true" aria-labelledby="ns-title" hidden <?= $hasErrors ? 'data-ag-autoopen' : '' ?>>
    <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="space-y-4 p-7" data-ag-validate data-ag-loading novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="staff-create">
        <div class="flex items-start justify-between">
            <h2 id="ns-title" class="font-display text-[30px] leading-tight">Add a staff member</h2>
            <button type="button" class="ag-icon-btn" data-ag-close aria-label="Close"><?= icon('x', 'h-5 w-5') ?></button>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="ag-label" for="ns-first">First name</label>
                <input class="ag-input" id="ns-first" name="first_name" value="<?= e(old('first_name')) ?>" required maxlength="80" autocomplete="off" <?= field_invalid('first_name') ?>>
                <?= field_error('first_name') ?>
            </div>
            <div>
                <label class="ag-label" for="ns-last">Last name</label>
                <input class="ag-input" id="ns-last" name="last_name" value="<?= e(old('last_name')) ?>" required maxlength="80" autocomplete="off" <?= field_invalid('last_name') ?>>
                <?= field_error('last_name') ?>
            </div>
        </div>
        <div>
            <label class="ag-label" for="ns-email">Work email</label>
            <input class="ag-input" type="email" id="ns-email" name="email" value="<?= e(old('email')) ?>" required maxlength="190" autocomplete="off" <?= field_invalid('email') ?>>
            <?= field_error('email') ?>
        </div>
        <div>
            <label class="ag-label" for="ns-phone">Phone</label>
            <input class="ag-input" type="tel" id="ns-phone" name="phone" value="<?= e(old('phone')) ?>" required maxlength="30" placeholder="+880 1711 000000" <?= field_invalid('phone') ?>>
            <?= field_error('phone') ?>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="ag-label" for="ns-dept">Department</label>
                <select class="ag-select" id="ns-dept" name="department" required <?= field_invalid('department') ?>>
                    <?php foreach (StaffService::DEPARTMENTS as $d): ?><option value="<?= $d ?>" <?= old('department') === $d ? 'selected' : '' ?>><?= e(label($d)) ?></option><?php endforeach; ?>
                </select>
                <?= field_error('department') ?>
            </div>
            <div>
                <label class="ag-label" for="ns-position">Position</label>
                <input class="ag-input" id="ns-position" name="position" value="<?= e(old('position')) ?>" required maxlength="80" placeholder="Room attendant" <?= field_invalid('position') ?>>
                <?= field_error('position') ?>
            </div>
        </div>
        <div>
            <label class="ag-label" for="ns-pass">Temporary password</label>
            <input class="ag-input" type="password" id="ns-pass" name="password" required minlength="8" maxlength="72" autocomplete="new-password" <?= field_invalid('password') ?>>
            <?= field_error('password') ?: '<p class="ag-help">At least 8 characters, with a letter and a number. Ask them to change it after signing in.</p>' ?>
        </div>
        <div>
            <label class="ag-label" for="ns-pass2">Confirm password</label>
            <input class="ag-input" type="password" id="ns-pass2" name="password_confirm" required maxlength="72" autocomplete="new-password" data-match="#ns-pass" <?= field_invalid('password_confirm') ?>>
            <?= field_error('password_confirm') ?>
        </div>
        <label class="ag-check"><input type="checkbox" name="is_supervisor" value="1" <?= old('is_supervisor') ? 'checked' : '' ?>><span>Supervisor</span></label>
        <div class="flex justify-end gap-2 pt-2">
            <button type="button" class="ag-btn ag-btn--ghost" data-ag-close>Cancel</button>
            <button type="submit" class="ag-btn ag-btn--primary">Create account</button>
        </div>
    </form>
</div>

<?php require dirname(__DIR__) . '/includes/admin_footer.php'; ?>
