# Decision log

One line of context, the choice, the alternative, and why. Newest at the bottom.

| # | Date | Decision | Alternative considered | Why |
|---|---|---|---|---|
| 1 | 2026-11-27 | SQL Server 2022 | MySQL 8 | Target environment runs SQL Server |
| 2 | 2026-11-27 | Layered MVC: middleware → controller → service; only services touch the DB | Fat models / Inertia | One place for business logic and data access; controllers stay trivially testable |
| 3 | 2026-11-27 | Money as integer agorot, percentages as basis points, one half-up helper | `decimal` + float math | Exact arithmetic; totals reconcile to the agora |
| 4 | 2026-11-27 | Discounts computed per line, applied sequentially by rule priority, clamped at 0 | Order-level discounts allocated back to sub-orders | Sub-order totals are exact sums; no allocation rounding; every agora is explainable |
| 5 | 2026-11-27 | *(Changed by 40)* Lowest-price selection in a PHP strategy over all offers per product | `ROW_NUMBER()` window query picking the minimum in SQL | Swappable selection policy, unit-testable without a DB, and per-product offer lists are what the cache holds anyway. Same query count (one) |
| 6 | 2026-11-27 | Discount rule *behaviour* in classes (container-tagged), *parameters* in a typed `discount_rules` table | JSON `conditions` column; parameters in config files | DB-enforced FKs and ranges on money parameters; a new rule is one class + one tag line |
| 7 | 2026-11-27 | Rules compile their rows into lookup maps once, and the compiled maps are cached | Rules scan rows per line | O(1) lookups per line; config parsing happens once per hour, not per request |
| 8 | 2026-11-27 | Redis for cache and queue | Database cache/queue drivers | Keeps cache and queue load off SQL Server; supports tags and locks |
| 9 | 2026-11-27 | Per-product cache keys with write-through invalidation | Caching whole-cart results | Per-entity keys are shared across carts (high hit rate); invalidation by the writing service keeps prices exact |
| 10 | 2026-11-27 | Order path reads offers from the DB; quotes may use the cache | Price orders from the cache | The charged price is always the stored price |
| 11 | 2026-11-27 | Client sends `expected_total_agorot`; a mismatch returns `409 PRICE_CHANGED` with a fresh quote | Silently charge the new price; flag `price_changed` after the fact | The customer never pays an amount they didn't confirm |
| 12 | 2026-11-27 | Idempotency: Redis fast path + unique index as the guarantee | Pre-check query on every order | No extra DB read on the happy path; the engine resolves concurrent duplicates |
| 13 | 2026-11-27 | ULID keys on order-tree tables | Identity keys | IDs generated in PHP allow one bulk insert per table; time-ordered, so clustered inserts append; public ids aren't enumerable |
| 14 | 2026-11-27 | Price outside the transaction; the transaction holds only the inserts | Read and write in one long transaction | Locks held for milliseconds; the computed price is the stored price |
| 15 | 2026-11-27 | Jobs carry a `SubOrderSnapshot` | Pass the model / ids and re-query | The worker logs without querying; one guarded UPDATE for status |
| 16 | 2026-11-27 | ~~Customer picker ("shopping as") with an app-level API key~~ **Superseded by 27** | Sanctum login | Authentication is outside the scope; the key identifies the client app and is documented as public |
| 17 | 2026-11-27 | Cart capped at 100 lines, quantity at 999 | Unbounded | Bounds every bulk insert below SQL Server's 2,100-parameter limit; realistic carts |
| 18 | 2026-11-27 | PHP 8.3 syntax, Laravel 13 | PHP 8.4 features | 8.3 is Laravel 13's floor; code runs on every supported runtime |
| 19 | 2026-11-27 | *(Replaced by 39)* Cache always warm: precompute every product's cheapest offer at start; writers rebuild keys in place | Lazy fill on miss + delete on write | A quote never falls through to SQL Server, even right after a price change |
| 20 | 2026-11-28 | *(Replaced by 38)* `OfferService` owns `vendor_products` and every cache key derived from it (`v1:product:*`, `v1:catalog`); no separate catalog service | A `CatalogService` building the product list on top of `OfferService` | A price update must rebuild both keys. With two services, either they call each other (a cycle) or two services write one key. One owner per table and per key keeps the service graph acyclic |
| 21 | 2026-11-28 | Cache allow-list: `serializable_classes` lists exactly the cached DTOs and enums | Turn the guard off (`true`); cache arrays only | Keeps Laravel 13's gadget-chain protection while caching typed value objects |
| 22 | 2026-11-28 | `AssignRequestId` is global middleware | Keep it in the api group | A 404 with no matching route still carries a request id in its envelope |
| 23 | 2026-11-28 | Explicit `(int)` casts when building DTOs from rows | `PDO::SQLSRV_ATTR_FETCHES_NUMERIC_TYPE` | The driver option converts `int`/`bit` but still returns `bigint` (every id and amount) as a string |
| 24 | 2026-11-28 | Catalog FKs use `NO ACTION` | `restrictOnDelete()` | Laravel emits `ON DELETE RESTRICT`, a syntax error on SQL Server; `NO ACTION` blocks the delete the same way |
| 25 | 2026-11-28 | Frontend pinned to React 19.2, TypeScript 6.0, ESLint | create-vite's React 19.3, TypeScript 7, oxlint | The stack table says React 19.2; typescript-eslint supports TypeScript < 6.1; the lint rules are ESLint's |
| 26 | 2026-11-28 | The discount insert is chunked at 250 rows | One statement always | SQL Server's 2,100-parameter limit; the query budget holds while a cart's discount rows fit one statement |
| 27 | 2026-11-28 | Customer accounts with Sanctum's SPA mode: an httpOnly session cookie in Redis + CSRF token; the `customers` row is the account | Bearer API tokens kept by the SPA; a separate `users` table | Scripts never see the credential (no token in `localStorage` for XSS to steal); one table, the loyalty tier stays where pricing reads it. Replaces the picker of 16 |
| 28 | 2026-11-28 | "You saved" = vs the next-cheapest vendor, pre-discount; the comparison lists up to 3 other vendors | vs the most expensive vendor; vs the average of the others | The most defensible number: what the shopper would really have paid elsewhere. Discount rules apply at any vendor, so the price gap is the saving |
| 29 | 2026-11-28 | The comparison is snapshotted on the order (`order_item_alternatives`, `savings_agorot` on orders and items) | Recompute from today's offers when an order is read | An order must keep saying what it said when it was placed; history stays true after prices change |
| 30 | 2026-11-28 | *(Changed by 44)* Signed-in routes check the session's customer id (`RequireCustomer`), not the customer row | `auth:sanctum` / `$request->user()` | The guard loads the row on every request: +1 query on every endpoint. The id is in the session and the customer is cached |
| 31 | 2026-11-28 | Another customer's order is `404 ORDER_NOT_FOUND` | `403 Forbidden` | A 403 would confirm that the order id exists |
| 32 | 2026-11-28 | *(Changed by 35)* Order history pages by cursor (the last ULID), 4 queries for any page size, lifetime totals in the same response | Offset paging; a separate summary endpoint | ULIDs sort by time, so `id < cursor` on the `(customer_id, id)` index is a seek; one round trip draws the whole page |
| 33 | 2026-11-28 | Guests browse and get priced quotes (standard tier); placing an order needs an account | Sign-in required for everything | Shoppers see prices and savings before committing to an account; the order is the only write that needs an owner |
| 34 | 2026-11-29 | `docker compose up` is self-contained: code in the images, defaults in compose, the app key generated at build, a one-shot `setup` service. Source mounts live in `compose.dev.yaml` | Mounted source + two `.env` files + `make` | One command on Windows, macOS and Linux: no host shell, file sharing or UID setup, and slow mounts are avoided. Only local demo credentials have defaults |
| 35 | 2026-11-29 | Lifetime totals on the first page of order history only (changes 32) | Recompute them for every page | The SPA reads them from the first page, so later pages skip that query |
| 36 | 2026-11-29 | No Redux: TanStack Query holds server state, one reducer + context holds the cart | Redux Toolkit; Zustand | The only shared client state is the cart. A store would copy server data and add a second cache to keep in sync |
| 37 | 2026-11-29 | Order writes (`OrderService`), reads (`OrderReadService`) and in-memory building (`OrderBuilder`, pure) are separate, each behind its own controller. `OrderReadService` owns `v2:order:*`; the writer refreshes it through `remember` / `forget` | One `OrderService` for everything (~450 lines) | Each class has one reason to change, and the money invariants can be unit-tested without a database |
| 38 | 2026-11-29 | The catalog is paged, filtered and searched by the server, by cursor; `CatalogService` picks the products, `OfferService` prices them | Send the whole catalog and filter it in the browser; offset paging | Response size, memory and query cost don't grow with the catalog, and a late page costs the same as the first |
| 39 | 2026-11-29 | Products are cached on first read and rebuilt when a price changes. No warm-up, no whole-catalog key | Warm everything at startup | At 2 million offers the warm-up ran out of its 512 MB and the app couldn't start. A miss is one covered query |
| 40 | 2026-11-29 | SQL Server ranks a product's offers on a price-ordered index and returns the cheapest 4 plus the count. The strategy picks among those candidates | Load every offer and choose in PHP | PHP work and cache size are the same for 4 vendors or 500. A strategy that isn't price-first would need its own candidate query |
| 41 | 2026-11-29 | Search uses an indexed table of words (`product_terms`) with prefix matching, planned per search (`OPTION (RECOMPILE)`) | `LIKE '%word%'`; SQL Server full-text search; a search engine | `%word%` scans more as the catalog grows, and the stock container has no full-text search. A shared plan took 221 ms for a rare word, its own plan 26 ms. If search grows beyond this, use a search engine |
| 42 | 2026-11-29 | AI changes go through five agents with fresh contexts and short file handoffs. A hook enforces each role, and a person approves the plan | One long AI session; roles set only by prompts | Each agent loads only what it needs, review is independent of the code's author, and a prompt alone can't enforce a limit. Costs more tokens than one session, so it's for changes worth planning |
| 43 | 2026-11-29 | The catalog's category and search live in the URL (`?category=&search=`). Typing replaces the history entry (debounced 300 ms), a category change and Clear push one. The typed text is a draft tied to one history entry | Local state; local state copied to and from the URL | Links can be shared and reloaded, and back/forward restore the filters. A draft per entry keeps what is typed (a trailing space) without syncing state from the URL |
| 44 | 2026-11-29 | Keep Sanctum's `AuthenticateSession`. Each signed-in request costs one primary-key lookup (corrects 30) | Turn it off and read only the id from the session, for 0 queries | It ends old sessions after a password change, which is worth one lookup. Decision 30 assumed that reading the id costs nothing, and `actingAs()` hid the query from the tests; `SessionQueryBudgetTest` signs in for real |

## Considered, not built

- **A transactional outbox for vendor notifications.** If Redis fails after an order is saved but before its
  jobs are queued, those vendors aren't notified (architecture §7.4). An outbox would save each notification
  in the same transaction as the order, and a separate worker would send it. That adds a table and a worker,
  and is the first thing to add for real vendor notifications. Just requeuing `pending` sub-orders is
  simpler, but could notify a vendor twice.
- **Stock / inventory per offer.** Not in the requirements. With stock, the strategy would skip
  out-of-stock offers and the order would reserve inside the transaction.
- **Splitting one product's quantity across vendors** when the cheapest can't fill it. Depends on stock.
- **Order-level discounts** (e.g. "₪50 off over ₪500"). This would need allocation across
  sub-orders (largest-remainder method). Deferred by decision 4.
- **Email verification, password reset, social login, account settings, order cancellation.**
  Left out of the first accounts slice to keep it small. Verification and reset would need a mail
  transport (Mailpit locally) and signed links.
- **Event-driven notification** (an `OrderPlaced` event with listeners). The required
  `NotifyVendorJob` per sub-order is the direct form. An event adds indirection with one consumer.
