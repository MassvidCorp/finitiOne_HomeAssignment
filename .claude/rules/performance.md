# Performance — query budgets, caching, complexity

Efficiency is a feature of this project, and it is tested, not hoped for.

## 1. Every endpoint has a query budget

| Endpoint | Warm cache | Cold cache | Must not grow with |
|---|---|---|---|
| `GET /api/products` | 0 | 1 | number of products or vendors |
| `POST /api/cart/quote` | 0 | 2 (customer, rules); 3 if the catalog is cold too | number of cart lines (the price comparison is computed from cached offers) |
| `POST /api/orders` | 6 (a replay: 0) | ≤ 8 | number of cart lines or vendors, while the discount and alternative rows each fit one statement (≤ 250 rows); beyond that, +1 per 250 rows |
| `GET /api/orders/{id}` | 0 | ≤ 5 | number of sub-orders or items |
| `GET /api/me/orders` | 4 | 4 | the page size: page, sub-order rollup, item names, lifetime totals |
| `GET /api/auth/me` | 0 | 1 (the customer) | — |
| `POST /api/auth/login` / `register` | 1 | 1 | — |

Signed-in requests cost nothing extra: `RequireCustomer`, `CartRequest` and `AuthService::current()`
read the customer **id** from the session and the customer from `v1:customer:{id}`. Never call
`$request->user()` or `auth:sanctum` on a hot path: each loads the customer row (one query per request).
| `NotifyVendorJob` | ≤ 1 (status update) | ≤ 1 | — |
| `catalog:warm` / `offers:set-price` | 1 / 2 | — | number of products |

Each budget has a feature test using the `AssertsQueryCount` trait (`rules/testing.md`) that runs
the endpoint with a 1-line cart **and** a 50-line cart and asserts the same count. A change that
breaks a budget either fixes the code or updates this table with a written reason.

## 2. How to stay inside the budget

- **Never query inside a loop.** Collect ids first, then one `whereIn` query.
- **Eager-load explicitly** with `with([...])` and select columns (`'vendor:id,name'`).
  `Model::preventLazyLoading()` is on outside production, so a lazy load throws.
- **One query for all offers of a cart.** `OfferService` loads every active offer for the
  cart's products in a single `whereIn` (joined to products and vendors), covered by
  `ix_vp_lookup (product_id, is_active) INCLUDE (vendor_id, price_agorot)`.
  `LowestPriceStrategy` then picks the winner in one O(V) pass per product, ordered by
  `(price_agorot, vendor_id)` so ties are deterministic. (Decision 5 in `docs/decisions.md`.)
- **Bulk-insert** the order tree: one `insert()` per table. Order-tree tables use ULID keys
  generated in PHP, so no ids are read back between inserts.
- **Let constraints do the checking.** Idempotency is a unique index on `orders.idempotency_key`.
  Insert first; on a unique violation, load and return the existing order. The happy path has no
  pre-check query.
- **Read once per request.** Use `Cache::memo()` for values several services read in the same
  request.

## 3. Caching — what, where, how long

The authoritative table, with writers, is `docs/architecture.md` §8. Summary:

| Key | Holds | TTL | Invalidated by |
|---|---|---|---|
| `v1:product:{id}` | `ProductOffers`: the product, its active offers, the precomputed winner | 1 day | rebuilt by `OfferService::updatePrice` |
| `v1:catalog` | product list with best offer | 1 day | rebuilt by `OfferService::updatePrice` |
| `v1:discounts` | compiled discount rule maps | 1 h | `DiscountConfigService` on write |
| `v1:customer:{id}` | `CustomerData` (incl. loyalty tier) | 10 min | `CustomerService` on change |
| `v2:order:{id}` | `OrderView` (v2 added savings + alternatives) | 1 day | `OrderService::markSubOrder` on a status change |
| `v1:idem:{key}` | `{orderId, fingerprint}` | 1 day | expiry |

Rules:

1. **Cache per entity, compose per request.** Never cache a whole cart's result. Per-product keys
   are shared by every cart, so they get hit; per-cart keys almost never do. This is valid because
   a product's cheapest vendor is independent of the rest of the cart. A cross-item pricing rule
   (per-vendor shipping, bundles) would break that assumption; raise it before adding one.
1a. **Keep the catalog warm.** `catalog:warm` builds every product entry at container start. Writers
   rebuild (put) the keys they affect instead of forgetting them, so reads never fall through cold.
2. **Read many keys in one round trip.** Fetch all `v1:product:*` keys for a cart in one bulk read,
   query only the misses in one `whereIn`, and write them back in one bulk put. (Facade method
   names: verify-on-scaffold, see `references/laravel-13.md`.)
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
