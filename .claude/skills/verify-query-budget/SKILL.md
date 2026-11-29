---
name: verify-query-budget
description: Prove an endpoint, job or command stays inside its query budget — warm and cold, with a 1-line and a 50-line cart — and find the extra query when it doesn't. Use after any change to a service, a model relation, a resource or a cache key, and before every push that touches the backend.
---

# Verify query budget

The budgets live in `rules/performance.md` §1 and the entry-point table in
`.claude/context/dependency-map.md` §5. A number in those tables is a promise that a test enforces.

## 1. Run the budget tests

```bash
docker compose exec app php artisan test --filter=QueryBudgetTest
```

Each case is written with the `AssertsQueryCount` trait (`rules/testing.md`) and runs **twice**,
with a 1-line cart and a 50-line cart, asserting the **same** count. Equal counts are the proof
that nothing queries inside a loop.

| Case | Setup | Expect |
|---|---|---|
| warm | `OfferService::forProducts($ids)`, then one request to fill the customer and discount keys | the warm budget |
| cold | `Cache::flush()` before the measured call | the cold budget |
| order | warm, then `POST /orders` | 5, for 1 line and for 50 |

## 2. When a count is off

Find the extra query. Don't guess.

```php
DB::listen(fn (QueryExecuted $q) => dump($q->toRawSql()));   // temporary; remove before commit
```

The usual causes, in the order to check them:

1. **A lazy load**: `preventLazyLoading` throws in tests, so a count that is off without an
   exception usually means an explicit query inside a loop. Look for a model call inside a `foreach`.
2. **A resource reading a relation that wasn't eager-loaded.** Add it to the service's `with([...])`.
3. **A cache miss you didn't expect**: a key name or `v1:` prefix mismatch between the writer and
   the reader. Check the key against map §7.
4. **A pre-check query**: an existence check before an insert. Let the constraint do it
   (`rules/performance.md` §2).
5. **The 50-line case costs more than the 1-line case**: a query per line or per vendor. Collect
   the ids and run one `whereIn`.

## 3. When the budget itself must change

Only with a written reason. Update `rules/performance.md` §1, map §5 and the test in the same
commit, and tell the user which number moved and why. Never loosen a budget silently to make a
test pass.

## 4. Report

Paste the test output: the case names and pass/fail. If you ran `DB::listen`, include the SQL of
the query that was extra and say where it came from.
