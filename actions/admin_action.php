<?php
/**
 * Back-office endpoints (admin + staff). POST only, CSRF-checked, role-checked per action.
 * All rules live in lib/ services; this file only maps requests to service calls.
 *
 * Reservations : confirm, check-in, check-out, cancel, record-payment, assign-staff, reassign-room
 * Rooms        : update-room-status, update-housekeeping, save-type, delete-type, upload-image,
 *                delete-image, primary-image, save-room, delete-room
 * Housekeeping : task-create, task-assign, task-start, task-complete, task-inspect, task-cancel, task-note
 * Staff        : staff-create, staff-update
 * Settings     : settings-update
 */
require dirname(__DIR__) . '/config/bootstrap.php';

require_post();
$actor = require_role(['admin', 'staff']);
csrf_verify();

$in = request_data();
$action = (string) ($in['action'] ?? '');
$id = input_int($in, 'id', 0);

/** Success: JSON for fetch, flash + back for forms. */
$done = static function (string $message, array $data = []): never {
    if (is_ajax()) {
        json_ok($message, $data);
    }
    flash('success', $message);
    if (!empty($data['warning'])) {
        flash('warning', $data['warning']);
    }
    redirect_back('admin/index.php');
};

$adminOnly = static function () use ($actor): void {
    if ($actor['role'] !== 'admin') {
        throw new AppException('Only an administrator can do this.', 403);
    }
};

try {
    switch ($action) {
        // ------------------------------------------------------------ reservations
        case 'confirm':
            BookingService::confirm($id, $actor);
            $done('Reservation confirmed. The guest will pay at the hotel.');

        case 'check-in':
            BookingService::checkIn($id, $actor);
            $done('Guest checked in. Welcome them home.');

        case 'check-out':
            BookingService::checkOut($id, $actor);
            $done('Guest checked out. The room has been sent to housekeeping.');

        case 'cancel': {
            $adminOnly();
            $r = BookingService::cancel($id, $actor, input_str($in, 'reason', 255), !empty($in['waive_fee']));
            $msg = 'Reservation cancelled.';
            if ($r['refund'] > 0) {
                $msg .= ' ' . money($r['refund'], true) . ' refunded (simulated).';
            }
            if ($r['fee'] > 0) {
                $msg .= ' Fee retained: ' . money($r['fee'], true) . '.';
            }
            $done($msg, $r);
        }

        case 'record-payment': {
            $amount = input_decimal($in, 'amount');
            if ($amount === null) {
                throw new AppException('Please enter an amount.', 422, ['amount' => 'Please enter an amount.']);
            }
            BookingService::recordDeskPayment($id, $actor, $amount, (string) ($in['method'] ?? ''), input_str($in, 'note', 255));
            $done('Payment of ' . money($amount, true) . ' recorded.');
        }

        case 'assign-staff': {
            $staffId = input_int($in, 'staff_id', 0);
            BookingService::assignStaff($id, $staffId > 0 ? $staffId : null, $actor);
            $done($staffId > 0 ? 'Reservation assigned.' : 'Assignment removed.');
        }

        case 'reassign-room':
            BookingService::reassignRoom($id, input_int($in, 'from_room_id', 0), input_int($in, 'to_room_id', 0), $actor);
            $done('Room changed.');

        // ------------------------------------------------------------ rooms
        case 'update-room-status': {
            $adminOnly();
            $status = (string) ($in['status'] ?? '');
            $r = RoomService::setOperationalStatus(input_int($in, 'room_id', 0), $status, $actor, input_str($in, 'note', 255));
            $room = Database::fetch('SELECT room_number, operational_status, housekeeping_status FROM rooms WHERE id = ?', [input_int($in, 'room_id', 0)]);
            $done('Room ' . ($room['room_number'] ?? '') . ' set to ' . strtolower(label($status)) . '.', ['warning' => $r['warning'], 'room' => $room]);
        }

        case 'update-housekeeping': {
            $roomId = input_int($in, 'room_id', 0);
            $status = (string) ($in['status'] ?? '');
            RoomService::setHousekeepingStatus($roomId, $status, $actor);
            $room = Database::fetch('SELECT room_number, operational_status, housekeeping_status FROM rooms WHERE id = ?', [$roomId]);
            $done('Room ' . ($room['room_number'] ?? '') . ' marked ' . strtolower(label($status)) . '.', ['room' => $room]);
        }

        case 'save-type': {
            $adminOnly();
            $typeId = RoomService::saveType($id > 0 ? $id : null, $in, $actor);
            if (!empty($_FILES['image']['name'])) {
                RoomService::addImage($typeId, $_FILES['image'], input_str($in, 'image_alt', 255) ?: input_str($in, 'name', 100), $actor);
            }
            if (is_ajax()) {
                json_ok('Room category saved.', ['id' => $typeId]);
            }
            flash('success', $id > 0 ? 'Room category updated.' : 'Room category created.');
            redirect('admin/rooms.php', ['tab' => 'categories', 'edit' => $typeId]);
        }

        case 'delete-type':
            $adminOnly();
            RoomService::deleteType($id, $actor);
            if (is_ajax()) {
                json_ok('Room category deleted.');
            }
            flash('success', 'Room category deleted.');
            redirect('admin/rooms.php', ['tab' => 'categories']);

        case 'upload-image':
            $adminOnly();
            if (empty($_FILES['image']) || ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                throw new AppException('Please choose a photograph to upload.', 422, ['image' => 'Please choose a photograph.']);
            }
            RoomService::addImage($id, $_FILES['image'], input_str($in, 'image_alt', 255), $actor);
            $done('Photograph uploaded.');

        case 'delete-image':
            $adminOnly();
            RoomService::deleteImage($id, $actor);
            $done('Photograph removed.');

        case 'primary-image':
            $adminOnly();
            RoomService::setPrimaryImage($id, $actor);
            $done('Cover photograph changed.');

        case 'save-room': {
            $adminOnly();
            $roomId = RoomService::saveRoom($id > 0 ? $id : null, $in, $actor);
            $done($id > 0 ? 'Room updated.' : 'Room added.', ['id' => $roomId]);
        }

        case 'delete-room':
            $adminOnly();
            RoomService::deleteRoom($id, $actor);
            $done('Room deleted.');

        // ------------------------------------------------------------ housekeeping
        case 'task-create':
            HousekeepingService::create($in, $actor);
            $done('Task created.');

        case 'task-assign': {
            $staffId = input_int($in, 'staff_id', 0);
            HousekeepingService::assign($id, $staffId > 0 ? $staffId : null, $actor);
            $done('Task assigned.');
        }

        case 'task-start':
            HousekeepingService::start($id, $actor);
            $done('Task started. The room is now being serviced.');

        case 'task-complete':
            HousekeepingService::complete($id, $actor, input_str($in, 'note', 500));
            $done('Task completed.');

        case 'task-inspect':
            HousekeepingService::inspect($id, $actor);
            $done('Room inspected and ready for arrival.');

        case 'task-cancel':
            HousekeepingService::cancel($id, $actor);
            $done('Task cancelled.');

        case 'task-note':
            HousekeepingService::addNote($id, $actor, input_str($in, 'note', 500));
            $done('Note added.');

        // ------------------------------------------------------------ staff
        case 'staff-create':
            $adminOnly();
            StaffService::create($in, $actor);
            $done('Staff account created. Share the temporary password securely.');

        case 'staff-update':
            $adminOnly();
            StaffService::update($id, $in, $actor);
            $done('Staff member updated.');

        // ------------------------------------------------------------ settings
        case 'settings-update':
            $adminOnly();
            Settings::update($in, (int) $actor['id']);
            $done('Hotel settings saved.');

        default:
            throw new AppException('Unknown action.', 404);
    }
} catch (AppException $e) {
    if ($e->status() === 403) {
        ActivityLog::record('security.denied', 'user', (int) $actor['id'], "Denied admin action '{$action}'");
    }
    if (is_ajax()) {
        json_fail($e->getMessage(), $e->status(), ['errors' => $e->errors()]);
    }
    if ($e->errors()) {
        $_SESSION['_errors'] = $e->errors();
        remember_input($in);
    }
    flash('error', $e->getMessage());
    redirect_back('admin/index.php');
}
