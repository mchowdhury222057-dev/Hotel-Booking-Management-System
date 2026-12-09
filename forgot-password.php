<?php
require __DIR__ . '/config/bootstrap.php';

$pageTitle = 'Reset your password';
$authImage = 'assets/images/login.jpg';
$authImageAlt = 'The Aurelia Grand façade lit amber against the night';
$authHeadline = 'It happens to everyone.';
$authCopy = 'Enter the email on your account and we will send a link to choose a new password.';
require __DIR__ . '/includes/partials/auth-open.php';
?>
<h1 class="font-display text-[44px] leading-none sm:text-[52px]">Reset your password</h1>
<p class="mt-3 text-[15px] text-charcoal/70">The link expires after <?= (int) app_config('security', 'reset_token_minutes') ?> minutes.</p>
<form method="post" action="<?= e(url('actions/auth_action.php')) ?>" class="mt-8 space-y-5" data-ag-validate data-ag-loading novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="forgot">
    <div>
        <label class="ag-label" for="email">Email</label>
        <input class="ag-input" type="email" id="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email" required maxlength="190" autofocus <?= field_invalid('email') ?>>
        <?= field_error('email') ?>
    </div>
    <button type="submit" class="ag-btn ag-btn--primary ag-btn--block">Send reset link</button>
</form>
<?php if (is_demo()): ?>
    <p class="mt-6 text-[13px] text-stone">This is a demonstration: no emails are sent, so reset links are only written to the server's mail log. Use one of the demo accounts on the sign-in page instead.</p>
<?php endif; ?>
<p class="mt-8 text-[14px]"><a class="ag-link" href="<?= e(url('login.php')) ?>">Back to sign in</a></p>
<?php require __DIR__ . '/includes/partials/auth-close.php'; ?>
