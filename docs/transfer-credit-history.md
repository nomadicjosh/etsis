# Transfer credit and retained award decisions

The shared [academic-details review](transfer-academic-periods.md) records or corrects the local posting term and the sending institution's instructional start and actual completion in this same transfer-credit stream. It preserves original award identity, prior date facts and receipts without changing awarded credits or grade. **Academic history** is curated and paged separately from credit/grade correction receipts. Retained source chronology supports the selected repeat policy; unknown periods are never filled from today's calendar.

New transfer awards, reasoned credit/grade amendments, voids and reinstatements now use the existing **`sis_history_events`** journal. `TransferCredit` owns one stream per award ULID, retaining the linked credit ULID throughout its lifetime. Current academic-credit and award rows are projections of recorded decisions. This extends [institutional credit history](academic-credit-history.md); it does not introduce another event store.

## Registrar workflow

Posted awards keep correction and course/academic-details review actions above the current award values. **More** groups **Correction history**, **Course definition history**, **Academic history** and **Void this award**. A void still requires its reason, proposed-outcome review and explicit confirmation. A voided award offers **Reinstate this award** directly. These controls use the retained award context and do not change catalog equivalencies.

Each history page checks the student, award and requested position. **Retry transfer history page** reopens the same position after a temporary interruption. A mismatch clears the private view. Correction comparisons show the values immediately before and after that decision, even when later decisions changed the award again. The course and academic histories omit private correction reasons.

Use **Transfers → Equivalencies → Review award** or the connected award action on a student's transcript. Initial award entry reviews the equivalency, sending institution, completion date, received grade rank and posting term, and requires an explicitly selected [accepted course publication](transfer-course-publications.md). Preparation supplies a confirmation reference. An exact accepted retry by its original actor returns the original credit reference, preserving later changes and voids. A new confirmation cannot duplicate a reserved original or corrected completion identity. Changing a voided award still requires explicit reinstatement.

New awards and corrections require both `sis:transfer:manage` and `sis:student:read`. Catalog management, ordinary staff membership and teaching authority do not imply these registrar duties. Review credits/grade or a void/reinstatement, supply the reason and effective date, then confirm. The effective date defaults to today and must be between the external course's completion date and today. It expresses when the correction applies; it does not claim that the institution knew the decision before its recorded timestamp.

**Change correction** preserves the entered date, reason, grade and credit units. An interrupted confirmation keeps its operation identity; retry or check the saved receipt. Exact accepted retries cannot overwrite later amendments or a void. New reviews expire after **20 minutes** and are bound to their staff member, award, action, operation and complete reviewed revision. Current authorization is rechecked after waiting for locks and again after the required audit. Expiry during confirmation rolls the entire correction back. A competing correction, different payload, different actor or changed reviewed identity requires a new review.

A void retains the award identity, source facts and previous decisions while removing its current attempted/earned units and GPA contribution. Reinstatement retains the last known published grading policy even if a newer scale was approved while the award was voided. The existing **Review accepted course** flow now supports a reasoned receiving-course replacement with a deliberately selected published definition. Opening course identity/publication, awarded units and original equivalency remain preserved. **Academic details** now corrects the posting term and source chronology together, while opening term and completion identities remain reserved for original award retries. A [reviewed course-acceptance correction](transfer-course-publications.md#review-an-existing-awards-accepted-course) can select a different publication or receiving course for this award, retaining prior identities, references and labels.

## Completion checks and interrupted reviews

A new credit/grade correction, void, reinstatement, accepted-course correction or academic-details change verifies its actual accepted award again after the required audit. The current protected decision, academic version, award/credit routing and academic projections must still agree. Credit/grade corrections also compare the exact accepted receipt. Changed or damaged state rolls back the whole new transaction, including an earlier-current-state observation, events, receipt, projections and required audit. The final read shares the command's existing finite replay allowance; reaching a limit cannot return a partial success. An already accepted original retry retains its original result after later corrections or expiry.

The confirmation screens distinguish three outcomes:

- **Changed record or review:** the rejected confirmation cannot be submitted again. Choose **Change correction**, **Revise details** or **Revise accepted course** to load the current award and preserve the entered reason, dates, quantities or selected course/publication for a fresh review.
- **Uncertain result:** **Retry original confirmation** sends the exact original operation/proof. Editing, **Review current award**, workspace/task navigation, Escape and close stay locked until confirmation and its current award read are known. A failed current read after an accepted save, including a current-read conflict, preserves this same recovery. Credit, grade, course, date and posting-term reviews also offer **Check saved correction** and show the original confirmation reference. Receipt recovery also requires a successful current award read. A missing receipt leaves the original retry available; it does not establish that the command succeeded or failed.
- **Access lost or record unavailable:** private review details are cleared. Late replies cannot reopen a closed drawer or replace another review.

Fresh revision reads the actual current award before replacing the comparison. A failed refresh preserves the refused comparison and draft; a successful one carries the entered values into the new editor without a second intervening context read. Review fields are locked while the preview is pending. Changed inputs or external task replacement discard the pending preview, and delayed accepted replies do not start another private read after their task is gone. Drafts and proofs stay in page memory and use the existing translated transfer recovery labels.

These checks cover the seven selected correction actions. They do not add a transfer-award policy, alter repeat calculations, restore removed institutional attempts or certify initial-award/native/institutional acceptance. Institutional repeat, transfer-conversion and academic-career policy work remains separate from this correction-completion increment.

## Find an original transfer correction

Open **Review award** for the posted external award and expand **Find an original transfer correction**. Enter the **Original confirmation reference** from the review and select **Check saved correction**. A registrar with both current duties can reopen their own recorded correction after closing the tab. Each lookup uses the selected student and award and checks the original operation and actor in protected history.

The result shows the recorded amendment, void, reinstatement, publication, source dates or posting-term change. **Current award** stays separate, including when a later decision supersedes the one displayed. A failed lookup does not establish whether the write succeeded. Check the reference before retrying. Earlier observations and missing history are outside this lookup.

Choose **Compare with the current transfer award** to check the same award beside its original correction. A date correction shows the current source dates and posting term. A credit or grade correction shows the current award status and credits. A course correction shows the current retained course publication. Retry an unavailable comparison from the same receipt. A response for a different award or credit clears the private details.

## Connected void, reinstatement and source corrections

The [transfer lifecycle bundle](student-browser-qualification.md#transfer-void-reinstatement-and-source-correction-bundle) follows a genuine external award into an explicitly chosen secondary pursuit and owner prerequisite registration. A reasoned void removes its current academic contribution and invalidates a pending registration review while preserving an existing enrollment and charge. Reinstatement permits a fresh registration under the same award/credit identity. A later void survives retries of the original opening, earlier void and reinstatement; the two actual enrollments and charges remain intact.

A separate source-date correction invalidates an unfinished credit/grade review. Explicit revision retains its proposed credits, grade, effective date and reason. Revoked transfer authority clears the private comparison without a new academic fact; restored authority requires fresh review. Later accepted credit and date corrections recover lost replies/current reads while the owner sees only current academic values. Original receipts cannot restore an earlier grade or completion date. These are actual application HTTP decisions with published fictional references and canonical owner/officer accounts, not seeded award outcomes. Removed/unknown institutional attempts and broader conversion, institutional, native and recovery policy remain open.

## Initial award completion and recovery

A new award uses an actual completion date no later than the server's current date. The form receives that boundary with the published-course choices; browser validation supports the server check. The receiving pursuit must be active and belong to the student. Its grading policy determines the accepted grade, even when another active program uses a different scale. The staff screen requires a deliberate receiving-program pursuit choice; no program is chosen automatically.

After its mandatory audit, a new award rechecks the exact protected decision/version, award/credit routing and projections, selected course publication, primary-program context, receiving pursuit/status, posting term, accepted grade, attribution and reviewed transfer catalog. A changed source or accepted state rolls back all coupled effects. The shared initial-award replay allowance is 400 pages, 2,000 events, four MiB and five checked seconds, including the selected grading publication; exhaustion returns a private records-office review notice without a partial award. These are bounded application checks, not native concurrency or institutional acceptance certification.

**Refresh award setup** reloads changed equivalency/publication choices while preserving the entered recipient, term, completion date, rank and deliberately selected publication when available. An unavailable earlier publication remains unselected until loaded or explicitly replaced. An uncertain reply freezes the original request and offers **Retry original confirmation**; editing and refresh stay locked. Access loss clears private fields and late replies cannot reopen a closed drawer. Accepted operation-bound retries retain the same credit after later catalog and academic changes. A changed request or actor cannot reuse the reference.

No event format, migration or earlier fact is rewritten. Institution-selected transcript repeat/transfer/career policies, native concurrency/recovery and independent institutional/security/accessibility acceptance remain open.

## Directory privacy during posted-award tasks

**Review award**, correction and source-definition editors, confirmations, saved academic receipts and history readers resolve the actual award/student before selecting the current [student directory-privacy notice](student-directory-privacy.md#privacy-during-posted-transfer-work). Missing, denied or mismatched context clears private controls; closed or superseded replies cannot restore them. The notice refreshes through task changes while uncertain academic confirmations keep their original proof. These are authorized current reads, with no new grant, event, schema or academic/financial effect.

Initial **Award transfer credit** entry instead follows the [explicitly selected recipient](student-directory-privacy.md#privacy-during-initial-transfer-entry). An empty selection has no student notice; changing students clears the earlier notice, academic review and receiving choices. Private academic review verifies that recipient's actual profile before reading credits. Setup refresh renews the notice while retaining the supported draft; uncertain confirmation keeps the original recipient and complete instruction locked. Status unavailability stays explicit and separate from academic access or acceptance.

## Select the receiving program

Choose the student, then **Receiving program pursuit**. The form loads one verified private page of up to 50 program pursuits under the existing student-read duty, shows active choices with program and entry-term labels and marks the primary program. **Load more receiving programs** continues when available, including when the current page contains only closed pursuits. A new student clears earlier choices; late pages for a previous student cannot replace the current selection. No academic-work attribution permission is needed to create the award.

The selected pursuit determines the accepted grading policy and initial academic-work attribution. It must still be active and belong to this student at acceptance. Refresh preserves a deliberate choice only when it is in the loaded active choices; missing choices remain blank until loaded or chosen again. Uncertain confirmations lock the choice with the original payload. Denied reads clear private details, and closed forms ignore late pages.

New external-award events retain the actual opening receiving-pursuit ULID as validated protected metadata. A current operation-bound retry must match its complete original instruction, including the requested pursuit, even after a genuine attribution correction or pursuit closure. The retry returns the original credit without undoing later facts. Earlier missing opening evidence stays unknown and cannot be adopted by a newly supplied confirmation reference. The current command requires an operation and an explicit nullable assignment input: null uses the current primary for a genuine new award; the staff form always sends its deliberate selection. No migration, historical rewrite or second event store is introduced.

## Recover the original transfer confirmation

An uncertain initial-award reply keeps **Retry original confirmation** tied to its original reference and complete normalized instruction. Editing and refresh remain locked. Retry uses the same signed-in actor and current independent transfer/student-read duties. The saved acknowledgement returns the original credit reference after catalog, grade, date, term, course-acceptance, attribution or program changes, including a later void; it never restores earlier academic values. The current award card remains the place to review its present state.

The server checks the protected opening request and the existing journal operation receipt before current catalog setup. The reference is bound to student, equivalency, sending institution, requested posting term, completion date, grade rank, reviewed revision, course publication and nullable receiving pursuit, together with its actor. Reusing it for different inputs is refused. A new reference cannot duplicate an already reserved original/corrected award identity. Older records without this evidence require existing-award review rather than an invented acknowledgement.

Both new completion and original recovery verify the accepted current award and its opening operation receipt again after the required audit. Corrupt receipts, routing or academic projections cannot return a false success. Academic state replay uses the shared finite history budget; operation-receipt verification retains its separate existing one-to-fifty-event ceiling and requires exactly one event for this initial command. The command checks elapsed time after these reads. Failure rolls back the current transaction and leaves any previously committed award intact.

### Current initial-award command

`POST /sis/transfer-awards/` requires `operation_id` with its existing fields. The private course-publication preparation response supplies a fresh reference. The browser retains it only in the open form; an uncertain result sends the exact original payload. Framework CSRF, private/no-store responses, debug suppression and current authorization remain required. The reference grants no access and does not establish browser-click ordering.

### Connected registrar and student qualification

The [connected external-transfer journey](student-browser-qualification.md#external-transfer-through-owner-progress-and-copies) now follows the actual catalog, published-course selection, deliberate secondary receiving pursuit and interrupted original confirmation into the owner's degree progress and pursuit-scoped printable copy. A later reasoned grade correction retains the same credit identity, and an initial-award retry preserves the corrected grade. Independent SQL duties, owner/other-account denial, private reasons, retained GPA/residency treatment, unchanged finances and 320-pixel automated accessibility are checked. The fixture records every award/correction through application commands; no configured institutional data or schema is changed. This does not close native-engine/recovery, broader institutional policy or independent release acceptance.

The protected HTTP acceptance check also exercises initial confirmation and exact retry after a later catalog edit. A well-formed request with only transfer-management duty or only student-read duty is refused without appending an event or changing academic credit. An authorized exact retry returns the original credit reference. A new confirmation reference with the same stale catalog revision is refused and requires a fresh review. This distinguishes authorization from malformed input and recovery from a new award.


`TransferAwardRequest` is the current command model. Its operation derives the actual new award and credit ULIDs; its actor-bound fingerprint is validated protected metadata on the genuine establishment event. Opening decision/context use the operation identity. Existing event rows and earlier contracts are preserved without backfill, compatibility overloads or a parallel receipt/history table. Broader institutional policy, native concurrency/recovery and independent release acceptance remain open.

## Check a selected award's integrity

Choose **More → Check selected academic history** from an award. This compares its underlying academic credit and source projections with available protected history, including recorded void/correction facts. All three duties are required: `sis:history:verify`, `sis:audit:read`, `sis:student:read`. An award-management duty alone does not grant support access. The check uses the existing restricted receipts and fixed browser allowance; **Back to record** rereads the selected award. Earlier unknown history stays unknown, and no correction is made. The [selected academic check documentation](event-history-foundation.md#selected-institutional-and-transfer-academic-checks) explains incomplete outcomes and `sis:history:verify --credit=ULID`. That command takes the **academic credit reference**, not the award ID.

## Review security and replay limits

Correction, void and reinstatement share the existing review/confirmation editor and `ReviewProof` helper used by other registrar workflows. The preview returns `revision`, a server-issued ULID `operation_id` and an encrypted `review_token`. Confirmation sends these with the exact reviewed request. The revision still detects changed academic facts, identity labels, grading context or reasons; the proof binds that revision to its staff member, award, action and operation for 20 minutes. A pending old hash without a proof must be reviewed again.

The confirmation screen explains expiry. **Change correction** preserves credits, grade, date and reason; reviewing again obtains a fresh operation/proof. An interrupted save retries the original operation and proof or uses the existing **Check saved correction** action. It does not allocate another operation while checking a receipt. Delayed preview responses cannot reopen a closed drawer or supersede a newer review.

A completed operation keeps its original receipt contract. Exact retries return that result after expiry or later corrections/voids without changing newer facts. Existing accepted receipts remain retryable without the new proof when their actor, award, original request fingerprint and revision match. This is receipt verification, not permission to start another correction. Both existing receipt formats remain unchanged, and current registrar/student-read permissions still apply. No event, historical reason, saved request fingerprint or receipt is converted.

New mutations recheck the signed-in actor and both required permissions after lock acquisition and after the required audit. The proof is checked before the first observation/decision append and again after the audit. Expiry, audit failure, changed authority or a different staff account rolls back the event, any older observation, current academic projection, routing and receipt together. Private award/history reads and previews also recheck their actor/authority after required auditing.

Selected transfer replay now always has the existing **400-page / 2,000-event** ceiling. Correction preview, confirmation, history and receipt verification share one allowance across their repeated reads; a paged correction history remains limited to 50 selected receipts. An oversized verification stops with the existing private office-review notice, without accepting a partial result or changing academic data. Course-publication/source-period reviews keep their existing explicit bounds. Ordinary listings continue using projections; no directory-wide replay or repair process is added.

This extension adds no migration, table, permission or parallel event store. The configured application database was inspected read-only before implementation (20 events, no enrollments, migration `20261117000018`); live academic records were not updated. Fictional tests cover all three actions, missing/expired proofs, actor/operation/payload binding, completion-time rollback on tracked/older records, preserved receipts and financial facts, bounded continuation, actual CSRF-protected private routes and controller retry/edit behavior. Full browser layout and production-scale load tests remain open.

## Retained facts and history

The genuine award decision captures institutional course code/transcript title, credit units, student/course/term references, sending institution and external course identities/labels, completion date, actual received grade rank, the reviewed equivalency fields and the actual selected institutional grade definition. The source rule's grade reference and the student's resolved grade publication are retained separately: a program override can give the same grade code a different value.

Later edits to reference labels, equivalency settings or grading scales do not rewrite that decision. Replay calculates amended earned units and credit-weighted quality points from the selected retained grade facts. Current-source reference screens remain editable under their existing permissions; the posted-award screen identifies its retained source details. New awards retain the explicitly selected published course/classification definition and verified credit-version index. Earlier awards remain unbound where that evidence was not recorded; a label snapshot does not establish an uncaptured earlier publication. See [accepted course publications](transfer-course-publications.md).

**Correction history** remains a bounded registrar-only view with newest academic revisions first. Journal-backed entries obtain before/after facts, reason, effective time and actor from verified replay, rather than another stored copy of those academic facts. Ordinary student reads and Report Studio cannot access raw streams or protected reasons. Previously prepared/issued transcript documents remain unchanged; a changed academic projection invalidates a stale prepared document for delivery under the existing fulfillment checks. Existing enrollments and charges are preserved.

Every page verifies the requested award's continuation receipt and the first correction on the next page. The read checks the award and receipt index again after the required audit. A changed source stops the page and rolls back the read audit.

## Older awards and saved receipts

Reads and migrations do not invent award events for old current-state rows. Their first actual reviewed correction records an explicit observation followed by the real amendment/void/reinstatement in the same transaction. The observation retains the then-existing credit counters and grade facts, with its current actor and observation time. Earlier decision authors/times, received rank and earlier equivalency policy stay unknown. Labels observed now are not presented as proof of what a sending institution was called when the old award was posted.

Existing encrypted rows in `sis_transfer_award_changes` are preserved byte-for-byte and remain readable and retryable. The history screen labels them **Earlier saved receipt · effective time unknown**. They are evidence of the previously saved correction, not fabricated canonical events. An older untracked void without a retained grade reference cannot claim a known previous grading policy; its reviewed reinstatement selects an available passing policy and retains that real new decision.

New change rows in that existing table contain receipt/index metadata and an encrypted request fingerprint/review revision (`transfer-receipt.v2`). They do not store another before/after plan or reason. Academic facts and reasons live in the shared protected journal. New receipt reads/retries verify their award, credit, actor, action and academic revision against the corresponding journal decision. Old receipts use their preserved earlier format and explicitly limited provenance.

## Deployment and remaining work

Apply `20261109000004_CreateSisTransferCreditStreams` before deploying this write path. It creates only `sis_transfer_credit_streams`, a reconstructible award/student/credit routing marker with ULID identities. There are no backfill loops, additional event tables, destructive conversions or role-grant changes. A tracked record with missing/altered routing, award metadata or credit projection fails closed. Web requests do not repair it silently. The down migration refuses to discard retained routing.

The registered version-1 contracts are `transfer-credit-was-established` and `transfer-credit-was-changed`. They use the same authenticated journal, expected-version append, protected context and operation receipts as the rest of the application. Initial award, correction/observation, SQL projections, retry metadata and operational audit share their unit of work. Verified reads serialize with the student's award writers, and replay uses bounded pages. Replay performs no billing, prerequisite side effects, sends or new business decisions.

Fictional integration checks cover initial/correction replay, retained labels and grading policies, void/reinstatement, effective dates, current authority, stale/duplicate requests, unchanged prior event/receipt bytes, old receipt access, audit-failure rollback, tamper rejection and reconstruction in an isolated staging database. Provider/router checks exercise real dependency wiring, CSRF and private responses. Browser checks cover explicit review, date preservation, interrupted retries, escaped reasons, mobile layout and automated accessibility scans. All 97 SIS table definitions compile through the five installed schema dialects; runtime integration uses SQLite. Live cross-engine locking/LOB verification, operational rebuild/swap tools, retention operations, request/waitlist histories and lifecycle conversions remain outstanding. [Accepted registration and releases](registration-history.md) now have protected enrollment histories and section decision order. Development tooling has not migrated the working database.

## Restore a transfer award’s journal route

Use the internal **award** ULID, not the academic credit, person, or equivalency ULID. This works for external and same-institution transfer awards with recorded history.

```sh
php codex sis:projections:transfer-routing --award=AWARD_ULID --json
```

Inspection writes nothing. If it reports `needs_reconciliation`, preserve the database, drain web, worker, and administrative writers, and add `--apply` during stable maintenance. Inspect again for `ready`. Have an authorized registrar reopen the award and its original decision history after service resumes.

The repair verifies the award’s protected decisions and operation receipts and compares the retained award and academic credit against them. For a same-institution award it checks the recorded lineage to the original work and credential. It restores only the missing route to the journal. It does not reinstate a voided award, rewrite completion dates or grades, change billing, or reapply an equivalency. An unrecorded award or conflicting existing route is not a candidate for this repair. Use [explicit fact repair](#restore-damaged-transfer-award-and-academic-credit-rows) when the award or credit row itself is damaged. Preserve the source and follow the [emergency recovery runbook](emergency-history-recovery.md).

Isolated PostgreSQL passed 3 tests with 33 assertions. The qualification covered external and same-institution recovery, read-only inspection, refusal for a missing receipt or competing route, refusal for conflicting lineage, rollback after a changed maintenance window, and preservation of later voids and original retries.

## Restore damaged transfer award and academic-credit rows

Use the internal **award** ULID and explicitly select fact repair. The default route-only command still refuses damaged award or credit rows.

```sh
php codex sis:projections:transfer-routing --award=AWARD_ULID --repair-facts --json
```

Inspect first. If the result is `needs_reconciliation`, preserve the database and drain web, worker, and administrative writers. Rerun with `--apply` during stable maintenance, then inspect again for `ready`. Have an authorized registrar reopen the award and its decision history.

The repair verifies the protected award history and its receipts. It restores the retained award and credit together, including original and corrected completion dates, posting term, grade, credit quantity, status, and the same-institution lineage checksum. When reconstructing a missing credit row, it can also restore its missing course-version link after verifying the retained course publication and receipt. The award, credit, and missing journal route are restored in one transaction.

An award that was voided stays voided. The command does not reevaluate the equivalency, duplicate an award, reattribute work, reissue notices, or change charges. Conflicting award ownership, original lineage references, or competing award and credit claims stop the repair. For a missing or incorrect course binding on an existing credit, use [course-binding repair](#restore-a-transfer-course-version-binding). Missing source publications require separate reconciliation. Unrecorded awards are not reconstructed. Use the [emergency recovery runbook](emergency-history-recovery.md) when the source does not verify.

Isolated PostgreSQL passed 4 tests with 41 assertions for transfer fact and route recovery. The tests covered read-only inspection, restoring missing rows and the verified course link, rollback when the award write failed after the credit write, preservation of a later void and original retry, an ordinary reviewed reinstatement, and restoration of the same-institution lineage checksum.

## Restore a transfer course-version binding

Use the internal **award** ULID and select course-binding repair. This mode does not change the award or the academic credit row.

```sh
php codex sis:projections:transfer-routing --award=AWARD_ULID --repair-course-binding --json
```

Inspect first. If it reports `needs_reconciliation`, preserve the database, drain web, worker, and administrative writers, and rerun with `--apply` in stable maintenance. Inspect again for `ready`. Have an authorized registrar reopen the award and check that the accepted receiving course is displayed.

The command verifies the transfer journal and its receipts, then checks the exact recorded course publication, its receipt, and its retained definition. It restores a missing link or replaces an incorrect one. If a later transfer decision replaced the receiving course, that replacement remains in force even if the course has since been republished. External and same-institution awards are supported. Unrecorded course choices are not inferred.

The award, credit, and journal route must already verify. Do not combine this mode with `--repair-facts`. If more than the course link is damaged, or the retained publication itself is missing or conflicts, preserve the source and follow the [emergency recovery runbook](emergency-history-recovery.md). The command does not select a new course, change academic credit or billing, or recreate retained course definitions.

Isolated PostgreSQL passed 5 tests with 62 assertions for transfer course binding, fact, and route recovery. The course-binding tests covered an incorrect link, a missing link for external and same-institution awards, missing publication-receipt and damaged definition refusal, rollback when maintenance changed, and an ordinary later course selection. A newer publication did not replace the previously accepted version during repair.

## Restore a transfer award’s pursuit attribution

Use the internal **award** ULID and select attribution repair.

```sh
php codex sis:projections:transfer-routing --award=AWARD_ULID --repair-attribution --json
```

Inspect first. If inspection reports `needs_reconciliation`, preserve the database and drain web, worker, and administrative writers. Add `--apply` during stable maintenance, then inspect again for `ready`. Have an authorized registrar verify the owning pursuit and any still-effective approvals to use the work in another pursuit.

The tool checks the transfer award, credit, journal route, and course link before replaying the separate attribution history and verifying its receipts. It restores only the attribution view for one credit. A later revocation remains in effect. Same-institution credit stays with the originally approved receiving pursuit. A conflicting student, missing receipt, or missing target pursuit stops the repair. When no attribution history is recorded, the tool does not guess from the student’s primary program.

This mode does not create new approval or attribution decisions, change an award or grade, recalculate degree progress, or change billing. Do not combine it with the fact or course-binding repair modes.

Isolated PostgreSQL passed 3 tests with 49 assertions for transfer pursuit attribution and companion recovery. The tests covered read-only inspection, refusal for a conflicting student or missing revocation receipt, rollback when maintenance changed, restoration of missing and damaged views, preservation of a later revocation and original retries, and the same-institution receiving pursuit.

## Restore external transfer correction receipts

Use the original external award ULID. Verify the award, academic credit, and routing first. If those views
need repair, follow the applicable transfer recovery procedure before repairing correction receipts.

```sh
php codex sis:projections:transfer-routing --award=AWARD_ULID --repair-correction-receipts --json
```

For `needs_reconciliation`, [preserve a matched backup and drain writers](emergency-history-recovery.md#qualify-an-isolated-restore-and-reopen-deliberately).
Repeat the command with `--apply` while maintenance is down. Inspect again for `ready` and use the authorized
transfer correction history to confirm the restored amendments, voids, and reinstatements.

New external corrections retain their exact encrypted confirmation receipts in the protected transfer stream.
The command verifies the award projection and original journal receipts before restoring correction rows. The
restored rows retain the original actor, correction version, and timestamp. The normal history and confirmation
retry use the original application encryption key.

Older corrections may have no protected receipt copy. Their existing rows retain their values. If a journaled
correction predates receipt capture and its row is missing, the command reports `no_recovery_copy` and the award
requires isolated reconciliation with a matched backup. The same status can indicate that an award has no copied
receipts. For `not_verified`, investigate the fixed failure code before proceeding.
