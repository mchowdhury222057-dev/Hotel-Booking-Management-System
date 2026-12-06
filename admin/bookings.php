<?php
require dirname(__DIR__) . '/config/bootstrap.php';

$adminUser = require_role(['admin', 'staff']);
$isAdmin = $adminUser['role'] === 'admin';
Availability::expireStaleHolds();

$filters = [
    'q'       => input_str($_GET, 'q', 100),
    'status'  => input_str($_GET, 'status', 20),
    'payment' => input_str($_GET, 'payment', 20),
    'from'    => input_date($_GET, 'from') ?? '',
    'to'      => input_date($_GET, 'to') ?? '',
    'view'    => in_array($_GET['view'] ?? '', ['arrivals', 'departures', 'inhouse'], true) ? $_GET['view'] : '',
];
$page = input_int($_GET, 'page', 1, 1, 10000);
$ledger = BookingService::ledger($filters, $adminUser, $page, 15);
$query = array_filter($filters + ['page' => $page > 1 ? $page : null], static fn ($v) => $v !== '' && $v !== null);

// ---- Detail drawer ----
$detail = null;
$detailId = input_int($_GET, 'id', 0);
if ($detailId > 0) {
    $detail = BookingService::find($detailId);
    // Staff may only open bookings that appear in their scoped ledger.
    if ($detail && !$isAdmin) {
        $scoped = (int) $detail['assigned_staff_id'] === (int) $adminUser['staff_id']
            || $detail['check_in'] === today() || $detail['check_out'] === today() || $detail['booking_status'] === 'checked_in';
        if (!$scoped) {
            ActivityLog::record('security.denied', 'booking', $detailId, 'Staff attempted to open an unassigned reservation');
            $detail = null;
            flash('error', 'That reservation is not assigned to you.');
        }
    }
    if ($detail) {
        $detailActions = BookingService::availableActions($detail, $adminUser);
        $cancelQuote = in_array('cancel', $detailActions, true) ? BookingService::cancellationQuote($detail) : null;
        $staffList = $isAdmin ? HousekeepingService::staffOptions() : [];
        $moveOptions = [];
        if ($isAdmin && in_array($detail['booking_status'], ['pending', 'confirmed'], true)) {
            foreach ($detail['rooms'] as $line) {
                $moveOptions[(int) $line['room_id']] = Availability::availableRooms($detail['check_in'], $detail['check_out'], [(int) $line['room_type_id']]);
            }
        }
        $history = ActivityLog::forEntity('booking', $detailId, 20);
    }
}

$views = ['' => 'All reservations', 'arrivals' => 'Arriving today', 'departures' => 'Departing today', 'inhouse' => 'In house'];

$adminActive = 'bookings';
$pageTitle = 'Reservations';
$pageActions = $isAdmin ? '' : '<p class="text-[13px] text-stone">Showing reservations assigned to you and today\'s movements.</p>';
require dirname(__DIR__) . '/includes/admin_header.php';
?>

<nav class="ag-tabs mb-6" aria-label="Ledger views">
    <?php foreach ($views as $key => $text): ?>
        <a class="ag-tab" href="<?= e(url('admin/bookings.php', $key !== '' ? ['view' => $key] : [])) ?>" <?= $filters['view'] === $key ? 'aria-current="page"' : '' ?>><?= e($text) ?></a>
    <?php endforeach; ?>
</nav>

<form method="get" class="ag-panel mb-6 grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr_1fr_auto]" role="search">
    <?php if ($filters['view'] !== ''): ?><input type="hidden" name="view" value="<?= e($filters['view']) ?>"><?php endif; ?>
    <div class="sm:col-span-2 lg:col-span-1">
        <label class="ag-label" for="f-q">Search</label>
        <input class="ag-input" id="f-q" name="q" value="<?= e($filters['q']) ?>" placeholder="Reference, guest name or email" maxlength="100">
    </div>
    <div>
        <label class="ag-label" for="f-status">Status</label>
        <select class="ag-select" id="f-status" name="status">
            <option value="">Any status</option>
            <?php foreach (['pending', 'confirmed', 'checked_in', 'checked_out', 'cancelled', 'expired'] as $s): ?>
                <option value="<?= $s ?>" <?= $filters['status'] === $s ? 'selected' : '' ?>><?= e(label($s)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="ag-label" for="f-pay">Payment</label>
        <select class="ag-select" id="f-pay" name="payment">
            <option value="">Any</option>
            <?php foreach (['unpaid', 'partially_paid', 'paid', 'refunded'] as $s): ?>
                <option value="<?= $s ?>" <?= $filters['payment'] === $s ? 'selected' : '' ?>><?= e(label($s)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="ag-label" for="f-from">Staying from</label>
        <input class="ag-input" type="date" id="f-from" name="from" value="<?= e($filters['from']) ?>">
    </div>
    <div>
        <label class="ag-label" for="f-to">Until</label>
        <input class="ag-input" type="date" id="f-to" name="to" value="<?= e($filters['to']) ?>">
    </div>
    <div class="flex items-end gap-2">
        <button class="ag-btn ag-btn--primary" type="submit">Filter</button>
        <?php if (array_filter($filters)): ?><a class="ag-btn ag-btn--ghost" href="<?= e(url('admin/bookings.php')) ?>">Reset</a><?php endif; ?>
    </div>
</form>

<div class="mb-3 flex items-baseline justify-between text-[13px] text-stone">
    <p><?= $ledger['total'] ?> reservation<?= $ledger['total'] === 1 ? '' : 's' ?></p>
    <?php if ($ledger['pages'] > 1): ?><p>Page <?= $ledger['page'] ?> of <?= $ledger['pages'] ?></p><?php endif; ?>
</div>

<?php if (!$ledger['rows']): ?>
    <div class="ag-panel px-6 py-16 text-center">
        <p class="font-display text-[28px]">No reservations match</p>
        <p class="mt-2 text-[14px] text-stone">Try widening the dates or clearing the filters.</p>
    </div>
<?php else: ?>
<div class="ag-panel relative overflow-x-auto">
    <table class="ag-table ag-table--stack w-full md:min-w-[860px]">
        <thead>
            <tr>
                <th scope="col">Reference</th>
                <th scope="col">Guest</th>
                <th scope="col">Stay</th>
                <th scope="col">Rooms</th>
                <th scope="col">Status</th>
                <th scope="col" class="text-right">Total</th>
                <th scope="col"><span class="sr-only">Open</span></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($ledger['rows'] as $r): $href = url('admin/bookings.php', $query + ['id' => $r['id']]); ?>
            <tr class="<?= $detail && (int) $detail['id'] === (int) $r['id'] ? 'is-active' : '' ?>">
                <td data-label="Reference"><a class="whitespace-nowrap font-medium tracking-wide hover:text-brass-deep" href="<?= e($href) ?>"><?= e($r['booking_reference']) ?></a></td>
                <td data-label="Guest">
                    <span class="block"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></span>
                    <span class="block text-[12px] text-stone"><?= e($r['email']) ?></span>
                </td>
                <td data-label="Stay">
                    <span class="block whitespace-nowrap"><?= e(format_date($r['check_in'], 'j M')) ?> – <?= e(format_date($r['check_out'], 'j M Y')) ?></span>
                    <span class="block text-[12px] text-stone"><?= nights_between($r['check_in'], $r['check_out']) ?> night<?= nights_between($r['check_in'], $r['check_out']) === 1 ? '' : 's' ?> · <?= (int) $r['adults'] + (int) $r['children'] ?> guest<?= ((int) $r['adults'] + (int) $r['children']) === 1 ? '' : 's' ?></span>
                </td>
                <td data-label="Rooms">
                    <span class="block"><?= e($r['room_numbers'] ?: '—') ?></span>
                    <span class="block text-[12px] text-stone"><?= e($r['type_names'] ?? '') ?></span>
                </td>
                <td data-label="Status">
                    <span class="<?= e(status_badge($r['booking_status'])) ?>"><?= e(label($r['booking_status'])) ?></span>
                    <span class="<?= e(status_badge($r['payment_status'])) ?> mt-1"><?= e(label($r['payment_status'])) ?></span>
                </td>
                <td data-label="Total" class="whitespace-nowrap md:text-right"><?= e(money($r['total_amount'])) ?></td>
                <td class="md:text-right"><a class="ag-btn ag-btn--ghost ag-btn--sm" href="<?= e($href) ?>">Open</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($ledger['pages'] > 1): ?>
<nav class="mt-6 flex items-center justify-between" aria-label="Pagination">
    <?php $prev = $ledger['page'] - 1; $next = $ledger['page'] + 1; ?>
    <?php if ($prev >= 1): ?>
        <a class="ag-btn ag-btn--ghost ag-btn--sm" href="<?= e(url('admin/bookings.php', array_merge($query, ['page' => $prev]))) ?>"><?= icon('chevron-left', 'h-4 w-4') ?>Newer</a>
    <?php else: ?><span></span><?php endif; ?>
    <?php if ($next <= $ledger['pages']): ?>
        <a class="ag-btn ag-btn--ghost ag-btn--sm" href="<?= e(url('admin/bookings.php', array_merge($query, ['page' => $next]))) ?>">Older<?= icon('chevron-right', 'h-4 w-4') ?></a>
    <?php endif; ?>
</nav>
<?php endif; ?>
<?php endif; ?>

<?php if ($detail): $b = $detail; ?>
<div class="ag-drawer" id="booking-drawer" role="dialog" aria-modal="true" aria-labelledby="bd-title" hidden data-ag-autoopen data-ag-close-href="<?= e(url('admin/bookings.php', $query)) ?>">
    <div class="sticky top-0 z-10 flex items-center justify-between border-b border-line bg-ivory/95 px-6 py-4 backdrop-blur sm:px-8">
        <div>
            <p class="text-[12px] text-stone">Reservation</p>
            <h2 id="bd-title" class="font-display text-[28px] leading-tight"><?= e($b['booking_reference']) ?></h2>
        </div>
        <button type="button" class="ag-icon-btn" data-ag-close aria-label="Close reservation"><?= icon('x', 'h-5 w-5') ?></button>
    </div>

    <div class="space-y-8 px-6 py-6 sm:px-8">
        <div class="flex flex-wrap gap-2">
            <span class="<?= e(status_badge($b['booking_status'])) ?>"><?= e(label($b['booking_status'])) ?></span>
            <span class="<?= e(status_badge($b['payment_status'])) ?>"><?= e(label($b['payment_status'])) ?></span>
            <?php if ($b['hold_active']): ?><span class="ag-badge ag-badge--warn">Hold until <?= e(format_datetime($b['hold_expires_at'], 'g:i a')) ?></span><?php endif; ?>
            <span class="ag-badge ag-badge--muted"><?= e(label($b['source'] ?? 'website')) ?></span>
        </div>

        <!-- Actions -->
        <?php
        $canPayDesk = in_array($b['booking_status'], ['confirmed', 'checked_in', 'checked_out'], true) && $b['balance_due'] > 0;
        $transitionButtons = array_intersect($detailActions, ['confirm', 'check-in', 'check-out']);
        ?>
        <?php if ($transitionButtons || $canPayDesk || $cancelQuote): ?>
        <section class="border border-line bg-white p-5">
            <h3 class="ag-label !mb-3">Front desk</h3>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($transitionButtons as $act): ?>
                    <?php
                    $btnText = ['confirm' => 'Confirm (pay at hotel)', 'check-in' => 'Check in', 'check-out' => 'Check out'][$act];
                    $confirmText = [
                        'confirm' => 'Confirm this reservation without payment? The guest will settle at the hotel.',
                        'check-in' => 'Check in ' . $b['primary_guest']['first_name'] . ' now?',
                        'check-out' => 'Check out ' . $b['primary_guest']['first_name'] . '? The rooms will be sent to housekeeping.',
                    ][$act];
                    ?>
                    <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" data-ag-confirm="<?= e($confirmText) ?>" data-ag-loading>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="<?= e($act) ?>">
                        <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                        <button type="submit" class="ag-btn ag-btn--primary ag-btn--sm"><?= e($btnText) ?></button>
                    </form>
                <?php endforeach; ?>
                <?php if ($cancelQuote && $cancelQuote['allowed']): ?>
                    <button type="button" class="ag-btn ag-btn--danger ag-btn--sm" data-ag-open="#cancel-booking">Cancel reservation</button>
                <?php endif; ?>
            </div>
            <?php if ($b['booking_status'] === 'checked_in' && $b['balance_due'] > 0): ?>
                <p class="mt-3 text-[13px] text-[#8C4A3C]">Settle the balance of <?= e(money($b['balance_due'], true)) ?> before check-out.</p>
            <?php endif; ?>

            <?php if ($canPayDesk): ?>
            <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="mt-5 grid gap-3 border-t border-line pt-5 sm:grid-cols-[1fr_1fr_auto]" data-ag-loading>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="record-payment">
                <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                <div>
                    <label class="ag-label" for="pay-amount">Amount received</label>
                    <input class="ag-input" type="number" step="0.01" min="0.01" max="<?= e(number_format($b['balance_due'], 2, '.', '')) ?>" id="pay-amount" name="amount" value="<?= e(number_format($b['balance_due'], 2, '.', '')) ?>" required>
                </div>
                <div>
                    <label class="ag-label" for="pay-method">Method</label>
                    <select class="ag-select" id="pay-method" name="method">
                        <?php foreach (BookingService::DESK_METHODS as $m): ?><option value="<?= e($m) ?>"><?= e(label($m)) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="flex items-end"><button class="ag-btn ag-btn--brass ag-btn--sm w-full sm:w-auto" type="submit">Record payment</button></div>
            </form>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <!-- Guest -->
        <section>
            <h3 class="ag-label !mb-3">Guest</h3>
            <dl class="grid gap-x-6 gap-y-3 text-[14px] sm:grid-cols-2">
                <div><dt class="text-[12px] text-stone">Lead guest</dt><dd><?= e($b['primary_guest']['first_name'] . ' ' . $b['primary_guest']['last_name']) ?></dd></div>
                <div><dt class="text-[12px] text-stone">Booked by</dt><dd><?= e($b['user_first_name'] . ' ' . $b['user_last_name']) ?></dd></div>
                <div><dt class="text-[12px] text-stone">Email</dt><dd class="break-all"><?= e($b['primary_guest']['email'] ?? $b['user_email']) ?></dd></div>
                <div><dt class="text-[12px] text-stone">Phone</dt><dd><?= e(($b['primary_guest']['phone'] ?? '') ?: ($b['user_phone'] ?? '—')) ?></dd></div>
            </dl>
            <?php if (!empty($b['special_requests'])): ?>
                <p class="mt-4 border-l-2 border-brass bg-white px-4 py-3 text-[14px] italic text-charcoal/80"><?= nl2br(e($b['special_requests'])) ?></p>
            <?php endif; ?>
            <?php if (count($b['guests']) > 1): ?>
                <p class="mt-3 text-[13px] text-stone">Also travelling: <?= e(implode(', ', array_map(static fn ($g) => $g['first_name'] . ' ' . $g['last_name'], array_slice($b['guests'], 1)))) ?></p>
            <?php endif; ?>
        </section>

        <!-- Stay -->
        <section>
            <h3 class="ag-label !mb-3">Stay</h3>
            <div class="grid grid-cols-3 border border-line bg-white text-center">
                <div class="p-4"><p class="text-[12px] text-stone">Arrive</p><p class="font-display text-[22px]"><?= e(format_date($b['check_in'], 'j M')) ?></p><p class="text-[12px] text-stone"><?= e(format_date($b['check_in'], 'D')) ?></p></div>
                <div class="border-x border-line p-4"><p class="text-[12px] text-stone">Nights</p><p class="font-display text-[22px]"><?= (int) $b['nights'] ?></p><p class="text-[12px] text-stone"><?= (int) $b['adults'] ?> adult<?= (int) $b['adults'] === 1 ? '' : 's' ?><?= (int) $b['children'] ? ', ' . (int) $b['children'] . ' child' . ((int) $b['children'] === 1 ? '' : 'ren') : '' ?></p></div>
                <div class="p-4"><p class="text-[12px] text-stone">Depart</p><p class="font-display text-[22px]"><?= e(format_date($b['check_out'], 'j M')) ?></p><p class="text-[12px] text-stone"><?= e(format_date($b['check_out'], 'D')) ?></p></div>
            </div>
            <ul class="mt-4 divide-y divide-line border border-line bg-white">
                <?php foreach ($b['rooms'] as $line): ?>
                <li class="p-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="font-medium">Room <?= e($line['room_number']) ?> · <?= e($line['type_name']) ?></p>
                            <p class="text-[12px] text-stone"><?= e(money($line['nightly_rate'])) ?> × <?= (int) $line['nights'] ?> nights · floor <?= (int) $line['floor'] ?></p>
                        </div>
                        <div class="flex gap-1.5">
                            <span class="<?= e(status_badge($line['operational_status'])) ?>"><?= e(label($line['operational_status'])) ?></span>
                            <span class="<?= e(status_badge($line['housekeeping_status'])) ?>"><?= e(label($line['housekeeping_status'])) ?></span>
                        </div>
                    </div>
                    <?php if (!empty($moveOptions[(int) $line['room_id']])): ?>
                    <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="mt-3 flex flex-wrap items-end gap-2" data-ag-loading>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="reassign-room">
                        <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                        <input type="hidden" name="from_room_id" value="<?= (int) $line['room_id'] ?>">
                        <label class="sr-only" for="move-<?= (int) $line['room_id'] ?>">Move to room</label>
                        <select class="ag-select !min-h-[38px] max-w-[200px] text-sm" id="move-<?= (int) $line['room_id'] ?>" name="to_room_id">
                            <?php foreach ($moveOptions[(int) $line['room_id']] as $opt): ?>
                                <option value="<?= (int) $opt['id'] ?>">Room <?= e($opt['room_number']) ?> (floor <?= (int) $opt['floor'] ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <button class="ag-btn ag-btn--ghost ag-btn--sm" type="submit"><?= icon('swap', 'h-4 w-4') ?>Move</button>
                    </form>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <!-- Folio -->
        <section>
            <h3 class="ag-label !mb-3">Folio</h3>
            <dl class="space-y-2 border border-line bg-white p-5 text-[14px]">
                <div class="flex justify-between"><dt>Rooms</dt><dd><?= e(money($b['subtotal'], true)) ?></dd></div>
                <?php foreach ($b['services'] as $s): ?>
                    <div class="flex justify-between text-charcoal/80"><dt><?= e($s['name']) ?> <span class="text-stone">× <?= (int) $s['quantity'] ?></span></dt><dd><?= e(money($s['total_price'], true)) ?></dd></div>
                <?php endforeach; ?>
                <?php if ((float) $b['discount_amount'] > 0): ?>
                    <div class="flex justify-between text-[#4E7360]"><dt>Long-stay discount</dt><dd>− <?= e(money($b['discount_amount'], true)) ?></dd></div>
                <?php endif; ?>
                <div class="flex justify-between text-charcoal/80"><dt>VAT</dt><dd><?= e(money($b['tax_amount'], true)) ?></dd></div>
                <div class="flex justify-between border-t border-line pt-3 font-medium"><dt>Total</dt><dd><?= e(money($b['total_amount'], true)) ?></dd></div>
                <div class="flex justify-between text-charcoal/80"><dt>Received (net)</dt><dd><?= e(money($b['net_paid'], true)) ?></dd></div>
                <?php if ((float) $b['cancellation_fee'] > 0): ?>
                    <div class="flex justify-between text-charcoal/80"><dt>Cancellation fee retained</dt><dd><?= e(money($b['cancellation_fee'], true)) ?></dd></div>
                <?php endif; ?>
                <div class="flex justify-between font-medium <?= $b['balance_due'] > 0 ? 'text-[#8C4A3C]' : '' ?>"><dt>Balance due</dt><dd><?= e(money($b['balance_due'], true)) ?></dd></div>
            </dl>
            <?php if ($b['payments']): ?>
            <ul class="mt-3 divide-y divide-line border border-line bg-white text-[13px]">
                <?php foreach ($b['payments'] as $p): ?>
                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                    <span>
                        <span class="block font-medium"><?= $p['payment_type'] === 'refund' ? 'Refund' : 'Payment' ?> · <?= e(label($p['payment_method'])) ?></span>
                        <span class="block text-stone"><?= e($p['payment_reference']) ?> · <?= e(format_datetime($p['transaction_date'])) ?><?= $p['recorder_first_name'] ? ' · ' . e($p['recorder_first_name']) : '' ?></span>
                    </span>
                    <span class="<?= $p['payment_type'] === 'refund' ? 'text-[#8C4A3C]' : '' ?>"><?= $p['payment_type'] === 'refund' ? '− ' : '' ?><?= e(money($p['amount'], true)) ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
            <p class="mt-2 text-[12px] text-stone">Online payments are simulated in this installation. No card data is collected or stored.</p>
        </section>

        <?php if ($isAdmin): ?>
        <section>
            <h3 class="ag-label !mb-3">Assigned host</h3>
            <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="flex flex-wrap items-end gap-2" data-ag-loading>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="assign-staff">
                <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                <label class="sr-only" for="assign-staff">Assigned staff member</label>
                <select class="ag-select max-w-[280px]" id="assign-staff" name="staff_id">
                    <option value="0">Nobody</option>
                    <?php foreach ($staffList as $s): ?>
                        <option value="<?= (int) $s['id'] ?>" <?= (int) $b['assigned_staff_id'] === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['first_name'] . ' ' . $s['last_name'] . ' — ' . $s['position']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="ag-btn ag-btn--ghost ag-btn--sm" type="submit">Save</button>
            </form>
        </section>
        <?php endif; ?>

        <?php if ($b['booking_status'] === 'cancelled' && !empty($b['cancellation_reason'])): ?>
            <p class="text-[14px] text-stone">Cancellation reason: <?= e($b['cancellation_reason']) ?></p>
        <?php endif; ?>

        <section>
            <h3 class="ag-label !mb-3">History</h3>
            <?php if (!$history): ?>
                <p class="text-[14px] text-stone">No recorded changes yet.</p>
            <?php else: ?>
            <ol class="space-y-3 border-l border-line pl-5 text-[13px]">
                <?php foreach ($history as $h): ?>
                    <li class="relative"><span class="absolute -left-[23px] top-1.5 h-[7px] w-[7px] rounded-full bg-brass"></span>
                        <p><?= e($h['description']) ?></p>
                        <p class="text-stone"><?= e(format_datetime($h['created_at'])) ?> · <?= e($h['first_name'] ? $h['first_name'] . ' ' . $h['last_name'] : 'System') ?></p>
                    </li>
                <?php endforeach; ?>
            </ol>
            <?php endif; ?>
        </section>

        <a class="ag-link inline-flex items-center gap-2 text-[14px]" href="<?= e(url('booking-confirmation.php', ['ref' => $b['booking_reference']])) ?>"><?= icon('printer', 'h-4 w-4') ?>Open printable confirmation</a>
    </div>
</div>

<?php if ($cancelQuote && $cancelQuote['allowed']): ?>
<div class="ag-modal" id="cancel-booking" role="dialog" aria-modal="true" aria-labelledby="cb-title" hidden>
    <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="p-7" data-ag-loading>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="cancel">
        <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
        <h2 id="cb-title" class="font-display text-[30px] leading-tight">Cancel <?= e($b['booking_reference']) ?>?</h2>
        <dl class="mt-5 space-y-2 border-y border-line py-4 text-[14px]">
            <div class="flex justify-between"><dt>Received so far</dt><dd><?= e(money($cancelQuote['paid'], true)) ?></dd></div>
            <div class="flex justify-between"><dt>Policy fee</dt><dd><?= e(money($cancelQuote['fee'], true)) ?></dd></div>
            <div class="flex justify-between font-medium"><dt>Refund to guest</dt><dd><?= e(money($cancelQuote['refund'], true)) ?></dd></div>
        </dl>
        <?php if ($cancelQuote['fee'] > 0): ?>
            <label class="ag-check mt-4"><input type="checkbox" name="waive_fee" value="1"><span>Waive the cancellation fee (refund everything received)</span></label>
        <?php endif; ?>
        <label class="ag-label mt-5" for="cb-reason">Reason (kept on the record)</label>
        <textarea class="ag-textarea" id="cb-reason" name="reason" rows="2" maxlength="255" placeholder="e.g. Guest called to cancel"></textarea>
        <div class="mt-6 flex flex-wrap justify-end gap-2">
            <button type="button" class="ag-btn ag-btn--ghost" data-ag-close>Keep reservation</button>
            <button type="submit" class="ag-btn ag-btn--danger">Cancel reservation</button>
        </div>
    </form>
</div>
<?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/includes/admin_footer.php'; ?>
