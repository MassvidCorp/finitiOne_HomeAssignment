# API contract — headers, envelope, errors

The contract between `backend/` and `frontend/`. Change it on both sides in the same commit.
`frontend/src/api/types.ts` mirrors it exactly.

## Middleware chain (in order)

| # | Middleware | Checks | Failure |
|---|---|---|---|
| 0 | `AssignRequestId` (**global**: runs even for a 404 with no route) | reads a valid `X-Request-Id` (8–64 of `[A-Za-z0-9._-]`) or creates a ULID; adds it to the log context and the response | — |
| 1 | `EnsureJsonRequest` (api group) | `Accept: application/json`; on POST/PUT/PATCH also `Content-Type: application/json` and a valid JSON body | 406 / 415 / 400 |
| 2 | `EnsureApiKey` | `X-Api-Key` matches `config('marketplace.api_keys')`, compared with `hash_equals` | 401 |
| 3 | `EnsureFrontendRequestsAreStateful` (Sanctum) | a request whose `Origin`/`Referer` is in `SANCTUM_STATEFUL_DOMAINS` (the SPA) gets the session cookie, and its writes must carry `X-XSRF-TOKEN` | 419 `CSRF_TOKEN_MISMATCH` |
| 4 | `throttle:api` | `marketplace.rate_limit_per_minute` per IP, counted in Redis | 429 |
| route | `RequireCustomer` (`POST /orders`, `GET /orders/{id}`, `GET /me/orders`) | the request is signed in (uses the customer Sanctum already loaded: no extra query) | 401 `UNAUTHENTICATED` |
| route | `EnsureSession` (`/auth/register`, `/auth/login`, `/auth/logout`) | the request has a session, i.e. came from the SPA's origin | 400 `SESSION_REQUIRED` |
| route | `RequireIdempotencyKey` (POST `/orders` only) | `Idempotency-Key` header, 16–64 chars `[A-Za-z0-9_-]` | 400 `IDEMPOTENCY_KEY_REQUIRED` |

The API key identifies the **client app**. It ships inside the SPA bundle, so it is not a user
secret. The README says this plainly. The **customer** is identified by the session (decision 27):
Sanctum's SPA mode, an httpOnly session cookie in Redis plus a CSRF token. No API tokens.

### Signing in from the SPA

1. `GET /sanctum/csrf-cookie` (outside `/api`, so no API key) sets the readable `XSRF-TOKEN` cookie.
2. Every write sends it back as `X-XSRF-TOKEN`. `api/client.ts` does both, and on a 419 fetches a
   fresh token and retries once.
3. `POST /api/auth/login` regenerates the session id. The browser keeps the httpOnly session
   cookie; scripts never see it. Login is throttled per email + IP (`marketplace.login`).

## Endpoints

| Method | Path | Controller@method | Service call |
|---|---|---|---|
| GET | `/api/products?category=&search=&cursor=` | `ProductController@index` | `CatalogService::page(...)` |
| GET | `/api/categories` | `CategoryController@index` | `CatalogService::categories()` |
| POST | `/api/cart/quote` | `CartQuoteController@store` | `PricingService::quote(Cart)` (guest → standard tier) |
| POST | `/api/auth/register` | `AuthController@register` | `AuthService::register(...)` → 201 |
| POST | `/api/auth/login` | `AuthController@login` | `AuthService::login(...)` |
| POST | `/api/auth/logout` | `AuthController@logout` | `AuthService::logout(...)` → 204 |
| GET | `/api/auth/me` | `AuthController@me` | `AuthService::current()` |
| POST | `/api/orders` | `CheckoutController@store` | `OrderService::place(Cart, expectedTotal, key)` |
| GET | `/api/orders/{order}` | `OrderController@show` | `OrderReadService::find(string $id, int $customerId)` |
| GET | `/api/me/orders?cursor=` | `OrderController@index` | `OrderReadService::history(int $customerId, ?string $cursor)` |

Request body for quote and order (the client never sends a price, and never a customer: that is
the session's):

```json
{ "lines": [ { "product_id": 12, "quantity": 2 } ] }
```

Every `/auth/*` response is `{ "customer": { "id", "name", "loyalty_tier" } | null }`.
`GET /me/orders` returns `{ "orders": [...], "next_cursor": "<last id>" | null, "summary": {...} | null }`
(`summary` on the first page only), and `GET /products` returns `{ "products": [...], "next_cursor": <last id> | null }`. Paged lists carry their paging beside the list instead of a `meta` key.

Quote lines, order items and products carry the **price comparison**: `alternatives` (products:
`other_offers`), up to three other vendors cheapest first, each
`{ "vendor": {id, name}, "unit_price_agorot", "extra_cost_agorot" }`, plus `savings_agorot`
(rules/money.md → Savings).

`POST /orders` adds `"expected_total_agorot"`: the total the customer confirmed on the review
screen. Full request/response examples: `docs/architecture.md` §5.

## Response envelope

Success: the resource itself (no `data` wrapper), plus `meta` when needed.

Error, always this shape:

```json
{ "error": { "code": "PRODUCT_UNAVAILABLE", "message": "Human readable.", "details": { "product_ids": [12] } },
  "request_id": "01JF..." }
```

| Code | HTTP | Raised by |
|---|---|---|
| `VALIDATION_FAILED` | 422 | FormRequest. `details` holds the field errors |
| `PRODUCT_UNAVAILABLE` | 422 | `PricingService`: product missing or has no active offer. `details.product_ids` |
| `PRICE_CHANGED` | 409 | `OrderService`: total ≠ `expected_total_agorot`. `details.quote` is the fresh quote; nothing written |
| `CUSTOMER_NOT_FOUND` | 422 | `CustomerService` (a session for a customer that no longer exists) |
| `ORDER_NOT_FOUND` | 404 | `OrderReadService::find`, including another customer's order (ids reveal nothing) |
| `UNAUTHENTICATED` | 401 | `RequireCustomer` |
| `SESSION_REQUIRED` | 400 | `EnsureSession` |
| `CSRF_TOKEN_MISMATCH` | 419 | Sanctum's CSRF check on a stateful write |
| `EMAIL_TAKEN` | 422 | `CustomerService::register` |
| `INVALID_CREDENTIALS` | 422 | `AuthService::login`: one message for an unknown email and a wrong password |
| `TOO_MANY_LOGIN_ATTEMPTS` | 429 | `AuthService::login`. `details.retry_after_seconds` |
| `IDEMPOTENCY_KEY_REUSED` | 409 | same key with a different cart body |
| `UNAUTHENTICATED_CLIENT` | 401 | `EnsureApiKey` |
| `UNSUPPORTED_MEDIA_TYPE` / `NOT_ACCEPTABLE` / `MALFORMED_JSON` | 415 / 406 / 400 | `EnsureJsonRequest` |
| `IDEMPOTENCY_KEY_REQUIRED` | 400 | `RequireIdempotencyKey` |
| `NOT_FOUND` / `METHOD_NOT_ALLOWED` / `TOO_MANY_REQUESTS` | 404 / 405 / 429 | the router and the throttle. An order id that isn't a ULID is a 404 from the router |
| `INTERNAL_ERROR` | 500 | anything unhandled. Never leaks a trace: with `APP_DEBUG=true`, `details` holds only the exception class and message |

`VALIDATION_FAILED` puts the field errors in `details.fields` (`{"lines.0.quantity": ["..."]}`).
All rendering is one class: `app/Exceptions/ApiExceptionRenderer.php`, registered in `bootstrap/app.php`.

## Idempotency semantics

- Same key, same cart → `200` with the originally created order (not a new `201`).
- Same key, different cart → `409 IDEMPOTENCY_KEY_REUSED`. Carts are compared by
  `orders.request_fingerprint` (sha256 of the session's customer + sorted lines; excludes the expected total,
  so a retry after `PRICE_CHANGED` may reuse the key).
- The frontend generates the key once per checkout attempt (`crypto.randomUUID()`) and reuses it
  on retry.
