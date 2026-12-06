<?php
/**
 * Back-office layout header. Expects $adminUser (from require_role), $adminActive, $pageTitle.
 * Optional $pageActions (HTML string, already escaped) rendered beside the title.
 */
$pageTitle = $pageTitle ?? 'Back office';
$pageActions = $pageActions ?? '';
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($pageTitle) ?> — Aurelia Back Office</title>
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="app-base" content="<?= e(url('')) ?>">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' fill='%23172B26'/%3E%3Ctext x='16' y='23' font-family='Georgia' font-size='20' text-anchor='middle' fill='%23D4B477'%3EA%3C/text%3E%3C/svg%3E">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@300;400;500;600&family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('assets/css/compiled.css')) ?>">
</head>
<body class="bg-ivory">
<script type="application/json" id="ag-flashes"><?= json_attr(get_flashes()) ?></script>
<?php require __DIR__ . '/admin_sidebar.php'; ?>
<div class="min-h-screen lg:pl-[260px]">
    <header class="sticky top-0 z-20 flex h-[72px] items-center gap-4 border-b border-line bg-ivory/95 px-5 backdrop-blur sm:px-8">
        <button type="button" class="ag-icon-btn -ml-2 lg:hidden" data-ag-admin-open aria-label="Open navigation"><?= icon('menu', 'h-5 w-5') ?></button>
        <div class="min-w-0 flex-1">
            <p class="truncate text-[13px] text-stone"><?= e(format_date(today(), 'l, j F Y')) ?></p>
        </div>
        <form action="<?= e(url('admin/bookings.php')) ?>" method="get" class="relative hidden md:block" role="search">
            <label for="admin-q" class="sr-only">Find a reservation</label>
            <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-stone"><?= icon('search', 'h-4 w-4') ?></span>
            <input id="admin-q" name="q" class="ag-input !min-h-[40px] w-[280px] !pl-9 text-sm" placeholder="Reference or guest name" maxlength="100">
        </form>
    </header>
    <main id="main" class="px-5 pb-20 pt-8 sm:px-8 lg:pt-10">
        <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
            <h1 class="font-display text-[40px] leading-none sm:text-[48px]"><?= e($pageTitle) ?></h1>
            <?php if ($pageActions !== ''): ?><div class="flex flex-wrap gap-2"><?= $pageActions ?></div><?php endif; ?>
        </div>
