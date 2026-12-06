<?php
require __DIR__ . '/config/bootstrap.php';

$user = require_login();
$bookings = BookingService::forUser((int) $user['id']);

$groups = ['upcoming' => [], 'current' => [], 'past' => [], 'cancelled' => []];
foreach ($bookings as $b) {
    $groups[BookingService::stayCategory($b)][] = $b;
}
// Upcoming: soonest first.
usort($groups['upcoming'], static fn ($a, $b) => strcmp($a['check_in'], $b['check_in']));

$focusRef = strtoupper(input_str($_GET, 'ref', 20));
$defaultTab = $groups['current'] ? 'current' : ($groups['upcoming'] ? 'upcoming' : ($groups['past'] ? 'past' : 'upcoming'));
foreach ($groups as $key => $list) {
    foreach ($list as $b) {
        if ($b['booking_reference'] === $focusRef) {
            $defaultTab = $key;
        }
    }
}
$tabLabels = ['current' => 'In house', 'upcoming' => 'Upcoming', 'past' => 'Past stays', 'cancelled' => 'Cancelled'];
$nextStay = $groups['current'][0] ?? ($groups['upcoming'][0] ?? null);

$pageTitle = 'My stays';
require __DIR__ . '/includes/header.php';
?>

<section class="bg-white pt-[76px]">
    <div class="mx-auto max-w-[1300px] px-5 pb-12 pt-14 sm:px-8 lg:pt-20">
        <div class="grid gap-10 lg:grid-cols-[1fr_440px] lg:items-end">
            <div>
                <p class="text-[14px] text-stone">Signed in as <?= e($user['email']) ?></p>
                <h1 class="mt-3 font-display text-[52px] leading-[.98] sm:text-[72px]">Welcome back, <?= e($user['first_name']) ?>.</h1>
                <p class="mt-5 max-w-[52ch] text-[16px] text-charcoal/70">
                    <?php if ($nextStay): ?>
                        <?php if (BookingService::stayCategory($nextStay) === 'current'): ?>
                            You're with us until <?= e(format_date($nextStay['check_out'], 'l j F')) ?>. Dial 0 from your room for anything at all.
                        <?php else: ?>
                            Your next stay begins <?= e(format_date($nextStay['check_in'], 'l j F')) ?>, in <?= max(0, nights_between(today(), $nextStay['check_in'])) ?> day<?= nights_between(today(), $nextStay['check_in']) === 1 ? '' : 's' ?>.
                        <?php endif; ?>
                    <?php else: ?>
                        You have no upcoming stays. When you're ready, we'll have the room prepared.
                    <?php endif; ?>
                </p>
            </div>
            <?php if ($nextStay): $b = $nextStay; $compact = true; ?>
                <div><?php require __DIR__ . '/includes/partials/keycard.php'; ?></div>
            <?php endif; ?>
        </div>
    </div>
</section>

<div class="mx-auto max-w-[1300px] px-5 py-12 sm:px-8" data-ag-tabs>
    <div class="ag-tabs" role="tablist" aria-label="Stays">
        <?php foreach ($tabLabels as $key => $text): ?>
            <button type="button" class="ag-tab" role="tab" id="tab-<?= $key ?>" aria-controls="panel-<?= $key ?>" aria-selected="<?= $key === $defaultTab ? 'true' : 'false' ?>" tabindex="<?= $key === $defaultTab ? '0' : '-1' ?>">
                <?= e($text) ?><span><?= count($groups[$key]) ?></span>
            </button>
        <?php endforeach; ?>
    </div>

    <?php foreach ($tabLabels as $key => $text): ?>
        <div role="tabpanel" id="panel-<?= $key ?>" aria-labelledby="tab-<?= $key ?>" <?= $key === $defaultTab ? '' : 'hidden' ?>>
            <?php if (!$groups[$key]): ?>
                <div class="py-20 text-center">
                    <p class="font-display text-[32px]">
                        <?= e([
                            'current' => 'You are not staying with us right now',
                            'upcoming' => 'No upcoming stays yet',
                            'past' => 'Your past stays will appear here',
                            'cancelled' => 'Nothing cancelled',
                        ][$key]) ?>
                    </p>
                    <?php if ($key === 'upcoming' || $key === 'current'): ?>
                        <a href="<?= e(url('book.php')) ?>" class="ag-btn ag-btn--primary mt-8">Reserve a stay</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="divide-y divide-line">
            <?php foreach ($groups[$key] as $b):
                $q = BookingService::cancellationQuote($b);
                $img = $b['rooms'][0]['image'] ?? 'assets/images/lobby.jpg';
                $isFocus = $b['booking_reference'] === $focusRef;
            ?>
                <article class="grid gap-6 py-8 md:grid-cols-[220px_1fr_auto] md:items-center <?= $isFocus ? 'bg-champagne/25 -mx-4 px-4' : '' ?>" id="b-<?= e($b['booking_reference']) ?>">
                    <div class="ag-frame aspect-[4/3]"><img src="<?= e(asset($img)) ?>" alt="" loading="lazy"></div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="<?= e(status_badge($b['booking_status'])) ?>"><?= e(label($b['booking_status'])) ?></span>
                            <span class="<?= e(status_badge($b['payment_status'])) ?>"><?= e(label($b['payment_status'])) ?></span>
                        </div>
                        <h2 class="mt-3 font-display text-[30px] leading-tight"><?= e(format_date($b['check_in'], 'j M')) ?> – <?= e(format_date($b['check_out'], 'j M Y')) ?></h2>
                        <p class="mt-1 text-[14px] text-charcoal/70">
                            <?= e(implode(' + ', array_unique(array_column($b['rooms'], 'type_name')))) ?>, room <?= e(implode(', ', array_column($b['rooms'], 'room_number'))) ?>
                            · <?= (int) $b['nights'] ?> night<?= (int) $b['nights'] > 1 ? 's' : '' ?> · <?= (int) $b['adults'] + (int) $b['children'] ?> guest<?= ((int) $b['adults'] + (int) $b['children']) > 1 ? 's' : '' ?>
                        </p>
                        <p class="mt-1 text-[13px] text-stone"><?= e($b['booking_reference']) ?> · <?= e(money($b['total_amount'], true)) ?><?= $b['balance_due'] > 0 ? ' · ' . e(money($b['balance_due'], true)) . ' due' : '' ?></p>
                        <?php if ($b['booking_status'] === 'pending' && $b['hold_active']): ?>
                            <p class="mt-2 text-[13px] text-[#8E6B26]">Held until <?= e(format_datetime($b['hold_expires_at'], 'g:i a')) ?>. Pay before then to keep the rooms.</p>
                        <?php endif; ?>
                    </div>
                    <div class="flex flex-wrap gap-2 md:flex-col md:items-stretch">
                        <a class="ag-btn ag-btn--ghost ag-btn--sm" href="<?= e(url('booking-confirmation.php', ['ref' => $b['booking_reference']])) ?>"><?= icon('key', 'h-4 w-4') ?> Keycard &amp; receipt</a>
                        <?php if ($b['booking_status'] === 'pending' && $b['hold_active']): ?>
                            <form method="post" action="<?= e(url('actions/booking_action.php')) ?>" data-ag-confirm="Pay <?= e(money($b['balance_due'], true)) ?> now? This is a simulated payment." data-ag-loading>
                                <?= csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
                                <button class="ag-btn ag-btn--brass ag-btn--sm w-full" type="submit">Pay <?= e(money($b['balance_due'])) ?></button>
                            </form>
                        <?php endif; ?>
                        <?php if ($q['allowed']): ?>
                            <button type="button" class="ag-btn ag-btn--danger ag-btn--sm" data-ag-open="#cancel-<?= (int) $b['id'] ?>">Cancel reservation</button>
                        <?php endif; ?>
                    </div>
                </article>

                <?php if ($q['allowed']): ?>
                <div class="ag-modal" id="cancel-<?= (int) $b['id'] ?>" role="dialog" aria-modal="true" aria-labelledby="cancel-t-<?= (int) $b['id'] ?>" hidden>
                    <form method="post" action="<?= e(url('actions/booking_action.php')) ?>" class="p-7" data-ag-loading>
                        <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>">
                        <h2 id="cancel-t-<?= (int) $b['id'] ?>" class="font-display text-[30px] leading-tight">Cancel <?= e($b['booking_reference']) ?>?</h2>
                        <dl class="mt-6 space-y-2 border-y border-line py-4 text-[14px]">
                            <div class="flex justify-between"><dt class="text-stone">Paid so far</dt><dd><?= e(money($q['paid'], true)) ?></dd></div>
                            <div class="flex justify-between"><dt class="text-stone">Cancellation fee</dt><dd><?= e(money($q['fee'], true)) ?></dd></div>
                            <div class="flex justify-between font-medium"><dt>Refund to you</dt><dd><?= e(money($q['refund'], true)) ?></dd></div>
                        </dl>
                        <p class="mt-4 text-[13px] text-charcoal/70">
                            <?php if ($q['fee'] > 0): ?>
                                Free cancellation ended <?= e(format_datetime($q['free_until'])) ?>. The fee is <?= rtrim(rtrim(number_format(Settings::float('cancellation_fee_percent', 50), 2), '0'), '.') ?>% of the first night.
                            <?php else: ?>
                                You're within the free cancellation window, which ends <?= e(format_datetime($q['free_until'])) ?>.
                            <?php endif; ?>
                        </p>
                        <label class="ag-label mt-6" for="reason-<?= (int) $b['id'] ?>">Reason (optional)</label>
                        <input class="ag-input" id="reason-<?= (int) $b['id'] ?>" name="reason" maxlength="255" placeholder="Change of plans">
                        <div class="mt-7 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                            <button type="button" class="ag-btn ag-btn--ghost" data-ag-close>Keep reservation</button>
                            <button type="submit" class="ag-btn ag-btn--danger">Cancel reservation</button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>
            <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
