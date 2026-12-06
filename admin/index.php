<?php
require dirname(__DIR__) . '/config/bootstrap.php';

$adminUser = require_role(['admin', 'staff']);
$isAdmin = $adminUser['role'] === 'admin';
Availability::expireStaleHolds();

$k = Reports::kpis();
$arrivals = Reports::arrivalsToday();
$departures = Reports::departuresToday();
$revenue = Reports::revenueByMonth(6);
$trend = Reports::bookingsByDay(30);
$forecast = Reports::occupancyForecast(14);
$activity = ActivityLog::recent(12);
$myTasks = $adminUser['staff_id'] ? HousekeepingService::openTasks((int) $adminUser['staff_id']) : [];

$revDelta = $k['revenue_prev'] > 0 ? round(($k['monthly_revenue'] - $k['revenue_prev']) / $k['revenue_prev'] * 100) : null;

$adminActive = 'dashboard';
$pageTitle = $isAdmin ? 'Good ' . (date('H') < 12 ? 'morning' : (date('H') < 17 ? 'afternoon' : 'evening')) . ', ' . $adminUser['first_name'] : 'Today at the hotel';
$pageActions = '<a class="ag-btn ag-btn--ghost ag-btn--sm" href="' . e(url('admin/bookings.php', ['view' => 'arrivals'])) . '">Today\'s arrivals</a>'
    . '<a class="ag-btn ag-btn--primary ag-btn--sm" href="' . e(url('admin/housekeeping.php')) . '">Housekeeping board</a>';
require dirname(__DIR__) . '/includes/admin_header.php';
?>

<!-- ============ KPI band ============ -->
<section aria-label="Key figures" class="grid gap-px overflow-hidden border border-line bg-line sm:grid-cols-2 xl:grid-cols-4">
    <div class="ag-kpi bg-spruce text-ivory sm:col-span-2 xl:col-span-1 xl:row-span-2">
        <p class="text-[13px] text-ivory/65">Occupancy tonight</p>
        <p class="ag-kpi-value mt-3 !text-[76px] text-brass"><?= e(rtrim(rtrim(number_format($k['occupancy_rate'], 1), '0'), '.')) ?><span class="text-[36px]">%</span></p>
        <p class="mt-3 text-[14px] text-ivory/70"><?= $k['occupied'] ?> of <?= $k['sellable_rooms'] ?> sellable rooms occupied</p>
        <div class="mt-6 h-1.5 w-full bg-white/10"><div class="h-full bg-brass" style="width: <?= min(100, (float) $k['occupancy_rate']) ?>%"></div></div>
        <dl class="mt-6 grid grid-cols-2 gap-4 border-t border-white/10 pt-5 text-[13px]">
            <div><dt class="text-ivory/55">Total rooms</dt><dd class="ag-numeral mt-1 text-[26px]"><?= $k['total_rooms'] ?></dd></div>
            <div><dt class="text-ivory/55">Out of order</dt><dd class="ag-numeral mt-1 text-[26px]"><?= $k['out_of_order'] ?></dd></div>
        </dl>
    </div>
    <div class="ag-kpi bg-white">
        <p class="text-[13px] text-stone">Available tonight</p>
        <p class="ag-kpi-value mt-2"><?= $k['available_tonight'] ?></p>
        <p class="mt-2 text-[13px] text-stone">free to sell for one night</p>
    </div>
    <div class="ag-kpi bg-white">
        <p class="text-[13px] text-stone">Arrivals today</p>
        <p class="ag-kpi-value mt-2"><?= $k['arrivals'] ?></p>
        <p class="mt-2 text-[13px] text-stone"><?= $k['arrivals_pending'] ?> still to check in</p>
    </div>
    <div class="ag-kpi bg-white">
        <p class="text-[13px] text-stone">Departures today</p>
        <p class="ag-kpi-value mt-2"><?= $k['departures'] ?></p>
        <p class="mt-2 text-[13px] text-stone"><?= $k['departures_pending'] ?> still to check out</p>
    </div>
    <div class="ag-kpi bg-white">
        <p class="text-[13px] text-stone">Active reservations</p>
        <p class="ag-kpi-value mt-2"><?= $k['active_bookings'] ?></p>
        <p class="mt-2 text-[13px] text-stone"><?= $k['pending_holds'] ?> unpaid hold<?= $k['pending_holds'] === 1 ? '' : 's' ?></p>
    </div>
    <?php if ($isAdmin): ?>
    <div class="ag-kpi bg-white sm:col-span-2">
        <p class="text-[13px] text-stone">Net revenue, <?= e(date('F')) ?></p>
        <p class="ag-kpi-value mt-2"><?= e(money($k['monthly_revenue'])) ?></p>
        <p class="mt-2 text-[13px] text-stone">
            <?php if ($revDelta !== null): ?>
                <span class="<?= $revDelta >= 0 ? 'text-[#4E7360]' : 'text-[#8C4A3C]' ?>"><?= $revDelta >= 0 ? '+' : '' ?><?= $revDelta ?>%</span> against the same point last month ·
            <?php endif; ?>
            <?= e(money($k['outstanding'])) ?> outstanding on confirmed stays
        </p>
    </div>
    <?php else: ?>
    <div class="ag-kpi bg-white sm:col-span-2">
        <p class="text-[13px] text-stone">My open tasks</p>
        <p class="ag-kpi-value mt-2"><?= count($myTasks) ?></p>
        <p class="mt-2 text-[13px] text-stone"><a class="ag-link" href="<?= e(url('admin/housekeeping.php')) ?>">Open the housekeeping board</a></p>
    </div>
    <?php endif; ?>
</section>

<!-- ============ Charts ============ -->
<section class="mt-8 grid gap-6 xl:grid-cols-3" aria-label="Trends">
    <?php if ($isAdmin): ?>
    <div class="ag-panel p-6">
        <div class="flex items-baseline justify-between"><h2 class="font-display text-[24px]">Revenue</h2><p class="text-[12px] text-stone">Net payments, last 6 months</p></div>
        <div class="mt-4 h-[220px]" data-ag-chart="bar" data-format="money" data-currency="<?= e(setting('currency_symbol')) ?>" data-series="<?= e(json_attr($revenue)) ?>" role="img" aria-label="Revenue by month"></div>
    </div>
    <?php endif; ?>
    <div class="ag-panel p-6 <?= $isAdmin ? '' : 'xl:col-span-2' ?>">
        <div class="flex items-baseline justify-between"><h2 class="font-display text-[24px]">Occupancy forecast</h2><p class="text-[12px] text-stone">Next 14 nights, % of sellable rooms</p></div>
        <div class="mt-4 h-[220px]" data-ag-chart="bar" data-format="percent" data-max="100" data-series="<?= e(json_attr($forecast)) ?>" role="img" aria-label="Occupancy forecast for the next fourteen nights"></div>
    </div>
    <div class="ag-panel p-6">
        <div class="flex items-baseline justify-between"><h2 class="font-display text-[24px]">New reservations</h2><p class="text-[12px] text-stone">Last 30 days</p></div>
        <div class="mt-4 h-[220px]" data-ag-chart="bar" data-format="int" data-label-every="7" data-series="<?= e(json_attr($trend)) ?>" role="img" aria-label="Reservations created per day over the last thirty days"></div>
    </div>
</section>

<!-- ============ Movements ============ -->
<section class="mt-8 grid gap-6 xl:grid-cols-2">
    <?php foreach (['arrivals' => ['Arriving today', $arrivals, 'check-in'], 'departures' => ['Departing today', $departures, 'check-out']] as $key => [$title, $list, $act]): ?>
    <div class="ag-panel">
        <div class="flex items-center justify-between border-b border-line px-6 py-4">
            <h2 class="font-display text-[24px]"><?= e($title) ?></h2>
            <a class="ag-link text-[13px] text-stone" href="<?= e(url('admin/bookings.php', ['view' => $key])) ?>">Open in ledger</a>
        </div>
        <?php if (!$list): ?>
            <p class="px-6 py-10 text-center text-[14px] text-stone">No <?= $key ?> scheduled for today.</p>
        <?php else: ?>
        <ul class="divide-y divide-line">
            <?php foreach ($list as $r): ?>
            <li class="flex flex-wrap items-center gap-4 px-6 py-4">
                <div class="min-w-[150px] flex-1">
                    <p class="font-medium"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></p>
                    <p class="text-[13px] text-stone">Room <?= e($r['room_numbers']) ?> · <?= e($r['booking_reference']) ?></p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="<?= e(status_badge($r['booking_status'])) ?>"><?= e(label($r['booking_status'])) ?></span>
                    <?php if ($r['balance_due'] > 0): ?><span class="ag-badge ag-badge--warn"><?= e(money($r['balance_due'])) ?> due</span><?php endif; ?>
                    <?php if ($key === 'arrivals' && $r['booking_status'] === 'confirmed'): ?>
                        <?php $ready = !array_diff(explode(',', (string) $r['hk_statuses']), ['clean', 'inspected']); ?>
                        <?php if (!$ready): ?><span class="ag-badge ag-badge--bad">Room not ready</span><?php endif; ?>
                        <button class="ag-btn ag-btn--primary ag-btn--sm" data-ag-action="check-in" data-id="<?= (int) $r['id'] ?>" data-confirm="Check in <?= e($r['first_name'] . ' ' . $r['last_name']) ?> to room <?= e($r['room_numbers']) ?>?">Check in</button>
                    <?php elseif ($key === 'departures' && $r['booking_status'] === 'checked_in'): ?>
                        <button class="ag-btn ag-btn--primary ag-btn--sm" data-ag-action="check-out" data-id="<?= (int) $r['id'] ?>" data-confirm="Check out <?= e($r['first_name'] . ' ' . $r['last_name']) ?>? Room <?= e($r['room_numbers']) ?> will be sent to housekeeping.">Check out</button>
                    <?php endif; ?>
                </div>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</section>

<!-- ============ Activity ============ -->
<section class="ag-panel mt-8">
    <div class="border-b border-line px-6 py-4"><h2 class="font-display text-[24px]">Recent activity</h2></div>
    <?php if (!$activity): ?>
        <p class="px-6 py-10 text-center text-[14px] text-stone">Nothing has happened yet today.</p>
    <?php else: ?>
    <ol class="divide-y divide-line">
        <?php foreach ($activity as $a): ?>
            <li class="flex gap-4 px-6 py-3.5 text-[14px]">
                <span class="w-24 shrink-0 text-[12px] text-stone" title="<?= e(format_datetime($a['created_at'])) ?>"><?= e(time_ago($a['created_at'])) ?></span>
                <span class="flex-1"><?= e($a['description']) ?></span>
                <span class="hidden shrink-0 text-[12px] text-stone sm:inline"><?= e($a['first_name'] ? $a['first_name'] . ' ' . $a['last_name'] : 'System') ?></span>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php endif; ?>
</section>

<?php require dirname(__DIR__) . '/includes/admin_footer.php'; ?>
