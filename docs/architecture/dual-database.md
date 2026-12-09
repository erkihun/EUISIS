# One application, two database engines

The application runs in production on **MySQL / MariaDB** or on **PostgreSQL**.
Neither is a second-class engine: the same migrations, seeders, pages and
tests run on both, and CI runs the whole suite on each of them on every push.
SQLite is used only by the fast test path on a developer's machine.

Decision record: [ADR 0066](adr/0066-mysql-and-postgresql-are-both-production-engines.md).

## Supported versions

| Engine | Version | Where it is exercised |
|---|---|---|
| MySQL | 8.0 and later | CI (`mysql:8.0`), release check below |
| MariaDB | 10.4 and later | the development workstation (10.4), the live Plesk host |
| PostgreSQL | 16 and later | CI (`postgres:16`), the Docker stack (`postgres:18`), scale tests |

## Settings

| Setting | MySQL / MariaDB | PostgreSQL |
|---|---|---|
| `DB_CONNECTION` | `mysql` | `pgsql` |
| `DB_PORT` | `3306` | `5432` |
| `DB_CHARSET` | `utf8mb4` | `utf8` |
| `DB_COLLATION` | `utf8mb4_unicode_ci` | not used |
| `DB_SSLMODE` | not used (`MYSQL_ATTR_SSL_CA` for TLS) | `require` or `verify-full` in production |
| Server defaults | `strict` mode is set by the application; InnoDB | none needed; see "Locks" below |

`.env.example` carries both blocks. The server time zone does not matter: the
application stores UTC and converts in PHP.

## What is the same on both

Checked on 2026-12-09 by building both schemas from the migrations and comparing them:

- the same 647 tables and one view, the same columns and nullability;
- the same foreign keys with the same delete rules;
- the same uniqueness rules. Where PostgreSQL uses a partial unique index
  ("one current assignment per employee"), MySQL has no partial indexes, so the
  migration adds a generated column that holds the key only for the rows the
  rule covers and puts a plain unique index on it. Twelve such columns exist;
- the default seeders and the demo dataset give the same row counts.

Indexes differ by design: MySQL indexes every foreign key itself; on
PostgreSQL `2026_12_07_900000_index_unindexed_foreign_keys` adds them, except
on actor columns (`created_by`, `approved_by`, ...), which are written on every
row and almost never filtered.

## Rules for code

1. **No engine-specific SQL in a query.** Go through the helpers:
   `App\Support\Database\SqlText` (id as text, concatenation),
   `App\Support\Database\SqlDateBucket` (day / week / month buckets),
   `App\Services\SituationRoom\SituationSql`, `Modules\Court\Application\Support\Sql`.
   A helper that needs a new expression gets a branch for `pgsql`, for
   `mysql`/`mariadb` and a default for SQLite.
2. **Search typed by a person uses `ci_like_operator()` or `whereLike()`.**
   `LIKE` ignores letter case on MySQL and respects it on PostgreSQL, so a plain
   `'like'` finds "Addis" for "addis" on one engine and nothing on the other.
   Plain `'like'` is for prefixes the code builds itself (paths, code series).
3. **Check an id from the address before using it in a query.** PostgreSQL
   refuses to compare a `uuid` column with text that is not a uuid; MySQL finds
   no row. `Str::isUuid()` first where the page must still answer 200. As a
   net, a read that fails this way on a GET request is answered "not found"
   (`bootstrap/app.php`), never as a server error.
4. **A table that points at itself declares its primary key first**
   (`$table->uuid('id'); $table->primary('id');`). PostgreSQL adds a fluent
   `->primary()` after the foreign keys of the same create block.
5. **Do not rely on the key order of a stored JSON object.** MySQL returns the
   keys re-sorted (shortest first). Read values by name; where order is shown
   to a person, order it in code. In tests compare with `toEqual`, not `toBe`.
6. **A lock per record is written for both engines.** PostgreSQL has
   transaction-scoped advisory locks; MySQL does not, so there the row itself
   is locked (`BoardingLock`, `Modules\Court\Domain\Support\AggregateLock`).
7. **A migration that branches on the driver says what the other engine gets.**
   `CREATE INDEX CONCURRENTLY`, partial indexes and `tsvector` are PostgreSQL
   only; the MySQL branch must reach the same rule another way or state why it
   is not needed.

`tests/Unit/DualDatabaseGuardTest.php` and
`tests/Feature/Database/DualDatabaseBehaviourTest.php` hold rules 1, 3 and 4.

## Locks on PostgreSQL

Dropping every table in one statement needs a lock per table, index and
sequence. With more than 600 tables that is past a default server
(`max_locks_per_transaction = 64`) and `migrate:fresh` stopped with "out of
shared memory". The application's PostgreSQL connection
(`App\Support\Database\BatchedDropPostgresConnection`) drops forty tables per
statement, so a default server is enough. Nothing has to be changed in
`postgresql.conf` for the application. `pg_dump` of the whole database locks
each table once (about 650 locks), which also fits the default.

## Backup and recovery

| | MySQL / MariaDB | PostgreSQL |
|---|---|---|
| Method | nightly logical dump, `scripts/backup/mysql_backup.sh` | pgBackRest with WAL archiving (point-in-time) |
| Runbook | header of the script, `scripts/backup/mysql_backup.conf.example` | `docs/runbooks/database-backup.md`, `postgresql-pitr.md` |
| Recovery point | the last nightly dump | any moment inside the WAL retention |
| Status page | `BACKUP_DRIVER=report` | `BACKUP_DRIVER=report` |

The recovery point is the real difference between the two for the owner of the
data: with MySQL a failure at 17:00 loses the day's work unless binary logs are
kept as well; with PostgreSQL it does not.

## Moving from one engine to the other

There is no in-place switch. Build the empty schema on the target with
`php artisan migrate --force`, copy the data table by table with a tool that
maps types (for example `pgloader` from MySQL to PostgreSQL), then run
`php artisan core:snapshot` on both sides (it fingerprints the main tables by
count and checksum) and `php artisan backbone:audit-integrity` on the target.
Rehearse on a copy and keep the source read-only during the copy.

## How to check a release on both engines

CI does this on every push (`.github/workflows/laravel.yml`, job `databases`).
By hand, with Docker:

```bash
docker run -d --name agelgay-check-mysql -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=euisis_test -p 127.0.0.1:13306:3306 --tmpfs /var/lib/mysql mysql:8.0
docker run -d --name agelgay-check-pg -e POSTGRES_PASSWORD=postgres -e POSTGRES_DB=euisis_test -p 127.0.0.1:25432:5432 --tmpfs /var/lib/postgresql/data postgres:16-alpine

# MySQL
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=13306 DB_USERNAME=root DB_PASSWORD=root \
DB_DATABASE=euisis_test DB_TEST_DATABASE=euisis_test php artisan test --parallel --processes=6

# PostgreSQL (the database name must end in _test)
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=25432 DB_USERNAME=postgres DB_PASSWORD=postgres \
DB_DATABASE=euisis_test DB_TEST_DATABASE=euisis_test php artisan test --parallel --processes=6
```

Run one engine at a time: two test runs in one checkout share the fake storage
folder and fail each other's upload tests. In Git Bash on Windows prefix the
`docker run` lines with `MSYS_NO_PATHCONV=1`.
