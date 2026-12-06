#!/usr/bin/env bash
# HTTP smoke tests: drive the real application through Apache with curl.
#   bash tests/http_smoke.sh [base_url]
# Requires Apache + MariaDB running and a freshly imported schema (php tests/run.php re-imports it).
set -u
BASE="${1:-http://localhost/hotel-booking-management-system}"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
PASS=0; FAIL=0
STAMP="$(date +%s)"

ok()   { PASS=$((PASS+1)); printf '  \033[32mPASS\033[0m %s\n' "$1"; }
bad()  { FAIL=$((FAIL+1)); printf '  \033[31mFAIL\033[0m %s\n       %s\n' "$1" "${2:-}"; }
expect() { # name expected actual [detail]
  if [ "$2" = "$3" ]; then ok "$1"; else bad "$1" "expected '$2', got '$3' ${4:-}"; fi
}
contains() { # name needle file
  if grep -q -- "$2" "$3"; then ok "$1"; else bad "$1" "'$2' not found"; fi
}
day() { date -d "+$1 day" +%F 2>/dev/null || date -v+"$1"d +%F; }

# csrf <jar> <path> : fetch a page and print its CSRF token
csrf() { curl -s -b "$1" -c "$1" "$BASE/$2" | sed -n 's/.*name="csrf-token" content="\([^"]*\)".*/\1/p' | head -1; }
# post <jar> <path> <curl data args...> : prints "status redirect"
post() { local jar="$1" path="$2"; shift 2; curl -s -o "$TMP/body" -w '%{http_code} %{redirect_url}' -b "$jar" -c "$jar" "$@" "$BASE/$path"; }
# ajax <jar> <path> <token> <curl data args...> : prints status, body in $TMP/body
ajax() { local jar="$1" path="$2" tok="$3"; shift 3; curl -s -o "$TMP/body" -w '%{http_code}' -b "$jar" -c "$jar" -H 'X-Requested-With: fetch' -H 'Accept: application/json' -H "X-CSRF-Token: $tok" "$@" "$BASE/$path"; }
json() { php -r '$j=json_decode(file_get_contents($argv[1]),true); $v=$j; foreach (explode(".", $argv[2]) as $k) { $v = is_array($v) && array_key_exists($k,$v) ? $v[$k] : null; } echo is_bool($v) ? ($v?"true":"false") : (is_scalar($v) ? $v : ""); ' "$TMP/body" "$1"; }
PHP_BIN="${PHP_BIN:-C:/xampp/php/php.exe}"; php() { "$PHP_BIN" "$@"; }

GUEST="$TMP/guest"; ADMIN="$TMP/admin"; OTHER="$TMP/other"; STAFF="$TMP/staff"; ANON="$TMP/anon"
EMAIL="smoke.$STAMP@example.test"
CI="$(day 40)"; CO="$(day 43)"

echo "Public pages"
for p in index.php rooms.php "rooms.php?check_in=$CI&check_out=$CO&only_available=1" login.php register.php forgot-password.php; do
  expect "GET /$p" 200 "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/$p")"
done
for p in config/config.php lib/Auth.php database/schema.sql storage/logs/app.log tests/run.php package.json; do
  expect "protected /$p is not served" 404 "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/$p")"
done

echo "1-3. Registration and sign-in"
T="$(csrf "$GUEST" register.php)"
R="$(post "$GUEST" actions/auth_action.php --data-urlencode "csrf_token=$T" -d action=register -d first_name=Smoke -d last_name=Tester \
     --data-urlencode "email=$EMAIL" --data-urlencode 'phone=+880 1711 223344' -d password=Smoke@12345 -d password_confirm=Smoke@12345 -d terms=1)"
expect "1. guest registration redirects to My stays" "303 $BASE/my-bookings.php" "$R"
T="$(csrf "$ANON" login.php)"
R="$(post "$ANON" actions/auth_action.php --data-urlencode "csrf_token=$T" -d action=login --data-urlencode "email=$EMAIL" -d password=wrong-pass)"
expect "3. invalid login is rejected (back to login)" "303 $BASE/login.php" "$R"
T="$(csrf "$ANON" login.php)"
R="$(post "$ANON" actions/auth_action.php --data-urlencode "csrf_token=$T" -d action=login --data-urlencode "email=$EMAIL" -d password=Smoke@12345)"
expect "2. guest login succeeds" "303 $BASE/my-bookings.php" "$R"

echo "4-5. Search and filters"
CODE="$(curl -s -o "$TMP/body" -w '%{http_code}' -H 'Accept: application/json' "$BASE/actions/booking_action.php?action=search&check_in=$CI&check_out=$CO&adults=2&children=0&rooms=1")"
expect "4. availability search returns JSON" 200 "$CODE"
expect "4. search ok flag" true "$(json ok)"
CODE="$(curl -s -o /dev/null -w '%{http_code}' -H 'Accept: application/json' "$BASE/actions/booking_action.php?action=search&check_in=$CO&check_out=$CI")"
expect "4. reversed dates are rejected (422)" 422 "$CODE"
curl -s "$BASE/rooms.php?check_in=$CI&check_out=$CO&adults=2&price_max=20000" -o "$TMP/rooms.html"
contains "5. filtered catalogue shows availability" "available" "$TMP/rooms.html"

echo "6-10. Booking lifecycle"
TYPE_ID=1
ROOM_ID="$(curl -s -H 'Accept: application/json' "$BASE/actions/booking_action.php?action=rooms&check_in=$CI&check_out=$CO&types=$TYPE_ID" -o "$TMP/body"; json data.rooms.0.id)"
T="$(csrf "$GUEST" book.php)"
CODE="$(ajax "$GUEST" actions/booking_action.php "$T" -H 'Content-Type: application/json' --data "{\"action\":\"quote\",\"check_in\":\"$CI\",\"check_out\":\"$CO\",\"adults\":2,\"children\":0,\"rooms\":{\"$TYPE_ID\":1},\"services\":{\"2\":1}}")"
expect "6. server quote" 200 "$CODE"
BOOK_ARGS=(-d action=create -d check_in="$CI" -d check_out="$CO" -d adults=2 -d children=0 -d "rooms[$TYPE_ID]=1" -d "room_ids[]=$ROOM_ID" -d "services[2]=1"
           -d 'guest[first_name]=Smoke' -d 'guest[last_name]=Tester' --data-urlencode "guest[email]=$EMAIL" --data-urlencode 'guest[phone]=+880 1711 223344'
           -d payment_option=pay_now -d accept_policy=1 -d total_amount=1)
CODE="$(ajax "$GUEST" actions/booking_action.php "$T" "${BOOK_ARGS[@]}")"
expect "6. booking creation (simulated payment)" 200 "$CODE" "$(head -c 300 "$TMP/body")"
REF="$(json data.reference)"
CODE="$(ajax "$GUEST" actions/booking_action.php "$T" "${BOOK_ARGS[@]}")"
expect "7. duplicate booking of the same room is refused (409)" 409 "$CODE"
curl -s -b "$GUEST" -c "$GUEST" "$BASE/booking-confirmation.php?ref=$REF" -o "$TMP/conf.html"
contains "8. owner sees the keycard confirmation" "$REF" "$TMP/conf.html"
contains "8. booking is confirmed after payment" "Confirmed" "$TMP/conf.html"
curl -s -b "$GUEST" -c "$GUEST" "$BASE/my-bookings.php" -o "$TMP/mine.html"
contains "9. booking appears in My stays" "$REF" "$TMP/mine.html"
BOOKING_ID="$(sed -n 's/.*id="cancel-\([0-9]*\)".*/\1/p' "$TMP/mine.html" | head -1)"

echo "17-19. Authorisation and CSRF"
expect "17. guest cannot open the back office" 403 "$(curl -s -o /dev/null -w '%{http_code}' -b "$GUEST" "$BASE/admin/index.php")"
expect "17. guest cannot call admin actions" 403 "$(ajax "$GUEST" actions/admin_action.php "$T" -d action=confirm -d id=1)"
T2="$(csrf "$OTHER" login.php)"
post "$OTHER" actions/auth_action.php --data-urlencode "csrf_token=$T2" -d action=login -d email=ayesha.rahman@example.com -d password=Guest@12345 >/dev/null
expect "18. another guest cannot open this booking" 404 "$(curl -s -o /dev/null -w '%{http_code}' -b "$OTHER" "$BASE/booking-confirmation.php?ref=$REF")"
T2="$(csrf "$OTHER" my-bookings.php)"
expect "18. another guest cannot cancel this booking" 403 "$(ajax "$OTHER" actions/booking_action.php "$T2" -d action=cancel -d booking_id="$BOOKING_ID")"
expect "19. POST without CSRF token is rejected (403)" 403 "$(curl -s -o /dev/null -w '%{http_code}' -b "$GUEST" -H 'Accept: application/json' -d action=cancel -d booking_id="$BOOKING_ID" "$BASE/actions/booking_action.php")"
expect "19. POST with a forged CSRF token is rejected (403)" 403 "$(ajax "$GUEST" actions/booking_action.php deadbeef -d action=cancel -d booking_id="$BOOKING_ID")"

echo "10. Cancellation by the guest"
T="$(csrf "$GUEST" my-bookings.php)"
CODE="$(ajax "$GUEST" actions/booking_action.php "$T" -d action=cancel -d booking_id="$BOOKING_ID" -d reason=smoke)"
expect "10. guest cancels (free cancellation window)" 200 "$CODE" "$(head -c 200 "$TMP/body")"

echo "11-16. Back office"
T="$(csrf "$ADMIN" login.php)"
R="$(post "$ADMIN" actions/auth_action.php --data-urlencode "csrf_token=$T" -d action=login -d email=admin@aureliagrand.test -d password=Admin@12345)"
expect "11. admin login lands on the dashboard" "303 $BASE/admin/index.php" "$R"
for p in admin/index.php admin/bookings.php "admin/bookings.php?view=arrivals" admin/rooms.php "admin/rooms.php?tab=categories" "admin/rooms.php?tab=categories&edit=1" "admin/rooms.php?tab=rooms&room=new" admin/housekeeping.php admin/staff.php admin/settings.php; do
  expect "GET /$p as admin" 200 "$(curl -s -o /dev/null -w '%{http_code}' -b "$ADMIN" "$BASE/$p")"
done
T="$(csrf "$ADMIN" admin/rooms.php)"
CODE="$(ajax "$ADMIN" actions/admin_action.php "$T" -d action=save-room -d room_number="S$((STAMP % 100000))" -d room_type_id=1 -d floor=7 -d notes=smoke)"
expect "12. room creation" 200 "$CODE" "$(head -c 200 "$TMP/body")"
NEW_ROOM="$(json data.id)"
CODE="$(ajax "$ADMIN" actions/admin_action.php "$T" -d action=save-room -d id="$NEW_ROOM" -d room_number="S$((STAMP % 100000))" -d room_type_id=2 -d floor=7 -d notes=edited)"
expect "13. room editing" 200 "$CODE"
CODE="$(ajax "$ADMIN" actions/admin_action.php "$T" -d action=update-room-status -d room_id="$NEW_ROOM" -d status=maintenance -d note=smoke)"
expect "13. room status change" 200 "$CODE"
CODE="$(ajax "$ADMIN" actions/admin_action.php "$T" -d action=update-room-status -d room_id="$NEW_ROOM" -d status=occupied)"
expect "13. manual 'occupied' is refused" 422 "$CODE"
CODE="$(ajax "$ADMIN" actions/admin_action.php "$T" -d action=delete-room -d id="$NEW_ROOM")"
expect "13. unused room can be deleted" 200 "$CODE"

PENDING_ID="$("$PHP_BIN" -r 'require "config/bootstrap.php"; echo Database::value("SELECT id FROM bookings WHERE booking_status = \"pending\" AND hold_expires_at > NOW() LIMIT 1");')"
if [ -n "$PENDING_ID" ]; then
  expect "14. admin confirms a pending hold" 200 "$(ajax "$ADMIN" actions/admin_action.php "$T" -d action=confirm -d id="$PENDING_ID")"
else
  bad "14. admin confirms a pending hold" "no active hold in the seed (re-import the schema)"
fi
ARRIVAL_ID="$("$PHP_BIN" -r 'require "config/bootstrap.php"; echo Database::value("SELECT b.id FROM bookings b WHERE b.check_in = CURDATE() AND b.booking_status = \"confirmed\" LIMIT 1");')"
DEPART_ID="$("$PHP_BIN" -r 'require "config/bootstrap.php"; echo Database::value("SELECT b.id FROM bookings b WHERE b.check_out = CURDATE() AND b.booking_status = \"checked_in\" LIMIT 1");')"
T3="$(csrf "$STAFF" login.php)"
post "$STAFF" actions/auth_action.php --data-urlencode "csrf_token=$T3" -d action=login -d email=rahim.front@aureliagrand.test -d password=Staff@12345 >/dev/null
T3="$(csrf "$STAFF" admin/index.php)"
expect "staff cannot open admin-only pages" 403 "$(curl -s -o /dev/null -w '%{http_code}' -b "$STAFF" "$BASE/admin/settings.php")"
expect "staff cannot confirm bookings" 403 "$(ajax "$STAFF" actions/admin_action.php "$T3" -d action=confirm -d id="${PENDING_ID:-1}")"
if [ -n "$ARRIVAL_ID" ]; then
  CODE="$(ajax "$STAFF" actions/admin_action.php "$T3" -d action=check-in -d id="$ARRIVAL_ID")"
  if [ "$CODE" = 409 ] && grep -q 'not ready' "$TMP/body"; then
    ok "15. check-in blocked while the room is not ready ($(json message))"
  else
    expect "15. front office checks the arrival in" 200 "$CODE" "$(head -c 200 "$TMP/body")"
  fi
fi
if [ -n "$DEPART_ID" ]; then
  CODE="$(ajax "$STAFF" actions/admin_action.php "$T3" -d action=check-out -d id="$DEPART_ID")"
  if [ "$CODE" = 409 ]; then
    ok "15. check-out blocked while a balance is due"
    DUE="$("$PHP_BIN" -r 'require "config/bootstrap.php"; echo BookingService::find((int)$argv[1])["balance_due"];' "$DEPART_ID")"
    expect "15. desk payment recorded" 200 "$(ajax "$STAFF" actions/admin_action.php "$T3" -d action=record-payment -d id="$DEPART_ID" -d amount="$DUE" -d method=cash)"
    CODE="$(ajax "$STAFF" actions/admin_action.php "$T3" -d action=check-out -d id="$DEPART_ID")"
  fi
  expect "15. departure checked out" 200 "$CODE" "$(head -c 200 "$TMP/body")"
fi

TASK_ID="$("$PHP_BIN" -r 'require "config/bootstrap.php"; echo Database::value("SELECT id FROM housekeeping_tasks WHERE status = \"pending\" ORDER BY id DESC LIMIT 1");')"
T4="$(csrf "$TMP/super" login.php)"
post "$TMP/super" actions/auth_action.php --data-urlencode "csrf_token=$T4" -d action=login -d email=nadia.hk@aureliagrand.test -d password=Staff@12345 >/dev/null
T4="$(csrf "$TMP/super" admin/housekeeping.php)"
expect "16. supervisor starts a task" 200 "$(ajax "$TMP/super" actions/admin_action.php "$T4" -d action=task-start -d id="$TASK_ID")"
expect "16. task note" 200 "$(ajax "$TMP/super" actions/admin_action.php "$T4" -d action=task-note -d id="$TASK_ID" -d note='Smoke test note')"
expect "16. task completed" 200 "$(ajax "$TMP/super" actions/admin_action.php "$T4" -d action=task-complete -d id="$TASK_ID")"
expect "16. task inspected" 200 "$(ajax "$TMP/super" actions/admin_action.php "$T4" -d action=task-inspect -d id="$TASK_ID")"
expect "16. front-office staff cannot inspect rooms" 403 "$(ajax "$STAFF" actions/admin_action.php "$T3" -d action=task-inspect -d id="$TASK_ID")"

echo "Rate limiting"
for i in 1 2 3 4 5; do
  T="$(csrf "$TMP/rl" login.php)"; post "$TMP/rl" actions/auth_action.php --data-urlencode "csrf_token=$T" -d action=login -d email="rl.$STAMP@example.test" -d password=nope >/dev/null
done
T="$(csrf "$TMP/rl" login.php)"
post "$TMP/rl" actions/auth_action.php --data-urlencode "csrf_token=$T" -d action=login -d email="rl.$STAMP@example.test" -d password=nope >/dev/null
curl -s -b "$TMP/rl" "$BASE/login.php" -o "$TMP/rl.html"
contains "6th attempt within 15 minutes is throttled" "Too many sign-in attempts" "$TMP/rl.html"

echo "20. Logout"
T="$(csrf "$GUEST" my-bookings.php)"
R="$(post "$GUEST" logout.php --data-urlencode "csrf_token=$T")"
expect "20. logout redirects home" "303 $BASE/index.php" "$R"
expect "20. session is gone after logout" 303 "$(curl -s -o /dev/null -w '%{http_code}' -b "$GUEST" "$BASE/my-bookings.php")"

echo
if [ "$FAIL" -eq 0 ]; then printf '\033[32m%d passed, 0 failed\033[0m\n' "$PASS"; else printf '\033[31m%d passed, %d failed\033[0m\n' "$PASS" "$FAIL"; fi
[ "$FAIL" -eq 0 ]
