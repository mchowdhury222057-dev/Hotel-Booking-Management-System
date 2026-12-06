<?php
require __DIR__ . '/config/bootstrap.php';

Availability::expireStaleHolds();

$f = [
    'check_in'  => input_date($_GET, 'check_in'),
    'check_out' => input_date($_GET, 'check_out'),
    'adults'    => input_int($_GET, 'adults', 0, 0, 20),
    'children'  => input_int($_GET, 'children', 0, 0, 20),
    'rooms'     => input_int($_GET, 'rooms', 1, 1, Settings::int('max_rooms_per_booking', 4)),
    'price_min' => input_int($_GET, 'price_min', 0, 0),
    'price_max' => input_int($_GET, 'price_max', 0, 0),
    'bed'       => input_str($_GET, 'bed', 60),
    'size_min'  => input_int($_GET, 'size_min', 0, 0, 2000),
    'amenities' => input_int_list($_GET, 'amenities'),
    'sort'      => in_array($_GET['sort'] ?? '', ['price_asc', 'price_desc', 'size_desc'], true) ? $_GET['sort'] : '',
    'only_available' => !empty($_GET['only_available']),
];
$openSlug = input_str($_GET, 'type', 120);

$dateErrors = [];
$hasDates = $f['check_in'] !== null || $f['check_out'] !== null || isset($_GET['check_in']);
if ($hasDates) {
    $dateErrors = Availability::validateStay($f['check_in'], $f['check_out']);
}
$datesValid = $hasDates && !$dateErrors;
$query = $f;
if (!$datesValid) {
    $query['check_in'] = null;
    $query['check_out'] = null;
}
$types = Availability::searchTypes($query);
$nights = $datesValid ? nights_between($f['check_in'], $f['check_out']) : 0;

$amenities = Database::fetchAll('SELECT * FROM amenities ORDER BY name');
$beds = Availability::bedTypes();
$priceBounds = Database::fetch("SELECT MIN(base_price) AS lo, MAX(base_price) AS hi FROM room_types WHERE status = 'active'");
$today = today();
$maxDate = (new DateTimeImmutable('today'))->modify('+' . Settings::int('booking_window_days', 365) . ' days')->format('Y-m-d');
$activeFilters = ($f['price_min'] || $f['price_max'] || $f['bed'] !== '' || $f['size_min'] || $f['amenities'] || $f['adults'] || $f['only_available']);

$bookParams = static function (array $t) use ($f, $datesValid): array {
    $p = ['type' => $t['id']];
    if ($datesValid) {
        $p += ['check_in' => $f['check_in'], 'check_out' => $f['check_out']];
    }
    if ($f['adults']) {
        $p['adults'] = $f['adults'];
    }
    if ($f['children']) {
        $p['children'] = $f['children'];
    }
    if ($f['rooms'] > 1) {
        $p['rooms'] = $f['rooms'];
    }
    return $p;
};

$pageTitle = 'Rooms & suites';
$activeNav = 'rooms';
require __DIR__ . '/includes/header.php';
?>

<section class="border-b border-line bg-white pt-[76px]">
    <div class="mx-auto max-w-[1440px] px-5 pb-12 pt-16 sm:px-8 lg:px-12 lg:pt-24">
        <div class="grid gap-8 lg:grid-cols-12 lg:items-end">
            <h1 class="font-display text-[52px] leading-[.98] sm:text-[76px] lg:col-span-7">Rooms &amp; suites</h1>
            <p class="max-w-[48ch] text-[16px] leading-relaxed text-charcoal/70 lg:col-span-4 lg:col-start-9">
                <?= count(Availability::searchTypes([])) ?> categories across <?= (int) Database::value('SELECT COUNT(*) FROM rooms') ?> rooms. Add your dates to see what is free tonight or on any night in the coming year.
            </p>
        </div>
    </div>
</section>

<div class="mx-auto max-w-[1440px] px-5 py-10 sm:px-8 lg:px-12 lg:py-14">
    <div class="grid gap-10 lg:grid-cols-[300px_1fr] lg:gap-14">

        <!-- ============ Filters ============ -->
        <aside aria-label="Filters">
            <button type="button" class="ag-btn ag-btn--ghost ag-btn--block lg:hidden" data-ag-toggle="#filters" aria-expanded="false" aria-controls="filters">
                <?= icon('sliders', 'h-4 w-4') ?> <?= $activeFilters ? 'Filters applied, edit' : 'Dates & filters' ?>
            </button>
            <form id="filters" method="get" action="<?= e(url('rooms.php')) ?>" class="mt-6 hidden space-y-8 lg:sticky lg:top-24 lg:mt-0 lg:block" data-ag-filters data-min-nights="<?= Settings::int('min_nights', 1) ?>">
                <fieldset class="space-y-4">
                    <legend class="mb-4 font-display text-[24px]">Your stay</legend>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="ag-label" for="f-ci">Arrive</label>
                            <input class="ag-input" type="date" id="f-ci" name="check_in" min="<?= e($today) ?>" max="<?= e($maxDate) ?>" value="<?= e($f['check_in'] ?? '') ?>" <?= isset($dateErrors['check_in']) ? 'aria-invalid="true"' : '' ?>>
                        </div>
                        <div>
                            <label class="ag-label" for="f-co">Depart</label>
                            <input class="ag-input" type="date" id="f-co" name="check_out" min="<?= e($today) ?>" max="<?= e($maxDate) ?>" value="<?= e($f['check_out'] ?? '') ?>" <?= isset($dateErrors['check_out']) ? 'aria-invalid="true"' : '' ?>>
                        </div>
                    </div>
                    <?php foreach ($dateErrors as $err): ?><p class="ag-field-error"><?= e($err) ?></p><?php endforeach; ?>
                    <div class="grid grid-cols-3 gap-3">
                        <div>
                            <label class="ag-label" for="f-ad">Adults</label>
                            <select class="ag-select" id="f-ad" name="adults">
                                <option value="0">Any</option>
                                <?php for ($i = 1; $i <= 8; $i++): ?><option value="<?= $i ?>" <?= $f['adults'] === $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?>
                            </select>
                        </div>
                        <div>
                            <label class="ag-label" for="f-ch">Children</label>
                            <select class="ag-select" id="f-ch" name="children">
                                <?php for ($i = 0; $i <= 6; $i++): ?><option value="<?= $i ?>" <?= $f['children'] === $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?>
                            </select>
                        </div>
                        <div>
                            <label class="ag-label" for="f-rm">Rooms</label>
                            <select class="ag-select" id="f-rm" name="rooms">
                                <?php for ($i = 1; $i <= Settings::int('max_rooms_per_booking', 4); $i++): ?><option value="<?= $i ?>" <?= $f['rooms'] === $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?>
                            </select>
                        </div>
                    </div>
                    <label class="ag-check"><input type="checkbox" name="only_available" value="1" <?= $f['only_available'] ? 'checked' : '' ?>> Only show categories free for my dates</label>
                </fieldset>

                <fieldset class="space-y-4 border-t border-line pt-7">
                    <legend class="mb-4 font-display text-[24px]">Nightly rate</legend>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="ag-label" for="f-pmin">From (<?= e(setting('currency_symbol')) ?>)</label>
                            <input class="ag-input" type="number" inputmode="numeric" min="0" step="500" id="f-pmin" name="price_min" placeholder="<?= (int) $priceBounds['lo'] ?>" value="<?= $f['price_min'] ?: '' ?>">
                        </div>
                        <div>
                            <label class="ag-label" for="f-pmax">To (<?= e(setting('currency_symbol')) ?>)</label>
                            <input class="ag-input" type="number" inputmode="numeric" min="0" step="500" id="f-pmax" name="price_max" placeholder="<?= (int) $priceBounds['hi'] ?>" value="<?= $f['price_max'] ?: '' ?>">
                        </div>
                    </div>
                </fieldset>

                <fieldset class="space-y-4 border-t border-line pt-7">
                    <legend class="mb-4 font-display text-[24px]">Room</legend>
                    <div>
                        <label class="ag-label" for="f-bed">Beds</label>
                        <select class="ag-select" id="f-bed" name="bed">
                            <option value="">Any configuration</option>
                            <?php foreach ($beds as $b): ?><option value="<?= e($b) ?>" <?= $f['bed'] === $b ? 'selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="ag-label" for="f-size">Minimum size</label>
                        <select class="ag-select" id="f-size" name="size_min">
                            <option value="0">Any size</option>
                            <?php foreach ([35, 45, 60, 80, 120] as $s): ?><option value="<?= $s ?>" <?= $f['size_min'] === $s ? 'selected' : '' ?>><?= $s ?> m² or more</option><?php endforeach; ?>
                        </select>
                    </div>
                </fieldset>

                <fieldset class="border-t border-line pt-7">
                    <legend class="mb-4 font-display text-[24px]">Must include</legend>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-1">
                        <?php foreach ($amenities as $a): ?>
                            <label class="ag-check"><input type="checkbox" name="amenities[]" value="<?= (int) $a['id'] ?>" <?= in_array((int) $a['id'], $f['amenities'], true) ? 'checked' : '' ?>> <?= e($a['name']) ?></label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <div class="flex gap-3 border-t border-line pt-7">
                    <button type="submit" class="ag-btn ag-btn--primary flex-1">Show rooms</button>
                    <a href="<?= e(url('rooms.php')) ?>" class="ag-btn ag-btn--ghost">Clear</a>
                </div>
            </form>
        </aside>

        <!-- ============ Results ============ -->
        <section aria-labelledby="results-title">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-line pb-5">
                <h2 id="results-title" class="text-[15px]">
                    <?php if ($datesValid): ?>
                        <span class="font-medium"><?= count($types) ?> categor<?= count($types) === 1 ? 'y' : 'ies' ?></span>
                        <span class="text-stone">for <?= e(format_date($f['check_in'], 'j M')) ?> to <?= e(format_date($f['check_out'], 'j M Y')) ?>, <?= $nights ?> night<?= $nights > 1 ? 's' : '' ?></span>
                    <?php else: ?>
                        <span class="font-medium"><?= count($types) ?> categor<?= count($types) === 1 ? 'y' : 'ies' ?></span>
                        <span class="text-stone">· add dates to check availability</span>
                    <?php endif; ?>
                </h2>
                <form method="get" action="<?= e(url('rooms.php')) ?>" class="flex items-center gap-3" data-ag-autosubmit>
                    <?php foreach ($_GET as $k => $v): if ($k === 'sort' || $k === 'type') { continue; } ?>
                        <?php if (is_array($v)): foreach ($v as $vv): if (!is_scalar($vv)) { continue; } ?><input type="hidden" name="<?= e($k) ?>[]" value="<?= e((string) $vv) ?>"><?php endforeach; elseif (is_scalar($v)): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $v) ?>"><?php endif; ?>
                    <?php endforeach; ?>
                    <label for="sort" class="text-[13px] text-stone">Sort</label>
                    <select id="sort" name="sort" class="ag-select !min-h-[38px] !py-1.5 text-sm">
                        <option value="">Recommended</option>
                        <option value="price_asc" <?= $f['sort'] === 'price_asc' ? 'selected' : '' ?>>Price, low to high</option>
                        <option value="price_desc" <?= $f['sort'] === 'price_desc' ? 'selected' : '' ?>>Price, high to low</option>
                        <option value="size_desc" <?= $f['sort'] === 'size_desc' ? 'selected' : '' ?>>Largest first</option>
                    </select>
                    <noscript><button class="ag-btn ag-btn--ghost ag-btn--sm" type="submit">Apply</button></noscript>
                </form>
            </div>

            <?php if (!$types): ?>
                <div class="py-24 text-center">
                    <p class="font-display text-[36px]">No rooms match these filters</p>
                    <p class="mx-auto mt-3 max-w-[44ch] text-charcoal/70">Try a wider price range, fewer amenities, or different dates. Our reservations team can also hold rooms that aren't bookable online.</p>
                    <div class="mt-8 flex justify-center gap-3">
                        <a class="ag-btn ag-btn--primary" href="<?= e(url('rooms.php')) ?>">Clear all filters</a>
                        <a class="ag-btn ag-btn--ghost" href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) setting('hotel_phone'))) ?>">Call reservations</a>
                    </div>
                </div>
            <?php endif; ?>

            <div class="divide-y divide-line">
                <?php foreach ($types as $t):
                    $avail = $t['available_count'];
                    $soldOut = $avail !== null && $avail < $f['rooms'];
                    $guestsMax = (int) $t['capacity_adults'] + (int) $t['capacity_children'];
                ?>
                <article class="grid gap-6 py-10 md:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)] md:gap-10" id="type-<?= e($t['slug']) ?>">
                    <button type="button" class="ag-frame block aspect-[4/3] w-full text-left" data-ag-open="#drawer-<?= e($t['slug']) ?>" aria-label="View details of <?= e($t['name']) ?>">
                        <img class="ag-zoom <?= $soldOut ? 'grayscale-[60%]' : '' ?>" src="<?= e(asset($t['image'])) ?>" alt="<?= e($t['images'][0]['alt_text'] ?? $t['name']) ?>" loading="lazy">
                    </button>
                    <div class="flex flex-col">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <h3 class="font-display text-[34px] leading-tight sm:text-[40px]"><?= e($t['name']) ?></h3>
                            <?php if ($avail !== null): ?>
                                <?php if ($soldOut): ?>
                                    <span class="ag-badge ag-badge--bad">Fully booked</span>
                                <?php elseif ($avail <= 2): ?>
                                    <span class="ag-badge ag-badge--warn"><?= $avail ?> left for your dates</span>
                                <?php else: ?>
                                    <span class="ag-badge ag-badge--ok"><?= $avail ?> available</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                        <p class="mt-3 max-w-[56ch] text-[15px] leading-relaxed text-charcoal/75"><?= e($t['short_description']) ?></p>

                        <dl class="mt-6 grid grid-cols-3 gap-4 border-y border-line py-4 text-[14px]">
                            <div><dt class="flex items-center gap-1.5 text-[12px] text-stone"><?= icon('maximize', 'h-3.5 w-3.5') ?> Size</dt><dd class="mt-1"><?= (int) $t['size_sqm'] ?> m²</dd></div>
                            <div><dt class="flex items-center gap-1.5 text-[12px] text-stone"><?= icon('users', 'h-3.5 w-3.5') ?> Sleeps</dt><dd class="mt-1"><?= (int) $t['capacity_adults'] ?> adults<?= (int) $t['capacity_children'] ? ' + ' . (int) $t['capacity_children'] . ' child' . ((int) $t['capacity_children'] > 1 ? 'ren' : '') : '' ?></dd></div>
                            <div><dt class="flex items-center gap-1.5 text-[12px] text-stone"><?= icon('bed', 'h-3.5 w-3.5') ?> Beds</dt><dd class="mt-1"><?= e($t['bed_type']) ?></dd></div>
                        </dl>

                        <ul class="mt-5 flex flex-wrap gap-x-5 gap-y-2 text-[13px] text-charcoal/70">
                            <?php foreach (array_slice($t['amenities'], 0, 6) as $a): ?>
                                <li class="flex items-center gap-1.5"><span class="text-brass-deep"><?= icon($a['icon'], 'h-4 w-4') ?></span><?= e($a['name']) ?></li>
                            <?php endforeach; ?>
                            <?php if (count($t['amenities']) > 6): ?><li class="text-stone">+<?= count($t['amenities']) - 6 ?> more</li><?php endif; ?>
                        </ul>

                        <div class="mt-auto flex flex-wrap items-end justify-between gap-5 pt-8">
                            <p>
                                <span class="block text-[12px] text-stone">From, per night</span>
                                <span class="ag-numeral text-[32px] leading-none"><?= e(money($t['base_price'])) ?></span>
                                <?php if ($datesValid): ?><span class="mt-1 block text-[13px] text-stone"><?= e(money($t['base_price'] * $nights * $f['rooms'])) ?> for <?= $nights ?> night<?= $nights > 1 ? 's' : '' ?><?= $f['rooms'] > 1 ? ', ' . $f['rooms'] . ' rooms' : '' ?>, before VAT</span><?php endif; ?>
                            </p>
                            <div class="flex gap-3">
                                <button type="button" class="ag-btn ag-btn--ghost" data-ag-open="#drawer-<?= e($t['slug']) ?>">View details</button>
                                <?php if ($soldOut): ?>
                                    <a class="ag-btn ag-btn--primary" href="#filters" data-ag-focus="#f-ci">Change dates</a>
                                <?php else: ?>
                                    <a class="ag-btn ag-btn--primary" href="<?= e(url('book.php', $bookParams($t))) ?>">Reserve</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </article>

                <!-- Details drawer -->
                <div class="ag-drawer" id="drawer-<?= e($t['slug']) ?>" role="dialog" aria-modal="true" aria-labelledby="drawer-title-<?= e($t['slug']) ?>" hidden <?= $openSlug === $t['slug'] ? 'data-ag-autoopen' : '' ?>>
                    <div class="sticky top-0 z-10 flex items-center justify-between border-b border-line bg-ivory/95 px-6 py-4 backdrop-blur">
                        <p class="text-[13px] text-stone"><?= (int) $t['size_sqm'] ?> m² · <?= e($t['view_type'] ?? '') ?></p>
                        <button type="button" class="ag-icon-btn" data-ag-close aria-label="Close details"><?= icon('x', 'h-5 w-5') ?></button>
                    </div>
                    <div class="grid grid-cols-2 gap-2 p-2">
                        <?php foreach ($t['images'] as $idx => $img): ?>
                            <figure class="ag-frame <?= $idx === 0 ? 'col-span-2 aspect-[16/10]' : 'aspect-square' ?>"><img src="<?= e(asset($img['file_path'])) ?>" alt="<?= e($img['alt_text']) ?>" loading="lazy"></figure>
                        <?php endforeach; ?>
                    </div>
                    <div class="px-6 pb-10 pt-6 sm:px-8">
                        <h2 id="drawer-title-<?= e($t['slug']) ?>" class="font-display text-[40px] leading-tight"><?= e($t['name']) ?></h2>
                        <p class="mt-5 text-[16px] leading-[1.8] text-charcoal/80"><?= e($t['description']) ?></p>
                        <dl class="mt-8 grid grid-cols-2 gap-5 border-y border-line py-6 text-[14px]">
                            <div><dt class="text-stone">Size</dt><dd class="mt-1"><?= (int) $t['size_sqm'] ?> m²</dd></div>
                            <div><dt class="text-stone">Beds</dt><dd class="mt-1"><?= e($t['bed_type']) ?></dd></div>
                            <div><dt class="text-stone">Maximum occupancy</dt><dd class="mt-1"><?= (int) $t['capacity_adults'] ?> adults, <?= (int) $t['capacity_children'] ?> children (<?= $guestsMax ?> total)</dd></div>
                            <div><dt class="text-stone">Outlook</dt><dd class="mt-1"><?= e($t['view_type'] ?? '—') ?></dd></div>
                        </dl>
                        <h3 class="mt-8 font-display text-[24px]">In the room</h3>
                        <ul class="mt-4 grid grid-cols-2 gap-3 text-[14px]">
                            <?php foreach ($t['amenities'] as $a): ?>
                                <li class="flex items-center gap-2"><span class="text-brass-deep"><?= icon($a['icon'], 'h-4 w-4') ?></span><?= e($a['name']) ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <div class="mt-10 flex flex-wrap items-center justify-between gap-4 border-t border-line pt-6">
                            <p><span class="text-[13px] text-stone">From</span> <span class="ag-numeral text-[30px]"><?= e(money($t['base_price'])) ?></span> <span class="text-[13px] text-stone">per night</span></p>
                            <?php if (!$soldOut): ?>
                                <a class="ag-btn ag-btn--primary" href="<?= e(url('book.php', $bookParams($t))) ?>">Reserve <?= e($t['name']) ?></a>
                            <?php else: ?>
                                <span class="text-sm text-stone">Fully booked for your dates</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
