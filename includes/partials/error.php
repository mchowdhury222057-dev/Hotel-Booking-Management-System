<?php
/**
 * Generic error page used by abort(). Expects $errorStatus, $errorTitle, $errorMessage.
 * Deliberately self-contained (no DB access) so it renders even when the database is down.
 */
$errorStatus = $errorStatus ?? 500;
$errorTitle = $errorTitle ?? 'Something went wrong';
$errorMessage = $errorMessage ?? '';
$base = app_config('app', 'base_url');
$cssFile = APP_ROOT . '/assets/css/compiled.css';
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($errorTitle) ?> — Aurelia Grand</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@300;400&family=DM+Sans:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e($base . '/assets/css/compiled.css?v=' . (is_file($cssFile) ? filemtime($cssFile) : '1')) ?>">
</head>
<body class="bg-spruce text-ivory">
<main class="mx-auto flex min-h-screen max-w-3xl flex-col justify-center px-6 py-20">
    <p class="font-display text-[120px] leading-none text-brass/80 sm:text-[160px]"><?= e((string) $errorStatus) ?></p>
    <h1 class="mt-6 font-display text-4xl sm:text-5xl"><?= e($errorTitle) ?></h1>
    <p class="mt-5 max-w-xl text-[16px] leading-relaxed text-ivory/70"><?= e($errorMessage) ?></p>
    <div class="mt-10 flex flex-wrap gap-3">
        <a class="ag-btn ag-btn--brass" href="<?= e($base . '/index.php') ?>">Return to the hotel</a>
        <?php if ($errorTitle === 'Session expired'): ?>
            <a class="ag-btn ag-btn--light" href="javascript:history.back()">Go back and retry</a>
        <?php elseif ((int) $errorStatus === 403): ?>
            <a class="ag-btn ag-btn--light" href="<?= e($base . '/login.php') ?>">Sign in with another account</a>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
