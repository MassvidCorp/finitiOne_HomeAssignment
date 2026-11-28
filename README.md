# Multi-vendor orders with a dynamic pricing engine

A marketplace order service. Each product is sold by several vendors at different prices. For
every cart the service:

1. picks the **cheapest vendor per product**,
2. applies a **pluggable discount engine** (quantity tiers, product category, customer loyalty),
3. creates **one order with one sub-order per vendor**, in a single transaction,
4. queues a **`NotifyVendorJob` per sub-order**, which logs the vendor notification.

A React app lets you browse, compare every vendor's price, build a cart with a live server-side
quote, create an account and sign in, review the order split by vendor, submit it, watch each
vendor's notification arrive, and come back to your order history and what you saved.

| Layer | Stack |
|---|---|
| API | PHP 8.3 · Laravel 13 |
| Database | SQL Server 2022 |
| Cache + queue | Redis 7 |
| Frontend | React 19.2 · TypeScript · Vite · TanStack Query 5 · React Router |
| Runtime | Docker Compose. Nothing else is installed on the host |

## Run it

Using a coding agent? Ask it to read `AGENTS.md` and follow it. It installs the stack, runs every
check and reports the results.

Requirements: Docker with Compose v2, and about 3 GB of free RAM (SQL Server needs 2 GB).

```bash
cp .env.example .env              # local-only values; set UID/GID to `id -u` / `id -g`
cp backend/.env.example backend/.env
make install                      # builds the PHP image, installs Composer and npm dependencies
make up                           # starts all seven services and waits for health
make fresh                        # creates the schema, seeds the demo catalog, warms the cache
```

| | URL |
|---|---|
| The app | <http://localhost:5173> |
| The API | <http://localhost:8080/api> (send `Accept: application/json` and `X-Api-Key: local-spa-key`) |

`make install` takes a few minutes the first time (it builds the image and downloads packages).

### A two-minute walkthrough

Demo accounts (password `password` for all three; the sign-in page fills them in with one click):

| Email | Loyalty tier |
|---|---|
| `dana@example.com` | Gold (5% off) |
| `yossi@example.com` | Silver (3% off) |
| `noa@example.com` | Standard |

1. As a guest, add 1 × Wireless Mouse, 5 × USB-C Cable and 2 × Clean Code. Open **Compare 4
   vendors** on a product to see every vendor's price. The cart prices at the standard tier and
   says what you save against the next-cheapest vendors (**₪25.00**).
2. **Sign in** as Dana (Gold). The cart is kept and repriced with her loyalty discount:
   **₪472.40 − ₪53.34 = ₪419.06**. Or **Create account** for a new, standard-tier customer.
3. **Review order** shows the split: one group per vendor (MegaStore, TechZone, BookNook), each
   item with its price comparison.
4. To see the price guard work, change a price while you're on the review page:
   `docker compose exec app php artisan offers:set-price 6 12900`. Submitting now shows the new
   total and asks you to confirm it; nothing is charged at a price you didn't see.
5. Place the order, then open **View order details**: three sub-orders *Notifying vendor…*, each
   turning *Vendor notified* as the queue worker processes its job (`make logs-vendor` shows the
   log lines). **My orders** lists every order with your lifetime totals and savings.

## How it works

```
HTTP → middleware → route → FormRequest → controller → service → (rules · strategy · helpers) → DB
                                                          ↑
                                       jobs and console commands call services too
```

- **Only services touch the database.** Controllers make one service call and wrap the result.
- **Money is integer agorot**, percentages are basis points, and all rounding goes through one
  half-up helper. Discounts are computed per line, so sub-order and order totals are exact sums.
- **The server decides every price.** The client sends product ids and quantities, plus the total
  it showed the customer. If prices moved, the API answers `409 PRICE_CHANGED` with a fresh quote.
- **Orders are idempotent.** `POST /orders` needs an `Idempotency-Key`. A retry returns the
  original order (`200`). A unique index settles a concurrent duplicate.
- **One transaction, jobs after commit.** The order tree is five bulk inserts, and the jobs are
  queued only if they commit.
- **Discount rules are pluggable.** Each rule is a class implementing `DiscountRuleInterface`,
  tagged in the container. Its parameters live in the `discount_rules` table. Adding a rule is one
  class plus one line in `PricingServiceProvider`; the pricing and order code don't change, and a
  test proves it.
- **Accounts on a session cookie.** Sign-in uses Laravel Sanctum's SPA mode: an httpOnly session
  cookie (stored in Redis) plus a CSRF token, so no script can read the credential. Sign-in is
  throttled; another customer's order is a plain 404.
- **Honest savings.** Every item is compared with the other vendors' prices, and "you saved" is
  measured against the next-cheapest one. Orders keep the comparison they were placed with.
- **Few queries, by design.** The cheapest offer per product is precomputed and cached. A warm
  quote costs 0 queries, an order costs 6 (for 1 line or 50), order history costs 4 per page,
  and tests enforce every budget. Being signed in adds none.

Further reading:

| Document | What's in it |
|---|---|
| [docs/architecture.md](docs/architecture.md) | schema, API, the pricing algorithm with a worked example, order flow, caching, test plan |
| [docs/decisions.md](docs/decisions.md) | every non-obvious choice, the alternative, and why |
| [docs/requirements.md](docs/requirements.md) | the feature checklist |
| [.claude/context/dependency-map.md](.claude/context/dependency-map.md) | who calls whom, who owns each table and cache key, each endpoint's query budget |
| [.claude/rules/](.claude/rules/) | the conventions each layer follows |

### About the API key

The `X-Api-Key` header identifies the **client app**, not a user. The web app's key ships inside
its JavaScript bundle, so it's public by design. The **customer** is identified by the session
cookie. A plain API client (curl with only the key) is a guest: it can browse and quote, but
signing in needs the browser flow below.

### Check it yourself: the session and CSRF

```bash
B=http://localhost:5173; K='X-Api-Key: local-spa-key'
curl -s -c jar -b jar "$B/sanctum/csrf-cookie" -H "Origin: $B" -o /dev/null
XSRF=$(grep XSRF-TOKEN jar | awk '{print $7}' | python3 -c 'import sys,urllib.parse;print(urllib.parse.unquote(sys.stdin.read().strip()))')
H=(-H 'Accept: application/json' -H 'Content-Type: application/json' -H "$K" -H "Origin: $B")
curl -s -c jar -b jar "${H[@]}" -X POST "$B/api/auth/login" -d '{"email":"dana@example.com","password":"password"}'                        # 419 CSRF_TOKEN_MISMATCH
curl -s -c jar -b jar "${H[@]}" -H "X-XSRF-TOKEN: $XSRF" -X POST "$B/api/auth/login" -d '{"email":"dana@example.com","password":"password"}' # 200 {"customer":…}
curl -s -c jar -b jar "${H[@]}" "$B/api/me/orders"                                                                                           # 200, Dana's orders
```

## API

| Method | Path | |
|---|---|---|
| GET | `/sanctum/csrf-cookie` | sets the `XSRF-TOKEN` cookie the web app echoes on writes |
| GET | `/api/products` | buyable products with their best offer and the other vendors' prices |
| POST | `/api/cart/quote` | price a cart: vendors, discounts, savings, the comparison, the sub-order preview |
| POST | `/api/auth/register` · `login` · `logout` | accounts (session cookie) |
| GET | `/api/auth/me` | the signed-in customer, or `null` |
| POST | `/api/orders` | place an order, signed in (`Idempotency-Key` header, `expected_total_agorot` in the body) |
| GET | `/api/orders/{id}` | one of your orders with its sub-orders, notification status and price comparison |
| GET | `/api/me/orders?cursor=` | your orders, newest first, with lifetime totals |

Every error has the same shape: `{"error": {"code", "message", "details"}, "request_id"}`.
Every code is listed in [.claude/rules/api-contract.md](.claude/rules/api-contract.md).

## Develop

```bash
make test            # backend: 175 tests on SQL Server (database marketplace_test)
make test-frontend   # frontend: 30 tests (Vitest, Testing Library, MSW)
make smoke           # end-to-end on the running stack: sign in, quote, order, vendor log lines
make lint            # Pint, PHPStan level 8, ESLint, tsc
make fresh           # reset the database and the cache to the demo data
make logs-vendor     # follow the vendor notifications
make sql             # a sqlcmd shell
```

| Command | Does |
|---|---|
| `php artisan catalog:warm` | rebuild every product's cached best offer (also runs when the app container starts) |
| `php artisan offers:set-price {offer} {agorot}` | change one offer's price; the cache is rebuilt in place |

Run artisan commands with `docker compose exec app php artisan …`.

```
compose.yaml, Makefile   the runtime
backend/                 Laravel API
frontend/                React app
docker/                  PHP image, nginx, SQL Server init script
docs/                    requirements, architecture, decisions
.claude/                 conventions, references, dependency map, workflows
```
