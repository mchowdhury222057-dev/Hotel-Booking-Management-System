<?php
declare(strict_types=1);

/**
 * Availability engine — the single source of truth for "is this room free?".
 *
 * A stay occupies nights check_in <= date < check_out (same-day turnover allowed).
 * A room is blocked for [ci, co) by any booking linked through booking_rooms where
 *   b.check_in < co AND b.check_out > ci
 *   AND (status IN (confirmed, checked_in) OR (status = pending AND hold_expires_at > NOW()))
 * Rooms in maintenance / out_of_service are never sellable.
 */
final class Availability
{
    public const BLOCKING_SQL = "(b.booking_status IN ('confirmed','checked_in') OR (b.booking_status = 'pending' AND b.hold_expires_at > NOW()))";
    public const UNSELLABLE = ['maintenance', 'out_of_service'];

    /**
     * SQL fragment: TRUE when the room in $roomColumn has a blocking booking overlapping the range.
     * Binds :ov_ci and :ov_co (optionally :ov_ex to exclude one booking).
     */
    public static function overlapSql(string $roomColumn, bool $withExclude = false): string
    {
        return "EXISTS (SELECT 1 FROM booking_rooms br
                          JOIN bookings b ON b.id = br.booking_id
                         WHERE br.room_id = {$roomColumn}
                           AND b.check_in < :ov_co AND b.check_out > :ov_ci
                           AND " . self::BLOCKING_SQL
            . ($withExclude ? ' AND b.id <> :ov_ex' : '') . ')';
    }

    /** Marks stale unpaid holds as expired. Safe to call often; returns rows affected. */
    public static function expireStaleHolds(): int
    {
        $stmt = Database::run(
            "UPDATE bookings SET booking_status = 'expired', hold_expires_at = NULL
              WHERE booking_status = 'pending' AND hold_expires_at IS NOT NULL AND hold_expires_at <= NOW()"
        );
        $n = $stmt->rowCount();
        if ($n > 0) {
            ActivityLog::record('booking.expire', 'booking', null, "Released {$n} expired unpaid hold(s)", [], null);
        }
        return $n;
    }

    /**
     * Validates a requested stay against hotel policy.
     *
     * @return array<string,string> field => error (empty when valid)
     */
    public static function validateStay(?string $checkIn, ?string $checkOut): array
    {
        $errors = [];
        if ($checkIn === null) {
            $errors['check_in'] = 'Please choose a valid check-in date.';
        }
        if ($checkOut === null) {
            $errors['check_out'] = 'Please choose a valid check-out date.';
        }
        if ($errors) {
            return $errors;
        }
        $today = today();
        if ($checkIn < $today) {
            $errors['check_in'] = 'Check-in cannot be in the past.';
        }
        $window = Settings::int('booking_window_days', 365);
        $last = (new DateTimeImmutable($today))->modify("+{$window} days")->format('Y-m-d');
        if ($checkIn > $last) {
            $errors['check_in'] = "Reservations open {$window} days in advance.";
        }
        $nights = nights_between($checkIn, $checkOut);
        $min = Settings::int('min_nights', 1);
        $max = Settings::int('max_nights', 30);
        if ($nights < 1) {
            $errors['check_out'] = 'Check-out must be after check-in.';
        } elseif ($nights < $min) {
            $errors['check_out'] = "The minimum stay is {$min} night" . ($min > 1 ? 's' : '') . '.';
        } elseif ($nights > $max) {
            $errors['check_out'] = "Stays are limited to {$max} nights online. Please contact reservations for longer residencies.";
        }
        return $errors;
    }

    /**
     * Physical rooms free for the range.
     *
     * @param int[]|null $typeIds limit to these room types
     */
    public static function availableRooms(string $checkIn, string $checkOut, ?array $typeIds = null, ?PDO $pdo = null): array
    {
        $pdo = $pdo ?? Database::connection();
        $sql = 'SELECT r.id, r.room_number, r.floor, r.room_type_id, r.housekeeping_status, rt.name AS type_name
                  FROM rooms r
                  JOIN room_types rt ON rt.id = r.room_type_id
                 WHERE rt.status = \'active\'
                   AND r.operational_status NOT IN (\'maintenance\',\'out_of_service\')
                   AND NOT ' . self::overlapSql('r.id');
        $params = [':ov_ci' => $checkIn, ':ov_co' => $checkOut];
        if ($typeIds !== null) {
            if (!$typeIds) {
                return [];
            }
            $names = [];
            foreach (array_values($typeIds) as $i => $tid) {
                $names[] = ':t' . $i;
                $params[':t' . $i] = (int) $tid;
            }
            $sql .= ' AND r.room_type_id IN (' . implode(',', $names) . ')';
        }
        $sql .= ' ORDER BY r.room_type_id, r.floor, r.room_number';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Count of free rooms per room type id. */
    public static function countsByType(string $checkIn, string $checkOut): array
    {
        $counts = [];
        foreach (self::availableRooms($checkIn, $checkOut) as $room) {
            $tid = (int) $room['room_type_id'];
            $counts[$tid] = ($counts[$tid] ?? 0) + 1;
        }
        return $counts;
    }

    /** True when the given room can be booked for the range (optionally ignoring one booking). */
    public static function isRoomFree(int $roomId, string $checkIn, string $checkOut, ?int $excludeBookingId = null, ?PDO $pdo = null): bool
    {
        $pdo = $pdo ?? Database::connection();
        $sql = 'SELECT r.id FROM rooms r
                 WHERE r.id = :rid
                   AND r.operational_status NOT IN (\'maintenance\',\'out_of_service\')
                   AND NOT ' . self::overlapSql('r.id', $excludeBookingId !== null);
        $params = [':rid' => $roomId, ':ov_ci' => $checkIn, ':ov_co' => $checkOut];
        if ($excludeBookingId !== null) {
            $params[':ov_ex'] = $excludeBookingId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (bool) $stmt->fetchColumn();
    }

    /** Active (blocking) bookings that hold a room from a given date onwards. */
    public static function upcomingBookingsForRoom(int $roomId, ?string $from = null): array
    {
        return Database::fetchAll(
            'SELECT b.id, b.booking_reference, b.check_in, b.check_out, b.booking_status
               FROM booking_rooms br
               JOIN bookings b ON b.id = br.booking_id
              WHERE br.room_id = ? AND b.check_out > ? AND ' . self::BLOCKING_SQL . '
              ORDER BY b.check_in',
            [$roomId, $from ?? today()]
        );
    }

    /**
     * Room-type catalogue with filters and (when dates are given) live availability.
     *
     * Filters: check_in, check_out, adults, children, rooms, price_min, price_max, bed, size_min, amenities[]
     */
    public static function searchTypes(array $f): array
    {
        $where = ["rt.status = 'active'"];
        $params = [];

        if (!empty($f['price_min'])) {
            $where[] = 'rt.base_price >= :pmin';
            $params[':pmin'] = (float) $f['price_min'];
        }
        if (!empty($f['price_max'])) {
            $where[] = 'rt.base_price <= :pmax';
            $params[':pmax'] = (float) $f['price_max'];
        }
        if (!empty($f['size_min'])) {
            $where[] = 'rt.size_sqm >= :smin';
            $params[':smin'] = (int) $f['size_min'];
        }
        if (!empty($f['bed'])) {
            $where[] = 'rt.bed_type = :bed';
            $params[':bed'] = (string) $f['bed'];
        }
        $rooms = max(1, (int) ($f['rooms'] ?? 1));
        $adults = max(0, (int) ($f['adults'] ?? 0));
        $children = max(0, (int) ($f['children'] ?? 0));
        if ($adults > 0) {
            // Per-room capacity must cover an even split of the party across the requested rooms.
            $where[] = 'rt.capacity_adults * :rooms_a >= :adults';
            $where[] = '(rt.capacity_adults + rt.capacity_children) * :rooms_t >= :guests';
            $params[':rooms_a'] = $rooms;
            $params[':rooms_t'] = $rooms;
            $params[':adults'] = $adults;
            $params[':guests'] = $adults + $children;
        }
        $amenities = array_values(array_filter(array_map('intval', (array) ($f['amenities'] ?? []))));
        if ($amenities) {
            $names = [];
            foreach ($amenities as $i => $aid) {
                $names[] = ':am' . $i;
                $params[':am' . $i] = $aid;
            }
            $where[] = '(SELECT COUNT(DISTINCT rta.amenity_id) FROM room_type_amenities rta
                          WHERE rta.room_type_id = rt.id AND rta.amenity_id IN (' . implode(',', $names) . ')) = ' . count($amenities);
        }

        $sort = [
            'price_asc'  => 'rt.base_price ASC',
            'price_desc' => 'rt.base_price DESC',
            'size_desc'  => 'rt.size_sqm DESC',
        ][$f['sort'] ?? ''] ?? 'rt.sort_order ASC, rt.base_price ASC';

        $types = Database::fetchAll(
            'SELECT rt.*,
                    (SELECT ri.file_path FROM room_images ri WHERE ri.room_type_id = rt.id ORDER BY ri.is_primary DESC, ri.sort_order, ri.id LIMIT 1) AS image,
                    (SELECT COUNT(*) FROM rooms r WHERE r.room_type_id = rt.id) AS room_count
               FROM room_types rt
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY ' . $sort,
            $params
        );

        $checkIn = $f['check_in'] ?? null;
        $checkOut = $f['check_out'] ?? null;
        $counts = ($checkIn && $checkOut) ? self::countsByType($checkIn, $checkOut) : null;

        $ids = array_map(static fn ($t) => (int) $t['id'], $types);
        $amenityMap = self::amenitiesFor($ids);
        $imageMap = self::imagesFor($ids);

        foreach ($types as &$t) {
            $tid = (int) $t['id'];
            $t['amenities'] = $amenityMap[$tid] ?? [];
            $t['images'] = $imageMap[$tid] ?? [];
            $t['available_count'] = $counts === null ? null : ($counts[$tid] ?? 0);
        }
        unset($t);

        if ($counts !== null && !empty($f['only_available'])) {
            $types = array_values(array_filter($types, static fn ($t) => $t['available_count'] >= $rooms));
        }
        return $types;
    }

    /** @return array<int, array<int,array>> room_type_id => amenities */
    public static function amenitiesFor(array $typeIds): array
    {
        if (!$typeIds) {
            return [];
        }
        $rows = Database::fetchAll(
            'SELECT rta.room_type_id, a.id, a.name, a.slug, a.icon
               FROM room_type_amenities rta JOIN amenities a ON a.id = rta.amenity_id
              WHERE rta.room_type_id IN (' . Database::placeholders($typeIds) . ')
              ORDER BY a.id',
            array_values($typeIds)
        );
        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['room_type_id']][] = $r;
        }
        return $map;
    }

    public static function imagesFor(array $typeIds): array
    {
        if (!$typeIds) {
            return [];
        }
        $rows = Database::fetchAll(
            'SELECT id, room_type_id, file_path, alt_text, is_primary FROM room_images
              WHERE room_type_id IN (' . Database::placeholders($typeIds) . ')
              ORDER BY is_primary DESC, sort_order, id',
            array_values($typeIds)
        );
        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['room_type_id']][] = $r;
        }
        return $map;
    }

    public static function bedTypes(): array
    {
        return Database::run("SELECT DISTINCT bed_type FROM room_types WHERE status = 'active' ORDER BY bed_type")->fetchAll(PDO::FETCH_COLUMN);
    }
}
