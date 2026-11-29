# Install, check and tour this project

Instructions for a coding agent (Claude Code, Codex, Cursor, …) asked to install this project and check
that it works. They work for a person too.

**How to use this file**

- Follow the steps in order, from the repository root (the folder with `compose.yaml`). Run one command
  at a time.
- **Docker is the only requirement.** There are no `.env` files to create. Don't install PHP, Node, `make`
  or SQL Server, and don't use the Makefile: it's for developing.
- The same commands work in PowerShell, macOS and Linux terminals.
- If a step fails, stop, check **Troubleshooting** and report the exact output. Don't edit the project's
  files to get past it.
- Ask before you stop another program or container, or delete any data.

## 1. Check the machine

```
docker info
docker compose version
```

Both must succeed, and Compose must be v2 or later. Then check:

- **Memory:** Docker needs about 3 GB free, and SQL Server alone takes 2 GB. In Docker Desktop, look under
  Settings → Resources.
- **Ports:** `5173` (web app), `8080` (API) and `1433` (SQL Server) must be free. If one is taken,
  report it and ask.
- **Windows:** Docker Desktop must be using Linux containers, its default.
- **Apple Silicon:** SQL Server only comes as an x86-64 image. In Docker Desktop's settings, turn on Rosetta
  for x86_64/amd64 emulation. SQL Server starts more slowly there. The PHP image has been built for ARM,
  but the whole app hasn't been run on a Mac or on Windows.

## 2. Install and start

```
docker compose up -d --build --wait
```

This builds the images, creates the databases, loads the demo data and waits until the app is healthy.
**The first run downloads about 2 GB or more and takes several minutes**, so allow at least 20 minutes
before treating it as stuck. Use a long timeout or run it in the background.

It worked if the exit code is 0. To double-check:

```
docker compose ps -a
```

`db-init` and `setup` run once, so they show `Exited (0)`. Every other service must be up. Running the
install command again is safe: it keeps existing orders.

Some older Compose versions return an error from `--wait` because `db-init` and `setup` exit, even though
both show `Exited (0)`. If everything else is up, continue to step 3: it decides whether the app works.

## 3. Check that it works

Run these one at a time. Each must exit with code 0. `-T` is there because agents' terminals often
aren't interactive.

| # | Command | What it checks | Expected result |
|---|---|---|---|
| 1 | `docker compose exec -T app smoke` | The full flow: sign in, price a cart, place an order, and find each vendor's notification in `storage/logs/laravel.log` | `SMOKE PASSED` |
| 2 | `docker compose exec -T app php artisan test` | Backend tests on a separate SQL Server database, so the demo data isn't touched: lowest price, vendor grouping, discounts, jobs, transactions, query budgets and layer rules | `202 passed` |
| 3 | `docker compose exec -T frontend npx vitest run` | Frontend tests, including repeated API calls and filters in the URL | `50 passed` |
| 4 | `docker compose exec -T app vendor/bin/pint --test` | PHP code style | `PASS` |
| 5 | `docker compose exec -T app vendor/bin/phpstan analyse --no-progress` | PHP static analysis, level 8 | `No errors` |
| 6 | `docker compose exec -T frontend npm run lint` | ESLint | no errors |
| 7 | `docker compose exec -T frontend npm run typecheck` | TypeScript | no errors |

## 4. Look around

- **Web app:** open <http://localhost:5173>. The sign-in page fills in any of three demo accounts with one
  click (password `password`). `README.md` → "A two-minute walkthrough" ends with a ₪419.06 order split
  across three vendors. Run it on the original demo prices: its step 4 changes one.
- **Vendor notifications:** place an order, then run:

  ```
  docker compose exec -T app tail -n 20 storage/logs/laravel.log
  ```

  There is one `vendor.notified` line for each sub-order. To watch them live, use `tail -f` in a
  separate terminal. It runs until you stop it.
- **API:** <http://localhost:8080/api>. `README.md` → "API" lists the routes and required headers.
- **Database diagram:** open `docs/data-model.html` in a browser.

## 5. Where to read more

| Question | File |
|---|---|
| Where is each requirement built and tested? | `docs/requirements.md` |
| How was it built, how were decisions made, and what's extra? | `docs/how-it-was-built.md` |
| How does it work? | `docs/architecture.md` |
| Why was each choice made? | `docs/decisions.md` |
| How is AI used here, and what keeps it in check? | `.claude/README.md` |

## 6. Report back

Say which steps passed or failed, with the result of each check in step 3. Include the exact output of
anything that failed, and say what you didn't run. Finish with the app's address and the demo accounts.

## Troubleshooting

| Problem | Cause and fix |
|---|---|
| Can't connect to the Docker daemon | Docker isn't running. Ask the user to start it |
| `sqlserver` never becomes healthy | Docker doesn't have enough memory (SQL Server needs 2 GB), or emulation is off on Apple Silicon. Run `docker compose logs sqlserver` |
| `setup` exits with an error | `docker compose logs db-init setup` shows which step failed |
| `port is already allocated` | Another program is using 5173, 8080 or 1433. Ask the user which one to stop |
| A download fails or times out | Check the connection, then run step 2 again. Finished downloads are kept |
| A code change doesn't show up | The images contain a copy of the code. Run step 2 again |
| `smoke` reports unexpected totals | A demo price was changed, for example in step 4 of the walkthrough. If that was the only change, run `docker compose exec -T app php artisan offers:set-price 6 11900`. Otherwise, reset the demo data (below) |
| `smoke` reports missing notifications | Check the worker with `docker compose logs queue` |
| Too many requests (429) | The API allows 120 requests a minute from each address. Wait a minute and try again |
| The browser's network tab shows each first request twice, one cancelled | Expected in development: React's StrictMode mounts each component twice. A production build sends one |

## Stop or reset

`docker compose down` stops everything and keeps the data.

`docker compose down -v` also **deletes this project's orders, accounts and logs**. Ask the user first.
Running step 2 again then starts with fresh demo data.
