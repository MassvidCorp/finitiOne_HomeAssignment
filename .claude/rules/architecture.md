# Architecture — the layer contract

The backend is layered MVC with a service layer. Each layer has one job and calls only the
layer below it. This file is the contract; every backend change must fit it.

```
HTTP request
  → Middleware        app/Http/Middleware/      gatekeeping: key, headers, JSON, request id
  → Route             routes/api.php            URL → controller method. Nothing else
  → FormRequest       app/Http/Requests/        shape validation only
  → Controller        app/Http/Controllers/Api/ one service call, return a Resource
  → Service           app/Services/             business logic + the ONLY DB access
      → Helper        app/Helpers/              pure functions, no state, no DB
      → Rule          app/Discounts/            DiscountRuleInterface implementations, pure
      → Strategy      app/Pricing/              OfferSelectionStrategyInterface, pure
  → Model             app/Models/               table mapping: casts, relations, attributes
Job                   app/Jobs/                 an entry point like a controller: calls a service
Command               app/Console/Commands/     an entry point like a controller: calls a service
Resource              app/Http/Resources/       shapes already-loaded data into JSON
DTO                   app/Data/                 readonly value objects passed between layers
Contract              app/Contracts/            interfaces
Exception             app/Exceptions/Domain/    typed domain errors, rendered once in bootstrap/app.php
```

## Who may call whom

| Layer | May call | Must never |
|---|---|---|
| Middleware | config, request, cache (rate limit only) | query the DB, call a service |
| Controller | exactly **one** service method per action, Resources | touch a Model or `DB`, contain `if` business logic, use route-model binding |
| FormRequest | — | hit the DB. No `exists:` / `unique:` rules. Existence is a service concern |
| Service | Models, `DB`, cache, helpers, rules, strategies, other services, `dispatch()` | read `request()`, return HTTP responses |
| Helper | other helpers | touch the DB, cache, config, or hold state. Static pure functions only |
| Rule / Strategy | DTOs, helpers | query the DB or cache. Everything they need arrives as arguments (line, customer, compiled config) |
| Job / Command | one service method | contain logic. `handle()` is one line |
| Resource | the model/DTO it wraps, `whenLoaded()` | compute anything, call a helper, read `config()`, or trigger a query. Lazy loading throws in dev/test |
| Model | Eloquent relations, casts | hold query logic, scopes with business meaning, static finders |

## Controllers — the whole pattern

```php
final class CheckoutController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    public function store(PlaceOrderRequest $request): JsonResponse
    {
        $placed = $this->orders->place(
            $request->toCart(),
            $request->expectedTotalAgorot(),
            $request->idempotencyKey(),
        );

        return (new OrderResource($placed->order))
            ->response()
            ->setStatusCode($placed->created ? 201 : 200);
    }
}
```

A controller method is: receive validated input → one service call → wrap the result. If you
are writing a second service call or an `if`, the logic belongs in the service. Choosing the
HTTP status from a flag on the service's result is presentation, so it stays in the controller.

## Services

- One service per job, named for it. Reads and writes split when both grow: `OrderService` writes
  orders, `OrderReadService` reads them. Today: `CatalogService`, `OrderReadService`, `OfferService`, `CustomerService`, `DiscountConfigService`,
  `PricingService`, `OrderService`, `VendorNotificationService`.
- Constructor injection only. Services are `final` and stateless — safe as singletons.
- Public methods take DTOs or scalars and return DTOs or fully-loaded models.
- Failure is a typed exception from `app/Exceptions/Domain/` (`ProductUnavailable`,
  `CustomerNotFound`, `PriceChanged`). Never return `null` or `false` for an error.
- Every table and every cache key has exactly one owning service. The service that writes a
  table rebuilds the keys derived from it, through their owner when that is another service
  (`OrderService` → `OrderReadService::remember` / `forget`; `rules/performance.md`).
  The owners are listed in `.claude/context/dependency-map.md`.
- The service graph is acyclic. A service may call only the services listed under it in the map.

## Interfaces — when to create one

Create an interface when there are **two or more implementations, or a named swap point**:

| Contract | Implementations | Resolved by |
|---|---|---|
| `DiscountRuleInterface` | `QuantityThresholdRule`, `CategoryDiscountRule`, `LoyaltyCustomerDiscountRule` | container tag `discount.rules` |
| `OfferSelectionStrategyInterface` | `LowestPriceStrategy` | bound in `PricingServiceProvider` |
| `VendorNotifierInterface` | `LogVendorNotifier` | bound in `AppServiceProvider` |

Shared behaviour across implementations goes in an `abstract` base class
(`AbstractPercentageRule`). Single-implementation services stay concrete classes.

## Adding a discount rule (the extensibility test)

1. Create `app/Discounts/YourRule.php` implementing `DiscountRuleInterface`.
2. Add it to the tag list in `PricingServiceProvider`.
3. Add its config rows to the seeder and a unit test.

If step 4 would be "edit `PricingService` or `OrderService`", the design is broken — stop and
raise it.

## DTOs

`final readonly class` in `app/Data/`. Constructed with named arguments. Never contain
Eloquent models. These are what flow through pricing: `CartLine`, `Offer`, `PricedLine`,
`ProductOffers`, `PricingLine`, `AppliedDiscount`, `VendorGroup`, `Quote`, `OrderView`,
`SubOrderSnapshot` (full list: `docs/architecture.md` §4).
