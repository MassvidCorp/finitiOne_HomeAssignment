# Testing

Four behaviours must always be covered: vendor grouping, lowest-price selection, discount
application, job dispatching. They are the floor, not the ceiling.

## Pyramid

| Kind | Location | DB? | What |
|---|---|---|---|
| Unit | `tests/Unit/Discounts/*`, `tests/Unit/Helpers/MoneyTest.php`, `tests/Unit/Pricing/*` | no | each rule, rounding, strategy tie-breaks. Pure, so they're fast |
| Feature (pricing) | `tests/Feature/Pricing/*` | yes | the golden cart through the real services, which are final and read SQL Server |
| Feature | `tests/Feature/Api/*` | `marketplace_test` on SQL Server | endpoints end to end, error envelope, idempotency, query budgets |
| Job | `tests/Feature/Jobs/NotifyVendorJobTest.php` | yes | log line written with the right context |
| Architecture | `tests/Architecture/*` (`--testsuite=Architecture`) | no | layer edges, service graph, routes + middleware order, container wiring = `dependency-map.md` |

Feature tests run against **real SQL Server**, never SQLite. Unique-violation behaviour,
transactions and the windowed query all have to be proven on the real engine.

## Required tests (map to `docs/requirements.md`)

- **Lowest price:** three vendors with different prices → the cheapest wins. Equal prices → the
  lowest `vendor_id` wins.
- **Grouping:** a cart spanning three vendors → exactly three sub-orders, each holding only its
  vendor's lines.
- **Discounts:** one unit test per rule (applies / doesn't apply / boundary at the threshold),
  plus a stacking test and a clamp-at-zero test.
- **Totals reconcile:** the invariants in `rules/money.md` hold for a mixed cart.
- **Jobs:** `Queue::fake()`, then `Queue::assertPushed(NotifyVendorJob::class, 3)`. A rolled-back
  order pushes none. One test runs the job and asserts the log entry (`Log::spy()` /
  `Log::shouldReceive`).
- **Extensibility:** a test registers a fake `DiscountRuleInterface` in the container and proves
  it is applied with no other code change.
- **Query budget:** per `rules/performance.md`, 1-line and 50-line carts cost the same.
- **Idempotency:** same key + same body → same order id. Same key + different body → 409.
- **Middleware:** missing key → 401, wrong content type → 415, unknown field → 422.

## The query-count helper

```php
trait AssertsQueryCount
{
    protected function assertQueryCount(int $expected, Closure $fn): mixed
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $result = $fn();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame($expected, $count, "Expected {$expected} queries, ran {$count}.");

        return $result;
    }
}
```

## Style

- Arrange with factories and named states (`Vendor::factory()->count(3)`). Prices are explicit
  in the test, never random, when the assertion depends on them.
- One behaviour per test, named as a sentence: `test_cheapest_vendor_wins_and_ties_break_on_vendor_id`.
- Assert JSON with `assertJsonPath` or fluent `AssertableJson` (it fails on unexpected keys
  unless `etc()`).
- Report the real `make test` output. A failing test is reported, never deleted.

## Frontend

Vitest + Testing Library + MSW 3. Tests render the real routes and providers (`src/test/render.tsx`)
and cover what the user sees: loading, error and empty states, the price-changed flow, polling.

- MSW fixtures in `src/test/fixtures/` are **real responses recorded from the running API**, so a
  mock can't drift from the contract. Re-record them when a response shape changes.
- `server.listen({ onUnhandledFrame: 'error' })` (the MSW 3 name; `onUnhandledRequest` is gone):
  a request a test didn't mock fails it.

## Pitfalls already met

- `Queue::fake()` records jobs at dispatch and **ignores `afterCommit()`**. Test after-commit
  behaviour on the real `sync` driver (`QueueTest::test_jobs_wait_for_the_outermost_commit`).
- The test cache is the array store with `serialize => true`, so values round-trip like Redis.
- `artisan()` is typed `PendingCommand|int`: narrow it before chaining (`CommandsTest::command()`).
