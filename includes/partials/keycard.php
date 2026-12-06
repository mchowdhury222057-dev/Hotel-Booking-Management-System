<?php
/**
 * The Brass Keycard Pass. Expects $b (hydrated booking from BookingService::find()).
 * Optional $compact (bool) for the smaller version used in lists.
 */
$compact = $compact ?? false;
$g = $b['primary_guest'];
$roomLabel = implode(', ', array_map(static fn ($r) => $r['room_number'], $b['rooms']));
$typeLabel = implode(' + ', array_unique(array_map(static fn ($r) => $r['type_name'], $b['rooms'])));
?>
<div class="ag-keycard <?= $compact ? '!p-5' : '' ?>">
    <div class="flex items-start justify-between gap-4">
        <div>
            <p class="font-display text-[22px] leading-none tracking-[0.04em]">Aurelia Grand</p>
            <p class="mt-1 text-[10px] uppercase tracking-[0.3em] text-champagne/70">Keycard pass</p>
        </div>
        <div class="ag-keycard-chip" aria-hidden="true"></div>
    </div>

    <p class="ag-keycard-ref mt-<?= $compact ? '6' : '10' ?>"><?= e($b['booking_reference']) ?></p>

    <dl class="mt-<?= $compact ? '5' : '8' ?> grid grid-cols-2 gap-x-6 gap-y-5">
        <div class="col-span-2 sm:col-span-1">
            <dt>Guest</dt>
            <dd><?= e($g['first_name'] . ' ' . $g['last_name']) ?></dd>
        </div>
        <div class="col-span-2 sm:col-span-1">
            <dt><?= count($b['rooms']) > 1 ? 'Rooms' : 'Room' ?></dt>
            <dd><?= e($roomLabel) ?> <span class="text-[15px] text-champagne/70"><?= e($typeLabel) ?></span></dd>
        </div>
        <div>
            <dt>Arrive</dt>
            <dd><?= e(format_date($b['check_in'], 'D j M Y')) ?></dd>
        </div>
        <div>
            <dt>Depart</dt>
            <dd><?= e(format_date($b['check_out'], 'D j M Y')) ?></dd>
        </div>
        <?php if (!$compact): ?>
        <div>
            <dt>Guests</dt>
            <dd><?= (int) $b['adults'] ?> adult<?= (int) $b['adults'] > 1 ? 's' : '' ?><?= (int) $b['children'] ? ', ' . (int) $b['children'] . ' child' . ((int) $b['children'] > 1 ? 'ren' : '') : '' ?></dd>
        </div>
        <div>
            <dt>Nights</dt>
            <dd><?= (int) $b['nights'] ?></dd>
        </div>
        <?php endif; ?>
    </dl>

    <div class="mt-<?= $compact ? '5' : '8' ?> flex items-center justify-between border-t border-brass/25 pt-4 text-[11px] uppercase tracking-[0.2em] text-champagne/75">
        <span><?= e(label($b['booking_status'])) ?></span>
        <span>Check-in from <?= e(setting('check_in_time')) ?></span>
    </div>
</div>
