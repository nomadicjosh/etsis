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
- Strict SQL mode (`STRICT_TRANS_TABLES`, the default on current versions). The default `REPEATABLE READ` isolation is expected.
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
