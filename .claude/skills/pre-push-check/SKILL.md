---
name: pre-push-check
description: The gate before any push — lint, static analysis, the full backend and frontend test suites, query budgets, the dependency map, docs sync and a diff read-through. Use before every push, and before telling the user a stage is done.
---

# Pre-push check

A push means "this is done and it works". Every step below either passes, or it is reported as
failing. Nothing is skipped silently.

## 1. Machine checks

```bash
make lint           # pint --test, phpstan, eslint, tsc -b
make test           # backend: Unit, Feature, Architecture against marketplace_test on SQL Server
make test-frontend  # vitest run
make ai-check       # the agents' guard works, and the map matches the code
```

All four must exit 0. Keep the summary lines (tests, assertions, failures) for the report.

## 2. The project-specific gates

| Gate | How | Pass when |
|---|---|---|
| Golden cart | `docker compose exec app php artisan test --filter=PricingServiceTest` | 47240 − 5334 = 41906, to the agora |
| Query budgets | skill `verify-query-budget` | every case at its budget, 1 line = 50 lines |
| Layer rules | `docker compose exec app php artisan test --testsuite=Architecture` | no forbidden edge (map §11) |
| Dependency map | skill `sync-dependency-map` | in sync, or updated in this commit |
| Greps below | each prints nothing | see the comment on each |

```bash
# money: no floats, no rounding, no division by 100 in a price path (rules/money.md)
grep -rnE 'float|round\(|/ *100\b' backend/app
# PHP 8.3 only (rules/php.md → Banned)
grep -rnE 'array_(find|any|all)\(|private\(set\)|\|>' backend/app
# debug leftovers
grep -rnE '\bdd\(|\bdump\(|DB::listen|console\.log' backend/app frontend/src
```

A grep hit is a lead, not a verdict. A docblock that says `float` is fine. Read each hit.

## 3. Docs sync

For each file the diff touches, check that the matching doc says the same thing:

| Changed | Update |
|---|---|
| a pattern in a layer | that layer's `rules/*.md` |
| an endpoint, request or response | `rules/api-contract.md`, `docs/architecture.md` §5, `frontend/src/api/types.ts` |
| a table or migration | `docs/architecture.md` §3, map §6 |
| a cache key or a budget | `rules/performance.md`, `docs/architecture.md` §8, map §5/§7 |
| a non-obvious choice | `docs/decisions.md`, one row |
| a ⚠ fact now verified in `vendor/` | flip it to ✔ in `.claude/references/` |

"Docs: no changes needed" is a valid answer. Say it explicitly.

## 4. Read the diff

```bash
git diff --stat origin/main...HEAD 2>/dev/null || git diff --stat
git diff
```

Check: one logical change per commit, conventional commit messages, no commented-out code, no
unused imports or parameters, nothing outside the stage's scope. An out-of-scope fix gets its own
commit or becomes a note.

## 5. Report

```
lint:     pass
backend:  N tests, M assertions, 0 failures
frontend: N tests, 0 failures
budgets:  pass (quote 0/2, order 5/7, ...)
map:      in sync | N rows updated
docs:     <files> | no changes needed
```

Report a failure exactly as the tool printed it, then stop. Don't push on red.
