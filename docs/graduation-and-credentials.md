# Graduation and credentials

Degree progress explains academic requirements. A **graduation eligibility decision** records the reviewed evidence and institutional clearance. A separate **conferral** creates an academic credential. Neither a successful audit nor closing a program pursuit automatically awards a degree.

## Review one candidate

Open **Students → student record → Student programs → More → Graduation & credentials**.

1. Choose **Review eligibility**. Enter the credential title, actual graduation date, graduation term and optional honors. Titles are explicit; the system does not infer a degree from a program code such as `ARTS.UG`.
2. Review the exact published degree and assigned components, approved exceptions and verified coursework. Every supported academic minimum and the combined curriculum allocation must be satisfied. Unknown or failed academic checks cannot be overridden by an attestation.
3. Verify the institution's other graduation requirements and release clearances. This is an attributed staff attestation, not an automated financial or disciplinary clearance. Review and acknowledge any earlier-history gaps against supporting records when applicable.
4. Enter a reason, review the decision, and confirm it. Incomplete eligibility can be recorded for follow-up. An eligibility decision creates no credential.
5. With conferral authority, choose **Review conferral**, verify the credential details and confirm separately. Changed inputs require a fresh eligibility decision first.

To use a saved degree-progress review, open it in **Recorded progress reviews** and choose
**Use this review for graduation eligibility**. The eligibility form carries the saved
reference and evaluation date. Staff can also enter the reference in **Saved degree progress
reference** when preparing eligibility. The saved review must belong to the same student and
pursuit and match the graduation date, retained requirements, calculation and current academic evidence.
The system verifies the progress receipt and saves its reference with the separate eligibility
decision. Staff can see the reference in the recorded evaluation and verify the calculation
again from that evaluation. Conferral checks the evidence again before recording the credential.

The graduation date cannot be in the future. Earned coursework requires an actual, verified completion date on or before graduation. Earlier dates also require dated evidence for graded work; an undated withdrawal cannot establish a backdated GPA. Recency requirements are evaluated at the graduation date. This workflow uses the supported current academic inventory; it does not reconstruct an unrecorded historical transcript or silently backfill an old credential.

## Confer a group

Open **Group conferral queue** from the graduation drawer. The queue contains **recorded eligible candidates**, with their names, institutional IDs, credential titles and graduation dates. Recorded eligibility can become stale; queue membership alone does not authorize an award.

Select one to ten candidates across the queue's pages, enter the ceremony/authorization evidence, and choose **Review selected conferrals**. The selected summary lists the whole working group and lets you remove individual choices. Review every selected credential, including its graduation date and term, then choose **Confer selected group**. The server rechecks each candidate and confirms the selection atomically. If one candidate's review changed, none of that selection is conferred. Each successful candidate retains an individual credential identity, protected decision and retry receipt.

New decisions are checked again after their protected append and projection writes. This verifies the accepted graduation state, canonical person, retained pursuit/cohort, current authority and, for eligibility/conferral, the reviewed academic basis. Only the intended closure and its recorded status version may change during conferral. Group confirmation shares one allowance of at most 1,000 replay pages / 2,000 events and verifies all newly accepted candidates after the last candidate's write. Larger histories can require a smaller selection; an exhausted allowance refuses the whole transaction. A failed completion check rolls back the entire transaction, including closures and reporting changes. Original accepted retries return their original receipts without applying today's academic inputs to an earlier award.

Individual and group confirmations use the same [interrupted-confirmation recovery](#recover-an-interrupted-confirmation). Drafts and proofs remain only in the current page's memory.

Use the next/previous controls for further candidates and confirm additional bounded selections for a larger ceremony. The ten-candidate confirmation bound keeps synchronous history verification and database locks short. Candidate checks run on the server; the browser does not calculate eligibility. Background ceremony processing and a saved-report-to-candidate import are separate future extensions.

Existing student-related saved reports can help staff identify students for eligibility review. Running a report, exporting a student list, or selecting a program does not confer credentials. The dedicated queue provides a controlled graduation workflow without creating another report type.

### Keep a selection across candidate pages

Selections and the exact working reason stay together during next/previous paging, current-page refresh and **Credential details** inspection. **Back to conferral queue** rereads the accepted position and restores the opened candidate's focus. If that candidate has left the page, an explanation preserves the working selection for deliberate removal or a fresh server review; another candidate is never substituted.

An unavailable page has **Retry conferral candidate page**, which repeats its exact cursor while retaining any accepted page, selected candidates and reason. **Refresh accepted candidate page** rereads that position. **Find current conferral candidates** restarts discovery while retaining the working group. Browsing stops at fifty pages per discovery; a fresh discovery restarts that bound. Denied or malformed results clear private work and retire earlier controls.

The queue verifies each candidate's recorded eligibility and Person identity before returning a page. It also verifies the first candidate beyond the page before offering a continuation. If that candidate's record cannot be verified, retry the page after the source has been reviewed.

Closing or navigating away from a working selection asks whether to discard it. Drafts remain only in page memory. After verified confirmation, the selected group and reason clear while the accepted page position remains, even if its candidates have left. Use current discovery to find further candidates. Confirmation uncertainty still follows the protected original-request recovery below.

The [cross-page selection qualification](student-browser-qualification.md#cross-page-group-conferral-selection-and-recovery) follows eleven genuine candidates through recorded eligibility, failed continuation recovery, focused returns and conferral of only the two selected candidates, preserving later corrections/revocation and all account/coursework facts.

### Recover a saved group conferral

Keep the **Group conferral reference** shown before confirmation in your approved institutional
records. If the reply or required candidate-page refresh is interrupted, use **Check saved group
conferral** to read the accepted result without sending the confirmation again. An unavailable result
does not establish that nothing was saved. The original reviewed request remains available for retry.

After closing the tab, open **Group conferral queue** and choose **Find saved group conferral**.
The original confirming registrar needs current conferral and student-record access for every
member. The result shows the original ordered set and each credential as originally conferred,
even after a separate wording correction or revocation. It excludes private reasons and review
proofs. Returning to the queue reads current candidates separately.

Before returning the group, the lookup rechecks the group receipt and every member’s protected
receipt after the required audit. Damage to either causes the lookup to fail. An exact confirmation
retry also requires intact member receipts. A fictional ten-candidate conferral recovered each
original credential in order on both SQLite and isolated PostgreSQL.

The group receipt and individual decisions commit together in the existing protected journal.
A preview, an unsuccessful attempt, or several independently accepted decisions cannot appear as
a saved group. Older groups without a recorded group receipt remain verifiable through their
individual retained decisions. The system does not reconstruct an old group from those decisions.

## Recover an interrupted confirmation

Eligibility, individual/group conferral, wording correction and revocation share **Retry original request**. An uncertain command or failed required current-record read retains the exact original reviewed operation and proof. **Revise review**, **Check current graduation record**, Escape, close and workspace navigation stay paused until that result and current source can be verified. A retry cannot confer another award, repeat closure or replace a later correction/revocation.

A definite refusal disables the obsolete confirmation. **Revise review** explicitly reads the actual current record or candidate page, retaining credential wording, honors, dates, institutional confirmations, reason and selected candidate identities for a fresh review. A failed refresh keeps the existing comparison and draft available. **Check current graduation record** deliberately opens a verified current view after a known result; a failed read leaves the comparison in place. The browser does not create a replacement review while acceptance is uncertain.

Changes to fields, reasons or selected candidates invalidate a pending review. New individual reviews check their student/pursuit identity, and group reviews check the exact selected candidate set. Group views use their candidate context rather than inheriting one student's privacy notice. Denied staff reads/reviews/confirmations clear private summaries, controls and inherited privacy context. Owner history denial clears retained credential details; late owner replies cannot alter or notify a replacement task. Closed/replaced task replies cannot reopen a drawer or start a follow-up private read.

The [connected group qualification](student-browser-qualification.md#group-conferral-credential-corrections-and-owner-isolation-bundle) exercises separate genuine owners, actual completed coursework, stale/unauthorized group refusal and preservation of original receipts, artifacts and financial facts. Existing duties and the same protected journal are reused without a database schema or production permission change. Larger ceremonies, native contention/recovery and independent institutional approval/release acceptance remain separate gates.

## Recover credential records and history

Staff and actual owners can use **Retry graduation record** when a current read fails. **Refresh graduation record** deliberately obtains current credential and eligibility information. A pending or unavailable refresh hides the earlier award summary and decision actions; an unavailable value is not presented as an absent credential. Staff returns remain available during these read-only requests. A record with no known award says **No credential is recorded for this pursuit**. After revocation, **No current credential** explains that the previous award remains in history. The last eligibility review is labeled separately and does not establish a current award.

**Credential decision history** opens a bounded ten-entry page. An initial failure offers **Retry credential history page**. A failed continuation retains the accepted page and retries the exact failed cursor. **Previous credential history page** returns to an already accepted page held in memory; **Refresh accepted credential history page** rereads its position. Protected continuations retain their original recording cutoff, while the returned current record version may advance. **Read fresh credential history** deliberately starts at the current head. An initial-page refresh also captures that current head. Browsing stops at two hundred pages under the existing two-thousand-event read allowance.

**Close credential history** returns focus to its launch control without changing the current credential. Recorded evaluations remain separately requested original observations. Closing history or refreshing its page retires unfinished evaluation views; a late response cannot restore them. Source and history results must match the selected student, pursuit and owner/staff channel, and an evaluation must match its selected recorded version. Before showing it, the reader checks that the response includes retained curriculum evidence and that its eligibility agrees with the selected history decision. Histories exclude protected reasons and actor identities; owner evaluations also exclude staff clearance confirmations.

Denied or malformed reads clear private details and retire earlier actions. Owner denial clears the selected program context as well as its credential reader. Staff source reads begin without an inherited person's breadcrumb and bind the directory notice only after the selected record is verified. A sign-in expiry follows the existing login flow. No recovery read confirms a graduation decision, reopens a pursuit or changes coursework, charges or protected events. Required history-read auditing and final current authority checks remain active.

Credential history verifies the protected decisions and the current pursuit's graduation record after the required audit. If the evidence disagrees, the history read fails before displaying any decisions.

The [connected reader qualification](student-browser-qualification.md#graduation-record-and-credential-history-recovery) verifies genuine charged coursework, repeated eligibility decisions, recovered conferral, later wording correction/revocation, owner isolation and actual read-duty loss. Earlier eligibility evaluations, original accepted receipts and prepared HTML/PDF transcript bytes remain intact. The history layout uses one card per entry so narrow and enlarged-text views retain room for credential wording.

## What closes at conferral

Conferral **automatically closes the awarded program pursuit** in the same transaction as the credential decision. The person, sign-in account, student capability, course history, charges and other pursuits remain available. No primary-program replacement or institutional withdrawal is inferred.

The primary program can continue to identify the last selected, now-closed pursuit. Staff can select another active pursuit as primary or assign a new program through the existing reviewed workflows. A pursuit with a current credential cannot be reopened or receive new registrations/academic-work creation. Closing an unrelated pursuit through Program status remains a separate decision and does not mean graduation.

## Corrections and revocations

**Correct title or honors** records new credential wording with an attributed reason. It preserves the credential identity, graduation date, term, program and curriculum basis. The earlier wording remains in protected history.

For a material date, term or curriculum change, **Revoke credential**, independently reopen the pursuit if appropriate, record fresh eligibility, then confer a new credential. Revocation retains the original award and does not reopen the pursuit, delete coursework, alter earned course credits, deactivate the student or reverse charges. A revoked award does not make its prior coursework ordinary reusable work for another pursuit.

Original accepted retries return their original receipt, including after later correction, revocation or expiry of the original review. They do not repeat closure, confer a second credential or replace a later decision. Unaccepted reviews expire after twenty minutes and require the same authenticated reviewer, action, scope, evidence and current sources.

### Recover an original credential decision

The individual conferral, wording correction, and revocation reviews show a **Credential decision
reference** before confirmation. After an interrupted reply, **Check saved credential decision**
reads the exact accepted decision without submitting it again. If the check cannot verify a result,
the original proof remains available for retry.

After closing the tab, the registrar who confirmed the decision can select **Find saved credential
decision** in **Credential decision history** for the same student and pursuit. The lookup requires
current conferral and student-record access. It shows the wording saved by the original conferral
or correction, or the accepted revocation. It does not show private reasons or reopen the pursuit.
A failed lookup can be retried with the same reference. Choose **Check current credential** to see the current award or its absence beside that original decision, including after a wording correction or revocation. A failed current read keeps the original decision available. Returning to the history page refreshes
that page and focuses the lookup. **Back to current graduation record** reads the current result
separately. For a ceremony selection, use the separate group reference.

## Student portal and transcripts

In **Degree progress**, students can open **Graduation & credentials** for their own pursuit. They see current credential details and a bounded decision history. Original conferrals remain visible after correction/revocation. Protected reasons, actor identities, full audit inputs and raw events are withheld.

Every credential history response must match the requested cursor. A mismatched response clears the private record. Retrying a failed continuation keeps the original history boundary even after a newer credential decision. **Read fresh credential history** starts a new review that includes later decisions.

Open **Credential decision history → View recorded evaluation** on an eligibility decision to inspect its original academic result. The view shows the recorded time, proposed credential and graduation date, eligibility outcome, retained requirement versions, academic minimums, GPA and course-group placement. It remains available after a later eligibility decision, conferral, wording correction or revocation. A later academic correction can make a fresh review unavailable without changing this earlier observation. Use current Degree progress for a fresh calculation; the recorded evaluation does not establish a current credential.

On a correction or revocation, use **View original evaluation for the corrected credential** or **View original evaluation for the revoked credential**. The recorded proposal keeps the title and honors reviewed before conferral. Viewing the evidence leaves the current award status unchanged.

On a conferral entry, **View evaluation used for this conferral** opens the exact eligibility decision linked to that award, even if its evaluation appears on another history page.

Each academic group shows [exceptions in the saved review](student-degree-progress.md#exceptions-in-a-saved-review).
A later revocation can change current eligibility. It leaves the reduced minimums and the
counts of waived courses, placed substitutions, and placements using an accepted publication
of the same course in the original evaluation intact. Open **Recorded requirement checklist**
to inspect saved coverage by requirement card, or **Recorded requirement availability** when the
evaluation contains verified shortfall evidence.

### Recover the original evaluation without paging

The eligibility review shows an **Evaluation reference** before confirmation. If the reply is lost,
**Check saved graduation evaluation** reads the exact accepted result for the confirming account.
If no result can be verified, the original confirmation retry remains available. The saved result
does not re-run eligibility. **Back to current graduation record** reads the current decision separately.

In **Credential decision history**, **Find recorded evaluation** opens a specific evaluation without
paging. The same registrar can enter the saved reference after closing the tab; authorized staff
and the student owner can also use the evaluation version shown on a saved evaluation. The lookup
is scoped to the selected student and pursuit. A missing or failed read lets the reader check the
same selection again. **Back to the history page** reads that page again and focuses the lookup.

Staff need student-record access plus either graduation review or conferral authority. Staff additionally see the original institutional-clearance and history-gap confirmations. The actual student owner receives the curated academic summary without these staff confirmations. Protected reasons, actor identities, proof tokens and raw frozen inputs are withheld. Evaluations recorded since December 24, 2026 also show the [readable audit frozen at that time](student-degree-progress.md#explanations-in-saved-reviews), listing completed courses with their explanations and only counting in-progress courses; earlier evaluations withhold individual coursework and say explanations were not recorded. Loading the selected result is audited and bounded; it adds no graduation or academic event. The browser loads it only on request, provides close/retry controls, clears private graduation context after denied access and ignores responses after closure or navigation.

If an academic correction marks a required completion date unknown, resolve the missing evidence
before preparing a new eligibility review. The student can still open the earlier saved evaluation.
Once a registrar verifies and records the completion date, a new review can be confirmed under
its own reference. Each saved evaluation keeps the result and proposal recorded at that decision.
Conferral after the correction links to the new verified eligibility decision.

From the staff **Credential decision history**, open an evaluation from the timeline or find it by
version or saved reference. Choose **Verify recorded calculation** to verify the original
eligibility receipt and rerun the calculation from its protected inputs. The system audits the
check and returns whether the result matches.
Conferral still requires current eligibility and separate confirmation. Opening an earlier
evaluation in the student portal displays the saved summary.

New official academic transcripts retain currently conferred credentials, their graduation dates/terms, honors and curriculum labels. Their preparation fingerprint includes the verified credential revisions. A correction or revocation invalidates an unaccepted preparation review; it does not rewrite an earlier prepared document. Earlier protected HTML/PDF documents retain their original content. CEU transcript layouts continue to represent continuing education and do not receive academic degree credentials.

## Coursework from a graduated pursuit

Once a genuine conferral is recorded, coursework belonging to that pursuit or included in its award evidence cannot satisfy another pursuit through an ordinary reuse approval. This applies to earlier reuse approvals too. New ordinary approvals and attribution changes cannot bypass the rule. The staff scope screen identifies **formal transfer evaluation required** instead of offering a new reuse approval.

The original academic work and credential remain intact. Use [same-institution transfer evaluation](same-institution-transfers.md) from the receiving pursuit to review institutionally earned work and record a separate receiving award. It retains the original attempt/credential lineage, requires a published receiving course and explicit grade/quantity/term, and prevents duplicate awards within that pursuit. Do not create a fictional external college/equivalency, move the original credits, or relabel them as transfer work to work around that boundary. A closed pursuit without a recorded award is not presumed graduated.

## Report recorded graduation facts

In **Reports → Report Studio**, choose **Recorded graduation decisions**. The starting columns show the current student name/ID, recorded status, credential award date, title, honors and retained program/term codes. The source has one current recorded decision per program pursuit, not one row per person or a complete award-history ledger. Existing student-related sources also offer **Recorded graduation decisions** as an optional one-to-many relationship.

| Recorded graduation status | Meaning |
| --- | --- |
| Reviewed eligible | The latest recorded eligibility review found its captured requirements satisfied. This is not a credential or a fresh eligibility calculation. |
| Reviewed ineligible | An actual eligibility review was recorded for follow-up without a qualifying outcome. |
| Conferred | An actual current credential is recorded. Credential identity, award date, wording and retained program/term labels describe that credential. |
| Revoked | The latest decision revoked the credential. There is no current credential; its report fields are empty. The earlier award and revocation remain in protected history. |

An unreviewed pursuit has no graduation-source row. A left relationship preserves its student with empty related fields; an inner relationship intentionally excludes it. A closed pursuit or legacy graduation-looking date never creates an award in this source. **Credential previously or currently conferred** describes genuine earlier conferral, including after revocation; it is not a current-credential flag. Use the actual credential history to inspect earlier awards or original wording.

For current awards, explicitly filter **Recorded graduation status → Conferred**. Group **Current credential award date** by month or year when needed; the date is the actual accepted award date, not the term start or the day staff entered it. Count distinct **Student reference** values for people, distinct **Graduation pursuit reference** values for pursuits, and distinct **Current credential reference** values for current credentials. Joining several pursuits or other repeated records can repeat a student; these counts answer different questions. Related-record conditions, latest/earliest date selection and named copies keep their existing explicit candidate-filter and tie semantics.

Credential wording and program/term labels are retained from the genuine award and its authorized wording corrections. Current student names/IDs and pursuit status are separate current labels. Dynamic reports follow later accepted corrections/revocations. Static captures and completed private exports retain their earlier captured values. None of these outputs performs a fresh eligibility review or authorizes conferral, transfer reuse or disclosure.

This source and every graduation-related filter, hidden field, copied relationship, static reader and export require current `sis:student:read` plus `sis:graduation:review`, alongside the existing report duties/ownership. Conferral permission alone is not this reporting grant. Sharing a report does not grant these duties. Private evaluation inputs, clearance attestations, reasons, actors, proof tokens and raw events are not report fields. Existing private/no-store, CSRF and formula-safe CSV controls apply; report data remains subject to approved institutional disclosure procedures.

### Reconcile the graduation reporting projection

Actual new graduation decisions atomically maintain `sis_graduation_report_index` alongside the routing header and original protected event. Ordinary reports use indexed coverage/source-reference checks, without decrypting or scanning event payloads. This is operational projection readiness, not cryptographic certification of every result value or institutional release acceptance. Missing/stale/mismatched coverage refuses the whole live preview/capture/export rather than returning a partial set. Static historical captures remain separate facts under current access checks.

A trusted deployment operator can inspect one genuine graduation stream using the installation's configured PHP executable:

```sh
php codex sis:projections:graduation-reports --pursuit=ULID --json
php codex sis:projections:graduation-reports --pursuit=ULID --apply --json
```

The first command is read-only. Review its fixed outcome before deliberately using `--apply`. The command completely authenticates/replays the actual stream, verifies the canonical student/pursuit and existing graduation header, prepares an isolated curated result and promotes only that reporting row. It does not infer an old award, repair business projections, write a graduation decision, send a message, reopen a pursuit or change an academic record. Unknown/untracked pursuits stay untracked. Missing/damaged business headers or invalid history require separate institutional investigation; this command cannot invent or bypass them.

Omit `--pursuit` to inspect one next stream. Resume only with the returned `next_after` using `--after=ULID`; do not combine both selectors. Each invocation handles one stream, defaults to 500 events and accepts `--events=1..2000`, with shared four-MiB/five-second checked replay bounds. An exhausted allowance or changed source refuses promotion. Output contains fixed status, a routing reference, position and continuation only, never credential wording or evidence. Use an explicit suitable memory cap and outer process deadline on the deployment server. The migration creates an empty reconstructible index without historical conversion or grants; reconcile genuine earlier streams deliberately before using this reporting source.

### Recover a failed private graduation export

If the selected stream contains a stored event outside its committed positions, both inspection and apply refuse with `chain_continuity`. Preserve the journal and use the recovery runbook rather than deleting the row or rebuilding the report anyway.


If the worker reports a graduation projection failure, identify the affected pursuit through authorized records and inspect it using the exact reconciliation command above. During a [stable maintenance window](maintenance-mode.md#a-stable-maintenance-window), that command remains available while the export worker is paused. Proceed with `--apply` only after reviewing the selected scope and a `needs_reconciliation` result. Recheck for `ready` before resuming jobs. A `not_verified` result with a journal failure code is a stop condition, not permission to reconstruct an award from the report or header.

After reopening, request a **new** export using the normal report duties. The failed job stays failed and has no downloadable artifact. The recovered reporting row is derived from verified events and does not change credentials, academic records, or event receipts.

## Private decision updates

Each new accepted eligibility, conferral, wording correction or revocation produces a private notice for the canonical person's current linked account. The account bell includes the latest notice for each pursuit, including closed pursuits, with the program label and decision date. Reviews alone, projection replay and original accepted retries create no notice. A later decision replaces that pursuit's earlier notice; it does not replace notices for another pursuit.

The list checks the account, student, pursuit and recorded outcome before showing a notice, including the extra notice that determines whether another page is available. A notice that disagrees with the protected decision stops the list from showing an unverified outcome.

**View graduation decision** opens a minimized, owner-authorized reader. It shows the recorded eligibility outcome or current credential title, honors and award date, without staff reasons, clearance attestations or academic inputs. **Open graduation history** opens the selected pursuit and its private decision history without loading the broader Degree progress workspace. An eligibility notice also links directly to the exact original evaluation, which is labeled separately from any current credential. Saved links work after notice replacement or deletion, subject to current ownership and the normal graduation read permissions. Following a saved link does not acknowledge a notice. A stale or denied notice cannot reveal a different decision, and closing or leaving a reader prevents a delayed reply from acknowledging or restoring private content.

Conferral, correction and revocation notices link to the exact original eligibility evaluation used to award the credential. A conflicting notice time, invalid award date, missing evidence link or mismatched award term stops the reader before acknowledgment. The link continues to identify that evaluation when the pursuit has more than one recorded review.

Reading acknowledges the exact notice revision. **Delete notification** physically removes the personal notice and cancels pending email work; it does not revoke an award, reopen a pursuit or change its protected history. A deleted notice stays deleted when an original accepted command is retried. New genuine graduation decisions can create later notices.

If the decision or its read acknowledgment cannot be loaded, use **Retry opening graduation decision**. The application rechecks the same notice and revision before showing any credential details. If the notice has been replaced or access has changed, return to the notifications list for current updates. Retrying a read does not change a graduation decision.

The existing owner-consented [generic notification emails](notification-email-delivery.md) cover future graduation notices. Email stays off until the owner opts in using a verified current email. The queue contains only protected routing references and versions, and the worker rechecks current ownership, consent, verified email and unread source before sending the existing generic sign-in prompt. It sends no name, program, eligibility, credential, reason or attachment. Replacing, reading or deleting the notice cancels its older pending work. No new delivery worker, consent archive or external delivery guarantee is introduced.

`sis_graduation_updates` is a disposable ULID reference table, maintained atomically with the actual decision and existing optional email queue. It is not an academic record or another event store. The additive migration does not notify or reinterpret existing awards. Historical decisions stay in the sole protected journal.

## Authority and retained facts

Grant `sis:student:read` with `sis:graduation:review` to eligibility reviewers. Grant `sis:student:read` with `sis:graduation:confer` to authorized conferral/correction/revocation officers. These are independent duties; installing the migration grants no roles or accounts either permission. Staff may hold both duties when institution policy allows it. Portal ownership never grants either staff duty.

Reviews show the current verified person name and institutional ID, lock the person record and retain its core identity reference. A changed canonical person link cannot reuse an earlier graduation stream. Group confirmation uses the fresh reviewed identities, rather than trusting the names previously displayed in the queue.

The protected `graduation` stream uses the pursuit ULID in the existing authoritative event journal. It retains the exact bounded eligibility basis, decision chain, actor, reason, effective time, credential and original operation receipts. `sis_graduation_cases` stores only a reconstructible routing/version/hash/queue projection. No historical awards are inferred from existing rows, graduation-looking program names, status or legacy boolean/date fields. All commands share the student's transaction lock and require expected versions, mandatory audit, source checks and framework CSRF protection. Private readers are owner/staff scoped and no-store. Drafts and review proofs stay in page memory.

## Restore a graduation case and its credential view

Use the internal **pursuit** ULID, not the student, award, or group-conferral reference.

```sh
php codex sis:projections:graduation-case --pursuit=PURSUIT_ULID --json
```

Inspection is read-only. If it returns `needs_reconciliation`, preserve the database and drain web, worker, and administrative writers. Add `--apply` in stable maintenance, then inspect again for `ready`. Have an authorized registrar reopen the original credential and decision history. The separate [report-index repair](#recover-a-failed-private-graduation-export) remains available when only reporting is affected and the case already verifies.

The command verifies the protected graduation decisions and original operation receipts. If the pursuit ever received an award, it also verifies the recorded pursuit closure and its receipts. It repairs the case and current report row in one transaction, keeping an already valid row unchanged. A corrected credential retains its original identity, and a revoked credential stays revoked. Conflicting ownership, an unverifiable pursuit closure, or a missing receipt stops the repair.

Recovery does not confer or revoke a credential, reopen a pursuit, reissue an official document, or send a notice. It does not repair the pursuit status stream or replace archived exports. Use the [emergency runbook](emergency-history-recovery.md) if source history does not verify.

Isolated PostgreSQL passed 2 tests with 38 assertions for graduation case and companion pursuit recovery. The case test verified read-only inspection, missing closure-receipt refusal, rollback when a report write failed after the case insert, restoration of a corrected credential, retry of the original conferral, and preservation of a later revocation.
