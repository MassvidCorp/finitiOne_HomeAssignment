# Multi-Vendor Order Processing with a Dynamic Pricing Engine

An order service for a multi-vendor marketplace: it picks the cheapest vendor per product,
applies a pluggable discount engine, splits each order into per-vendor sub-orders, and notifies
vendors via a queue. Requirements: `docs/requirements.md`. Architecture: `docs/architecture.md`.

**Asked to install, run or check this project?** Follow `INIT.md`: Docker-only setup, the
verification commands, and troubleshooting. The rest of this file is for changing the code.

Engineering priorities, in order: **correct money**, **a clean, extensible rule engine**,
**transactional writes with reliable queueing**, **tests**, **efficiency**.

## Locked stack

| Layer | Choice | Notes |
|---|---|---|
| Language | **PHP 8.3** | Write 8.3-compatible code only — no 8.4+ features (`rules/php.md`) |
| Framework | **Laravel 13** | Requires PHP ≥ 8.3 |
| Database | **SQL Server 2022** (Developer) | `sqlsrv` + `pdo_sqlsrv` 5.13.x, ODBC Driver 18 |
| Cache + queue | **Redis 7** | The cache, sessions and queue all live here — never in SQL Server |
| Frontend | **React 19.2 + TypeScript + Vite + TanStack Query v5** | React Compiler on |
| Runtime | **Docker Compose only** | Nothing is installed on the host. Every command runs in a container |

Swapping any row needs the user's explicit approval.

## The request flow (the architecture in one picture)

```
HTTP → Middleware → routes/api.php → FormRequest → Controller → Service → (Helpers, Rules) → Model/DB
                                                                   ↑
                                         Jobs are entry points too: Job → Service
```

- **Only services touch the DB.** Controllers call services. Services call helpers and rules.
- Full layer contract: `.claude/rules/architecture.md`. Read it before writing any backend code.

## Where the rules live — load the file for the path you touch

| Path | Rules |
|---|---|
| anything — first stop | `rules/engineering.md` |
| any backend file | `rules/architecture.md`, `rules/php.md`, `rules/performance.md`, `rules/laravel.md` |
| `backend/app/Http/Middleware/**`, `routes/**`, `app/Http/Requests/**` | `rules/api-contract.md` |
| `backend/app/Services/**`, `app/Discounts/**`, `app/Helpers/Money.php` | `rules/money.md` + `rules/performance.md` |
| `backend/database/migrations/**`, `app/Models/**` | `rules/sqlserver.md` |
| `backend/app/Jobs/**` | `rules/laravel.md` → Queues |
| `backend/tests/**` | `rules/testing.md` |
| `frontend/**` | `rules/react.md` |
| `docker/**`, `compose.yaml` | `references/sqlserver-docker.md` |

**Wiring:** `.claude/context/dependency-map.md`: every class's dependencies and callers, the
owner of each table and cache key, and each entry point's call chain and query budget. Look it up
with `.claude/tools/ctx find <word>` before adding a dependency, a query or a cache key.

Deep facts with sources (versions, APIs, gotchas): `.claude/references/`.
Each reference marks facts as **verified** (read in official docs) or **verify-on-scaffold**
(confirm against `vendor/` once Laravel is installed).

## Agents

`/pipeline <task>` runs five agents: `analyzer` → `planner` → a person approves → `implementer` →
`code-reviewer` → `qa`. Only a person starts it. How it works, and its guardrails: `.claude/README.md`.

**Look up context instead of reading whole files:** `.claude/tools/ctx find <word>` for the map, and
`.claude/tools/ctx section <doc> <heading>` for one section of a document.

## Skills

| Skill | Use when |
|---|---|
| `new-discount-rule` | adding a discount rule. One class + one tag line, proven by the diff |
| `new-endpoint` | adding or changing a route or a request/response shape, through every layer |
| `verify-query-budget` | after touching a service, relation, resource or cache key. Finds the extra query |
| `sync-dependency-map` | after changing a class, constructor, query, cache key or route |
| `pipeline` | a person types `/pipeline <task>` for a change worth planning |
| `pre-push-check` | before every push and before calling a stage done |

## Non-negotiables

1. **Money is integer agorot.** Percentages are integer basis points. No floats anywhere in a price path.
2. **Every endpoint has a query budget** (`rules/performance.md`) and a test that enforces it.
3. **Server decides every price.** The client sends product ids and quantities only.
4. **Order creation is one transaction.** Jobs dispatch after commit.
5. **Adding a discount rule = one new class + one line in the container binding.** Nothing else changes.
6. **Run it before claiming it works.** Report the real test output, including failures.
7. **Docs ship with code.** A change to a pattern updates the matching rules file in the same commit.

## Commands

Running the app needs only `docker compose up -d --build --wait`. The Makefile is for developing: it adds
`compose.dev.yaml`, which mounts the source.

```bash
make install     # first run: images, Composer + npm dependencies, app key
make up          # start every service and wait for health (API :8080, SPA :5173)
make test        # php artisan test inside the app container (against marketplace_test DB)
make lint        # pint --test + phpstan (level 8) + eslint + tsc -b
make test-frontend # vitest run
make fresh       # migrate:fresh --seed
make smoke       # end-to-end on the running stack: sign in, quote, order, vendor log lines
make logs-vendor # tail storage/logs/laravel.log for NotifyVendorJob lines
```
