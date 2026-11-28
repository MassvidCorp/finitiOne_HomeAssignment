---
name: new-endpoint
description: Add or change an HTTP endpoint through every layer — route, middleware, FormRequest, controller, service method, resource, domain exception, frontend types — with its query budget and tests. Use for any new route or any change to a request/response shape.
---

# New endpoint

Every endpoint follows the same path, and each layer does exactly one job:

```
route → middleware → FormRequest → Controller (one service call) → Service → Resource
```

Read first: `rules/architecture.md`, `rules/api-contract.md`, `rules/laravel.md`,
`rules/performance.md` §1, `.claude/context/dependency-map.md` §2 and §5.

## 1. Design it on paper

Fill this in before you write any code. If any cell is unclear, ask.

| | |
|---|---|
| Method + path | `GET /api/orders/{id}` |
| Request body / query | fields, types, limits. The client never sends a price |
| Success status + body | the JSON, with `_agorot` integers |
| Errors | each one as `CODE` + status + who throws it |
| Service method | the existing owner from the map §2, or a new method on it |
| Tables / cache keys touched | must match the owners in the map §6–7 |
| Query budget | warm / cold, and what it must not grow with |

**Pick the owning service from the map.** The service that owns the table owns the method. A
new service is justified only by a new domain noun with its own table, and the user approves it.
A new service-to-service edge must keep the graph in map §1 acyclic.

## 2. Backend, layer by layer

1. **Route**: `backend/routes/api.php`, one line, `[Controller::class, 'method']`. No closures,
   and no route-model binding: the id goes to the service as a scalar.
2. **Middleware**: the api group already applies request id, JSON, API key and throttle. Add
   route middleware only for a route-specific header (see `RequireIdempotencyKey`).
3. **FormRequest**: `backend/app/Http/Requests/`. `#[FailOnUnknownFields]`, shape rules only (no
   `exists:`/`unique:`), plus a typed accessor that builds the DTO (`toCart(): Cart`). Reuse
   `CartRequest` for anything carrying cart lines.
4. **Controller**: constructor-inject the one service. The action is: validated input → one
   service call → `new XResource(...)`. No `if`, no try/catch, no models, no `DB`.
5. **Service method**: typed DTOs or scalars in and out. Failure is a typed exception from
   `app/Exceptions/Domain/`. Load everything the resource needs here (explicit `with([...])`,
   selected columns), because a lazy load throws.
6. **Exception**: a new error code gets a class extending `DomainException` (`code()`, `status()`,
   `details()`) and a row in `rules/api-contract.md`'s code table. Rendering is already generic
   in `bootstrap/app.php`.
7. **Resource**: shapes already-loaded data. No queries, money stays integer `_agorot`.

## 3. Frontend contract

- `frontend/src/api/types.ts`: mirror the request and response exactly.
- `frontend/src/api/endpoints.ts`: one typed function; pass `signal` through.
- A hook in the owning feature folder (`useQuery` / `useMutation`, the key holding every input).
- Change both sides in the same commit (`rules/api-contract.md`).

## 4. Tests

`backend/tests/Feature/Api/<Name>Test.php`:

- the happy path, asserting the JSON with `assertJsonPath` / `AssertableJson` (no `etc()` on
  the top level, so new keys are deliberate);
- each error code in the design table, asserting the full envelope (`error.code`, `request_id`);
- an unknown field → `422 VALIDATION_FAILED`;
- **the query budget**: add the endpoint to `QueryBudgetTest` (skill `verify-query-budget`).

## 5. Docs in the same commit

- `rules/api-contract.md` → the endpoints table (and the error codes if new).
- `docs/architecture.md` §5 → the request/response example.
- `rules/performance.md` §1 → the budget row.
- `.claude/context/dependency-map.md` §5 (and §2, §6–7 if they changed): skill `sync-dependency-map`.

Then `make test` and `make lint`, and report the real output.
