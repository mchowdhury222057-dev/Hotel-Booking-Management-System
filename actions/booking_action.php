<?php
/**
 * Public booking endpoints (fetch + form posts).
 *
 *   GET  search     — live availability per room category
 *   GET  rooms      — free physical rooms for selected categories
 *   POST quote      — authoritative server-side price          (CSRF)
 *   POST create     — create reservation (+ simulated payment)  (CSRF, login)
 *   POST pay        — pay a pending hold / balance              (CSRF, login, owner)
 *   POST cancel     — cancel under hotel policy                 (CSRF, login, owner/admin)
 *   POST subscribe  — newsletter sign-up                        (CSRF)
 */
require dirname(__DIR__) . '/config/bootstrap.php';

$data = request_data();
$action = (string) ($_GET['action'] ?? $data['action'] ?? '');

try {
    switch ($action) {
        // ------------------------------------------------------------------
        case 'search': {
            $ci = input_date($_GET, 'check_in');
            $co = input_date($_GET, 'check_out');
            $errors = Availability::validateStay($ci, $co);
            if ($errors) {
                json_fail(reset($errors), 422, ['errors' => $errors]);
            }
            Availability::expireStaleHolds();
            $adults = input_int($_GET, 'adults', 1, 1, 20);
            $children = input_int($_GET, 'children', 0, 0, 20);
            $rooms = input_int($_GET, 'rooms', 1, 1, Settings::int('max_rooms_per_booking', 4));
            $nights = nights_between($ci, $co);

            $types = Availability::searchTypes(['check_in' => $ci, 'check_out' => $co]);
            $out = [];
            $totalFree = 0;
            foreach ($types as $t) {
                $capAdults = (int) $t['capacity_adults'];
                $capTotal = $capAdults + (int) $t['capacity_children'];
                $roomsNeeded = max($rooms, (int) ceil($adults / max(1, $capAdults)), (int) ceil(($adults + $children) / max(1, $capTotal)));
                $totalFree += (int) $t['available_count'];
                $out[] = [
                    'id'                => (int) $t['id'],
                    'name'              => $t['name'],
                    'slug'              => $t['slug'],
                    'short_description' => $t['short_description'],
                    'image'             => asset($t['image']),
                    'base_price'        => (float) $t['base_price'],
                    'size_sqm'          => (int) $t['size_sqm'],
                    'bed_type'          => $t['bed_type'],
                    'capacity_adults'   => $capAdults,
                    'capacity_children' => (int) $t['capacity_children'],
                    'available'         => (int) $t['available_count'],
                    'rooms_needed'      => $roomsNeeded,
                    'fits'              => (int) $t['available_count'] >= $roomsNeeded,
                    'stay_price'        => round((float) $t['base_price'] * $nights * $roomsNeeded, 2),
                    'price_label'       => money($t['base_price']),
                    'stay_label'        => money((float) $t['base_price'] * $nights * $roomsNeeded),
                ];
            }
            json_ok('', [
                'nights' => $nights,
                'check_in' => $ci,
                'check_out' => $co,
                'dates_label' => format_date($ci, 'D j M') . ' – ' . format_date($co, 'D j M Y'),
                'total_free' => $totalFree,
                'types' => $out,
            ]);
        }

        // ------------------------------------------------------------------
        case 'rooms': {
            $ci = input_date($_GET, 'check_in');
            $co = input_date($_GET, 'check_out');
            if (Availability::validateStay($ci, $co)) {
                json_fail('Please choose valid dates.');
            }
            $typeIds = input_int_list($_GET, 'types');
            $rooms = Availability::availableRooms($ci, $co, $typeIds);
            $out = [];
            foreach ($rooms as $r) {
                $out[] = [
                    'id' => (int) $r['id'],
                    'room_number' => $r['room_number'],
                    'floor' => (int) $r['floor'],
                    'room_type_id' => (int) $r['room_type_id'],
                    'type_name' => $r['type_name'],
                ];
            }
            json_ok('', ['rooms' => $out]);
        }

        // ------------------------------------------------------------------
        case 'quote': {
            require_post();
            csrf_verify();
            $req = BookingService::normaliseInput($data);
            $quote = Pricing::quote($req['check_in'], $req['check_out'], $req['adults'], $req['children'], $req['rooms'], $req['services']);
            $quote['labels'] = [
                'subtotal' => money($quote['subtotal']),
                'services_amount' => money($quote['services_amount']),
                'discount_amount' => '−' . money($quote['discount_amount']),
                'tax_amount' => money($quote['tax_amount']),
                'total_amount' => money($quote['total_amount']),
            ];
            foreach ($quote['room_lines'] as &$l) {
                $l['total_label'] = money($l['total']);
                $l['rate_label'] = money($l['nightly_rate']);
            }
            unset($l);
            foreach ($quote['service_lines'] as &$l) {
                $l['total_label'] = money($l['total']);
            }
            unset($l);
            json_ok('', $quote);
        }

        // ------------------------------------------------------------------
        case 'create': {
            require_post();
            csrf_verify();
            $user = require_login();
            if (empty($data['accept_policy'])) {
                throw new AppException('Please confirm you have read the cancellation policy.', 422, ['accept_policy' => 'Please tick to confirm.']);
            }
            $booking = BookingService::create((int) $user['id'], $data);

            $message = 'Your reservation is held for ' . Settings::int('pending_hold_minutes', 30) . ' minutes. Complete payment from My stays to confirm it.';
            if (($data['payment_option'] ?? 'pay_now') === 'pay_now') {
                try {
                    BookingService::pay($booking['id'], $user, 'simulated_card');
                    $message = 'Reservation confirmed. We look forward to welcoming you.';
                } catch (AppException $e) {
                    $message = 'Your rooms are held, but the payment did not go through: ' . $e->getMessage() . ' You can retry from My stays.';
                }
            }
            $full = BookingService::find($booking['id']);
            if ($full) {
                $g = $full['primary_guest'];
                Mailer::send(
                    (string) ($g['email'] ?? $user['email']),
                    'Your Aurelia Grand reservation ' . $full['booking_reference'],
                    "Dear {$g['first_name']},\n\nReservation: {$full['booking_reference']}\nStatus: " . label($full['booking_status'])
                    . "\nArrive: " . format_date($full['check_in']) . "\nDepart: " . format_date($full['check_out'])
                    . "\nRooms: " . implode(', ', array_column($full['rooms'], 'room_number'))
                    . "\nTotal: " . money($full['total_amount'], true) . "\nPaid: " . money($full['net_paid'], true)
                    . "\n\nWe look forward to welcoming you.\n— Aurelia Grand"
                );
            }
            $redirect = 'booking-confirmation.php?ref=' . rawurlencode($booking['reference']);
            if (is_ajax()) {
                flash('success', $message);
                json_ok($message, ['redirect' => url($redirect), 'reference' => $booking['reference']]);
            }
            flash('success', $message);
            redirect($redirect);
        }

        // ------------------------------------------------------------------
        case 'pay': {
            require_post();
            csrf_verify();
            $user = require_login();
            $id = input_int($data, 'booking_id', 0);
            $result = BookingService::pay($id, $user, 'simulated_card');
            $b = BookingService::find($id);
            respond(true, 'Payment of ' . money($result['amount'], true) . ' received (simulated). Your reservation is confirmed.', 'booking-confirmation.php?ref=' . rawurlencode($b['booking_reference']));
        }

        // ------------------------------------------------------------------
        case 'cancel': {
            require_post();
            csrf_verify();
            $user = require_login();
            $id = input_int($data, 'booking_id', 0);
            $result = BookingService::cancel($id, $user, input_str($data, 'reason', 255));
            $msg = 'Your reservation has been cancelled.';
            if ($result['refund'] > 0) {
                $msg .= ' A refund of ' . money($result['refund'], true) . ' has been issued (simulated).';
            }
            if ($result['fee'] > 0) {
                $msg .= ' A cancellation fee of ' . money($result['fee'], true) . ' was retained under the policy.';
            }
            respond(true, $msg, 'my-bookings.php');
        }

        // ------------------------------------------------------------------
        case 'subscribe': {
            require_post();
            csrf_verify();
            $email = mb_strtolower(input_str($data, 'email', 190));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new AppException('Please enter a valid email address.');
            }
            Database::run('INSERT IGNORE INTO newsletter_subscribers (email) VALUES (?)', [$email]);
            respond(true, 'Thank you. The next letter from Aurelia will reach ' . $email . '.', 'index.php');
        }

        default:
            abort(404, 'Unknown action.');
    }
} catch (AppException $e) {
    if (is_ajax()) {
        json_fail($e->getMessage(), $e->status(), ['errors' => $e->errors()]);
    }
    flash('error', $e->getMessage());
    redirect_back('index.php');
}
