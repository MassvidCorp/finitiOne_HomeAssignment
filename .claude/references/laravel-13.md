# Laravel 13 — reference facts

Researched 2026-11-27 from the official docs (`laravel/docs` branch `13.x`). Legend:
**✔ verified** (read in the docs), **⚠ verify-on-scaffold** (grep `vendor/laravel/framework`
after install, then flip the mark).

## Versions

- ✔ Laravel 13 released 2026-03-17. **Requires PHP ≥ 8.3.** Supports PHP 8.3–8.5. Bug fixes until
  Q3 2027, security fixes until 2028-03-17.
- ✔ Supports SQL Server 2017+. Needs the `sqlsrv` + `pdo_sqlsrv` extensions and the Microsoft ODBC driver.
- ✔ New in 13: JSON:API resources, first-class PHP attributes (controllers, jobs, models, form
  requests), `Cache::touch()`, `Queue::route()`, the AI SDK, vector search (pgvector only).

## Cache

- ✔ `Cache::remember($key, $ttl, fn)`, `rememberForever`, `forget`, `add` (atomic).
- ✔ `Cache::flexible($key, [$fresh, $staleUntil], fn)`: stale-while-revalidate. Serves stale data
  in the window and refreshes after the response.
- ✔ `Cache::memo()->get($key)`: per-request/per-job memoization in front of the store.
- ✔ `Cache::touch($key, $ttl)` extends a TTL without rewriting the value.
- ✔ Tags are **not** supported on `file`, `database`, `dynamodb`. Use Redis.
- ✔ Locks: `Cache::lock('k', 10)->block(5, fn)`. `Cache::funnel()` limits concurrency.
- ✔ Bulk read/write: `Cache::many(array $keys)` and `Cache::putMany(array $values, $ttl)` are on
  `Illuminate\Cache\Repository` (vendor, 13.44.1). One round trip each on Redis.

## Queues

- ✔ `->afterCommit()` per dispatch, or `'after_commit' => true` on the connection. A rolled-back
  transaction discards the job.
- ✔ Attributes: `#[Tries(3)]`, `#[Backoff([5, 30, 120])]`, `#[Timeout(30)]`, `#[FailOnTimeout]`,
  `#[MaxExceptions(n)]`, `#[UniqueFor(s)]`. Timeout must stay below `retry_after`.
- ✔ Models passed to jobs are serialized as ids and **re-fetched** on the worker. Relations are
  re-loaded too unless `withoutRelations()` / `#[WithoutRelations]`.
- ✔ `ShouldBeUnique` + `uniqueId()`. `WithoutOverlapping` job middleware for per-key concurrency.
- ✔ Testing: `Queue::fake()`, `Queue::assertPushed(Job::class, $times|closure)`,
  `assertNotPushed`, `assertNothingPushed`, `Bus::fake()`.
- ✔ `Illuminate\Contracts\Queue\ShouldQueueAfterCommit` exists (vendor, 13.44.1). Not needed here:
  the redis connection sets `after_commit => true` (`config/queue.php`).

## Eloquent

- ✔ `Model::preventLazyLoading(bool)` throws `LazyLoadingViolationException`.
  `Model::preventSilentlyDiscardingAttributes(bool)`.
- ✔ `Model::shouldBeStrict(bool)` = `preventLazyLoading` + `preventSilentlyDiscardingAttributes` +
  `preventAccessingMissingAttributes` (vendor, 13.44.1). Used in `AppServiceProvider`.
- ✔ Eager-load columns: `with('vendor:id,name')`. Always include the PK and FK.
- ✔ `HasUlids` (26-char sortable). `HasUuids` defaults to UUIDv7.
- ✔ `Model::insert([...])` bulk (no events, no timestamps auto-filled: set them yourself).
- ✔ `chunkById`, `lazyById` for large sets. `cursor()` can't eager-load.
- ✔ Model attributes in 13: `#[Table(...)]`, `#[Fillable([...])]`, `#[WithoutTimestamps]`.

## Container

- ✔ `$this->app->tag([A::class, B::class], 'tag')`. `$app->tagged('tag')`.
- ✔ Contextual: `$this->app->when(X::class)->needs('$rules')->giveTagged('tag')`. Also the
  `#[Tag('tag')]` parameter attribute.
- ✔ `$this->app->when([A::class, B::class])` takes an array of consumers (`Util::arrayWrap`, vendor
  13.44.1).
- ✔ `#[Singleton]`, `#[Scoped]`, `#[Bind(Impl::class)]` class attributes. `#[BindWhen]` needs PHP 8.5, so avoid it.

## Validation

- ✔ `#[FailOnUnknownFields]` on a FormRequest rejects unknown keys. A global
  `FormRequest::failOnUnknownFields()` also exists.
- ✔ `#[StopOnFirstFailure]`. `$request->validated()`, `$request->safe()->only([...])`.
- ✔ Every `exists`/`unique` rule is a query. Banned here (`rules/architecture.md`).
- ✔ Default validation JSON: `{"message", "errors": {field: [..]}}` with 422. We re-render it to
  our envelope in `withExceptions` (`ValidationException`).

## Errors / middleware / DB

- ✔ `bootstrap/app.php` → `withExceptions(fn (Exceptions $e) => $e->render(fn (MyEx $x, Request $r) => ...))`.
  `shouldRenderJsonWhen(...)`.
- ✔ `withMiddleware(fn (Middleware $m) => $m->api(prepend: [...]))`. The default api group is only
  `SubstituteBindings`, with no throttle, so add `throttle:api` yourself.
- ✔ `DB::transaction(fn, attempts: 3)` (deadlock retries). `DB::whenQueryingForLongerThan($ms, fn)`.
  `DB::listen(fn (QueryExecuted $q) => $q->toRawSql())`.

## Testing

- ✔ `postJson`, `getJson`, `withHeaders`. `assertJsonPath`, `assertExactJson`,
  `assertJsonStructure`, fluent `AssertableJson` (fails on extra keys without `etc()`).
- ✔ `Exceptions::fake()` + `assertReported`. `$this->freezeTime()`.
- ✔ `RefreshDatabase` on sqlsrv works (first run 2026-11-28, `marketplace_test`).
- ✔ **Trap:** compose injects `DB_*` as real env vars, which PHP puts in `$_SERVER`, and Laravel reads
  `$_SERVER` first. PHPUnit `<env force>` alone does not override them, so `phpunit.xml` forces
  `DB_DATABASE` with `<server force>` too, and `tests/TestCase.php` refuses any database except
  `marketplace_test`.

## Cache serialization (✔ 2026-11-28)

- `config/cache.php` → `serializable_classes` ships as `false`: the cache unserializes **no**
  classes, to block gadget chains if the APP_KEY leaks. Objects then read back as
  `__PHP_Incomplete_Class`: the request that writes a value works, and the next one that reads it fails. List each cached class
  instead; this app lists its DTOs, enums and `DateTimeImmutable`.
- The array store doesn't serialize by default, so tests on it can't see the problem. This app sets
  `stores.array.serialize => true`.

## Testing traps (✔ 2026-11-28)

- `Queue::fake()` records a job when it is dispatched and ignores `afterCommit()`.
- With `RefreshDatabase`, after-commit callbacks run when the test's own transaction level is
  reached again; an enclosing `DB::transaction` that throws discards them (proven on `sync`).

## Unique violations on SQL Server

- ✔ `SqlServerConnection::isUniqueConstraintError` matches the message `Cannot insert duplicate key
  (row) in object`, which covers errors 2601 (unique index) and 2627 (unique constraint). Laravel then
  throws `Illuminate\Database\UniqueConstraintViolationException` (extends `QueryException`). Catch
  that class. Never compare error codes by hand.

Sources: <https://laravel.com/docs/13.x/releases>, `/cache`, `/queues`, `/eloquent`,
`/eloquent-relationships`, `/container`, `/database`, `/validation`, `/errors`, `/middleware`,
`/eloquent-resources`, `/http-tests`, `/mocking`, `/concurrency`.
