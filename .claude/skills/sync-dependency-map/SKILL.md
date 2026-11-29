---
name: sync-dependency-map
description: Keep .claude/context/dependency-map.md true to the code — constructor dependencies, callers, table and cache-key ownership, entry-point budgets. Use after adding or changing a class, a constructor, a service method, a query, a cache key or a route, and before every push.
---

# Sync the dependency map

`.claude/context/dependency-map.md` is the wiring diagram that agents read before they
grep. A stale map sends the next change to the wrong file, so it ships in the same commit as the
code it describes.

## 1. Collect the facts from the code

Start with `.claude/tools/ctx check`: it finds classes missing from the map, or no longer in the code.
Then run these from the repo root. These are plain greps, so nothing beyond bash is needed.

```bash
# constructor dependencies of every service, job, command, controller
grep -n -A6 "function __construct" backend/app/{Services,Jobs,Console/Commands,Http/Controllers/Api}/*.php

# who calls each service (replace OfferService)
grep -rn "OfferService" backend/app --include=*.php | grep -v "^backend/app/Services/OfferService.php"

# who touches the DB: must be app/Services only
grep -rln "DB::\|::query()\|->insert(\|->update(\|::where" backend/app | grep -v "/Services/"

# cache keys: each key string must appear in exactly one service (its owner)
grep -rnoh "'v[0-9]:[a-z-]*" backend/app | sort | uniq -c
grep -rln "'v1:" backend/app

# routes as mounted
docker compose exec app php artisan route:list --path=api --json
```

## 2. Compare against the map

| Map section | Check |
|---|---|
| §1 graph, §2 "Injects" | every constructor dependency is drawn; no service injects one that isn't below it |
| §2 "Called by" | the grep's callers equal the listed ones |
| §2 "Tables", §6 | the DB grep lists no file outside `app/Services/`; each table has one runtime writer |
| §2 "Cache keys", §7 | each `v1:` key string lives in one service file: its owner |
| §5 | `route:list` matches the rows; budgets equal `rules/performance.md` §1 |
| §11 | `docker compose exec app php artisan test --testsuite=Architecture` passes |

## 3. Resolve each difference

- **The code is right and the map is behind**: update the map row.
- **The code broke a rule** (a cycle, a second writer for a table or key, DB access outside a
  service): fix the code. Don't record the violation in the map.
- **You can't tell which one is right**: ask the user. Don't pick silently.

## 4. Finish

Update the map's **Status** line once the code exists: it then describes the code, verified on
the date you ran the steps above. Commit the map with the code change. In the hand-off, report
"map: N rows changed" or "map: in sync, no changes".
