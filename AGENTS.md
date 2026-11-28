# Set up, verify and tour this project

Instructions for a coding agent (Claude Code, Codex, Cursor, …) asked to install this project
on a machine and check that it works. Follow the steps in order. Each one says what success
looks like. If a step fails, stop, check **Troubleshooting**, and report the exact output rather
than working around it.

Everything runs in Docker. Install nothing else on the host: no PHP, Composer, Node or SQL
Server. For working *on* the code, `CLAUDE.md` is the guide.

## 1. Check the machine

```bash
docker --version          # Docker 24+ (Docker Desktop on macOS/Windows, Engine on Linux)
docker compose version    # Compose v2 (the `docker compose` subcommand, not `docker-compose`)
make --version            # GNU Make
curl --version
```

- **Memory:** Docker needs about 3 GB free. SQL Server alone takes 2 GB. On Docker Desktop, check
  Settings → Resources.
- **Free ports:** `5173` (web app), `8080` (API) and `127.0.0.1:1433` (SQL Server). If one is
  taken, report it and ask before stopping whatever uses it.
- **Apple Silicon Mac:** SQL Server ships only for x86-64. Turn on Docker Desktop → Settings →
  General → "Use Rosetta for x86_64/amd64 emulation". It works emulated, just slower.
- **Windows:** run every command inside WSL 2 (Ubuntu), with the repository cloned into the WSL
  file system, not under `/mnt/c`.

## 2. Install and start

From the repository root:

```bash
cp .env.example .env
cp backend/.env.example backend/.env
```

In `.env`, set `UID` and `GID` to the output of `id -u` and `id -g`, so files written by the
containers belong to the host user. Leave the other values as they are: they are local-only
defaults.

```bash
make install   # builds the PHP image, installs Composer and npm packages, generates the app key
make up        # starts every service and waits until each one is healthy
make fresh     # creates the schema, seeds the demo catalog, warms the cache
```

`make install` takes several minutes the first time, because it builds an image with the SQL
Server drivers and downloads packages. It is done when the command returns with no error.
`make up` is done when `docker compose ps` lists `sqlserver`, `redis`, `app`, `queue`, `nginx`
and `frontend` as running or healthy. `db-init` exits by design once it has created the
databases. `make fresh` ends with `Warmed 6 products.`

## 3. Verify

Run all four. Each must pass.

| Command | What it proves | Success looks like |
|---|---|---|
| `make test` | 175 backend tests on a real SQL Server database (`marketplace_test`): lowest price, vendor grouping, discount rules, job dispatch, transactions, query budgets | `Tests: 175 passed` |
| `make test-frontend` | 30 React tests (Vitest, Testing Library, MSW) | `Tests  30 passed` |
| `make lint` | Pint, PHPStan level 8, ESLint, TypeScript | exits 0 with no errors |
| `make smoke` | the whole flow on the running stack: signs in, prices a cart, places an order, waits for each vendor notification in `storage/logs/laravel.log` | `SMOKE PASSED` |

`make smoke` expects freshly seeded data. If it reports unexpected totals, run `make fresh` and
then run it again.

## 4. Look at it

- **Web app:** <http://localhost:5173>. The sign-in page has three demo accounts (password
  `password`), filled in with one click. `README.md` → "A two-minute walkthrough" is a scripted
  tour that ends with a ₪419.06 order split across three vendors.
- **Vendor notifications live:** `make logs-vendor`, then place an order in the browser.
- **API:** <http://localhost:8080/api>. `README.md` → "API" lists the routes, and → "Check it
  yourself" has a curl session that signs in with the CSRF token.

## 5. Where each requirement lives

`docs/requirements.md` is the checklist, with each item pointing to its code and tests.
`docs/architecture.md` is the design, and `docs/decisions.md` records every trade-off and why.

## Troubleshooting

| Symptom | Cause and fix |
|---|---|
| `mounts denied: ... is not shared from the host` | Docker Desktop shares only some folders (on macOS, `/Users` by default). Clone under the home folder, or add the path in Settings → Resources → File sharing |
| `sqlserver` never becomes healthy | Not enough memory for Docker (needs 2 GB for SQL Server), or Rosetta is off on Apple Silicon. `docker compose logs sqlserver` shows which |
| `set DB_SA_PASSWORD in .env` | Step 2's `cp .env.example .env` was skipped |
| `Permission denied` under `backend/storage` or `vendor` | `UID`/`GID` in `.env` don't match the host user. Fix them, then `docker compose down && make up` |
| `port is already allocated` | Another process holds 5173, 8080 or 1433. Free it, or ask the user which to stop |
| The web app is blank or shows an old build | `docker compose restart frontend` |
| `make smoke`: `0 of 3 vendor notifications` | The queue worker isn't running. `docker compose ps queue`, then `docker compose logs queue` |

## Stopping and cleaning up

```bash
make down                  # stops everything and keeps the database
docker compose down -v     # also deletes the database and cache volumes (ask the user first)
```
