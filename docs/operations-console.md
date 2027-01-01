# Browser operations console

An optional **Tools → Operations console** gives current super administrators a reviewed way to perform maintenance and integrity checks from the workspace. Each accepted operation runs on the server and saves a private result. The console is disabled by default.

The available operations are:

| Operation | Result and boundary |
| --- | --- |
| Enable maintenance | Pause general access with a reviewed retry interval of 30–3,600 seconds. Existing super-administrator sign-in remains available. |
| Reopen normal access | Explicitly remove the maintenance pause after reviewing current state. |
| Check protected history | Use the existing read-only verifier with a one-stream, 100-check traversal budget. Review each further batch deliberately. |
| Check document backup readiness | Check that authenticated cloud-document receipts have their matching encrypted local copies, using a three-second, 64 MiB, 1,000-receipt budget. |

A result describes the operation at its observed point. These checks do not repair records, replay events, prepare a complete backup, establish regulatory compliance or qualify an institution's production deployment. See [history verification](event-sourcing-architecture.md), [private S3 documents](private-s3-documents.md) and [encrypted backup procedures](encrypted-backups.md).

## Enable the console

The deployment operator selects an actual PHP CLI interpreter and enables `config/operations_console.php`, normally through deployment environment settings:

```dotenv
SIS_OPERATIONS_CONSOLE_ENABLED=true
SIS_OPERATIONS_PHP_BINARY=/usr/local/bin/php84
```

The path above is this checkout's configured interpreter; use the deployment's reviewed CLI executable. The browser cannot choose an executable, directory, environment variable or command option. PHP must permit local subprocess execution, and the application service account needs private storage access. A missing or nonexecutable configured interpreter disables the Run workflow and shows a setup message. A runtime or dependency failure produces a private failed result.

If the web PHP runtime sets `open_basedir`, as many hosting panels do, the interpreter must sit inside one of its allowed paths. Otherwise the console opens normally but reports that the server runner isn't ready, and operations can't be launched from the browser. The private path checks stop at the `open_basedir` boundary instead of failing the page, because PHP can't reach anything above it.

Only an enabled account with the current protected **system super role** qualifies. A custom role, broad individual permissions, old account role text or a browser flag does not grant console access. The navigation link follows that server decision. Every API read, review, execution and saved-result read rechecks authority; the child process independently rechecks the original actor's current SQL authority before work. Disabling the feature closes the browser API and the internal operation entry point.

Use the normal sign-in, session and framework CSRF protections. The console works during maintenance through the existing super-administrator exception; it adds no anonymous recovery URL or maintenance bypass. The original [maintenance CLI](maintenance-mode.md) remains the recovery path when authentication, database access or the browser application is unavailable. Initial deployment setup and recovery access still need an approved operator arrangement.

## Review and run

1. Open **Operations console** and inspect current maintenance state and runner readiness.
2. Choose **Operation** and enter **Reason for this operation**. Keep student facts, credentials and private paths out of the reason. Set **Retry interval in seconds** only for **Enable maintenance**.
3. Select **Review operation**, inspect **Reviewed operation** and select **I reviewed this operation and its effect.**.
4. Select **Run reviewed operation**. A single bounded server process performs the accepted work and saves its outcome. Closing the screen does not cancel an accepted operation.
5. Inspect the result or use **Refresh status**. **Your recent operations** shows the requesting account’s own request times, purposes and outcomes, with **Older operations** and **Newer operations** for paging. **View result → Back to operations** preserves a clear return path.

**Refresh status** rebuilds the current console and may replace an unfinished form/review. It reads current state without rerunning the recorded effect. Closing the screen does not cancel accepted work; read an uncertain original result before reviewing another operation.

Changing a field clears the review. Reviews expire after twenty minutes, belong to the reviewing account and pin the observed maintenance state. A change before acceptance or execution requires another review. Maintenance mutations additionally compare the original revision while holding the actual maintenance-marker lock, including changes made through the CLI. Required audit acceptance/start records and current role checks precede the effect.

An original accepted retry returns its saved result without repeating the effect, including after a later maintenance change. Failed and uncertain work also cannot restart through that original operation. A fresh operation needs another review of current state. If a result is uncertain, inspect current maintenance state and the protected operator receipts before deciding what to do next.

## History batches and result meanings

The history verifier checks the existing protected journal, stream heads, references and operation receipts. Its established supporting-receipt bounds remain in force. The browser receives only structured outcome/count fields; event contents, stream identifiers, raw exceptions and private continuation metadata stay on the server.

**Batch limit reached** means the observed check is incomplete. Select **Review next history batch**, provide its reason and explicitly confirm another bounded operation. The server loads the continuation from that same owner's encrypted earlier receipt; the browser supplies only its opaque receipt reference. No automatic loop, background inventory sweep or browser-persisted cursor is created.

**Completed** describes execution of the selected bounded operation. **Available inventory checked** means the verifier reached the end of the available inventory for that traversal. Neither establishes that all institutional history was originally recorded. **Did not complete** leaves a minimized failure result. **Outcome needs operator review** means execution or its final recording was interrupted or uncertain; it is never an automatic resend instruction. A stale running receipt is presented as uncertain while preserving its original operational state.

Document readiness is an offline prerequisite for the existing backup workflow. It checks referenced cloud ciphertext against the authenticated receipts; it neither fetches missing S3 objects nor validates every other backup component. Use the separate bounded cache-preparation workflow and a verified capture/isolated restore before treating a backup as complete.

## Process, storage and privacy bounds

The console launches one fixed application command with an opaque accepted operation ID. It uses an argument array and does not invoke a shell or collect stdout/stderr. Each child has a **ten-second process timeout and 96 MiB PHP memory limit**. One nonblocking deployment launch lock prevents simultaneous browser child launches; the private operation lock also serializes execution. A timed-out child is stopped and an unfinished running result becomes uncertain. Memory limits for the parent web request and operating-system service limits remain deployment responsibilities.

The internal entry point is `sis:operations:run --apply --operation=OPERATION_ULID`. It extends `ConsoleCommand` and emits no operation output. Without `--apply` it shows usage and reads no operation. Exact-name maintenance admission permits this entry point; the closed action catalog, encrypted accepted receipt, expiry and current super-account checks still apply. An unknown ID cannot create an operation. Schema changes, key handling, package installation, arbitrary SQL/PHP, access bootstrap, external sends, financial writes and repairs remain outside this catalog.

Encrypted receipts live under `storage/app/operations-console`, separate from disposable caches and the authoritative event journal. They retain the actor, purpose, original review/context, private continuation and bounded outcome. Directory/file modes are 0700/0600 where supported. Reads, file size, inventory traversal and result pages are bounded; symlink/special control paths and substituted receipts fail closed. Audit entries contain the actor, fixed action and opaque operation ID, with no raw reason, process output, credentials or event payload.

The working inventory permits **200 receipts**, with twenty results per owner page. New receipt creation removes nonrunning receipts older than thirty days. It preserves unresolved running records and refuses further creation when the inventory still exceeds its allowance. Resolve an exhausted or malformed inventory through the institution's private operator procedure; do not clear the directory or reuse receipt IDs. Original business events and ordinary audit retention remain independent.

Keep accepted console operations and administrator edits paused while taking a quiesced backup. Include the private operational files and original application key in the existing protected recovery arrangement. An isolated restore must remain isolated; it does not authorize running an earlier prepared operation or reopening a deployment. No automatic consumer resumes these receipts.

The automated checks use fictional accounts, isolated storage/databases, actual route/provider/CSRF wiring, real fixed-argument subprocesses and a timed-out process. Live hosting permissions, independent security review and institutional operations acceptance remain part of release qualification. The console does not provision hosting or introduce multi-tenancy.


## Test web PHP logging

Current super administrators can choose **Send web log probe** in the enabled console. The probe only submits a synthetic marker from the web process. It does not require the CLI runner, create a saved operation, or change SIS records. See [how to confirm delivery](emergency-history-recovery.md#verify-the-web-php-log-path-on-demand).
