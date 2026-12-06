<?php
declare(strict_types=1);

/** Executive dashboard figures — all computed live from the database. */
final class Reports
{
    public static function kpis(): array
    {
        $totalRooms = (int) Database::value('SELECT COUNT(*) FROM rooms');
        $sellable = (int) Database::value("SELECT COUNT(*) FROM rooms WHERE operational_status NOT IN ('maintenance','out_of_service')");
        $occupied = (int) Database::value(
            "SELECT COUNT(DISTINCT br.room_id) FROM booking_rooms br JOIN bookings b ON b.id = br.booking_id WHERE b.booking_status = 'checked_in'"
        );
        $tomorrow = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
        $availableTonight = count(Availability::availableRooms(today(), $tomorrow));

        $arrivals = (int) Database::value(
            "SELECT COUNT(*) FROM bookings b WHERE b.check_in = CURDATE() AND (b.booking_status IN ('confirmed','checked_in') OR (b.booking_status = 'pending' AND b.hold_expires_at > NOW()))"
        );
        $arrivalsPending = (int) Database::value(
            "SELECT COUNT(*) FROM bookings b WHERE b.check_in = CURDATE() AND (b.booking_status = 'confirmed' OR (b.booking_status = 'pending' AND b.hold_expires_at > NOW()))"
        );
        $departures = (int) Database::value("SELECT COUNT(*) FROM bookings WHERE check_out = CURDATE() AND booking_status IN ('checked_in','checked_out')");
        $departuresPending = (int) Database::value("SELECT COUNT(*) FROM bookings WHERE check_out = CURDATE() AND booking_status = 'checked_in'");
        $active = (int) Database::value('SELECT COUNT(*) FROM bookings b WHERE ' . Availability::BLOCKING_SQL);
        $holds = (int) Database::value("SELECT COUNT(*) FROM bookings WHERE booking_status = 'pending' AND hold_expires_at > NOW()");

        $monthStart = (new DateTimeImmutable('first day of this month'))->format('Y-m-d 00:00:00');
        $revenue = (float) Database::value(
            "SELECT COALESCE(SUM(CASE WHEN payment_type = 'charge' THEN amount ELSE -amount END), 0)
               FROM payments WHERE payment_status = 'completed' AND transaction_date >= ?",
            [$monthStart]
        );
        $lastMonthStart = (new DateTimeImmutable('first day of last month'))->format('Y-m-d 00:00:00');
        $lastMonthSamePoint = (new DateTimeImmutable('now'))->modify('-1 month')->format('Y-m-d H:i:s');
        $revenuePrev = (float) Database::value(
            "SELECT COALESCE(SUM(CASE WHEN payment_type = 'charge' THEN amount ELSE -amount END), 0)
               FROM payments WHERE payment_status = 'completed' AND transaction_date >= ? AND transaction_date <= ?",
            [$lastMonthStart, $lastMonthSamePoint]
        );
        $outstanding = (float) Database::value(
            "SELECT COALESCE(SUM(b.total_amount - COALESCE((
                        SELECT SUM(CASE WHEN p.payment_type = 'charge' THEN p.amount ELSE -p.amount END)
                          FROM payments p WHERE p.booking_id = b.id AND p.payment_status = 'completed'), 0)), 0)
               FROM bookings b WHERE b.booking_status IN ('confirmed','checked_in')"
        );

        return [
            'total_rooms'        => $totalRooms,
            'sellable_rooms'     => $sellable,
            'out_of_order'       => $totalRooms - $sellable,
            'occupied'           => $occupied,
            'available_tonight'  => $availableTonight,
            'occupancy_rate'     => $sellable > 0 ? round($occupied / $sellable * 100, 1) : 0.0,
            'arrivals'           => $arrivals,
            'arrivals_pending'   => $arrivalsPending,
            'departures'         => $departures,
            'departures_pending' => $departuresPending,
            'active_bookings'    => $active,
            'pending_holds'      => $holds,
            'monthly_revenue'    => $revenue,
            'revenue_prev'       => $revenuePrev,
            'outstanding'        => max(0.0, $outstanding),
        ];
    }

    /** Net payments per month, oldest first, including empty months. */
    public static function revenueByMonth(int $months = 6): array
    {
        $start = (new DateTimeImmutable('first day of this month'))->modify('-' . ($months - 1) . ' months');
        $rows = Database::fetchAll(
            "SELECT DATE_FORMAT(transaction_date, '%Y-%m') AS ym,
                    SUM(CASE WHEN payment_type = 'charge' THEN amount ELSE -amount END) AS total
               FROM payments WHERE payment_status = 'completed' AND transaction_date >= ?
              GROUP BY ym",
            [$start->format('Y-m-d 00:00:00')]
        );
        $map = array_column($rows, 'total', 'ym');
        $out = [];
        for ($i = 0; $i < $months; $i++) {
            $m = $start->modify("+{$i} months");
            $out[] = ['label' => $m->format('M'), 'key' => $m->format('Y-m'), 'value' => round((float) ($map[$m->format('Y-m')] ?? 0), 2)];
        }
        return $out;
    }

    /** Reservations created per day over the last N days (excluding expired holds). */
    public static function bookingsByDay(int $days = 30): array
    {
        $start = (new DateTimeImmutable('today'))->modify('-' . ($days - 1) . ' days');
        $rows = Database::fetchAll(
            "SELECT DATE(created_at) AS d, COUNT(*) AS n FROM bookings
              WHERE created_at >= ? AND booking_status <> 'expired' GROUP BY d",
            [$start->format('Y-m-d 00:00:00')]
        );
        $map = array_column($rows, 'n', 'd');
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $start->modify("+{$i} days");
            $out[] = ['label' => $d->format('j M'), 'key' => $d->format('Y-m-d'), 'value' => (int) ($map[$d->format('Y-m-d')] ?? 0)];
        }
        return $out;
    }

    /** Forecast occupancy % for the next N nights from blocking reservations. */
    public static function occupancyForecast(int $days = 14): array
    {
        $sellable = max(1, (int) Database::value("SELECT COUNT(*) FROM rooms WHERE operational_status NOT IN ('maintenance','out_of_service')"));
        $stmt = Database::connection()->prepare(
            'SELECT COUNT(DISTINCT br.room_id) FROM booking_rooms br JOIN bookings b ON b.id = br.booking_id
              WHERE b.check_in <= ? AND b.check_out > ? AND ' . Availability::BLOCKING_SQL
        );
        $out = [];
        $today = new DateTimeImmutable('today');
        for ($i = 0; $i < $days; $i++) {
            $d = $today->modify("+{$i} days")->format('Y-m-d');
            $stmt->execute([$d, $d]);
            $n = (int) $stmt->fetchColumn();
            $out[] = ['label' => (new DateTimeImmutable($d))->format('D j'), 'key' => $d, 'value' => round(min(100, $n / $sellable * 100), 1), 'rooms' => $n];
        }
        return $out;
    }

    public static function arrivalsToday(): array
    {
        return self::movementList('b.check_in = CURDATE() AND ' . Availability::BLOCKING_SQL);
    }

    public static function departuresToday(): array
    {
        return self::movementList("b.check_out = CURDATE() AND b.booking_status IN ('checked_in','checked_out')");
    }

    private static function movementList(string $where): array
    {
        $rows = Database::fetchAll(
            "SELECT b.id, b.booking_reference, b.booking_status, b.payment_status, b.check_in, b.check_out, b.adults, b.children, b.total_amount,
                    u.first_name, u.last_name,
                    (SELECT GROUP_CONCAT(r.room_number ORDER BY r.room_number SEPARATOR ', ') FROM booking_rooms br JOIN rooms r ON r.id = br.room_id WHERE br.booking_id = b.id) AS room_numbers,
                    (SELECT GROUP_CONCAT(DISTINCT r.housekeeping_status) FROM booking_rooms br JOIN rooms r ON r.id = br.room_id WHERE br.booking_id = b.id) AS hk_statuses
               FROM bookings b JOIN users u ON u.id = b.user_id
              WHERE {$where}
              ORDER BY b.booking_status, u.last_name"
        );
        foreach ($rows as &$r) {
            $r['balance_due'] = BookingService::balanceDue($r);
        }
        unset($r);
        return $rows;
    }
}
