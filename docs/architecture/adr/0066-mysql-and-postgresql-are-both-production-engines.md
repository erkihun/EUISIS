# ADR 0066: MySQL and PostgreSQL are both production engines

- Status: accepted
- Date: 2026-12-09
- Decided by: the system owner, in the working session of 2026-12-09 ("the
  system must work on MySQL and on PostgreSQL; check it end to end and make it
  production ready for both"). The technical choices below were delegated.

## Context

The live host runs MySQL/MariaDB. The platform decision and the scale tests
are on PostgreSQL. Until now PostgreSQL was the engine the code was written
against and MySQL was "the live host, run the affected suites before a
release" (defect register K-02). CI had a job for each engine, but:

- on PostgreSQL every test failed before it started: `migrate:fresh` drops all
  tables in one statement, and with more than 600 tables a default server ran
  out of lock slots. The job had been red for so long that it hid everything
  behind it;
- two recent migrations (personnel files, Directive 177) could not run on
  PostgreSQL at all: a table pointed at itself before its primary key existed;
- on MySQL retention pruning stopped on `CAST(id AS VARCHAR(64))`, which MySQL
  does not have, and a second `migrate:fresh` stopped on a view that MySQL
  keeps when tables are dropped;
- boarding a transport trip was serialised per employee on PostgreSQL only;
- search by a typed word ignored letter case on MySQL and respected it on
  PostgreSQL in 119 places;
- four pages answered with a server error on PostgreSQL when the address
  carried no institution, where MySQL answered "not found" or an empty list.

## Decision

1. Both engines are production engines. A change is not done until the suite
   is green on both; the CI job `databases` is a release gate, not advice.
2. The schema is one set of migrations. Where the engines differ (partial
   unique indexes, concurrent index builds, full-text columns) the migration
   branches and reaches the same rule on each.
3. PostgreSQL connections use a schema builder that drops tables in batches,
   so no server setting has to change for tests, staging or a rebuild.
4. Engine-specific SQL lives in the helper classes only; a source scan fails
   the build on a raw `CAST(... AS VARCHAR)` and on a self-referencing table
   declared before its primary key.
5. A read on a GET request that PostgreSQL refuses because an id is malformed
   (SQLSTATE 22P02) is "not found". A write that fails this way stays a
   server error, because it is a defect.
6. Search typed by a person is case-insensitive on both engines.
7. Rules for new code are in `docs/architecture/dual-database.md`.

## Alternatives considered

- **Choose one engine and drop the other.** Not available: the live host is
  MySQL and the move to PostgreSQL has no date.
- **Raise `max_locks_per_transaction` on every PostgreSQL server.** Works, but
  every new server, CI image and developer machine then needs the setting, and
  forgetting it looks like "all tests fail".
- **Make PostgreSQL columns `text` instead of `uuid`** to avoid 22P02. Loses
  type checking and index size for no gain.

## Consequences

- CI time: unchanged (the two jobs already existed).
- The live MySQL host needs no data change: the corrected migrations give the
  same schema they gave before; the new connection class is PostgreSQL only.
- A PostgreSQL database that already ran the two corrected migrations cannot
  exist (they failed there), so no repair step is needed.
- On MySQL a boarding now holds a row lock on the employee until its
  transaction ends (a few milliseconds).

## Security impact

None on access or scope. The same session closed a separate finding: five
Directive 177 pages opened as an empty shell for a signed-in employee with no
performance permission; they now refuse.

## Operational impact

No server setting changes. Backup stays per engine (logical dump on MySQL,
pgBackRest with point-in-time recovery on PostgreSQL); the difference in
recovery point is stated in `docs/architecture/dual-database.md`. Defect
register K-02 is closed by this record.
