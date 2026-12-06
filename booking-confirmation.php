<?php
require __DIR__ . '/config/bootstrap.php';

$user = require_login();
$ref = strtoupper(input_str($_GET, 'ref', 20));
$b = $ref !== '' ? BookingService::findByReference($ref) : null;

// Owner, admin or staff only. Unknown and unauthorised references look the same (no enumeration).
if (!$b || !BookingService::canView($b, $user)) {
    if ($b) {
        ActivityLog::record('security.denied', 'booking', (int) $b['id'], 'Unauthorised attempt to view ' . $b['booking_reference']);
    }
    abort(404, 'We could not find that reservation in your account.');
}

$isOwner = (int) $b['user_id'] === (int) $user['id'];
$cancel = BookingService::cancellationQuote($b);
$pageTitle = 'Reservation ' . $b['booking_reference'];
require __DIR__ . '/includes/header.php';
?>

<div class="bg-white pt-[76px]">
    <div class="mx-auto max-w-[1200px] px-5 pb-16 pt-14 sm:px-8 lg:pt-20">
        <div class="grid gap-12 lg:grid-cols-[1.05fr_1fr] lg:items-center lg:gap-16">
            <div>
                <?php if ($b['booking_status'] === 'confirmed' || $b['booking_status'] === 'checked_in'): ?>
                    <p class="flex items-center gap-2 text-[14px] text-[#4E7360]"><?= icon('check-circle', 'h-5 w-5') ?> Reservation confirmed</p>
                    <h1 class="mt-4 font-display text-[48px] leading-[1] sm:text-[64px]">We'll see you on <?= e(format_date($b['check_in'], 'l, j F')) ?>.</h1>
                <?php elseif ($b['booking_status'] === 'pending'): ?>
                    <p class="flex items-center gap-2 text-[14px] text-[#8E6B26]"><?= icon('clock', 'h-5 w-5') ?> Held until <?= e(format_datetime($b['hold_expires_at'], 'g:i a')) ?></p>
                    <h1 class="mt-4 font-display text-[48px] leading-[1] sm:text-[64px]">Your rooms are held. Complete payment to confirm.</h1>
                <?php elseif ($b['booking_status'] === 'checked_out'): ?>
                    <h1 class="font-display text-[48px] leading-[1] sm:text-[64px]">Thank you for staying with us.</h1>
                <?php else: ?>
                    <p class="text-[14px] text-[#8C4A3C]"><?= e(label($b['booking_status'])) ?></p>
                    <h1 class="mt-4 font-display text-[48px] leading-[1] sm:text-[64px]">This reservation is <?= e(str_replace('_', ' ', $b['booking_status'])) ?>.</h1>
                <?php endif; ?>
                <p class="mt-6 max-w-[48ch] text-[16px] leading-relaxed text-charcoal/75">
                    Show this pass at reception, or simply give your name. We've sent the details to <?= e($b['primary_guest']['email'] ?? $b['user_email']) ?>.
                </p>
                <div class="no-print mt-8 flex flex-wrap gap-3">
                    <?php if ($isOwner && $b['booking_status'] === 'pending' && $b['hold_active']): ?>
                        <form method="post" action="<?= e(url('actions/booking_action.php')) ?>" data-ag-confirm="Pay <?= e(money($b['balance_due'], true)) ?> now? This is a simulated payment." data-ag-loading>
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="pay">
                            <input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
                            <button class="ag-btn ag-btn--brass" type="submit"><?= icon('credit-card', 'h-4 w-4') ?> Pay <?= e(money($b['balance_due'])) ?> (simulated)</button>
                        </form>
                    <?php endif; ?>
                    <button type="button" class="ag-btn ag-btn--primary" data-ag-print><?= icon('printer', 'h-4 w-4') ?> Print receipt</button>
                    <a class="ag-btn ag-btn--ghost" href="<?= e(url($isOwner ? 'my-bookings.php' : 'admin/bookings.php')) ?>"><?= $isOwner ? 'All my stays' : 'Back to the ledger' ?></a>
                </div>
            </div>
            <div class="mx-auto w-full max-w-[520px]">
                <?php require __DIR__ . '/includes/partials/keycard.php'; ?>
            </div>
        </div>
    </div>
</div>

<div class="mx-auto max-w-[1200px] px-5 py-14 sm:px-8">
    <div class="grid gap-10 lg:grid-cols-[1.4fr_1fr]">
        <section class="ag-panel" aria-labelledby="receipt-title">
            <div class="flex flex-wrap items-baseline justify-between gap-3 border-b border-line px-6 py-5 sm:px-8">
                <h2 id="receipt-title" class="font-display text-[28px]">Receipt</h2>
                <p class="text-[13px] text-stone">Issued <?= e(format_datetime($b['created_at'])) ?></p>
            </div>
            <div class="px-6 py-6 sm:px-8">
                <p class="print-only mb-6 font-display text-[28px]">Aurelia Grand — <?= e($b['booking_reference']) ?></p>
                <table class="w-full text-[14px]">
                    <thead class="sr-only"><tr><th>Item</th><th>Amount</th></tr></thead>
                    <tbody class="divide-y divide-line">
                    <?php foreach ($b['rooms'] as $r): ?>
                        <tr>
                            <td class="py-3 pr-4">
                                <span class="block"><?= e($r['type_name']) ?>, room <?= e($r['room_number']) ?></span>
                                <span class="text-[13px] text-stone"><?= e(money($r['nightly_rate'])) ?> × <?= (int) $r['nights'] ?> night<?= (int) $r['nights'] > 1 ? 's' : '' ?></span>
                            </td>
                            <td class="py-3 text-right tabular-nums"><?= e(money($r['line_total'], true)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php foreach ($b['services'] as $s): ?>
                        <tr>
                            <td class="py-3 pr-4"><span class="block"><?= e($s['name']) ?></span><span class="text-[13px] text-stone"><?= e(Pricing::unitLabel($s['pricing_unit'])) ?><?= (int) $s['quantity'] > 1 ? ' × ' . (int) $s['quantity'] : '' ?></span></td>
                            <td class="py-3 text-right tabular-nums"><?= e(money($s['total_price'], true)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <dl class="mt-4 space-y-2 border-t border-line pt-4 text-[14px]">
                    <div class="flex justify-between"><dt class="text-stone">Rooms</dt><dd class="tabular-nums"><?= e(money($b['subtotal'], true)) ?></dd></div>
                    <div class="flex justify-between"><dt class="text-stone">Enhancements</dt><dd class="tabular-nums"><?= e(money($b['services_amount'], true)) ?></dd></div>
                    <?php if ((float) $b['discount_amount'] > 0): ?>
                        <div class="flex justify-between"><dt class="text-stone">Long-stay privilege</dt><dd class="tabular-nums">−<?= e(money($b['discount_amount'], true)) ?></dd></div>
                    <?php endif; ?>
                    <div class="flex justify-between"><dt class="text-stone">VAT</dt><dd class="tabular-nums"><?= e(money($b['tax_amount'], true)) ?></dd></div>
                    <div class="flex items-baseline justify-between border-t border-line pt-3"><dt class="font-display text-[22px]">Total</dt><dd class="ag-numeral text-[28px]"><?= e(money($b['total_amount'], true)) ?></dd></div>
                    <div class="flex justify-between"><dt class="text-stone">Paid</dt><dd class="tabular-nums"><?= e(money($b['net_paid'], true)) ?></dd></div>
                    <?php if ($b['balance_due'] > 0): ?>
                        <div class="flex justify-between font-medium"><dt>Balance due</dt><dd class="tabular-nums"><?= e(money($b['balance_due'], true)) ?></dd></div>
                    <?php endif; ?>
                    <?php if ((float) $b['cancellation_fee'] > 0): ?>
                        <div class="flex justify-between"><dt class="text-stone">Cancellation fee retained</dt><dd class="tabular-nums"><?= e(money($b['cancellation_fee'], true)) ?></dd></div>
                    <?php endif; ?>
                </dl>
                <?php if ($b['payments']): ?>
                    <h3 class="mt-8 text-[13px] font-medium">Payment record</h3>
                    <ul class="mt-2 divide-y divide-line text-[13px]">
                        <?php foreach ($b['payments'] as $p): ?>
                            <li class="flex flex-wrap justify-between gap-2 py-2">
                                <span><?= e($p['payment_type'] === 'refund' ? 'Refund' : 'Payment') ?> <?= e($p['payment_reference']) ?> · <?= e(label($p['payment_method'])) ?></span>
                                <span class="tabular-nums"><?= $p['payment_type'] === 'refund' ? '−' : '' ?><?= e(money($p['amount'], true)) ?> · <?= e(format_datetime($p['transaction_date'], 'j M Y')) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <p class="mt-6 text-[12px] text-stone">Payments in this demonstration are simulated. No card data was collected.</p>
            </div>
        </section>

        <aside class="space-y-6">
            <div class="ag-panel p-6 sm:p-7">
                <h2 class="font-display text-[24px]">Stay details</h2>
                <dl class="mt-4 space-y-3 text-[14px]">
                    <div class="flex justify-between gap-4"><dt class="text-stone">Status</dt><dd><span class="<?= e(status_badge($b['booking_status'])) ?>"><?= e(label($b['booking_status'])) ?></span></dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-stone">Payment</dt><dd><span class="<?= e(status_badge($b['payment_status'])) ?>"><?= e(label($b['payment_status'])) ?></span></dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-stone">Lead guest</dt><dd class="text-right"><?= e($b['primary_guest']['first_name'] . ' ' . $b['primary_guest']['last_name']) ?></dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-stone">Guests</dt><dd><?= (int) $b['adults'] ?> adults, <?= (int) $b['children'] ?> children</dd></div>
                    <?php if ($b['special_requests']): ?>
                        <div><dt class="text-stone">Your requests</dt><dd class="mt-1 leading-relaxed"><?= nl2br(e($b['special_requests'])) ?></dd></div>
                    <?php endif; ?>
                </dl>
            </div>
            <div class="ag-panel p-6 sm:p-7">
                <h2 class="font-display text-[24px]">Contact the hotel</h2>
                <ul class="mt-4 space-y-3 text-[14px]">
                    <li class="flex gap-3"><?= icon('map-pin', 'h-4 w-4 mt-0.5 text-brass-deep') ?><?= e(setting('hotel_address')) ?></li>
                    <li class="flex gap-3"><?= icon('phone', 'h-4 w-4 mt-0.5 text-brass-deep') ?><a class="ag-link" href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) setting('hotel_phone'))) ?>"><?= e(setting('hotel_phone')) ?></a></li>
                    <li class="flex gap-3"><?= icon('mail', 'h-4 w-4 mt-0.5 text-brass-deep') ?><a class="ag-link" href="mailto:<?= e(setting('hotel_email')) ?>"><?= e(setting('hotel_email')) ?></a></li>
                </ul>
            </div>
            <?php if ($isOwner && $cancel['allowed']): ?>
                <div class="no-print text-[14px] text-charcoal/70">
                    <?php if ($cancel['fee'] > 0): ?>
                        Cancelling now incurs a fee of <?= e(money($cancel['fee'], true)) ?>.
                    <?php else: ?>
                        Free cancellation until <?= e(format_datetime($cancel['free_until'])) ?>.
                    <?php endif; ?>
                    <a class="ag-link" href="<?= e(url('my-bookings.php', ['ref' => $b['booking_reference']])) ?>">Manage this reservation</a>
                </div>
            <?php endif; ?>
        </aside>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
