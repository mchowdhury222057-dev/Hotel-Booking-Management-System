<?php
declare(strict_types=1);

/**
 * Reservation lifecycle: creation (transactional, row-locked), payment, confirmation,
 * check-in/out, cancellation, room reassignment and queries.
 *
 * State machine (see CLAUDE.md §7):
 *   pending → confirmed | cancelled | expired
 *   confirmed → checked_in | cancelled
 *   checked_in → checked_out
 */
final class BookingService
{
    public const TRANSITIONS = [
        'confirm'   => ['from' => ['pending'],              'to' => 'confirmed',   'roles' => ['admin']],
        'check-in'  => ['from' => ['confirmed'],            'to' => 'checked_in',  'roles' => ['admin', 'staff']],
        'check-out' => ['from' => ['checked_in'],           'to' => 'checked_out', 'roles' => ['admin', 'staff']],
        'cancel'    => ['from' => ['pending', 'confirmed'], 'to' => 'cancelled',   'roles' => ['admin', 'owner']],
    ];

    public const ACTIVE_STATUSES = ['pending', 'confirmed', 'checked_in'];
    public const DESK_METHODS = ['cash', 'card_terminal', 'bank_transfer', 'mobile_banking'];

    private static ?PaymentGateway $gateway = null;

    public static function gateway(): PaymentGateway
    {
        if (self::$gateway === null) {
            self::$gateway = new SimulatedGateway();
        }
        return self::$gateway;
    }

    public static function setGateway(PaymentGateway $gateway): void
    {
        self::$gateway = $gateway;
    }

    // ==================================================================
    // Creation
    // ==================================================================

    /**
     * Normalises and validates booking input that does not need the database lock.
     *
     * @throws AppException
     */
    public static function normaliseInput(array $in): array
    {
        $checkIn = input_date($in, 'check_in');
        $checkOut = input_date($in, 'check_out');
        $errors = Availability::validateStay($checkIn, $checkOut);

        $adults = input_int($in, 'adults', 0);
        $children = input_int($in, 'children', 0);
        if ($adults < 1 || $adults > 20) {
            $errors['adults'] = 'Please choose between 1 and 20 adults.';
        }
        if ($children < 0 || $children > 20) {
            $errors['children'] = 'Please choose up to 20 children.';
        }

        $rooms = [];
        foreach ((array) ($in['rooms'] ?? []) as $tid => $qty) {
            if (filter_var($tid, FILTER_VALIDATE_INT) !== false && is_scalar($qty) && filter_var($qty, FILTER_VALIDATE_INT) !== false && (int) $qty > 0) {
                $rooms[(int) $tid] = min(10, (int) $qty);
            }
        }
        if (!$rooms) {
            $errors['rooms'] = 'Please select at least one room.';
        }

        $services = [];
        foreach ((array) ($in['services'] ?? []) as $sid => $qty) {
            if (filter_var($sid, FILTER_VALIDATE_INT) !== false && is_scalar($qty) && filter_var($qty, FILTER_VALIDATE_INT) !== false && (int) $qty > 0) {
                $services[(int) $sid] = min(50, (int) $qty);
            }
        }

        $roomIds = input_int_list($in, 'room_ids');

        if ($errors) {
            throw new AppException(reset($errors), 422, $errors);
        }

        return [
            'check_in'  => $checkIn,
            'check_out' => $checkOut,
            'adults'    => $adults,
            'children'  => $children,
            'rooms'     => $rooms,
            'services'  => $services,
            'room_ids'  => $roomIds,
        ];
    }

    /** @throws AppException */
    public static function normaliseGuest(array $in): array
    {
        $g = is_array($in['guest'] ?? null) ? $in['guest'] : $in;
        $guest = [
            'first_name' => input_str($g, 'first_name', 80),
            'last_name'  => input_str($g, 'last_name', 80),
            'email'      => mb_strtolower(input_str($g, 'email', 190)),
            'phone'      => input_str($g, 'phone', 30),
        ];
        $errors = [];
        if ($guest['first_name'] === '' || !preg_match("/^[\p{L}][\p{L} '\-.]{0,79}$/u", $guest['first_name'])) {
            $errors['guest_first_name'] = 'Please enter the lead guest\'s first name.';
        }
        if ($guest['last_name'] === '' || !preg_match("/^[\p{L}][\p{L} '\-.]{0,79}$/u", $guest['last_name'])) {
            $errors['guest_last_name'] = 'Please enter the lead guest\'s last name.';
        }
        if (!filter_var($guest['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['guest_email'] = 'Please enter a valid email address.';
        }
        if (!preg_match('/^\+?[0-9 ()\-]{7,20}$/', $guest['phone'])) {
            $errors['guest_phone'] = 'Please enter a valid phone number.';
        }

        $companions = [];
        foreach (array_slice((array) ($in['companions'] ?? []), 0, 20) as $c) {
            if (!is_array($c)) {
                continue;
            }
            $fn = input_str($c, 'first_name', 80);
            $ln = input_str($c, 'last_name', 80);
            if ($fn === '' && $ln === '') {
                continue;
            }
            if (!preg_match("/^[\p{L}][\p{L} '\-.]{0,79}$/u", $fn) || ($ln !== '' && !preg_match("/^[\p{L}][\p{L} '\-.]{0,79}$/u", $ln))) {
                $errors['companions'] = 'Guest names may only contain letters.';
                continue;
            }
            $companions[] = ['first_name' => $fn, 'last_name' => $ln !== '' ? $ln : $guest['last_name'], 'guest_type' => (($c['guest_type'] ?? '') === 'child') ? 'child' : 'adult'];
        }

        if ($errors) {
            throw new AppException(reset($errors), 422, $errors);
        }

        return [
            'guest' => $guest,
            'companions' => $companions,
            'special_requests' => mb_substr(input_str($in, 'special_requests', 1000), 0, 1000),
        ];
    }

    /**
     * Creates a reservation as a pending hold inside a single transaction.
     *
     * Concurrency: all rooms of the requested categories are locked with SELECT … FOR UPDATE
     * (ordered by id to avoid deadlocks) before availability is re-checked, so two competing
     * requests for the same room serialise and the second one sees the first one's booking.
     *
     * @throws AppException (409 when rooms were taken meanwhile)
     */
    public static function create(int $userId, array $in): array
    {
        $req = self::normaliseInput($in);
        $guestData = self::normaliseGuest($in);
        $holdMinutes = Settings::int('pending_hold_minutes', 30);

        $booking = Database::transaction(static function (PDO $pdo) use ($userId, $req, $guestData, $holdMinutes) {
            // 1. Release stale holds so they never block this request.
            $pdo->exec(
                "UPDATE bookings SET booking_status = 'expired', hold_expires_at = NULL
                  WHERE booking_status = 'pending' AND hold_expires_at IS NOT NULL AND hold_expires_at <= NOW()"
            );

            // 2. Lock every physical room of the requested categories (consistent order).
            $typeIds = array_keys($req['rooms']);
            $lock = $pdo->prepare(
                'SELECT id FROM rooms WHERE room_type_id IN (' . Database::placeholders($typeIds) . ') ORDER BY id FOR UPDATE'
            );
            $lock->execute($typeIds);
            $lock->fetchAll();

            // 3. Re-check availability inside the lock.
            $free = Availability::availableRooms($req['check_in'], $req['check_out'], $typeIds, $pdo);
            $freeByType = [];
            $freeById = [];
            foreach ($free as $r) {
                $freeByType[(int) $r['room_type_id']][] = $r;
                $freeById[(int) $r['id']] = $r;
            }

            // 4. Assign physical rooms: honour the guest's choices first, then auto-assign.
            $chosen = [];
            foreach ($req['room_ids'] as $rid) {
                if (!isset($freeById[$rid])) {
                    $num = Database::value('SELECT room_number FROM rooms WHERE id = ?', [$rid]);
                    throw new AppException(
                        $num ? "Room {$num} has just been reserved by another guest. Please choose another room." : 'One of the selected rooms is no longer available.',
                        409
                    );
                }
                $chosen[(int) $freeById[$rid]['room_type_id']][] = $freeById[$rid];
            }
            $assigned = [];
            foreach ($req['rooms'] as $tid => $qty) {
                $picked = array_slice($chosen[$tid] ?? [], 0, $qty);
                $pickedIds = array_map(static fn ($r) => (int) $r['id'], $picked);
                foreach ($freeByType[$tid] ?? [] as $r) {
                    if (count($picked) >= $qty) {
                        break;
                    }
                    if (!in_array((int) $r['id'], $pickedIds, true)) {
                        $picked[] = $r;
                        $pickedIds[] = (int) $r['id'];
                    }
                }
                if (count($picked) < $qty) {
                    $name = Database::value('SELECT name FROM room_types WHERE id = ?', [$tid]) ?: 'this category';
                    $left = count($freeByType[$tid] ?? []);
                    throw new AppException(
                        $left === 0
                            ? "{$name} is fully booked for these dates."
                            : "Only {$left} {$name}" . ($left > 1 ? 's remain' : ' remains') . ' for these dates.',
                        409
                    );
                }
                foreach ($picked as $r) {
                    $assigned[] = $r;
                }
            }

            // 5. Authoritative server-side price.
            $quote = Pricing::quote($req['check_in'], $req['check_out'], $req['adults'], $req['children'], $req['rooms'], $req['services'], $pdo);

            // 6. Insert booking with a unique reference (retry on the rare collision).
            $insert = $pdo->prepare(
                'INSERT INTO bookings (booking_reference, user_id, check_in, check_out, adults, children, number_of_rooms,
                    subtotal, services_amount, discount_amount, tax_amount, total_amount, booking_status, payment_status,
                    special_requests, hold_expires_at, source)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'pending\', \'unpaid\', ?, NOW() + INTERVAL ? MINUTE, \'website\')'
            );
            $reference = '';
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $reference = generate_booking_reference();
                try {
                    $insert->execute([
                        $reference, $userId, $req['check_in'], $req['check_out'], $req['adults'], $req['children'], $quote['rooms_count'],
                        $quote['subtotal'], $quote['services_amount'], $quote['discount_amount'], $quote['tax_amount'], $quote['total_amount'],
                        $guestData['special_requests'] !== '' ? $guestData['special_requests'] : null, $holdMinutes,
                    ]);
                    break;
                } catch (PDOException $e) {
                    if ((int) ($e->errorInfo[1] ?? 0) !== 1062 || $attempt === 4) {
                        throw $e;
                    }
                }
            }
            $bookingId = (int) $pdo->lastInsertId();

            // 7. Rooms (rate snapshot), guests, services.
            $rates = [];
            foreach ($quote['room_lines'] as $line) {
                $rates[$line['room_type_id']] = $line['nightly_rate'];
            }
            $br = $pdo->prepare('INSERT INTO booking_rooms (booking_id, room_id, room_type_id, nightly_rate, nights, line_total) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($assigned as $r) {
                $rate = $rates[(int) $r['room_type_id']];
                $br->execute([$bookingId, $r['id'], $r['room_type_id'], $rate, $quote['nights'], Pricing::fromMinor(Pricing::toMinor($rate) * $quote['nights'])]);
            }

            $bg = $pdo->prepare('INSERT INTO booking_guests (booking_id, first_name, last_name, email, phone, guest_type, is_primary) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $g = $guestData['guest'];
            $bg->execute([$bookingId, $g['first_name'], $g['last_name'], $g['email'], $g['phone'], 'adult', 1]);
            foreach (array_slice($guestData['companions'], 0, max(0, $req['adults'] + $req['children'] - 1)) as $c) {
                $bg->execute([$bookingId, $c['first_name'], $c['last_name'], null, null, $c['guest_type'], 0]);
            }

            $bs = $pdo->prepare('INSERT INTO booking_services (booking_id, service_id, quantity, unit_price, pricing_unit, total_price) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($quote['service_lines'] as $s) {
                $bs->execute([$bookingId, $s['service_id'], $s['quantity'], $s['unit_price'], $s['pricing_unit'], $s['total']]);
            }

            ActivityLog::record(
                'booking.create',
                'booking',
                $bookingId,
                "New reservation {$reference} (" . implode(', ', array_map(static fn ($r) => 'room ' . $r['room_number'], $assigned)) . ')',
                ['total' => $quote['total_amount'], 'rooms' => array_column($assigned, 'room_number')],
                $userId
            );

            return ['id' => $bookingId, 'reference' => $reference];
        });

        return $booking;
    }

    // ==================================================================
    // Payments
    // ==================================================================

    /** Net amount paid (completed charges minus completed refunds). */
    public static function netPaid(int $bookingId, ?PDO $pdo = null): float
    {
        $pdo = $pdo ?? Database::connection();
        $stmt = $pdo->prepare(
            "SELECT COALESCE(SUM(CASE WHEN payment_type = 'charge' THEN amount ELSE -amount END), 0)
               FROM payments WHERE booking_id = ? AND payment_status = 'completed'"
        );
        $stmt->execute([$bookingId]);
        return round((float) $stmt->fetchColumn(), 2);
    }

    public static function balanceDue(array $booking, ?PDO $pdo = null): float
    {
        if (in_array($booking['booking_status'], ['cancelled', 'expired'], true)) {
            return 0.0;
        }
        return max(0.0, round((float) $booking['total_amount'] - self::netPaid((int) $booking['id'], $pdo), 2));
    }

    /**
     * Online (simulated) payment of the full outstanding balance by the booking owner.
     * A pending hold becomes confirmed. The booking row stays locked for the duration so the
     * expiry sweep cannot race the payment.
     *
     * @throws AppException
     */
    public static function pay(int $bookingId, array $actor, string $method = 'simulated_card'): array
    {
        if ($method !== 'simulated_card') {
            throw new AppException('Unsupported payment method.');
        }
        return Database::transaction(static function (PDO $pdo) use ($bookingId, $actor, $method) {
            $b = self::lockBooking($pdo, $bookingId);
            if ((int) $b['user_id'] !== (int) $actor['id']) {
                throw new AppException('You can only pay for your own reservations.', 403);
            }
            if ($b['booking_status'] === 'pending') {
                if ($b['hold_expires_at'] === null || strtotime($b['hold_expires_at']) <= time()) {
                    $pdo->prepare("UPDATE bookings SET booking_status = 'expired', hold_expires_at = NULL WHERE id = ?")->execute([$bookingId]);
                    throw new AppException('This reservation hold has expired and the rooms were released. Please make a new reservation.', 409);
                }
            } elseif ($b['booking_status'] !== 'confirmed') {
                throw new AppException('This reservation cannot be paid online.', 409);
            }
            $due = self::balanceDue($b, $pdo);
            if ($due <= 0) {
                throw new AppException('This reservation is already fully paid.', 409);
            }

            $result = self::gateway()->charge($b['booking_reference'], $due, $method);
            if (!$result['success']) {
                throw new AppException('Payment was declined: ' . $result['message'], 402);
            }
            $pdo->prepare(
                "INSERT INTO payments (booking_id, payment_reference, payment_type, amount, payment_method, payment_status, gateway, notes, recorded_by)
                 VALUES (?, ?, 'charge', ?, ?, 'completed', ?, 'Online payment (simulated — no funds captured)', ?)"
            )->execute([$bookingId, $result['transaction_id'], $due, $method, self::gateway()->name(), $actor['id']]);

            $pdo->prepare(
                "UPDATE bookings SET payment_status = 'paid',
                        booking_status = IF(booking_status = 'pending', 'confirmed', booking_status),
                        hold_expires_at = NULL
                  WHERE id = ?"
            )->execute([$bookingId]);

            ActivityLog::record('payment.charge', 'booking', $bookingId, "Simulated payment {$result['transaction_id']} for {$b['booking_reference']}", ['amount' => $due], (int) $actor['id']);
            return ['transaction_id' => $result['transaction_id'], 'amount' => $due];
        });
    }

    /**
     * Front-desk payment (cash/terminal/transfer) recorded by staff or admin.
     *
     * @throws AppException
     */
    public static function recordDeskPayment(int $bookingId, array $actor, float $amount, string $method, string $note = ''): void
    {
        self::assertRole($actor, ['admin', 'staff']);
        if (!in_array($method, self::DESK_METHODS, true)) {
            throw new AppException('Please choose a valid payment method.');
        }
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new AppException('Please enter a positive amount.');
        }
        Database::transaction(static function (PDO $pdo) use ($bookingId, $actor, $amount, $method, $note) {
            $b = self::lockBooking($pdo, $bookingId);
            if (!in_array($b['booking_status'], ['confirmed', 'checked_in', 'checked_out'], true)) {
                throw new AppException('Payments can only be recorded for confirmed or in-house reservations.', 409);
            }
            $due = self::balanceDue($b, $pdo);
            if ($amount > $due + 0.001) {
                throw new AppException('The amount exceeds the outstanding balance of ' . money($due, true) . '.');
            }
            $ref = generate_payment_reference('PAY');
            $pdo->prepare(
                "INSERT INTO payments (booking_id, payment_reference, payment_type, amount, payment_method, payment_status, gateway, notes, recorded_by)
                 VALUES (?, ?, 'charge', ?, ?, 'completed', 'front_desk', ?, ?)"
            )->execute([$bookingId, $ref, $amount, $method, $note !== '' ? mb_substr($note, 0, 255) : 'Recorded at front desk', $actor['id']]);

            $remaining = round($due - $amount, 2);
            $pdo->prepare('UPDATE bookings SET payment_status = ? WHERE id = ?')->execute([$remaining <= 0 ? 'paid' : 'partially_paid', $bookingId]);
            ActivityLog::record('payment.desk', 'booking', $bookingId, 'Recorded ' . money($amount, true) . ' (' . label($method) . ") for {$b['booking_reference']}", ['amount' => $amount, 'method' => $method], (int) $actor['id']);
        });
    }

    // ==================================================================
    // State transitions
    // ==================================================================

    /** @throws AppException */
    public static function confirm(int $bookingId, array $actor): void
    {
        self::assertTransitionRole('confirm', $actor);
        Database::transaction(static function (PDO $pdo) use ($bookingId, $actor) {
            $b = self::lockBooking($pdo, $bookingId);
            self::assertFrom('confirm', $b);
            if ($b['hold_expires_at'] === null || strtotime($b['hold_expires_at']) <= time()) {
                $pdo->prepare("UPDATE bookings SET booking_status = 'expired', hold_expires_at = NULL WHERE id = ?")->execute([$bookingId]);
                throw new AppException('This hold has already expired and its rooms were released.', 409);
            }
            $pdo->prepare("UPDATE bookings SET booking_status = 'confirmed', hold_expires_at = NULL WHERE id = ?")->execute([$bookingId]);
            ActivityLog::record('booking.confirm', 'booking', $bookingId, "Confirmed {$b['booking_reference']} (pay at hotel)", [], (int) $actor['id']);
        });
    }

    /** @throws AppException */
    public static function checkIn(int $bookingId, array $actor): void
    {
        self::assertTransitionRole('check-in', $actor);
        Database::transaction(static function (PDO $pdo) use ($bookingId, $actor) {
            $b = self::lockBooking($pdo, $bookingId);
            self::assertFrom('check-in', $b);
            $today = today();
            if ($today < $b['check_in']) {
                throw new AppException('Check-in opens on ' . format_date($b['check_in']) . '.', 409);
            }
            if ($today >= $b['check_out']) {
                throw new AppException('This stay has already ended — it cannot be checked in.', 409);
            }
            $rooms = self::lockBookingRooms($pdo, $bookingId);
            foreach ($rooms as $r) {
                if (in_array($r['operational_status'], ['maintenance', 'out_of_service'], true)) {
                    throw new AppException("Room {$r['room_number']} is " . label($r['operational_status']) . '. Move the guest to another room first.', 409);
                }
                if ($r['operational_status'] === 'occupied') {
                    throw new AppException("Room {$r['room_number']} is still occupied by a previous guest.", 409);
                }
                if (!in_array($r['housekeeping_status'], ['clean', 'inspected'], true)) {
                    throw new AppException("Room {$r['room_number']} is not ready (" . label($r['housekeeping_status']) . '). Ask housekeeping to complete the turnover.', 409);
                }
            }
            $pdo->prepare("UPDATE rooms SET operational_status = 'occupied' WHERE id IN (" . Database::placeholders($rooms) . ')')
                ->execute(array_column($rooms, 'id'));
            $pdo->prepare("UPDATE bookings SET booking_status = 'checked_in', checked_in_at = NOW() WHERE id = ?")->execute([$bookingId]);
            ActivityLog::record('booking.check_in', 'booking', $bookingId, "Checked in {$b['booking_reference']} (room " . implode(', ', array_column($rooms, 'room_number')) . ')', [], (int) $actor['id']);
        });
    }

    /** @throws AppException */
    public static function checkOut(int $bookingId, array $actor): void
    {
        self::assertTransitionRole('check-out', $actor);
        Database::transaction(static function (PDO $pdo) use ($bookingId, $actor) {
            $b = self::lockBooking($pdo, $bookingId);
            self::assertFrom('check-out', $b);
            $due = self::balanceDue($b, $pdo);
            if ($due > 0) {
                throw new AppException('An outstanding balance of ' . money($due, true) . ' must be settled before check-out.', 409);
            }
            $rooms = self::lockBookingRooms($pdo, $bookingId);
            $ids = array_column($rooms, 'id');
            $pdo->prepare("UPDATE rooms SET operational_status = 'available', housekeeping_status = 'dirty' WHERE id IN (" . Database::placeholders($ids) . ')')
                ->execute($ids);

            $arrivalToday = $pdo->prepare(
                'SELECT COUNT(*) FROM booking_rooms br JOIN bookings b ON b.id = br.booking_id
                  WHERE br.room_id = ? AND b.check_in = CURDATE() AND b.booking_status IN (\'pending\',\'confirmed\')'
            );
            $task = $pdo->prepare(
                "INSERT INTO housekeeping_tasks (room_id, booking_id, task_type, priority, status, notes, due_date, created_by)
                 VALUES (?, ?, 'checkout_clean', ?, 'pending', 'Departure turnover', CURDATE(), ?)"
            );
            foreach ($rooms as $r) {
                $arrivalToday->execute([$r['id']]);
                $task->execute([$r['id'], $bookingId, ((int) $arrivalToday->fetchColumn()) > 0 ? 'urgent' : 'high', $actor['id']]);
            }
            $pdo->prepare("UPDATE bookings SET booking_status = 'checked_out', checked_out_at = NOW(), payment_status = 'paid' WHERE id = ?")->execute([$bookingId]);
            ActivityLog::record('booking.check_out', 'booking', $bookingId, "Checked out {$b['booking_reference']} — room " . implode(', ', array_column($rooms, 'room_number')) . ' sent to housekeeping', [], (int) $actor['id']);
        });
    }

    /**
     * Cancellation preview under the hotel policy.
     * @return array{allowed:bool, reason:string, fee:float, refund:float, paid:float, free_until:?string}
     */
    public static function cancellationQuote(array $b, ?PDO $pdo = null): array
    {
        $pdo = $pdo ?? Database::connection();
        $out = ['allowed' => false, 'reason' => '', 'fee' => 0.0, 'refund' => 0.0, 'paid' => 0.0, 'free_until' => null];

        if (!in_array($b['booking_status'], self::TRANSITIONS['cancel']['from'], true)) {
            $out['reason'] = [
                'checked_in' => 'Your stay is in progress — please speak to the front desk.',
                'checked_out' => 'Completed stays cannot be cancelled.',
                'cancelled' => 'This reservation is already cancelled.',
                'expired' => 'This hold has expired.',
            ][$b['booking_status']] ?? 'This reservation cannot be cancelled.';
            return $out;
        }

        if ($b['booking_status'] === 'pending' && ($b['hold_expires_at'] === null || strtotime((string) $b['hold_expires_at']) <= time())) {
            $out['reason'] = 'This hold has expired.';
            return $out;
        }

        $checkInAt = new DateTimeImmutable($b['check_in'] . ' ' . Settings::get('check_in_time', '14:00'));
        $now = new DateTimeImmutable('now');
        if ($now >= $checkInAt) {
            $out['reason'] = 'Cancellation is no longer possible after the check-in time.';
            return $out;
        }

        $freeHours = Settings::int('free_cancellation_hours', 48);
        $freeUntil = $checkInAt->modify("-{$freeHours} hours");
        $paid = self::netPaid((int) $b['id'], $pdo);

        $fee = 0.0;
        if ($b['booking_status'] !== 'pending' && $now > $freeUntil) {
            $stmt = $pdo->prepare('SELECT COALESCE(SUM(nightly_rate), 0) FROM booking_rooms WHERE booking_id = ?');
            $stmt->execute([$b['id']]);
            $firstNight = (float) $stmt->fetchColumn();
            $fee = round($firstNight * Settings::float('cancellation_fee_percent', 50) / 100, 2);
            $fee = min($fee, (float) $b['total_amount']);
        }
        $retained = min($fee, $paid);

        $out['allowed'] = true;
        $out['fee'] = $fee;
        $out['paid'] = $paid;
        $out['refund'] = max(0.0, round($paid - $retained, 2));
        $out['free_until'] = $freeUntil->format('Y-m-d H:i:s');
        return $out;
    }

    /**
     * Cancels a reservation (owner or admin). Applies the policy fee unless an admin waives it.
     * Refunds are new payment rows — nothing is deleted.
     *
     * @throws AppException
     */
    public static function cancel(int $bookingId, array $actor, string $reason = '', bool $waiveFee = false): array
    {
        return Database::transaction(static function (PDO $pdo) use ($bookingId, $actor, $reason, $waiveFee) {
            $b = self::lockBooking($pdo, $bookingId);
            $isOwner = (int) $b['user_id'] === (int) $actor['id'];
            if ($actor['role'] !== 'admin' && !$isOwner) {
                throw new AppException('You are not allowed to cancel this reservation.', 403);
            }
            $q = self::cancellationQuote($b, $pdo);
            if (!$q['allowed']) {
                throw new AppException($q['reason'], 409);
            }
            $fee = ($waiveFee && $actor['role'] === 'admin') ? 0.0 : $q['fee'];
            $retained = min($fee, $q['paid']);
            $refund = max(0.0, round($q['paid'] - $retained, 2));

            if ($refund > 0) {
                $result = self::gateway()->refund($b['booking_reference'], $refund);
                if (!$result['success']) {
                    throw new AppException('The refund could not be processed: ' . $result['message'], 502);
                }
                $pdo->prepare(
                    "INSERT INTO payments (booking_id, payment_reference, payment_type, amount, payment_method, payment_status, gateway, notes, recorded_by)
                     VALUES (?, ?, 'refund', ?, 'simulated_card', 'completed', ?, ?, ?)"
                )->execute([$bookingId, $result['transaction_id'], $refund, self::gateway()->name(), $retained > 0 ? 'Refund less cancellation fee' : 'Full refund on cancellation', $actor['id']]);
            }

            $paymentStatus = $b['payment_status'];
            if ($q['paid'] > 0) {
                $paymentStatus = $retained > 0 ? 'paid' : 'refunded';
            }
            $pdo->prepare(
                "UPDATE bookings SET booking_status = 'cancelled', cancelled_at = NOW(), hold_expires_at = NULL,
                        cancellation_reason = ?, cancellation_fee = ?, payment_status = ?
                  WHERE id = ?"
            )->execute([$reason !== '' ? mb_substr($reason, 0, 255) : null, $retained, $paymentStatus, $bookingId]);

            ActivityLog::record(
                'booking.cancel',
                'booking',
                $bookingId,
                ($isOwner ? 'Guest' : 'Admin') . " cancelled {$b['booking_reference']}" . ($refund > 0 ? ' — refund ' . money($refund, true) : '') . ($retained > 0 ? ', fee ' . money($retained, true) : ''),
                ['refund' => $refund, 'fee' => $retained, 'waived' => $waiveFee],
                (int) $actor['id']
            );
            return ['refund' => $refund, 'fee' => $retained];
        });
    }

    /**
     * Moves a reservation from one physical room to another of the same category.
     *
     * @throws AppException
     */
    public static function reassignRoom(int $bookingId, int $fromRoomId, int $toRoomId, array $actor): void
    {
        self::assertRole($actor, ['admin']);
        Database::transaction(static function (PDO $pdo) use ($bookingId, $fromRoomId, $toRoomId, $actor) {
            $b = self::lockBooking($pdo, $bookingId);
            if (!in_array($b['booking_status'], ['pending', 'confirmed'], true)) {
                throw new AppException('Only upcoming reservations can be moved to another room.', 409);
            }
            $ids = [$fromRoomId, $toRoomId];
            sort($ids);
            $stmt = $pdo->prepare('SELECT id, room_number, room_type_id FROM rooms WHERE id IN (?, ?) ORDER BY id FOR UPDATE');
            $stmt->execute($ids);
            $rooms = [];
            foreach ($stmt->fetchAll() as $r) {
                $rooms[(int) $r['id']] = $r;
            }
            if (!isset($rooms[$fromRoomId], $rooms[$toRoomId])) {
                throw new AppException('Room not found.', 404);
            }
            $line = $pdo->prepare('SELECT id FROM booking_rooms WHERE booking_id = ? AND room_id = ?');
            $line->execute([$bookingId, $fromRoomId]);
            $lineId = $line->fetchColumn();
            if (!$lineId) {
                throw new AppException('That room is not part of this reservation.', 422);
            }
            if ((int) $rooms[$fromRoomId]['room_type_id'] !== (int) $rooms[$toRoomId]['room_type_id']) {
                throw new AppException('Rooms can only be swapped within the same category.', 422);
            }
            if (!Availability::isRoomFree($toRoomId, $b['check_in'], $b['check_out'], null, $pdo)) {
                throw new AppException("Room {$rooms[$toRoomId]['room_number']} is not available for these dates.", 409);
            }
            $pdo->prepare('UPDATE booking_rooms SET room_id = ? WHERE id = ?')->execute([$toRoomId, $lineId]);
            ActivityLog::record('booking.move', 'booking', $bookingId, "Moved {$b['booking_reference']} from room {$rooms[$fromRoomId]['room_number']} to {$rooms[$toRoomId]['room_number']}", [], (int) $actor['id']);
        });
    }

    public static function assignStaff(int $bookingId, ?int $staffId, array $actor): void
    {
        self::assertRole($actor, ['admin']);
        if ($staffId !== null && !Database::value('SELECT id FROM staff WHERE id = ? AND is_active = 1', [$staffId])) {
            throw new AppException('Please choose an active staff member.');
        }
        $b = self::find($bookingId);
        if (!$b) {
            throw new AppException('Reservation not found.', 404);
        }
        Database::run('UPDATE bookings SET assigned_staff_id = ? WHERE id = ?', [$staffId, $bookingId]);
        ActivityLog::record('booking.assign', 'booking', $bookingId, "Assigned {$b['booking_reference']} to " . ($staffId ? 'staff #' . $staffId : 'nobody'), [], (int) $actor['id']);
    }

    // ==================================================================
    // Queries
    // ==================================================================

    public static function find(int $id): ?array
    {
        $b = Database::fetch(
            'SELECT b.*, u.first_name AS user_first_name, u.last_name AS user_last_name, u.email AS user_email, u.phone AS user_phone,
                    su.first_name AS staff_first_name, su.last_name AS staff_last_name
               FROM bookings b
               JOIN users u ON u.id = b.user_id
               LEFT JOIN staff s ON s.id = b.assigned_staff_id
               LEFT JOIN users su ON su.id = s.user_id
              WHERE b.id = ?',
            [$id]
        );
        if (!$b) {
            return null;
        }
        return self::hydrate($b);
    }

    public static function findByReference(string $reference): ?array
    {
        if (!preg_match('/^AUR-[A-Z0-9]{6}-[A-Z0-9]{6}$/', $reference)) {
            return null;
        }
        $id = Database::value('SELECT id FROM bookings WHERE booking_reference = ?', [$reference]);
        return $id ? self::find((int) $id) : null;
    }

    private static function hydrate(array $b): array
    {
        $id = (int) $b['id'];
        $b['rooms'] = Database::fetchAll(
            'SELECT br.*, r.room_number, r.floor, r.operational_status, r.housekeeping_status, rt.name AS type_name, rt.slug AS type_slug, rt.bed_type,
                    (SELECT ri.file_path FROM room_images ri WHERE ri.room_type_id = rt.id ORDER BY ri.is_primary DESC, ri.sort_order LIMIT 1) AS image
               FROM booking_rooms br
               JOIN rooms r ON r.id = br.room_id
               JOIN room_types rt ON rt.id = br.room_type_id
              WHERE br.booking_id = ? ORDER BY r.room_number',
            [$id]
        );
        $b['guests'] = Database::fetchAll('SELECT * FROM booking_guests WHERE booking_id = ? ORDER BY is_primary DESC, id', [$id]);
        $b['services'] = Database::fetchAll(
            'SELECT bs.*, s.name, s.icon FROM booking_services bs JOIN services s ON s.id = bs.service_id WHERE bs.booking_id = ? ORDER BY s.sort_order',
            [$id]
        );
        $b['payments'] = Database::fetchAll(
            'SELECT p.*, u.first_name AS recorder_first_name FROM payments p LEFT JOIN users u ON u.id = p.recorded_by
              WHERE p.booking_id = ? ORDER BY p.transaction_date, p.id',
            [$id]
        );
        $b['primary_guest'] = $b['guests'][0] ?? ['first_name' => $b['user_first_name'], 'last_name' => $b['user_last_name'], 'email' => $b['user_email'], 'phone' => $b['user_phone']];
        $b['nights'] = nights_between($b['check_in'], $b['check_out']);
        $b['net_paid'] = self::netPaid($id);
        $b['balance_due'] = self::balanceDue($b);
        $b['hold_active'] = $b['booking_status'] === 'pending' && $b['hold_expires_at'] !== null && strtotime($b['hold_expires_at']) > time();
        if ($b['booking_status'] === 'pending' && !$b['hold_active']) {
            $b['booking_status'] = 'expired';   // display truthfully even before the sweep runs
        }
        return $b;
    }

    /** Owner, admin and staff may view a booking. */
    public static function canView(array $booking, ?array $user): bool
    {
        if (!$user) {
            return false;
        }
        return (int) $booking['user_id'] === (int) $user['id'] || in_array($user['role'], ['admin', 'staff'], true);
    }

    /** upcoming | current | past | cancelled */
    public static function stayCategory(array $b): string
    {
        if (in_array($b['booking_status'], ['cancelled', 'expired'], true)) {
            return 'cancelled';
        }
        if ($b['booking_status'] === 'checked_in') {
            return 'current';
        }
        if ($b['booking_status'] === 'checked_out' || $b['check_out'] <= today()) {
            return 'past';
        }
        return 'upcoming';
    }

    /** All bookings of a guest, newest stay first, with a room summary. */
    public static function forUser(int $userId): array
    {
        Availability::expireStaleHolds();
        $rows = Database::fetchAll('SELECT id FROM bookings WHERE user_id = ? ORDER BY check_in DESC, id DESC', [$userId]);
        return array_map(static fn ($r) => self::find((int) $r['id']), $rows);
    }

    /**
     * Back-office reservation ledger with filters and pagination.
     * Staff only see bookings assigned to them plus today's arrivals, departures and in-house guests.
     */
    public static function ledger(array $f, array $user, int $page = 1, int $perPage = 15): array
    {
        $where = ['1=1'];
        $p = [];

        if ($user['role'] === 'staff') {
            $where[] = '(b.assigned_staff_id = :sid OR b.check_in = CURDATE() OR b.check_out = CURDATE() OR b.booking_status = \'checked_in\')';
            $p[':sid'] = (int) ($user['staff_id'] ?? 0);
        }
        if (!empty($f['q'])) {
            $where[] = '(b.booking_reference LIKE :q1 OR CONCAT(u.first_name, \' \', u.last_name) LIKE :q2 OR u.email LIKE :q3
                        OR EXISTS (SELECT 1 FROM booking_guests g WHERE g.booking_id = b.id AND CONCAT(g.first_name, \' \', g.last_name) LIKE :q4))';
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $f['q']) . '%';
            $p[':q1'] = $like;
            $p[':q2'] = $like;
            $p[':q3'] = $like;
            $p[':q4'] = $like;
        }
        $statuses = ['pending', 'confirmed', 'checked_in', 'checked_out', 'cancelled', 'expired'];
        if (!empty($f['status']) && in_array($f['status'], $statuses, true)) {
            if ($f['status'] === 'pending') {
                $where[] = "b.booking_status = 'pending' AND b.hold_expires_at > NOW()";
            } elseif ($f['status'] === 'expired') {
                $where[] = "(b.booking_status = 'expired' OR (b.booking_status = 'pending' AND (b.hold_expires_at IS NULL OR b.hold_expires_at <= NOW())))";
            } else {
                $where[] = 'b.booking_status = :status';
                $p[':status'] = $f['status'];
            }
        }
        if (!empty($f['payment']) && in_array($f['payment'], ['unpaid', 'partially_paid', 'paid', 'refunded'], true)) {
            $where[] = 'b.payment_status = :payment';
            $p[':payment'] = $f['payment'];
        }
        if (!empty($f['from'])) {
            $where[] = 'b.check_out > :from';
            $p[':from'] = $f['from'];
        }
        if (!empty($f['to'])) {
            $where[] = 'b.check_in <= :to';
            $p[':to'] = $f['to'];
        }
        if (!empty($f['view'])) {
            if ($f['view'] === 'arrivals') {
                $where[] = "b.check_in = CURDATE() AND b.booking_status IN ('pending','confirmed','checked_in')";
            } elseif ($f['view'] === 'departures') {
                $where[] = "b.check_out = CURDATE() AND b.booking_status IN ('checked_in','checked_out')";
            } elseif ($f['view'] === 'inhouse') {
                $where[] = "b.booking_status = 'checked_in'";
            }
        }

        $sql = ' FROM bookings b JOIN users u ON u.id = b.user_id WHERE ' . implode(' AND ', $where);
        $total = (int) Database::value('SELECT COUNT(*)' . $sql, $p);
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;

        $rows = Database::fetchAll(
            'SELECT b.*, u.first_name, u.last_name, u.email,
                    (SELECT GROUP_CONCAT(r.room_number ORDER BY r.room_number SEPARATOR \', \')
                       FROM booking_rooms br JOIN rooms r ON r.id = br.room_id WHERE br.booking_id = b.id) AS room_numbers,
                    (SELECT GROUP_CONCAT(DISTINCT rt.name SEPARATOR \', \')
                       FROM booking_rooms br JOIN room_types rt ON rt.id = br.room_type_id WHERE br.booking_id = b.id) AS type_names
            ' . $sql . ' ORDER BY b.check_in DESC, b.id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset,
            $p
        );
        foreach ($rows as &$r) {
            if ($r['booking_status'] === 'pending' && ($r['hold_expires_at'] === null || strtotime($r['hold_expires_at']) <= time())) {
                $r['booking_status'] = 'expired';
            }
        }
        unset($r);

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $perPage))];
    }

    /** Which transitions the given user may attempt on a booking (for rendering buttons; the server re-checks). */
    public static function availableActions(array $b, array $user): array
    {
        $actions = [];
        foreach (self::TRANSITIONS as $name => $t) {
            if (!in_array($b['booking_status'], $t['from'], true)) {
                continue;
            }
            $roleOk = in_array($user['role'], $t['roles'], true) || (in_array('owner', $t['roles'], true) && (int) $b['user_id'] === (int) $user['id']);
            if ($roleOk) {
                $actions[] = $name;
            }
        }
        return $actions;
    }

    // ==================================================================
    // Internals
    // ==================================================================

    private static function lockBooking(PDO $pdo, int $bookingId): array
    {
        $stmt = $pdo->prepare('SELECT * FROM bookings WHERE id = ? FOR UPDATE');
        $stmt->execute([$bookingId]);
        $b = $stmt->fetch();
        if (!$b) {
            throw new AppException('Reservation not found.', 404);
        }
        return $b;
    }

    private static function lockBookingRooms(PDO $pdo, int $bookingId): array
    {
        $stmt = $pdo->prepare(
            'SELECT r.* FROM rooms r JOIN booking_rooms br ON br.room_id = r.id WHERE br.booking_id = ? ORDER BY r.id FOR UPDATE'
        );
        $stmt->execute([$bookingId]);
        $rooms = $stmt->fetchAll();
        if (!$rooms) {
            throw new AppException('This reservation has no rooms assigned.', 409);
        }
        return $rooms;
    }

    private static function assertFrom(string $transition, array $b): void
    {
        if (!in_array($b['booking_status'], self::TRANSITIONS[$transition]['from'], true)) {
            throw new AppException(sprintf('A %s reservation cannot be %s.', str_replace('_', '-', $b['booking_status']), [
                'confirm' => 'confirmed', 'check-in' => 'checked in', 'check-out' => 'checked out', 'cancel' => 'cancelled',
            ][$transition]), 409);
        }
    }

    private static function assertTransitionRole(string $transition, array $actor): void
    {
        self::assertRole($actor, array_diff(self::TRANSITIONS[$transition]['roles'], ['owner']));
    }

    private static function assertRole(array $actor, array $roles): void
    {
        if (!in_array($actor['role'] ?? '', $roles, true)) {
            throw new AppException('You are not authorised to perform this action.', 403);
        }
    }
}
