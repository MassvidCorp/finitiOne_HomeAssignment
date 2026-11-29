# Laravel 13 conventions

Facts and signatures, with verification status: `references/laravel-13.md`.

## Bootstrapping — `AppServiceProvider::boot()`

```php
Model::shouldBeStrict(! $this->app->isProduction()); // lazy loading, discarded and missing attributes all throw
JsonResource::withoutWrapping(); // our envelope is defined in rules/api-contract.md
```

## Container — binding the discount rules

```php
// app/Providers/PricingServiceProvider.php
public function register(): void
{
    $this->app->tag([
        QuantityThresholdRule::class,
        CategoryDiscountRule::class,
        LoyaltyCustomerDiscountRule::class,
    ], DiscountRuleInterface::TAG);

    $this->app->when([PricingService::class, DiscountConfigService::class])
        ->needs('$rules')
        ->giveTagged(DiscountRuleInterface::TAG);

    $this->app->bind(OfferSelectionStrategyInterface::class, LowestPriceStrategy::class);
}
```

`PricingService` receives `iterable $rules` and sorts them by `priority()` once, in the
constructor. `DiscountConfigService` receives the same tag to call each rule's `compile()`. The service is registered as a singleton, so the sort happens once per worker.
It never names a concrete rule class.

## Models

- Keep models thin: `#[Fillable]` / `$fillable`, `casts()`, relations, and nothing else.
- Order-tree models (`Order`, `SubOrder`, `OrderItem`, `OrderItemDiscount`) use `HasUlids`.
  Catalog models use bigint identity keys.
- Always type relation return types: `public function vendor(): BelongsTo`.
- No query scopes with business meaning. Queries are written in services.

## Validation (FormRequests)

- Shape only: types, required, `integer|min:1`, `array|max:100` on cart lines, `distinct` on
  product ids.
- Add `#[FailOnUnknownFields]` to every FormRequest (13.x). Unknown keys are rejected, never
  ignored.
- Expose typed accessors that build DTOs: `public function toCart(): Cart`.
- No `exists:` / `unique:` rules. The service throws a typed domain exception instead.

## Resources

- Resources shape data that is already loaded. Use `whenLoaded()` for optional relations.
- Money fields keep the `_agorot` suffix and stay integers.

## Queues

```php
#[Tries(3)]
#[Backoff([5, 30, 120])]
#[Timeout(30)]
final class NotifyVendorJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly SubOrderSnapshot $subOrder) {}

    public function handle(VendorNotificationService $notifications): void
    {
        $notifications->notify($this->subOrder);
    }
}
```

- Pass a snapshot DTO or ids, never a model with relations. Models are re-fetched on the worker,
  which costs queries we budgeted away.
- Dispatch inside the order transaction with `->afterCommit()`. A rolled-back order never
  notifies a vendor.
- The log line goes to the default channel (`storage/logs/laravel.log`) with structured context:
  `Log::info('vendor.notified', ['order_id' => ..., 'sub_order_id' => ..., 'vendor_id' => ...,
  'total_agorot' => ...])`.

## Exceptions → JSON

All rendering lives in `bootstrap/app.php` → `withExceptions()`:
`$exceptions->render(fn (DomainException $e, Request $r) => ...)` maps each domain exception to
its HTTP status and the error envelope (`rules/api-contract.md`). Controllers never use
try/catch.

## Middleware registration

`bootstrap/app.php` → `withMiddleware()`: `$middleware->prepend(AssignRequestId::class)` (global), then
`api(prepend: [EnsureJsonRequest::class, EnsureApiKey::class])`, `throttleApi('api', redis: true)` (the
default api group has no throttle) and `statefulApi()`. Route middleware (`RequireIdempotencyKey`,
`RequireCustomer`, `EnsureSession`) is attached in `routes/api.php`.

## Auth (decision 27)

- One guard, `web` (session), whose provider is `App\Models\Customer` (`config/auth.php`).
  Sanctum adds only its SPA mode: `$middleware->statefulApi()` in `bootstrap/app.php` and the
  `/sanctum/csrf-cookie` route. There is no `personal_access_tokens` table.
- Sessions live in Redis DB 2 (`SESSION_DRIVER=redis`, `SESSION_CONNECTION=session`), apart from
  the cache (DB 1) and the queue (DB 0).
- Read the customer **id** with `Auth::guard('web')->id()`. Laravel's `id()` loads the customer row
  first, but Sanctum's `AuthenticateSession` has already loaded it, once per signed-in request. Keep that
  middleware: it ends old sessions after a password change (decision 44).
- Sign-in and sign-up call `$session->regenerate()`; sign-out calls `invalidate()` and
  `regenerateToken()`. `AuthService` receives the session as a parameter.
- Tests: `actingAs($customer, 'web')` in `ApiTestCase::signIn()`, except query budgets, which need a real
  sign-in (`SessionQueryBudgetTest`). Laravel skips the CSRF check while
  running unit tests, so CSRF is proven against the live stack (README → "Check it yourself").

## Transactions

`DB::transaction(fn () => ..., attempts: 3)` around the whole order write. The attempts value
retries deadlocks only.
