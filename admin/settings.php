<?php
require dirname(__DIR__) . '/config/bootstrap.php';

$adminUser = require_role(['admin']);
$groups = Settings::grouped();

$groupTitles = [
    'identity' => ['The hotel', 'How Aurelia introduces itself on the website, confirmations and emails.'],
    'finance'  => ['Rates and tax', 'Applied by the pricing engine to every new quote. Existing reservations keep the prices they were booked at.'],
    'policy'   => ['Stay policy', 'Booking limits, unpaid hold time and the cancellation policy shown to guests before they book.'],
];
$inputTypes = ['int' => 'number', 'decimal' => 'number', 'time' => 'time', 'email' => 'email'];

$adminActive = 'settings';
$pageTitle = 'Hotel settings';
require dirname(__DIR__) . '/includes/admin_header.php';
?>

<form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="max-w-4xl space-y-8" data-ag-validate data-ag-loading novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="settings-update">

    <?php foreach ($groups as $group => $rows): [$title, $intro] = $groupTitles[$group] ?? [label($group), '']; ?>
    <section class="ag-panel grid gap-6 p-6 md:grid-cols-[240px_1fr] md:p-8" aria-labelledby="g-<?= e($group) ?>">
        <div>
            <h2 id="g-<?= e($group) ?>" class="font-display text-[26px] leading-tight"><?= e($title) ?></h2>
            <?php if ($intro): ?><p class="mt-2 text-[13px] text-stone"><?= e($intro) ?></p><?php endif; ?>
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
            <?php foreach ($rows as $row): $key = $row['setting_key']; $value = old($key, (string) $row['setting_value']); ?>
            <div class="<?= in_array($key, ['hotel_address', 'hotel_tagline'], true) ? 'sm:col-span-2' : '' ?>">
                <?php if ($row['value_type'] === 'bool'): ?>
                    <input type="hidden" name="<?= e($key) ?>" value="0">
                    <label class="ag-check mt-6"><input type="checkbox" name="<?= e($key) ?>" value="1" <?= $value === '1' ? 'checked' : '' ?>><span><?= e($row['label']) ?></span></label>
                <?php else: ?>
                    <label class="ag-label" for="s-<?= e($key) ?>"><?= e($row['label']) ?></label>
                    <input class="ag-input" id="s-<?= e($key) ?>" name="<?= e($key) ?>"
                           type="<?= $inputTypes[$row['value_type']] ?? 'text' ?>"
                           value="<?= e($row['value_type'] === 'decimal' && is_numeric($value) ? rtrim(rtrim($value, '0'), '.') : $value) ?>"
                           <?= $row['value_type'] === 'decimal' ? 'step="0.01" min="0"' : '' ?>
                           <?= $row['value_type'] === 'int' ? 'step="1" min="0"' : '' ?>
                           required maxlength="255" <?= field_invalid($key) ?>>
                    <?= field_error($key) ?>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endforeach; ?>

    <div class="sticky bottom-0 -mx-5 flex items-center justify-between gap-4 border-t border-line bg-ivory/95 px-5 py-4 backdrop-blur sm:-mx-8 sm:px-8">
        <p class="text-[13px] text-stone">Changes apply to new quotes immediately and are recorded in the activity log.</p>
        <button type="submit" class="ag-btn ag-btn--primary">Save settings</button>
    </div>
</form>

<?php require dirname(__DIR__) . '/includes/admin_footer.php'; ?>
