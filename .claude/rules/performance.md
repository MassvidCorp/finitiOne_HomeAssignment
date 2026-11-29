# Performance — query budgets, caching, complexity

Efficiency is a feature of this project, and it is tested, not hoped for.

## 1. Every endpoint has a query budget

| Endpoint | Warm cache | Cold cache | Must not grow with |
|---|---|---|---|
| `GET /api/products` | first page 0; later pages and searches 1 | 2 | catalog size, page depth or number of vendors |
| `GET /api/categories` | 0 | 1 | — |
| `POST /api/cart/quote` | 0 | 2 (customer, rules); 3 if the products aren't cached either | number of cart lines (the price comparison is computed from cached offers) |
| `POST /api/orders` | 6 (a replay: 0) | ≤ 8 | number of cart lines or vendors, while the discount and alternative rows each fit one statement (≤ 250 rows); beyond that, +1 per 250 rows |
| `GET /api/orders/{id}` | 0 | ≤ 5 | number of sub-orders or items |
| `GET /api/me/orders` | 4 (later pages: 3) | 4 (3) | the page size: page, sub-order rollup, item names; plus lifetime totals on the first page |
| `GET /api/auth/me` | 0 | 1 (the customer) | — |
| `POST /api/auth/login` / `register` | 1 | 1 | — |
| `POST /api/auth/logout` | 0 | 0 | — |
| `NotifyVendorJob` | ≤ 1 (status update) | ≤ 1 | — |
| `offers:set-price` | 2 | — | number of products or vendors |

**Every request from a signed-in browser adds 1 query.** Sanctum's `AuthenticateSession` loads the customer
by primary key, so that a changed password ends old sessions (decision 44). So an order placed in the
browser costs 7, and a warm quote costs 1. Nothing else may load that row: use
`Auth::guard('web')->id()` for the id and `v1:customer:{id}` for the customer.

**Test signed-in budgets with a real sign-in** (`SessionQueryBudgetTest`). `actingAs()` keeps the customer in
memory, so it hides this query.

Query budgets are tested with the `AssertsQueryCount` trait (`rules/testing.md`). Cart and order
budgets run with a 1-line cart **and** a 50-line cart and must give the same count. A change that
breaks a budget either fixes the code or updates this table with a written reason.

## 2. How to stay inside the budget

- **Never query inside a loop.** Collect ids first, then one `whereIn` query.
- **Eager-load explicitly** with `with([...])` and select columns (`'vendor:id,name'`).
  `Model::preventLazyLoading()` is on outside production, so a lazy load throws.
- **One query for the offers of a page or cart.** SQL Server ranks them on
  `ix_vp_lookup (product_id, is_active, price_agorot, vendor_id)` and returns the cheapest 4 per
  product plus the count. `LowestPriceStrategy` picks the winner among them (decision 40).
- **Bulk-insert** the order tree: one `insert()` per table. Order-tree tables use ULID keys
  generated in PHP, so no ids are read back between inserts.
- **Let constraints do the checking.** Idempotency is a unique index on `orders.idempotency_key`.
  Insert first; on a unique violation, load and return the existing order. The happy path has no
  pre-check query.

## 3. Caching — what, where, how long

The authoritative table, with writers, is `docs/architecture.md` §8. Summary:

| Key | Holds | TTL | Invalidated by |
|---|---|---|---|
| `v2:product:{id}` | `ProductOffers`: the product, offer count, winner and up to 3 alternatives | 1 day | rebuilt by `OfferService::updatePrice` |
| `v1:first-page:{category\|all}` | a landing page's product ids | 60 s | expiry |
| `v1:categories` | the category list | 1 h | expiry |
| `v1:discounts` | compiled discount rule maps | 1 h | expiry (nothing edits rules at runtime) |
| `v1:customer:{id}` | `CustomerData` (incl. loyalty tier) | 10 min | expiry (nothing edits a customer at runtime) |
| `v2:order:{id}` | `OrderView` (v2 added savings + alternatives) | 1 day | `OrderReadService::forget`, on a status change |
| `v1:idem:{key}` | `{orderId, fingerprint}` | 1 day | expiry |

Rules:

1. **Cache per entity, compose per request.** Never cache a whole cart's result. Per-product keys
   are shared by every cart, so they get hit; per-cart keys almost never do. This is valid because
   a product's cheapest vendor is independent of the rest of the cart. A cross-item pricing rule
   (per-vendor shipping, bundles) would break that assumption; raise it before adding one.
1a. **Fill on read, rebuild on write.** Writers put the keys they affect. Never load or cache a
   whole table (decision 39), and never let user input create unlimited cache keys.
2. **Read many keys in one round trip.** Fetch all `v2:product:*` keys for a cart in one bulk read,
   query only the misses in one `whereIn`, and write them back in one bulk put. (`Cache::many` and `Cache::putMany`.)
3. **Write-through refresh is the correctness mechanism; the TTL is a safety net.** Only
   services write, so the service that writes rebuilds the keys. A price can never be stale
   because of the cache.
4. **Cache arrays and DTO data, never Eloquent models.** Models serialize heavily and break when
   the class changes.
5. **Version-prefix every key** (`v1:`). Bump the prefix when the cached shape changes.
6. **The order is authoritative.** `POST /orders` reads offers from the DB (1 query, before the
   transaction), never from the cache. The quote may use the cache. If the total differs from
   the client's `expected_total_agorot`, nothing is written and the API returns
   `409 PRICE_CHANGED` with a fresh quote.
7. **The cache and queue live in Redis.** The `database` cache driver doesn't support tags and
   would put load on the very DB we are protecting.

## 4. Algorithmic complexity

- Index config into hash maps **once** per request (`[categoryId => basisPoints]`), then use
  `isset($map[$k])` / `$map[$k] ?? null`. Never use `in_array` or `array_search` inside a loop.
- Group lines by vendor in **one pass** (`foreach` building `$byVendor[$vendorId][]`, or
  `Collection::groupBy`).
- The only nested iteration allowed is rules × lines, which is inherently O(R·N).
- Don't chain `collect()->map()->filter()->map()` over big sets when one `foreach` does it.
  At cart sizes, readability wins. Choose the form that reads best and is single-pass.

## 5. Queue work

- Jobs carry a **snapshot DTO** (`SubOrderSnapshot`: ids, vendor name, totals) so the worker writes
  its log line without a query. The only DB touch is the optional status update.
- Dispatch with `afterCommit()` (or `after_commit => true` on the Redis connection).
- Jobs declare `#[Tries]`, `#[Backoff]`, `#[Timeout]` explicitly. Keep the timeout below `retry_after`.

## 6. Measuring

- In local dev, `DB::whenQueryingForLongerThan(200, ...)` logs slow request query time.
- During debugging, `DB::listen` with `$query->toRawSql()`. Remove it before committing.

## 7. Design for a large database

Assume millions of rows. The demo data's size is never a reason to accept a cost.

- **Bound every result.** Page by cursor (`id > ?`), never by offset. No endpoint, job or cache entry
  holds a whole table, or a list that grows with the data.
- **Let the database pick the top N** on an index in that order. Don't load every row to choose in PHP.
- **Cover hot queries with an index**, and check logical reads (`SET STATISTICS IO ON`), not just time.
- **Never filter with `LIKE '%…'`**: a leading wildcard can't seek. Search through `product_terms`.
- **Measure on a large scratch database, with parameters bound as the app binds them.** A query with
  its values typed in can get a better plan than the real one.

Measured 2026-11-29 on one dev machine, calling the services directly: 100,000 products, 2,000,480
offers (one product with 500 vendors), 500,000 orders (one customer with 5,000). Median of 5 runs.

| Operation | Before | After |
|---|---|---|
| Fill the whole catalog cache (at startup) | out of memory at 512 MB | not needed; peak memory of the whole run is 24 MB |
| Catalog first page, ids cached / a page near the end | impossible | 1 ms / 11 ms |
| Search: common word / rare word / no match | in the browser, over the whole catalog | 14 / 26 / 14 ms |
| Search: two very common words that never meet (the worst case) | — | 279 ms |
| A 500-vendor product | 500 offers loaded and cached | 4 loaded, 866 bytes cached |
| Lifetime totals, 5,000 orders | 19,518 logical reads | 68 logical reads |

Known limits: lifetime totals still read all of one customer's orders (from the index); the active
discount rules are one cached map, sized for hundreds or thousands of rules; Redis holds the cache,
sessions and queue in one instance, so a production deployment needs a separate, memory-capped
Redis for the cache, so that cache growth can't affect the sessions or the queue.
