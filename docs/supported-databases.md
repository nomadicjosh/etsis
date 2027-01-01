# Supported databases

etsis 1.0 officially supports these database servers:

| Database | Status | Minimum | Tested on |
| --- | --- | --- | --- |
| PostgreSQL | Supported; recommended for new installations | 15 | 18.7 |
| MariaDB | Supported | 10.11 (LTS) | 11.8.8 |
| MySQL | Supported | 8.4 (LTS) | 8.4.13 |
| SQLite | Evaluation and small single-server installations only | 3.40 | the PHP build's bundled SQLite |
| SQL Server, Oracle | Not supported in 1.0 | — | — |

The minimum is the oldest release line its vendor still maintains; MySQL 8.0 reached its end of life in April 2026. Only the versions under "Tested on" have actually been run, so test an older minimum before relying on it.

"Supported" means the current migrations install on a fresh server, the native recovery and contention suite passes against a real server, and backup and restore work with that engine's own tools. See [native workflow qualification](native-workflow-qualification.md#supported-database-acceptance-december-30-2026) for the recorded runs and [encrypted backups](encrypted-backups.md) for backup tools.

## Required server settings

**PostgreSQL**

- UTF-8 database encoding. The default `READ COMMITTED` isolation is expected.
- No extensions are required.
- Keep the application role free of `CREATEDB` and superuser rights. Run migrations with the application role; use a separate administrative login only for creating the database.
- Backups use `pg_dump` and `pg_restore` from the same major version as the server, or newer.

**MariaDB and MySQL**

- InnoDB tables and a database created with `CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`. The application connects with that collation, so the database default must match it; MySQL 8's own default, `utf8mb4_0900_ai_ci`, makes views that combine text from several tables fail with "Illegal mix of collations". Four-byte characters in names and messages must round-trip.
- Strict SQL mode (`STRICT_TRANS_TABLES`, the default on current versions).
- etsis sets `READ COMMITTED` isolation on each of its own connections, as PostgreSQL uses by default, so the server's default does not need to change. Under `REPEATABLE READ`, concurrent registrations deadlocked while recording their history. If binary logging is on, use `binlog_format=ROW` (MySQL 8's default) or `MIXED` (MariaDB's default); statement-based logging cannot record `READ COMMITTED` writes.
- Give the application user rights on its own database only.
- Backups use `mariadb-dump`/`mariadb` or `mysqldump`/`mysql` from the same server family.

**SQLite**

- A private file outside `public/`, on a local disk, not a network share.
- One writer at a time: concurrent registrations, imports and scheduled jobs wait for each other. Use it to try etsis out or for a very small single-server installation, not for a campus registration period.
- Backups use the `sqlite3` client's read-only dump.

## What "not supported" means for SQL Server and Oracle

Migrations are still written with the framework's portable schema builder, and their definitions are compiled for SQL Server and Oracle in the regular test suite. They have never been run against a live SQL Server or Oracle server, and nothing about their locking, large-text handling or backup has been checked. Do not run a production installation on them. Support may be added in a later release if someone qualifies them.

## Choosing a database

Use PostgreSQL for a new installation unless the institution already runs and backs up MariaDB or MySQL. All three behave the same for users; the choice affects operations, not features. Moving an existing installation between engines is a separate migration project with its own backup, conversion and verification steps.

## Sizing

These figures come from the [reference institution load test](native-workflow-qualification.md#reference-institution-load): 10,000 active students, 2,000 sections and 40,000 registrations in the current term. The full size ran end to end on PostgreSQL and MariaDB on December 31, 2026. They are a starting point, not a guarantee. Measure your own installation before the first registration period.

**Database server**

- Give the database at least **2 CPU cores and 4 GiB of memory** for an institution of that size. The test's PostgreSQL container was held to half a core and 256 MiB. At that size it handled only about 12 web requests a second before every page slowed down, and the database's CPU was the limit. MariaDB with no CPU limit on the same machine served 50 concurrent users with every read under one second at the 95th percentile.
- Give PostgreSQL ordinary memory settings for that RAM (for example `shared_buffers` of about a quarter of it). The test container had 32 MB; at 10,000 students each registration slowed from about 62 ms to 99 ms over the term, and a financial report's readiness check reread about 8,000 pages (about 3 seconds) each time.
- Allow about **35 KB of disk per registration**, including the student, protected history and indexes: the full-size PostgreSQL database was 1,341 MiB for 40,000 registrations, before backups and write-ahead logs. Keep at least as much free again for maintenance and restores.
- Allow at least **100 connections**, plus one for each PHP-FPM worker and each scheduled or queue worker. Each web request opens its own connection. A limit of 20 connections allowed only six web workers in the test.
- Opening a PostgreSQL connection with password authentication took about 45 ms when the server had half a core. If many short requests arrive at once, add a connection pooler such as PgBouncer (transaction mode), or give the server more CPU.

**Web server**

- Run PHP-FPM with **OPcache enabled**, as every production PHP installation should. Plan roughly **one FPM worker for every two concurrent users** during a registration rush, as long as the database has the CPU to serve them.
- Each request used under 128 MiB of PHP memory in the test.

**Registration periods**

- Registrations, drops and waitlist requests in a term share a lock on its record and on the policies they read. Publishing a registration window or a drop policy takes it exclusively and waits for decisions in progress. In a 50-worker rush on MariaDB the test accepted 20.6 registrations a second with 2,000 students in the database (a 95th-percentile wait of 2.5 seconds for a confirmed registration and 1.1 seconds for a waitlist join) and 12.3 a second with 10,000 (3.8 seconds and 1.3 seconds). The half-core PostgreSQL with 8 workers accepted 8 to 10 a second. Nothing was oversold, duplicated or lost. The step that still runs one at a time is posting each charge to the general ledger. Stagger registration start times by class or by cohort if a much larger group will all register at the same minute.
- Run the census (`sis:census:snapshot`) with its default batch of 100 while late registration is open. Each batch holds the term while it records, and a 500-student batch took up to 17 seconds on the half-core PostgreSQL. A census of 10,000 students took 3.4 minutes on MariaDB and 4.6 minutes on the half-core PostgreSQL.

**Exports and reports**

- A complete Report Studio export holds at most **25,000 rows or 16 MiB**. A term with 40,000 registrations is larger than that, so an export of every registration in the term is refused with a clear message, and no partial file is produced. Filter by term part, program or subject, or export several narrower reports. At 10,000 students a complete export of every student or account took 4 to 7 seconds.
- Each statement in a report read is bounded by the report's work limit (30 seconds for a complete export). A report that reaches it is refused with a clear message, and nothing partial is kept.
- The general ledger activity report reads at most 1,000 journals or 10,000 posting lines per request, and refuses beyond that. Choose a shorter period.
