<?php
/** Public layout footer. Set $hideFooter = true to render only scripts. */
$hideFooter = $hideFooter ?? false;
?>
</main>
<?php if (!$hideFooter): ?>
<footer class="bg-spruce text-ivory">
    <div class="mx-auto max-w-[1440px] px-5 pb-10 pt-20 sm:px-8 lg:px-12">
        <div class="grid gap-14 lg:grid-cols-[1.4fr_1fr_1fr_1fr]">
            <div>
                <p class="font-display text-[44px] leading-none">Aurelia Grand</p>
                <p class="mt-5 max-w-sm text-[15px] leading-relaxed text-ivory/65">Seventeen rooms and residences above the lake in Gulshan. Open all year, with reception attended day and night.</p>
            </div>
            <div>
                <p class="ag-eyebrow text-brass">Visit</p>
                <address class="mt-5 space-y-2 text-[15px] not-italic leading-relaxed text-ivory/75">
                    <span class="block"><?= e(setting('hotel_address')) ?></span>
                </address>
            </div>
            <div>
                <p class="ag-eyebrow text-brass">Reservations</p>
                <ul class="mt-5 space-y-2 text-[15px] text-ivory/75">
                    <li><a class="ag-link" href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) setting('hotel_phone'))) ?>"><?= e(setting('hotel_phone')) ?></a></li>
                    <li><a class="ag-link" href="mailto:<?= e(setting('hotel_email')) ?>"><?= e(setting('hotel_email')) ?></a></li>
                    <li>Check-in from <?= e(setting('check_in_time')) ?>, check-out by <?= e(setting('check_out_time')) ?></li>
                </ul>
            </div>
            <div>
                <p class="ag-eyebrow text-brass">Explore</p>
                <ul class="mt-5 space-y-2 text-[15px] text-ivory/75">
                    <li><a class="ag-link" href="<?= e(url('rooms.php')) ?>">Rooms &amp; suites</a></li>
                    <li><a class="ag-link" href="<?= e(url('book.php')) ?>">Reserve a stay</a></li>
                    <li><a class="ag-link" href="<?= e(url('my-bookings.php')) ?>">Manage a reservation</a></li>
                    <li><a class="ag-link" href="<?= e(url('index.php')) ?>#location">Getting here</a></li>
                </ul>
            </div>
        </div>
        <div class="mt-20 flex flex-col gap-4 border-t border-white/10 pt-6 text-[13px] text-ivory/50 sm:flex-row sm:items-center sm:justify-between">
            <p>© <?= date('Y') ?> Aurelia Grand. A fictional hotel built for demonstration.</p>
            <p>Payments on this site are simulated. No card details are collected.</p>
        </div>
    </div>
</footer>
<?php endif; ?>
<div class="ag-toasts" aria-live="polite" aria-atomic="false" data-ag-toasts></div>
<script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
</body>
</html>
