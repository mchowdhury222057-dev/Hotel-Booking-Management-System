<?php
/**
 * Service-level tests against the real development database.
 *
 *   C:/xampp/php/php.exe tests/run.php            (re-imports database/schema.sql first)
 *   C:/xampp/php/php.exe tests/run.php --no-reset (run on the current data)
 *
 * The suite creates and modifies reservations. It refuses to run unless APP_ENV is development.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/config/bootstrap.php';

// ---------------------------------------------------------------------------
// Child mode for the concurrency test: try to book a room while the parent holds the lock.
// ---------------------------------------------------------------------------
if (($argv[1] ?? '') === '--child') {
    $in = json_decode((string) base64_decode($argv[2] ?? ''), true);
    try {
        $b = BookingService::create(5, $in);
        echo json_encode(['ok' => true, 'reference' => $b['reference']]);
    } catch (AppException $e) {
        echo json_encode(['ok' => false, 'status' => $e->status(), 'message' => $e->getMessage()]);
    }
    exit;
}

if (!is_dev()) {
    fwrite(STDERR, "Refusing to run: APP_ENV is not development.\n");
    exit(1);
}

$php = PHP_BINARY;
if (!in_array('--no-reset', $argv, true)) {
    $mysql = getenv('MYSQL_BIN') ?: 'C:/xampp/mysql/bin/mysql.exe';
    $schema = APP_ROOT . '/database/schema.sql';
    $dbName = (string) app_config('db', 'name');
    $auth = escapeshellarg($mysql)
        . ' -h ' . escapeshellarg((string) app_config('db', 'host'))
        . ' -P ' . (int) app_config('db', 'port')
        . ' -u ' . escapeshellarg((string) app_config('db', 'user'))
        . (app_config('db', 'pass') !== '' ? ' -p' . escapeshellarg((string) app_config('db', 'pass')) : '');
    // schema.sql imports into an existing database, so make sure it exists first.
    exec($auth . ' -e ' . escapeshellarg('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $dbName) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci') . ' 2>&1', $out, $code);
    if ($code === 0) {
        exec($auth . ' ' . escapeshellarg($dbName) . ' < ' . escapeshellarg($schema) . ' 2>&1', $out, $code);
    }
    if ($code !== 0) {
        fwrite(STDERR, "Schema import failed:\n" . implode("\n", $out) . "\n");
        exit(1);
    }
    Database::setConnection(null);
    Settings::flush();
    echo "Database re-imported from schema.sql\n\n";
}

// ---------------------------------------------------------------------------
// Tiny test harness
// ---------------------------------------------------------------------------
$results = ['pass' => 0, 'fail' => 0];
function test(string $name, callable $fn): void
{
    global $results;
    try {
        $fn();
        $results['pass']++;
        echo "  \033[32mPASS\033[0m {$name}\n";
    } catch (Throwable $e) {
        $results['fail']++;
        echo "  \033[31mFAIL\033[0m {$name}\n       " . get_class($e) . ': ' . $e->getMessage() . "\n";
    }
}
function check(bool $cond, string $message): void
{
    if (!$cond) {
        throw new RuntimeException($message);
    }
}
/** Asserts that $fn throws an AppException with the given HTTP-like status. */
function expect_app_error(callable $fn, int $status, string $what): AppException
{
    try {
        $fn();
    } catch (AppException $e) {
        check($e->status() === $status, "{$what}: expected status {$status}, got {$e->status()} ({$e->getMessage()})");
        return $e;
    }
    throw new RuntimeException("{$what}: no exception thrown");
}
function day(int $offset): string
{
    return (new DateTimeImmutable('today'))->modify(($offset >= 0 ? '+' : '') . $offset . ' days')->format('Y-m-d');
}
function booking_input(string $ci, string $co, array $rooms, array $roomIds = [], array $extra = []): array
{
    return array_merge([
        'check_in' => $ci, 'check_out' => $co, 'adults' => 2, 'children' => 0,
        'rooms' => $rooms, 'room_ids' => $roomIds, 'services' => [],
        'guest' => ['first_name' => 'Test', 'last_name' => 'Guest', 'email' => 'test.guest@example.test', 'phone' => '+880 1711 000000'],
    ], $extra);
}

$admin = Auth::findById(1);
$front = Auth::findById(2);      // front office staff
$super = Auth::findById(3);      // housekeeping supervisor
$attendant = Auth::findById(4);  // housekeeping attendant (not supervisor)
$guest = Auth::findById(5);
$otherGuest = Auth::findById(6);

// A category and two of its rooms that are free far in the future.
$typeId = (int) Database::value("SELECT id FROM room_types WHERE slug = 'deluxe-king'");
$typeRooms = Database::fetchAll("SELECT id, room_number FROM rooms WHERE room_type_id = ? AND operational_status NOT IN ('maintenance','out_of_service') ORDER BY id", [$typeId]);
$roomA = (int) $typeRooms[0]['id'];

echo "Database & seed\n";
test('17 required tables exist (plus security tables)', function () {
    $required = ['roles', 'users', 'staff', 'room_types', 'rooms', 'room_images', 'amenities', 'room_type_amenities', 'services', 'bookings',
                 'booking_rooms', 'booking_guests', 'booking_services', 'payments', 'housekeeping_tasks', 'activity_logs', 'hotel_settings'];
    $have = array_column(Database::fetchAll("SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE()"), 't');
    check(!array_diff($required, $have), 'Missing: ' . implode(', ', array_diff($required, $have)));
});
test('seed volumes meet the specification', function () {
    check((int) Database::value('SELECT COUNT(*) FROM roles') === 3, 'roles');
    check((int) Database::value('SELECT COUNT(*) FROM rooms') >= 12, 'rooms >= 12');
    check((int) Database::value('SELECT COUNT(*) FROM room_types') >= 5, 'room types >= 5');
    check((int) Database::value('SELECT COUNT(*) FROM amenities') >= 10, 'amenities >= 10');
    check((int) Database::value('SELECT COUNT(*) FROM services') >= 6, 'services >= 6');
    check((int) Database::value('SELECT COUNT(*) FROM bookings') >= 5, 'bookings');
    check((int) Database::value('SELECT COUNT(*) FROM housekeeping_tasks') >= 3, 'housekeeping tasks');
});
test('admin password hash verifies', function () {
    check(password_verify('Admin@12345', (string) Database::value("SELECT password_hash FROM users WHERE email = 'admin@aureliagrand.test'")), 'admin hash');
});
test('foreign keys reject orphan rows', function () {
    try {
        Database::run('INSERT INTO booking_rooms (booking_id, room_id, room_type_id, nightly_rate, nights, line_total) VALUES (999999, 1, 1, 1, 1, 1)');
    } catch (PDOException $e) {
        check((int) $e->errorInfo[1] === 1452, 'expected FK error 1452');
        return;
    }
    throw new RuntimeException('orphan row accepted');
});
test('unique constraints (email, room number) raise 1062', function () {
    foreach ([
        "INSERT INTO users (role_id, first_name, last_name, email, password_hash) VALUES (3, 'A', 'B', 'admin@aureliagrand.test', 'x')",
        "INSERT INTO rooms (room_number, room_type_id, floor) VALUES ('101', 1, 1)",
    ] as $sql) {
        try {
            Database::run($sql);
            throw new RuntimeException('duplicate accepted: ' . $sql);
        } catch (PDOException $e) {
            check((int) $e->errorInfo[1] === 1062, 'expected 1062');
        }
    }
});
test('financial rows cannot be deleted while referenced (ON DELETE RESTRICT)', function () {
    $bid = (int) Database::value('SELECT booking_id FROM payments LIMIT 1');
    try {
        Database::run('DELETE FROM bookings WHERE id = ?', [$bid]);
    } catch (PDOException $e) {
        check((int) $e->errorInfo[1] === 1451, 'expected 1451');
        return;
    }
    throw new RuntimeException('booking with payments was deleted');
});

echo "\nPricing\n";
test('2-night quote = rooms + VAT (15%)', function () use ($typeId) {
    $rate = (float) Database::value('SELECT base_price FROM room_types WHERE id = ?', [$typeId]);
    $q = Pricing::quote(day(100), day(102), 2, 0, [$typeId => 1]);
    check(abs($q['subtotal'] - $rate * 2) < 0.001, 'subtotal');
    check(abs($q['tax_amount'] - round($rate * 2 * 0.15, 2)) < 0.01, 'tax');
    check(abs($q['total_amount'] - round($rate * 2 * 1.15, 2)) < 0.01, 'total');
});
test('7-night stay gets the long-stay discount before VAT', function () use ($typeId) {
    $rate = (float) Database::value('SELECT base_price FROM room_types WHERE id = ?', [$typeId]);
    $q = Pricing::quote(day(100), day(107), 2, 0, [$typeId => 1]);
    $expectedDiscount = round($rate * 7 * 0.10, 2);
    check(abs($q['discount_amount'] - $expectedDiscount) < 0.01, 'discount ' . $q['discount_amount']);
    check(abs($q['total_amount'] - round(($rate * 7 - $expectedDiscount) * 1.15, 2)) < 0.01, 'total');
});
test('services priced by unit (breakfast per guest per night)', function () use ($typeId) {
    $q = Pricing::quote(day(100), day(103), 2, 1, [$typeId => 1], [2 => 1]);
    $line = $q['service_lines'][0];
    check(abs($line['total'] - 1800 * 3 * 3) < 0.001, 'breakfast total ' . $line['total']);
});
test('capacity is enforced', function () use ($typeId) {
    expect_app_error(fn () => Pricing::quote(day(100), day(102), 5, 0, [$typeId => 1]), 422, 'capacity');
});
test('client-supplied prices are ignored', function () use ($typeId, $guest) {
    $in = booking_input(day(150), day(152), [$typeId => 1], [], ['total_amount' => 1, 'subtotal' => 1]);
    $b = BookingService::create((int) $guest['id'], $in);
    $row = Database::fetch('SELECT total_amount FROM bookings WHERE id = ?', [$b['id']]);
    check((float) $row['total_amount'] > 1000, 'server price used');
    BookingService::cancel($b['id'], $guest, 'test cleanup');
});

echo "\nAvailability & double booking\n";
$base = null;
test('booking a free room succeeds and blocks the same nights', function () use ($typeId, $roomA, $guest, &$base) {
    $base = BookingService::create((int) $guest['id'], booking_input(day(60), day(63), [$typeId => 1], [$roomA]));
    BookingService::pay($base['id'], $guest);
    check(!Availability::isRoomFree($roomA, day(61), day(62)), 'room still free inside the stay');
});
test('overlapping request for the same room is rejected (409)', function () use ($typeId, $roomA, $otherGuest) {
    expect_app_error(fn () => BookingService::create((int) $otherGuest['id'], booking_input(day(62), day(65), [$typeId => 1], [$roomA])), 409, 'overlap');
});
test('same-day turnover is allowed (check-in on previous check-out)', function () use ($typeId, $roomA, $otherGuest) {
    check(Availability::isRoomFree($roomA, day(63), day(65)), 'turnover blocked');
    $b = BookingService::create((int) $otherGuest['id'], booking_input(day(63), day(65), [$typeId => 1], [$roomA]));
    BookingService::cancel($b['id'], $otherGuest, 'test cleanup');
});
test('auto-assignment never double-books when a category sells out', function () use ($typeId, $typeRooms, $guest) {
    $n = count($typeRooms);
    $made = [];
    for ($i = 0; $i < $n; $i++) {
        $made[] = BookingService::create((int) $guest['id'], booking_input(day(200), day(202), [$typeId => 1]));
    }
    expect_app_error(fn () => BookingService::create((int) $guest['id'], booking_input(day(200), day(202), [$typeId => 1])), 409, 'sold out');
    $assigned = Database::fetchAll('SELECT room_id FROM booking_rooms WHERE booking_id IN (' . implode(',', array_map(fn ($b) => (int) $b['id'], $made)) . ')');
    check(count(array_unique(array_column($assigned, 'room_id'))) === $n, 'duplicate room assignment');
    foreach ($made as $b) {
        BookingService::cancel($b['id'], $guest, 'test cleanup');
    }
});
test('maintenance / out-of-service rooms are never sold', function () {
    $oos = (int) Database::value("SELECT id FROM rooms WHERE operational_status IN ('maintenance','out_of_service') LIMIT 1");
    $ids = array_map(fn ($r) => (int) $r['id'], Availability::availableRooms(day(300), day(302)));
    check(!in_array($oos, $ids, true), 'out-of-order room offered');
});
test('expired holds release rooms and are swept', function () use ($typeId, $guest) {
    $roomB = (int) Database::value("SELECT id FROM rooms WHERE room_type_id = ? AND operational_status = 'available' ORDER BY id DESC LIMIT 1", [$typeId]);
    $b = BookingService::create((int) $guest['id'], booking_input(day(80), day(82), [$typeId => 1], [$roomB]));
    check(!Availability::isRoomFree($roomB, day(80), day(82)), 'active hold should block');
    Database::run('UPDATE bookings SET hold_expires_at = NOW() - INTERVAL 1 MINUTE WHERE id = ?', [$b['id']]);
    check(Availability::isRoomFree($roomB, day(80), day(82)), 'stale hold still blocks');
    Availability::expireStaleHolds();
    check(Database::value('SELECT booking_status FROM bookings WHERE id = ?', [$b['id']]) === 'expired', 'not swept');
    expect_app_error(fn () => BookingService::pay($b['id'], $guest), 409, 'paying an expired hold');
});

echo "\nConcurrency (two connections)\n";
test('a competing request waits for the lock and then sees the first booking', function () use ($typeId, $guest, $php) {
    $roomC = (int) Database::value("SELECT id FROM rooms WHERE room_type_id = ? AND operational_status = 'available' ORDER BY id LIMIT 1 OFFSET 1", [$typeId]);
    $in = booking_input(day(90), day(92), [$typeId => 1], [$roomC]);
    $pdo = Database::connection();
    $pdo->beginTransaction();
    $pdo->query('SELECT id FROM rooms WHERE room_type_id = ' . $typeId . ' ORDER BY id FOR UPDATE')->fetchAll();

    $proc = proc_open([$php, __FILE__, '--child', base64_encode(json_encode($in))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, APP_ROOT);
    check(is_resource($proc), 'child process');
    usleep(1500000);                              // child is now blocked on FOR UPDATE
    $status = proc_get_status($proc);
    check($status['running'], 'child finished before the lock was released — lock not effective');

    $first = BookingService::create((int) $guest['id'], $in);   // runs inside the parent's open transaction
    $pdo->commit();

    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    proc_close($proc);
    $child = json_decode((string) $out, true);
    check(is_array($child), 'child output: ' . $out . $err);
    check($child['ok'] === false && $child['status'] === 409, 'second booking must be rejected, got: ' . $out);
    check((int) Database::value('SELECT COUNT(*) FROM booking_rooms br JOIN bookings b ON b.id = br.booking_id WHERE br.room_id = ? AND b.check_in = ?', [$roomC, day(90)]) === 1, 'exactly one booking for the room');
    BookingService::cancel($first['id'], $guest, 'test cleanup');
});

echo "\nState machine & permissions\n";
test('future stay cannot be checked in', function () use ($base, $front) {
    expect_app_error(fn () => BookingService::checkIn($base['id'], $front), 409, 'early check-in');
});
test('guest cannot check in; staff cannot confirm', function () use ($base, $guest, $front) {
    expect_app_error(fn () => BookingService::checkIn($base['id'], $guest), 403, 'guest check-in');
    expect_app_error(fn () => BookingService::confirm($base['id'], $front), 403, 'staff confirm');
});
test('another guest cannot cancel or pay my booking', function () use ($base, $otherGuest) {
    expect_app_error(fn () => BookingService::cancel($base['id'], $otherGuest), 403, 'foreign cancel');
    check(!BookingService::canView(BookingService::find($base['id']), $otherGuest), 'foreign view');
});
test("arrival today: check-in → room occupied → check-out blocked until paid → dirty + task", function () use ($front, $admin) {
    $id = (int) Database::value("SELECT b.id FROM bookings b WHERE b.check_in = CURDATE() AND b.booking_status = 'confirmed' LIMIT 1");
    check($id > 0, 'seed arrival missing');
    $roomId = (int) Database::value('SELECT room_id FROM booking_rooms WHERE booking_id = ?', [$id]);
    Database::run("UPDATE rooms SET housekeeping_status = 'inspected', operational_status = 'available' WHERE id = ?", [$roomId]);
    BookingService::checkIn($id, $front);
    check(Database::value('SELECT operational_status FROM rooms WHERE id = ?', [$roomId]) === 'occupied', 'room not occupied');
    expect_app_error(fn () => RoomService::setOperationalStatus($roomId, 'available', $admin), 409, 'override occupied room');
    $b = BookingService::find($id);
    if ($b['balance_due'] > 0) {
        expect_app_error(fn () => BookingService::checkOut($id, $front), 409, 'check-out with balance');
        BookingService::recordDeskPayment($id, $front, $b['balance_due'], 'cash');
    }
    BookingService::checkOut($id, $front);
    $room = Database::fetch('SELECT operational_status, housekeeping_status FROM rooms WHERE id = ?', [$roomId]);
    check($room['operational_status'] === 'available' && $room['housekeeping_status'] === 'dirty', 'room after checkout: ' . json_encode($room));
    check((int) Database::value("SELECT COUNT(*) FROM housekeeping_tasks WHERE booking_id = ? AND task_type = 'checkout_clean'", [$id]) === 1, 'turnover task');
});
test('check-in refused while the room is dirty', function () use ($front, $typeId, $guest) {
    $roomD = (int) Database::value("SELECT id FROM rooms WHERE room_type_id = ? AND operational_status = 'available' AND id NOT IN (SELECT br.room_id FROM booking_rooms br JOIN bookings b ON b.id = br.booking_id WHERE b.check_in <= CURDATE() AND b.check_out > CURDATE() AND b.booking_status IN ('confirmed','checked_in','pending')) ORDER BY id DESC LIMIT 1", [$typeId]);
    check($roomD > 0, 'no free room today');
    $b = BookingService::create((int) $guest['id'], booking_input(day(0), day(1), [$typeId => 1], [$roomD]));
    BookingService::pay($b['id'], $guest);
    Database::run("UPDATE rooms SET housekeeping_status = 'dirty' WHERE id = ?", [$roomD]);
    expect_app_error(fn () => BookingService::checkIn($b['id'], $front), 409, 'dirty room check-in');
    Database::run("UPDATE rooms SET housekeeping_status = 'clean' WHERE id = ?", [$roomD]);
});

echo "\nCancellation policy\n";
test('free cancellation > 48h before arrival refunds everything', function () use ($base, $guest) {
    $q = BookingService::cancellationQuote(Database::fetch('SELECT * FROM bookings WHERE id = ?', [$base['id']]));
    check($q['allowed'] && $q['fee'] == 0.0 && $q['refund'] > 0, json_encode($q));
    $r = BookingService::cancel($base['id'], $guest, 'Plans changed');
    check($r['fee'] == 0.0 && $r['refund'] > 0, 'refund');
    check((int) Database::value("SELECT COUNT(*) FROM payments WHERE booking_id = ? AND payment_type = 'refund'", [$base['id']]) === 1, 'refund row');
    check(Database::value('SELECT payment_status FROM bookings WHERE id = ?', [$base['id']]) === 'refunded', 'payment status');
});
test('late cancellation keeps 50% of the first night', function () use ($typeId, $guest) {
    $b = BookingService::create((int) $guest['id'], booking_input(day(1), day(3), [$typeId => 1]));
    BookingService::pay($b['id'], $guest);
    $rate = (float) Database::value('SELECT nightly_rate FROM booking_rooms WHERE booking_id = ?', [$b['id']]);
    $r = BookingService::cancel($b['id'], $guest);
    check(abs($r['fee'] - round($rate * 0.5, 2)) < 0.01, 'fee ' . $r['fee']);
});
test('cancelled bookings cannot be cancelled again', function () use ($base, $admin) {
    expect_app_error(fn () => BookingService::cancel($base['id'], $admin), 409, 'double cancel');
});

echo "\nHousekeeping\n";
test('attendant cannot inspect; supervisor can; room becomes inspected', function () use ($super, $attendant) {
    $roomId = (int) Database::value("SELECT id FROM rooms WHERE operational_status = 'available' ORDER BY id LIMIT 1");
    Database::run("UPDATE rooms SET housekeeping_status = 'dirty' WHERE id = ?", [$roomId]);
    $taskId = HousekeepingService::create(['room_id' => $roomId, 'task_type' => 'checkout_clean', 'priority' => 'high', 'assigned_staff_id' => $attendant['staff_id']], $super);
    expect_app_error(fn () => HousekeepingService::create(['room_id' => $roomId, 'task_type' => 'deep_clean'], $attendant), 403, 'attendant creating tasks');
    HousekeepingService::start($taskId, $attendant);
    check(Database::value('SELECT housekeeping_status FROM rooms WHERE id = ?', [$roomId]) === 'in_progress', 'in progress');
    HousekeepingService::complete($taskId, $attendant, 'Linen changed');
    check(Database::value('SELECT housekeeping_status FROM rooms WHERE id = ?', [$roomId]) === 'clean', 'clean');
    expect_app_error(fn () => HousekeepingService::inspect($taskId, $attendant), 403, 'attendant inspect');
    HousekeepingService::inspect($taskId, $super);
    check(Database::value('SELECT housekeeping_status FROM rooms WHERE id = ?', [$roomId]) === 'inspected', 'inspected');
    check(count(HousekeepingService::find($taskId)['history']) >= 4, 'history recorded');
});
test('colleague cannot complete a task assigned to someone else', function () use ($super, $attendant, $front) {
    $roomId = (int) Database::value('SELECT id FROM rooms ORDER BY id DESC LIMIT 1');
    $taskId = HousekeepingService::create(['room_id' => $roomId, 'task_type' => 'turndown', 'assigned_staff_id' => $attendant['staff_id']], $super);
    expect_app_error(fn () => HousekeepingService::complete($taskId, $front), 403, 'foreign complete');
    HousekeepingService::cancel($taskId, $super);
});

echo "\nRooms admin\n";
test('category with rooms cannot be deleted', function () use ($typeId, $admin) {
    expect_app_error(fn () => RoomService::deleteType($typeId, $admin), 409, 'delete used category');
});
test('room create, duplicate number rejected, delete unused room', function () use ($typeId, $admin) {
    $id = RoomService::saveRoom(null, ['room_number' => 'T-901', 'room_type_id' => $typeId, 'floor' => 9], $admin);
    expect_app_error(fn () => RoomService::saveRoom(null, ['room_number' => 'T-901', 'room_type_id' => $typeId, 'floor' => 9], $admin), 422, 'duplicate room');
    RoomService::deleteRoom($id, $admin);
    check(!Database::value('SELECT id FROM rooms WHERE id = ?', [$id]), 'room not deleted');
});
test('manual status cannot be set to occupied/reserved', function () use ($admin) {
    expect_app_error(fn () => RoomService::setOperationalStatus(1, 'occupied', $admin), 422, 'manual occupied');
});

echo "\nSecurity helpers\n";
test('safe_redirect_target rejects external targets', function () {
    foreach (['https://evil.test', '//evil.test', '/\\evil.test', "javascript:alert(1)", "\nLocation: x"] as $bad) {
        check(safe_redirect_target($bad, 'index.php') === 'index.php', 'accepted: ' . $bad);
    }
    check(safe_redirect_target('my-bookings.php', 'x') === 'my-bookings.php', 'internal rejected');
});
test('e() escapes HTML and quotes', function () {
    check(e('<script>"x"\'</script>') === '&lt;script&gt;&quot;x&quot;&#039;&lt;/script&gt;', e('<script>"x"\'</script>'));
});
test('login is throttled after 5 failures', function () {
    $email = 'throttle-' . random_code(6) . '@example.test';
    for ($i = 0; $i < 5; $i++) {
        try {
            Auth::attempt($email, 'wrong-password', false);
        } catch (AppException $e) {
        }
    }
    expect_app_error(fn () => Auth::attempt($email, 'wrong-password', false), 429, 'throttle');
});
test('upload rejects a PHP file disguised as an image', function () {
    $tmp = tempnam(sys_get_temp_dir(), 'ag');
    file_put_contents($tmp, "<?php echo 'pwned';");
    expect_app_error(fn () => Upload::image(['name' => 'x.jpg', 'type' => 'image/jpeg', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)], 'rooms'), 422, 'php upload');
    unlink($tmp);
});
test('password reset tokens are single-use', function () {
    Auth::requestPasswordReset('guest@aureliagrand.test');
    $log = (string) file_get_contents(APP_ROOT . '/storage/logs/mail.log');
    preg_match_all('/token=([a-f0-9]{64})/', $log, $m);
    $token = end($m[1]);
    check((bool) $token, 'token not found in mail log');
    Auth::resetPassword($token, 'Guest@12345', 'Guest@12345');
    check(Auth::findResetToken($token) === null, 'token reusable');
});

echo "\n" . ($results['fail'] === 0 ? "\033[32m" : "\033[31m") . "{$results['pass']} passed, {$results['fail']} failed\033[0m\n";
exit($results['fail'] === 0 ? 0 : 1);
