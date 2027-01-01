# Emergency recovery for protected event history

Use this runbook when a protected workflow repeatedly fails, when a history check refuses a record, or when application logs are unavailable. It applies to Person, admissions, registration, academic records, student lifecycle and finance. A failed read is not permission to recreate a record. An unavailable confirmation is not evidence that its write failed.

## The first hour

1. **Triage, read-only.** Run `php codex sis:history:triage --json` with the deployment's own PHP, configuration and key source. It checks every stream chain one stream at a time, so one damaged stream never hides the others, and counts the public key identifiers recorded events need. Continue with `--cursor` until `complete` is true. It needs no application logs and changes nothing.
2. **Read the classification.**

   | Classification | Meaning | Next step |
   | --- | --- | --- |
   | `healthy_journal` | Every stream chain verified | If a screen still fails, run the [selected subject check](#run-the-smallest-useful-check) and its selected repair. The Person contact incident is this case. |
   | `isolated` | Failures in one area and at most five streams | [Contain the failing streams](#contain-a-stream-without-maintenance) and keep the rest open, then recover them from a verified isolated restore. |
   | `shared` | Failures in several areas or more streams | Enter [maintenance](#contain-and-preserve), preserve evidence and use the [isolated restore path](#qualify-an-isolated-restore-and-reopen-deliberately). |
   | `shared_key` | Recorded events need a key identifier the configured keyring lacks | Restore the original keyring entries named in `missing_key_ids` from custody and rerun triage. Never generate replacement keys. Use maintenance if writes are failing. |
   | `incomplete` | Only part of the history was checked | Rerun with `--cursor` before deciding. |
   | `limited` | No failures, but some streams are longer than the 2,000-event triage allowance or changed while being checked | Check each stream in `partially_checked_streams` with `sis:history:verify --stream-reference=... --events=2000` or its selected subject check. These streams are not proven healthy. |

3. **Act on the smallest scope that works**, then rerun triage. Triage checks stream chains and keys; use `sis:history:verify` for retry receipts, the global inventory and projections.

Exit codes: 0 for `healthy_journal`, 1 for a failure classification or an unavailable check, 2 for invalid input and 3 when more history remains or some streams were only partly checked (`limited`). The plain output names areas (identity, admissions, registration, academic records, student lifecycle, finance, aid, imports, employment, other) and key identifiers only. `--json` adds stream support references for the operator. Neither shows record contents, people or key material.

## Contain a stream without maintenance

When one stream is damaged and cannot be repaired in place, contain it instead of taking the whole system down or reinstalling:

```sh
php codex sis:history:contain --stream-reference=STREAM_SUPPORT_ULID --reason="Incident 42: journal integrity"
php codex sis:history:contain --list
```

- New writes to that stream are refused at the event store's single append boundary, so no workflow can add to it. Staff and students see "This record is temporarily locked while it is checked. Other work is unaffected." as a definite refusal (HTTP 409); nothing was written, so they can retry later. Reads, a retry of an operation the store already accepted, and every other record keep working. Background jobs that reach a contained stream follow their existing retry rules: payment captures are requeued and import jobs stop with a conflict that staff can resubmit.
- `--stream-type=TYPE` contains every stream of one recorded type, up to 500, when triage shows a type-level failure. A larger set needs maintenance mode.
- Containment never changes or deletes history. `sis_history_containment_log` keeps who contained or released each stream, why and when. Both commands are console-only and also run during maintenance.
- Release with `--release --reason=...`. Release requires the stream to verify again; a failed check is never released. After an approved isolated restore, `--after-restore` also accepts a check that is still limited by its allowance or changed by a concurrent write.


## Contain and preserve

A matching pre-incident copy must come from an earlier successful backup. The verifier does not create one. After a successful installation, [capture and verify a baseline](encrypted-backups.md#capture-your-first-snapshot) and keep taking regular backups.

1. Have the deployment operator and affected domain owner identify the scope. Record the UTC time, deployment revision, affected screen or command, HTTP status if known, last known good time, and existing opaque reference in the private incident record. Do not collect student fields, raw requests, credentials or key material in the incident ticket.
2. Preserve the affected database, original keys, deployed configuration and required private artifacts. Preserve any earlier independently retained checkpoint separately. A new snapshot of a damaged system preserves evidence but is not a known-good recovery point. Do not rotate keys, replace ciphertext, delete stream heads or receipts, reinstall, or rerun business confirmations to see what happens.
3. If integrity is uncertain across writes or domains, use the [stable maintenance procedure](maintenance-mode.md#a-stable-maintenance-window). Stop scheduled launches, drain active writers, coordinate super-administrator writes, and hold outbound integration processing. Maintenance admission alone does not freeze the database. Do not claim a stable cutover boundary until the writers really are paused.

## Correlate a protected browser failure

If a protected request reaches the privacy middleware with a journal integrity exception, the browser receives a random support reference in the generic error text and `X-ETSIS-Incident` response header. A trusted operator can match that value to the `incident=` field of an `etsis.protected_history_failure` entry in the **web PHP runtime's error log**. It may be collected by PHP-FPM, the web server, or a service log rather than `storage/logs`. Check the web runtime's actual destination, not just the CLI settings.

The application log line contains fixed failure codes and the reference, never a request URL, record identifier, request body, key, ciphertext or exception text. The reference is not a record selector or proof that a log was delivered. If no entry is available, don't block triage on it. Use the authorized affected record reference with the read-only checks below. A generic error without a support reference is not proof that the journal passed or failed. Worker/scheduled-command logging must be checked separately.

## Correlate any other unexpected failure

Any other unexpected failure on a protected page also shows a support reference: **Unable to complete the request. Support reference: …**, with the same value in the `X-ETSIS-Incident` header. The application writes one `etsis.unexpected_failure` line with that reference to two places:

- `storage/logs/error-YYYY-MM-DD.log` in the installation, which is the easiest to find
- the web PHP runtime's error log, when one is configured

The line records only the reference, the exception class, the project-relative file and line, the first application frame when the failure started in a library, the classes of any earlier exceptions, and a database SQLSTATE code when there is one. For example, PostgreSQL `42P01` means a missing table and `42703` a missing column, which usually point to migrations that have not run. It never records the exception message, SQL, bindings, the request or record identifiers, because those can contain student data.

## Verify the web PHP log path on demand

With the optional [Operations console](operations-console.md) enabled, sign in as a current super administrator and choose **Send web log probe**. The web request writes a single sample marker where this web PHP runtime sends errors. It does not launch the CLI runner, read a student record, or save a reviewed operation receipt. Match the displayed reference to `etsis.php_log_probe reference=… runtime=web` in the intended private log. The page intentionally says delivery is not confirmed. Finding the same marker in the intended collector is the verification step.

If the console is disabled or unavailable, do not induce a student-record failure to test logging. Use the deployment's approved web-runtime log checks and keep the CLI triage available. Verify the separate scheduled or worker runtime below as well.

## Verify the scheduled or worker PHP log path

Run a one-shot probe with the same PHP binary, configuration, service account, working directory and log collector as the scheduled command or worker you are checking. For a service or container, use its normal launch environment, not a developer shell with unrelated settings.

```sh
php codex sis:diagnostics:php-log --json
```

The probe sends one line with the prefix `etsis.php_log_probe` and a random `reference=` value. It does not connect to the database, consume jobs or send notifications, and can run during maintenance. It does not print the configured log path. Have the authorized operator find the exact reference in the intended destination and record whether it arrived. `submitted` means PHP returned success from its logging call, not that the intended file or collector received it. `unavailable` means the probe could not submit the marker. Either way, the JSON reports `delivery_confirmed: false`.

If the marker does not arrive, investigate runtime configuration, file or service permissions, fallback stderr and collector routing before relying on that log. Re-run the probe after correcting the destination. This verifies the CLI process path only, not a separate web PHP runtime or an already-running worker with different settings. Keep the read-only incident commands available even when log delivery fails.

## When the scheduled payment processor reports a history failure

For `sis:payments:process`, a protected-history exception while processing a claimed job now reports a failure kind and, when generated, a support reference. Search the worker PHP log for the same `incident=` value on an `etsis.payment_history_failure` line. The command exits nonzero even though it has safely deferred the job. It does not include a payment or account reference, amounts, secrets, provider output, or an exception trace.

A deferred job retains the normal retry delay and any earlier protected reservation or accepted facts. This signal is not evidence that a prior provider action failed or that money should be sent, collected, reversed, or posted again. Inspect the authorized account or fee workflow and, where applicable, reconcile with provider evidence. Follow the [selected account check](event-history-foundation.md#selected-financial-account-verification) and the decision table below. Ordinary pending provider work remains distinct from a protected-history failure. This is not a repair tool, and it does not describe every possible worker failure.

## When a private report export fails source verification

The scheduled `sis:reports:export` command separates a failed protected-journal check from a current reporting view that needs reconciliation. The latter applies to graduation, academic dates, selected curriculum and advising follow-up readiness checks. A readiness failure does not establish that encrypted history is corrupt. Ordinary input, authorization and other export failures do not receive these diagnostic classifications.

Match the terminal support reference to an `etsis.report_export_history_failure` or `etsis.report_export_projection_failure` entry in the worker PHP log. The entry has only the reference and a fixed failure or projection code, not report definitions, names, results or job identifiers. The failed job does not publish a partial download. Verify and reconcile the specific source using its documented procedure before requesting a new export. An original failed job stays failed. For graduation, follow [the selected reporting-row recovery procedure](graduation-and-credentials.md#recover-a-failed-private-graduation-export), which is available during maintenance. For institutional academic dates, use the [selected date-index recovery procedure](institutional-academic-date-reporting.md#recover-a-failed-private-academic-date-export). For selected curricula, use the [pursuit-scoped reporting index repair](curriculum-reporting.md#recover-a-failed-selected-curriculum-export). For advising, [reconcile the selected check-in dates](academic-advising.md#recover-missing-advising-report-dates) from its authenticated operational record, not from a journal stream. Do not bypass readiness or export raw journal contents.

## Run the smallest useful check

A quiet `storage/logs` is not evidence of a healthy system. Use the affected deployment's configured PHP CLI and confirm privately that CLI, web and workers point at the intended installation and key source. The checks below return directly to the operator. Follow the site's log custody policy when checking web-server, PHP and worker destinations. Keep outputs private, especially references and continuation tokens.

| What you know | Read-only check | Scope |
| --- | --- | --- |
| A Person profile read or edit fails | `php codex sis:history:verify --person=PERSON_ULID --json` | Compares the selected journal and supported Person projections. |
| A financial account view disagrees | `php codex sis:history:verify --account=ACCOUNT_ULID --json` | Compares that account's protected source with supported balance/posting projections. |
| You have the affected internal domain reference | `php codex sis:history:verify --help` | Choose a supported subject such as `--application`, `--student`, `--credit`, or `--section`. Do not substitute identifiers from another scope. |
| You have a stream support reference | `php codex sis:history:verify --stream-reference=STREAM_SUPPORT_ULID --json` | Rechecks one stream even if another stream stops the global pass. |
| You have the known journal operation reference | `php codex sis:history:verify --operation-receipt=JOURNAL_OPERATION_ULID --json` | Checks the receipt and associated evidence without repeating the action. |
| Scope is unknown or multiple records fail | `php codex sis:history:verify --streams=10 --events=500 --json` | Traverses chains, inventory and receipts in bounded batches. Continue a limited global pass using its protected cursor. |

A selected chain pass is not a global pass. Neither is proof of archive completeness. Treat changed, limited and unavailable results as inconclusive. For a stable check, pause writers as above. See the [diagnostic meanings and exit codes](event-history-foundation.md#read-a-failed-journal-diagnostic).

## Choose the recovery path

| Evidence | Decision |
| --- | --- |
| Required key is missing or unusable | Check the effective key source and deployment configuration privately. Test the original key and matching database copy in isolation. Do not replace an unavailable key with a new one. |
| An envelope fails authentication | The diagnostic cannot tell wrong key material from changed ciphertext. Compare other records whose keys are known and verify a matched backup on an isolated host. Do not declare a key change from the error alone. |
| The journal or receipt fails integrity verification | Preserve the suspect records and use an isolated restore. Do not rebuild views from an unverified source or recreate lost receipt evidence. |
| The journal verifies but a current projection disagrees | If the exact projection has a supported rebuild, stage and compare before approval. The [selected account rebuild](account-projection-recovery.md) supports balances, posting rows and its posting checkpoint. Use [selected Person profile recovery](#repair-a-person-profile-view) for a missing view or an existing matching-version contact, dated-address, emergency-contact, or education row with verified history. For missing or damaged pursuit standing rows, use [selected standing recovery](academic-standing.md#recover-a-standing-view-for-one-pursuit). Other profile projections remain unsupported. Keep unsupported failures contained and escalate. |
| No receipt is found, or the evidence is unavailable or incomplete | Do not tell users the action failed or retry external effects. Compare authorized current records and independent evidence. Escalate if the result cannot be established. |
| A matched key or authenticated history cannot be recovered | Document the unverified scope and unresolved decisions and escalate to institutional incident owners. Do not reopen affected writes by accepting current rows as history. |

## Triage a Person account-link mismatch

Use `php codex sis:history:verify --person=PERSON_ULID --json` to check the selected Person. If the result includes `account_link`, read `account_link_check` before deciding what to investigate. `recorded_owner_mismatch` means the current owner differs from the owner in verified history, even if the names match. `owner_not_linked`, `account_missing`, and `link_not_unique` point to current routing evidence. `account_name_mismatch` means the current link resolved but its displayed names disagreed. When journal verification fails or the comparison changes mid-read, no account-link detail is reported.

For a missing owner link with an existing Person and account, use the verified repair
below. For a competing owner, missing account, or unavailable evidence, keep the record
contained and compare the original account evidence through the institution’s authorized
identity process.

### Restore a missing Person account-owner link

Use the internal Person ULID. The command derives the original account from the protected
creation records for both the Person and the account. It checks their receipts, the
current institutional identifier, current account fields and credential state, and whether
the account already belongs to a Person.

```sh
php codex sis:projections:person-profile --person=PERSON_ULID --component=account_link --json
```

For `missing_projection`, preserve a matched backup and repeat with `--apply` during a
stable maintenance window. Inspect again for `ready` and verify access using the
approved account. The repair writes only the missing owner reference. It preserves the
existing account, sign-in state, setup grants, credentials, and history. A different
current owner, a competing claim, or a live account that disagrees with its journal
returns `unsupported_projection`. Unverifiable history or missing creation evidence
also stops the repair. Inspection and apply share one replay allowance across both
streams and report fixed status codes.

### Restore a missing canonical Person

Select the original internal Person ULID when the canonical row and its identifier row
are both missing and the original account still exists.

```sh
php codex sis:projections:person-profile --person=PERSON_ULID --component=person --json
```

The command verifies Person and account creation evidence, original receipts, the
latest recorded Person facts, and current account state. It checks that the recorded
identifier and original account can be assigned without a competing claim. For
`missing_projection`, preserve the source and apply during stable maintenance. The
command restores the original Person ULID, owner, names, directory restriction,
institutional identifier and identifier version together. Inspect again for `ready` and
verify normal Person lookup. Keep any repairs to companion views or private artifacts
within their own verified procedures.

Use the existing-Person procedures when the canonical row survives and only the
identifier or owner link is missing. For a conflicting claim or a surviving orphaned
identifier row, preserve the evidence for authorized identity reconciliation.

#### Worked example for a missing student identity

A registrar cannot find Morgan Example, a fictional student whose original account survives. Both the Person and identifier rows are missing. The authorized operator obtains the original Person ULID from verified evidence, replaces `PERSON_ULID` in each command below and keeps the details in a restricted incident record.

1. Run the inspection above. For this case expect `missing_projection` with exit code 3. Stop on `ready` or an unexpected result. A competing account or identifier claim requires identity review.
2. Preserve a matched backup and the original evidence. Rehearse in isolation. Enter a [stable maintenance window](maintenance-mode.md#a-stable-maintenance-window), drain writers and repeat the inspection before applying an approved repair.
3. If the same verified gap remains, restore only that Person. Expect `restored` with exit code 0.

   ```sh
   php codex sis:projections:person-profile --person=PERSON_ULID --component=person --json --apply
   ```

4. If the response is lost, inspect again. A `maintenance_required`, `not_verified`, `unsupported_projection`, `limited` or `changed` response requires investigation before proceeding. Never clear another Person’s identifier to force a repair.
5. Repeat the read-only inspection. Expect `ready` with exit code 0.

   ```sh
   php codex sis:projections:person-profile --person=PERSON_ULID --component=person --json
   ```

6. Verify that institutional ID and internal Person ULID resolve to the same identity with the original owner, names, directory restriction and identifier version. The storage key of the rebuilt identifier row may differ. Verify affected companion views and the original student workflow before releasing writers. Record the outcome privately.

### Restore both Person routes together

When an existing Person has lost both the account-owner link and the institutional
identifier, inspect the original Person ULID with one command.

```sh
php codex sis:projections:person-profile --person=PERSON_ULID --component=person --json
```

If the identifier row survives at an earlier recorded value and version, add
`--restore-stale` to inspection and apply. The original account, creation records,
receipts, names and directory restriction must verify. Competing claims stop recovery.

For `missing_projection`, preserve a matched backup and repeat with `--apply` during
stable maintenance. Both repairs commit together. If a write fails, inspect again
after correcting the cause. Confirm `ready` and verify the normal owner lookup.

## Classify Person profile view damage

Run `php codex sis:history:verify --person=PERSON_ULID --json` and read `profile_view_checks` for the affected views. The command distinguishes missing rows, mismatched versions, unreadable rows, readable facts that disagree with history, unexpected rows without matching facts, and duplicate rows. A single check can describe different failures in different views.

An unreadable view is not evidence of a journal key change. Follow the selected recovery procedure for missing or damaged matching-version views when the journal verifies. Inspect a suspected stale version with the procedure below. Escalate duplicate rows, unexpected rows and version mismatches the procedure cannot verify. If the journal cannot be verified or the check is interrupted or changed, the command withholds view details. The diagnostic makes no repairs and prints no view contents.

## Repair a Person profile view

When the selected Person check identifies `contact`, `addresses`, `emergency_contacts`, or `education` and journal verification succeeds, specify the affected area and the internal Person reference. For example:

```sh
php codex sis:projections:person-profile --person=PERSON_ULID --component=education --json
```

Inspection is read-only. If it returns `needs_reconciliation` or `missing_projection`, preserve the original evidence, review the selected scope and prepare a stable maintenance window. Then rerun with `--apply` and verify `ready`. Apply requires maintenance to be active and rolls back if the maintenance window changes before its final check. A damaged existing row keeps its ID and recorded version. If the row is missing, `--apply` returns `restored` after creating a new disposable row ID with the exact recorded version and facts. This is not a new Person identity or a new profile decision. The journal and original receipts stay intact in both cases. A repeated apply to a matching row does nothing.

The command refuses unverified journal or identity evidence. An event outside this Person stream’s committed range stops both inspection and repair with `chain_check: chain_continuity`. Preserve the source and follow the journal-failure path. Do not delete the extra row or advance the stream head to make the check pass. An individual contact or address repair checks its companion against recorded facts. If both views are missing or need repair, inspect with `--component=contact_addresses`. This selection requires recorded facts for both views from the same verified Person history. During maintenance, `--apply` changes only views that need repair and commits them together. A failed check or write leaves neither change in place. Repeat the inspection and expect `ready` before reopening. Ordinary repair leaves mismatched versions for the explicit stale-view inspection below. It refuses multiple rows for a selected view, its required companion, or the Person identifier instead of choosing one. If the companion row changes during repair, even when its readable facts still match, the transaction rolls back. Preserve the source and rerun the read-only check for a `changed` result. An address repair preserves the retained mailing-management setting and does not revive retired freeform mailing text. Use the separate identifier selection below for a missing institutional identifier. Escalate Person and account-link mismatches through the authorized identity process. The replay accepts `--events=1..2000`, bounded by four MiB of decoded data and five seconds of cooperative work. A limited or changed result requires a new controlled inspection.

Inspection and apply verify the saved operation receipt for every event in the selected Person stream within the same bounded recovery window. A valid latest receipt does not override missing earlier evidence. A missing or damaged receipt reports `failure_stage: operation_receipt` without printing an operation reference. Preserve the source and follow the journal-failure path. Do not rerun the original action or recreate its receipt. This check does not cover receipts unrelated to the selected stream. Use the journal verifier for broader receipt inventory.

If the incident spans all four supported views, inspect with `--component=all_profile_views`. Use this group only when all four have retained facts in the verified journal. A view that was never recorded is not the same as a missing projection. If the group reports `unrecorded`, use a narrower supported selection for the views that can be verified. In maintenance, the group repairs only the views that need it and keeps healthy rows untouched. An unverifiable source, incompatible version, or failed write prevents a partial recovery.

```sh
php codex sis:projections:person-profile --person=PERSON_ULID --component=all_profile_views --json
```


After reopening, verify that the authorized editor can read the original values. Use the normal correction workflow for any intentional edit. Keep the operator's approval and outcome in the deployment incident record. The repair does not append a business event.

### Restore a verified stale Person profile view

Use this option when a surviving view was rolled back to an earlier saved state.

```sh
php codex sis:projections:person-profile --person=PERSON_ULID --component=contact --restore-stale --json
```

The command checks the live row's version and readable facts against the corresponding
earlier version in the protected journal. It also verifies the full selected history and
its original receipts. A version number alone is insufficient. A higher version, an
unreadable stale row, or facts that disagree with that earlier version return
`unsupported_projection`. Preserve a matching backup and investigate those cases.

For `needs_reconciliation`, preserve the source and repeat with `--apply` during stable
maintenance. The repair retains the row ID and restores the latest recorded facts and
version. Inspect again for `ready` and open the normal editor. The same option works on
a group of supported views, where every selected row must qualify before any write commits.
The isolated PostgreSQL drill covered a stale contact row, refusal when only the version
matched, a read-only inspection, and a successful normal editor read after repair.


### Restore a missing institutional identifier

Select the existing Person by internal ULID.

```sh
php codex sis:projections:person-profile --person=PERSON_ULID --component=identifier --json
```

The command verifies the Person stream and operation receipts, checks that the current
Person fields and owner reference agree with the recorded Person, and confirms that the
recorded institutional identifier is available. For `missing_projection`, preserve the
source and repeat with `--apply` during stable maintenance. Inspect again for `ready`
and verify the ordinary Person lookup. The repair recreates the identifier row with its
recorded institutional value and version. It keeps the existing Person and account.

If a surviving identifier was rolled back, use `--component=identifier --restore-stale`.
The surviving institutional value and version must match the same earlier recorded
identity. For `needs_reconciliation`, preserve a matching backup and apply during stable
maintenance. Inspect for `ready` and verify the normal identifier lookup. This form
keeps the existing identifier row ID. The isolated PostgreSQL drill covered missing
and rolled-back rows, refusal of a competing claim, and refusal when only a version matched.

If another Person holds the identifier, the canonical fields disagree, or the surviving
identifier does not match recorded facts, follow the institutional identity reconciliation
process.


## Recover coupled registration, academic credit and billing

When the routing or decision indexes are damaged, first use [selected registration routing recovery](registration-history.md#recover-registration-and-academic-credit-routing-indexes) with the original enrollment and institutional credit references. Use [selected billed-enrollment recovery](registration-history.md#recover-a-billed-enrollment-and-its-academic-and-billing-views) when the three journals verify but their current views disagree. Inspect by original enrollment reference, preserve the source, and apply only in stable maintenance. The selected enrollment and credit rows, credit bindings and disposable term-account views rebuild together or not at all. A damaged journal, missing original receipt or unsupported linkage stops recovery. Do not treat an original retry as a new registration, charge or refund.

When only the selected waitlist view is damaged, use [section waitlist recovery](registration-history.md#recover-a-section-waitlist-view). It restores queue routing and status, not seats, charges or notifications.

## Recover an admissions intake view

Use [selected application intake recovery](admissions-workbench.md#recover-an-application-intake-view) when the current admissions record is intact but the original submission is missing from its intake view. The repair checks the selected admissions and matriculation histories and their receipts. It restores only the intake index and does not recreate answers, decisions, notices, or a student. Use [current application routing recovery](admissions-workbench.md#restore-current-application-routing) if the existing application row’s status, version, program, or entry term disagrees with protected history. This does not recreate the application or student. A wholly missing application row needs a matched restore because the journal alone does not retain all pending-request counters.

## Student lifecycle and hold recovery

Use [student activity recovery](student-activity-history.md#restore-the-current-student-activity-view) for the current flag and marker, and [registration-hold recovery](registration-history.md#restore-a-persons-registration-hold-views) for recorded core hold rows. Both require verified history and receipts. They do not repair canonical identity, infer earlier decisions or reconstruct missing office work. Use [pursuit status and cohort recovery](student-program-assignments.md#recover-a-pursuit-status-and-cohort) for a selected pursued program whose verified status, checkpoint or catalog binding disagrees with its current view. Once the selected pursuit verifies, use [primary-program designation recovery](student-program-assignments.md#recover-a-primary-program-designation) to restore its student pointer and marker without changing any pursuit. For a single leave case, use [leave-case recovery](student-activity-history.md#restore-a-recorded-leave-case-view) to recover the case and its journal-backed action evidence without reissuing its decisions or their side effects. Use [enrollment-load determination recovery](enrollment-load.md#restore-a-recorded-enrollment-load-determination) for a missing or damaged retained determination. It does not recalculate today’s load. For the current policy row instead, use [published enrollment-load policy recovery](enrollment-load.md#restore-a-published-enrollment-load-policy-view). It preserves any explicit program inheritance and does not publish new rules. Use [recorded degree-progress recovery](student-degree-progress.md#restore-a-recorded-degree-progress-view) to restore the index of one saved observation without recomputing it or repairing its source records. Use [advisor assignment recovery](academic-advising.md#restore-a-pursuits-recorded-advisor-assignments) for a selected pursuit’s missing or stale dated advisor list, not for its appointments or notes. Use [graduation case and credential recovery](graduation-and-credentials.md#restore-a-graduation-case-and-its-credential-view) for the coupled case and reporting rows. It checks the recorded pursuit closure for a conferred or later revoked credential. Use [degree requirement selection recovery](student-degree-requirements.md#restore-a-pursuits-recorded-requirement-selection) to restore the originally assigned publication, not to switch the pursuit to current requirements.

Use [transfer award route recovery](transfer-credit-history.md#restore-a-transfer-awards-journal-route) for a missing link between a verified award and its credit history. It checks the existing award and credit instead of replacing them, and refuses a competing route. If the award or credit row is damaged, use [explicit transfer fact repair](transfer-credit-history.md#restore-damaged-transfer-award-and-academic-credit-rows) instead. Use [transfer course-binding repair](transfer-credit-history.md#restore-a-transfer-course-version-binding) for a missing or incorrect link on an otherwise verified credit. Use [transfer pursuit attribution recovery](transfer-credit-history.md#restore-a-transfer-awards-pursuit-attribution) for a missing or damaged owner and reuse view, not to assign a new pursuit.

Use [institutional coursework attribution recovery](student-academic-work.md#restore-institutional-coursework-pursuit-attribution) for a missing or damaged owning-pursuit and reuse view on institutional work. It verifies the selected enrollment and academic credit, including an early-removed attempt, without recreating any academic or financial facts.

Use [institutional grade-change request recovery](academic-credit-history.md#restore-institutional-grade-change-request-views) for a credit’s missing or damaged request rows. It restores recorded outcomes and pending work without posting grades, reopening resolved requests, or retransmitting notices.

Use [class grade-certification summary recovery](academic-credit-history.md#restore-class-grade-certification-summaries) to rebuild one section’s summary index. The archive still uses verified certification records if the index is absent or damaged. Never recertify a section to restore its old summaries.

Use [institutional grade-comparison policy checkpoint recovery](academic-credit-history.md#restore-the-institutional-grade-comparison-policy-checkpoint) if a stale or missing checkpoint prevents the institutional policy or inherited section rules from loading. It does not restore section-specific working settings or recalculate grades.

Use [published grading scale recovery](academic-credit-history.md#restore-published-grading-scales-and-grade-definitions) to rebuild the institutional or one program scale and its retained grade definitions. It preserves posted grade IDs and an explicit return to institutional rules. It does not restore legacy unversioned grades or revise a published definition.

Use [institutional grade view recovery](academic-credit-history.md#restore-a-recorded-institutional-grade-view) for an otherwise verified existing credit whose recorded versioned grade, completed credits, or grade points disagree. The default repair leaves attempted credits alone. For a verified accepted correction, use [attempted-credit recovery](academic-credit-history.md#restore-attempted-credits-after-a-recorded-grade-correction). Neither mode restores an early-removed enrollment or recreates a missing academic-credit row. Use [missing posted-credit recovery](academic-credit-history.md#restore-a-missing-posted-institutional-credit) when the entire credit row is absent but its route, enrollment and grade history verify, including a no-charge enrollment.

Use [institutional posting-term recovery](academic-completion-dates.md#restore-a-recorded-institutional-posting-term) for an existing institutional credit with a recorded placement correction and a mismatched term reference or missing companion row. The original registration term, accepted grade, dates, and charges do not change.

Use [institutional awarded-course recovery](academic-credit-history.md#restore-an-institutional-awarded-course-view) for a damaged current course identity, transcript title, or publication binding on an otherwise verified existing credit. The repair recovers the accepted publication, not the newest one, and leaves the original offering and grade intact.

Use [earned CEU view recovery](earned-ceu-records.md#restore-a-recorded-earned-ceu-view) for a damaged completion award or revocation on a verified existing academic-credit route. The repair preserves a recorded zero and can restore restricted archive visibility without reinstating an early-removed attempt.

If an archived CEU or registered-credit correction receipt fails to open because the original
academic route or offering link is missing, inspect the [paired routing indexes](registration-history.md#recover-registration-and-academic-credit-routing-indexes)
using the removed enrollment and its original academic credit. After a verified repair, reopen the
same correction reference from the original attempt and compare the correction history. If a source
operation receipt fails verification, preserve the affected journal evidence for investigation.
Reopen the existing correction once the source verifies.

Use [missing ungraded-credit recovery](academic-credit-history.md#restore-a-missing-ungraded-institutional-credit) when an active credit is absent before first grading and the original registration and journal route verify.

Use [withdrawn-credit recovery](academic-credit-history.md#restore-a-missing-withdrawn-credit-with-an-unknown-grade) for a missing late-withdrawal credit with a recorded unknown grade. This path checks the original paired withdrawal decisions.

Use [unversioned institutional grade recovery](academic-credit-history.md#restore-a-recorded-grade-with-an-unversioned-definition) when a protected grade decision and the retained legacy definition agree. Recoveries of a missing or changed shared grade definition still require separately verified source evidence.

Use [ungraded credit view recovery](academic-credit-history.md#restore-an-existing-ungraded-institutional-credit-view) when the academic credit row exists and shows grade fields that conflict with its verified ungraded history.

Use [grade-change approval policy recovery](academic-credit-history.md#restore-the-recorded-grade-change-approval-policy) to restore the last journaled mode and revision. If no policy change is recorded, use a matched backup and institutional change records to establish the earlier setting.

## Grading recovery bundle

| What needs recovery | Operator procedure |
| --- | --- |
| Grade-change approval setting or request list | [Approval policy](academic-credit-history.md#restore-the-recorded-grade-change-approval-policy) or [request views](academic-credit-history.md#restore-institutional-grade-change-request-views) |
| Published grading scale, comparison policy or certification history | [Grading scales](academic-credit-history.md#restore-published-grading-scales-and-grade-definitions), [comparison policy checkpoint](academic-credit-history.md#restore-the-institutional-grade-comparison-policy-checkpoint), or [certification summaries](academic-credit-history.md#restore-class-grade-certification-summaries) |
| Posted grade, attempted credits or an ungraded view | [Institutional grade view](academic-credit-history.md#restore-a-recorded-institutional-grade-view), [attempted credits](academic-credit-history.md#restore-attempted-credits-after-a-recorded-grade-correction), or [ungraded view](academic-credit-history.md#restore-an-existing-ungraded-institutional-credit-view) |
| Missing institutional credit | [Posted credit](academic-credit-history.md#restore-a-missing-posted-institutional-credit), [active ungraded credit](academic-credit-history.md#restore-a-missing-ungraded-institutional-credit), or [late withdrawal with an unknown grade](academic-credit-history.md#restore-a-missing-withdrawn-credit-with-an-unknown-grade) |
| Awarded-course, posting term, ownership or CEU view | [Awarded course](academic-credit-history.md#restore-an-institutional-awarded-course-view), [posting term](academic-completion-dates.md#restore-a-recorded-institutional-posting-term), [pursuit attribution](student-academic-work.md#restore-institutional-coursework-pursuit-attribution), or [earned CEU view](earned-ceu-records.md#restore-a-recorded-earned-ceu-view) |

Working gradebook scores, attendance and calculation drafts require a [separate comparison before cutover](encrypted-backups.md#verify-working-marks-before-cutover). On the isolated copy, compare the section’s working assignments, scores, calculation setup, and latest verified posted grades before approving the recovered copy. Pre-journal policy settings also require the institution’s backup and change records.

The combined isolated PostgreSQL run passed **18 tests with 312 assertions**. The approval-policy case covered a pre-journal revision, read-only inspection, refusal on a missing earlier receipt, repair of a changed or missing settings row, and rollback of policy publication when its required audit failed. The focused local suite passed **36 tests with 305 assertions**.

## Graduate registration recovery bundle

Use [graduate checkpoint recovery](graduate-course-registration.md#restore-graduate-registration-checkpoints) for the institutional policy or a pursuit’s approvals. Qualification exercises both counters together, including a later revocation and the original receipt for an accepted registration.

## Drop policy recovery bundle

Use [published drop policy recovery](registration-history.md#restore-published-term-and-section-drop-policies) for the affected term or section. Verify each recovered scope and review the effective policy through the ordinary registrar workflow.

## Prerequisite permission recovery

Use the [prerequisite permission and revocation procedure](registration-history.md#restore-prerequisite-permission-and-revocation-views) for the original permission stream. Recovery verifies the student, pursuit, and section before restoring the latest decision.

## Student aid assessment recovery

Use [SAP assessment and outcome recovery](sap-outcomes-and-notices.md#restore-student-sap-assessment-and-outcome-views) for the selected student decision. Outcome recovery checks the exact assessment used and restores recorded notice status. Use [SAP policy and schedule recovery](sap-policy-schedules-and-progression.md#restore-a-published-sap-policy-or-program-schedule) for a missing or damaged publication view.

## Standing policy and pursuit recovery

Use [standing proposal policy checkpoint recovery](academic-standing.md#restore-the-standing-proposal-policy-checkpoint) for the institutional policy or the [standing view repair](academic-standing.md#recover-a-standing-view-for-one-pursuit) for one pursuit. Each verifies every original operation receipt in its selected journal.

## Service fee and account checkout recovery

Use the original service fee ULID to restore an assessed fee's routing and current application view. Use the original account payment ULID to restore the checkout context for an owner or authorized payer payment.

~~~sh
php codex sis:projections:fee-payment --fee=FEE_ULID --json
php codex sis:projections:fee-payment --checkout=PAYMENT_ULID --json
~~~

Run one scope at a time. For `needs_reconciliation`, preserve a matched backup, drain writers and repeat with `--apply` during maintenance. Reinspect for `ready`. Confirm the fee's current due amount and application in the authorized staff view, or confirm the checkout's retained payment status in the authorized account view. Follow the protected evidence procedure above for `not_verified`.

Fee recovery replays the fee's decisions and verifies their original receipts. Checkout recovery verifies the recorded checkout, its receipt, the matching retained payment row, and the original payer grant when applicable. A later payer link rotation remains in effect. For fee policies, retained payment rows or receipt delivery, use [retained finance record recovery](#recover-a-fee-policy-retained-payment-or-receipt-delivery-record). This repair preserves the original fee application, account postings and paid status without contacting the payment provider.

Isolated PostgreSQL covered an applied transcript fee, a paid payer checkout after link rotation, read-only inspection, missing-receipt and mismatched-payment refusals, and exact restoration without changes to downstream payment or accounting records.

## Recover a fee policy, retained payment, or receipt delivery record

Select one policy purpose, one original payment ULID, or one receipt. If the receipt row is missing and its ULID is unavailable, select it by payment and recipient role.

~~~sh
php codex sis:recovery:finance-record --policy=transcript --json
php codex sis:recovery:finance-record --payment=PAYMENT_ULID --json
php codex sis:recovery:finance-record --receipt=RECEIPT_ULID --json
php codex sis:recovery:finance-record --payment=PAYMENT_ULID --recipient=payer --json
~~~

The policy purposes are `application` and `transcript`. The recipient roles are `student` and `payer`. A payment scope restores the retained payment row, including its saved gateway binding and status. Use the [checkout command](#service-fee-and-account-checkout-recovery) separately if the checkout context also needs repair.

For `needs_reconciliation`, preserve the database and matching key, stop payment and receipt workers, drain other writers, and rerun the same command with `--apply` during maintenance. Reinspect for `ready` and confirm the applicable policy, payment, or delivery status in the authorized view. The command never contacts a provider or sends mail. A restored in-flight receipt retains its attempt and lease. When its lease expires, the worker moves it to uncertain for staff review. A restored uncertain receipt still requires reviewed authorization to resend.

The migration adds encrypted recovery copies for new writes. After migration, each successful insert or update of a covered record saves its current copy in the same database transaction. Existing records get a copy on their next successful write. The copies and their encryption key are required backup material. `no_recovery_copy` means the command has no authenticated source for the selected record. Use a verified matching database backup on an isolated host and reconcile any payment or delivery activity after that snapshot before cutover. Follow the evidence procedure above for `not_verified`. Never use a copy from a different point in time to roll back a single payment or delivery record.

Isolated PostgreSQL passed four finance recovery tests with 82 assertions. The retained-record case restored a later fee policy, a paid checkout row and an uncertain receipt. It also refused a copy bound to a different record and verified that the mail worker did not retry the restored uncertain delivery.

## Restore settlement and general ledger journal views

Inspect one original settlement or journal ULID. When an associated manual journal and its settlement view both need repair, restore the journal view first.

~~~sh
php codex sis:projections:settlement-journal --settlement=SETTLEMENT_ULID --json
php codex sis:projections:settlement-journal --journal=JOURNAL_ULID --json
~~~

For `needs_reconciliation`, preserve a matched backup, stop finance workers, drain writers, and repeat the same command with `--apply` during maintenance. Reinspect for `ready` and check the settlement detail or rerun the affected general ledger report. Follow the protected evidence procedure above for `not_verified`. If the bounded replay returns `limited`, use a verified isolated restore for the affected scope or rerun within the supported `--events=1..2000` allowance.

Settlement recovery verifies accepted decisions, original receipts, and the linked journals or manual allocations. It restores the latest state, including a later offset or release. Journal recovery restores the report header from the original posting after checking the protected journal, any reversal, original receipts, and the referenced chart accounts. These repairs preserve the recorded postings and do not contact a processor. Statement certification, the general ledger book, period and movement indexes, and actual external settlement each have separate evidence requirements.

Five related finance recovery tests passed on isolated PostgreSQL with 73 assertions. The new cases covered a missing journal header, a corrected settlement, release of a manual journal association, reversal, refusal for a missing original receipt, and restoration of the original general ledger report fingerprint.

## Restore ledger books and accounting period indexes

Inspect one currency book or one original accounting period ULID. Repair the book and any damaged [journal headers](#restore-settlement-and-general-ledger-journal-views) before repairing the period.

~~~sh
php codex sis:projections:ledger-indexes --book=USD --json
php codex sis:projections:ledger-indexes --period=PERIOD_ULID --json
~~~

A period inspection verifies the book publication, journal sources, and period decisions. It reconstructs the recorded movement order, cumulative digest, and receivable net. With `--apply` during maintenance, it restores the period and movement rows in one transaction. A previously closed period stays closed. Existing movement rows keep their identity when their original event uniquely identifies them. A missing movement gets a new deterministic index ID and retains the original journal event, ordinal, and source linkage.

For `needs_reconciliation`, preserve a matched backup, stop finance workers, drain writers, and repeat with `--apply` during maintenance. Reinspect for `ready` and run the normal accounting-period reconciliation. Unexplained rows and competing routes require source investigation. For `limited`, use the bounded `--events=1..2000` allowance or continue on a verified isolated restore.

## Verify a retained statement certification

~~~sh
php codex sis:projections:ledger-indexes --certification=CERTIFICATION_ULID --json
~~~

The certification screen reads the protected decisions directly. The check verifies their history and original operation receipts after the working inventory has been removed. `ready` confirms retained history, including a later reopening. The certification screen reports current source status separately. If the certified settlement or journal view is damaged, repair that view through [settlement and journal recovery](#restore-settlement-and-general-ledger-journal-views). If the certification evidence fails, use the verified matching backup procedure. Applying repair to a certification is unavailable because the screen has no independent projection.

Isolated PostgreSQL passed five related recovery tests with 49 assertions. The new cases covered restoration and normal reconciliation of a closed period, a missing movement, refusal for a missing receipt, and certification verification after working inventory removal.

## Payment plan and request recovery

Use [payment plan recovery](payment-plans.md#restore-a-student-payment-plan-and-request-view) for the selected student account. The repair checks the recorded request and plan together, including an accepted request’s original activation.

## Recovery coverage and remaining work

A completed row here means the stated repair exists and has selected fictional qualification. It does not mean every projection in that domain is reconstructible, or that the institution has approved cutover.

| Domain | Delivered recovery | Still open |
| --- | --- | --- |
| Person and sign-in | Selected profile views, missing and verified stale institutional identifiers, identity and account-link diagnosis, verified missing owner link and canonical Person repairs, directory workflow receipt checks | Damaged existing identifier rows, competing ownership and original private artifact recovery beyond the documented restore paths |
| Admissions | Selected original intake index, [current application rows, counters, and matriculation routing](admissions-workbench.md#restore-current-application-routing), [offer verification and original and revised answer artifacts](application-submission-history.md#verify-offers-and-restore-submitted-answer-revision-headers), [pending and cancelled answer correction requests and recovery copies](application-submission-history.md#restore-pending-and-cancelled-answer-correction-requests), [withdrawal requests, receipts, and verified recovery copies](admissions-decisions.md#restore-application-withdrawal-requests-and-receipts), [applicant correction follow-ups, receipts, and recovery copies](admissions-workbench.md#restore-applicant-correction-follow-ups-and-receipts), [original matriculation rows, recorded entry terms across verified pursuits, coupled lifecycle state, cohort bindings, and recorded cohort-change receipts across verified pursuits](admissions-workbench.md#restore-missing-matriculation-student-and-pursuit-rows), [coupled application routing and answer recovery](admissions-workbench.md#restore-application-routing-and-submitted-answers-together), [submitted-answer copies and mixed damage](admissions-workbench.md#recover-submitted-answers-with-mixed-damage), [coupled application, matriculation, and selected independent pursuit recovery](admissions-workbench.md#restore-application-and-matriculation-together), [audit-verified casework and checklist recovery, including combined revision and copy repair](admissions-workbench.md#restore-casework-and-checklist-routing), and [application or pursuit recovery by original pursuit ULID](admissions-workbench.md#recover-matriculation-by-original-pursuit-ulid) | Missing applications without a checkpoint, missing independent pursuits without a known original ID or verified assignment evidence or replacement chains that exceed recovery bounds, answer artifacts, working requests, or casework without a readable copy, and original document custody |
| Registration and academic records | Selected enrollment and credit routing, transfer award routing, award/credit rows, course-version links and pursuit attribution, [external transfer correction receipts](transfer-credit-history.md#restore-external-transfer-correction-receipts), institutional coursework attribution, grade-change request views and recorded approval policy, grade-certification summaries, the institutional grade-comparison policy checkpoint, published institutional and program grading scales, recorded institutional grade views, missing posted, ungraded and withdrawn credits, corrected awarded units, posting terms, awarded-course bindings and earned CEU views, billed views, holds, waitlists, graduate policy and approval checkpoints, term and section drop policies, prerequisite permission and revocation views, academic-date reporting, [retained course versions and published reporting text](course-publication.md#restore-retained-course-versions-and-published-reporting-text), [retained section versions, classifications and offering selection](section-publication.md#restore-retained-section-publications-and-offering-selection), [published section meeting plans](academic-advising.md#restore-booking-policy-and-published-class-meeting-views) | Section-wide ambiguity, pre-journal approval settings, gradebook working data, transfer corrections recorded before receipt capture, other transfer companion indexes and teaching projections |
| Student lifecycle and progress | Activity flag/marker, [missing independent pursuits, entry terms, status, verified graduation closures, cohort, and action receipts](student-program-assignments.md#recover-a-pursuit-status-and-cohort), primary designation, recorded leave cases, retained enrollment-load determinations and policy views, retained degree-progress observations, advisor assignments, [appointment and check-in rows and routing](academic-advising.md#restore-advising-appointments-and-check-in-routing), [availability window and series rows and routing](academic-advising.md#restore-individual-and-recurring-advising-availability), [booking policy revisions and routing](academic-advising.md#restore-booking-policy-and-published-class-meeting-views), degree requirement selections, [course group and requirements publication pointers](degree-audit-builder.md#restore-course-group-and-degree-requirements-publication-pointers), standing view and proposal policy checkpoint, [retained program releases and cohort views](program-publication.md#restore-retained-program-releases-and-cohort-views), selected curriculum, graduation cases and credential reporting | Unrecorded leave artifacts, advising records with no readable copy and remaining advising operations, other progress projections and original credential artifacts |
| Student finance and aid | Selected account and billed-enrollment views, student SAP policy, schedule, assessment and outcome views, [payment plan templates, schedule defaults](payment-plans.md#restore-a-published-payment-plan-template-or-schedule-assignment), student payment plans and requests, [service fee and account checkout views](#service-fee-and-account-checkout-recovery), [fee policies, retained payments and receipt delivery](#recover-a-fee-policy-retained-payment-or-receipt-delivery-record), [settlement decisions and general ledger journal views](#restore-settlement-and-general-ledger-journal-views), [ledger books and period movements](#restore-ledger-books-and-accounting-period-indexes), [statement certification verification](#verify-a-retained-statement-certification), [standard attendance budgets and student estimates](cost-of-attendance.md#restore-standard-budgets-and-student-estimates), [institutional grant funds and award packages](institutional-financial-aid.md#restore-institutional-grant-funds-and-award-packages), [general eligibility cases and ISIR applications](federal-aid-eligibility.md#restore-general-eligibility-and-isir-views), receipt and source diagnostics | Remaining non-Pell aid views, and reconciliation of actual external settlement |
| Deployment and incident handling | Encrypted isolated restore, restore drills and two-checkpoint cutover comparison; read-only cross-area triage without logs; per-stream containment without maintenance or a reinstall | Institution-led end-to-end cutoff, reconciliation, promotion and worker resumption |


For admissions request repairs, include the original request saves and resolution evidence
when checking a matched backup. Ordinary follow-up, withdrawal and answer-correction
recovery verifies the relevant resolution before restoring a cancelled, declined or closed
working request. Follow-up batches check verified resolved requests before pending claims
in the same area. See [follow-up recovery](admissions-workbench.md#recover-several-admissions-follow-ups-together),
[withdrawal recovery](admissions-decisions.md#recover-several-withdrawal-requests-together)
and [answer-correction recovery](application-submission-history.md#restore-several-live-answer-correction-requests-together).

For admissions, use a matched backup when the original document bytes, a required application
counter checkpoint, or the original encrypted working record is unavailable. Use institutional
reconciliation for competing identities, unverified journal evidence, and pursuit chains beyond
the supported replay allowance. A current workflow view cannot establish an absent original fact.

Keep Pell and optional workforce/peripheral qualification separate from the student release scope. Protected journal or receipt damage in any domain uses the isolated restore and institutional reconciliation path, not an in-place history rewrite.

## Qualify an isolated restore and reopen deliberately

1. Restore a matched database, original application key, complete original event keyring and required private files **into isolation**. Use the [encrypted restore procedure](encrypted-backups.md#restore-and-qualify-an-isolated-copy) where applicable. Check copied connection settings before booting. Keep users, payment systems, messaging, Moodle and queue consumers disconnected.
2. Compare the original independent checkpoint when one exists. Verify selected streams, receipts, supported projections and private artifacts. If there is no prior checkpoint, record what cannot independently be established. Do not create a new checkpoint and present it as evidence of the original state.
3. Account for accepted decisions after the recovery point before replacing any production data. Reconcile coupled records such as enrollment, academic credit, charges and reversals with the affected offices. Review uncertain external actions against provider evidence without sending, paying, refunding or granting access again.
4. On the isolated copy, verify the impacted workflow with a scoped test account. Include an ordinary follow-up action only when it has no real external effect and can be discarded with the test copy. Check that unrelated records, duties, and protected evidence remain intact. Record the outcome, cutoff, known gaps, and proposed cutover or rollback.
5. Compare the backup checkpoint and the separately captured proposed boundary with the [two-checkpoint cutover check](history-checkpoint-recovery.md#compare-the-proposed-cutover-boundary). A backup that matches its own checkpoint but misses the proposed cutoff stays isolated. Require deployment and domain owner approval for a separate cutover. Resume access and worker processing deliberately from their approved checkpoints. Preserve the incident evidence after reopening and recheck the impacted workflow.

## Qualification scope

The December 30, 2026 qualification (`HistoryRecoveryQualificationTest`, `HistoryRecoveryCommandTest`, `history-containment.spec.cjs`) used fictional SQLite records with application logging switched off. A damaged Person contact view stopped the contact editor while triage reported `healthy_journal`; the selected Person repair restored the view and an ordinary edit. A damaged interior event in one student account was classified `isolated` and contained: its writes were refused while another account, a new registration and the same person's contact edit all worked, release was refused until the original event was restored, and a normal write then succeeded. Removing a key identifier from the keyring was classified `shared_key` and named only that identifier; restoring it returned `healthy_journal`. Damage in two areas was `shared`, and triage resumed from its protected cursor one stream at a time. This is fictional qualification, not institution-led acceptance.

The focused fictional Person test exercises two branches with unchanged keys and database writes prohibited. A damaged contact view produces a contact issue while the selected journal still verifies. Corrupting an authoritative event then produces a journal failure rather than another projection issue. Separate financial projection and checkpoint tests exercise existing repair and comparison primitives. The [native restore drill](encrypted-backups.md#bounds-and-qualification) exercises the PostgreSQL restore and the journal gate on fictional data. It is not institution-led acceptance or evidence of traffic switching and worker resumption for every domain.

An encrypted SQLite restore exercise recovered a fictional archived-mark attribution and legacy restriction verification. It reopened both original receipts using the restored keys and verified an accepted retry against the original proof. A second mark and restriction stayed pending. Comparing the restored records confirmed that the academic credit, enrollment, financial facts and protected journal were preserved.

The same restore exercise recovered a cancelled self-booked appointment. The original booking and cancellation receipts reopened, an exact booking retry returned the original acceptance, and the selected appointment retained both changes in order.
