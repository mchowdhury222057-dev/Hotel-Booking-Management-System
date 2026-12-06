<?php
require __DIR__ . '/config/bootstrap.php';

if ($u = current_user()) {
    redirect(Auth::homeFor($u));
}
$redirectTo = safe_redirect_target(is_string($_GET['redirect'] ?? null) ? $_GET['redirect'] : '', '');

$pageTitle = 'Sign in';
$authImage = 'assets/images/login.jpg';
$authImageAlt = 'The Aurelia Grand façade lit amber against the night';
$authHeadline = 'Good evening.';
$authCopy = 'Sign in to see your reservations, your keycard and anything you have asked us to arrange.';
require __DIR__ . '/includes/partials/auth-open.php';
?>
<h1 class="font-display text-[44px] leading-none sm:text-[52px]">Sign in</h1>
<p class="mt-3 text-[15px] text-charcoal/70">New to Aurelia Grand? <a class="ag-link text-charcoal" href="<?= e(url('register.php', $redirectTo !== '' ? ['redirect' => $redirectTo] : [])) ?>">Create an account</a></p>

<form method="post" action="<?= e(url('actions/auth_action.php')) ?>" class="mt-8 space-y-5" data-ag-validate data-ag-loading novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="login">
    <input type="hidden" name="redirect" value="<?= e($redirectTo) ?>">
    <div>
        <label class="ag-label" for="email">Email</label>
        <input class="ag-input" type="email" id="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email" required maxlength="190" autofocus>
    </div>
    <div>
        <div class="flex items-baseline justify-between">
            <label class="ag-label" for="password">Password</label>
            <a class="ag-link text-[13px] text-stone" href="<?= e(url('forgot-password.php')) ?>">Forgot password?</a>
        </div>
        <input class="ag-input" type="password" id="password" name="password" autocomplete="current-password" required maxlength="72">
    </div>
    <label class="ag-check"><input type="checkbox" name="remember" value="1"> Keep me signed in on this device for 30 days</label>
    <button type="submit" class="ag-btn ag-btn--primary ag-btn--block">Sign in</button>
</form>

<?php if (is_dev()): ?>
    <details class="mt-10 border-t border-line pt-5 text-[13px] text-stone">
        <summary class="cursor-pointer">Development accounts</summary>
        <ul class="mt-3 space-y-1">
            <li>Admin: admin@aureliagrand.test / Admin@12345</li>
            <li>Staff: rahim.front@aureliagrand.test / Staff@12345</li>
            <li>Supervisor: nadia.hk@aureliagrand.test / Staff@12345</li>
            <li>Guest: guest@aureliagrand.test / Guest@12345</li>
        </ul>
    </details>
<?php endif; ?>
<?php require __DIR__ . '/includes/partials/auth-close.php'; ?>
