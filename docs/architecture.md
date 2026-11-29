# Architecture

Status: **matches the code as of 2026-11-29**. Visual version of §2, §3 and §8: `data-model.html`
(open it in a browser). Requirements: `requirements.md`. Rationale for each
non-obvious choice: `decisions.md`. The agent rules in `.claude/rules/` enforce this document.

---

## 1. System at a glance

```
 Browser (React SPA, :5173)
   │  JSON over HTTP · X-Api-Key · Idempotency-Key on POST /orders
   ▼
 nginx (:8080) ──► php-fpm  (Laravel 13, PHP 8.3)
                     │
                     ├──► SQL Server 2022   source of truth: catalog, customers, rules, orders
                     ├──► Redis 7           cache (products, config, orders) + sessions + queue
                     │
 queue worker  ◄─────┘  (same image)  NotifyVendorJob → storage/logs/laravel.log
```

Request path inside Laravel, the contract from `.claude/rules/architecture.md`:

```
Middleware → Route → FormRequest → Controller → Service → (Helpers · Rules · Strategy) → Model/DB
Entry points that skip HTTP: Job → Service, Console command → Service
```

---

## 2. Domain model

```
categories 1──* products 1──* vendor_products *──1 vendors
                   │               │ (an "offer": one vendor's price for one product)
                   │1──* product_terms (search words)
discount_rules (rule parameters)   ▼  snapshot at order time
customers 1──* orders 1──* sub_orders (one per vendor) 1──* order_items 1──* order_item_discounts
                                                                        1──* order_item_alternatives
```

- An **offer** (`vendor_products`) is one vendor's price for one product.
- An **order** belongs to a customer and holds the totals.
- A **sub-order** is the slice of an order fulfilled by one vendor. Exactly one per vendor in the order.
- An **order item** is one product line, priced from the winning offer.
- An **order item discount** is one discount rule applied to one line: the audit trail.
- An **order item alternative** is another vendor's price for that item, as it was at order time.

---

## 3. Database schema (SQL Server)

Conventions from `.claude/rules/sqlserver.md`: money is `bigint` agorot, percentages are `int`
basis points, strings are `nvarchar(n)`, order-tree PKs are ULIDs (`nchar(26)`), catalog PKs are
`bigint identity`, every FK column is indexed, and deletes cascade only down the order tree and from a product to its search words.
"restrict" below means SQL Server's `NO ACTION` (`noActionOnDelete()`): the delete fails while a child row exists.

### 3.1 Catalog

**categories**

| Column | Type | Notes |
|---|---|---|
| id | bigint identity PK | |
| name | nvarchar(100) | unique |
| created_at, updated_at | datetime2(3) | |

**vendors**

| Column | Type | Notes |
|---|---|---|
| id | bigint identity PK | |
| name | nvarchar(150) | |
| email | nvarchar(200) | the notification target; logged, never mailed |
| created_at, updated_at | datetime2(3) | |

**products**

| Column | Type | Notes |
|---|---|---|
| id | bigint identity PK | |
| category_id | bigint FK → categories | restrict; indexed |
| sku | nvarchar(40) | unique |
| name | nvarchar(200) | |
| created_at, updated_at | datetime2(3) | |

**vendor_products** (offers)

| Column | Type | Notes |
|---|---|---|
| id | bigint identity PK | |
| vendor_id | bigint FK → vendors | restrict |
| product_id | bigint FK → products | restrict |
| price_agorot | bigint | `CHECK (price_agorot > 0)` |
| is_active | bit | default 1 |
| created_at, updated_at | datetime2(3) | |

Indexes:
- `UNIQUE (vendor_id, product_id)`: one offer per vendor per product.
- `ix_vp_lookup (product_id, is_active, price_agorot, vendor_id)`. Price-ordered, so it covers the offer
  read: one seek per product, no key lookups.

**product_terms** (the search index)

| column | type | notes |
|---|---|---|
| term | nvarchar(40) | PK part 1: a lower-case word of the name or SKU (`Helpers\SearchTerms`) |
| product_id | bigint FK → products | PK part 2, cascade. Index `(product_id, term)` |

Whoever writes a product writes its terms. Today that is only the seeder.

### 3.2 Customers and discount rules

**customers**

| Column | Type | Notes |
|---|---|---|
| id | bigint identity PK | |
| name | nvarchar(150) | |
| email | nvarchar(200) | unique |
| loyalty_tier | nvarchar(20) | `none` / `silver` / `gold`, cast to `LoyaltyTier` enum; default `none` |
| password | nvarchar(255) | bcrypt hash (the model's `hashed` cast). The customer is the account (decision 27) |
| remember_token | nvarchar(100), null | framework field; unused (no "remember me") |
| created_at, updated_at | datetime2(3) | |

The email is unique, and SQL Server's default collation compares case-insensitively; the API
lower-cases emails on the way in as well.

**discount_rules**: the *parameters* of the discount engine. The *behaviour* lives in PHP
classes. One row is one configured instance of a rule.

| Column | Type | Notes |
|---|---|---|
| id | bigint identity PK | |
| rule_key | nvarchar(50) | matches a rule class's `KEY` (`quantity_threshold`, `category`, `loyalty`); indexed |
| label | nvarchar(100) | shown to the customer ("Books -10%") |
| basis_points | int | `CHECK (basis_points BETWEEN 1 AND 10000)` |
| category_id | bigint FK → categories, null | restrict. Used by `category` (required) and `quantity_threshold` (optional scope) |
| min_quantity | int, null | used by `quantity_threshold` (required). `CHECK (min_quantity >= 2)` |
| loyalty_tier | nvarchar(20), null | used by `loyalty` (required) |
| is_active | bit | default 1 |
| created_at, updated_at | datetime2(3) | |

Typed nullable columns instead of a JSON blob: the database enforces FKs and ranges on rule
parameters. A future rule needing a new parameter adds one nullable column. Order processing is
untouched. Each rule class validates its own rows when compiling (§6.2).

### 3.3 Orders (immutable snapshots)

**orders**

| Column | Type | Notes |
|---|---|---|
| id | nchar(26) ULID PK | also the public id in URLs: not enumerable |
| customer_id | bigint FK → customers | restrict. `ix_orders_customer (customer_id, id) INCLUDE (created_at, the four amounts)`: "my orders, newest first" and the lifetime totals never touch the table |
| idempotency_key | nvarchar(64) | **NOT NULL, unique** |
| request_fingerprint | nchar(64) | sha256 of the canonical cart (§7.3) |
| status | nvarchar(20) | `placed` (enum `OrderStatus`) |
| currency | nchar(3) | `ILS` |
| subtotal_agorot, discount_agorot, total_agorot | bigint | |
| savings_agorot | bigint | Σ the items' savings, at order time (decision 28) |
| created_at, updated_at | datetime2(3) | |

**sub_orders**

| Column | Type | Notes |
|---|---|---|
| id | nchar(26) ULID PK | |
| order_id | nchar(26) FK → orders | **cascade**; part of the unique key below |
| vendor_id | bigint FK → vendors | restrict; indexed |
| vendor_name | nvarchar(150) | snapshot, so reads never join vendors |
| status | nvarchar(20) | `pending` → `notified` / `failed` (enum `SubOrderStatus`) |
| subtotal_agorot, discount_agorot, total_agorot | bigint | |
| notified_at | datetime2(3), null | |
| created_at, updated_at | datetime2(3) | |

`UNIQUE (order_id, vendor_id)`: one sub-order per vendor per order, enforced by the engine.

**order_items**

| Column | Type | Notes |
|---|---|---|
| id | nchar(26) ULID PK | |
| sub_order_id | nchar(26) FK → sub_orders | **cascade**; indexed |
| product_id | bigint FK → products | restrict; indexed |
| vendor_product_id | bigint FK → vendor_products | restrict; indexed. The exact offer that won |
| product_name | nvarchar(200) | snapshot |
| quantity | int | `CHECK (quantity >= 1)` |
| unit_price_agorot, subtotal_agorot, discount_agorot, total_agorot | bigint | |
| savings_agorot | bigint | vs the next-cheapest vendor, pre-discount (rules/money.md → Savings) |
| created_at, updated_at | datetime2(3) | |

**order_item_discounts**

| Column | Type | Notes |
|---|---|---|
| id | bigint identity PK | nothing references it, so identity is fine for bulk insert |
| order_item_id | nchar(26) FK → order_items | **cascade**; indexed |
| discount_rule_id | bigint FK → discount_rules | restrict; indexed |
| rule_key | nvarchar(50) | snapshot |
| label | nvarchar(100) | snapshot |
| basis_points | int | snapshot |
| amount_agorot | bigint | |
| sequence | tinyint | application order, 1-based |
| created_at | datetime2(3) | |

**order_item_alternatives**: the price comparison the item was bought with (decision 29).

| Column | Type | Notes |
|---|---|---|
| id | bigint identity PK | nothing references it |
| order_item_id | nchar(26) FK → order_items | **cascade**; indexed |
| vendor_id | bigint FK → vendors | restrict; indexed |
| vendor_name | nvarchar(150) | snapshot |
| unit_price_agorot | bigint | that vendor's price at order time |
| extra_cost_agorot | bigint | (that price − the chosen price) × quantity |
| sequence | tinyint | 1 = the next-cheapest |
| created_at | datetime2(3) | |

Cascade audit: the only cascading chains are `orders → sub_orders → order_items →
order_item_discounts`, `order_items → order_item_alternatives` and `products → product_terms`. No table
is reached by two of them, and every other FK is restrict,
so error 1785 can't occur.

### 3.4 Framework tables

Keep `failed_jobs` (from the skeleton's jobs migration). Remove the skeleton's `users`,
`password_reset_tokens`, `sessions`, `cache`, `jobs` and `job_batches` tables: customers are the
accounts, sessions live in Redis DB 2 (`SESSION_DRIVER=redis`), and so do the cache and the queue.
Sanctum's `personal_access_tokens` isn't published: the SPA uses the session, not tokens.

---

## 4. Backend structure

```
backend/app/
  Console/Commands/SetOfferPrice.php        offers:set-price {offer} {agorot} → OfferService::updatePrice
  Contracts/
    DiscountRuleInterface.php
    OfferSelectionStrategyInterface.php
    VendorNotifierInterface.php
  Data/                                      final readonly DTOs
    Cart.php, CartLine.php                   input
    ProductOffers.php, Offer.php             catalog read model (what the cache holds)
    CustomerData.php
    DiscountRuleRow.php                      one discount_rules row
    PricingLine.php                          rule input: line + offer + remaining amount
    AppliedDiscount.php, PricedLine.php, VendorGroup.php, Quote.php
    OrderView.php, SubOrderView.php, OrderItemView.php, PlacedOrder.php, SubOrderSnapshot.php
    OrderDraft.php, OrderHistory.php, OrderSummary.php, OrderTotals.php
    ProductPage.php, CategoryData.php
  Discounts/
    AbstractPercentageRule.php
    QuantityThresholdRule.php
    CategoryDiscountRule.php
    LoyaltyCustomerDiscountRule.php
  Enums/  LoyaltyTier.php, OrderStatus.php, SubOrderStatus.php
  Exceptions/Domain/
    DomainException.php (abstract: code(), status(), details())
    ProductUnavailable.php, CustomerNotFound.php, OrderNotFound.php,
    PriceChanged.php, IdempotencyKeyReused.php, TotalsMismatch.php, MisconfiguredDiscountRule.php,
    EmailTaken.php, InvalidCredentials.php, TooManyLoginAttempts.php
  Exceptions/Http/RequestRejected.php        the middleware's rejections (a DomainException)
  Exceptions/ApiExceptionRenderer.php        turns every api/* error into the one envelope
  Helpers/Money.php, PriceComparison.php (other vendors + savings), OrderBuilder.php (quote → order
          rows and view), SearchTerms.php (text → search words). All pure
  Http/
    Controllers/Api/ ProductController, CategoryController, CartQuoteController, CheckoutController
                     (place), OrderController (read), AuthController
    Middleware/      AssignRequestId, EnsureJsonRequest, EnsureApiKey, RequireIdempotencyKey,
                     RequireCustomer, EnsureSession
    Requests/        CartRequest (abstract: line rules + toCart() with the session's customer),
                     QuoteCartRequest, PlaceOrderRequest, CustomerRequest (abstract: customerId()),
                     ShowOrderRequest, ListOrdersRequest, ListProductsRequest, Auth/RegisterRequest, Auth/LoginRequest
    Resources/       ProductResource, ProductPageResource, CategoryResource, CustomerResource, QuoteResource, OrderResource, OrderHistoryResource
  Jobs/NotifyVendorJob.php
  Models/  Category, Vendor, Product, VendorProduct, Customer, DiscountRule,
           Order, SubOrder, OrderItem, OrderItemDiscount, OrderItemAlternative
           (Customer extends Authenticatable: the session guard's provider)
  Notifiers/LogVendorNotifier.php
  Pricing/LowestPriceStrategy.php
  Providers/AppServiceProvider.php, PricingServiceProvider.php
  Services/
    OfferService.php              owns vendor_products and v2:product:*: the best offers per product
                                  (cache + DB) and price updates
    CatalogService.php            browsing: pages, search, categories
    CustomerService.php           customer lookup (cached) and registration
    AuthService.php               sign-up, sign-in (throttled), sign-out on the session guard
    DiscountConfigService.php     loads + compiles discount_rules (cached)
    PricingService.php            cart → Quote (the engine)
    OrderService.php              order writes: place (idempotent), dispatch, sub-order status
    OrderReadService.php          order reads: one order (cached), the history
    VendorNotificationService.php job handler: notify + mark sub-order
config/marketplace.php                 api_keys, cart limits, cache TTLs, comparison size, order page size, login throttle
config/auth.php                   one guard (web, session) over the customers table
```

### Service dependency graph (no cycles)

```
OrderService ──► OrderReadService          (the order's cache entry)
CatalogService ──► OfferService

OrderService ──► PricingService ──► OfferService ──► LowestPriceStrategy (via interface)
     ▲                 ├──────────► CustomerService
     │                 ├──────────► DiscountConfigService ──► [tagged rules].compile()
     │                 └──────────► [tagged rules].apply() ──► Money
     │
NotifyVendorJob ──► VendorNotificationService ──► VendorNotifierInterface
                              └──► OrderService::markSubOrder()  (OrderService owns sub_orders)

AuthController ──► AuthService ──► CustomerService       (+ the web session guard, RateLimiter)
```

`OrderService` only *dispatches* the job, which runs on another process, so the injection graph
has no cycle. Per-class detail (dependencies, callers, tables, cache keys, budgets):
`.claude/context/dependency-map.md`.

---

## 5. API

Headers, middleware order and the error envelope: `.claude/rules/api-contract.md`.

### `GET /api/categories`

`[{ "id": 2, "name": "Books" }, …]`, by name.

### `GET /api/products?category=&search=&cursor=`

24 products per page, by id. All parameters are optional: `category` is an id, `cursor` is the
previous page's `next_cursor`, and every word of `search` (up to 5) must start a word of the
product's name or SKU ("wire mou" finds "Wireless Mouse").

```json
{
  "products": [{
    "id": 1, "sku": "EL-MOUSE-01", "name": "Wireless Mouse",
    "category": { "id": 1, "name": "Electronics" },
    "offer_count": 4,
    "best_offer": { "vendor_product_id": 2, "vendor": { "id": 2, "name": "MegaStore" }, "price_agorot": 8490 },
    "other_offers": [
      { "vendor": { "id": 1, "name": "TechZone" }, "unit_price_agorot": 8990, "extra_cost_agorot": 500 },
      { "vendor": { "id": 4, "name": "PrimeDeals" }, "unit_price_agorot": 9290, "extra_cost_agorot": 800 },
      { "vendor": { "id": 5, "name": "CityMarket" }, "unit_price_agorot": 9990, "extra_cost_agorot": 1500 }
    ]
  }],
  "next_cursor": null
}
```

Products with no active offer aren't listed, because they can't be bought. `other_offers` is per
unit and comes from the cached `ProductOffers`, so it costs no query.

### Accounts: `/api/auth/*`

The SPA signs in with Sanctum's SPA mode (decision 27): `GET /sanctum/csrf-cookie`, then writes
carry `X-XSRF-TOKEN`. Every response is `{ "customer": { "id", "name", "loyalty_tier" } | null }`.

| Endpoint | Body | Outcome |
|---|---|---|
| `POST /auth/register` | `name`, `email`, `password` (≥ 8, a letter and a digit), `password_confirmation` | `201`, signed in, tier `none`; `422 EMAIL_TAKEN`; `422 VALIDATION_FAILED` |
| `POST /auth/login` | `email`, `password` | `200`; `422 INVALID_CREDENTIALS` (one message for both causes); `429 TOO_MANY_LOGIN_ATTEMPTS` after 5 failures per email + IP |
| `POST /auth/logout` | `{}` | `204`; the session is invalidated |
| `GET /auth/me` | — | `200`, `customer` or `null` |

Without a session (a client not on the SPA's origin), the three writes answer `400 SESSION_REQUIRED`.

### `GET /api/me/orders?cursor=`

Signed in only (`401 UNAUTHENTICATED` otherwise). Ten orders per page, newest first; `cursor` is
the previous page's `next_cursor` (the last order id).

```json
{
  "orders": [ { "id": "01M8…", "created_at": "…", "subtotal_agorot": 47240, "discount_agorot": 5334,
                "total_agorot": 41906, "savings_agorot": 2500, "vendor_count": 3,
                "pending_count": 0, "failed_count": 0,
                "items": [ { "product_name": "Wireless Mouse", "quantity": 1 } ] } ],
  "next_cursor": null,
  "summary": { "orders_count": 1, "spent_agorot": 41906, "discount_agorot": 5334, "savings_agorot": 2500 }
}
```

`summary` is `null` on later pages (`?cursor=`): the first page already has the totals.

### `POST /api/cart/quote`

Request:
```json
{ "lines": [ { "product_id": 1, "quantity": 1 }, { "product_id": 2, "quantity": 5 } ] }
```

The customer is the session's (a guest is priced at the standard tier and gets `"customer": null`).
Validation: `lines` array with 1–100 items. `lines.*.product_id`
integer ≥ 1, distinct. `lines.*.quantity` integer 1–999. Unknown fields are rejected.

Response `200`:
```json
{
  "currency": "ILS",
  "customer": { "id": 1, "name": "Dana Levi", "loyalty_tier": "gold" },
  "lines": [
    {
      "product_id": 2, "product_name": "USB-C Cable", "category_id": 1, "quantity": 5,
      "vendor": { "id": 1, "name": "TechZone" }, "vendor_product_id": 3,
      "unit_price_agorot": 2990, "subtotal_agorot": 14950,
      "discounts": [
        { "rule_key": "quantity_threshold", "label": "Buy 5+ -5%", "basis_points": 500, "amount_agorot": 748 },
        { "rule_key": "loyalty", "label": "Gold member -5%", "basis_points": 500, "amount_agorot": 710 }
      ],
      "discount_agorot": 1458, "total_agorot": 13492,
      "savings_agorot": 0,
      "alternatives": [
        { "vendor": { "id": 2, "name": "MegaStore" }, "unit_price_agorot": 2990, "extra_cost_agorot": 0 },
        { "vendor": { "id": 5, "name": "CityMarket" }, "unit_price_agorot": 3290, "extra_cost_agorot": 1500 },
        { "vendor": { "id": 4, "name": "PrimeDeals" }, "unit_price_agorot": 3490, "extra_cost_agorot": 2500 }
      ]
    }
  ],
  "vendors": [
    { "vendor_id": 1, "vendor_name": "TechZone", "product_ids": [2],
      "subtotal_agorot": 14950, "discount_agorot": 1458, "total_agorot": 13492 }
  ],
  "totals": { "subtotal_agorot": 47240, "discount_agorot": 5334, "total_agorot": 41906, "savings_agorot": 2500 }
}
```

`vendors` previews the sub-order split, so the review screen shows the same grouping the order
will have.

### `POST /api/orders`

Signed in only (`401 UNAUTHENTICATED`). Headers: `Idempotency-Key: <16–64 chars>`. Body: the
quote body plus the total the customer confirmed:
```json
{ "lines": [ ... ], "expected_total_agorot": 41906 }
```

| Outcome | Status | Body |
|---|---|---|
| created | `201` | order (below) |
| replay: same key, same cart | `200` | the original order |
| price changed since the quote | `409 PRICE_CHANGED` | `details.quote` = the fresh quote. Nothing was written |
| same key, different cart | `409 IDEMPOTENCY_KEY_REUSED` | |
| product missing / no active offer | `422 PRODUCT_UNAVAILABLE` | `details.product_ids` |

Order body:
```json
{
  "id": "01JDZ8R3...", "status": "placed", "currency": "ILS", "customer_id": 1,
  "created_at": "2026-11-27T12:00:00Z",
  "subtotal_agorot": 47240, "discount_agorot": 5334, "total_agorot": 41906, "savings_agorot": 2500,
  "sub_orders": [
    {
      "id": "01JDZ8R4...", "vendor": { "id": 1, "name": "TechZone" }, "status": "pending",
      "subtotal_agorot": 14950, "discount_agorot": 1458, "total_agorot": 13492, "notified_at": null,
      "items": [ { "product_id": 2, "product_name": "USB-C Cable", "quantity": 5,
                   "unit_price_agorot": 2990, "subtotal_agorot": 14950,
                   "discounts": [ ... ], "discount_agorot": 1458, "total_agorot": 13492,
                   "savings_agorot": 0, "alternatives": [ ... ] } ]
    }
  ]
}
```

### `GET /api/orders/{id}`

Same body; the comparison is the snapshot taken at order time. `404 ORDER_NOT_FOUND` for an
unknown id **and for another customer's order** (decision 31). The frontend polls this while any sub-order
is `pending`, so the vendor notification becomes visible when the worker processes it.

---

## 6. The pricing engine

### 6.1 Contracts

```php
interface OfferSelectionStrategyInterface
{
    /** @param non-empty-list<Offer> $offers  @return Offer the winning offer */
    public function select(array $offers): Offer;
}

interface DiscountRuleInterface
{
    public const string TAG = 'discount.rules';

    public function key(): string;      // matches discount_rules.rule_key
    public function priority(): int;    // ascending application order

    /**
     * Turn this rule's rows into lookup maps once. The result is cached (§8).
     * @param list<DiscountRuleRow> $rows
     */
    public function compile(array $rows): array;

    public function apply(PricingLine $line, CustomerData $customer, array $compiled): ?AppliedDiscount;
}
```

`LowestPriceStrategy::select`: a single pass that keeps the minimum by `(price_agorot,
vendor_id)`. The tie-break on lower `vendor_id` makes the choice deterministic. O(V) per
product.

### 6.2 The three rules

| Rule | KEY | Priority | Row parameters | Compiled to | Matches when |
|---|---|---|---|---|---|
| `QuantityThresholdRule` | `quantity_threshold` | 10 | `min_quantity`, optional `category_id` | `[categoryId or '*' => list of tiers]` | line qty ≥ min_quantity (category-scoped tiers or global). The highest basis points among matches wins |
| `CategoryDiscountRule` | `category` | 20 | `category_id` | `[categoryId => tier]` | the product's category has a row |
| `LoyaltyCustomerDiscountRule` | `loyalty` | 30 | `loyalty_tier` | `[tier => tier]` | the customer's tier has a row |

- Each rule yields **at most one** discount per line. If several rows match, it takes the one with
  the most basis points.
- `AbstractPercentageRule` implements `apply()`: it calls the subclass's
  `match(PricingLine, CustomerData, array $compiled): ?DiscountRuleRow` and turns the match into
  `Money::percentOf($line->remainingAgorot, $row->basisPoints)`. Subclasses only answer "which row
  matches?". Each lookup is O(1) on the compiled map. The quantity rule scans a handful of tiers.
- `compile()` throws `MisconfiguredDiscountRule` when a row lacks its required parameter. Bad
  config fails loudly at load time, never silently at checkout.

### 6.3 Algorithm

```
PricingService::quote(Cart $cart, bool $authoritative): Quote
  customer  ← CustomerService::get(cart.customerId)                     cache
  compiled  ← DiscountConfigService::compiled()                         cache: [ruleKey => map]
  catalog   ← OfferService::forProducts(cart.productIds, fresh: $authoritative)
                                                                        cache, or 1 DB query
  missing products → throw ProductUnavailable(ids)

  foreach cart.lines as line                                            O(N)
      offer     ← catalog[line.productId].best                          O(1): the strategy
                                                                        picked it among at most 4
                                                                        candidates, once per entry
      subtotal  ← offer.price × line.quantity
      remaining ← subtotal
      foreach rules (sorted by priority once, in the constructor)       O(R)
          d ← rule.apply(PricingLine(line, product, offer, remaining), customer, compiled[rule.key])
          if d: remaining ← remaining − min(d.amount, remaining); applied[] ← d
      pricedLines[] ← PricedLine(..., discount = subtotal − remaining, total = remaining)

  groups ← one pass over pricedLines keyed by offer.vendorId            O(N)
  return Quote(customer, pricedLines, groups, totals)
```

Total cost: O(N·R) CPU and one bulk cache read. On a cache miss, one query loads all the missing products,
and the customer and the discount rules cost one query each.

### 6.4 Worked example (also the golden test)

Seed data (`DemoSeeder`, fixed ids). Products 4–7 also exist to round out the demo catalog; none
of them is in this cart, and product 7's only offer is inactive, so it isn't listed or sold.

| Product | Category | Offers (agorot) | Winner |
|---|---|---|---|
| 1 Wireless Mouse | Electronics | **MegaStore 8490** · TechZone 8990 · PrimeDeals 9290 · CityMarket 9990 | MegaStore |
| 2 USB-C Cable | Electronics | **TechZone 2990** · MegaStore 2990 · CityMarket 3290 · PrimeDeals 3490 | TechZone (tie → lower vendor id) |
| 3 Clean Code | Books | **BookNook 11900** · PrimeDeals 12900 · MegaStore 13900 · CityMarket 14500 | BookNook |

Rules: quantity ≥ 5 → 500 bp, quantity ≥ 10 → 1000 bp (all categories). Books → 1000 bp.
Gold → 500 bp, Silver → 300 bp. Customer: Dana Levi (gold).

Cart: product 1 × 1, product 2 × 5, product 3 × 2.

| Line | Subtotal | Quantity | Category | Loyalty | Discount | Total |
|---|---|---|---|---|---|---|
| Mouse ×1 @ 8490 | 8490 | — | — | 5% of 8490 = 425 | 425 | 8065 |
| Cable ×5 @ 2990 | 14950 | 5% = 748 → 14202 | — | 5% of 14202 = 710 | 1458 | 13492 |
| Clean Code ×2 @ 11900 | 23800 | — | 10% = 2380 → 21420 | 5% of 21420 = 1071 | 3451 | 20349 |

Rounding check: `percentOf(14950, 500) = intdiv(7_475_000 + 5_000, 10_000) = 748` (747.5 rounds
up). `percentOf(14202, 500) = 710` (710.1 rounds down).

Sub-orders: **TechZone** 14950 / 1458 / 13492 · **MegaStore** 8490 / 425 / 8065 · **BookNook**
23800 / 3451 / 20349.
Order: **47240 − 5334 = 41906**. The sub-order totals sum to the order total. Three
`NotifyVendorJob`s are dispatched.

---

## 7. Order placement

### 7.1 Flow

```
OrderService::place(Cart $cart, int $expectedTotal, string $key): PlacedOrder

 1. replay ← Cache::get("v1:idem:{key}")                          Redis, not DB
    if replay: fingerprint ≠ cart.fingerprint → IdempotencyKeyReused
               else return PlacedOrder(OrderReadService::get(replay.orderId), created: false)

 2. quote ← PricingService::quote($cart, authoritative: true)     1 DB query (offers)

 3. if quote.total ≠ expectedTotal:
        existing ← order by idempotency_key                       1 query, only on this path
        existing ? return replay  :  throw PriceChanged(quote)

 4. draft ← OrderBuilder::build (pure, in memory): ULIDs for order, sub-orders, items; discount rows
    and the price-comparison rows; savings snapshotted on orders and order_items
    assert the money invariants (rules/money.md) → TotalsMismatch on failure

 5. DB::transaction(attempts: 3):
        INSERT orders                (1 row)                       unique violation → step 7
        INSERT sub_orders            (1 statement, V rows)
        INSERT order_items           (1 statement, N rows)
        INSERT order_item_discounts  (1 statement, D rows; skipped when D = 0)
        INSERT order_item_alternatives (1 statement, A rows; skipped when A = 0)
        foreach sub-order: NotifyVendorJob::dispatch(SubOrderSnapshot)->afterCommit()

 6. after commit: OrderReadService::remember(view)
                  Cache::put("v1:idem:{key}", {orderId, fingerprint}, 1 day)
    return PlacedOrder(view, created: true)

 7. on a unique violation of idempotency_key (a concurrent duplicate won the race):
        load the existing order by key → same fingerprint ? replay : IdempotencyKeyReused
```

The transaction holds only the five inserts. All reads and computation happen before it, so
locks are held for milliseconds. Pricing outside the transaction is safe: the price that was
computed is exactly the price that gets stored and charged.

### 7.2 Query count (happy path, warm cache)

| Step | Queries |
|---|---|
| replay check | 0 (Redis) |
| offers (authoritative) | 1 |
| customer, discount config | 0 (cache) |
| inserts | 5 |
| **Total** | **6**, for a cart of 1 line or 50 (proven in `OrderQueryBudgetTest`) |

A discount row binds 8 parameters (an alternative row 7) and SQL Server allows 2,100 per
statement, so both inserts are chunked at 250 rows. A cart's discount rows fit one statement up to 250 (for example 83
lines that each get all three rules); a larger cart adds one insert per further 250 rows.

Cold cache adds at most 2 (customer, config). In the browser, add 1: Sanctum's session check loads the
customer by primary key (decision 44), so a warm order costs 7.

### 7.3 Fingerprint

`Cart::fingerprint()` is the sha256 of canonical JSON: the session's customer id plus the lines sorted by
`product_id`. It deliberately excludes `expected_total_agorot`: after a `PRICE_CHANGED`, the
client may retry the same cart with the same key and the new total.

### 7.4 Vendor notification

`NotifyVendorJob` (`#[Tries(3)]`, `#[Backoff([5, 30, 120])]`, `#[Timeout(30)]`) carries a
`SubOrderSnapshot` (order id, sub-order id, vendor id/name/email, item count, totals), so its
log line needs no query. `VendorNotificationService::notify()`:

1. `VendorNotifierInterface::notify($snapshot)`. `LogVendorNotifier` writes
   `Log::info('vendor.notified', [...])` to `storage/logs/laravel.log`.
2. `OrderService::markSubOrder($snapshot, SubOrderStatus::Notified)`, which runs
   `UPDATE sub_orders SET status = 'notified', notified_at = now() WHERE id = ? AND status = 'pending'`
   and then `OrderReadService::forget($orderId)`. One query. The status guard makes a retried
   job idempotent. `OrderService` is the only writer of `sub_orders`; `OrderReadService` owns the cached view.

The job's `failed()` hook calls `VendorNotificationService::markFailed()`, which calls
`OrderService::markSubOrder($snapshot, SubOrderStatus::Failed)`.

**Delivery guarantee, and its limit.** A rolled-back order never queues a job. A queued job can run more
than once: if the worker stops after writing the log line but before updating the status, the retry logs
it again. Real vendor emails would need a deduplication key, such as the sub-order id.

**Known limit:** the order is saved before its jobs are queued. If Redis fails between those two
steps, the order exists, its sub-orders stay `pending`, and the API returns a 500. This was reproduced on
2026-11-29 by making only the queue connection fail. A retry with the same key then returned the saved
order and queued nothing. The usual fix is a transactional outbox (decisions.md → "Considered, not built").

---

## 8. Caching

| Key | Value | TTL | Written by | Invalidated by |
|---|---|---|---|---|
| `v2:product:{id}` | `ProductOffers` (product, offer count, winner, up to 3 alternatives: a fixed size for any number of vendors) | 1 day | `OfferService::forProducts` (bulk put of misses) | **rebuilt** by `OfferService::updatePrice` |
| `v1:first-page:{category\|all}` | product ids of a landing page, never prices | 60 s | `CatalogService` (non-empty pages only) | expiry |
| `v1:categories` | `list<CategoryData>` | 1 h | `CatalogService` | expiry |
| `v1:customer:{id}` | `CustomerData` | 10 min | `CustomerService` | expiry (nothing edits a customer at runtime) |
| `v1:discounts` | compiled rule maps | 1 h | `DiscountConfigService` | expiry (nothing edits rules at runtime) |
| `v2:order:{id}` | `OrderView` (v2: savings + alternatives) | 1 day | `OrderReadService` (`remember` after commit, or a cold read) | `OrderReadService::forget`, called by `OrderService::markSubOrder` |
| `v1:idem:{key}` | `{orderId, fingerprint}` | 1 day | `OrderService` (after commit) | expiry |
| `login:{sha256(email\|ip)}` | failed sign-ins | 60 s | `AuthService` (`RateLimiter`) | cleared on a successful sign-in |
| sessions (Redis DB 2) | customer id, CSRF token | 2 h idle | the session store | regenerated on sign-in/up, invalidated on sign-out |

- **Precompute per item, never per list.** A product's cheapest vendor doesn't depend on the
  rest of the cart (no per-vendor shipping, no bundles), so the cheapest cart is the cheapest
  choice per item. One entry per product serves every cart. Per-cart keys would almost never hit.
- **Filled on first read, rebuilt on write.** A miss costs one query for all missing products. Nothing
  loads the whole catalog: startup and memory don't depend on its size (decision 39).
- **Cache per entity and compose per request.** A cart reads its `v2:product:*` keys in one bulk
  call and queries only the misses, in one `whereIn`. Viewing a catalog page fills its products'
  keys, so quoting what you just browsed needs no offer query.
- **Write-through invalidation is the correctness mechanism; the TTL is the safety net.**
- **The order path reads offers from SQL Server, never the cache** (`fresh: true`), so a charged
  price is always the stored price.

---

## 9. Frontend

```
frontend/src/
  main.tsx, App.tsx (QueryClientProvider, CartProvider, router), routes.tsx
  api/        client.ts · types.ts · endpoints.ts · queryClient.ts (the one retry policy)
  features/
    auth/      useMe, useAuthActions, RequireAuth, LoginPage, RegisterPage, AuthLayout, Field, UserMenu
    catalog/   CatalogPage, ProductCard, useCatalogFilters (URL), useProducts (pages), useCategories
    cart/      cartReducer.ts, CartContext.ts (useCart), CartProvider.tsx, CartPanel.tsx,
               useCartRequest.ts, useQuote.ts
    checkout/  ReviewPage, usePlaceOrder.ts
    orders/    MyOrdersPage, useMyOrders.ts, OrderDonePage, OrderPage, SubOrderCard, useOrder.ts
  components/  Money, Totals, DiscountList, PriceCompare, SavingsNote, Spinner, ErrorBanner, EmptyState,
               Icon, Avatar, CheckoutSteps
  lib/         format.ts, useDebouncedValue.ts
```

| Route | Screen | Data |
|---|---|---|
| `/` | catalog grid, filtered and paged by the server (each product can open its vendor comparison) + cart panel showing the live quote: chosen vendor, unit price, discounts and savings per line | `useCatalogFilters` (`?category=&search=`), `useProducts(filter)`, `useCategories`, `useQuote(debounced cart)` |
| `/review` | the quote grouped by vendor (the sub-order preview), each item's comparison, totals, savings, Submit (a guest gets "Sign in to place your order") | `useQuote`, `usePlaceOrder`, `useMe` |
| `/login`, `/register` | sign in (with one-click demo accounts) / create an account; both return to `?next=` | `useLogin`, `useRegister` |
| `/account/orders` 🔒 | lifetime totals (orders, spent, discounts, saved) and every order, newest first, "show older" paging | `useMyOrders` |
| `/orders/:id/done` 🔒 | the post-checkout confirmation: order number, back to the catalog, link to the details | none (id from the URL) |
| `/orders/:id` 🔒 | the order with sub-orders, their status and each item's comparison at order time; polls every 2 s while any is `pending` | `useOrder` |

🔒 = wrapped in `RequireAuth`: a guest is sent to `/login?next=<path>`.

- The cart holds `{ productId: quantity }` only. Prices always come from the quote, and the
  customer from the session, so the cart survives signing in.
- `api/client.ts` sends the session cookie (`credentials: 'include'`) and echoes the `XSRF-TOKEN`
  cookie as `X-XSRF-TOKEN` on every write.
- On `409 PRICE_CHANGED` the review page swaps in `details.quote`, shows "prices changed, please
  confirm", and Submit reuses the same idempotency key.
- On success: `setQueryData(['order', id], order)`, clear the cart, navigate to `/orders/:id/done`.
- Every page handles loading, error (with retry), empty and data states.

---

## 10. Runtime (Docker Compose)

```
compose.yaml
  sqlserver   mcr.microsoft.com/mssql/server:2022-latest   :1433   volume mssql-data   healthcheck sqlcmd
  db-init     docker/sqlserver, one-shot: init.sql
              (CREATE DATABASE marketplace, marketplace_test; READ_COMMITTED_SNAPSHOT ON)
  redis       redis:7-alpine                                        healthcheck redis-cli ping
  app         build docker/php (php:8.3-fpm-bookworm + msodbcsql18 + sqlsrv/pdo_sqlsrv 5.13 + redis + pcntl + opcache)
              code and packages baked in, app key generated at build; volume app-logs → storage/logs
              depends: setup completed
  setup       same image as app, one-shot: migrate, seed an empty database
              depends: db-init completed, redis healthy
  queue       same image as app: php artisan queue:work redis --sleep=1
  nginx       docker/nginx                                      :8080 → app:9000
  frontend    docker/frontend (node:24-alpine): npm run dev -- --host             :5173   proxy /api → nginx

compose.dev.yaml   live editing: mounts ./backend and ./frontend over the baked code (used by the Makefile)
```

Layout:

```
/                     compose.yaml · compose.dev.yaml · Makefile · .env.example (optional) · README.md
/backend              Laravel 13 app
/frontend             Vite + React app
/docker               php/Dockerfile · php/php.ini · nginx/ · frontend/Dockerfile · sqlserver/
/docs                 requirements.md · architecture.md · decisions.md · how-it-was-built.md · data-model.html
/.claude              context · rules · references · skills · agents · hooks · tools · runs
```

Run: `docker compose up -d --build --wait`. Develop: `make install` · `make up` · `make fresh` · `make test` · `make lint` · `make logs-vendor`

---

## 11. Test plan

Backend: `make test` (202 tests on SQL Server `marketplace_test`). Frontend: `make test-frontend` (50).

| File | Proves |
|---|---|
| `Unit/Helpers/MoneyTest` | half-up rounding at .5, 0 amounts, rejects negative input |
| `Unit/Pricing/LowestPriceStrategyTest` | cheapest wins; tie → lower vendor id in any order; single offer |
| `Unit/Discounts/*RuleTest` | each rule: applies / doesn't / boundary; highest tier wins; category-scoped tier; each loyalty tier |
| `Unit/Discounts/CompileTest` | a missing required parameter throws `MisconfiguredDiscountRule` |
| `Feature/Pricing/PricingServiceTest` | the §6.4 golden cart to the agora; vendor grouping; totals reconcile; unavailable products; warm quote = 0 queries. Feature, not Unit: the services are final and read SQL Server |
| `Feature/Pricing/OfferServiceTest` | warm in one query; the winner chosen at build time; misses cost one query; a price change rebuilds the keys in place |
| `Feature/Extensibility/CustomRuleTest` | a rule tagged only in the container is applied in priority order; clamp at 0 |
| `Feature/Cache/CacheRoundTripTest` | every cached value survives serialization (`serializable_classes`) |
| `Feature/Database/SchemaTest` | the seed; the cascade chain; NO ACTION blocks catalog deletes; every CHECK constraint |
| `Feature/Api/CatalogTest`, `QuoteTest` | JSON shapes incl. `other_offers`; the golden quote over HTTP with its comparison and ₪25 saving; a guest priced at the standard tier; validation incl. unknown, nested and client-sent customer fields |
| `Feature/Api/PlaceOrderTest` | 3 sub-orders for 3 vendors; the money invariants read back from SQL Server; price snapshot; warm = cold read |
| `Feature/Api/IdempotencyTest` | replay → 200 same id; different cart → 409; line order doesn't matter; a duplicate that misses Redis is resolved by the unique index |
| `Feature/Api/PriceChangedTest` | stale total → 409 with the fresh quote, nothing written; confirm with the same key → 201; the order reads SQL Server, not a stale cache |
| `Feature/Api/QueueTest` | one job per sub-order with its snapshot; a failed insert rolls back and pushes nothing; jobs wait for the outermost commit (on the real sync driver, since `Queue::fake` ignores `afterCommit`) |
| `Feature/Jobs/NotifyVendorJobTest` | the log line and its context; notified in one query; a retry is a no-op; exhausted retries → failed |
| `Feature/Api/AuthTest` | register (hashed, signed in, standard tier); duplicate email any case; field errors; demo login; one message for wrong credentials; lockout after 5; sign-out; `me` as guest; no session → 400; API key still first; customer routes → 401 |
| `Feature/Api/OrderHistoryTest` | another customer's order → 404; the comparison survives a price change; newest first, cursor paging, lifetime totals; status rollup; 4 queries for 1 order or 10, 3 on later pages |
| `Feature/Api/MiddlewareTest` | 401 / 406 / 415 / 400; request ids, also on a 404; 429 in the envelope; no details leak with debug off |
| `Feature/Api/ReadQueryBudgetTest`, `OrderQueryBudgetTest` | every budget in `rules/performance.md`, with 1 line and 50 |
| `Feature/Api/SessionQueryBudgetTest` | signed-in budgets with a real session: one query more than the route's own |
| `Feature/Console/CommandsTest` | `offers:set-price` and its refusal |
| `Unit/Helpers/OrderBuilderTest`, `PriceComparisonTest` | linked rows per vendor, totals that don't reconcile are refused; the comparison's order, limit and scaling |
| `Architecture/*` | layer edges, the service graph, strict types, routes + middleware order, container wiring |
| frontend `cartReducer.test.ts` | quantities stay whole and in 1–999; sorted request lines |
| frontend `CatalogPage.test.tsx` | catalog and cart render the quote; a click burst sends one request; filters live in the URL (opening a link, back/forward, invalid values, typing); loading and error states |
| frontend `apiCalls.test.tsx` | no repeated API calls: cart → review reuses the quote, a finished order isn't refetched; the retry policy |
| frontend `ReviewPage.test.tsx` | vendor preview; PRICE_CHANGED → new total → confirm with the same idempotency key; submit error keeps the cart |
| frontend `OrderPage.test.tsx` | polls pending → notified; a 404 shows an error |
| frontend `OrderDonePage.test.tsx` | the confirmation shows the order number and leads back to the catalog |
| frontend `auth.test.tsx` | guest header; signed-in menu; private page → sign in → back; credential and field errors; a guest reviews but must sign in to order; sign-out from a private page lands on the catalog; `safeNext` rejects off-site redirects |
| frontend `MyOrdersPage.test.tsx` | lifetime totals and rows with their savings; the empty state; the order's comparison |
