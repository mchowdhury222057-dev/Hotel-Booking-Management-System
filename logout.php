<?php
/**
 * Secure logout: POST + CSRF only (a GET link could be forged to sign users out).
 * Destroys the session, its cookie and any remember-me token, then starts a clean session for the flash.
 */
require __DIR__ . '/config/bootstrap.php';

if (!is_post()) {
    // Render a tiny confirmation for direct visits.
    if (!is_logged_in()) {
        redirect('login.php');
    }
    $pageTitle = 'Sign out';
    require __DIR__ . '/includes/header.php';
    ?>
    <div class="mx-auto flex min-h-[70vh] max-w-md flex-col justify-center px-6 pt-[76px]">
        <h1 class="font-display text-[44px]">Sign out?</h1>
        <form method="post" action="<?= e(url('logout.php')) ?>" class="mt-8 flex gap-3">
            <?= csrf_field() ?>
            <button class="ag-btn ag-btn--primary" type="submit">Sign out</button>
            <a class="ag-btn ag-btn--ghost" href="<?= e(url('index.php')) ?>">Stay signed in</a>
        </form>
    </div>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

csrf_verify();
Auth::logout();

// Fresh session only to carry the confirmation message.
session_start();
session_regenerate_id(true);
flash('success', 'You have been signed out.');
redirect('index.php');
