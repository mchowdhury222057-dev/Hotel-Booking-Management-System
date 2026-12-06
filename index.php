<?php
require __DIR__ . '/config/bootstrap.php';

$featured = array_values(array_filter(Availability::searchTypes([]), static fn ($t) => (int) $t['is_featured'] === 1));
$allTypes = Availability::searchTypes([]);
$services = Database::fetchAll('SELECT * FROM services WHERE is_active = 1 ORDER BY sort_order');
$roomCount = (int) Database::value('SELECT COUNT(*) FROM rooms');
$floors = (int) Database::value('SELECT COUNT(DISTINCT floor) FROM rooms');
$fromPrice = (float) Database::value("SELECT MIN(base_price) FROM room_types WHERE status = 'active'");
$minNights = Settings::int('min_nights', 1);

$today = today();
$tomorrow = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
$maxDate = (new DateTimeImmutable('today'))->modify('+' . Settings::int('booking_window_days', 365) . ' days')->format('Y-m-d');

$pageTitle = '';
$headerMode = 'transparent';
require __DIR__ . '/includes/header.php';
?>

<!-- ============================== HERO ============================== -->
<section class="relative isolate flex min-h-[100svh] flex-col bg-spruce text-ivory" aria-labelledby="hero-title">
    <img src="<?= e(asset('assets/images/hero.jpg')) ?>" alt="A sculptural timber staircase spiralling through the Aurelia Grand atrium"
         class="absolute inset-0 -z-10 h-full w-full object-cover object-[60%_center]" fetchpriority="high">
    <div class="ag-hero-shade absolute inset-0 -z-10"></div>

    <div class="mx-auto flex w-full max-w-[1440px] flex-1 flex-col justify-end px-5 pb-40 pt-36 sm:px-8 sm:pb-44 lg:px-12 lg:pb-52">
        <p class="ag-reveal ag-reveal-1 ag-eyebrow text-champagne/90">Gulshan, Dhaka · <?= $roomCount ?> rooms &amp; residences</p>
        <h1 id="hero-title" class="ag-reveal ag-reveal-2 ag-display mt-6 max-w-[11ch] text-[64px] sm:text-[96px] lg:text-[132px]">An Art of Staying.</h1>
        <p class="ag-reveal ag-reveal-3 mt-8 max-w-[46ch] text-[17px] leading-relaxed text-ivory/80 sm:text-[18px]">
            Discover a quieter kind of luxury, where architectural elegance meets the warmth of exceptional hospitality.
        </p>
    </div>

    <!-- Reservation search: straddles the hero's lower edge -->
    <div class="ag-reveal ag-reveal-4 relative z-10 mx-auto -mb-[1px] w-full max-w-[1440px] px-0 sm:px-8 lg:px-12">
        <form id="search" action="<?= e(url('rooms.php')) ?>" method="get" novalidate
              class="ag-on-dark grid grid-cols-2 gap-x-4 gap-y-5 bg-spruce px-5 py-6 sm:grid-cols-3 sm:px-8 lg:translate-y-1/2 lg:border lg:border-brass/30 lg:px-9 lg:py-8 xl:grid-cols-[1.2fr_1.2fr_.8fr_.8fr_.8fr_auto] xl:items-end xl:gap-6"
              data-ag-search data-min-nights="<?= $minNights ?>">
            <div class="col-span-1">
                <label class="ag-label" for="s-check-in">Arrive</label>
                <input class="ag-input" type="date" id="s-check-in" name="check_in" min="<?= e($today) ?>" max="<?= e($maxDate) ?>" value="<?= e($today) ?>" required>
            </div>
            <div class="col-span-1">
                <label class="ag-label" for="s-check-out">Depart</label>
                <input class="ag-input" type="date" id="s-check-out" name="check_out" min="<?= e($tomorrow) ?>" max="<?= e($maxDate) ?>" value="<?= e((new DateTimeImmutable('+2 days'))->format('Y-m-d')) ?>" required>
            </div>
            <div>
                <span class="ag-label" id="s-adults-l">Adults</span>
                <div class="ag-counter" data-ag-counter data-min="1" data-max="12">
                    <button type="button" data-step="-1" aria-label="Fewer adults"><?= icon('minus', 'h-4 w-4') ?></button>
                    <input type="text" inputmode="numeric" name="adults" value="2" aria-labelledby="s-adults-l" readonly>
                    <button type="button" data-step="1" aria-label="More adults"><?= icon('plus', 'h-4 w-4') ?></button>
                </div>
            </div>
            <div>
                <span class="ag-label" id="s-children-l">Children</span>
                <div class="ag-counter" data-ag-counter data-min="0" data-max="8">
                    <button type="button" data-step="-1" aria-label="Fewer children"><?= icon('minus', 'h-4 w-4') ?></button>
                    <input type="text" inputmode="numeric" name="children" value="0" aria-labelledby="s-children-l" readonly>
                    <button type="button" data-step="1" aria-label="More children"><?= icon('plus', 'h-4 w-4') ?></button>
                </div>
            </div>
            <div>
                <span class="ag-label" id="s-rooms-l">Rooms</span>
                <div class="ag-counter" data-ag-counter data-min="1" data-max="<?= Settings::int('max_rooms_per_booking', 4) ?>">
                    <button type="button" data-step="-1" aria-label="Fewer rooms"><?= icon('minus', 'h-4 w-4') ?></button>
                    <input type="text" inputmode="numeric" name="rooms" value="1" aria-labelledby="s-rooms-l" readonly>
                    <button type="button" data-step="1" aria-label="More rooms"><?= icon('plus', 'h-4 w-4') ?></button>
                </div>
            </div>
            <div class="col-span-2 sm:col-span-3 xl:col-span-1">
                <button type="submit" class="ag-btn ag-btn--brass ag-btn--block min-h-[48px] px-8">Search availability</button>
            </div>
            <p class="col-span-2 -mt-2 hidden text-[13px] text-[#E7B4A6] sm:col-span-3 xl:col-span-6" data-ag-search-error role="alert"></p>
        </form>
    </div>

    <div class="ag-scroll-cue pointer-events-none absolute bottom-10 right-8 hidden flex-col items-center gap-3 text-[10px] uppercase tracking-[0.3em] text-ivory/60 xl:flex" aria-hidden="true">
        <span></span>
    </div>
</section>

<!-- Live availability results (filled by app.js) -->
<section id="availability" class="hidden scroll-mt-24 bg-white pt-28 pb-20 lg:pt-36" aria-live="polite" data-ag-search-results>
    <div class="mx-auto max-w-[1440px] px-5 sm:px-8 lg:px-12">
        <div class="flex flex-wrap items-end justify-between gap-4 border-b border-line pb-6">
            <div>
                <h2 class="font-display text-[40px] sm:text-[48px]">Available for your dates</h2>
                <p class="mt-2 text-stone" data-ag-search-summary></p>
            </div>
            <a href="<?= e(url('rooms.php')) ?>" class="ag-link text-sm" data-ag-search-more>Refine with filters</a>
        </div>
        <div class="divide-y divide-line" data-ag-search-list></div>
    </div>
</section>

<!-- ============================== INTRODUCTION ============================== -->
<section class="pt-28 pb-24 lg:pt-48 lg:pb-36" aria-labelledby="intro-title">
    <div class="mx-auto grid max-w-[1440px] gap-14 px-5 sm:px-8 lg:grid-cols-12 lg:gap-10 lg:px-12">
        <div class="lg:col-span-7">
            <div class="ag-frame aspect-[4/3] lg:aspect-[16/11]">
                <img class="ag-zoom" src="<?= e(asset('assets/images/lobby.jpg')) ?>" alt="The marble reception hall beneath a cascading brass chandelier" loading="lazy">
            </div>
        </div>
        <div class="flex flex-col justify-center lg:col-span-4 lg:col-start-9">
            <h2 id="intro-title" class="font-display text-[44px] leading-[1.02] sm:text-[56px]">A house of stone, timber and light.</h2>
            <div class="ag-prose mt-8 text-[16px] text-charcoal/80">
                <p>Aurelia Grand occupies a restored lakeside building on Road 54, rebuilt around a timber stair that rises through all <?= $floors ?> floors. Rooms are few by design, so the reception team knows your name before you reach the desk.</p>
                <p>Every room is finished in travertine, oak and linen, with windows that open to the lake or the garden. Nothing is loud, and nothing is left to chance.</p>
            </div>
            <dl class="mt-10 grid grid-cols-[auto_auto_1fr] gap-x-6 border-t border-line pt-6 sm:gap-x-10">
                <div><dt class="text-[12px] text-stone">Rooms</dt><dd class="ag-numeral mt-1 whitespace-nowrap text-[28px] sm:text-[36px]"><?= $roomCount ?></dd></div>
                <div><dt class="text-[12px] text-stone">Categories</dt><dd class="ag-numeral mt-1 whitespace-nowrap text-[28px] sm:text-[36px]"><?= count($allTypes) ?></dd></div>
                <div><dt class="text-[12px] text-stone">Nightly from</dt><dd class="ag-numeral mt-1 whitespace-nowrap text-[28px] sm:text-[36px]"><?= e(money($fromPrice)) ?></dd></div>
            </dl>
        </div>
    </div>
</section>

<!-- ============================== FEATURED SUITES ============================== -->
<section class="bg-white py-24 lg:py-32" aria-labelledby="suites-title">
    <div class="mx-auto max-w-[1440px] px-5 sm:px-8 lg:px-12">
        <div class="flex flex-wrap items-end justify-between gap-6">
            <h2 id="suites-title" class="max-w-[16ch] font-display text-[44px] leading-[1.02] sm:text-[60px]">Suites for unhurried stays</h2>
            <a href="<?= e(url('rooms.php')) ?>" class="ag-btn ag-btn--ghost">View all <?= count($allTypes) ?> room categories</a>
        </div>

        <div class="mt-16 space-y-20 lg:space-y-28">
            <?php foreach ($featured as $i => $t): $flip = $i % 2 === 1; ?>
                <article class="grid items-center gap-8 lg:grid-cols-12 lg:gap-10">
                    <a href="<?= e(url('rooms.php', ['type' => $t['slug']])) ?>" class="ag-frame block aspect-[4/3] lg:col-span-7 <?= $flip ? 'lg:order-2 lg:col-start-6' : '' ?>" aria-label="<?= e($t['name']) ?> details">
                        <img class="ag-zoom" src="<?= e(asset($t['image'])) ?>" alt="<?= e($t['images'][0]['alt_text'] ?? $t['name']) ?>" loading="lazy">
                    </a>
                    <div class="lg:col-span-4 <?= $flip ? 'lg:order-1 lg:col-start-1' : 'lg:col-start-9' ?>">
                        <p class="text-[13px] text-stone"><?= e($t['size_sqm']) ?> m² · <?= e($t['bed_type']) ?> · up to <?= (int) $t['capacity_adults'] + (int) $t['capacity_children'] ?> guests</p>
                        <h3 class="mt-3 font-display text-[36px] leading-tight sm:text-[42px]"><?= e($t['name']) ?></h3>
                        <p class="mt-4 text-[16px] leading-relaxed text-charcoal/75"><?= e($t['short_description']) ?></p>
                        <div class="mt-8 flex flex-wrap items-center gap-x-6 gap-y-4">
                            <p><span class="text-[13px] text-stone">From</span> <span class="ag-numeral text-[28px]"><?= e(money($t['base_price'])) ?></span> <span class="text-[13px] text-stone">per night</span></p>
                            <a class="ag-link text-sm" href="<?= e(url('book.php', ['type' => $t['id']])) ?>">Reserve this suite</a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ============================== EXPERIENCES & AMENITIES ============================== -->
<section id="experiences" class="relative bg-spruce text-ivory scroll-mt-20" aria-labelledby="exp-title">
    <div class="mx-auto grid max-w-[1440px] lg:grid-cols-2">
        <div class="ag-frame aspect-[4/3] lg:aspect-auto lg:min-h-[720px]">
            <img src="<?= e(asset('assets/images/pool.jpg')) ?>" alt="The rooftop pool terrace at dusk" loading="lazy">
        </div>
        <div class="px-5 py-20 sm:px-8 lg:px-16 lg:py-28">
            <h2 id="exp-title" class="font-display text-[44px] leading-[1.02] sm:text-[56px]">Arranged before you ask</h2>
            <p class="mt-6 max-w-[48ch] text-[16px] leading-relaxed text-ivory/70">Add any of these while you reserve, or ask the front desk once you arrive. Prices are per stay unless noted.</p>
            <ul class="mt-12 grid gap-x-10 gap-y-9 sm:grid-cols-2">
                <?php foreach ($services as $s): ?>
                    <li class="border-t border-white/12 pt-5">
                        <div class="flex items-start gap-4">
                            <span class="mt-1 text-brass"><?= icon($s['icon'], 'h-5 w-5') ?></span>
                            <div>
                                <h3 class="font-display text-[24px] leading-tight"><?= e($s['name']) ?></h3>
                                <p class="mt-2 text-[14px] leading-relaxed text-ivory/65"><?= e($s['description']) ?></p>
                                <p class="mt-3 text-[13px] text-champagne"><?= e(money($s['price'])) ?> <?= e(Pricing::unitLabel($s['pricing_unit'])) ?></p>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</section>

<!-- ============================== ARCHITECTURE GALLERY ============================== -->
<section class="py-24 lg:py-36" aria-labelledby="gallery-title">
    <div class="mx-auto max-w-[1440px] px-5 sm:px-8 lg:px-12">
        <div class="grid gap-6 lg:grid-cols-12">
            <div class="lg:col-span-4">
                <h2 id="gallery-title" class="font-display text-[44px] leading-[1.02] sm:text-[56px]">Built to be walked slowly</h2>
                <p class="mt-6 max-w-[40ch] text-[16px] leading-relaxed text-charcoal/75">Stairs you'll want to take, corridors lit like galleries, and a lobby that changes with the light through the day.</p>
            </div>
            <figure class="ag-frame aspect-[16/10] lg:col-span-8">
                <img class="ag-zoom" src="<?= e(asset('assets/images/gallery/stair-above.jpg')) ?>" alt="Looking down the timber spiral stair" loading="lazy">
            </figure>
        </div>
        <div class="mt-6 grid grid-cols-2 gap-6 lg:grid-cols-12">
            <figure class="ag-frame col-span-2 aspect-[16/9] lg:col-span-5 lg:aspect-[4/3]">
                <img class="ag-zoom" src="<?= e(asset('assets/images/gallery/reception.jpg')) ?>" alt="Reception desk in fluted marble with walnut panelling" loading="lazy">
            </figure>
            <figure class="ag-frame aspect-[3/4] lg:col-span-3 lg:aspect-auto">
                <img class="ag-zoom" src="<?= e(asset('assets/images/gallery/corridor.jpg')) ?>" alt="A travertine corridor with a timber-slatted ceiling" loading="lazy">
            </figure>
            <figure class="ag-frame aspect-[3/4] lg:col-span-4 lg:aspect-auto">
                <img class="ag-zoom" src="<?= e(asset('assets/images/gallery/atrium.jpg')) ?>" alt="The double-height atrium lounge" loading="lazy">
            </figure>
        </div>
    </div>
</section>

<!-- ============================== DINING & WELLNESS ============================== -->
<section id="dining" class="scroll-mt-20 bg-white" aria-labelledby="dining-title">
    <div class="mx-auto grid max-w-[1440px] items-center gap-12 px-5 py-24 sm:px-8 lg:grid-cols-12 lg:gap-10 lg:px-12 lg:py-32">
        <div class="lg:col-span-5">
            <h2 id="dining-title" class="font-display text-[44px] leading-[1.02] sm:text-[56px]">Ember, our dining room</h2>
            <div class="ag-prose mt-6 text-[16px] text-charcoal/75">
                <p>Breakfast is cooked to order until eleven. In the evening the kitchen turns to Bengal's rivers and markets: hilsa smoked over mustard wood, slow lamb rezala, mishti doi set in clay.</p>
                <p>The Brass Bar stays open until one, and the chef will serve a private dinner on your terrace with a day's notice.</p>
            </div>
            <dl class="mt-8 grid grid-cols-2 gap-6 border-t border-line pt-6 text-[14px]">
                <div><dt class="text-stone">Breakfast</dt><dd class="mt-1">6:30 to 11:00</dd></div>
                <div><dt class="text-stone">Dinner</dt><dd class="mt-1">18:30 to 23:00</dd></div>
            </dl>
        </div>
        <div class="grid grid-cols-5 gap-6 lg:col-span-6 lg:col-start-7">
            <figure class="ag-frame col-span-3 aspect-[3/4]"><img class="ag-zoom" src="<?= e(asset('assets/images/dining.jpg')) ?>" alt="Ember dining room set for dinner" loading="lazy"></figure>
            <figure class="ag-frame col-span-2 mt-16 aspect-[3/4]"><img class="ag-zoom" src="<?= e(asset('assets/images/bar.jpg')) ?>" alt="The Brass Bar beneath its chandelier" loading="lazy"></figure>
        </div>
    </div>
</section>

<section id="wellness" class="scroll-mt-20" aria-labelledby="wellness-title">
    <div class="mx-auto grid max-w-[1440px] items-center gap-12 px-5 py-24 sm:px-8 lg:grid-cols-12 lg:gap-10 lg:px-12 lg:py-32">
        <div class="grid grid-cols-5 gap-6 lg:col-span-6">
            <figure class="ag-frame col-span-2 mt-20 aspect-[3/4]"><img class="ag-zoom" src="<?= e(asset('assets/images/spa.jpg')) ?>" alt="Aromatic oils and warm towels at the Sanctum Spa" loading="lazy"></figure>
            <figure class="ag-frame col-span-3 aspect-[3/4]"><img class="ag-zoom" src="<?= e(asset('assets/images/wellness.jpg')) ?>" alt="A still infinity pool at first light" loading="lazy"></figure>
        </div>
        <div class="lg:col-span-5 lg:col-start-8">
            <h2 id="wellness-title" class="font-display text-[44px] leading-[1.02] sm:text-[56px]">The Sanctum Spa</h2>
            <div class="ag-prose mt-6 text-[16px] text-charcoal/75">
                <p>Four treatment rooms, a steam room in hammered copper and a heated pool on the roof. Therapists work with oils pressed for us in Sylhet's tea gardens.</p>
                <p>The ninety-minute Aurelia ritual can be added to any reservation. Morning yoga on the roof terrace is complimentary for guests.</p>
            </div>
            <a href="<?= e(url('book.php')) ?>" class="ag-btn ag-btn--primary mt-10">Reserve a stay with the spa ritual</a>
        </div>
    </div>
</section>

<!-- ============================== TESTIMONIALS ============================== -->
<section class="bg-forest py-24 text-ivory lg:py-32" aria-labelledby="voices-title">
    <div class="mx-auto max-w-[1440px] px-5 sm:px-8 lg:px-12">
        <h2 id="voices-title" class="sr-only">What guests say</h2>
        <figure class="mx-auto max-w-4xl text-center">
            <blockquote class="font-display text-[30px] leading-[1.25] sm:text-[42px]">
                “We came for two nights and stayed for six. The staff remembered how we took our tea on the first morning and never asked again.”
            </blockquote>
            <figcaption class="mt-8 text-[14px] text-champagne/80">Ayesha R., Junior Suite, returning guest</figcaption>
        </figure>
        <div class="mt-20 grid gap-10 border-t border-white/10 pt-12 md:grid-cols-2">
            <figure>
                <blockquote class="text-[17px] leading-relaxed text-ivory/80">“A calm I didn't expect in the middle of Gulshan. The terrace room felt like a garden house, and the airport car was waiting before I'd cleared customs.”</blockquote>
                <figcaption class="mt-4 text-[13px] text-champagne/70">James W., Garden Terrace Room</figcaption>
            </figure>
            <figure>
                <blockquote class="text-[17px] leading-relaxed text-ivory/80">“The Penthouse is the best room I've had in South Asia. The butler arranged a dinner on the terrace for our anniversary at a day's notice.”</blockquote>
                <figcaption class="mt-4 text-[13px] text-champagne/70">Sofia L., Grand Penthouse Suite</figcaption>
            </figure>
        </div>
    </div>
</section>

<!-- ============================== LOCATION ============================== -->
<section id="location" class="scroll-mt-20 py-24 lg:py-32" aria-labelledby="loc-title">
    <div class="mx-auto grid max-w-[1440px] gap-14 px-5 sm:px-8 lg:grid-cols-12 lg:gap-10 lg:px-12">
        <div class="lg:col-span-4">
            <h2 id="loc-title" class="font-display text-[44px] leading-[1.02] sm:text-[56px]">Above the lake, near everything</h2>
            <address class="mt-8 text-[16px] not-italic leading-relaxed"><?= e(setting('hotel_address')) ?></address>
            <ul class="mt-8 divide-y divide-line border-y border-line text-[15px]">
                <li class="flex justify-between py-3"><span>Hazrat Shahjalal International Airport</span><span class="text-stone">25 min</span></li>
                <li class="flex justify-between py-3"><span>Gulshan 2 Circle</span><span class="text-stone">4 min walk</span></li>
                <li class="flex justify-between py-3"><span>Banani business district</span><span class="text-stone">10 min</span></li>
                <li class="flex justify-between py-3"><span>Hatirjheel waterfront</span><span class="text-stone">15 min</span></li>
            </ul>
            <a class="ag-btn ag-btn--ghost mt-8" href="https://www.openstreetmap.org/search?query=<?= e(rawurlencode((string) setting('hotel_address'))) ?>" target="_blank" rel="noopener noreferrer">Open in maps</a>
        </div>
        <div class="lg:col-span-7 lg:col-start-6">
            <figure class="relative aspect-[4/3] overflow-hidden bg-spruce" aria-label="Stylised map of Gulshan showing the hotel by the lake">
                <svg viewBox="0 0 800 600" class="h-full w-full" role="img" aria-hidden="true">
                    <rect width="800" height="600" fill="#172B26"/>
                    <path d="M520 0 C 470 120, 560 210, 500 320 S 420 520, 470 600 L 800 600 L 800 0 Z" fill="#203A32"/>
                    <path d="M560 0 C 520 110, 600 210, 540 330 S 470 520, 520 600" fill="none" stroke="#2E4E44" stroke-width="2"/>
                    <g stroke="#2C463F" stroke-width="1.5" fill="none">
                        <path d="M0 140 H 480"/><path d="M0 300 H 470"/><path d="M0 450 H 440"/>
                        <path d="M120 0 V 600"/><path d="M280 0 V 600"/><path d="M400 0 V 600"/>
                        <path d="M0 220 L 480 230"/><path d="M200 0 L 230 600"/>
                    </g>
                    <g stroke="#D4B477" stroke-opacity=".45" stroke-width="3" fill="none"><path d="M0 380 C 150 370, 300 330, 470 300"/><path d="M340 0 C 345 150, 360 260, 400 300"/></g>
                    <circle cx="400" cy="300" r="46" fill="none" stroke="#D4B477" stroke-opacity=".3"/>
                    <circle cx="400" cy="300" r="22" fill="none" stroke="#D4B477" stroke-opacity=".6"/>
                    <circle cx="400" cy="300" r="7" fill="#D4B477"/>
                    <text x="420" y="285" fill="#F5F1E8" font-family="Cormorant Garamond, Georgia, serif" font-size="30">Aurelia Grand</text>
                    <text x="420" y="312" fill="#E8D8B8" fill-opacity=".7" font-family="DM Sans, sans-serif" font-size="13" letter-spacing="3">ROAD 54 · GULSHAN 2</text>
                    <text x="620" y="180" fill="#E8D8B8" fill-opacity=".45" font-family="Cormorant Garamond, Georgia, serif" font-style="italic" font-size="24">Gulshan Lake</text>
                    <text x="40" y="128" fill="#89877F" font-family="DM Sans, sans-serif" font-size="12" letter-spacing="2">GULSHAN AVENUE</text>
                    <text x="40" y="440" fill="#89877F" font-family="DM Sans, sans-serif" font-size="12" letter-spacing="2">TO BANANI</text>
                </svg>
            </figure>
        </div>
    </div>
</section>

<!-- ============================== NEWSLETTER ============================== -->
<section class="border-t border-line bg-white py-20" aria-labelledby="news-title">
    <div class="mx-auto grid max-w-[1440px] items-end gap-8 px-5 sm:px-8 lg:grid-cols-12 lg:px-12">
        <div class="lg:col-span-6">
            <h2 id="news-title" class="font-display text-[36px] leading-tight sm:text-[44px]">Letters from Aurelia</h2>
            <p class="mt-3 max-w-[50ch] text-[15px] text-charcoal/70">Four letters a year about seasonal menus, new suites and quiet weekends. Unsubscribe from any letter.</p>
        </div>
        <form class="flex flex-col gap-3 sm:flex-row lg:col-span-5 lg:col-start-8" method="post" action="<?= e(url('actions/booking_action.php')) ?>" data-ag-ajax-form data-reset-on-success>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="subscribe">
            <label class="sr-only" for="news-email">Email address</label>
            <input class="ag-input flex-1" type="email" id="news-email" name="email" placeholder="you@example.com" required maxlength="190" autocomplete="email">
            <button class="ag-btn ag-btn--primary" type="submit">Subscribe</button>
        </form>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
