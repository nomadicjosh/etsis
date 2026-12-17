# Institutional academic details and source dates

Open **Students → the student → View transcript → Review final grade → Review academic dates**. The same grade record is available through **My teaching**. The date action requires both `sis:gradebook:amend` and `sis:student:read`; being the section's instructor or having ordinary grade-entry access is insufficient.

Enter the actual completion date and, for an older attempt without a retained offering, its source academic-period start. Both fields share one reason, **Review dates**, and **Confirm dates**. The student name and institutional ID remain visible. **Revise dates** preserves both entries and the reason. A blank editable date explicitly changes a known date to **Unknown**. At least one date must change; an unchanged field is preserved without adding an event. The review expires after 20 minutes; a changed grade or another completion decision requires a fresh review.

This applies to a verified posted grade on an active institutional academic record, including a non-passing attempt. Entering a date cannot turn an ungraded enrollment into completed work, award credits or alter charges. Older records without a verified posted-grade stream must first use the existing grade-history review; this workflow does not fabricate their original completion decision.

A verified **withdrawn** attempt can use this same screen to correct only its source academic-period start when no published offering supplies it. The action additionally requires `sis:gradebook:closed`. It hides the completion-date field and rejects any attempt to set or change completion through either date endpoint. The attempt stays withdrawn with zero earned credit. Resolve missing grade evidence, inconsistent quantities or a pending grade-correction request first. See the [combined academic-source safeguards](academic-credit-history.md#review-a-withdrawn-attempts-academic-sources) for the related course-publication review and retained history.

## Correct an academic posting term with the source dates

Staff with `sis:academic:placement:amend`, `sis:gradebook:amend` and `sis:student:read` see **Academic details** in the same grade record. Select the academic posting term, preserve or correct the editable source dates, enter the correction's effective date and explain the evidence. **Review details** shows the before/after terms and dates. **Revise details** preserves the entries; **Confirm details** accepts only the reviewed facts. The effective date must be real and no later than today. A target term's registration window does not determine when this academic correction can be recorded.

The academic posting term controls where the credit appears in current academic work and transcript preparation. The original enrollment and billing term, section, charges, pursuit, grade and credit quantities remain unchanged. Selecting a term does not fill instructional or completion dates. Published offering dates remain protected. The institution should use this correction only when its source records justify a different academic placement; this is not a registration move or a course replacement.

Verified withdrawn attempts can correct their posting term with the additional `sis:gradebook:closed` duty. Their completion control remains hidden, and the backend rejects a changed completion date. Missing grade evidence, inconsistent withdrawn quantities and pending grade requests must be resolved before a posting correction. The new duty is protected but is not automatically granted to existing roles or users.

Only changed facts append events. A posting correction and up to two source-date changes share one reason, effective context, expiring review, transaction and receipt. Failed auditing, stale versions, permission loss or expiry roll back the entire confirmation. An already accepted confirmation returns its original receipt after later corrections without undoing them. A target-term rename between review and confirmation requires a fresh review.

`InstitutionalPostingTermWasCorrected` retains the previous/current term references and the accepted current code in the existing academic-credit stream. `sis_credit_posting_terms` is its small reconstructible current projection, not a second event store. Earlier term labels that were never recorded remain explicitly unknown; the review may show today's reference label without claiming it is historical evidence. Later reference renames cannot change an accepted corrected label. Current reporting distinguishes the retained corrected posting code from the original registration term's current code. Previously prepared or issued transcript bytes remain readable and unchanged; current preparation must use the corrected academic facts.

Apply `20261119000002_CreateSisAcademicPostingTerms` before using this workflow. It creates the projection and independent permission without backfilling events, modifying existing credit rows or granting access. The migration is retry-safe and rejects a conflicting custom permission. Its DDL is compiled against the five supported framework dialects. It was applied to the configured `nomadicjosh_sis` MariaDB database after bounded inspection: all 20 existing journal events and role/user grants retained matching fingerprints, the academic-credit count stayed unchanged and the new projection remained empty.

`POST /sis/sections/{id}/students/{student}/academic-details/review/` requires explicit nullable `academic_on` and `completed_on`, `posting_term_id`, expected row `version`, `enrollment_id`, `reason` and `effective_on`. `/commit/` accepts the protected `review_token`. The existing individual and combined date commands use this same coordinator. Browser mutations retain framework CSRF protection, actor/student/section binding and private/no-store responses.

## Recover an interrupted date or posting-term confirmation

An uncertain save or failed current academic-source read keeps **Retry original request** available with the original reviewed proof. Revision, drawer closure and workspace navigation stay paused. A definite refusal disables that proof; **Revise dates** or **Revise details** explicitly refreshes the current record while preserving the entered dates, posting term, effective date and reason. Failed refreshes retain the existing comparison, and denied access clears private details. Editing during a pending review invalidates its reply; late replies cannot reopen a closed task. See [shared course/source recovery](academic-credit-history.md#recover-a-course-or-source-confirmation) and the [connected correction qualification](student-browser-qualification.md#academic-source-corrections-and-retained-transcripts-bundle).

### Find the original academic correction

Keep the **Academic correction reference** shown before you confirm. If the reply or current-record
read is interrupted, **Check saved academic correction** verifies the accepted changes without
resubmitting. An unavailable result leaves the original command available for retry.

Return to **Academic details** or **Review academic dates** for the same enrollment and choose
**Find saved academic correction** to reopen it after closing the drawer or tab. Only the original
submitting staff account with current academic-amendment and student-record read duties can
retrieve it. Posting-term corrections additionally require the placement duty. Withdrawn records
also require the closed-record duty, including when the correction was made during a withdrawal.

The receipt shows the recorded before-and-after changes and effective time alongside the currently
verified academic dates and posting term. A combined
correction reads back as one decision. Unknown dates and older unknown term labels remain unknown.
Later dates, term changes and transcript artifacts are separate facts. Reasons and review proofs
stay protected. The lookup is audited and does not create a new correction. It does not extend
access to removed attempts.

## Dates have different meanings

- **Actual completion date:** explicitly confirmed source evidence for this student attempt. It may precede administrative entry into the system. It must be a real date no later than today.
- **Instructional end date:** the offering's retained schedule. It is not automatically a student's actual completion date.
- **Recorded time:** the trusted journal time when confirmation was accepted. Posting or correcting a grade later does not move the actual completion date.
- **Effective time:** when completion changes, the coordinated correction uses the proposed completion date, or trusted review time if it is cleared. When only the source period changes, it uses that proposed start date, or review time when cleared. Both facts share the correction context in the institutional timezone; their distinct source dates remain explicit in their event payloads. Prior decisions keep their original context.

Grade amendments preserve the known completion date. Correct or clear it separately when its source evidence changes. The system never fills it from today's calendar, a section's end date, an old grade-posting timestamp or a current-row observation.

## Audit and history behavior

The selected degree's retained **Actual completion date** repeat-ordering policy now consumes this date in both Credits & GPA and combined Degree progress. An older attempt whose grade is corrected later stays earlier if its actual completion date stays earlier. A reasoned date correction can change which competing attempt is latest; clearing required chronology leaves that comparison unknown rather than selecting a winner.

Academic-period ordering uses the exact retained instructional start date when a published offering exists, or an explicitly reviewed source period for an older institutional record without that reference. Recording actual completion does not replace that policy, change the student's selected degree publication or confer graduation eligibility. Earned-credit policy remains independent from repeat-GPA ordering.

The academic-work view displays the retained completion date. Curated grade history shows completion-date decisions and their prior/proposed dates with effective and recorded timestamps. It omits protected reasons and actors. Previously returned current reviews and issued documents are not mutated; refresh a current calculation to review the new facts.

## Source academic-period start

For an older institutional attempt with no retained published offering, use the same **Review final grade → Review academic dates** screen. The action requires a verified posted grade, a matching active or withdrawn academic record, `sis:gradebook:amend` and `sis:student:read`, plus `sis:gradebook:closed` for withdrawal. For a withdrawn attempt, open **Correct withdrawn grade → Review academic dates**. A known published offering keeps its own instructional dates; this action cannot replace them. Untracked records need verified academic history before a date decision can be made.

Enter the academic-period start supported by institutional source records, explain the evidence, review and confirm. **Revise dates** preserves the entered values. A blank date explicitly clears a previously known source date; it never substitutes the posting term, current term dates, registration time, grade-posting time or actual completion date. Future/invalid dates are rejected. When both facts are known, the source period cannot start after actual completion; completion corrections must preserve the same constraint.

A later correction or clear appends a new `InstitutionalAcademicPeriodWasRecorded` decision in the same academic-credit stream, retaining the previous date and decision lineage. Curated grade history shows prior/new dates and effective/recorded times, withholding reasons and actors. Grade corrections and course-publication acceptances preserve the date. The existing row revision protects competing grade, course and both date reviews. Original accepted retries keep their original result after later decisions and expiry.

The verified internal work projection exposes this explicit date. The shared repeat-ordering reader passes it into the existing policy evaluator without querying today's calendar or replaying another stream. Under retained **academic-period** ordering, recording or correcting the date can resolve a formerly unknown comparison or change the latest GPA attempt. Clearing needed chronology makes the comparison unknown again. Under **actual-completion** ordering, this source period cannot choose the winner; real completion facts remain necessary. Credit awards, grade definitions and charges do not change.

The combined screen uses the existing `AcademicDetailsService` and typed date kinds. It checks the proposed pair together, so staff can move an entire interval earlier or later without a temporary invalid-date error. Confirmation appends only changed facts, in an order that also keeps intermediate replay states valid. Two changed dates share one operation receipt and transaction; both events, their audits and the academic projection commit together. A failure leaves neither correction saved. Existing individual date commands use this same implementation, and their earlier accepted confirmations retain their original results.

`POST /sis/sections/{id}/students/{student}/academic-dates/review/` requires explicit nullable `academic_on` and `completed_on`, the enrollment ID, expected row version and reason. An omitted date is rejected rather than silently cleared. A retained offering's source date cannot be replaced; the browser omits that editable control and submits its existing value. The `/commit/` companion accepts only the protected combined review token. Tokens remain bound to actor, student, section and command; an individual-date proof cannot authorize a combined confirmation or vice versa.

## Storage and privacy

`AcademicCompletionWasRecorded` appends to the existing `academic_credit` stream in the single protected journal. Its payload retains the previous completion date, proposed nullable date and decision lineage; actor, reason, effective time and correlation remain in the protected event context. Each changed fact increments the existing academic projection version without changing the grade, credit values or money. A two-date confirmation therefore advances the academic row version twice and saves its final projection once. Grade and date reviews therefore share stale-record protection.

Student and section locks, expected stream versions, the existing 400-page/2,000-event replay allowance, actor/permission rechecks, atomic projection/audit/receipt writes and original retry behavior apply. An original confirmation retried after another correction or an explicit clear returns its original receipt without replacing later facts, including after its review expires. Failed new decisions roll back their event and receipt as well as their projection.

Browser actions retain CSRF, private/no-store responses and debug suppression. Tokens remain in the open form's memory; no date, reason or review payload enters browser storage. Ordinary work reads already replay the academic stream, so exposing the retained date adds no stream lookup or calendar query.

Date-only corrections require no table migration or event conversion. Posting-term corrections use the projection migration described above; neither workflow adds a parallel journal or backfills earlier facts. Earlier events retain their exact formats and unknown completion dates. Date-only consolidation changes no live rows; verification uses isolated fictional-data fixtures, including original-result retries, expiry and stale-state rollback, a failure on the second audit, authority loss, protected offering dates, real provider/CSRF/privacy boundaries, mobile reflow and automated accessibility. Transfer awards keep their [combined academic-details workflow](transfer-academic-periods.md), which handles local posting and sending-institution chronology. Institutional enrollment and billing terms are unchanged by this date-only correction.

## Institutional dates in reports

The accepted dates are now available in the existing academic-credit and authorized student/application reports through [Institutional academic date reporting](institutional-academic-date-reporting.md). One reconstructible index advances atomically with academic events; missing older dates remain unknown. Reports use the index, never journal replay. Existing protected streams require the documented bounded operator reconciliation after installation; original command retries never rebuild a missing projection. Static results and earlier issued documents retain their accepted values.

## Restore a recorded institutional posting term

Use this repair when an existing institutional credit’s academic posting term is wrong, or when the accompanying row that retains its accepted term code and correction reference is missing or damaged. Select the internal academic **credit** ULID, not the enrollment or term ULID.

```sh
php codex sis:projections:institutional-posting-term --credit=CREDIT_ULID --json
```

Inspection writes nothing. For `needs_reconciliation`, preserve a matched backup, drain ordinary writers, and repeat the same command with `--apply` during stable maintenance. Reinspect for `ready`, then check that the authorized academic record shows the accepted posting term while the registration remains in its original term.

The repair authenticates the selected enrollment and credit histories and their original receipts. It restores the credit’s term reference and its companion row together, using the accepted label even if the term was renamed later. It refuses unrelated credit damage and does not change grades, credits earned, academic dates, registration, charges, or previously prepared transcripts. It creates no new decision or receipt.

`unrecorded` means the verified credit has no recorded posting-term correction and the current placement agrees. The command does not infer a correction, move a registration, or recreate a missing or early-removed credit. If protected evidence does not verify, use the [emergency recovery runbook](emergency-history-recovery.md).

Isolated PostgreSQL passed **3 recovery tests with 54 assertions**, including posting-term, grade, and grade-change request repairs. The posting-term case covered read-only inspection, missing earlier receipt refusal, unrelated grade damage refusal, rollback of both writes when maintenance ended, and normal later correction after recovery.
