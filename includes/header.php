<?php
/**
 * Public layout header.
 * Optional variables set by the including page:
 *   $pageTitle (string), $pageDescription (string), $headerMode ('transparent'|'solid'),
 *   $activeNav (string), $bodyClass (string), $hideHeader (bool)
 */
$pageTitle = $pageTitle ?? '';
$pageDescription = $pageDescription ?? 'Aurelia Grand — a boutique hotel and residences in Gulshan, Dhaka. Architectural calm, considered service and suites made for unhurried stays.';
$headerMode = $headerMode ?? 'solid';
$activeNav = $activeNav ?? '';
$bodyClass = $bodyClass ?? '';
$hideHeader = $hideHeader ?? false;
$hotelName = (string) setting('hotel_name', 'Aurelia Grand');
$user = current_user();
$navItems = [
    'rooms'       => ['Rooms & suites', url('rooms.php')],
    'experiences' => ['Experiences', url('index.php') . '#experiences'],
    'dining'      => ['Dining', url('index.php') . '#dining'],
    'location'    => ['Location', url('index.php') . '#location'],
];
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle !== '' ? $pageTitle . ' — ' . $hotelName : $hotelName . ' · Boutique Hotel & Residences, Dhaka') ?></title>
    <meta name="description" content="<?= e($pageDescription) ?>">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="app-base" content="<?= e(url('')) ?>">
    <meta name="theme-color" content="#172B26">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' fill='%23172B26'/%3E%3Ctext x='16' y='23' font-family='Georgia' font-size='20' text-anchor='middle' fill='%23D4B477'%3EA%3C/text%3E%3C/svg%3E">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;0,600;1,300;1,400&family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('assets/css/compiled.css')) ?>">
</head>
<body class="<?= e($bodyClass) ?>">
<a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[90] focus:bg-spruce focus:px-4 focus:py-2 focus:text-ivory">Skip to content</a>
<script type="application/json" id="ag-flashes"><?= json_attr(get_flashes()) ?></script>

<?php if (!$hideHeader): ?>
<header class="ag-header fixed inset-x-0 top-0 z-50 border-b <?= $headerMode === 'transparent' ? 'is-transparent' : 'is-solid' ?>"
        data-ag-header="<?= e($headerMode) ?>">
    <div class="mx-auto flex h-[76px] max-w-[1440px] items-center justify-between gap-6 px-5 sm:px-8 lg:px-12">
        <a href="<?= e(url('index.php')) ?>" class="flex items-baseline gap-3" aria-label="<?= e($hotelName) ?> home">
            <span class="font-display text-[26px] leading-none tracking-[0.02em]">Aurelia</span>
            <span class="hidden text-[10px] uppercase tracking-[0.32em] opacity-70 sm:inline">Grand</span>
        </a>

        <nav class="hidden items-center gap-9 lg:flex" aria-label="Primary">
            <?php foreach ($navItems as $key => [$labelText, $href]): ?>
                <a href="<?= e($href) ?>" class="ag-nav-link" <?= $activeNav === $key ? 'aria-current="page"' : '' ?>><?= e($labelText) ?></a>
            <?php endforeach; ?>
        </nav>

        <div class="flex items-center gap-2 sm:gap-4">
            <?php if ($user): ?>
                <div class="relative hidden lg:block" data-ag-menu>
                    <button type="button" class="flex items-center gap-2 text-[13px]" aria-haspopup="true" aria-expanded="false" data-ag-menu-toggle>
                        <span class="grid h-8 w-8 place-items-center rounded-full border border-current/30 font-display text-[15px]"><?= e(mb_substr($user['first_name'], 0, 1)) ?></span>
                        <span><?= e($user['first_name']) ?></span>
                        <?= icon('chevron-down', 'h-3.5 w-3.5 opacity-60') ?>
                    </button>
                    <div class="absolute right-0 top-11 hidden min-w-[210px] border border-line bg-ivory py-2 text-charcoal shadow-[0_18px_40px_-18px_rgba(23,43,38,.35)]" data-ag-menu-panel role="menu">
                        <a role="menuitem" href="<?= e(url('my-bookings.php')) ?>" class="block px-4 py-2.5 text-sm hover:bg-white">My stays</a>
                        <?php if (in_array($user['role'], ['admin', 'staff'], true)): ?>
                            <a role="menuitem" href="<?= e(url('admin/index.php')) ?>" class="block px-4 py-2.5 text-sm hover:bg-white">Back office</a>
                        <?php endif; ?>
                        <form method="post" action="<?= e(url('logout.php')) ?>" class="border-t border-line pt-1 mt-1">
                            <?= csrf_field() ?>
                            <button type="submit" role="menuitem" class="block w-full px-4 py-2.5 text-left text-sm hover:bg-white">Sign out</button>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <a href="<?= e(url('login.php')) ?>" class="ag-nav-link hidden lg:inline">Sign in</a>
            <?php endif; ?>
            <a href="<?= e(url('book.php')) ?>" class="ag-btn ag-btn--brass ag-btn--sm hidden sm:inline-flex">Reserve a stay</a>
            <button type="button" class="ag-icon-btn lg:hidden" aria-label="Open menu" aria-expanded="false" aria-controls="ag-mobile-nav" data-ag-mobile-open>
                <?= icon('menu', 'h-6 w-6') ?>
            </button>
        </div>
    </div>
</header>

<div id="ag-mobile-nav" class="fixed inset-0 z-[70] hidden flex-col bg-spruce text-ivory" role="dialog" aria-modal="true" aria-label="Menu" data-ag-mobile-nav>
    <div class="flex h-[76px] items-center justify-between px-5 sm:px-8">
        <span class="font-display text-[26px]">Aurelia</span>
        <button type="button" class="ag-icon-btn" aria-label="Close menu" data-ag-mobile-close><?= icon('x', 'h-6 w-6') ?></button>
    </div>
    <nav class="flex flex-1 flex-col gap-1 px-5 pt-6 sm:px-8" aria-label="Mobile">
        <?php foreach ($navItems as $key => [$labelText, $href]): ?>
            <a href="<?= e($href) ?>" class="border-b border-white/10 py-4 font-display text-[34px] leading-none" data-ag-mobile-link><?= e($labelText) ?></a>
        <?php endforeach; ?>
        <?php if ($user): ?>
            <a href="<?= e(url('my-bookings.php')) ?>" class="border-b border-white/10 py-4 font-display text-[34px] leading-none">My stays</a>
            <?php if (in_array($user['role'], ['admin', 'staff'], true)): ?>
                <a href="<?= e(url('admin/index.php')) ?>" class="border-b border-white/10 py-4 font-display text-[34px] leading-none">Back office</a>
            <?php endif; ?>
        <?php else: ?>
            <a href="<?= e(url('login.php')) ?>" class="border-b border-white/10 py-4 font-display text-[34px] leading-none">Sign in</a>
        <?php endif; ?>
    </nav>
    <div class="space-y-3 p-5 sm:p-8">
        <a href="<?= e(url('book.php')) ?>" class="ag-btn ag-btn--brass ag-btn--block">Reserve a stay</a>
        <?php if ($user): ?>
            <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button class="ag-btn ag-btn--light ag-btn--block" type="submit">Sign out</button></form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<main id="main" tabindex="-1">
