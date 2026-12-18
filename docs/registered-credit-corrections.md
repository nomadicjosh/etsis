# Correct recorded registered credits

Registered credits describe the quantity used for a student's enrollment load. Awarded attempted/completed credits, grades, GPA and the quantity on an original charge are separate facts. A registrar can now correct a genuinely recorded registered quantity without rewriting those other facts.

For new registrations, configure [course credit policies and fixed or student-selected offering credits](course-credit-policies.md) before publication. The fixed offering quantity or accepted student choice supplies the original registered/attempted units and any per-credit price. This correction workflow changes an existing student's registered quantity only; it does not select offering credits, authorize individual variable-credit registration or automatically reassess charges.

This is a correction workflow using institutional evidence. It does not offer variable-credit course registration, infer a missing earlier quantity, backdate a census or automatically adjust tuition, refunds, standing or financial-aid eligibility.

## Authority and supported records

Grant **`sis:registration:credits:amend`** through the existing access editor only to staff authorized to correct registration quantities. They also need **`sis:registration:manage`** and **`sis:student:read`**. The new duty grants neither financial posting nor grade/award amendment authority, and the permission migration assigns it to no existing role or account. Grade-amendment authority alone is insufficient.

A fresh correction requires an active staff/self-registered attempt (`A` or `N`), verified registration and institutional-credit histories, an original recorded registered quantity, and no pending grade-correction request. A posted grade does not prevent this separate registration correction. Closed/withdrawn attempts and unrecorded earlier quantities need separate registrar resolution; today's course credits or award quantity are never substituted for missing evidence. Student inactivity is not interpreted as permission to reopen an attempt.

## Staff workflow

1. Open **Students → a student → Student programs → Enrollment load**. Choose **Review enrollment load**, then the registration term. All active registrations in that term count, including those originally accepted under a previous pursuit.
2. Beside the affected course, choose **Registered credits · course code**. The screen shows the original and currently accepted registered quantities, awarded attempted/completed credits and registration context. The course label comes from the original recorded registration; the term code is its current calendar label. Later academic posting-term corrections do not move the registration.
3. Enter **Corrected registered credits**, from zero to 999.999 with at most three decimal places. Explain **Reason and institutional evidence**, then confirm that the evidence was verified and that awards/charges need separate review. An unchanged quantity is rejected. Zero remains an active zero-credit registration and does not release a seat.
4. Choose **Review registered-credit correction**. Inspect the old/new registered quantities and the impact notice. No write occurs during review. **Revise correction** preserves the quantity, reason and acknowledgement. If the draft changes while a review is loading, a fresh review is required.
5. Choose **Confirm registered-credit correction**. The twenty-minute actor/attempt/source-bound review takes effect at confirmation time. Staff cannot supply another effective date. Stale or rejected confirmations preserve the draft; **Reload registered-credit evidence** refreshes its source while retaining entered values. Retrying an accepted confirmation returns the original receipt, including after expiry, a later correction or a drop, without restoring an earlier quantity or another charge.
6. Choose **Refresh enrollment load**. The working total and current institutional/program band use the corrected registered quantity. An already recorded determination retains its old total, policy and source versions. An unaccepted load review becomes stale; recording the new position requires a separate fresh determination.

The correction does not change the student's enrollment/status, seat, original registration time, academic pursuit, course/offering publication, awarded quantities, grade/GPA or original billing postings. Arrange any necessary academic or financial correction through its separately authorized review. Previously prepared/issued documents remain unchanged; a source-version change may require fresh transcript preparation even when displayed award quantities are identical.

## Recover a registered-credit confirmation

The editor keeps the raw entered quantity (including an empty value or zero), reason and evidence acknowledgement in this page's memory. Preparing a review removes editable controls until the reviewed facts arrive. Revision restores that draft and focuses the quantity. A failed review offers **Retry registered-credit review** with the same source versions and submitted values; **Reload registered-credit evidence** explicitly reads current source versions while retaining the draft. The browser checks the returned quantities, source versions, normalized reason and acknowledgement before offering confirmation. It never silently rebases an old review.

After an interrupted confirmation, **Check saved registered-credit correction** reads the original
receipt without rerunning the correction. It verifies the exact student, section, enrollment and
operation against protected history, and requires the original registrar and all current correction
duties. An unavailable receipt leaves **Retry original request** available. The receipt excludes staff
reasons and proofs. Current registered credits, including any subsequent zero correction, remain a
separate read.

Before confirming, save the enrollment and correction references shown in the review. After closing the
tab, open the same student’s **Enrollment load**, select **Registered credits** for that enrollment, and
use **Find saved registered-credit correction**. Retry a failed read with the same reference or return
to current evidence, which focuses the lookup. This route is for attempts still available in the
registered-credit work area. For removed attempts, use the narrower receipt-only lookup below.

An uncertain confirmation offers **Retry original request** with revision, reload and return controls locked. Escape, drawer close and workspace links cannot abandon that unresolved command. The retry uses the same operation, quantities, reason, acknowledgement and proof. A definite refusal disables the old confirmation and preserves the draft for a fresh comparison or evidence reload.

A successful response must identify the original operation, its exact next academic stream position and one retained event. This confirms the original correction, independently of today's current quantity. The completion notice explains that later changes may already exist. **Review current registered credits** and **Refresh enrollment load** read current evidence separately; an unavailable current read offers its own retry without repeating a known accepted correction. A late original retry cannot restore an earlier quantity, award or charge.

Initial/current evidence and retained history reads offer **Retry registered-credit read** and an explicit return. History retry retains the exact opaque cursor, including an empty correction page with further academic events to scan. Returning to the editor retains the draft; reopening history keeps its page and previous-page stack. Each opening permits at most fifty manual pages, with no automatic draining. Evidence and history recovery focus the restored editor or history heading.

Denied, malformed, replaced, hidden or closed work clears its private state. Generation checks suppress late replies and obsolete or reattached controls. The embedded correction uses the shared private registration session alongside [load determinations](enrollment-load.md#recover-a-load-determination) and [standing](academic-standing.md#recover-a-standing-confirmation), without changing their protected writers.

The [connected recovery qualification](student-browser-qualification.md#registered-credit-correction-and-history-recovery-completion-bundle) verifies that a registered-credit correction changes current load while original determinations, awarded credits, GPA, academic attempt identity and charge lineage retain their separate meanings. Earlier accepted correction receipts remain harmless after later load/standing work. This recovery adds no backdating, historical inference or financial correction.

## Find a correction made to the archive

Open the student's **Registration history** and choose **Find an archived registered-credit correction by reference**. Enter the correction reference and choose **Check saved registered-credit correction**. You can do this after closing the original tab, even when the student has enrolled again in the same section. **Back to registration history** returns to the page you were reading.

Only the submitting registrar with current student-read, registration, registered-credit amendment and closed-record duties can retrieve the receipt. The read verifies the original removal and archived correction history, records the access and returns the original enrollment reference, before and after quantities, recorded position and dates. A later decision leaves that receipt unchanged. The lookup cannot change enrollment, academic awards or billing.

The archived correction history records its own access audit. Before showing a page, it checks the
registrar's current duties, the original removal evidence and the protected receipts for the page.


If the quantity was corrected while the enrollment was still active and removed later, use the attempt-specific lookup below.

## Find a saved correction after early removal

Open the same student's **Registration history**, select the original removed attempt by its enrollment reference, and choose **Find a saved correction for removed registered credits**. Enter the correction reference shown in the original review. The lookup returns only the accepted correction reference and recorded position for that exact attempt. It requires the submitting registrar and all current registered-credit correction duties. It does not open the correction editor or the restricted credit-history reader.

**Back to removed attempt history** restores the selected registration history and focuses the lookup. A later registration for the same section has a different enrollment reference and cannot be used to find the old correction. The lookup does not create or restore an enrollment, academic projection, award, or charge. See the [connected qualification](student-browser-qualification.md#removed-registered-credit-receipt-recovery).

## Compare a later enrollment

In **Registration history**, find the early removal by enrollment reference. Open **Correct archived registered credits**. Enter the separate **Later enrollment reference** and choose **Compare with a later enrollment**. Staff need the same current permissions as for a protected archive correction.

Read the credits at removal and the corrected archive quantity alongside the later registration’s original and current credits and the attempted and completed credits on its award. The comparison identifies whether each retained course and section publication matches. A missing publication leaves that comparison unresolved. Today’s catalog supplies no replacement evidence.

The comparison reports whether both **original registration decisions** recorded the same program pursuit. If either pursuit is absent, the relationship remains unknown. Reinstatement eligibility cannot replace that original evidence. The later enrollment shows its latest verified status and effective time in UTC. Section seat sequence establishes order, independent of effective dates. Neither matching pursuits nor a later reinstatement authorizes restoration of the earlier attempt.

Both enrollments must belong to the same student and section. The section seat history must place the later registration after the first removal. The default selection checks a retained academic record.

If the later registration also ended in an early drop, select **Another early removal** under **Later enrollment record**. Check each removal date, the credits at removal and the separately reviewed quantity. The later archive shows its own revision and original registered quantity. This check never transfers a correction, restores an award or changes any subsequent enrollment or charge.

Editing the reference or changing the record type clears the result. A retry preserves unsaved correction fields. If the archive changes, review the reloaded evidence before acknowledging it again.

The comparison records a private audit read. It supplies no authority to transfer grades, change credits, restore enrollment or modify account entries. Keep independent institutional evidence with the correction decision.

## History and privacy

**Registered-credit history** shows the prior/new accepted quantities with effective and recorded times. Pages scan at most twenty academic events and display the registered-credit corrections among them; a page can contain no corrections while still offering **More credit history**. Paging is frozen at the first page's committed head. **Back to correction** preserves the working draft. The ordinary academic history also labels these changes separately from awarded-credit corrections.

Protected staff reasons, actors and raw event envelopes are excluded from this curated history. Students and current assigned advisors see the corrected total through their existing private load review; those responses omit staff enrollment/section routing references and expose no correction editor. Source history after an early drop remains restricted. Only the original submitting registrar can retrieve an exact accepted receipt by reference or by the original proof after removal. Neither path can resurrect projections or expose the removed credit-history reader.

Private/no-store responses, framework CSRF and debug suppression apply to every new endpoint. Drafts and proofs stay in page memory. Detached requests and late confirmations cannot overwrite a revised draft or a later task. An accepted server decision remains recorded even when its response is deliberately ignored; reload the evidence before preparing another decision.

## Recorded facts and limits

`RegisteredCreditsWereCorrected` appends to the attempt's existing `academic_credit` stream in **`sis_history_events`**. It retains predecessor decision and old/new quantities; protected context retains the trusted actor, reason, operation and actual effective/recorded times. The original opening quantity stays independently available. The same protected storage serves domain and framework replay; no parallel event journal, copied history table or historical backfill is added.

The existing academic projection advances its version while preserving award fields. Event, operation receipt, projection and required metadata audit commit or roll back together. Confirmation rechecks the complete registration/academic source, current actor/permissions, projection and expiry after the audit. Other academic changes therefore invalidate an unaccepted correction review, and accepted registered-credit changes invalidate unaccepted grade/load reviews through existing source versions.

Commands and selected reads share the existing two-thousand-event/four-hundred-page replay ceiling, plus a four-MiB/five-cooperative-second allowance across registration and academic sources. Excessive, missing or inconsistent history stops the workflow without partial totals or a decision. An accepted retry additionally verifies its original single-event operation receipt. Current load determinations retain the corrected quantity and exact credit-source version; subsequent corrections do not replace them. Removed early drops and later closed-record corrections remain under their existing retention/access boundaries.

A tracked ungraded late withdrawal with a registered-credit correction can use [reviewed reinstatement with the corrected quantity preserved](registration-history.md#reinstate-with-a-corrected-registered-quantity). The review displays the original/current registered amounts and correction count, even when a later correction returned the quantity to its original number. Reinstatement does not change that quantity, academic attempted/earned credits or charges. Later academic award/source changes, unknown/removed attempts and amended offerings remain separate registrar resolution. A new registered-credit change requires a separately evidenced correction after restoration.

Receipt recovery after early removal verifies that the protected enrollment closure and academic
drop refer to the same attempt and operation, with the same actor and effective time. A later
removal in the same section cannot supply that evidence. Use the [registrar evidence review](registration-history.md#review-a-correction-to-an-early-removed-attempt)
when the archived quantity itself is disputed.

Apply **`20261121000014_AddSisRegisteredCreditPermission`** before enabling access. It adds only the protected duty and its self-implication through the portable access repository tables. It changes no earlier event, registration, award, load determination, charge or role/user grant. Current fixed-credit course setup remains unchanged. Variable-credit publication and student selection use the separate [registration workflow](course-credit-policies.md#select-credits-during-registration). Census/backdated load policy, grandfathering, retrospective financial assessment and broader closed-attempt correction/reinstatement policies remain roadmap work.
