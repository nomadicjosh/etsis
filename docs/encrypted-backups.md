# Encrypted backups and isolated recovery

Trusted deployment operators use `sis:backup` to capture the database, private application files and recovery keys in an encrypted [Restic repository](https://restic.readthedocs.io/en/stable/030_preparing_a_new_repo.html). The repository can be a private local directory or an HTTPS S3 bucket/prefix. A completed bundle pins its native database export, file inventory, deployment release and verified journal checkpoint. No browser, staff report, account impersonation or second event store is involved.

The implemented exporters are PostgreSQL, MariaDB/MySQL and local file-backed SQLite. Other database engines stop explicitly; use their separately reviewed native backup procedure until an adapter is qualified. These logical backups complement deployment recovery. PostgreSQL cluster roles/tablespaces, physical replication and point-in-time recovery remain infrastructure operations.

Restoration creates a new private recovery directory containing the database export and recovered files. It verifies the saved hashes and leaves the running database, configuration and application admission unchanged. Import the database into an isolated database and complete the checks below before deliberately switching readers.

## Prepare the operator configuration

Install a reviewed Restic executable (qualified with 0.20.0) and the corresponding native client: `pg_dump`/`pg_restore` for PostgreSQL, `mariadb-dump`/`mariadb` (or `mysqldump`/`mysql`) for MariaDB and MySQL, or `sqlite3` for SQLite. Use a client compatible with the server. PHP needs the application's normal extensions and process execution. No Composer package or global PHP configuration change is required.

Create owned private directories, normally mode `0700`, outside `public/`, caches and backed-up paths. Recovery configuration/password/credential files must be `0600`. Canonical absolute paths are required; symlinks and symbolic parents are refused. Use the actual executable path when a distribution supplies a symlink/wrapper.

Generate an independent repository password with an approved secret-management tool. A local example, run privately, is:

```sh
umask 077
openssl rand -base64 48 > /srv/etsis-recovery/operator/restic.password
php codex sis:history:anchor --action=keygen \
    --key-file=/srv/etsis-recovery/operator/checkpoint.key
```

Neither key is the application `.enc.key` or an event-history key. Preserve every original application/event key separately; generating replacements does not recover earlier ciphertext. Retain the independent checkpoint key and checkpoints under separate custody from the repository/password. Files on one disposable disk alone do not establish independent rollback evidence.

Create a private JSON file such as `/srv/etsis-recovery/operator/backup.json`:

```json
{
    "scope": "campus-production",
    "release": "reviewed-source-reference",
    "restic": "/usr/local/bin/restic",
    "repository": "/srv/etsis-recovery/repository",
    "password_file": "/srv/etsis-recovery/operator/restic.password",
    "work_directory": "/srv/etsis-recovery/work",
    "checkpoint_directory": "/srv/etsis-recovery/checkpoints",
    "checkpoint_key": "/srv/etsis-recovery/operator/checkpoint.key",
    "includes": [
        "/srv/etsis/.env",
        "/srv/etsis/.enc.key",
        "/srv/etsis/storage/app",
        "/srv/etsis/public/themes",
        "/srv/etsis/config",
        "/srv/etsis/composer.lock",
        "/srv/etsis/package-lock.json",
        "/srv/etsis-secrets/history.keys.json"
    ],
    "tools": {
        "pgsql": "/usr/bin/pg_dump",
        "mysql": "/usr/bin/mariadb-dump",
        "sqlite": "/usr/bin/sqlite3"
    },
    "seconds": 120,
    "bytes": 1073741824,
    "files": 2000,
    "history_rows": 2000
}
```

Adapt every path and the reviewed deployment reference to the installation. Include only existing, intended sources. Remove the explicit keyring path if `EVENT_HISTORY_KEYS_FILE` is unset; otherwise include that exact configured file. If `storage/framework/media` exists, include it too. The configuration enforces `.env`, `.enc.key`, private application artifacts, themes and the configured external event keyring. Add other authoritative external file stores explicitly. Database-resident encrypted transcripts, profile photos and their chunks are captured by the database export. Restore the matching source release/dependencies; a backup is not a code upgrade.

Repositories, work files and independent operator credentials/checkpoints must remain outside included trees. Known Git/cache/session/cookie/log directories are refused. The application and keyring source files must already have private permissions. No backup permission is granted to an ordinary SIS role.

Set `SIS_BACKUP_CONFIG_FILE` to that private JSON path, or pass `--config-file` explicitly. Changing the example file does not enable a scheduled job or modify `.env`. Initialize a new repository once:

```sh
php codex sis:backup --action=init --config-file=/srv/etsis-recovery/operator/backup.json
```

Existing repositories are never reinitialized automatically. Keep repository passwords recoverable outside the repository itself.

## Offloaded live documents

If [private document S3 storage](private-s3-documents.md) is in use, pause offload work and run the bounded encrypted cache workflow before capturing a bundle. The private document readiness guard runs with both file inventories and rejects missing or altered cloud copies. Keep all encrypted locator/placement receipts, cached ciphertext and recovery keys in the captured private application tree. Verified isolated restores can read those copies offline; do not confuse this live-file destination with the separate Restic repository below.

## Optional S3 destination

Use an explicit HTTPS repository, for example `s3:https://s3.us-east-1.amazonaws.com/fictional-backups/campus-production`, and add `credentials_file` to the JSON. That separate private JSON file contains only the required AWS credential fields:

```json
{
    "AWS_ACCESS_KEY_ID": "configured-privately",
    "AWS_SECRET_ACCESS_KEY": "configured-privately",
    "AWS_DEFAULT_REGION": "us-east-1"
}
```

Temporary credentials may include `AWS_SESSION_TOKEN`. Credentials are passed privately to the reviewed child process, never command arguments, logs or queued jobs. HTTP, embedded URL credentials and query/fragment secrets are rejected. Configure the dedicated bucket/prefix, access and recovery custody with the institution; see [Restic's S3 backend](https://restic.readthedocs.io/en/stable/030_preparing_a_new_repo.html#amazon-s3). Restic encrypts content before upload. This setting chooses the destination; it does not also maintain a local repository or offload live SIS documents.

Use a separate repository/prefix and independent recovery credentials for each SIS installation.

No real cloud connection is provisioned by installing the feature. Live S3/IAM/KMS/network acceptance remains an operator qualification step. Local repositories and injected S3 configuration are covered by the tests.

## Capture your first snapshot

Take a baseline backup after migrations and first-administrator sign-in succeed, and before onboarding users or importing institutional records. Include any initial configuration you intend to keep. Installation, migrations and enabling backups do not create this snapshot automatically.

1. Configure and initialize a protected backup repository, then follow [Capture one coherent bundle](#capture-one-coherent-bundle). Use an approved native backup procedure if your database is not supported by the built-in exporter. Keep the database export, original keys, private files and release information recoverable together.
2. Confirm the completed manifest is listed and record its **full snapshot reference**, capture time, deployment revision and custody location privately. If capture fails or the result is uncertain, do not count it as your baseline until you confirm a completed bundle.
3. [Restore the baseline into isolation](#restore-and-qualify-an-isolated-copy), import into a separate database with the original keys and check the recovered state. Keep workers and integrations disconnected. Record the result and who can recover the repository credentials and keys.
4. Set a recurring cadence that matches how much recent work the institution can afford to lose. Take fresh backups before upgrades or major changes. A verified first snapshot gives you a starting point. It cannot recover records created after that snapshot.

## Capture one coherent bundle

1. Enter [maintenance mode](maintenance-mode.md), stop workers/schedulers and suspend every administrative, integration and direct-database writer for this boundary. A super administrator can still sign in during maintenance, so admission alone is not a database write lock.
2. Confirm required files and all recovery keys are present. Use the reviewed source release and explicit institutional limits.
3. Capture from the server:

   ```sh
   php codex sis:backup --action=capture --quiesced --json
   ```

4. Retain the returned opaque bundle and full snapshot reference, plus its separately encrypted `<bundle>.anchor` checkpoint. Preserve the checkpoint/key independently with the institution's recovery inventory. Resume writers only after the result is understood.

The command requires actual maintenance state and the explicit `--quiesced` attestation. It inventories/hashes private files, authenticates the protected journal and retains the independent checkpoint, streams the native export into Restic, captures the selected files and checks the saved database stream. It then rechecks files, journal and maintenance state. Only a successful complete boundary publishes the final manifest snapshot.

PostgreSQL uses a consistent custom-format export, no owner/ACL recreation, read-only session settings and bounded connection/lock/statement waits. Credentials stay out of arguments. SQLite uses its read-only native `.dump`. Restic's [producer-aware input](https://restic.readthedocs.io/en/stable/040_backup.html#reading-data-from-a-command) refuses a failed export rather than accepting an empty piped backup. No plaintext dump file is staged during capture. Before/after checks detect observed drift; operators still must actually quiesce independent writers.

List the latest twenty completed manifests with `php codex sis:backup --action=list --json`. Failure can leave encrypted component snapshots and an independent checkpoint, but no complete manifest is published before all boundary checks succeed. An uncertain reply after a remote final commit may leave a valid completed manifest; review the completed list rather than assuming remote rollback. A retry creates a new backup, without changing business history.

Each bundle references its database, file and final manifest snapshots. Retain all referenced components together. Generic per-path/time pruning can strand a manifest. Automatic pruning, bundle-aware retention/legal holds and repository-password rotation are separate reviewed operations; this feature performs no forget, prune or unlock. Set the institution's backup retention/custody policy before scheduling capture. Use approved Restic tooling and a tested dependency-aware deletion plan.

## Schedule nightly online backups

A quiesced capture needs maintenance mode, so it suits upgrades and planned cutovers, not every night. For routine
protection, schedule an **online** capture that runs while the SIS stays open:

```sh
php codex sis:backup --action=capture --online --json
```

Set `SIS_BACKUP_SCHEDULE` to a daily time such as `02:30` (the scheduler's time zone) and run Codefy's scheduler once a
minute as usual. The scheduler then registers `sis:backup --action=capture --online` daily with one instance at a time.
Leave it empty (the default) and nothing is scheduled; an invalid time is ignored. The scheduler does not run during
maintenance, and a manual online capture during maintenance is refused with exit code 75 and `skipped_maintenance`;
use the quiesced capture then.

How an online bundle stays honest:

- The journal checkpoint is captured **first**, so it proves history up to a point at or before the database export.
  The native export (PostgreSQL `pg_dump`, MariaDB/MySQL `--single-transaction`, or SQLite's read-only `.dump`) is one consistent snapshot of the database.
- Private files are inventoried before and after their snapshot. If they changed in between, the files are captured
  once more; if they change again, no bundle is completed.
- The manifest records `mode: online`. Bundles captured with `--quiesced` record `mode: quiesced`; bundles from before
  this change have no mode and count as quiesced.
- An online bundle is for **disaster recovery**. It is not a cutover boundary: writes continued while it was taken, so
  the [two-checkpoint cutover comparison](history-checkpoint-recovery.md#compare-the-proposed-cutover-boundary) still
  needs a quiesced capture from the drained source.

If [private document S3 storage](private-s3-documents.md) is in use, the document readiness guard still runs. A capture
that finds missing or uncached cloud copies is not completed; keep the cache workflow current or use the quiesced
procedure.

Each capture writes a small `last-capture.json` in the private work directory with only the mode, the result
(`captured`, `not_completed` or `skipped_maintenance`) and the time.

## Keep, hold and remove bundles

Retention removes **whole bundles**: the database export, the files snapshot and the completed manifest go together,
so a manifest is never stranded. The default policy keeps the newest bundle of each of the last 7 days, 4 ISO weeks and
12 months (UTC), and always the newest bundle. Change it in the private configuration:

```json
"retention": {"keep_daily": 7, "keep_weekly": 4, "keep_monthly": 12}
```

Preview first; nothing is removed:

```sh
php codex sis:backup --action=retention --json
```

Then apply with a reason:

```sh
php codex sis:backup --action=retention --apply --reason="Monthly retention review" --json
```

Applying records the run inside the repository, forgets the exact snapshots of each removed bundle and prunes the
repository. Component snapshots left by a capture that never completed are removed once they are more than two days old;
the grace period leaves room to review an uncertain final commit. Retention never breaks a repository lock. Set
`SIS_BACKUP_RETENTION_AT` (for example `04:15`) to run `--apply --scheduled` daily with the reason "Scheduled retention";
it is off by default.

**Holds** keep a bundle through every retention run, for example during a records request or litigation:

```sh
php codex sis:backup --action=hold --snapshot=FULL_SNAPSHOT_REFERENCE --reason="Records request" --json
php codex sis:backup --action=release-hold --snapshot=FULL_SNAPSHOT_REFERENCE --reason="Request closed" --json
```

Holds, releases and retention runs are stored as small encrypted records in the repository itself, so they survive the
loss of the SIS database and follow the repository to a recovery host. The latest hold or release for a bundle decides.

## Check backup status

```sh
php codex sis:backup --action=status --json
```

It reports the number of completed bundles, the time and mode of the last one, the time of a later incomplete attempt,
the number of holds, the last capture attempt from `last-capture.json`, whether a schedule is set, the next scheduled
time and the retention counts. `stale` is true when a schedule is set and no bundle completed in the last 36 hours.
Status never prints paths, repository credentials, manifests or keys. There is no browser screen for backups: the web
application never reads the private operator configuration.

## Back up MariaDB and MySQL

Set `"mysql"` in `tools` to the reviewed `mariadb-dump` or `mysqldump` executable. The application connection must be an explicit `mysql:` DSN with `host` (or `unix_socket`), optional `port` and `charset`, and `dbname`.

The export runs `--single-transaction --quick --routines --triggers --hex-blob --no-tablespaces --skip-dump-date`, so InnoDB tables are read from one consistent snapshot without locking writers. It is streamed into Restic like the other engines, and a failed export never completes a bundle. Credentials are written to a private `0600` option file in the work directory for the export only and removed afterward; they never appear in arguments, the environment, logs or queued jobs. Non-transactional (MyISAM) tables are not covered by the consistent snapshot; use a quiesced capture if any exist.

To restore, create an empty database and feed `database.dump` to the matching client with a private option file, for example `mariadb --defaults-extra-file=/private/drill.cnf --batch NEW_DATABASE < database.dump`. The drill below does this for you.

## Rotate the repository password

Prepare the new password in a new private `0600` file outside every backed, work, checkpoint and repository path, generated as in the configuration section. Then run:

```sh
php codex sis:backup --action=rotate-password \
    --new-password-file=/srv/etsis-recovery/operator/restic.next \
    --reason="Annual password rotation" --json
```

The command adds a repository key for the new password, opens the repository with it, and only then removes the previous key. If the new password cannot be verified, the previous key stays and nothing is removed. The rotation is recorded as a small encrypted record inside the repository with the reason, time and key references. Passwords are never printed. Afterward, point `password_file` in the private configuration at the new file.

Keep the previous password file in custody until a restore or drill with the new password has succeeded, then destroy it under the institution's key-handling procedure. Every completed bundle stays readable; rotation changes who can open the repository, not the encrypted data.

## Recover and rotate the other keys

- **Application key (`.enc.key`) and event keyring.** Every bundle captures both (the configuration refuses a capture without them). A restore recovers the original bytes under their original paths below `files/`, and the drill reads the protected journal using only those recovered keys. Event keys rotate by adding a new active key while keeping every old one; see [event-key rotation and recovery](history-checkpoint-recovery.md#event-key-rotation-and-recovery). Backups taken after a rotation contain the complete ring, so both older and newer events stay readable. Never remove an old event key to "rotate" it.
- **Independent checkpoint key.** Generate a new key with `sis:history:anchor --action=keygen --key-file=NEW_PATH`, set `checkpoint_key` to it and keep the old key with the checkpoints it sealed. New bundles use the new key; earlier checkpoints remain verifiable only with the retained old key.
- The application key is not re-encrypted by these tools.

## Rehearse a restore with the drill

A drill restores one bundle into a new private directory, imports the database into an **empty disposable database**, and checks it read-only with the recovered keys:

```sh
php codex sis:backup --action=drill --snapshot=FULL_SNAPSHOT_REFERENCE \
    --destination=/srv/etsis-recovery/drills/2026-12-30 --json
```

- **SQLite** bundles are imported into `drill.sqlite` inside the new directory; set `drill.client` (or `tools.sqlite`) to `sqlite3`.
- **PostgreSQL and MariaDB/MySQL** need a disposable database the operator created and owns, named in the private configuration:

  ```json
  "drill": {
      "client": "/usr/bin/pg_restore",
      "dsn": "pgsql:host=127.0.0.1;port=5432;dbname=etsis_drill",
      "username": "etsis_drill",
      "password_file": "/srv/etsis-recovery/operator/drill.password"
  }
  ```

  Use `/usr/bin/mariadb` (or `mysql`) as the client for MariaDB/MySQL. The drill refuses the live application database (same engine, host, port and name) and refuses a database that already has tables. PostgreSQL imports run `pg_restore --no-owner --no-privileges --single-transaction --exit-on-error`.

The drill then reports one result per check: the bundle's bytes verified, the database imported, the protected journal matching the bundle's independent checkpoint (`<bundle>.anchor`), and the [removed-records check](#check-for-records-removed-after-the-backup) (`review` when files or records were removed live after the backup, `not_checked` on a recovery host without a live database). It also reports table and row counts. A private `drill-report.json` with the same content is written in the drill directory. No student data, paths or keys are printed.

It never changes the live database, starts workers, sends mail, calls Moodle or other integrations, or replays business side effects. Exit 0 means every check passed; exit 1 with `drill_failed` means at least one failed. The disposable database and drill directory are left for review: drop or empty the database and remove the directory before the next drill. Drills are run deliberately rather than scheduled, because each one needs an empty database.

## Verify a cutover and keep a rollback point

1. **Rollback point.** Before the cutover, drain writers, enter maintenance and take a quiesced capture of the source. That bundle is the rollback point. Online bundles cannot serve as a cutover boundary.
2. **Cutover checkpoint.** With writers still drained, capture an independent checkpoint from the source with `sis:history:anchor --action=capture`, using the same checkpoint key and scope.
3. **Cutover check.** Run the drill with that checkpoint:

   ```sh
   php codex sis:backup --action=cutover-check --snapshot=FULL_SNAPSHOT_REFERENCE \
       --destination=/srv/etsis-recovery/drills/cutover --cutover-file=/private/cutover.anchor --json
   ```

   `cutover_ready` (exit 0) means the restored candidate matches both the bundle's checkpoint and the drained source, so no protected decision is missing. `cutover_refused` (exit 1) with `cutover_mismatch` means the source recorded later protected work; take a new quiesced bundle. `online_bundle_not_a_cutover_boundary` refuses an online bundle before restoring anything.
4. **Switch deliberately.** Promotion, configuration and worker resumption stay manual steps after institutional acceptance. Run the removed-records check with `--apply` on the promoted copy first.
5. **Roll back.** If the new environment must be abandoned, restore the rollback-point bundle (a drill first, then a normal restore) and return readers to it. Later work recorded only in the abandoned environment is preserved there for investigation, never replayed into the rollback copy.

## Restore and qualify an isolated copy

Use an exact 64-character completed snapshot reference; `latest`, abbreviations and arbitrary restore options are refused:

```sh
php codex sis:backup --action=restore --snapshot=FULL_SNAPSHOT_REFERENCE \
    --destination=/srv/etsis-recovery/restores/new-isolated-copy --json
```

The destination must not exist and its parent must be an owned private directory outside public files. Supply the same installation `scope`. Cold restore does not require the lost source files, export tool, original live database or its current application/event keys. A minimal recovery installation still needs the SIS command/dependencies, Restic, the private operator configuration and repository credentials. Update those operator paths for the recovery host. Keep outbound integrations and users disconnected.

The command validates the manifest and file metadata before extraction, restores only into the new recovery tree, verifies Restic content plus every original file SHA-256/size and the database export digest, and writes `verified.json`. Regular restored files are made private. `database.dump` is a PostgreSQL custom archive or SQLite SQL export; files retain their original absolute hierarchy below `files/`. Source `.env` and keys are recovered there without being installed or evaluated. On failure, preserve the private partial output and `incomplete.json`; repeat into another new directory after resolving the cause.

If a broken environment still references a lost event-keyring file, use the minimal recovery configuration instead of bootstrapping that broken environment.

`verified.json` means the recovery package's bytes match the saved bundle. It does not mean a database has been imported, historical truth independently accepted or the SIS activated. Keep this material on protected recovery storage; it contains decrypted recovery files and configuration. The result explicitly returns `database_changed=false` and `activated=false`.

Complete recovery deliberately:

1. Inspect the retained release/configuration and native export. Restore the database into a **new isolated database** using the original engine's tools and private credentials. For PostgreSQL, use `pg_restore --no-owner --no-privileges --single-transaction --exit-on-error`; select the isolated destination explicitly. Native exports are trusted executable database input, so use only the institution's authenticated backup. For SQLite, feed the SQL to a new private database. Neither step is executed against the running application by `sis:backup`.
2. Recover the original `.enc.key` and complete event keyring under their original identifiers. Configure the isolated application to use the isolated database and recovered private-file locations. Correct copied connection/file paths privately before starting it; do not allow the copied `.env` to reconnect integrations or the production database.
3. Compare the independent `<bundle>.anchor` using the original checkpoint key and scope through [history checkpoint comparison](history-checkpoint-recovery.md#compare-an-isolated-restore). Do not replace a missing/mismatched checkpoint with a newly captured one.
4. Run the [removed-records check](#check-for-records-removed-after-the-backup) and apply it to the isolated copy.
5. Verify expected [issued transcript originals](transcript-recovery.md), selected projections and private documents/photos with their recovered keys. Confirm the configured filesystem, source release, business totals and institution-specific acceptance inventory. Do not replay side effects, regenerate official originals from today's catalog or fabricate missing history.
6. Use the [two-checkpoint comparison](history-checkpoint-recovery.md#compare-the-proposed-cutover-boundary) against the source boundary captured after draining writers. Only after institutional acceptance, plan the separate deployment switch and worker resumption. Existing source storage and rejected recovery copies remain preserved for investigation.

### Check for records removed after the backup

A restore can bring back documents the live system removed after the backup was taken. Before promoting a restored copy,
run this from an installation that can still read the live database:

```sh
php codex sis:backup --action=restore-check --restored=/srv/etsis-recovery/restores/new-isolated-copy --json
php codex sis:backup --action=restore-check --restored=/srv/etsis-recovery/restores/new-isolated-copy --apply --json
```

The check accepts only a verified restore of this installation's scope. It reads the bundle's capture time from the
repository and the live removal facts by reference:

- **Admissions documents** whose removal was approved live (removal pending or done). Their protected files, and any
  cloud location or placement receipts, are found in the restored tree. `--apply` deletes them from the **isolated
  restore only**; live files are never touched.
- **Advising records** deleted live at or after the capture time. These live in the database export, which the check
  never edits. They are listed so the reviewed removal can be repeated on the promoted copy.

Each run writes a private `restore-check-<time>.json` report in the restore directory with opaque document,
application and student references only: no names, file names, contents or reasons. The command output carries counts
only. A restore checked with `--apply` no longer matches its `verified.json` byte inventory; the report records why.
If the live database is lost, there is no later removal to find, and the check cannot run.

### Verify working marks before cutover

Compare the isolated copy against the drained source or an independently retained inventory from the approved cutoff. Check counts and protected row digests for scores, attendance, assignment definitions and calculation settings. Keep the comparison private. A matching journal checkpoint can coexist with a changed working score.

On the upgraded source, stop all writers and background jobs. Use the same maintenance window as the backup. With the independent checkpoint key already created, capture to a new private file outside the backup trees. Keep the file with the approved backup reference and store the key separately.

```sh
php codex sis:gradebook:checkpoint --action=capture --quiesced \
    --scope=fictional-campus --file=/srv/etsis-recovery/checkpoints/baseline.marks \
    --key-file=/srv/etsis-recovery/operator/checkpoint.key
```

On the isolated, read-only candidate use the matching artifact, key and installation scope.

```sh
php codex sis:gradebook:checkpoint --action=compare --quiesced \
    --scope=fictional-campus --file=/srv/etsis-recovery/checkpoints/baseline.marks \
    --key-file=/srv/etsis-recovery/operator/checkpoint.key
```

For a later cutover, repeat with a separate file from the final drained source. Compare the candidate to that final file before promotion. Both files are independent of journal checkpoints. The command never overwrites a file or prints student identifiers, counts or digests. Exit 0 confirms the requested operation succeeded. Keep the copy isolated on any other exit.

Each run checks the full inventory twice and requires identical results. The default limit is 2,000 combined rows. Use `--rows` up to 10,000 when appropriate. Each pass is limited to 16 MiB of canonical row data and checks a five-second processing budget. A larger inventory needs a separately reviewed comparison. The command depends on the operator stopping writers. It does not acquire a database-wide lock, repair data or validate the academic correctness of the marks.

For each sampled early drop and re-registration, compare both enrollment identifiers, versions, excusals, scores and attendance dates and statuses. Only the replacement attempt’s marks may appear on its worksheet. If the source includes `sis_scores_unassigned` or `sis_attendance_unassigned`, verify their presence and contents separately, including when empty. Never assign these rows using the current roster. Stop promotion on any unexplained difference and obtain a matched copy or reconcile from independently verified evidence.

## Bounds and qualification

The December 16 encrypted restore drills passed six SQLite tests with 400 assertions and one PostgreSQL test with 46 assertions. The restored copies recovered the original fictional booking and cancellation receipts, the ordered appointment history, the reviewed legacy restriction and the archived mark attribution. Pending fictional cases remained pending. The PostgreSQL drill also verified the independent working-marks checkpoint after a later score change and refused the earlier backup at the newer cutover checkpoint after a later protected event.

One nonblocking local operation lock prevents simultaneous commands using the same work directory. Defaults are 120 seconds, one GiB per component and 2,000 files; explicit limits accept 1–1,800 seconds, up to ten GiB and 10,000 files. Directory traversal and metadata are bounded too. The independent history check retains its existing 2,000-row default/10,000-row ceiling. Incomplete traversals never count as complete backups.

An archive beyond the current complete-history bound needs a separately approved backup/checkpoint procedure until resumable larger-inventory qualification is implemented. Increasing the file or process limit does not bypass journal authentication limits.

Child processes use one Go scheduler thread, a 96 MiB Go soft memory limit, one file reader, no compression/cache and a one-MiB/second upload cap. PHP remains separately capped by the operator. The Go limit is not an OS hard memory guarantee; set service/cgroup limits appropriate to the deployment. Use low priority and an outer process deadline for unattended runs. Native exporter waits are bounded. Larger installations require reviewed limits and load qualification rather than browser uploads or silent partial success.

Qualification uses real local Restic encryption, fictional populated SQLite databases, exact protected rows/private artifact keys and actual console/provider cold restore with live database access forbidden. The opt-in PostgreSQL case uses owned disposable databases, fictional records and the same server's installed DDL, restores all SIS rows and compares the independent journal checkpoint using only recovered event keys. In the extended drill, the restored candidate matched the backup and an unchanged cutoff, but was refused for the later cutoff after an additional protected source decision. The current fictional source matched the later cutoff. A separate gradebook comparison detected a changed working score while the journal still matched. The read-only restored candidate matched the original working inventory, including both attempts and the unassigned marks. No real traffic was switched. It preserves the configured application database and roles. Bundle-aware retention, holds, online capture and the removed-records check are covered by real local Restic tests with fictional records. Round 2 added real-Restic password rotation, SQLite drills whose journal check uses only recovered keys, a cutover check that refused a stale quiesced bundle after a later protected decision while the same bundle still passed as a rollback drill, and an opt-in MariaDB 11.8 round trip in owned disposable databases (binary and accented fictional rows, private option file removed, non-empty and live databases refused). On December 30, 2026, the opt-in `BackupPostgresDrillTest` ran the drill on PostgreSQL 18 with real Restic 0.20.0: a fictional source and an empty drill database were created by the native qualification harness's separate database-creation credential (the application role still has no `CREATEDB`), the drill imported the bundle with `pg_restore`, the journal check passed using only the recovered keys, the event count matched the source, and the drill refused the now non-empty database and the source database; the source was unchanged and both disposable databases were removed. Run it like the other native cases (see [native workflow qualification](native-workflow-qualification.md)) with `ETSIS_TEST_RESTIC` set. Live S3, other engines, production scale, physical/PITR recovery, independent custody/security review and institution-led cutover acceptance remain open.
