<?php
require dirname(__DIR__) . '/config/bootstrap.php';

$adminUser = require_role(['admin']);
Availability::expireStaleHolds();

$tab = in_array($_GET['tab'] ?? '', ['matrix', 'categories', 'rooms'], true) ? $_GET['tab'] : 'matrix';
$matrix = RoomService::matrix();
$types = RoomService::types();
$amenities = RoomService::amenities();

$counts = array_fill_keys(['available', 'reserved', 'occupied', 'maintenance', 'out_of_service'], 0);
$floors = [];
foreach ($matrix as $r) {
    $counts[$r['display_status']]++;
    $floors[(int) $r['floor']][] = $r;
}
ksort($floors);

// Category editor (drawer)
$editType = null;
$editParam = $_GET['edit'] ?? '';
if ($tab === 'categories' && $editParam !== '') {
    if ($editParam === 'new') {
        $editType = ['id' => 0, 'name' => '', 'short_description' => '', 'description' => '', 'base_price' => '', 'capacity_adults' => 2, 'capacity_children' => 0,
                     'size_sqm' => '', 'bed_type' => '', 'view_type' => '', 'is_featured' => 0, 'sort_order' => count($types) + 1, 'status' => 'active', 'amenity_ids' => [], 'images' => []];
    } else {
        foreach ($types as $t) {
            if ((int) $t['id'] === (int) $editParam) {
                $editType = $t;
            }
        }
    }
}
// Room editor (drawer)
$editRoom = null;
$roomParam = $_GET['room'] ?? '';
if ($roomParam === 'new') {
    $editRoom = ['id' => 0, 'room_number' => '', 'room_type_id' => $types[0]['id'] ?? 0, 'floor' => 1, 'notes' => '', 'operational_status' => 'available', 'upcoming' => [], 'history' => []];
} elseif ($roomParam !== '') {
    $editRoom = RoomService::find((int) $roomParam);
}

/** Value for a form field: old input after a failed submit, else the record. */
$val = static function (array $rec, string $key): string {
    $old = old($key, "\0");
    return $old !== "\0" ? $old : (string) ($rec[$key] ?? '');
};

$adminActive = 'rooms';
$pageTitle = 'Rooms';
$pageActions = '<a class="ag-btn ag-btn--ghost ag-btn--sm" href="' . e(url('admin/rooms.php', ['tab' => 'rooms', 'room' => 'new'])) . '">' . icon('plus', 'h-4 w-4') . 'Add room</a>'
    . '<a class="ag-btn ag-btn--primary ag-btn--sm" href="' . e(url('admin/rooms.php', ['tab' => 'categories', 'edit' => 'new'])) . '">' . icon('plus', 'h-4 w-4') . 'New category</a>';
require dirname(__DIR__) . '/includes/admin_header.php';
?>

<nav class="ag-tabs mb-8" aria-label="Rooms sections">
    <?php foreach (['matrix' => ['Room matrix', count($matrix)], 'categories' => ['Categories', count($types)], 'rooms' => ['Physical rooms', count($matrix)]] as $key => [$text, $n]): ?>
        <a class="ag-tab" href="<?= e(url('admin/rooms.php', ['tab' => $key])) ?>" <?= $tab === $key ? 'aria-current="page"' : '' ?>><?= e($text) ?><span><?= $n ?></span></a>
    <?php endforeach; ?>
</nav>

<?php if ($tab === 'matrix'): ?>
<!-- =================== Matrix =================== -->
<div class="mb-6 flex flex-wrap gap-x-6 gap-y-2 text-[13px]" aria-label="Legend">
    <?php foreach ($counts as $status => $n): ?>
        <span class="inline-flex items-center gap-2"><span class="ag-dot ag-dot--<?= e($status) ?>"></span><?= e(label($status)) ?> <span class="text-stone"><?= $n ?></span></span>
    <?php endforeach; ?>
    <span class="ml-auto hidden items-center gap-4 text-stone md:inline-flex">
        Housekeeping:
        <?php foreach (RoomService::HK_STATUSES as $hk): ?><span class="inline-flex items-center gap-1.5"><span class="ag-dot ag-dot--<?= $hk ?>"></span><?= e(label($hk)) ?></span><?php endforeach; ?>
    </span>
</div>

<?php foreach ($floors as $floor => $rooms): ?>
<section class="mb-8" aria-labelledby="floor-<?= $floor ?>">
    <h2 id="floor-<?= $floor ?>" class="mb-3 flex items-baseline gap-3"><span class="font-display text-[26px]">Floor <?= $floor ?></span><span class="font-sans text-[12px] text-stone"><?= count($rooms) ?> room<?= count($rooms) === 1 ? '' : 's' ?></span></h2>
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-6">
        <?php foreach ($rooms as $r): ?>
        <button type="button" class="ag-tile ag-tile--<?= e($r['display_status']) ?>" data-ag-open="#room-<?= (int) $r['id'] ?>" aria-label="Room <?= e($r['room_number']) ?>, <?= e(label($r['display_status'])) ?>">
            <span class="flex items-start justify-between gap-2">
                <span class="font-display text-[30px] leading-none"><?= e($r['room_number']) ?></span>
                <span class="ag-dot ag-dot--<?= e($r['housekeeping_status']) ?> mt-1.5" title="Housekeeping: <?= e(label($r['housekeeping_status'])) ?>"></span>
            </span>
            <span class="mt-3 block">
                <span class="block truncate text-[12px] text-stone"><?= e($r['type_name']) ?></span>
                <span class="block text-[13px] font-medium"><?= e(label($r['display_status'])) ?></span>
                <?php if ($r['current']): ?>
                    <span class="block truncate text-[12px] text-charcoal/70"><?= e($r['current']['first_name'] . ' ' . $r['current']['last_name']) ?> · out <?= e(format_date($r['current']['check_out'], 'j M')) ?></span>
                <?php elseif ($r['next_arrival']): ?>
                    <span class="block text-[12px] text-stone">Next arrival <?= e(format_date($r['next_arrival'], 'j M')) ?></span>
                <?php else: ?>
                    <span class="block text-[12px] text-stone">No upcoming stays</span>
                <?php endif; ?>
            </span>
        </button>

        <div class="ag-modal" id="room-<?= (int) $r['id'] ?>" role="dialog" aria-modal="true" aria-labelledby="room-t-<?= (int) $r['id'] ?>" hidden>
            <div class="p-7">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-[12px] text-stone"><?= e($r['type_name']) ?> · floor <?= (int) $r['floor'] ?></p>
                        <h3 id="room-t-<?= (int) $r['id'] ?>" class="font-display text-[34px] leading-none">Room <?= e($r['room_number']) ?></h3>
                    </div>
                    <button type="button" class="ag-icon-btn" data-ag-close aria-label="Close"><?= icon('x', 'h-5 w-5') ?></button>
                </div>
                <div class="mt-4 flex flex-wrap gap-2">
                    <span class="<?= e(status_badge($r['display_status'])) ?>"><?= e(label($r['display_status'])) ?></span>
                    <span class="<?= e(status_badge($r['housekeeping_status'])) ?>"><?= e(label($r['housekeeping_status'])) ?></span>
                </div>
                <?php if ($r['current']): ?>
                    <p class="mt-4 text-[14px]"><a class="ag-link" href="<?= e(url('admin/bookings.php', ['id' => $r['current']['id']])) ?>"><?= e($r['current']['booking_reference']) ?></a> · <?= e($r['current']['first_name'] . ' ' . $r['current']['last_name']) ?>, <?= e(format_date($r['current']['check_in'], 'j M')) ?> – <?= e(format_date($r['current']['check_out'], 'j M')) ?></p>
                <?php endif; ?>
                <?php if ($r['notes']): ?><p class="mt-3 text-[13px] italic text-stone"><?= e($r['notes']) ?></p><?php endif; ?>

                <?php if ($r['operational_status'] === 'occupied'): ?>
                    <p class="mt-6 border-l-2 border-brass bg-white px-4 py-3 text-[13px]">A guest is checked in. The status changes automatically at check-out.</p>
                <?php else: ?>
                <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="mt-6 space-y-3 border-t border-line pt-5" data-ag-ajax-form data-ag-reload>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update-room-status">
                    <input type="hidden" name="room_id" value="<?= (int) $r['id'] ?>">
                    <fieldset>
                        <legend class="ag-label">Operational status</legend>
                        <div class="mt-1 grid grid-cols-3 gap-2">
                            <?php foreach (RoomService::MANUAL_STATUSES as $s): ?>
                                <label class="ag-option !p-3 text-center text-[13px]"><input class="sr-only" type="radio" name="status" value="<?= $s ?>" <?= $r['operational_status'] === $s ? 'checked' : '' ?>><?= e(label($s)) ?></label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                    <div>
                        <label class="ag-label" for="note-<?= (int) $r['id'] ?>">Note (optional)</label>
                        <input class="ag-input" id="note-<?= (int) $r['id'] ?>" name="note" maxlength="255" placeholder="e.g. Air-conditioning service">
                    </div>
                    <button type="submit" class="ag-btn ag-btn--primary ag-btn--sm">Update status</button>
                </form>
                <?php endif; ?>

                <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="mt-6 border-t border-line pt-5" data-ag-ajax-form data-ag-reload>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update-housekeeping">
                    <input type="hidden" name="room_id" value="<?= (int) $r['id'] ?>">
                    <label class="ag-label" for="hk-<?= (int) $r['id'] ?>">Housekeeping</label>
                    <div class="flex gap-2">
                        <select class="ag-select" id="hk-<?= (int) $r['id'] ?>" name="status">
                            <?php foreach (RoomService::HK_STATUSES as $hk): ?><option value="<?= $hk ?>" <?= $r['housekeeping_status'] === $hk ? 'selected' : '' ?>><?= e(label($hk)) ?></option><?php endforeach; ?>
                        </select>
                        <button type="submit" class="ag-btn ag-btn--ghost ag-btn--sm shrink-0">Save</button>
                    </div>
                </form>
                <a class="ag-link mt-6 inline-block text-[13px]" href="<?= e(url('admin/rooms.php', ['tab' => 'rooms', 'room' => $r['id']])) ?>">Room details and history</a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endforeach; ?>

<?php elseif ($tab === 'categories'): ?>
<!-- =================== Categories =================== -->
<?php if (!$types): ?>
    <div class="ag-panel px-6 py-16 text-center"><p class="font-display text-[28px]">No categories yet</p><a class="ag-btn ag-btn--primary mt-6" href="<?= e(url('admin/rooms.php', ['tab' => 'categories', 'edit' => 'new'])) ?>">Create the first category</a></div>
<?php else: ?>
<div class="space-y-4">
    <?php foreach ($types as $t): $cover = $t['images'][0]['file_path'] ?? null; ?>
    <article class="ag-panel grid gap-0 overflow-hidden md:grid-cols-[220px_1fr]">
        <div class="aspect-[16/10] bg-line md:aspect-auto">
            <?php if ($cover): ?><img src="<?= e(asset($cover)) ?>" alt="" class="h-full w-full object-cover" loading="lazy"><?php endif; ?>
        </div>
        <div class="flex flex-wrap items-start justify-between gap-4 p-5">
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-display text-[26px] leading-tight"><?= e($t['name']) ?></h2>
                    <?php if ($t['status'] === 'inactive'): ?><span class="ag-badge ag-badge--muted">Inactive</span><?php endif; ?>
                    <?php if ($t['is_featured']): ?><span class="ag-badge ag-badge--info">Featured</span><?php endif; ?>
                </div>
                <p class="mt-1 text-[14px] text-charcoal/75"><?= e($t['short_description']) ?></p>
                <p class="mt-3 text-[13px] text-stone"><?= e(money($t['base_price'])) ?> / night · <?= (int) $t['size_sqm'] ?> m² · <?= e($t['bed_type']) ?> · sleeps <?= (int) $t['capacity_adults'] ?><?= (int) $t['capacity_children'] ? ' + ' . (int) $t['capacity_children'] : '' ?> · <?= (int) $t['room_count'] ?> room<?= (int) $t['room_count'] === 1 ? '' : 's' ?> · <?= count($t['images']) ?> photo<?= count($t['images']) === 1 ? '' : 's' ?></p>
            </div>
            <div class="flex gap-2">
                <a class="ag-btn ag-btn--ghost ag-btn--sm" href="<?= e(url('admin/rooms.php', ['tab' => 'categories', 'edit' => $t['id']])) ?>"><?= icon('pencil', 'h-4 w-4') ?>Edit</a>
                <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" data-ag-confirm="Delete the <?= e($t['name']) ?> category? This cannot be undone.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete-type">
                    <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                    <button type="submit" class="ag-btn ag-btn--ghost ag-btn--sm" <?= ((int) $t['room_count'] || (int) $t['booking_count']) ? 'disabled title="Categories with rooms or reservations cannot be deleted. Set it inactive instead."' : '' ?>><?= icon('trash', 'h-4 w-4') ?><span class="sr-only">Delete <?= e($t['name']) ?></span></button>
                </form>
            </div>
        </div>
    </article>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($editType): $isNew = (int) $editType['id'] === 0; $selAmen = old('name', "\0") !== "\0" ? array_map('intval', (array) ($_SESSION['_old_current']['amenities'] ?? [])) : $editType['amenity_ids']; ?>
<div class="ag-drawer" id="type-editor" role="dialog" aria-modal="true" aria-labelledby="te-title" hidden data-ag-autoopen data-ag-close-href="<?= e(url('admin/rooms.php', ['tab' => 'categories'])) ?>">
    <div class="sticky top-0 z-10 flex items-center justify-between border-b border-line bg-ivory/95 px-6 py-4 backdrop-blur sm:px-8">
        <h2 id="te-title" class="font-display text-[28px]"><?= $isNew ? 'New room category' : 'Edit ' . e($editType['name']) ?></h2>
        <button type="button" class="ag-icon-btn" data-ag-close aria-label="Close editor"><?= icon('x', 'h-5 w-5') ?></button>
    </div>
    <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" enctype="multipart/form-data" class="space-y-5 px-6 py-6 sm:px-8" data-ag-validate data-ag-loading novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save-type">
        <input type="hidden" name="id" value="<?= (int) $editType['id'] ?>">
        <div>
            <label class="ag-label" for="t-name">Name</label>
            <input class="ag-input" id="t-name" name="name" value="<?= e($val($editType, 'name')) ?>" required minlength="3" maxlength="100" <?= field_invalid('name') ?>>
            <?= field_error('name') ?>
        </div>
        <div>
            <label class="ag-label" for="t-short">Short description</label>
            <input class="ag-input" id="t-short" name="short_description" value="<?= e($val($editType, 'short_description')) ?>" required maxlength="255" <?= field_invalid('short_description') ?>>
            <?= field_error('short_description') ?>
        </div>
        <div>
            <label class="ag-label" for="t-desc">Description</label>
            <textarea class="ag-textarea" id="t-desc" name="description" rows="5" required minlength="20" maxlength="5000" <?= field_invalid('description') ?>><?= e($val($editType, 'description')) ?></textarea>
            <?= field_error('description') ?>
        </div>
        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label class="ag-label" for="t-price">Nightly rate (<?= e(setting('currency_symbol')) ?>)</label>
                <input class="ag-input" type="number" step="0.01" min="1" id="t-price" name="base_price" value="<?= e($val($editType, 'base_price')) ?>" required <?= field_invalid('base_price') ?>>
                <?= field_error('base_price') ?>
            </div>
            <div>
                <label class="ag-label" for="t-size">Size (m²)</label>
                <input class="ag-input" type="number" min="10" max="2000" id="t-size" name="size_sqm" value="<?= e($val($editType, 'size_sqm')) ?>" required <?= field_invalid('size_sqm') ?>>
                <?= field_error('size_sqm') ?>
            </div>
            <div>
                <label class="ag-label" for="t-sort">Display order</label>
                <input class="ag-input" type="number" min="0" max="999" id="t-sort" name="sort_order" value="<?= e($val($editType, 'sort_order')) ?>">
            </div>
            <div>
                <label class="ag-label" for="t-adults">Adults</label>
                <input class="ag-input" type="number" min="1" max="10" id="t-adults" name="capacity_adults" value="<?= e($val($editType, 'capacity_adults')) ?>" required <?= field_invalid('capacity_adults') ?>>
                <?= field_error('capacity_adults') ?>
            </div>
            <div>
                <label class="ag-label" for="t-children">Children</label>
                <input class="ag-input" type="number" min="0" max="10" id="t-children" name="capacity_children" value="<?= e($val($editType, 'capacity_children')) ?>" required <?= field_invalid('capacity_children') ?>>
                <?= field_error('capacity_children') ?>
            </div>
            <div>
                <label class="ag-label" for="t-status">Status</label>
                <select class="ag-select" id="t-status" name="status">
                    <option value="active" <?= $val($editType, 'status') === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $val($editType, 'status') === 'inactive' ? 'selected' : '' ?>>Inactive (hidden)</option>
                </select>
            </div>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="ag-label" for="t-bed">Bed configuration</label>
                <input class="ag-input" id="t-bed" name="bed_type" value="<?= e($val($editType, 'bed_type')) ?>" required maxlength="60" placeholder="King" <?= field_invalid('bed_type') ?>>
                <?= field_error('bed_type') ?>
            </div>
            <div>
                <label class="ag-label" for="t-view">View</label>
                <input class="ag-input" id="t-view" name="view_type" value="<?= e($val($editType, 'view_type')) ?>" maxlength="60" placeholder="Garden">
            </div>
        </div>
        <label class="ag-check"><input type="checkbox" name="is_featured" value="1" <?= $val($editType, 'is_featured') ? 'checked' : '' ?>><span>Feature on the home page</span></label>

        <fieldset>
            <legend class="ag-label">Amenities</legend>
            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                <?php foreach ($amenities as $a): ?>
                    <label class="ag-check"><input type="checkbox" name="amenities[]" value="<?= (int) $a['id'] ?>" <?= in_array((int) $a['id'], $selAmen, true) ? 'checked' : '' ?>><span><?= e($a['name']) ?></span></label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <div>
            <label class="ag-label" for="t-image"><?= $isNew ? 'Cover photograph' : 'Add a photograph' ?></label>
            <input class="ag-input !py-2" type="file" id="t-image" name="image" accept="image/jpeg,image/png,image/webp" data-ag-max-bytes="<?= (int) app_config('security', 'upload_max_bytes') ?>">
            <p class="ag-help">JPEG, PNG or WebP, up to <?= round(app_config('security', 'upload_max_bytes') / 1048576) ?> MB.</p>
            <label class="ag-label mt-3" for="t-alt">Photograph description</label>
            <input class="ag-input" id="t-alt" name="image_alt" maxlength="255" placeholder="What the photograph shows, for screen readers">
        </div>

        <div class="flex justify-end gap-2 border-t border-line pt-5">
            <button type="button" class="ag-btn ag-btn--ghost" data-ag-close>Cancel</button>
            <button type="submit" class="ag-btn ag-btn--primary"><?= $isNew ? 'Create category' : 'Save changes' ?></button>
        </div>
    </form>

    <?php if (!$isNew && $editType['images']): ?>
    <section class="border-t border-line px-6 py-6 sm:px-8">
        <h3 class="ag-label !mb-3">Photographs</h3>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            <?php foreach ($editType['images'] as $img): ?>
            <figure class="border border-line bg-white">
                <img src="<?= e(asset($img['file_path'])) ?>" alt="<?= e($img['alt_text']) ?>" class="aspect-[4/3] w-full object-cover" loading="lazy">
                <figcaption class="flex items-center justify-between gap-1 p-2">
                    <?php if ($img['is_primary']): ?>
                        <span class="ag-badge ag-badge--info">Cover</span>
                    <?php else: ?>
                        <form method="post" action="<?= e(url('actions/admin_action.php')) ?>">
                            <?= csrf_field() ?><input type="hidden" name="action" value="primary-image"><input type="hidden" name="id" value="<?= (int) $img['id'] ?>">
                            <button class="text-[12px] text-stone hover:text-charcoal" type="submit">Make cover</button>
                        </form>
                    <?php endif; ?>
                    <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" data-ag-confirm="Remove this photograph?">
                        <?= csrf_field() ?><input type="hidden" name="action" value="delete-image"><input type="hidden" name="id" value="<?= (int) $img['id'] ?>">
                        <button class="ag-icon-btn !h-8 !w-8" type="submit" aria-label="Remove photograph"><?= icon('trash', 'h-4 w-4') ?></button>
                    </form>
                </figcaption>
            </figure>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php else: ?>
<!-- =================== Physical rooms =================== -->
<div class="ag-panel relative overflow-x-auto">
    <table class="ag-table ag-table--stack md:min-w-[760px]">
        <thead><tr><th scope="col">Room</th><th scope="col">Category</th><th scope="col">Floor</th><th scope="col">Status</th><th scope="col">Housekeeping</th><th scope="col">Notes</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
        <?php foreach ($matrix as $r): ?>
            <tr>
                <td data-label="Room" class="font-display text-[22px]"><?= e($r['room_number']) ?></td>
                <td data-label="Category"><?= e($r['type_name']) ?></td>
                <td data-label="Floor"><?= (int) $r['floor'] ?></td>
                <td data-label="Status"><span class="<?= e(status_badge($r['display_status'])) ?>"><?= e(label($r['display_status'])) ?></span></td>
                <td data-label="Housekeeping"><span class="<?= e(status_badge($r['housekeeping_status'])) ?>"><?= e(label($r['housekeeping_status'])) ?></span></td>
                <td data-label="Notes" class="max-w-[260px] text-[13px] text-stone"><?= e($r['notes'] ?? '') ?: '—' ?></td>
                <td class="md:text-right"><a class="ag-btn ag-btn--ghost ag-btn--sm" href="<?= e(url('admin/rooms.php', ['tab' => 'rooms', 'room' => $r['id']])) ?>">Manage</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<?php if ($editRoom): $isNewRoom = (int) $editRoom['id'] === 0; ?>
<div class="ag-drawer" id="room-editor" role="dialog" aria-modal="true" aria-labelledby="re-title" hidden data-ag-autoopen data-ag-close-href="<?= e(url('admin/rooms.php', ['tab' => $tab])) ?>">
    <div class="sticky top-0 z-10 flex items-center justify-between border-b border-line bg-ivory/95 px-6 py-4 backdrop-blur sm:px-8">
        <h2 id="re-title" class="font-display text-[28px]"><?= $isNewRoom ? 'Add a room' : 'Room ' . e($editRoom['room_number']) ?></h2>
        <button type="button" class="ag-icon-btn" data-ag-close aria-label="Close"><?= icon('x', 'h-5 w-5') ?></button>
    </div>
    <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="space-y-5 px-6 py-6 sm:px-8" data-ag-validate data-ag-loading novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save-room">
        <input type="hidden" name="id" value="<?= (int) $editRoom['id'] ?>">
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="ag-label" for="r-number">Room number</label>
                <input class="ag-input" id="r-number" name="room_number" value="<?= e($val($editRoom, 'room_number')) ?>" required maxlength="10" pattern="[A-Za-z0-9\-]{1,10}" <?= field_invalid('room_number') ?>>
                <?= field_error('room_number') ?>
            </div>
            <div>
                <label class="ag-label" for="r-floor">Floor</label>
                <input class="ag-input" type="number" min="-5" max="200" id="r-floor" name="floor" value="<?= e($val($editRoom, 'floor')) ?>" required <?= field_invalid('floor') ?>>
                <?= field_error('floor') ?>
            </div>
        </div>
        <div>
            <label class="ag-label" for="r-type">Category</label>
            <select class="ag-select" id="r-type" name="room_type_id" required <?= field_invalid('room_type_id') ?>>
                <?php foreach ($types as $t): ?><option value="<?= (int) $t['id'] ?>" <?= (int) $val($editRoom, 'room_type_id') === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?>
            </select>
            <?= field_error('room_type_id') ?>
        </div>
        <?php if ($isNewRoom): ?>
        <div>
            <label class="ag-label" for="r-status">Initial status</label>
            <select class="ag-select" id="r-status" name="operational_status">
                <?php foreach (RoomService::MANUAL_STATUSES as $s): ?><option value="<?= $s ?>"><?= e(label($s)) ?></option><?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div>
            <label class="ag-label" for="r-notes">Notes</label>
            <input class="ag-input" id="r-notes" name="notes" value="<?= e($val($editRoom, 'notes')) ?>" maxlength="255" placeholder="e.g. Connecting door to 302">
        </div>
        <div class="flex justify-end gap-2 border-t border-line pt-5">
            <button type="button" class="ag-btn ag-btn--ghost" data-ag-close>Cancel</button>
            <button type="submit" class="ag-btn ag-btn--primary"><?= $isNewRoom ? 'Add room' : 'Save room' ?></button>
        </div>
    </form>

    <?php if (!$isNewRoom): ?>
    <section class="border-t border-line px-6 py-6 sm:px-8">
        <h3 class="ag-label !mb-3">Upcoming reservations</h3>
        <?php if (!$editRoom['upcoming']): ?>
            <p class="text-[14px] text-stone">No upcoming reservations for this room.</p>
        <?php else: ?>
            <ul class="divide-y divide-line border border-line bg-white text-[14px]">
                <?php foreach ($editRoom['upcoming'] as $u): ?>
                    <li class="flex justify-between gap-3 px-4 py-3"><a class="ag-link" href="<?= e(url('admin/bookings.php', ['id' => $u['id']])) ?>"><?= e($u['booking_reference']) ?></a><span class="text-stone"><?= e(format_date($u['check_in'], 'j M')) ?> – <?= e(format_date($u['check_out'], 'j M Y')) ?></span></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <section class="border-t border-line px-6 py-6 sm:px-8">
        <h3 class="ag-label !mb-3">History</h3>
        <?php if (!$editRoom['history']): ?>
            <p class="text-[14px] text-stone">No recorded changes.</p>
        <?php else: ?>
            <ol class="space-y-2 text-[13px]">
                <?php foreach ($editRoom['history'] as $h): ?>
                    <li><span class="text-stone"><?= e(format_datetime($h['created_at'], 'j M, g:i a')) ?></span> — <?= e($h['description']) ?></li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
        <form method="post" action="<?= e(url('actions/admin_action.php')) ?>" class="mt-6" data-ag-confirm="Delete room <?= e($editRoom['room_number']) ?>? Only rooms without any history can be deleted.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete-room">
            <input type="hidden" name="id" value="<?= (int) $editRoom['id'] ?>">
            <button type="submit" class="ag-btn ag-btn--danger ag-btn--sm"><?= icon('trash', 'h-4 w-4') ?>Delete room</button>
        </form>
    </section>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/includes/admin_footer.php'; ?>
