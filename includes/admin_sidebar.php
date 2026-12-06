<?php
/**
 * Back-office sidebar. Expects $adminUser and $adminActive.
 * Links are shown per role; every page still enforces require_role() on the server.
 */
$items = [
    'dashboard'    => ['Dashboard', 'admin/index.php', 'dashboard', ['admin', 'staff']],
    'bookings'     => ['Reservations', 'admin/bookings.php', 'book-open', ['admin', 'staff']],
    'rooms'        => ['Rooms', 'admin/rooms.php', 'door', ['admin']],
    'housekeeping' => ['Housekeeping', 'admin/housekeeping.php', 'brush', ['admin', 'staff']],
    'staff'        => ['Staff', 'admin/staff.php', 'id-card', ['admin']],
    'settings'     => ['Hotel settings', 'admin/settings.php', 'settings', ['admin']],
];
?>
<aside class="fixed inset-y-0 left-0 z-40 flex w-[260px] -translate-x-full flex-col bg-spruce text-ivory transition-transform duration-300 lg:translate-x-0" data-ag-admin-sidebar aria-label="Back office">
    <div class="flex h-[72px] items-center justify-between px-6">
        <a href="<?= e(url('admin/index.php')) ?>" class="flex items-baseline gap-2.5">
            <span class="font-display text-[26px] leading-none">Aurelia</span>
            <span class="text-[10px] uppercase tracking-[0.28em] text-brass">Back office</span>
        </a>
        <button type="button" class="ag-icon-btn lg:hidden" data-ag-admin-close aria-label="Close navigation"><?= icon('x', 'h-5 w-5') ?></button>
    </div>
    <nav class="ag-admin-nav mt-4 flex-1 space-y-0.5">
        <?php foreach ($items as $key => [$text, $href, $ico, $roles]): if (!in_array($adminUser['role'], $roles, true)) { continue; } ?>
            <a href="<?= e(url($href)) ?>" <?= $adminActive === $key ? 'aria-current="page"' : '' ?>><?= icon($ico, 'h-[18px] w-[18px]') ?><?= e($text) ?></a>
        <?php endforeach; ?>
        <a href="<?= e(url('index.php')) ?>" class="!mt-6 border-t border-white/5 pt-4"><?= icon('home', 'h-[18px] w-[18px]') ?>View website</a>
    </nav>
    <div class="border-t border-white/10 p-5">
        <div class="flex items-center gap-3">
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-forest font-display text-[18px] text-brass"><?= e(mb_substr($adminUser['first_name'], 0, 1) . mb_substr($adminUser['last_name'], 0, 1)) ?></span>
            <div class="min-w-0">
                <p class="truncate text-[14px]"><?= e($adminUser['first_name'] . ' ' . $adminUser['last_name']) ?></p>
                <p class="truncate text-[12px] text-ivory/55"><?= e($adminUser['role'] === 'admin' ? 'Administrator' : ($adminUser['position'] ?? 'Staff')) ?></p>
            </div>
        </div>
        <form method="post" action="<?= e(url('logout.php')) ?>" class="mt-4">
            <?= csrf_field() ?>
            <button type="submit" class="flex items-center gap-2 text-[13px] text-ivory/60 hover:text-ivory"><?= icon('log-out', 'h-4 w-4') ?>Sign out</button>
        </form>
    </div>
</aside>
<div class="fixed inset-0 z-30 hidden bg-spruce/50 lg:hidden" data-ag-admin-backdrop></div>
