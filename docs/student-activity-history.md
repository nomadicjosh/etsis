# Student activity decisions

Implemented 2026-11-09. This slice protects the student's active/inactive status. [Initial matriculation](student-matriculation.md) now records genuine activation and first-program creation. Activity decisions remain separate from academic standing, retained load and other lifecycle decisions. The hiatus case lifecycle now has its own shared-journal history, described below. [Program closure and reopening](student-program-status-history.md) and [primary-program selections](student-primary-program-history.md) now have separate protected histories. Apply the [event-sourcing architecture](event-sourcing-architecture.md) when extending those paths.

## Registrar workflow

Open **Students → a student → Change student activity**. Choose active or inactive, an effective date no later than today, and a reason. Review shows the previously known status on that date, the current status before the decision, and the resulting current status. Confirming records the decision; reviewing alone changes nothing. A review expires after 20 minutes and must be repeated if the student record or activity stream changes.

Use **Activity history** for a paginated, curated timeline in recording order. Effective dates determine when statuses apply. The screen excludes freeform reasons, actor identifiers, case notes and raw event envelopes. Both history and activity commands require `sis:registration:manage`; ownership and `sis:student:read` alone do not grant access. Existing route authentication, CSRF, private/no-store responses and debug suppression apply.

An activity decision does not drop courses, change program assignments, alter charges, revoke sign-in or change employment. Hiatus and return workflows still review their connected effects separately, then record any chosen activity change through this same ledger in their existing transaction. Their original encrypted case/action receipts remain intact; new case decisions also have the canonical history described below. A retry returns the original accepted result and does not restore an earlier current status.

## Effective dates and observations

For example, a July 1 deactivation followed by an August 5 activation leaves the student active today. Recording a July 20 deactivation later preserves the August 5 activation. Review explicitly shows when a later effective decision continues to control today's status. For two decisions on the same effective date, the later recorded decision takes precedence; both facts remain.

The first accepted activity decision on a record without a stream first records **StudentActivityWasObserved**, identifying the current student/person relationship and observed status. It records what is seen now, with earlier history explicitly unknown. Reads, previews and the migration do not fabricate activity events. Newly confirmed matriculations instead start with **StudentActivityWasStarted**, a genuine activation on confirmation; they do not need an observation before their next activity decision. An observation is a fallback, not an invented activation that overrides a genuine backdated decision. Dates earlier than the first observation/decision remain unknown unless an authorized, now-attributed decision explicitly establishes a status for that period.

**StudentActivityWasDecided** retains the new status, business date, preceding recorded decision, and registrar/hiatus/return source with a case reference where applicable. Protected event context retains the trusted actor, reason, correlation and recording/effective times. Reasons stay encrypted in the journal; they are not copied into general audit metadata or ordinary reports.

Hiatus deactivation and return reactivation must actually produce their reviewed target current status. If a later effective activity decision prevents that result, the entire case/drop transaction rolls back. Staff can review the activity timeline, record the case without an activity change, or use the separate activity review. Case receipts must not claim deactivation/reactivation while the projected current status says otherwise.

## Recover an activity decision and its history

The activity editor keeps the exact active/inactive choice, effective date and private reason through **Revise decision**, history visits and failed reads/reviews. **Refresh student activity source** checks the current student/person, record revision and curated activity position without replacing that draft. A definite review or confirmation refusal requires this refresh before another review. Associated errors identify an invalid/future date or missing/oversized reason. A backdated review explains when a later effective decision still controls today's status.

An uncertain **Confirm activity decision** retains one original reviewed token. **Retry original request** sends that same command; fields, revision actions, ordinary exits and new reviews stay locked until the outcome is known. A received result appears under **Accepted activity decision**, separate from **Current student activity**. Failed current reads retain the accepted result and offer **Retry activity source**, which performs only reads. Returning from history rereads current activity. **Record another activity decision** starts a separate proposal; an old receipt never restores an earlier status or repeats academic/financial work.

Public review/receipt/history responses identify their authorized student and canonical person; the review also identifies the original operation, and history metadata states the current activity version. These are presentation bindings, not new journal facts or receipt storage. Existing protected tokens, actor/version checks, event payloads and writer transactions remain unchanged. Current read metadata describes today even when a continuation page retains an earlier history cutoff.

**Activity history** shows ten curated decisions per page. Previous/Next/Refresh retain the accepted page after a temporary failure; **Retry activity page** repeats the exact failed cursor. Returns between the draft/accepted result and history retain the accepted continuation position in page memory. **First activity page** deliberately starts current discovery, including after an expired/unavailable cursor. A browse stops at fifty pages with an explanation. History contains statuses, business dates, recording times and source labels, with no protected reasons, actor identifiers or raw event envelopes.

The history read rechecks the selected student, linked person and registrar authority after its required audit. The saved-decision lookup verifies the original outcome and its protected receipt after audit. An exact confirmation retry verifies the original receipt without recording another audit entry. A new confirmation rolls back if the audit changes authority, damages the proof, or takes the review past expiry. The fictional rollback drill passed on SQLite, PostgreSQL and MariaDB.

Denied, malformed or mismatched source/review/result/history data clears the private activity pane and directory-privacy context. Closed, detached or superseded replies and retired input controls cannot repopulate it or submit another decision. Reasons, proofs and cursors stay outside browser storage. The [connected recovery bundle](student-browser-qualification.md#registrar-activity-decision-and-history-recovery-completion-bundle) qualifies genuine inactive/active/backdated decisions, frozen history, lost replies, actual duty loss and later billed registration while preserving original student/work/charge facts. Program-status and primary-selection browser recovery, institution-led policy/retention, broader native recovery/contention and independent manual acceptance remain open.

## Storage and verification

Run the normal migration process for `20261109000006_CreateSisStudentActivity.php`. It creates only `sis_student_activity`, a current-projection checkpoint keyed by student ULID. It neither converts working data nor creates another event table. All activity facts use the existing protected `sis_history_events`, shared stream heads and operation receipts. No existing event bytes or case receipts are rewritten. The new migration compiles with the framework's MySQL, PostgreSQL, SQLite, SQL Server and Oracle compilers; runtime integration checks use isolated SQLite fixtures.

For students with recorded activity history, etsis checks that the current active/inactive status agrees with the status determined by their recorded decisions and effective dates. It also checks that the saved history checkpoint matches those decisions. For example, if the history says the student is inactive but the current student row says active, the records disagree. This disagreement is what “drift” means.

If that happens while opening the student's record, checking a registration, or reviewing a hiatus or return, etsis stops that request and reports an error. This prevents staff or students from continuing with an unreliable status. The mismatch needs investigation; simply opening a record does not automatically change either the current status or its history. Registration holds and other eligibility rules still apply independently.

Internally, `StudentActivity` processes the history in bounded pages and keeps only the state needed to determine the applicable status. This limits memory use as the history grows.

Authorized commands acquire the student lock, recheck permission, validate the reviewed stream version and append/project/audit atomically. Actor/student/purpose-bound authenticated encrypted review tokens stay in memory in the browser. Exact retries resolve the original accepted outcome, even after a later decision, without appending or projecting again. Historically backdated changes that leave today's flag unchanged still advance the checkpoint; projection writes do not depend on database-specific affected-row semantics for unchanged flags.

Fictional tests cover effective-date replay, same-day ordering, unknown earlier periods, stale and expired reviews, exact retries after later changes, authorization, token binding/tampering, private timeline pages, projection/checkpoint drift, and atomic rollback including a conflicting hiatus/drop plan. Isolated route/browser checks exercise the new UI, CSRF, private responses and accessibility. These checks do not establish legal compliance, full student reconstruction, recorded-time as-of reporting or operational projection rebuild/swap tooling. Future scheduled activity changes, explicit decision revocation/retiming and the remaining student/admissions streams are separate stages.

## Hiatus cases and returns

Completed 2026-11-17. **Students → Hiatus history → Record a hiatus** keeps the existing details, review and confirmation flow. Staff select the eligible course changes and whether to make the student inactive. **Review return / readmission** closes the case before the return date and offers explicit reactivation. These two guided reviews expire after 20 minutes, belong to the reviewing staff member and must still match the current student, case and academic context. Changing details retains entered comments and selected actions, subject to current eligibility. Confirmation rechecks the review after waiting for locks and before completing the transaction.

Creation, end-date changes, voiding and return decisions now append to one `hiatus_case` stream per case in the existing protected `sis_history_events`. Each decision retains the case/student identity, type, dates, preceding decision, operation, expected version and result. Protected context retains the reason, actor and business date; the payload also freezes confirmation time. Guided course changes reference their actual drop receipts. The activity, enrollment, academic-credit and financial ledgers remain responsible for their own facts; the case records their reviewed outcomes without repeating those actions during replay.

The case event, current case/checkpoint, encrypted action evidence, audit and chosen activity/course/charge changes commit together. A failure or newly expired review rolls back the whole confirmation. Exact accepted retries return the original result, including after a later amendment, return or void; they do not restore earlier activity, reenroll a student or repeat a charge reversal. A retry cannot change the accepted request or actor. A return keeps holds and earlier enrollments/charges intact, and neither workflow changes login or employment. Voiding a case preserves its history and does not undo its academic or financial effects; any correction to those facts uses its own authorized workflow.

Opening a selected case verifies its latest protected definition and checkpoint, then verifies the initial comment evidence through bounded replay. Its paginated amendment history verifies the displayed action evidence against the same journal. The screen labels verified decisions separately from **Earlier case evidence**. The case list remains a bounded projection query; it does not replay every listed case. Full selected-case replay is limited to 1,000 events, with at most 50 action receipts retained for a displayed page. A case at the decision limit requires operator review before another append. Disagreement between saved case/evidence and its recorded decisions stops the request without silently repairing either source.

Migration `20261117000013_AddSisHiatusHistoryPosition` adds only a nullable `history_position` column to `sis_student_hiatuses`. It does not create another event table, rewrite existing receipts, backfill events or convert earlier evidence into asserted decisions. An older case without a stream remains explicitly untracked. Its first genuine subsequent change records what is observed now, with earlier history unknown, followed by that actual decision. Earlier encrypted artifacts remain available under the existing registrar-only access and retention boundaries. For newly recorded decisions, the case facts and encrypted action-evidence input can be reconstructed from the journal without repeating business side effects; use the scoped recovery command below when the saved view disagrees with the verified journal.

Fictional tests cover creation, amendment, void and return replay; original retries after later changes; older observations and preserved evidence; actor/review binding and expiry; case/checkpoint/evidence disagreement; and rollback across activity, enrollment, credit and finance. Hiatus previews now use each attempt's retained grading definition with one shared replay budget, matching the eventual drop after current grading-scale edits. Actual-provider HTTP checks cover CSRF, private/no-store responses, unauthorized reads and the connected start/return workflow. Lightweight interface checks cover revised selections, proof transport, interrupted retries and text-only private comments. Five supported SQL dialect compilers verify the nullable migration; this is not a claim of runtime acceptance on every PDO driver or formal compliance.

## Recover a withdrawal or return decision

After an uncertain confirmation, use **Retry original academic decision** to send the same original instruction. The case/return operation, review proof, revision, private reason, course selections and explicit activity choice remain fixed in page memory. **Change details** and the eligible activity/course controls stay locked while the result is uncertain. Originally unavailable course choices remain unavailable. A definite refusal disables that confirmation; use **Change details** or **Change return details** to preserve the draft and obtain a fresh review of current eligibility and holds.

**Check saved case** and **Check saved return** remain available to read an accepted result. If no result exists, the current review and its private draft remain available; the lookup does not start another case or discard the original operation. Denied reads or confirmations clear private context with a focused notice. Closing or replacing the drawer ignores late replies. If details change while a review loads, the changed draft requires another review. Instructions and proofs never go into browser storage.

Return confirmation and recovery recheck the exact case, canonical person and protected return proof after audit. A new return also verifies its accompanying reactivation when one was requested. The fictional recovery drill refused damaged proof and rolled back the new return and reactivation together on SQLite, PostgreSQL and MariaDB. An exact retry reads the original decision without changing current activity or the later case.

The [connected withdrawal/readmission bundle](student-browser-qualification.md#withdrawal-readmission-and-hold-clearance-bundle) qualifies actual owner registration, delegated-office hold placement, reviewed late withdrawal, explicit return, separate hold clearance and one new registration. The original W attempt and charge remain intact; a return does not restore it or clear the hold. Original accepted withdrawal/return retries preserve the later active status, new attempt and added charge. A separate leave case keeps an existing course registered, refuses an intervening-hold review and revoked registrar authority, then completes a fresh authorized return. Wider backdated correction policies, removed-attempt resolution, cross-domain recovery and institution-led acceptance remain open.

## Restore the current student activity view

Use the internal student ULID to inspect a missing activity marker or a current active flag that disagrees with protected history.

```sh
php codex sis:projections:student-activity --student=STUDENT_ULID --json
```

Inspection writes nothing. After preserving evidence and draining writers, use `--apply` during maintenance and reinspect for `ready`. The repair authenticates the complete selected activity stream and its referenced receipts, then restores the marker and current flag in one transaction. Replay retains the existing effective-date ordering, so restoring the current flag does not mean applying the last recorded event out of order. A student with no recorded history remains `unrecorded`.

Check the normal authorized activity reader after reopening. Existing decisions, the person link, academic pursuits, enrollments, hiatus cases and billing are not changed. If the protected journal or a receipt cannot be verified, preserve the source and use the [emergency recovery runbook](emergency-history-recovery.md). This is not a repair for the canonical student row itself or a way to fabricate earlier activity.


## Restore a recorded leave-case view

Use the internal **case** ULID, not a student, Person or return-operation ULID. Inspect the case before making any changes.

```sh
php codex sis:projections:hiatus --case=CASE_ULID --json
```

If the status is `needs_reconciliation`, preserve a snapshot and follow the [emergency runbook](emergency-history-recovery.md). Drain web, worker and administrative writers, then run the same command with `--apply` during a stable maintenance window. Reinspect for `ready`. After reopening, have an authorized registrar verify the case, its dated history and the accepted return if one exists.

The tool checks the protected stream, every original operation receipt and the case's student binding. It restores only the current case row, its checkpoint and reconstructible encrypted action evidence. Working action rows and older legacy artifacts remain untouched. An unrecorded case stays `unrecorded`. A legacy observation does not authenticate the earlier actions, and the tool cannot recreate missing legacy evidence. Conflicting ownership, an overlapping recorded case view, an unverified receipt or an exhausted replay budget stops repair. A `ready` result is not a verification of older legacy artifacts or of other domains.

A repair never repeats withdrawals, readmissions, course drops, activity changes, financial reviews or billing. If any of those views are damaged as well, verify them independently. Do not submit a replacement decision to repair a projection.

Isolated PostgreSQL qualification passed three leave-case and companion activity tests with 40 assertions. It covered server-enforced read-only inspection, refusal without a verified receipt, transactional rollback after a failed action insert, a safe return retry, a subsequent authorized correction and unchanged legacy evidence. The actual console was also tested against fictional records.

## Find an activity decision

Keep the reference shown at review. After a lost response, choose **Check saved activity decision**. After leaving the page, use **Find activity receipt** from **Activity history** or **Change student activity**. The original registrar needs current student read and registration management access. The receipt separates the requested status, the outcome at acceptance and the current record. A later reactivation remains in force. Use **Resume activity draft** to return to unfinished work.
