<?php
require __DIR__ . '/config/bootstrap.php';

$user = require_login();
Availability::expireStaleHolds();

$maxRooms = Settings::int('max_rooms_per_booking', 4);
$prefill = [
    'check_in'  => input_date($_GET, 'check_in') ?? today(),
    'check_out' => input_date($_GET, 'check_out') ?? (new DateTimeImmutable('+2 days'))->format('Y-m-d'),
    'adults'    => input_int($_GET, 'adults', 2, 1, 20),
    'children'  => input_int($_GET, 'children', 0, 0, 20),
    'rooms'     => input_int($_GET, 'rooms', 1, 1, $maxRooms),
    'type'      => input_int($_GET, 'type', 0, 0),
];
if ($prefill['check_in'] < today()) {
    $prefill['check_in'] = today();
}
if ($prefill['check_out'] <= $prefill['check_in']) {
    $prefill['check_out'] = (new DateTimeImmutable($prefill['check_in']))->modify('+1 day')->format('Y-m-d');
}

$services = Database::fetchAll('SELECT id, name, description, price, pricing_unit, icon FROM services WHERE is_active = 1 ORDER BY sort_order');
foreach ($services as &$s) {
    $s['price'] = (float) $s['price'];
    $s['unit_label'] = Pricing::unitLabel($s['pricing_unit']);
    $s['icon_svg'] = icon($s['icon'], 'h-5 w-5');
}
unset($s);

$config = [
    'prefill'    => $prefill,
    'services'   => $services,
    'minNights'  => Settings::int('min_nights', 1),
    'maxNights'  => Settings::int('max_nights', 30),
    'maxRooms'   => $maxRooms,
    'holdMinutes'=> Settings::int('pending_hold_minutes', 30),
    'currency'   => (string) setting('currency_symbol', '৳'),
    'endpoints'  => [
        'action' => url('actions/booking_action.php'),
    ],
    'guest' => [
        'first_name' => $user['first_name'],
        'last_name'  => $user['last_name'],
        'email'      => $user['email'],
        'phone'      => $user['phone'],
    ],
];

$today = today();
$maxDate = (new DateTimeImmutable('today'))->modify('+' . Settings::int('booking_window_days', 365) . ' days')->format('Y-m-d');
$steps = ['Your stay', 'Rooms', 'Room numbers', 'Guests', 'Enhancements', 'Review'];

$pageTitle = 'Reserve a stay';
require __DIR__ . '/includes/header.php';
?>
<script type="application/json" id="ag-book-config"><?= json_attr($config) ?></script>

<div class="bg-white pt-[76px]">
    <div class="mx-auto max-w-[1440px] px-5 pt-12 sm:px-8 lg:px-12 lg:pt-16">
        <h1 class="font-display text-[46px] leading-none sm:text-[64px]">Reserve a stay</h1>
        <ol class="ag-steps mt-10 flex gap-6 overflow-x-auto border-b border-line pb-5" data-ag-stepper aria-label="Reservation steps">
            <?php foreach ($steps as $i => $s): ?>
                <li class="ag-step <?= $i === 0 ? 'is-current' : '' ?>" data-step-label="<?= $i ?>" <?= $i === 0 ? 'aria-current="step"' : '' ?>><i><?= $i + 1 ?></i><?= e($s) ?></li>
            <?php endforeach; ?>
        </ol>
    </div>
</div>

<noscript>
    <div class="mx-auto max-w-3xl px-5 py-10"><p class="ag-panel p-6">Online reservations need JavaScript to check live availability. Please enable it, or call us on <?= e(setting('hotel_phone')) ?>.</p></div>
</noscript>

<div class="mx-auto max-w-[1440px] px-5 py-10 sm:px-8 lg:px-12 lg:py-14" data-ag-booking>
    <div class="grid gap-10 lg:grid-cols-[minmax(0,1fr)_380px] lg:gap-14">
        <form method="post" action="<?= e(url('actions/booking_action.php')) ?>" novalidate data-ag-book-form>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">

            <!-- ============ Step 1: dates & guests ============ -->
            <section data-step="0" aria-labelledby="st0">
                <h2 id="st0" class="font-display text-[34px]">When are you staying?</h2>
                <p class="mt-2 text-stone">Minimum stay <?= Settings::int('min_nights', 1) ?> night. Check-in from <?= e(setting('check_in_time')) ?>, check-out by <?= e(setting('check_out_time')) ?>.</p>
                <div class="mt-8 grid gap-5 sm:grid-cols-2">
                    <div>
                        <label class="ag-label" for="b-ci">Arrive</label>
                        <input class="ag-input" type="date" id="b-ci" name="check_in" min="<?= e($today) ?>" max="<?= e($maxDate) ?>" value="<?= e($prefill['check_in']) ?>" required>
                        <p class="ag-field-error hidden" data-error-for="check_in"></p>
                    </div>
                    <div>
                        <label class="ag-label" for="b-co">Depart</label>
                        <input class="ag-input" type="date" id="b-co" name="check_out" min="<?= e($today) ?>" max="<?= e($maxDate) ?>" value="<?= e($prefill['check_out']) ?>" required>
                        <p class="ag-field-error hidden" data-error-for="check_out"></p>
                    </div>
                </div>
                <div class="mt-5 grid grid-cols-3 gap-5 sm:max-w-xl">
                    <div>
                        <span class="ag-label" id="b-ad-l">Adults</span>
                        <div class="ag-counter" data-ag-counter data-min="1" data-max="16">
                            <button type="button" data-step="-1" aria-label="Fewer adults"><?= icon('minus', 'h-4 w-4') ?></button>
                            <input type="text" inputmode="numeric" name="adults" value="<?= $prefill['adults'] ?>" aria-labelledby="b-ad-l" readonly>
                            <button type="button" data-step="1" aria-label="More adults"><?= icon('plus', 'h-4 w-4') ?></button>
                        </div>
                    </div>
                    <div>
                        <span class="ag-label" id="b-ch-l">Children</span>
                        <div class="ag-counter" data-ag-counter data-min="0" data-max="10">
                            <button type="button" data-step="-1" aria-label="Fewer children"><?= icon('minus', 'h-4 w-4') ?></button>
                            <input type="text" inputmode="numeric" name="children" value="<?= $prefill['children'] ?>" aria-labelledby="b-ch-l" readonly>
                            <button type="button" data-step="1" aria-label="More children"><?= icon('plus', 'h-4 w-4') ?></button>
                        </div>
                    </div>
                    <div>
                        <span class="ag-label" id="b-rm-l">Rooms</span>
                        <div class="ag-counter" data-ag-counter data-min="1" data-max="<?= $maxRooms ?>">
                            <button type="button" data-step="-1" aria-label="Fewer rooms"><?= icon('minus', 'h-4 w-4') ?></button>
                            <input type="text" inputmode="numeric" name="rooms_wanted" value="<?= $prefill['rooms'] ?>" aria-labelledby="b-rm-l" readonly>
                            <button type="button" data-step="1" aria-label="More rooms"><?= icon('plus', 'h-4 w-4') ?></button>
                        </div>
                    </div>
                </div>
                <p class="ag-field-error hidden" data-step-error></p>
                <div class="mt-10 flex justify-end border-t border-line pt-6">
                    <button type="button" class="ag-btn ag-btn--primary" data-next>Check availability</button>
                </div>
            </section>

            <!-- ============ Step 2: availability & categories ============ -->
            <section data-step="1" hidden aria-labelledby="st1">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2 id="st1" class="font-display text-[34px]">Choose your rooms</h2>
                    <p class="text-[14px] text-stone" data-availability-summary></p>
                </div>
                <p class="mt-2 text-stone">Availability is checked live for your dates. Rooms are only held once you confirm on the last step.</p>
                <div class="mt-8 space-y-4" data-type-list>
                    <div class="ag-skeleton h-40"></div><div class="ag-skeleton h-40"></div>
                </div>
                <p class="ag-field-error hidden" data-step-error></p>
                <div class="mt-10 flex justify-between border-t border-line pt-6">
                    <button type="button" class="ag-btn ag-btn--ghost" data-prev>Back</button>
                    <button type="button" class="ag-btn ag-btn--primary" data-next>Continue to room numbers</button>
                </div>
            </section>

            <!-- ============ Step 3: physical rooms ============ -->
            <section data-step="2" hidden aria-labelledby="st2">
                <h2 id="st2" class="font-display text-[34px]">Pick your room numbers</h2>
                <p class="mt-2 text-stone">Optional. Choose specific rooms, or leave it to us and we'll assign the best available on confirmation.</p>
                <div class="mt-8 space-y-8" data-room-picker></div>
                <p class="ag-field-error hidden" data-step-error></p>
                <div class="mt-10 flex justify-between border-t border-line pt-6">
                    <button type="button" class="ag-btn ag-btn--ghost" data-prev>Back</button>
                    <button type="button" class="ag-btn ag-btn--primary" data-next>Continue to guest details</button>
                </div>
            </section>

            <!-- ============ Step 4: guests ============ -->
            <section data-step="3" hidden aria-labelledby="st3">
                <h2 id="st3" class="font-display text-[34px]">Who is staying?</h2>
                <p class="mt-2 text-stone">The lead guest receives the confirmation and presents ID at check-in.</p>
                <div class="mt-8 grid gap-5 sm:grid-cols-2">
                    <div>
                        <label class="ag-label" for="g-fn">First name</label>
                        <input class="ag-input" id="g-fn" name="guest[first_name]" maxlength="80" autocomplete="given-name" required>
                        <p class="ag-field-error hidden" data-error-for="guest_first_name"></p>
                    </div>
                    <div>
                        <label class="ag-label" for="g-ln">Last name</label>
                        <input class="ag-input" id="g-ln" name="guest[last_name]" maxlength="80" autocomplete="family-name" required>
                        <p class="ag-field-error hidden" data-error-for="guest_last_name"></p>
                    </div>
                    <div>
                        <label class="ag-label" for="g-em">Email</label>
                        <input class="ag-input" id="g-em" type="email" name="guest[email]" maxlength="190" autocomplete="email" required>
                        <p class="ag-field-error hidden" data-error-for="guest_email"></p>
                    </div>
                    <div>
                        <label class="ag-label" for="g-ph">Mobile</label>
                        <input class="ag-input" id="g-ph" type="tel" name="guest[phone]" maxlength="30" autocomplete="tel" required>
                        <p class="ag-field-error hidden" data-error-for="guest_phone"></p>
                    </div>
                </div>
                <div class="mt-10" data-companions-wrap hidden>
                    <h3 class="font-display text-[24px]">Travelling with you <span class="text-[15px] text-stone font-sans">(optional)</span></h3>
                    <div class="mt-4 space-y-3" data-companions></div>
                </div>
                <div class="mt-8">
                    <label class="ag-label" for="g-req">Requests for the team</label>
                    <textarea class="ag-textarea" id="g-req" name="special_requests" maxlength="1000" placeholder="Arrival time, dietary needs, a cot, an occasion we should know about"></textarea>
                </div>
                <p class="ag-field-error hidden" data-step-error></p>
                <div class="mt-10 flex justify-between border-t border-line pt-6">
                    <button type="button" class="ag-btn ag-btn--ghost" data-prev>Back</button>
                    <button type="button" class="ag-btn ag-btn--primary" data-next>Continue to enhancements</button>
                </div>
            </section>

            <!-- ============ Step 5: services ============ -->
            <section data-step="4" hidden aria-labelledby="st4">
                <h2 id="st4" class="font-display text-[34px]">Add to your stay</h2>
                <p class="mt-2 text-stone">Everything here can also be arranged after you arrive.</p>
                <div class="mt-8 grid gap-4 sm:grid-cols-2" data-service-list></div>
                <div class="mt-10 flex justify-between border-t border-line pt-6">
                    <button type="button" class="ag-btn ag-btn--ghost" data-prev>Back</button>
                    <button type="button" class="ag-btn ag-btn--primary" data-next>Review reservation</button>
                </div>
            </section>

            <!-- ============ Step 6: review & confirm ============ -->
            <section data-step="5" hidden aria-labelledby="st5">
                <h2 id="st5" class="font-display text-[34px]">Review and confirm</h2>
                <div class="mt-8 ag-panel divide-y divide-line" data-review></div>

                <fieldset class="mt-10">
                    <legend class="font-display text-[24px]">Payment</legend>
                    <p class="mt-2 text-[14px] text-stone">This is a demonstration system. Payments are simulated and no card details are requested or stored.</p>
                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <label class="ag-option is-selected flex cursor-pointer gap-4 p-5" data-ag-radio-card>
                            <input type="radio" name="payment_option" value="pay_now" class="mt-1 accent-[#172B26]" checked>
                            <span>
                                <span class="block font-medium">Pay now (simulated)</span>
                                <span class="mt-1 block text-[14px] text-charcoal/70">Your reservation is confirmed immediately.</span>
                            </span>
                        </label>
                        <label class="ag-option flex cursor-pointer gap-4 p-5" data-ag-radio-card>
                            <input type="radio" name="payment_option" value="pay_later" class="mt-1 accent-[#172B26]">
                            <span>
                                <span class="block font-medium">Hold for <?= Settings::int('pending_hold_minutes', 30) ?> minutes</span>
                                <span class="mt-1 block text-[14px] text-charcoal/70">We hold the rooms while you pay from My stays. Unpaid holds are released automatically.</span>
                            </span>
                        </label>
                    </div>
                </fieldset>

                <div class="mt-8 border-t border-line pt-6 text-[14px] leading-relaxed text-charcoal/75">
                    <p><strong class="font-medium text-charcoal">Cancellation policy.</strong> Free cancellation until <?= Settings::int('free_cancellation_hours', 48) ?> hours before the <?= e(setting('check_in_time')) ?> check-in time. Later cancellations are charged <?= rtrim(rtrim(number_format(Settings::float('cancellation_fee_percent', 50), 2), '0'), '.') ?>% of the first night. No cancellations after check-in.</p>
                    <label class="ag-check mt-5"><input type="checkbox" name="accept_policy" value="1" required> I have read the cancellation policy and the reservation details above are correct.</label>
                    <p class="ag-field-error hidden" data-error-for="accept_policy"></p>
                </div>
                <p class="ag-field-error hidden" data-step-error></p>
                <div class="mt-10 flex flex-col-reverse gap-3 border-t border-line pt-6 sm:flex-row sm:justify-between">
                    <button type="button" class="ag-btn ag-btn--ghost" data-prev>Back</button>
                    <button type="submit" class="ag-btn ag-btn--brass px-10" data-submit>Confirm reservation</button>
                </div>
            </section>
        </form>

        <!-- ============ Live summary ============ -->
        <aside class="lg:sticky lg:top-24 lg:self-start" aria-label="Price summary">
            <div class="bg-spruce p-7 text-ivory">
                <p class="font-display text-[26px]">Your reservation</p>
                <p class="mt-2 text-[14px] text-ivory/70" data-sum-dates>Choose your dates to begin.</p>
                <div class="mt-6 space-y-3 border-t border-white/10 pt-5 text-[14px]" data-sum-lines>
                    <p class="text-ivory/50">Select rooms to see the price.</p>
                </div>
                <dl class="mt-6 space-y-2 border-t border-white/10 pt-5 text-[14px]" data-sum-totals hidden>
                    <div class="flex justify-between"><dt class="text-ivory/70">Rooms</dt><dd data-t="subtotal"></dd></div>
                    <div class="flex justify-between"><dt class="text-ivory/70">Enhancements</dt><dd data-t="services_amount"></dd></div>
                    <div class="flex justify-between" data-discount-row hidden><dt class="text-champagne" data-t="discount_label"></dt><dd class="text-champagne" data-t="discount_amount"></dd></div>
                    <div class="flex justify-between"><dt class="text-ivory/70">VAT <span data-t="tax_rate"></span>%</dt><dd data-t="tax_amount"></dd></div>
                    <div class="flex items-baseline justify-between border-t border-white/10 pt-4"><dt class="font-display text-[22px]">Total</dt><dd class="ag-numeral text-[32px] text-brass" data-t="total_amount"></dd></div>
                </dl>
                <p class="mt-4 hidden text-[12px] text-ivory/50" data-sum-loading>Updating…</p>
            </div>
            <p class="mt-4 text-[13px] leading-relaxed text-stone">Prices are calculated by our reservation system in <?= e(setting('currency_code')) ?> and include <?= rtrim(rtrim(number_format(Settings::float('tax_rate', 15), 2), '0'), '.') ?>% VAT. Stays of <?= Settings::int('los_discount_nights', 7) ?> nights or more receive <?= rtrim(rtrim(number_format(Settings::float('los_discount_percent', 10), 2), '0'), '.') ?>% off the room rate.</p>
        </aside>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
