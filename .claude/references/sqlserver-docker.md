# SQL Server + PHP in Docker — reference facts

Researched 2026-11-27 from learn.microsoft.com and `laravel/laravel` 13.x. ✔ = read there,
⚠ = from experience, confirm when the stack first boots.

## Driver ↔ PHP version (✔ support matrix)

| Microsoft Drivers for PHP | PHP |
|---|---|
| 5.12 | 8.3 |
| **5.13** | **8.3, 8.4, 8.5** ← use this on PHP 8.3 |
| 5.14 | 8.4, 8.5, 8.6 (no 8.3) |

So on PHP 8.3, pin **`pecl install sqlsrv-5.13.x pdo_sqlsrv-5.13.x`** (or
`pie install microsoft/sqlsrv:5.13.3`). Debian 12 (bookworm) is a supported OS, so use
`php:8.3-fpm-bookworm`, not Alpine.

## PHP image (✔ built 2026-11-28: `docker/php/Dockerfile`)

The real file is `docker/php/Dockerfile`. It pins sqlsrv/pdo_sqlsrv **5.13.3** and phpredis
**6.3.0**, the latest on PECL on 2026-11-28. The outline below is what it does:

```dockerfile
FROM php:8.3-fpm-bookworm
RUN apt-get update && apt-get install -y gnupg curl unixodbc-dev \
 && curl -fsSL https://packages.microsoft.com/keys/microsoft.asc | gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg \
 && curl -fsSL https://packages.microsoft.com/config/debian/12/prod.list > /etc/apt/sources.list.d/mssql-release.list \
 && apt-get update && ACCEPT_EULA=Y apt-get install -y msodbcsql18 \
 && pecl install sqlsrv-5.13.0 pdo_sqlsrv-5.13.0 redis \
 && docker-php-ext-enable sqlsrv pdo_sqlsrv redis \
 && docker-php-ext-install pcntl opcache
```

`pcntl` is required for job `#[Timeout]`. The exact patch versions come from pecl at build time.

## SQL Server container (✔ quickstart)

- Image `mcr.microsoft.com/mssql/server:2022-latest`. Env `ACCEPT_EULA=Y`,
  `MSSQL_SA_PASSWORD` (≥ 8 chars, 3 of 4 character classes), `MSSQL_PID=Developer` (✔ reports
  `16.0.4325.4 Developer Edition (64-bit)`).
- Needs ≥ 2 GB RAM. x86_64 only (this host is x86_64 ✔).
- ✔ `sqlcmd` is at `/opt/mssql-tools18/bin/sqlcmd`. Tools18 encrypts by default, so add `-C` to trust
  the self-signed cert locally.
- **No `MSSQL_DATABASE` env var.** Unlike MySQL, databases aren't auto-created, so an init
  one-shot container runs:
  `sqlcmd -S sqlserver -U sa -P "$PW" -C -Q "IF DB_ID('marketplace') IS NULL CREATE DATABASE marketplace; IF DB_ID('marketplace_test') IS NULL CREATE DATABASE marketplace_test;"`
- ✔ Healthcheck: `sqlcmd -S localhost -U sa -P "$PW" -C -Q "SELECT 1" -b`, with
  `start_period: 30s`. `app` depends on `db-init` completing successfully.

## Laravel connection

- ✔ `config/database.php` (13.x) ships a `sqlsrv` connection with `encrypt` and
  `trust_server_certificate` **commented out**. Enable both for local:
  `'encrypt' => env('DB_ENCRYPT', 'yes'), 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', true)`.
- ✔ ODBC Driver 18 defaults to `Encrypt=yes`. PDO connects with `Encrypt=yes;TrustServerCertificate=1`
  (verified from the app container, 2026-11-28).

## Bind mounts on Docker Desktop (✔ seen 2026-11-28)

On Docker Desktop for Linux the containers run in a VM and `./backend` / `./frontend` are mounted
over virtiofs, which caches directory entries. An edit that **replaces** a file by rename
(`sed -i`, some editors' atomic save) can stay invisible inside the container for a while: tests
and PHPStan then run against the old content. Edit files in place, and when a container result
contradicts an edit, compare `sha1sum` inside and outside before debugging the code. Rewriting the
file in place resyncs it at once.

## Engine facts that shape the schema

- ✔ Statement parameter limit: **2,100**. ⚠ A table-value constructor allows at most 1,000 rows
  per `INSERT ... VALUES`.
- ✔ Index key max: 900 bytes clustered / 1,700 bytes nonclustered. Use explicit `nvarchar`
  lengths on indexed columns.
- ⚠ Error 1785 "may cause cycles or multiple cascade paths": raised when two cascading FK paths
  reach one table. Cascade only down one tree.
- ⚠ A unique index treats NULLs as equal, so only one NULL is allowed. For nullable unique columns,
  use a filtered index: `CREATE UNIQUE INDEX ux ON t(col) WHERE col IS NOT NULL`.
- ⚠ `ROW_NUMBER() OVER (PARTITION BY … ORDER BY …)` plus `INCLUDE` covering indexes make
  best-offer selection a single seek per product.
- ✔ (done in `docker/sqlserver/init.sql`, both DBs report `is_read_committed_snapshot_on = 1`)
  `ALTER DATABASE marketplace SET READ_COMMITTED_SNAPSHOT ON` so readers don't block
  writers. Run it in the init script. It's a one-liner with a real concurrency win.
- ⚠ Clustered ULID (`char(26)`) keys are time-ordered, so inserts append with few page splits,
  unlike random UUIDv4.

Sources: <https://learn.microsoft.com/en-us/sql/connect/php/installation-tutorial-linux-mac>,
<https://learn.microsoft.com/en-us/sql/connect/php/microsoft-php-drivers-for-sql-server-support-matrix>,
<https://learn.microsoft.com/en-us/sql/linux/quickstart-install-connect-docker>,
<https://learn.microsoft.com/en-us/sql/sql-server/maximum-capacity-specifications-for-sql-server>,
<https://raw.githubusercontent.com/laravel/laravel/13.x/config/database.php>.
