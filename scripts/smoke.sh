#!/usr/bin/env bash
# End-to-end check, run inside the app container: docker compose exec app smoke
# Signs in as the Gold demo customer, prices the reference cart, places the order and waits for
# the queue worker to log one vendor notification per sub-order.
set -euo pipefail

# Through the web app's proxy, as a browser would. Sanctum and Vite both check the public host.
SPA=${SPA:-http://frontend:5173}
HOST_HEADER=localhost:5173
ORIGIN="http://$HOST_HEADER"
KEY=${API_KEYS%%,*}
LOG=/var/www/storage/logs/laravel.log
JAR=$(mktemp)
trap 'rm -f "$JAR"' EXIT

step() { printf '\n== %s\n' "$1"; }
fail() { printf 'FAIL: %s\n' "$1" >&2; exit 1; }
json() { php -r '$j = json_decode(stream_get_contents(STDIN), true); '"$1"; }
xsrf() { awk '$6 == "XSRF-TOKEN" { print $7 }' "$JAR" | sed 's/%3D/=/g; s/%2F/\//g; s/%2B/+/g'; }
call() { # method path [body]
  curl -s -b "$JAR" -c "$JAR" -X "$1" "$SPA$2" \
    -H 'Accept: application/json' -H 'Content-Type: application/json' -H "X-Api-Key: $KEY" \
    -H "Host: $HOST_HEADER" -H "Origin: $ORIGIN" -H "X-XSRF-TOKEN: $(xsrf)" ${IDEMPOTENCY_KEY:+-H "Idempotency-Key: $IDEMPOTENCY_KEY"} \
    ${3:+-d "$3"} -w '\n%{http_code}'
}
body() { sed '$d' <<<"$1"; }
code() { tail -n1 <<<"$1"; }

step "Catalog"
r=$(call GET /api/products)
[ "$(code "$r")" = 200 ] || fail "GET /api/products returned $(code "$r")"
body "$r" | json 'echo count($j["data"] ?? $j), " products\n";'

step "Sign in as dana@example.com (Gold tier)"
curl -s -b "$JAR" -c "$JAR" "$SPA/sanctum/csrf-cookie" -H "Host: $HOST_HEADER" -H "Origin: $ORIGIN" -o /dev/null
r=$(call POST /api/auth/login '{"email":"dana@example.com","password":"password"}')
[ "$(code "$r")" = 200 ] || fail "login returned $(code "$r"): $(body "$r")"
echo "signed in"

CART='{"lines":[{"product_id":1,"quantity":1},{"product_id":2,"quantity":5},{"product_id":3,"quantity":2}]}'
step "Quote the reference cart (expect 47240 - 5334 = 41906 agorot)"
r=$(call POST /api/cart/quote "$CART")
[ "$(code "$r")" = 200 ] || fail "quote returned $(code "$r"): $(body "$r")"
totals=$(body "$r" | json '$t = $j["totals"]; echo $t["subtotal_agorot"], " ", $t["discount_agorot"], " ", $t["total_agorot"];')
echo "subtotal discount total = $totals"
[ "$totals" = "47240 5334 41906" ] || fail "unexpected totals (is the database freshly seeded? docker compose down -v, then up again)"

step "Place the order"
IDEMPOTENCY_KEY="smoke-$(date +%s)-$RANDOM"
r=$(call POST /api/orders "${CART%\}},\"expected_total_agorot\":41906}")
unset IDEMPOTENCY_KEY
[ "$(code "$r")" = 201 ] || fail "place order returned $(code "$r"): $(body "$r")"
ORDER=$(body "$r" | json 'echo $j["id"];')
body "$r" | json 'foreach ($j["sub_orders"] as $s) echo "  sub-order ", $s["vendor"]["name"], ": ", count($s["items"]), " item(s), ", $s["total_agorot"], " agorot\n";'
SUBS=$(body "$r" | json 'echo count($j["sub_orders"]);')
echo "order $ORDER with $SUBS sub-orders"
[ "$SUBS" = 3 ] || fail "expected 3 sub-orders (MegaStore, TechZone, BookNook)"

step "Wait for NotifyVendorJob to log each vendor in storage/logs/laravel.log"
for _ in $(seq 1 30); do
  n=$(grep -c "vendor.notified.*$ORDER" "$LOG" || true)
  [ "$n" -ge "$SUBS" ] && break
  sleep 1
done
grep "vendor.notified.*$ORDER" "$LOG" | cut -c1-160
[ "$n" -ge "$SUBS" ] || fail "only $n of $SUBS vendor notifications logged after 30s (is the queue service running?)"

step "Read the order back"
r=$(call GET "/api/orders/$ORDER")
[ "$(code "$r")" = 200 ] || fail "GET order returned $(code "$r")"
statuses=$(body "$r" | json 'echo implode(" ", array_map(fn($s) => $s["status"], $j["sub_orders"]));')
echo "sub-order statuses: $statuses"
[ "$statuses" = "notified notified notified" ] || fail "not every sub-order is notified"

printf '\nSMOKE PASSED: cheapest vendors, discounts, one order with %s sub-orders, %s vendor notifications logged.\n' "$SUBS" "$SUBS"
