<?php
require __DIR__ . '/config/bootstrap.php';

$token = input_str($_GET, 'token', 64);
$valid = Auth::findResetToken($token) !== null;

$pageTitle = 'Choose a new password';
$authImage = 'assets/images/login.jpg';
$authImageAlt = 'The Aurelia Grand façade lit amber against the night';
$authHeadline = 'A fresh start.';
$authCopy = 'Choose a password you have not used here before. Any devices that were kept signed in will be signed out.';
require __DIR__ . '/includes/partials/auth-open.php';
?>
<?php if (!$valid): ?>
    <h1 class="font-display text-[44px] leading-none">This link has expired</h1>
    <p class="mt-4 text-[15px] text-charcoal/70">Reset links work once and expire after <?= (int) app_config('security', 'reset_token_minutes') ?> minutes.</p>
    <a class="ag-btn ag-btn--primary mt-8" href="<?= e(url('forgot-password.php')) ?>">Request a new link</a>
<?php else: ?>
    <h1 class="font-display text-[44px] leading-none sm:text-[52px]">Choose a new password</h1>
    <form method="post" action="<?= e(url('actions/auth_action.php')) ?>" class="mt-8 space-y-5" data-ag-validate data-ag-loading novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reset">
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <div>
            <label class="ag-label" for="password">New password</label>
            <input class="ag-input" type="password" id="password" name="password" autocomplete="new-password" required minlength="8" maxlength="72" <?= field_invalid('password') ?>>
            <?= field_error('password') ?: '<p class="ag-help">At least 8 characters, with a letter and a number.</p>' ?>
        </div>
        <div>
            <label class="ag-label" for="password_confirm">Confirm new password</label>
            <input class="ag-input" type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required maxlength="72" data-match="#password" <?= field_invalid('password_confirm') ?>>
            <?= field_error('password_confirm') ?>
        </div>
        <button type="submit" class="ag-btn ag-btn--primary ag-btn--block">Save new password</button>
    </form>
<?php endif; ?>
<?php require __DIR__ . '/includes/partials/auth-close.php'; ?>
