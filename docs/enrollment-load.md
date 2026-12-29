# Enrollment load

Enrollment load describes the credits in a student's active registrations for a selected term. It is separate from academic standing, earned credit, GPA, attendance, student activity and financial-aid eligibility. Institutions define their own credit bands; etSIS does not assume that full time always means twelve credits.

## Set up the policy

1. Open **Students → Load policy** with the independent `sis:load:policy` permission.
2. Select **Classify enrollment load** and enter your institution's bands in increasing credit order. Each band has a unique code, a name and a minimum number of credits. Start the first band at zero. Use up to twelve bands and up to three decimal places for credits.
3. Enter a reason, choose **Review policy**, check the current/proposed ranges and choose **Publish policy**. **Back to editing** preserves your draft. The review expires after twenty minutes.
4. Use **Program policies** to find a program that needs different thresholds. Select **Use separate program bands**, review and publish its definition. Clearing that selection restores the institutional policy. Clearing institutional classification leaves verified credit totals available without assigning a load label.

For example, an institution might define Part time from zero to under twelve credits and Full time from twelve credits upward. Exactly twelve credits belongs to Full time. These are examples, not seeded institutional rules. A program can instead establish its own minimums without redefining levels such as Undergraduate or Graduate.

Policy setup is a separate administrative duty. The protected permission is not automatically assigned to existing roles, and it does not grant access to student records. A super administrator can grant it through the existing access workflow. **Publication history** additionally requires `sis:audit:read`; it shows accepted bands, publication time and the staff reason.

## Recover policy setup and publication

The institution and each selected program have separate private drafts. Band codes/names, raw decimal inputs (including empty or zero values), classification/inheritance choice and reason survive revision, history returns, program search and explicit evidence reload. **Program policies** returns to the same search, entered text and page. Removing/adding a band or temporarily disabling classification does not silently replace the other entered values. A scope with no recorded publication is labelled as unpublished; it is not a fabricated publication zero.

**Reload policy evidence** reads the selected scope and institutional fallback while preserving its draft. A failed context/program/history read offers **Retry load-policy read** for the same scope, search and cursor. A failed comparison offers **Retry load-policy review** with the same draft and revision. No read or comparison publishes a policy. A program comparison shows the proposed override/inheritance and its loaded institution fallback; a changed fallback makes an unaccepted confirmation stale. Reload explicitly and compare again rather than silently rebasing the draft.

**Publish policy** retains the exact scope, operation, definition or explicit null, revision, normalized reason and proof. An uncertain result offers **Retry original request**, with editing, scope switches, workspace links and drawer dismissal locked. A definite refusal disables the old confirmation and keeps the draft for explicit reload and a fresh review. The browser validates the returned original operation and publication version before acknowledging acceptance. An accepted retry can confirm an earlier publication after a later policy exists; it cannot republish that old definition. **Review current policy** reads today's evidence separately and has its own retry. Successful publication consumes that scope's completed draft.

### Find a saved load policy publication

Keep the **Publication reference** shown on the review. After a lost reply, choose **Check saved load policy publication** to verify the original without submitting again. After closing the editor, return to the same institution or program scope, choose **Find a saved load policy publication**, and enter the reference. The receipt shows the original bands or inheritance beside the current publication in that scope. A failed read can retry the same reference, and returning to editing keeps an unsent draft.

The submitting account needs the current policy duty. Lookup verifies both publications against protected history after audit and leaves earlier student determinations intact. **Publication history** remains the separate path for reading reasons with the audit duty.

**Publication history** additionally requires current `sis:audit:read`. It shows retained definitions, actual publication times and protected staff reasons in the selected scope. The displayed program label comes from its loaded current context. **More policy publications**, **Previous policy publications**, **Refresh policy publications** and **Back** preserve the chosen page and editor draft. Continued cursor reads retain their protected committed head; refreshing the first page can start a newer read. Empty pages with a continuation remain navigable. Program/history continuations stop at fifty manual pages, with no automatic draining; larger histories and institutional/native qualification remain separate operations work.

Denied or malformed reads, comparisons or receipts clear the private workflow and its drafts. Closed, hidden, superseded or replaced work retires replies and obsolete controls, including reattached forms/confirmations. Recovery restores the program search, editor reason or history heading as appropriate. Drafts and proofs remain in page memory; private/no-store responses, framework CSRF and debug suppression continue through the existing endpoints.

The [connected policy recovery qualification](student-browser-qualification.md#load-policy-setup-publication-and-history-recovery-completion-bundle) joins actual publications, later policies, changed program fallbacks and independent duty loss to genuine student registrations and retained load decisions. Earlier determinations, awards/GPA, canonical attempts and financial postings retain their original meanings. No business writer, server event/receipt contract, production grant, schema or journal is changed by this browser recovery.

## Review a student's load

Staff with `sis:student:read` open the student's programs and choose **Enrollment load**. Select **Review enrollment load**, search for the term and choose it. Refresh explicitly when registrations change.

Students have the same on-demand action beside their selected program's degree progress in **My campus → Degree progress**. Current assigned academic advisors have it in **My campus → Advising** after opening an advisee's program. These endpoints enforce owner-only or dated advisor access; advisor assignment does not confer general student, policy or financial access.

The selected pursuit must be the student's current primary, active pursuit. The review uses its program override, falling back to the institutional policy. It counts **all still-active registrations in the chosen term**, including registrations accepted under the earlier pursuit before a program change. The earlier pursuit's completed coursework does not become current-term enrollment merely because the program changed.

The screen presents the registered credit total, applicable label, program, policy source and minimal course labels/credits. It distinguishes:

- No active registrations: zero credits and no load label.
- Active zero-credit registrations: a genuine active registration total of zero, classified under the configured zero-credit band.
- No configured policy: verified credits with no classification.
- Incomplete, inconsistent or excessive history: no partial total or classification; refer the review to the registrar.

The working review shows the institutional date when registrations were checked.
For a term that has ended, it labels those values as the registrations currently
on record. **Recorded determinations for this term** opens retained observations
when the reader has access. The working review verifies the selected student,
pursuit and term before displaying academic information or offering actions.

Early and late drops are excluded from active load. Early-drop details are not returned through this screen; their restricted history remains retained. Excluding a late drop does not reverse its charge. A retake counts only while active in the selected term and retains its distinct attempt/billing identity.

The review reads the verified term registrations after the required audit. A withdrawal recorded during the audit is excluded from the current total. An earlier recorded determination remains available separately.

### Understand and compare credit bands

Open **How your enrollment load is classified** for the inclusive minimum, the next threshold and the gap in registered credits. The highest band has no further threshold. The review checks the count and sum of registrations and verifies the classification code, name and minimum against the applicable bands. An incomplete review or an unconfigured policy cannot supply a classification.

Open **Recorded determinations for this term** from a complete working review. Expand **Compare with the working review** on a saved decision in the list. Each side shows its own date, registration count, total and classification. A saved full-time determination at three credits can coexist with a working part-time review at 1.5 credits. The difference alone cannot establish why a classification changed. A registration with zero credits remains distinct from no registration.

The list uses the review already opened for this student, pursuit and term. To update the list comparison, return to the working review. You can also find a determination by reference and choose **Compare with current registration**. That action reads the selected term again, even when you opened recorded history directly. Retry a temporary failure from the same receipt. If current registration needs review, the original determination stays visible and the comparison explains why a current total is unavailable.

## Record a current-term determination

Staff additionally need the independent `sis:load:determine` duty, which grants no policy or general student access. No roles or accounts receive it automatically. Open **Enrollment load**, review a currently running term under the student's current primary active pursuit, and enter **Reason for recording load**. Choose **Review load determination**, inspect the date, total, classification, exact published bands and registration quantities, then **Confirm load determination**. Back to editing preserves the reason. A rejected or stale confirmation leaves the review available for deliberate refresh; obtain a new review before confirming changed evidence.

The server accepts only fully verified recorded inputs, a published institutional/program policy and at most fifty active registrations. No registrations yields zero with no label; an active zero-credit registration receives the zero-credit band. Unknown/limited inputs and past/future terms cannot become retained determinations. The date comes from the application clock; staff cannot supply a backdate or alternate credit quantity. A review lasts twenty minutes and binds its staff member, student, pursuit, term, reason, policy choice and evidence.

The confirmation screen checks that the review matches the selected term and
policy, and that the listed registration credits add up to the shown classification
and total. If the institutional date changes before confirmation, return to editing
and review again. The registrar’s reason stays in the draft. The fresh review records
the new date.

Confirmation records a separate immutable fact. A later determination does not replace an earlier one or designate a single official result. Changes to grades, registrations, program/catalog labels and published bands do not alter the original total or classification. An original accepted retry returns its receipt even after later changes or review expiry, subject to current staff authority and integrity checks. No registration, charge, standing, aid or eligibility decision follows automatically.

### Choose a retained policy publication

The default **Use the current effective policy** follows the program's current override or institutional fallback. Staff who also have `sis:load:policy` can choose a retained publication when the institution authorizes a different basis for this particular determination:

1. Choose **Choose a published policy** in the determination form. The list loads only on request.
2. Select **Institution** or **This program** in **Publication scope**. Inspect the publication number, date and exact credit bands; use **More publications** and **Previous publications** as needed. Publications that cleared classification or restored inheritance have no bands and cannot be selected.
3. Choose **Use publication …**. Explain the institution-authorized basis in **Reason for recording load**. The choice and reason survive paging, a failed request and **Back to determination editing**. **Use the current effective policy** clears the explicit choice.
4. Review the selection basis, publication date, bands and today's verified registration quantities before confirmation. The server rejects unknown publications, publications from another program, altered choices, stale registration evidence and lost authority. A new publication does not change an explicitly selected retained publication.

This choice applies to one new determination. It does not configure pursuit-level grandfathering, reconstruct an earlier census, backdate registration quantities, or change the current working load review. If current classification is unconfigured, a retained publication with bands can still support an authorized new current-term determination. Without either a current definition or an explicitly selected definition, recording is unavailable. Institution policies governing when a historical publication is appropriate remain the institution's responsibility; the private reason records that justification.

## Recorded history

Choose **Recorded determinations** to find a term, or **Recorded determinations for this term** from a working review. Ten-record pages show retained date, total, classification, active registration count and policy bands/program context. Earlier pursuits remain readable through staff and owner scope; advisors still need the existing current dated advising assignment. Working reviews and new determinations continue to require the current primary active pursuit.

History shows the effective date separately from the recorded time, which uses the reader’s time zone. The reader checks that the retained classification label agrees with the recorded credit total and the policy bands in the same response. A determination with no active registrations must have zero credits and no classification. An inconsistent response clears private details without changing the recorded determination.

The history list verifies its cursor and next recorded determination for the selected student, pursuit and term. A source change during the required audit stops the read.

Students and assigned advisors use the same read-only history panel beside degree progress.
When the office provides a determination reference, select its term and choose **Find saved load
determination** to open the exact retained result. A failed read can be retried with the same
reference. **Return to recorded determinations** reloads the original page and restores focus to
the finder. The student must still own the pursuit, and the advisor must still have an active
assignment for it. Readers receive no staff reason, actor, per-course source detail or enrollment/credit source identity. Retaining a total does not reopen coursework restricted after an early drop. Source evidence remains in protected academic history. Detached screen responses cannot update another record, and private drafts/proofs stay in page memory.

New records show whether the policy was current at determination or explicitly selected, with the publication number and date. Earlier records retain their original bands and policy reference; when selection basis/date were not separately recorded, the panel says so rather than inferring them. Students and advisors can read this explanation but cannot choose publications or record determinations. The chooser exposes no publication reasons or actors and does not require access to the separate audit timeline.

## Recover a load determination

After an interrupted confirmation, **Check saved load determination** reads the original retained
total and policy basis without submitting the decision again. An unavailable receipt leaves the
original reviewed retry available. The check reads a single verified determination for the original
registrar, student, pursuit and term. Current determination authority is required, and an explicitly
selected publication also requires current policy authority. The receipt omits staff reasons, proofs
and registration rows.

Before confirming, keep the determination reference shown with the review. After closing the tab,
open **Recorded determinations** for the same student, pursuit and term, then choose **Find saved load
determination**. Enter the reference to open only that determination. A failed lookup can be retried
with the same reference. Returning to recorded determinations reloads the original page and focuses
the lookup. No lookup recalculates the total, changes the original classification or creates a new
determination.

Confirmation keeps the original reviewed term, reason, policy choice and proof while saving and fetching retained history. If either response is uncertain, use **Retry original request**. Editing, policy/term navigation and native drawer close stay locked until that original confirmation is resolved. The accepted server receipt prevents a second determination from being created by a retry.

A definite refusal disables the obsolete confirmation and permits **Back to determination editing** with the reason and policy choice retained. Obtain a fresh review before confirming changed evidence. Denied reads or writes clear private load details and controls; closed or replaced tasks ignore late results. Drafts and proofs stay in memory. The shared private-confirmation controls also serve [registered-credit corrections](registered-credit-corrections.md#recover-a-registered-credit-confirmation) and [standing decisions](academic-standing.md#recover-a-standing-confirmation).

The [connected load/standing qualification](student-browser-qualification.md#registered-credits-load-and-standing-bundle) exercises registration, grading, original determinations, explicit quantity corrections, later determinations and standing. An earlier determination retains its original total and classification after a later correction; it is never silently recalculated or designated an official census.

## Recover load reads and navigation

Each recorded page identifies the selected student, pursuit, term and requested position, including when there are no determinations. A mismatch clears private details in the surrounding workspace. Reopen the student and term to continue.

Students, current assigned advisors and authorized staff open load evidence on demand. A failed term search offers **Retry enrollment-load terms**; failed current and retained reads offer **Retry current enrollment load** and **Retry recorded determinations**. Retry repeats the original term/query/page. Transient load failures keep the surrounding program/advising workspace available. **Back to load options** returns to its two entry points without discarding the current and recorded term pickers' separate search/page contexts.

**Change term** restores the working term search, entered text and page. **Change recorded term** restores the separate retained-history term search. **Refresh recorded determinations** refreshes the selected page rather than jumping to the newest determinations. Newer/older navigation and support-check returns preserve the selected retained position. When history was opened from a current review, **Back to current load review** refreshes that current evidence. History does not present a retained total as today's load.

Registrar reasons and explicit publication choices remain private drafts for each selected term. Current refresh, term changes and history returns preserve them; each new determination still requires an explicit fresh comparison. A failed comparison keeps its reason/choice for another review. The publication chooser retries its exact scope and opaque cursor, preserves that position on close/reopen, rejects mismatched scope or malformed publications, and ignores retired choices. Explicit **Use the current effective policy** clears the publication selection and resets its chooser. Successful confirmation and its required retained read consume that term's draft; another determination requires another reason and review.

The browser checks complete totals, selected-term identities where supplied, retained policy structure, bounded pages and original confirmation identity before displaying or acting on them. Incomplete/limited reviews withhold totals and classifications; an active zero-credit registration remains distinct from no active registrations. Term, history and policy-choice navigation stop at fifty manual pages per continuation. Search again, change publication scope, or reopen the load workspace for further bounded work. No automatic history draining occurs.

Denied or malformed current reads clear the selected private context. Closing, hiding, replacing or leaving the page retires its requests and drafts; late replies and reattached controls cannot restore or submit them. An obsolete failure cannot clear a newer selection. Recovery focuses the restored term search, current/history heading or registrar editor. Uncertain confirmations retain the exact original command and lock drawer close, workspace links and alternate actions until their required recovery completes. Drafts, proofs and page positions stay in page memory.

The [connected recovery qualification](student-browser-qualification.md#enrollment-load-read-policy-choice-and-history-recovery-completion-bundle) joins genuine registered-credit and retained-determination changes to owner read recovery, and a real ended advising relationship to delayed-response suppression. Current reviews, retained determinations, GPA/awards and billing keep their separate meanings. Historical census/backdating, broader determination correction policy and institutional/native acceptance remain separate work. [Policy setup/publication recovery](#recover-policy-setup-and-publication) is qualified above.

## Check a retained determination

In **Recorded determinations**, choose a term and use **Check retained load history** on the particular determination. This staff-only support action requires `sis:history:verify`, `sis:audit:read`, `sis:student:read` and `sis:load:determine`. It opens the shared history-check drawer; **Back to record** restores the original term, ten-record page and newer/older navigation. The selected reference is available only in staff history responses. Student/advisor history continues to withhold internal determination/source/policy-version identities and private reasons.

Run the check deliberately to compare the original retained decision and its minimized projection. Results contain safe status/counts and a restricted support reference; they do not repeat credit amounts, classifications, policy details or private narratives. Later registrations, corrected quantities, current policy changes or closed pursuits do not rewrite the earlier observation. This is not a fresh load calculation or a reconstruction of census/financial-aid eligibility. The check does not independently replay every referenced registration or policy. A missing/damaged decision is unverified; changed/limited results are incomplete. Support receipts do not approve a later business action.

Trusted operators can use [the existing selected verification command](event-history-foundation.md#selected-standing-and-enrollment-load-verification) with a larger bounded allowance. No repair, new determination, enrollment change, finance posting or automatic side effect occurs. Existing domain decisions retain their own fresh source/concurrency checks.

## Reporting

Report Studio offers **Recorded enrollment load** and **Recorded load by date**. The source has **one row per retained determination**, including multiple decisions for the same student/pursuit/term/date. It includes retained term/program labels, date, classification, credits and registration count, with explicitly current person names/institutional ID. Filter dates explicitly. Count distinct students within each selected group for headcounts; a student may still appear in several date/classification groups. Neither summing decisions nor summing group headcounts produces a census; use [Census enrollment](#term-census-enrollment) for that.

The source requires both `sis:student:read` and `sis:load:determine`, including for shared and static reports. Existing save, sharing, encrypted static capture, CSV, expiry and authorized related-record features apply. Credit/count sums or averages reject joins that repeat the determination unless a supported single-related-record selection protects the source grain. Protected reasons, actor identities, policy-version references, registration-source identifiers and raw events are absent. Reports query the minimized projection and do not replay journal events per row; selected history reads additionally verify their protected fact and projection.

## Term census enrollment

Each term can have one **census date**, the day the institution counts students for reporting. Open **Students → Census enrollment**, find the term, choose a day within the term's first and last dates and save. Staff who can maintain terms (`sis:catalog:manage`) set, change or clear the date; it uses the displayed version to reject stale edits and every change is audited. Other staff with `sis:student:read` see it read-only. A term without a census date never gets a census.

After the census day ends in the institution's time zone, a scheduled task (`sis:census:snapshot --apply --limit=100`, every minute) records **census enrollment** for that term. For each student with a registration in the term, it saves:

- the registered credits and number of registrations that were active at the end of the census day;
- the load band those credits fall into under the policy (program first, otherwise institution) that was in effect then;
- the student's primary program at the time the census is recorded.

Students with no registration active at the census moment are not listed. A registration that was active then is counted even if it is zero credits or was later removed by an early drop.

The census is worked out from history, not from today's rows. Only registration and credit changes **recorded** by the end of the census day count, so a drop or registered-credit correction recorded later — even one dated earlier — does not lower the census, and a registration added later is not counted. A late or delayed run therefore records the same census an on-time run would have. A student whose registrations began before tracked history, or whose history cannot be verified within the usual limits, is listed as **Needs review** with no credits or load rather than an invented total. Needs review students are not included in the headcount.

The task works in batches. A partly recorded census stays hidden from the screen and Report Studio until every student is done, then all rows appear together. An interrupted run resumes after the last finished student, reruns never add or change rows, and only one run works on a term at a time. Once complete, the census never changes, and the census date can no longer change. The date is also locked while a census is being recorded. A census date set in the past is recorded on the next run, as of the end of that past day.

The screen shows the census date, whether the census is waiting, being recorded or complete (with the moment and time zone it was recorded as of), counts by load band, the headcount and a paged student list. Each row offers the student's privacy notice. Opening a term's census is audited. Report Studio offers **Census enrollment**, one row per counted student, to anyone with `sis:student:read`.

Census enrollment is a reporting record, not an event: it is stored in `sis_term_census_enrollments` beside the authoritative history and appends nothing to `sis_history_events`. Current load reviews, saved determinations, billing and financial aid are unchanged; current load keeps following today's registrations. Programs are taken when the census is recorded, not reconstructed as of the census day, because program history is not replayed for this. There is no grandfathering or per-student census override.

Run it by hand with:

```bash
php codex sis:census:snapshot            # shows usage; changes nothing
php codex sis:census:snapshot --apply --limit=100
```

Migration `20261228000003_CreateSisTermCensus` creates the census date, run, staging and census enrollment tables; it has no rollback because a recorded census must not be lost.

## Which credits and term are used?

The term picker checks the student, pursuit, search and page and distinguishes current reviews from saved determinations. A working review must match the selected term code and dates. Publication choices must match the same pursuit, source and page. Saved decisions use their own retained term dates and bands, including when chosen as evidence for academic standing. A decision outside its retained term or a classification that disagrees with the saved quantity and thresholds clears the review.

Load uses the credit quantity recorded when registration was accepted. Today's course credits/title, a later awarded-course replacement, a corrected academic posting term, or a subsequent grade/awarded-credit correction does not overwrite that registered quantity or registration term. Current award units and registered units answer different questions. Reading a load does not correct registered units. Use the separately reviewed [registered-credit correction](registered-credit-corrections.md) when institutional evidence supports a quantity change.

Opening events genuinely recorded as registration establish these quantities. Earlier rows observed after the fact do not prove original registered units. Those remain unknown, and etSIS withholds classification rather than inventing them from current rows. Transfers and completed work in other terms do not contribute to current registration load.

## Historical and operational boundary

Published institutional/program policies are consequential academic definitions. Each publication appends to an `enrollment_load_policy` stream in the **existing `sis_history_events` journal** with actor, reason, effective/recorded context, expected version and an instruction-bound original-result receipt. `sis_enrollment_load_policies` is a reconstructible current policy projection; its empty global locking anchor is operational setup, not a fabricated publication. No second event journal or earlier-data conversion is introduced.

Policy writers lock the global anchor before a program, so first publication, inheritance and concurrent global changes use a consistent order. Publication replays the selected policy within a bounded budget. A program review also detects a changed institutional fallback. Required audit, authority and proof-expiry failures roll back event and projection writes together. Retrying an accepted confirmation returns its original receipt without republishing or replacing later policies.

A working load review is **runtime-only**. It appends no business event or permanent student-load projection. The selected student is locked during a bounded verification of enrollment and academic-credit history. Inventory includes both current enrollment rows and tracked registration identities, so deleting an active projection cannot silently reduce the total. Closed/early-drop identities are verified but excluded before returning course details. The review allows at most 200 inventory identities and a shared 2,000-event enrollment/credit replay allowance. Incomplete scans never produce a partial total. Student-pursuit checks have their own bounded verification.

Current working policy reads verify the authenticated self-contained publication head against the projection; they do not replay every policy publication. Term/program search uses prepared, paginated SQL with twenty results per page and literal wildcard handling. Lists, dashboard and Report Studio do not run this review for each student. Private routes retain framework CSRF, no-store responses and suppressed debug collectors. Audit evidence records only actor, action and student/scope identity; protected reasons and raw streams are not exposed to students or advisors. Browser results/proofs stay in page memory, not local/session storage.

Reading a working review never records a determination. Explicit confirmation appends one `EnrollmentLoadWasDetermined` event to its own immutable `enrollment_load_determination` stream in the same journal, using the operation ULID as its identity and expected version zero. Actor, reason, local determination date, retained program/term labels, exact bands/publication reference and actual enrollment/academic source references and versions are protected event facts. No events are synthesized for earlier data. A later decision gets a different identity.

`sis_load_determinations` is a minimized, reconstructible report/list projection, not another event store or mutable current-load cache. It contains retained totals/labels and routing fields, never reasons, actors or source identities. Selected history pages and accepted retries verify the event and compare the derived row; missing or altered selected evidence fails closed without repair. A paged list is not a complete archive reconciliation. Operational rebuild/restore qualification remains open.

Recording locks the selected student, term and policy scopes in a consistent order. A shared 2,000-event budget covers source and pursuit verification across confirmation checks. Snapshots contain at most fifty active sources and 55,000 JSON bytes. Final source/date/proof/authority/audit checks and expected-version append keep the event, receipt and projection atomic. Fingerprints normalize object-key order so replay through the protected store preserves the reviewed intent.

Current-term determinations preserve the fact recorded today. [Term census enrollment](#term-census-enrollment) is recorded separately. **Grandfathering, further institutional quantity policies and a reviewed determination replacement/correction lifecycle remain open.** [Corrections to genuinely recorded registered credits](registered-credit-corrections.md) now use an independent registrar review, preserve the original quantity and leave earlier determinations unchanged. No determination is a census, certifies financial-aid eligibility, drives billing or replaces an institutional standing decision.

## Verification

Focused fictional SQLite tests cover exact fractional boundaries, publication/inheritance, framework replay, stale and repeated confirmations, final-audit/authority/expiry rollback, projection tampering, registered versus corrected award units, program changes, drops, unknown earlier quantities, zero-credit registrations, strict ownership and bounded searches. The migration compiles against the framework's MySQL, PostgreSQL, SQLite, SQL Server and Oracle dialects; live engine acceptance remains separate qualification. Real-provider HTTP checks cover staff, owner and advisor routes, explicit clear contracts, private transport and no event writes during reviews. Browser checks cover draft preservation, exact decimal conversion, on-demand loading, escaped content, CSRF, narrow-screen reflow and automated WCAG checks.

Migration `20261120000010_CreateSisEnrollmentLoadPolicies` was applied to the configured `nomadicjosh_sis` DDEV database on November 20, 2026. All twenty existing journal events, stream heads and operation receipts retained their before/after checksums. Existing role/user grants stayed at sixteen/zero. Only the empty policy anchor and independent system permission were added; no institutional bands, student determinations or historical events were invented. Connected verification passed 64 focused PHP tests (391 assertions), real-provider HTTP checks and two single-worker browser workflows. New PHP files and changed PHP lines pass the project coding standard.


### Current-term determination verification

The connected determination/history/reporting bundle passed **46 focused PHP tests / 302 assertions**, the real-provider staff/owner/advisor HTTP and CSRF/private-response check, and four single-worker browser workflows. Coverage includes immutable facts after drops/policy changes, no registrations versus active zero credits, local date/UTC storage, stale/expired/source-changed confirmation, final audit/authority rollback, accepted retries after pursuit closure, protected-event/projection damage, ten-record history paging, exact fractional report totals, shared/static source permissions, static result preservation and five-dialect schema/query compilation. Browser checks cover confirmation drafts, stale responses, read-only advising, report templates, escaping, 320-pixel reflow and automated accessibility.

Migration `20261120000020_CreateSisLoadDeterminations` was applied to the inspected configured development database on November 21, 2026 in 0.38 seconds. The new table remained empty; all nine inspected history/support/student/standing/load-policy/audit/grant checksums matched. The existing journal retained twenty events and role/user grants remained sixteen/zero. This is additive schema acceptance on the available development database, not populated native/load or institutional census qualification. Checks used focused low-priority, time/memory-bounded commands and one browser worker.


## Explicit registered-credit corrections

Working load uses the quantity recorded at registration unless a registrar explicitly accepts a [registered-credit correction](registered-credit-corrections.md). This is independent of an awarded-credit/grade correction and never recalculates original charges. Staff with the new correction duty can open **Registered credits · course code** beside a load item, review evidence and deliberately confirm; students and advisors receive only the resulting current load quantities. Current bands apply when refreshed, unaccepted determination reviews become stale, and existing retained determinations keep their original amounts/policies. Unknown earlier registration quantities remain unknown.


## Load after a reviewed reinstatement

A [tracked withdrawal reinstated after registered-credit corrections](registration-history.md#reinstate-with-a-corrected-registered-quantity) resumes its latest accepted registered quantity for current load, including an explicitly corrected zero. Its original registered quantity and academic attempted/earned amounts remain separate. Earlier retained load determinations are observations and do not change. A fresh current review uses the restored active attempt and its latest verified source version; recording another current-term determination remains an explicit authorized decision under a published load policy. Reinstatement adds no tuition assessment, census reconstruction or financial-aid eligibility decision.

New determination reviews and publication choices verify the selected policy stream and its current projection within the request’s shared 2,000-event budget. The chooser returns twenty minimized publications per page with protected scope-bound cursors; a new publication requires reopening a continued list. Confirmation pins the exact publication and selection basis, rechecks current registration quantities and authority after the required audit, and preserves the original accepted receipt. Historical selection metadata lives inside the existing protected snapshot; no schema change, parallel journal or new report is introduced.

## Restore a recorded enrollment-load determination

Use the internal **determination** ULID from the accepted operation, not a student, pursuit, or term ULID.

```sh
php codex sis:projections:load-determination --determination=DETERMINATION_ULID --json
```

The default inspection writes nothing. If it returns `needs_reconciliation`, preserve the affected database and drain web, worker, and administrative writers. Rerun with `--apply` only during stable maintenance, then inspect again for `ready`. Once service reopens, have an authorized registrar check the original determination in history or open its receipt.

The command authenticates the original event and its operation receipt, checks the student, pursuit, and term binding, then restores the retained reporting row. Missing or damaged summaries can be repaired. A conflicting route, missing identity, unauthenticated history, or changed maintenance window stops the repair. A changed term label, enrollment, or load policy is not applied retroactively. Later determinations, registrations, billing, and protected history remain untouched. Use the [emergency recovery runbook](emergency-history-recovery.md) if the evidence does not verify.

Isolated PostgreSQL qualification passed three tests and 40 assertions for load recovery and companion leave-case regressions. The load case verified server-enforced read-only inspection, missing receipt refusal, rollback after an injected insert failure, exact restoration after a term rename, and preservation of a later determination and its accepted retry.

## Restore a published enrollment-load policy view

Select exactly one scope. Use the program's internal ULID, not a pursuit, publication, or student ULID.

```sh
php codex sis:projections:load-policy --institution --json
php codex sis:projections:load-policy --program=PROGRAM_ULID --json
```

Inspection is read-only. If it returns `needs_reconciliation`, preserve the affected database and drain web, worker, and administrative writers before applying in stable maintenance. Add `--apply` to the same command, then inspect again for `ready`. After reopening, have an authorized registrar check the effective policy and publication history through the ordinary workflow.

Recovery authenticates all publications and original receipts in the selected scope. It repairs the current row, including the last publication reference and the recorded choice to inherit, if any. It neither republishes rules nor updates student determinations, credits, or charges. Repair a missing institutional row from verified institutional history before repairing a program. A program with no recorded publications returns `unrecorded` when no projection claims otherwise. A missing institution row without verified history is not proof that no policy was configured and is not recreated. Conflicting routing or unverified history requires the [emergency recovery runbook](emergency-history-recovery.md).

Isolated PostgreSQL passed 2 tests with 40 assertions for policy and determination recovery. The policy test covered read-only inspection, repair of a damaged institutional row, recovery of missing rows, refusal when an older receipt was missing, rollback after a maintenance-window change, and an ordinary publication after recovery. Previously recorded student determinations stayed unchanged.
