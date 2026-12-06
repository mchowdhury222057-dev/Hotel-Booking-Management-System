<?php
require __DIR__ . '/config/bootstrap.php';

if ($u = current_user()) {
    redirect(Auth::homeFor($u));
}
$redirectTo = safe_redirect_target(is_string($_GET['redirect'] ?? null) ? $_GET['redirect'] : '', '');

$pageTitle = 'Create an account';
$authImage = 'assets/images/register.jpg';
$authImageAlt = 'The hotel entrance reflected in the forecourt pool at night';
$authHeadline = 'Stay with us.';
$authCopy = 'An account keeps your reservations, keycards and receipts in one place, and lets you manage or cancel a stay at any hour.';
require __DIR__ . '/includes/partials/auth-open.php';
?>
<h1 class="font-display text-[44px] leading-none sm:text-[52px]">Create an account</h1>
<p class="mt-3 text-[15px] text-charcoal/70">Already have one? <a class="ag-link text-charcoal" href="<?= e(url('login.php', $redirectTo !== '' ? ['redirect' => $redirectTo] : [])) ?>">Sign in</a></p>

<form method="post" action="<?= e(url('actions/auth_action.php')) ?>" class="mt-8 space-y-5" data-ag-validate data-ag-loading novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="register">
    <input type="hidden" name="redirect" value="<?= e($redirectTo) ?>">
    <div class="grid gap-5 sm:grid-cols-2">
        <div>
            <label class="ag-label" for="first_name">First name</label>
            <input class="ag-input" id="first_name" name="first_name" value="<?= e(old('first_name')) ?>" autocomplete="given-name" required maxlength="80" <?= field_invalid('first_name') ?>>
            <?= field_error('first_name') ?>
        </div>
        <div>
            <label class="ag-label" for="last_name">Last name</label>
            <input class="ag-input" id="last_name" name="last_name" value="<?= e(old('last_name')) ?>" autocomplete="family-name" required maxlength="80" <?= field_invalid('last_name') ?>>
            <?= field_error('last_name') ?>
        </div>
    </div>
    <div>
        <label class="ag-label" for="email">Email</label>
        <input class="ag-input" type="email" id="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email" required maxlength="190" <?= field_invalid('email') ?>>
        <?= field_error('email') ?>
    </div>
    <div>
        <label class="ag-label" for="phone">Mobile</label>
        <input class="ag-input" type="tel" id="phone" name="phone" value="<?= e(old('phone')) ?>" autocomplete="tel" required maxlength="30" placeholder="+880 1711 000000" pattern="\+?[0-9 ()\-]{7,20}" <?= field_invalid('phone') ?>>
        <?= field_error('phone') ?>
    </div>
    <div class="grid gap-5 sm:grid-cols-2">
        <div>
            <label class="ag-label" for="password">Password</label>
            <input class="ag-input" type="password" id="password" name="password" autocomplete="new-password" required minlength="8" maxlength="72" <?= field_invalid('password') ?>>
            <?= field_error('password') ?: '<p class="ag-help">At least 8 characters, with a letter and a number.</p>' ?>
        </div>
        <div>
            <label class="ag-label" for="password_confirm">Confirm password</label>
            <input class="ag-input" type="password" id="password_confirm" name="password_confirm" autocomplete="new-password" required maxlength="72" data-match="#password" <?= field_invalid('password_confirm') ?>>
            <?= field_error('password_confirm') ?>
        </div>
    </div>
    <label class="ag-check"><input type="checkbox" name="terms" value="1" required <?= field_invalid('terms') ?>> I accept the terms of stay and the privacy policy. We never share your details.</label>
    <?= field_error('terms') ?>
    <button type="submit" class="ag-btn ag-btn--primary ag-btn--block">Create account</button>
</form>
<?php require __DIR__ . '/includes/partials/auth-close.php'; ?>
