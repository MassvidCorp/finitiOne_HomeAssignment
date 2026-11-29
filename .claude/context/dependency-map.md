# Dependency map

Who depends on whom, who owns each table and cache key, and what each entry point costs.
Read it before you add a dependency, a query or a cache key. It tells you where the code
belongs and what it may call.

- **Status:** verified line by line against the code on 2026-11-29 (`sync-dependency-map`).
  `tests/Architecture/` checks the code against the rules in §1, §4 and §11 and the routes in §5. The
  query budgets in §5 are tested by `tests/Feature/Api/*QueryBudgetTest.php`, `OrderHistoryTest`,
  `OfferServiceTest` and `NotifyVendorJobTest`. `.claude/tools/ctx check` compares the class names.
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

 CatalogService ─► OfferService
 OrderService ─► OrderReadService                        (the cached order)
 AuthService ─► CustomerService                          (+ the session guard, RateLimiter)
```

A service may inject only the services drawn below it. `OrderReadService` injects none. No service injects `OrderService`
except `VendorNotificationService`. `OrderService` reaches it only through the queue.

## 2. Services

| Service | Injects | Public methods | Called by | Tables (R / W) | Cache keys (R / W) | Throws |
|---|---|---|---|---|---|---|
| `OfferService` | `OfferSelectionStrategyInterface` | `forProducts(list<int> $ids, bool $fresh = false): array<int, ProductOffers>` · `updatePrice(int $offerId, int $priceAgorot): void` | `PricingService`, `CatalogService`, `SetOfferPrice` | R `vendor_products` ⋈ `products` ⋈ `vendors` ⋈ `categories` · W `vendor_products` | R/W `v2:product:{id}` | — |
| `CatalogService` | `OfferService` | `page(?int $categoryId, string $search, ?int $cursor): ProductPage` · `categories(): list<CategoryData>` | `ProductController`, `CategoryController` | R `products`, `product_terms`, `categories`, `vendor_products` (exists) | R/W `v1:first-page:{category\|all}`, `v1:categories` | — |
| `CustomerService` | — | `get(int $id): CustomerData` · `register(string $name, string $email, string $password): Customer` · `static fromModel(Customer): CustomerData` | `PricingService`, `AuthService` | R/W `customers` | R/W `v1:customer:{id}` | `CustomerNotFound`, `EmailTaken` |
| `DiscountConfigService` | `iterable $rules` | `compiled(): array<string, array>` (rule key → compiled map) | `PricingService` | R `discount_rules` | R/W `v1:discounts` | `MisconfiguredDiscountRule` |
| `PricingService` | `OfferService`, `CustomerService`, `DiscountConfigService`, `iterable $rules` | `quote(Cart $cart, bool $authoritative = false): Quote` (a guest cart, `customerId` null, is priced as `CustomerData::guest()`) | `CartQuoteController`, `OrderService` | — | — | `ProductUnavailable`, (`CustomerNotFound`) |
| `OrderService` | `PricingService`, `OrderReadService` | `place(Cart $cart, int $expectedTotalAgorot, string $idempotencyKey): PlacedOrder` · `markSubOrder(SubOrderSnapshot $s, SubOrderStatus $to): void` | `CheckoutController`, `VendorNotificationService` | W `orders`, `sub_orders`, `order_items`, `order_item_discounts`, `order_item_alternatives` · R `orders` (by idempotency key) | R/W `v1:idem:{key}` | `PriceChanged`, `IdempotencyKeyReused`, `TotalsMismatch` |
| `OrderReadService` | — | `find(string $id, int $customerId): OrderView` · `get(string $id): OrderView` (no owner check: services only) · `history(int $customerId, ?string $cursor): OrderHistory` · `remember(OrderView)` · `forget(string $id)` | `OrderController`, `OrderService` | R the order tables | R/W `v2:order:{id}` | `OrderNotFound` |
| `AuthService` | `CustomerService` | `register(name, email, password, Session): CustomerData` · `login(email, password, ip, Session): CustomerData` · `logout(Session): void` · `current(): ?CustomerData` | `AuthController` | via `CustomerService` and the `web` session guard (R `customers` on login) | R/W `login:{sha256(email\|ip)}` (RateLimiter) | `EmailTaken`, `InvalidCredentials`, `TooManyLoginAttempts` |
| `VendorNotificationService` | `VendorNotifierInterface`, `OrderService` | `notify(SubOrderSnapshot $s): void` · `markFailed(SubOrderSnapshot $s): void` | `NotifyVendorJob` | — (through `OrderService`) | — | — |

Notes that the wiring depends on:

- `OfferService` runs the strategy **once, when it builds a `ProductOffers` entry**, and stores the
  winner as `ProductOffers::$best`. `PricingService` reads `$best` and never calls the strategy.
- `Offer` carries `vendorName` and `vendorEmail`, so `OrderBuilder` builds each
  `SubOrderSnapshot` from the quote with no `vendors` query.
- `updatePrice` runs 2 queries (the UPDATE, which returns the product id, then a reload of that
  product's cheapest offers) and rebuilds `v2:product:{id}`.
- `CatalogService` chooses product ids; `OfferService::forProducts` prices them.
- `CustomerService` writes `customers` only through `register` (a new row, so no cached entry to
  rebuild). `DiscountConfigService` has no runtime write path. `make fresh` clears the cache after
  seeding.
- `AuthService` gets the session passed in by `AuthController` (`$request->session()`); it never
  reads the request. `current()` returns the cached `CustomerData` for the signed-in id.
- The price comparison (`alternatives`, `savings`) comes from `PriceComparison`, using the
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
| `PriceComparison` | helper, static | — | `Offer` → `OfferAlternative` | `OfferService` (`perUnit`, once per build), `PricingService` (`forQuantity`, `savings`) |
| `OrderBuilder` | helper, static | — | `Quote` → `OrderDraft`; throws `TotalsMismatch` | `OrderService` |
| `SearchTerms` | helper, static | — | — | `CatalogService`, `DemoSeeder` |
| `LogVendorNotifier` | notifier | `VendorNotifierInterface` | `Log` facade (its one side effect) | `VendorNotificationService` |

## 4. Contracts and bindings

| Contract | Implementations | Bound in | How |
|---|---|---|---|
| `DiscountRuleInterface` | the three rules | `PricingServiceProvider` | `tag([...], DiscountRuleInterface::TAG)`; `when([PricingService::class, DiscountConfigService::class])->needs('$rules')->giveTagged(...)` |
| `OfferSelectionStrategyInterface` | `LowestPriceStrategy` | `PricingServiceProvider` | `bind` |
| `VendorNotifierInterface` | `LogVendorNotifier` | `AppServiceProvider` | `bind` |
| the pricing services (`Offer`, `Customer`, `DiscountConfig`, `Pricing`) | — | `PricingServiceProvider` | `singleton` (stateless) |
| `CatalogService`, `OrderReadService`, `OrderService`, `VendorNotificationService`, `AuthService` | — | `AppServiceProvider` | `singleton` (stateless) |
| auth guard `web` | provider `customers` → `App\Models\Customer` | `config/auth.php` | session driver; sessions in Redis DB 2 (`SESSION_CONNECTION=session`) |
| rate limiter `api` | — | `AppServiceProvider::boot` | `RateLimiter::for('api', …)`: `config('marketplace.rate_limit_per_minute')` per IP, counted in Redis (`throttleApi('api', redis: true)`) |

Adding a rule touches exactly two places: the new class in `app/Discounts/` and its line in the
tag list (skill `new-discount-rule`).

## 5. Entry points — the call chain and its budget

The budgets are the ones in `rules/performance.md` §1. "Warm" means the request's products are cached and the
customer and discount keys are filled. **Every request from a signed-in browser adds 1** to the numbers
below: Sanctum's `AuthenticateSession` loads the customer by primary key (decision 44,
`SessionQueryBudgetTest`).

| Entry point | Middleware | Request | Controller → service | Resource | Own queries warm / cold |
|---|---|---|---|---|---|
| `GET /api/products` | api group | `ListProductsRequest` | `ProductController@index` → `CatalogService::page(...)` | `ProductPageResource` | 0 on the first page, else 1 / 2 |
| `GET /api/categories` | api group | — | `CategoryController@index` → `CatalogService::categories()` | `CategoryResource` | 0 / 1 |
| `POST /api/cart/quote` | api group | `QuoteCartRequest` | `CartQuoteController@store` → `PricingService::quote($cart)` | `QuoteResource` | 0 / 2 (3 if the products aren't cached either) |
| `POST /api/auth/register` | api group + `EnsureSession` | `RegisterRequest` | `AuthController@register` → `AuthService::register(...)` | `{customer}` (201) | 1 (the insert) |
| `POST /api/auth/login` | api group + `EnsureSession` | `LoginRequest` | `AuthController@login` → `AuthService::login(...)` | `{customer}` | 1 (the customer by email) |
| `POST /api/auth/logout` | api group + `EnsureSession` | — | `AuthController@logout` → `AuthService::logout()` | 204 | 0 |
| `GET /api/auth/me` | api group | — | `AuthController@me` → `AuthService::current()` | `{customer\|null}` | 0 / 1 |
| `POST /api/orders` | api group + `RequireCustomer` + `RequireIdempotencyKey` | `PlaceOrderRequest` | `CheckoutController@store` → `OrderService::place(...)` | `OrderResource` (201, or 200 on replay) | 6 / ≤ 8; a replay costs 0 |
| `GET /api/orders/{id}` | api group + `RequireCustomer` | `ShowOrderRequest` | `OrderController@show` → `OrderReadService::find($id, $customerId)` | `OrderResource` | 0 / ≤ 5 |
| `GET /api/me/orders` | api group + `RequireCustomer` | `ListOrdersRequest` (`?cursor=`) | `OrderController@index` → `OrderReadService::history($customerId, $cursor)` | `OrderHistoryResource` | 4 for any page size; 3 on later pages |
| `NotifyVendorJob::handle` | — | `SubOrderSnapshot` | → `VendorNotificationService::notify()` | — | 1 / 1 |
| `NotifyVendorJob::failed` | — | `SubOrderSnapshot` | → `VendorNotificationService::markFailed()` | — | 1 / 1 |
| `offers:set-price {offer} {agorot}` | — | — | `SetOfferPrice` → `OfferService::updatePrice()` | — | 2 |

`AssignRequestId` is **global** (first in the stack), so even a 404 with no route carries a
request id. The api group, in order: `EnsureJsonRequest` → `EnsureApiKey` →
`EnsureFrontendRequestsAreStateful` (Sanctum: session + CSRF for the SPA's origin only) → `throttle:api`
(`rules/api-contract.md`). `RequireCustomer` and `EnsureSession` are route middleware. Neither adds a query: `RequireCustomer` uses the
customer that Sanctum has already loaded. Middleware reads `config('marketplace.*')` and the request and never calls a
service. A rejection throws `App\Exceptions\Http\RequestRejected` (a `DomainException`), and
`App\Exceptions\ApiExceptionRenderer` turns every api/* exception into the error envelope.

Requests: `CartRequest` (abstract: `lines` rules, `toCart(): Cart` with the session's customer id,
null for a guest) ← `QuoteCartRequest`, `PlaceOrderRequest` (+ `expected_total_agorot`,
`expectedTotalAgorot(): int`, `idempotencyKey(): string` from the header that `RequireIdempotencyKey`
already checked). `CustomerRequest` (abstract: `customerId(): int` from the session) ←
`ShowOrderRequest`, `ListOrdersRequest` (`cursor`: a ULID). `ListProductsRequest` (category, search, cursor). `Auth\RegisterRequest`,
`Auth\LoginRequest` (emails lower-cased, `clientIp()` for the login throttle).

## 6. Table ownership

One writer per table at runtime. Readers go through the owner's methods.

| Table | Runtime writer | Read by | Written at setup by |
|---|---|---|---|
| `categories` | — | `CatalogService`, `OfferService` (name, in the product join) | `DemoSeeder` |
| `product_terms` | — | `CatalogService` | `DemoSeeder` |
| `vendors` | — | `OfferService` (name, email) | `DemoSeeder` |
| `products` | — | `CatalogService`, `OfferService` | `DemoSeeder` |
| `vendor_products` | `OfferService::updatePrice` | `OfferService`, `CatalogService` (has an active offer?) | `DemoSeeder` |
| `customers` | `CustomerService::register` | `CustomerService`, the `web` guard (sign-in by email, and once per signed-in request by id) | `DemoSeeder` (demo password `password`) |
| `discount_rules` | — | `DiscountConfigService` | `DemoSeeder` |
| `orders`, `sub_orders`, `order_items`, `order_item_discounts`, `order_item_alternatives` | `OrderService` | `OrderReadService`, `OrderService` (idempotency key) | — |
| `failed_jobs` | the framework | — | — |

## 7. Cache key ownership

| Key | Owner (the only writer) | Value | Rebuilt / dropped when |
|---|---|---|---|
| `v2:product:{id}` | `OfferService` | `ProductOffers` | misses bulk-put by `forProducts`; rebuilt by `updatePrice` |
| `v1:first-page:{category\|all}` | `CatalogService` | `list<int>` | 60 s TTL |
| `v1:categories` | `CatalogService` | `list<CategoryData>` | TTL |
| `v1:customer:{id}` | `CustomerService` | `CustomerData` | TTL only (registration creates a new id; nothing updates a customer) |
| `v1:discounts` | `DiscountConfigService` | compiled rule maps | TTL only (no write path in scope) |
| `v2:order:{id}` | `OrderReadService` | `OrderView` (v2: savings + alternatives) | `OrderService` calls `remember` after commit and `forget` in `markSubOrder` |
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
| `Offer` | `OfferService` | `LowestPriceStrategy`, `PriceComparison`; held by `ProductOffers`, `PricingLine`, `PricedLine` | inside `v2:product:*` |
| `ProductOffers` | `OfferService` | `PricingService`, `CatalogService`, `ProductResource`; held by `ProductPage`, `PricingLine` | `v2:product:*` |
| `ProductPage`, `CategoryData` | `CatalogService` | `ProductPageResource`, `CategoryResource` | `CategoryData` in `v1:categories` |
| `OrderDraft` | `OrderBuilder` | `OrderService` | — |
| `OfferAlternative` | `PriceComparison`; `OrderReadService::load` (from `order_item_alternatives`) | `QuoteResource::alternative()`; held by `ProductOffers`, `PricedLine`, `OrderItemView` | inside `v2:product:*` and `v2:order:*` |
| `CustomerData` | `CustomerService` (`get`, `fromModel`); `CustomerData::guest()`, called by `PricingService` | `PricingService`, rules, `AuthService`, `AuthController`, `CustomerResource`; held by `Quote` | `v1:customer:*` |
| `DiscountRuleRow` | `DiscountConfigService` | each rule's `compile()` | inside `v1:discounts` |
| `PricingLine` | `PricingService` | rules' `apply()` | — |
| `AppliedDiscount` | `AbstractPercentageRule`; `PricingService` (when it clamps one); `OrderReadService::load` | `PricingService`, `QuoteResource`; held by `PricedLine`, `OrderItemView` | inside `v2:order:*` |
| `PricedLine`, `VendorGroup` | `PricingService` | `OrderBuilder`, `QuoteResource`; held by `Quote` | — |
| `Quote` | `PricingService` | `OrderService` (the total), `OrderBuilder`, `QuoteResource`, `PriceChanged` (its details, rendered by `ApiExceptionRenderer`) | — |
| `OrderView`, `SubOrderView`, `OrderItemView` | `OrderBuilder` (new orders), `OrderReadService` | `OrderResource`; `OrderView` is held by `OrderDraft`, `PlacedOrder` | `v2:order:*` |
| `PlacedOrder` | `OrderService` | `CheckoutController` (status code) | — |
| `OrderHistory`, `OrderSummary`, `OrderTotals` | `OrderReadService::history` | `OrderHistoryResource` | — |
| `SubOrderSnapshot` | `OrderBuilder` | `OrderService` (dispatch, `markSubOrder`), `NotifyVendorJob`, `VendorNotificationService`, `LogVendorNotifier`; held by `OrderDraft` | the queue payload |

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
| `OrderNotFound` | `ORDER_NOT_FOUND` | 404 | `OrderReadService::find` (also another customer's order) |
| `EmailTaken` | `EMAIL_TAKEN` | 422 | `CustomerService::register` |
| `InvalidCredentials` | `INVALID_CREDENTIALS` | 422 | `AuthService::login` |
| `TooManyLoginAttempts` | `TOO_MANY_LOGIN_ATTEMPTS` | 429 | `AuthService::login` |
| `RequestRejected::unauthenticated` / `::sessionRequired` | `UNAUTHENTICATED` / `SESSION_REQUIRED` | 401 / 400 | `RequireCustomer` / `EnsureSession` |
| (framework) `TokenMismatchException` → 419 | `CSRF_TOKEN_MISMATCH` | 419 | Sanctum's CSRF check |
| `TotalsMismatch` | `INTERNAL_ERROR` | 500 | `OrderBuilder::build` (invariant check) |
| `MisconfiguredDiscountRule` | `INTERNAL_ERROR` | 500 | rules' `compile()`, via `DiscountConfigService` |

## 10. Frontend

```
route             page              hooks                                   endpoint
(layout)          AppLayout         useMe → UserMenu (useLogout)            GET /auth/me, POST /auth/logout
/                 CatalogPage       useCatalogFilters (URL), useProducts    GET /products, GET /categories
                                    (paged), useCategories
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
in `CartProvider` (reducer + `localStorage`), read through `useCart()`. The catalog's filters (`category`, `search`) live in the URL, read by
`useCatalogFilters`; its only local state is the text being typed, which belongs to one history
entry. Everything else is local UI state: form fields, an open menu, the "prices changed" notice.

`main.tsx` renders in React's `StrictMode`. In development only, it mounts every component twice, so a
page's first load shows each GET twice in the network tab: one cancelled, one kept. A production build
sends one.

## 11. Forbidden edges — what `tests/Architecture/` asserts

| Namespace | Must not reference |
|---|---|
| `App\Http\Controllers` | `App\Models`, `Illuminate\Support\Facades\DB`, `Cache`; more than one service per class (also jobs and commands) |
| `App\Http\Middleware`, `App\Http\Requests`, `App\Http\Resources` | `App\Models`, `DB`, `App\Services`; requests and resources also never `Cache`; resources also never `App\Helpers` or `config()` (middleware and requests may read `Auth::guard('web')->id()`) |
| `App\Helpers`, `App\Discounts`, `App\Pricing` | `App\Models`, `App\Services`, any facade, `Illuminate\Database`, `config()`, `cache()`, `app()` |
| `App\Data` | `App\Models`, `App\Services`, `Illuminate\Database` |
| `App\Jobs`, `App\Console\Commands` | `App\Models`, `DB`; more than one service |
| `App\Services\*` | the services that are not below it in §1 |
| `App\Models` | `App\Services`, `DB` |
| anything outside `App\Services`, `App\Providers`, `App\Models` | the `DB` facade, `App\Models` (`AppServiceProvider` imports `DB` only for the slow-query listener) |
| `App\Services\*` (reflection) | a constructor dependency on a service not listed under it in `LayerRulesTest::SERVICE_GRAPH` = §1 |
| every file in `app/` | a missing `declare(strict_types=1);` |

`RoutesMatchMapTest` pins §5's routes and the api middleware order. `ContainerWiringTest` pins §4:
the tag order, rules sorted by priority, the contract bindings, the singletons.
