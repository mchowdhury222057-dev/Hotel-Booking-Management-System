<?php
declare(strict_types=1);

/**
 * Room categories, physical rooms, images and operational/housekeeping status rules.
 *
 * Status model:
 *   - operational_status 'occupied' is owned by check-in/check-out (BookingService).
 *   - 'reserved' is derived for display: a blocking booking covers today but the guest is not in-house.
 *   - Admins may manually set only: available, maintenance, out_of_service.
 */
final class RoomService
{
    public const MANUAL_STATUSES = ['available', 'maintenance', 'out_of_service'];
    public const HK_STATUSES = ['clean', 'dirty', 'in_progress', 'inspected'];

    // ------------------------------------------------------------------
    // Room matrix
    // ------------------------------------------------------------------

    public static function matrix(): array
    {
        $rooms = Database::fetchAll(
            'SELECT r.*, rt.name AS type_name, rt.slug AS type_slug, rt.base_price
               FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id
              ORDER BY r.floor, r.room_number'
        );
        // Blocking bookings that cover today.
        $today = Database::fetchAll(
            'SELECT br.room_id, b.id, b.booking_reference, b.booking_status, b.check_in, b.check_out, u.first_name, u.last_name
               FROM booking_rooms br
               JOIN bookings b ON b.id = br.booking_id
               JOIN users u ON u.id = b.user_id
              WHERE b.check_in <= CURDATE() AND b.check_out > CURDATE() AND ' . Availability::BLOCKING_SQL
        );
        $byRoom = [];
        foreach ($today as $t) {
            $byRoom[(int) $t['room_id']] = $t;
        }
        $next = Database::fetchAll(
            'SELECT br.room_id, MIN(b.check_in) AS next_arrival
               FROM booking_rooms br JOIN bookings b ON b.id = br.booking_id
              WHERE b.check_in > CURDATE() AND ' . Availability::BLOCKING_SQL . '
              GROUP BY br.room_id'
        );
        $nextByRoom = array_column($next, 'next_arrival', 'room_id');

        foreach ($rooms as &$r) {
            $rid = (int) $r['id'];
            $r['current'] = $byRoom[$rid] ?? null;
            $r['next_arrival'] = $nextByRoom[$rid] ?? null;
            $r['display_status'] = self::displayStatus($r, $r['current']);
        }
        unset($r);
        return $rooms;
    }

    public static function displayStatus(array $room, ?array $currentBooking): string
    {
        if (in_array($room['operational_status'], ['maintenance', 'out_of_service', 'occupied'], true)) {
            return $room['operational_status'];
        }
        if ($currentBooking !== null) {
            return $currentBooking['booking_status'] === 'checked_in' ? 'occupied' : 'reserved';
        }
        return 'available';
    }

    public static function find(int $id): ?array
    {
        $r = Database::fetch(
            'SELECT r.*, rt.name AS type_name FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id WHERE r.id = ?',
            [$id]
        );
        if ($r) {
            $r['upcoming'] = Availability::upcomingBookingsForRoom($id);
            $r['history'] = ActivityLog::forEntity('room', $id, 15);
        }
        return $r;
    }

    /**
     * Manual operational status change (admin).
     *
     * @throws AppException
     */
    public static function setOperationalStatus(int $roomId, string $status, array $actor, string $note = ''): array
    {
        if (!in_array($status, self::MANUAL_STATUSES, true)) {
            throw new AppException('Occupied and reserved are set automatically by check-in and reservations.', 422);
        }
        return Database::transaction(static function (PDO $pdo) use ($roomId, $status, $actor, $note) {
            $stmt = $pdo->prepare('SELECT * FROM rooms WHERE id = ? FOR UPDATE');
            $stmt->execute([$roomId]);
            $room = $stmt->fetch();
            if (!$room) {
                throw new AppException('Room not found.', 404);
            }
            if ($room['operational_status'] === $status) {
                return ['warning' => ''];
            }

            // A checked-in guest occupies the room: nothing may override that.
            $inHouse = $pdo->prepare(
                "SELECT b.booking_reference FROM booking_rooms br JOIN bookings b ON b.id = br.booking_id
                  WHERE br.room_id = ? AND b.booking_status = 'checked_in' LIMIT 1"
            );
            $inHouse->execute([$roomId]);
            $ref = $inHouse->fetchColumn();
            if ($room['operational_status'] === 'occupied' || $ref) {
                throw new AppException("Room {$room['room_number']} is occupied" . ($ref ? " by reservation {$ref}" : '') . '. Check the guest out first.', 409);
            }

            $warning = '';
            if ($status !== 'available') {
                // Do not take a room out of service when a guest arrives today / is due tonight.
                $tonight = $pdo->prepare(
                    'SELECT b.booking_reference FROM booking_rooms br JOIN bookings b ON b.id = br.booking_id
                      WHERE br.room_id = ? AND b.check_in <= CURDATE() AND b.check_out > CURDATE() AND ' . Availability::BLOCKING_SQL . ' LIMIT 1'
                );
                $tonight->execute([$roomId]);
                $tref = $tonight->fetchColumn();
                if ($tref) {
                    throw new AppException("Reservation {$tref} is assigned to room {$room['room_number']} tonight. Move it to another room before changing the status.", 409);
                }
                $future = Availability::upcomingBookingsForRoom($roomId);
                if ($future) {
                    $warning = count($future) . ' upcoming reservation(s) are assigned to this room (' . implode(', ', array_column($future, 'booking_reference')) . '). Reassign them before their arrival.';
                }
            }

            $pdo->prepare('UPDATE rooms SET operational_status = ?, notes = COALESCE(NULLIF(?, \'\'), notes) WHERE id = ?')
                ->execute([$status, mb_substr($note, 0, 255), $roomId]);
            ActivityLog::record('room.status', 'room', $roomId, "Room {$room['room_number']}: " . label($room['operational_status']) . ' → ' . label($status) . ($note !== '' ? " ({$note})" : ''), [], (int) $actor['id']);
            return ['warning' => $warning];
        });
    }

    /**
     * Housekeeping status change. 'inspected' requires a supervisor or admin.
     *
     * @throws AppException
     */
    public static function setHousekeepingStatus(int $roomId, string $status, array $actor): void
    {
        if (!in_array($status, self::HK_STATUSES, true)) {
            throw new AppException('Unknown housekeeping status.');
        }
        if ($status === 'inspected' && !Auth::isSupervisor($actor)) {
            throw new AppException('Only a housekeeping supervisor can mark a room as inspected.', 403);
        }
        $room = Database::fetch('SELECT * FROM rooms WHERE id = ?', [$roomId]);
        if (!$room) {
            throw new AppException('Room not found.', 404);
        }
        if ($status === 'inspected' && $room['housekeeping_status'] !== 'clean') {
            throw new AppException('Only a clean room can be marked as inspected.', 409);
        }
        if ($room['housekeeping_status'] === $status) {
            return;
        }
        Database::run('UPDATE rooms SET housekeeping_status = ? WHERE id = ?', [$status, $roomId]);
        ActivityLog::record('room.housekeeping', 'room', $roomId, "Room {$room['room_number']} housekeeping: " . label($room['housekeeping_status']) . ' → ' . label($status), [], (int) $actor['id']);
    }

    // ------------------------------------------------------------------
    // Room categories
    // ------------------------------------------------------------------

    public static function types(): array
    {
        $types = Database::fetchAll(
            'SELECT rt.*,
                    (SELECT COUNT(*) FROM rooms r WHERE r.room_type_id = rt.id) AS room_count,
                    (SELECT COUNT(*) FROM booking_rooms br WHERE br.room_type_id = rt.id) AS booking_count
               FROM room_types rt ORDER BY rt.sort_order, rt.id'
        );
        $ids = array_map(static fn ($t) => (int) $t['id'], $types);
        $amen = Availability::amenitiesFor($ids);
        $imgs = Availability::imagesFor($ids);
        foreach ($types as &$t) {
            $t['amenities'] = $amen[(int) $t['id']] ?? [];
            $t['amenity_ids'] = array_map(static fn ($a) => (int) $a['id'], $t['amenities']);
            $t['images'] = $imgs[(int) $t['id']] ?? [];
        }
        unset($t);
        return $types;
    }

    public static function amenities(): array
    {
        return Database::fetchAll('SELECT * FROM amenities ORDER BY name');
    }

    /** @throws AppException */
    private static function validateType(array $in, ?int $id = null): array
    {
        $d = [
            'name'              => input_str($in, 'name', 100),
            'short_description' => input_str($in, 'short_description', 255),
            'description'       => input_str($in, 'description', 5000),
            'base_price'        => input_decimal($in, 'base_price'),
            'capacity_adults'   => input_int($in, 'capacity_adults', 0),
            'capacity_children' => input_int($in, 'capacity_children', 0),
            'size_sqm'          => input_int($in, 'size_sqm', 0),
            'bed_type'          => input_str($in, 'bed_type', 60),
            'view_type'         => input_str($in, 'view_type', 60),
            'is_featured'       => empty($in['is_featured']) ? 0 : 1,
            'sort_order'        => input_int($in, 'sort_order', 0, 0, 999),
            'status'            => ($in['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
        ];
        $e = [];
        if (mb_strlen($d['name']) < 3) {
            $e['name'] = 'Name must be at least 3 characters.';
        }
        if ($d['short_description'] === '') {
            $e['short_description'] = 'A short description is required.';
        }
        if (mb_strlen($d['description']) < 20) {
            $e['description'] = 'Please write a description of at least 20 characters.';
        }
        if ($d['base_price'] === null || $d['base_price'] <= 0 || $d['base_price'] > 9999999) {
            $e['base_price'] = 'Enter a nightly price greater than zero.';
        }
        if ($d['capacity_adults'] < 1 || $d['capacity_adults'] > 10) {
            $e['capacity_adults'] = 'Adults must be between 1 and 10.';
        }
        if ($d['capacity_children'] < 0 || $d['capacity_children'] > 10) {
            $e['capacity_children'] = 'Children must be between 0 and 10.';
        }
        if ($d['size_sqm'] < 10 || $d['size_sqm'] > 2000) {
            $e['size_sqm'] = 'Size must be between 10 and 2000 m².';
        }
        if ($d['bed_type'] === '') {
            $e['bed_type'] = 'Bed configuration is required.';
        }
        $d['slug'] = self::slugify($d['name']);
        $dupe = Database::value('SELECT id FROM room_types WHERE (slug = ? OR name = ?) AND id <> ?', [$d['slug'], $d['name'], $id ?? 0]);
        if ($dupe) {
            $e['name'] = 'Another category already uses this name.';
        }
        if ($e) {
            throw new AppException('Please correct the highlighted fields.', 422, $e);
        }
        $d['view_type'] = $d['view_type'] !== '' ? $d['view_type'] : null;
        return $d;
    }

    /** @throws AppException */
    public static function saveType(?int $id, array $in, array $actor): int
    {
        $d = self::validateType($in, $id);
        $amenityIds = input_int_list($in, 'amenities');

        return Database::transaction(static function (PDO $pdo) use ($id, $d, $amenityIds, $actor) {
            if ($id === null) {
                $pdo->prepare(
                    'INSERT INTO room_types (name, slug, short_description, description, base_price, capacity_adults, capacity_children, size_sqm, bed_type, view_type, is_featured, sort_order, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$d['name'], $d['slug'], $d['short_description'], $d['description'], $d['base_price'], $d['capacity_adults'], $d['capacity_children'], $d['size_sqm'], $d['bed_type'], $d['view_type'], $d['is_featured'], $d['sort_order'], $d['status']]);
                $id = (int) $pdo->lastInsertId();
                ActivityLog::record('room_type.create', 'room_type', $id, "Created room category {$d['name']}", [], (int) $actor['id']);
            } else {
                $exists = $pdo->prepare('SELECT id FROM room_types WHERE id = ? FOR UPDATE');
                $exists->execute([$id]);
                if (!$exists->fetchColumn()) {
                    throw new AppException('Room category not found.', 404);
                }
                $pdo->prepare(
                    'UPDATE room_types SET name = ?, slug = ?, short_description = ?, description = ?, base_price = ?, capacity_adults = ?, capacity_children = ?,
                            size_sqm = ?, bed_type = ?, view_type = ?, is_featured = ?, sort_order = ?, status = ? WHERE id = ?'
                )->execute([$d['name'], $d['slug'], $d['short_description'], $d['description'], $d['base_price'], $d['capacity_adults'], $d['capacity_children'], $d['size_sqm'], $d['bed_type'], $d['view_type'], $d['is_featured'], $d['sort_order'], $d['status'], $id]);
                ActivityLog::record('room_type.update', 'room_type', $id, "Updated room category {$d['name']}", ['base_price' => $d['base_price']], (int) $actor['id']);
            }
            $pdo->prepare('DELETE FROM room_type_amenities WHERE room_type_id = ?')->execute([$id]);
            if ($amenityIds) {
                $valid = $pdo->prepare('SELECT id FROM amenities WHERE id IN (' . Database::placeholders($amenityIds) . ')');
                $valid->execute($amenityIds);
                $ins = $pdo->prepare('INSERT INTO room_type_amenities (room_type_id, amenity_id) VALUES (?, ?)');
                foreach ($valid->fetchAll(PDO::FETCH_COLUMN) as $aid) {
                    $ins->execute([$id, $aid]);
                }
            }
            return $id;
        });
    }

    /** Deletes a category only when no rooms or reservations reference it. @throws AppException */
    public static function deleteType(int $id, array $actor): void
    {
        Database::transaction(static function (PDO $pdo) use ($id, $actor) {
            $stmt = $pdo->prepare('SELECT * FROM room_types WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $type = $stmt->fetch();
            if (!$type) {
                throw new AppException('Room category not found.', 404);
            }
            $rooms = (int) $pdo->query('SELECT COUNT(*) FROM rooms WHERE room_type_id = ' . (int) $id)->fetchColumn();
            $bookings = (int) $pdo->query('SELECT COUNT(*) FROM booking_rooms WHERE room_type_id = ' . (int) $id)->fetchColumn();
            if ($rooms > 0 || $bookings > 0) {
                throw new AppException("{$type['name']} cannot be deleted: it has {$rooms} room(s) and {$bookings} reservation line(s). Set it to inactive instead.", 409);
            }
            $images = $pdo->prepare('SELECT file_path FROM room_images WHERE room_type_id = ?');
            $images->execute([$id]);
            $files = $images->fetchAll(PDO::FETCH_COLUMN);
            $pdo->prepare('DELETE FROM room_types WHERE id = ?')->execute([$id]);
            ActivityLog::record('room_type.delete', 'room_type', $id, "Deleted room category {$type['name']}", [], (int) $actor['id']);
            foreach ($files as $f) {
                Upload::deleteIfUploaded($f);
            }
        });
    }

    /** @throws AppException */
    public static function addImage(int $typeId, array $file, string $alt, array $actor): void
    {
        if (!Database::value('SELECT id FROM room_types WHERE id = ?', [$typeId])) {
            throw new AppException('Room category not found.', 404);
        }
        $path = Upload::image($file, 'rooms');
        $hasPrimary = (int) Database::value('SELECT COUNT(*) FROM room_images WHERE room_type_id = ? AND is_primary = 1', [$typeId]);
        $order = (int) Database::value('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM room_images WHERE room_type_id = ?', [$typeId]);
        Database::run(
            'INSERT INTO room_images (room_type_id, file_path, alt_text, is_primary, sort_order) VALUES (?, ?, ?, ?, ?)',
            [$typeId, $path, mb_substr($alt, 0, 255), $hasPrimary ? 0 : 1, $order]
        );
        ActivityLog::record('room_type.image', 'room_type', $typeId, 'Uploaded a photograph', ['file' => $path], (int) $actor['id']);
    }

    /** @throws AppException */
    public static function deleteImage(int $imageId, array $actor): void
    {
        $img = Database::fetch('SELECT * FROM room_images WHERE id = ?', [$imageId]);
        if (!$img) {
            throw new AppException('Image not found.', 404);
        }
        Database::transaction(static function (PDO $pdo) use ($img) {
            $pdo->prepare('DELETE FROM room_images WHERE id = ?')->execute([$img['id']]);
            if ((int) $img['is_primary'] === 1) {
                $pdo->prepare('UPDATE room_images SET is_primary = 1 WHERE room_type_id = ? ORDER BY sort_order, id LIMIT 1')->execute([$img['room_type_id']]);
            }
        });
        Upload::deleteIfUploaded($img['file_path']);
        ActivityLog::record('room_type.image_delete', 'room_type', (int) $img['room_type_id'], 'Removed a photograph', [], (int) $actor['id']);
    }

    /** @throws AppException */
    public static function setPrimaryImage(int $imageId, array $actor): void
    {
        $img = Database::fetch('SELECT * FROM room_images WHERE id = ?', [$imageId]);
        if (!$img) {
            throw new AppException('Image not found.', 404);
        }
        Database::transaction(static function (PDO $pdo) use ($img) {
            $pdo->prepare('UPDATE room_images SET is_primary = 0 WHERE room_type_id = ?')->execute([$img['room_type_id']]);
            $pdo->prepare('UPDATE room_images SET is_primary = 1 WHERE id = ?')->execute([$img['id']]);
        });
        ActivityLog::record('room_type.image_primary', 'room_type', (int) $img['room_type_id'], 'Changed the cover photograph', [], (int) $actor['id']);
    }

    // ------------------------------------------------------------------
    // Physical rooms
    // ------------------------------------------------------------------

    /** @throws AppException */
    public static function saveRoom(?int $id, array $in, array $actor): int
    {
        $number = strtoupper(input_str($in, 'room_number', 10));
        $typeId = input_int($in, 'room_type_id', 0);
        $floor = input_int($in, 'floor', -99);
        $notes = input_str($in, 'notes', 255);

        $e = [];
        if (!preg_match('/^[A-Z0-9\-]{1,10}$/', $number)) {
            $e['room_number'] = 'Room numbers may contain letters, digits and dashes (max 10).';
        }
        if (!Database::value('SELECT id FROM room_types WHERE id = ?', [$typeId])) {
            $e['room_type_id'] = 'Please choose a room category.';
        }
        if ($floor < -5 || $floor > 200) {
            $e['floor'] = 'Please enter a valid floor.';
        }
        if (Database::value('SELECT id FROM rooms WHERE room_number = ? AND id <> ?', [$number, $id ?? 0])) {
            $e['room_number'] = "Room {$number} already exists.";
        }
        if ($e) {
            throw new AppException('Please correct the highlighted fields.', 422, $e);
        }

        return Database::transaction(static function (PDO $pdo) use ($id, $number, $typeId, $floor, $notes, $in, $actor) {
            if ($id === null) {
                $requested = (string) ($in['operational_status'] ?? 'available');
                $status = in_array($requested, self::MANUAL_STATUSES, true) ? $requested : 'available';
                try {
                    $pdo->prepare('INSERT INTO rooms (room_number, room_type_id, floor, operational_status, housekeeping_status, notes) VALUES (?, ?, ?, ?, \'clean\', ?)')
                        ->execute([$number, $typeId, $floor, $status, $notes !== '' ? $notes : null]);
                } catch (PDOException $ex) {
                    if ((int) ($ex->errorInfo[1] ?? 0) === 1062) {
                        throw new AppException("Room {$number} already exists.", 409, ['room_number' => "Room {$number} already exists."]);
                    }
                    throw $ex;
                }
                $id = (int) $pdo->lastInsertId();
                ActivityLog::record('room.create', 'room', $id, "Added room {$number}", [], (int) $actor['id']);
                return $id;
            }

            $stmt = $pdo->prepare('SELECT * FROM rooms WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $room = $stmt->fetch();
            if (!$room) {
                throw new AppException('Room not found.', 404);
            }
            if ((int) $room['room_type_id'] !== $typeId) {
                $active = $pdo->prepare(
                    'SELECT COUNT(*) FROM booking_rooms br JOIN bookings b ON b.id = br.booking_id
                      WHERE br.room_id = ? AND b.check_out > CURDATE() AND ' . Availability::BLOCKING_SQL
                );
                $active->execute([$id]);
                if ((int) $active->fetchColumn() > 0) {
                    throw new AppException("Room {$room['room_number']} has active reservations, so its category cannot change. Reassign them first.", 409);
                }
            }
            try {
                $pdo->prepare('UPDATE rooms SET room_number = ?, room_type_id = ?, floor = ?, notes = ? WHERE id = ?')
                    ->execute([$number, $typeId, $floor, $notes !== '' ? $notes : null, $id]);
            } catch (PDOException $ex) {
                if ((int) ($ex->errorInfo[1] ?? 0) === 1062) {
                    throw new AppException("Room {$number} already exists.", 409, ['room_number' => "Room {$number} already exists."]);
                }
                throw $ex;
            }
            ActivityLog::record('room.update', 'room', $id, "Updated room {$number}", [], (int) $actor['id']);
            return $id;
        });
    }

    /** A room can be deleted only if it has never been booked or serviced. @throws AppException */
    public static function deleteRoom(int $id, array $actor): void
    {
        Database::transaction(static function (PDO $pdo) use ($id, $actor) {
            $stmt = $pdo->prepare('SELECT * FROM rooms WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $room = $stmt->fetch();
            if (!$room) {
                throw new AppException('Room not found.', 404);
            }
            $refs = (int) $pdo->query('SELECT (SELECT COUNT(*) FROM booking_rooms WHERE room_id = ' . (int) $id . ') + (SELECT COUNT(*) FROM housekeeping_tasks WHERE room_id = ' . (int) $id . ')')->fetchColumn();
            if ($refs > 0) {
                throw new AppException("Room {$room['room_number']} has reservation or housekeeping history and cannot be deleted. Set it out of service instead.", 409);
            }
            $pdo->prepare('DELETE FROM rooms WHERE id = ?')->execute([$id]);
            ActivityLog::record('room.delete', 'room', $id, "Deleted room {$room['room_number']}", [], (int) $actor['id']);
        });
    }

    public static function slugify(string $text): string
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[^a-z0-9]+/u', '-', $text) ?? '';
        return trim($text, '-') ?: 'room-' . random_code(4);
    }
}
