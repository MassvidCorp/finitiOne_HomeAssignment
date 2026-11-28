# Dependency map

Who depends on whom, who owns each table and cache key, and what each entry point costs.
Read it before you add a dependency, a query or a cache key. It tells you where the code
belongs and what it may call.

- **Status:** verified against the finished code on 2026-11-28 (`sync-dependency-map`).
  `tests/Architecture/` enforces §1, §4, §5 and §11 on every `make test`; the query budgets in §5
  are enforced by `tests/Feature/Api/*QueryBudgetTest.php`.
- **Precedence:** `docs/architecture.md` describes the behaviour. This file describes the wiring.
  If the two disagree, fix whichever one is wrong in the same commit as the code.

---

## 1. Service graph (constructor injection, acyclic)

```
                         ┌──────────────────────────────┐
 OrderService ─────────► │ PricingService               │
   ▲   │                 │   ├─► OfferService ──────────┼─► OfferSelectionStrategyInterface
   │   │                 │   ├─► CustomerService        │       └ LowestPriceStrategy
   │   │                 │   ├─► DiscountConfigService ─┼─► iterable $rules (tag discount.rules)
   │   │                 │   └─► iterable $rules ───────┼─►   └ AbstractPercentageRule ─► Money
   │   │                 └──────────────────────────────┘
   │   └ dispatch(NotifyVendorJob)·afterCommit          (an async boundary, not an injection)
   │
 VendorNotificationService ─► VendorNotifierInterface ─► LogVendorNotifier

 AuthService ─► CustomerService                          (+ the session guard, RateLimiter)
```

A service may inject only the services drawn below it. No service injects `OrderService`
except `VendorNotificationService`. `OrderService` reaches it only through the queue.

## 2. Services

| Service | Injects | Public methods | Called by | Tables (R / W) | Cache keys (R / W) | Throws |
|---|---|---|---|---|---|---|
| `OfferService` | `OfferSelectionStrategyInterface` | `forProducts(list<int> $ids, bool $fresh = false): array<int, ProductOffers>` · `catalog(): list<ProductOffers>` · `warm(): int` · `updatePrice(int $offerId, int $priceAgorot): void` | `PricingService`, `ProductController`, `WarmCatalog`, `SetOfferPrice` | R `vendor_products` ⋈ `products` ⋈ `vendors` ⋈ `categories` · W `vendor_products` | R/W `v1:product:{id}`, `v1:catalog` | — |
| `CustomerService` | — | `get(int $id): CustomerData` · `register(string $name, string $email, string $password): Customer` · `static fromModel(Customer): CustomerData` | `PricingService`, `AuthService` | R/W `customers` | R/W `v1:customer:{id}` | `CustomerNotFound`, `EmailTaken` |
| `DiscountConfigService` | `iterable $rules` | `compiled(): array<string, array>` (rule key → compiled map) | `PricingService` | R `discount_rules` | R/W `v1:discounts` | `MisconfiguredDiscountRule` |
| `PricingService` | `OfferService`, `CustomerService`, `DiscountConfigService`, `iterable $rules` | `quote(Cart $cart, bool $authoritative = false): Quote` (a guest cart, `customerId` null, is priced as `CustomerData::guest()`) | `CartQuoteController`, `OrderService` | — | — | `ProductUnavailable`, (`CustomerNotFound`) |
| `OrderService` | `PricingService` | `place(Cart $cart, int $expectedTotalAgorot, string $idempotencyKey): PlacedOrder` · `find(string $id, int $customerId): OrderView` · `history(int $customerId, ?string $cursor): OrderHistory` · `markSubOrder(SubOrderSnapshot $s, SubOrderStatus $to): void` | `OrderController`, `VendorNotificationService` | R/W `orders`, `sub_orders`, `order_items`, `order_item_discounts`, `order_item_alternatives` | R/W `v2:order:{id}`, `v1:idem:{key}` | `PriceChanged`, `IdempotencyKeyReused`, `TotalsMismatch`, `OrderNotFound` |
| `AuthService` | `CustomerService` | `register(name, email, password, Session): CustomerData` · `login(email, password, ip, Session): CustomerData` · `logout(Session): void` · `current(): ?CustomerData` | `AuthController` | via `CustomerService` and the `web` session guard (R `customers` on login) | R/W `login:{sha256(email\|ip)}` (RateLimiter) | `EmailTaken`, `InvalidCredentials`, `TooManyLoginAttempts` |
| `VendorNotificationService` | `VendorNotifierInterface`, `OrderService` | `notify(SubOrderSnapshot $s): void` · `markFailed(SubOrderSnapshot $s): void` | `NotifyVendorJob` | — (through `OrderService`) | — | — |

Notes that the wiring depends on:

- `OfferService` runs the strategy **once, when it builds a `ProductOffers` entry**, and stores the
  winner as `ProductOffers::$best`. `PricingService` reads `$best` and never calls the strategy.
- `Offer` carries `vendorName` and `vendorEmail`, so `OrderService` builds each
  `SubOrderSnapshot` from the quote with no `vendors` query.
- `updatePrice` runs 2 queries (the UPDATE, then a reload of that product's offers). It rebuilds
  `v1:product:{id}` and replaces that product's entry inside `v1:catalog`. If `v1:catalog` is
  missing, it calls `warm()`.
- `CustomerService` writes `customers` only through `register` (a new row, so no cached entry to
  rebuild). `DiscountConfigService` has no runtime write path. `make fresh` flushes the cache and
  runs `catalog:warm` after seeding.
- `AuthService` gets the session passed in by `AuthController` (`$request->session()`); it never
  reads the request. `current()` reads only the session's customer id and returns the cached
  `CustomerData`, so `GET /auth/me` costs no query when warm.
- The price comparison (`alternatives`, `savings`) is computed by `PriceComparison` from the
  `ProductOffers` the cache already holds: no query anywhere it appears.

## 3. Pure collaborators (no DB, no cache, no config)

| Class | Kind | Implements / extends | Uses | Called by |
|---|---|---|---|---|
| `LowestPriceStrategy` | strategy | `OfferSelectionStrategyInterface` | `Offer` | `OfferService` |
| `AbstractPercentageRule` | rule base | `DiscountRuleInterface` | `Money::percentOf` | (abstract) |
| `QuantityThresholdRule` | rule, key `quantity_threshold`, priority 10 | `AbstractPercentageRule` | `DiscountRuleRow`, `PricingLine` | `DiscountConfigService` (compile), `PricingService` (apply) |
| `CategoryDiscountRule` | rule, key `category`, priority 20 | `AbstractPercentageRule` | same | same |
| `LoyaltyCustomerDiscountRule` | rule, key `loyalty`, priority 30 | `AbstractPercentageRule` | same, `LoyaltyTier` | same |
| `Money` | helper, static | — | — | `AbstractPercentageRule` |
| `PriceComparison` | helper, static | — | `ProductOffers`, `Offer` → `OfferAlternative` | `PricingService` (each line), `ProductResource` (`other_offers`, per unit) |
| `LogVendorNotifier` | notifier | `VendorNotifierInterface` | `Log` facade (its one side effect) | `VendorNotificationService` |

## 4. Contracts and bindings

| Contract | Implementations | Bound in | How |
|---|---|---|---|
| `DiscountRuleInterface` | the three rules | `PricingServiceProvider` | `tag([...], DiscountRuleInterface::TAG)`; `when([PricingService::class, DiscountConfigService::class])->needs('$rules')->giveTagged(...)` |
| `OfferSelectionStrategyInterface` | `LowestPriceStrategy` | `PricingServiceProvider` | `bind` |
| `VendorNotifierInterface` | `LogVendorNotifier` | `AppServiceProvider` | `bind` |
| the pricing services (`Offer`, `Customer`, `DiscountConfig`, `Pricing`) | — | `PricingServiceProvider` | `singleton` (stateless) |
| `OrderService`, `VendorNotificationService`, `AuthService` | — | `AppServiceProvider` | `singleton` (stateless) |
| auth guard `web` | provider `customers` → `App\Models\Customer` | `config/auth.php` | session driver; sessions in Redis DB 2 (`SESSION_CONNECTION=session`) |
| rate limiter `api` | — | `AppServiceProvider::boot` | `RateLimiter::for('api', …)`: `config('marketplace.rate_limit_per_minute')` per IP, counted in Redis (`throttleApi('api', redis: true)`) |

Adding a rule touches exactly two places: the new class in `app/Discounts/` and its line in the
tag list (skill `new-discount-rule`).

## 5. Entry points — the call chain and its budget

The budgets are the ones in `rules/performance.md` §1. "Warm" means `catalog:warm` has run and the
customer and discount keys are filled.

| Entry point | Middleware | Request | Controller → service | Resource | Queries warm / cold |
|---|---|---|---|---|---|
| `GET /api/products` | api group | — | `ProductController@index` → `OfferService::catalog()` | `ProductResource` | 0 / 1 |
| `POST /api/cart/quote` | api group | `QuoteCartRequest` | `CartQuoteController@store` → `PricingService::quote($cart)` | `QuoteResource` | 0 / 2 (3 if even the catalog is cold) |
| `POST /api/auth/register` | api group + `EnsureSession` | `RegisterRequest` | `AuthController@register` → `AuthService::register(...)` | `{customer}` (201) | 1 (the insert) |
| `POST /api/auth/login` | api group + `EnsureSession` | `LoginRequest` | `AuthController@login` → `AuthService::login(...)` | `{customer}` | 1 (the customer by email) |
| `POST /api/auth/logout` | api group + `EnsureSession` | — | `AuthController@logout` → `AuthService::logout()` | 204 | 0 |
| `GET /api/auth/me` | api group | — | `AuthController@me` → `AuthService::current()` | `{customer\|null}` | 0 / 1 |
| `POST /api/orders` | api group + `RequireCustomer` + `RequireIdempotencyKey` | `PlaceOrderRequest` | `OrderController@store` → `OrderService::place(...)` | `OrderResource` (201, or 200 on replay) | 6 / ≤ 8; a replay costs 0 |
| `GET /api/orders/{id}` | api group + `RequireCustomer` | `ShowOrderRequest` | `OrderController@show` → `OrderService::find($id, $customerId)` | `OrderResource` | 0 / ≤ 5 |
| `GET /api/me/orders` | api group + `RequireCustomer` | `ListOrdersRequest` (`?cursor=`) | `OrderController@index` → `OrderService::history($customerId, $cursor)` | `OrderHistoryResource` | 4 for any page size |
| `NotifyVendorJob::handle` | — | `SubOrderSnapshot` | → `VendorNotificationService::notify()` | — | 1 / 1 |
| `NotifyVendorJob::failed` | — | `SubOrderSnapshot` | → `VendorNotificationService::markFailed()` | — | 1 / 1 |
| `catalog:warm` | — | — | `WarmCatalog` → `OfferService::warm()` | — | 1 |
| `offers:set-price {offer} {agorot}` | — | — | `SetOfferPrice` → `OfferService::updatePrice()` | — | 2 |

`AssignRequestId` is **global** (first in the stack), so even a 404 with no route carries a
request id. The api group, in order: `EnsureJsonRequest` → `EnsureApiKey` →
`EnsureFrontendRequestsAreStateful` (Sanctum: session + CSRF for the SPA's origin only) → `throttle:api`
(`rules/api-contract.md`). `RequireCustomer` and `EnsureSession` are route middleware; both read
only the session, never the DB. Middleware reads `config('marketplace.*')` and the request and never calls a
service. A rejection throws `App\Exceptions\Http\RequestRejected` (a `DomainException`), and
`App\Exceptions\ApiExceptionRenderer` turns every api/* exception into the error envelope.

Requests: `CartRequest` (abstract: `lines` rules, `toCart(): Cart` with the session's customer id,
null for a guest) ← `QuoteCartRequest`, `PlaceOrderRequest` (+ `expected_total_agorot`,
`expectedTotalAgorot(): int`, `idempotencyKey(): string` from the header that `RequireIdempotencyKey`
already checked). `CustomerRequest` (abstract: `customerId(): int` from the session) ←
`ShowOrderRequest`, `ListOrdersRequest` (`cursor`: a ULID). `Auth\RegisterRequest`,
`Auth\LoginRequest` (emails lower-cased, `clientIp()` for the login throttle).

## 6. Table ownership

One writer per table at runtime. Readers go through the owner's methods.

| Table | Runtime writer | Read by | Written at setup by |
|---|---|---|---|
| `categories` | — | `OfferService` (name, in the product join) | `DemoSeeder` |
| `vendors` | — | `OfferService` (name, email) | `DemoSeeder` |
| `products` | — | `OfferService` | `DemoSeeder` |
| `vendor_products` | `OfferService::updatePrice` | `OfferService` | `DemoSeeder` |
| `customers` | `CustomerService::register` | `CustomerService`, the `web` guard (login, through `AuthService`) | `DemoSeeder` (demo password `password`) |
| `discount_rules` | — | `DiscountConfigService` | `DemoSeeder` |
| `orders`, `sub_orders`, `order_items`, `order_item_discounts`, `order_item_alternatives` | `OrderService` | `OrderService` | — |
| `failed_jobs` | the framework | — | — |

## 7. Cache key ownership

| Key | Owner (the only writer) | Value | Rebuilt / dropped when |
|---|---|---|---|
| `v1:product:{id}` | `OfferService` | `ProductOffers` | rebuilt by `updatePrice`, `warm`; misses bulk-put by `forProducts` |
| `v1:catalog` | `OfferService` | `list<ProductOffers>` | entry replaced by `updatePrice`; rebuilt by `warm` |
| `v1:customer:{id}` | `CustomerService` | `CustomerData` | TTL only (registration creates a new id; nothing updates a customer) |
| `v1:discounts` | `DiscountConfigService` | compiled rule maps | TTL only (no write path in scope) |
| `v2:order:{id}` | `OrderService` | `OrderView` (v2: savings + alternatives) | put after commit; dropped by `markSubOrder` |
| `v1:idem:{key}` | `OrderService` | `{order_id, fingerprint}` (array) | put after commit; expiry |
| `login:{sha256(email\|ip)}` | `AuthService` (via `RateLimiter`) | failed sign-in count | cleared on success; decays after `marketplace.login.decay_seconds` |
| sessions (Redis DB 2) | the framework's session store | session id → customer id, CSRF token | regenerated on sign-in/up; invalidated on sign-out |

Every class a cached value contains is allow-listed in `config/cache.php` → `serializable_classes`.
Laravel 13 unserializes nothing else (a gadget-chain guard), and an unlisted class reads back as
`__PHP_Incomplete_Class`. `tests/Feature/Cache/CacheRoundTripTest.php` round-trips every key type.

## 8. DTOs — producer → consumer

| DTO | Built by | Consumed by | Cached in |
|---|---|---|---|
| `Cart`, `CartLine` | `CartRequest::toCart()` | `PricingService`, `OrderService` (fingerprint) | — |
| `Offer`, `ProductOffers` | `OfferService` | `PricingService`, `ProductResource`, `LowestPriceStrategy`, `PriceComparison` | `v1:product:*`, `v1:catalog` |
| `OfferAlternative` | `PriceComparison`; `OrderService::load` (from `order_item_alternatives`) | `PricedLine`, `OrderItemView`, `QuoteResource::alternative()` | inside `v2:order:*` |
| `CustomerData` | `CustomerService` (`get`, `fromModel`) | `PricingService`, rules, `CustomerResource`, `AuthController` | `v1:customer:*` |
| `DiscountRuleRow` | `DiscountConfigService` | each rule's `compile()` | inside `v1:discounts` |
| `PricingLine` | `PricingService` | rules' `apply()` | — |
| `AppliedDiscount`, `PricedLine`, `VendorGroup`, `Quote` | `PricingService` | `OrderService`, `QuoteResource`, `PriceChanged` details | — |
| `OrderView`, `SubOrderView`, `OrderItemView`, `PlacedOrder` | `OrderService` | `OrderResource`, `OrderController` (status code) | `v2:order:*` |
| `OrderHistory`, `OrderSummary` | `OrderService::history` | `OrderHistoryResource` | — |
| `SubOrderSnapshot` | `OrderService` | `NotifyVendorJob`, `VendorNotificationService`, `VendorNotifierInterface` | the queue payload |

## 9. Domain exceptions → HTTP

All are rendered by `App\Exceptions\ApiExceptionRenderer`, registered once in `bootstrap/app.php`.
The middleware's `RequestRejected` and the framework's validation / HTTP exceptions go through the
same renderer (`rules/api-contract.md` lists every code).

| Exception | Code | Status | Thrown by |
|---|---|---|---|
| `ProductUnavailable` | `PRODUCT_UNAVAILABLE` | 422 | `PricingService` |
| `CustomerNotFound` | `CUSTOMER_NOT_FOUND` | 422 | `CustomerService` |
| `PriceChanged` | `PRICE_CHANGED` | 409 | `OrderService::place` |
| `IdempotencyKeyReused` | `IDEMPOTENCY_KEY_REUSED` | 409 | `OrderService::place` |
| `OrderNotFound` | `ORDER_NOT_FOUND` | 404 | `OrderService::find` (also another customer's order) |
| `EmailTaken` | `EMAIL_TAKEN` | 422 | `CustomerService::register` |
| `InvalidCredentials` | `INVALID_CREDENTIALS` | 422 | `AuthService::login` |
| `TooManyLoginAttempts` | `TOO_MANY_LOGIN_ATTEMPTS` | 429 | `AuthService::login` |
| `RequestRejected::unauthenticated` / `::sessionRequired` | `UNAUTHENTICATED` / `SESSION_REQUIRED` | 401 / 400 | `RequireCustomer` / `EnsureSession` |
| (framework) `TokenMismatchException` → 419 | `CSRF_TOKEN_MISMATCH` | 419 | Sanctum's CSRF check |
| `TotalsMismatch` | `INTERNAL_ERROR` | 500 | `OrderService::place` (invariant check) |
| `MisconfiguredDiscountRule` | `INTERNAL_ERROR` | 500 | rules' `compile()`, via `DiscountConfigService` |

## 10. Frontend

```
route             page              hooks                                   endpoint
(layout)          AppLayout         useMe → UserMenu (useLogout)            GET /auth/me, POST /auth/logout
/                 CatalogPage       useProducts                             GET /products
                  + CartPanel       useCartRequest → useQuote               POST /cart/quote (debounced 300 ms)
/review           ReviewPage        useCartRequest(0) → useQuote,           POST /cart/quote, POST /orders
                                    usePlaceOrder (guest: sign-in link)
/login            LoginPage         useLogin                                POST /auth/login
/register         RegisterPage      useRegister                             POST /auth/register
/account/orders   MyOrdersPage*     useMyOrders (infinite, cursor)          GET /me/orders
/orders/:id/done  OrderDonePage*    (none: id from the URL)                 —
/orders/:id       OrderPage*        useOrder (polls 2 s while a             GET /orders/{id}
                  + SubOrderCard     sub-order is pending)
* wrapped in RequireAuth: a guest goes to /login?next=<path> (safeNext() keeps it in-app)
```

`useMe()` (`['me']`, `staleTime: Infinity`) is the only source of "who is signed in". Sign-in,
sign-up and sign-out write it directly and drop `['quote']`, `['order']`, `['my-orders']`, because
the customer changes every price. `useQuote` keys on `['quote', me.id, lines]` and waits for `useMe`.
`useLogout` navigates to `/` with `flushSync` before clearing `['me']`, so a private page's guard
never redirects to `/login` (that needs `RouterProvider` from `react-router/dom`).

`App.tsx`: `QueryClientProvider` → `CartProvider` → `RouterProvider` from `react-router/dom`
(`routes.tsx`, shared with the tests' memory router). Every hook calls `api/endpoints.ts` →
`api/client.ts`: base URL, headers, `credentials: 'include'`, the `X-XSRF-TOKEN` header on writes
(fetching `/sanctum/csrf-cookie` once if the cookie is missing, and once more on a 419), envelope →
`ApiError`. `api/types.ts` mirrors §5 and `rules/api-contract.md`. Cart state (`{ lines }` only) lives
in `CartProvider` (reducer + `localStorage`), read through `useCart()`. Nothing else holds client state.

## 11. Forbidden edges — what `tests/Architecture/` asserts

| Namespace | Must not reference |
|---|---|
| `App\Http\Controllers` | `App\Models`, `Illuminate\Support\Facades\DB`, `Cache`; any second service in one action |
| `App\Http\Middleware`, `App\Http\Requests`, `App\Http\Resources` | `App\Models` queries, `DB`, `App\Services` (they may read `Auth::guard('web')->id()`: the session, no query) |
| `App\Helpers`, `App\Discounts`, `App\Pricing` | `App\Models`, `DB`, `Cache`, `config()`, `App\Services` |
| `App\Data` | `App\Models`, `Illuminate\Database` |
| `App\Jobs`, `App\Console\Commands` | `App\Models`, `DB`; more than one service |
| `App\Services\*` | the services that are not below it in §1 |
| `App\Models` | `App\Services`, `DB` |
| anything outside `App\Services`, `App\Providers`, `App\Models` | the `DB` facade, `App\Models` (`AppServiceProvider` imports `DB` only for the slow-query listener) |
| `App\Services\*` (reflection) | a constructor dependency on a service not listed under it in `LayerRulesTest::SERVICE_GRAPH` = §1 |
| every file in `app/` | a missing `declare(strict_types=1);` |

`RoutesMatchMapTest` pins §5's routes and the api middleware order. `ContainerWiringTest` pins §4:
the tag order, rules sorted by priority, the contract bindings, the singletons.
