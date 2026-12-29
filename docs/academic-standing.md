# Academic standing

Academic standing is an institution's determination for a dated period under one student-program pursuit. Institutions define their own labels: etSIS does not assume that an unreviewed student is in good standing. This workflow brings the decision into the same program workspace as degree progress without creating competing editable GPA or enrollment-load totals.

## Setup and registrar review

In Access management, grant `sis:standing:configure` to the office responsible for the institution's standing definitions. Grant `sis:standing:manage` and `sis:student:read` to staff who record student determinations. Standing history additionally requires `sis:audit:read`. These independent system permissions are protected; the migration does not change any role/user grants. The existing `super` role retains full access. Open **Students → Standing definitions** to maintain the library; the Students workspace also requires student-read access.

1. Add the institution's code and name. For example, a fictional institution could use `GOOD` / Good standing and `REVIEW` / Academic review. These are examples, not seeded policy. Retire a definition when it should no longer be available for new determinations.
2. Open a student, then **Student programs → More → Academic standing**. New determinations belong to the current primary, active pursuit. Historical pursuits remain available for authorized review and separately authorized corrections below.
3. Add a period, choose a standing, and enter its effective start and optional end. Dates are inclusive and periods cannot overlap. If one period ends August 9, the next can begin August 10. Keep earlier periods when recording the next determination.
4. Optionally record a policy reference, such as the institution's handbook edition and section. Enter the reason for the decision. The institution remains responsible for the underlying assessment; the reference is evidence supplied by staff, not an executable or automatically verified policy.
5. Use **Degree progress** to inspect the existing verified academic review, then return to the standing draft. Its values and reason remain in memory. Staff do not re-enter GPA or earned-credit totals here.
6. Review the complete before/after periods and confirm. A changed draft, changed source, retired/renamed definition or expired twenty-minute review requires another review. Removing a period is an explicit reasoned correction; its earlier accepted facts remain in protected history.

Each pursuit supports up to fifty periods. A retired/renamed definition does not relabel accepted periods. Existing periods can be kept or shortened with their retained labels; extending or replacing them requires choosing a current active definition. Correcting a published label in the library alone never changes a student's standing.

## Recover definition maintenance and manual selection

**Students → Standing definitions** maintains the institution's audited reference library under `sis:standing:configure`. The library and the student editor's **Choose standing** use separate authorized lookups: manual selection requires standing-management authority and offers only active definitions. Search and twenty-item pages preserve entered search text separately from the submitted query. **Retry standing definition read** repeats the failed request; **More definitions** stops after fifty deliberate pages. Narrow the search or reopen the library for further work. Returning from policy setup or an editor preserves the library query/page.

**Add definition** and **Edit definition** retain the raw code, name and availability while saving. Codes are normalized to uppercase and surrounding whitespace is trimmed on the server. A new ULID operation identifies each save; existing definitions require their expected version. A refused save retains the draft. **Keep editing definition** permits corrected values to be saved under a new operation. For an intervening edit, **Compare current definition** shows current values/version beside the unsaved draft. Deliberately choose **Keep my draft with this current version**, **Replace my draft with current values** or **Back to definition draft**. The comparison itself changes no label or student decision.

An interrupted save keeps the same operation, target, expected version and values for **Retry original request**. Fields, cancellation, competing setup and native drawer dismissal remain locked while acceptance is uncertain. A successful retry returns the original saved definition even after later renaming, retirement or reuse of the original code by another definition. The receipt identifies the original result; **Read current standing definition** obtains the present values separately, with its own retry. A failed optional current read does not make the earlier accepted save uncertain again.

The API requires explicit `operation_id`, `id` and `version` fields when saving. Creation supplies null `id`/`version`; updates supply the stable definition ULID and expected positive version. Each accepted normalized instruction and original result are encrypted and bound to their operation, definition and actor in `sis_standing_definition_saves`. The receipt, current row and required audit commit atomically. Current configuration authority and the same authenticated actor are checked on saves and original retries. Altered instructions or damaged/moved receipts are refused. New same-actor saves serialize before inspecting receipts; expected-version and unique-code constraints protect concurrent changes. Native contention/scale remains separate qualification work.

This is ordinary reference CRUD with save recovery. It creates no academic event or standing decision. Existing definitions gain no invented earlier receipt. Retire definitions rather than deleting them; accepted save references and accepted student periods retain their identities. Create a separate definition when institutional meaning changes. Library renaming/retirement never relabels a student's accepted periods, changes GPA/load, updates standing policy automatically or creates a student notice.

Manual selection and nested library returns preserve pending standing dates, optional policy reference and reason. Denied/malformed evidence clears the private task and requires a fresh opening. Closed/replaced selectors and obsolete controls cannot restore a draft; new student decisions still need their own current source/definition review and confirmation. Drafts and operation instructions stay in memory, and the existing CSRF/private no-store/debug-suppression boundaries apply. Institution-approved retention, key rotation/recovery and independent/manual acceptance remain separate work.

## Recover proposal evidence, calculations and history

Registrar review checks the student and pursuit on each read, including the refresh after confirmation. Term searches must match the search text and cursor. Load evidence must match the selected term and page. History checks the requested page and event context before showing prior decisions. A mismatched response clears the review.

In the selected pursuit's **Academic standing** editor, **Choose proposal term** selects the current institutional GPA's posting term when the applicable policy uses term GPA. Cumulative policies require clearing that selection. **Choose recorded load determination** selects a term and a retained observation; it does not substitute today's registered-credit total. Zero credits and an unclassified observation remain explicit evidence. The independent `sis:load:determine` duty is required for this source.

Term searches keep their raw input and submitted query/page separately. GPA and load term searches keep independent positions; each load term retains its own determination page. Return to standing or reopen a chooser without losing the standing dates, optional policy reference or reason. **Retry standing evidence read** repeats the failed query and page. Manual continuations stop at fifty pages; narrow the term search or reopen standing to start again. There is no automatic bulk history read.

**Propose from current GPA** calculates against the selected source identities. A temporary failure offers **Retry standing calculation** with the same inputs. While calculating, period and reason inputs are locked; choosing other evidence retires the earlier calculation. Recalculation replaces the pending proposed period while preserving its effective dates, reference and reason. Changed or incomplete sources require checking selections and recalculating before another comparison; a rejected read does not imply a standing decision was accepted. The server still checks current source, policy, authority and review expiry at confirmation.

**Standing history** retains its selected cursor through refresh, retry and return to the draft. It presents accepted periods and minimized original proposal evidence, including the earlier selected load even if registered credits, grades or today's policy later change. Restricted load evidence remains withheld when its independent duty is absent. History requires `sis:audit:read`; it does not supply a new proposal or change the student's record.

Each registrar history read records an access audit and rechecks the registrar's duties and the selected student and pursuit before returning protected details. If authorization or scope changes during the read, the history is withheld and the read audit rolls back. Students can still open their own recorded standing through the private portal.

Failed opening/history reads have explicit local retries. Denied or malformed current evidence clears the private draft and selections; **Reopen academic standing** obtains current access and source again. Replies from retired tasks, obsolete controls and earlier selections cannot refill a newer task. Drafts, cursor tokens and proposal proofs stay in memory. Browser mutations retain framework CSRF protection and private, no-store responses.

After confirmation, the browser validates the original operation receipt and separately reads current standing. If that required read fails, **Retry original request** retains the same reviewed command and keeps revision/native close locked until recovery. An exact original retry cannot overwrite a later independently accepted correction. Broader backdating/rule extensions, long/native contention, institutional retention and independent institutional/manual acceptance remain separate qualification work.

## Correct a closed pursuit

Grant `sis:standing:correct` in addition to `sis:standing:manage` and `sis:student:read` to the registrar responsible for historical corrections. The new protected duty is independent: ordinary standing management does not imply it, and migration does not add role/user grants. Open the same **Academic standing** editor under the closed pursuit; staff without this duty retain its read-only view.

Correct the periods, enter a reason and confirm **I verified institutional evidence for this historical correction**. Review the complete before/after periods and confirm. The evidence confirmation is bound to the review and retained in `StudentStandingWasCorrected`, in the same pursuit stream as the original determinations. It records the correction now, with the supplied effective dates; it does not invent an earlier recording time or missing past decisions. Current authority, source, definition and expiry checks still apply through the final audit.

The pursuit remains closed. Neither its original standing decisions nor the student's current-program standing, enrollment, activity, charges or advisor access are replaced. A program change does not copy the correction into the new pursuit. Accepted retries return their original result rather than overwriting later corrections. Evidence and protected reasons remain staff-only; students continue to see the retained labels/dates under their own historical pursuit.

## Check standing history

Authorized support staff can use **Students → open student → Student programs → More → Check standing history** for the selected current or closed pursuit. This requires `sis:history:verify`, `sis:audit:read`, `sis:student:read` and `sis:standing:manage`; ordinary ownership/advising access does not grant it. The shared drawer runs only on request, displays minimized verification/limit/change outcomes, records a restricted support receipt and offers **Back to record**. Previous checks remain observations of their recorded point.

A pursuit without recorded standing reports **No recorded standing observed**, with earlier standing explicitly unknown. It does not imply good standing. Recorded/corrected decisions are compared with their complete period projection; a renamed definition does not relabel them. No label, dates, private policy reference, reason or raw event is exposed in the support result. This check changes no standing or academic decision. Trusted operators can use the existing [selected verification command](event-history-foundation.md#selected-standing-and-enrollment-load-verification) for a larger bounded observation; repairs and institutional decisions remain separate authorized work.

## Student and advisor views

Students see **Academic standing** beside the selected pursuit's degree progress in **My campus → Degree progress**. The presentation shows the accepted label and inclusive dates. Earlier/future periods remain available through **Other recorded periods**. Closed pursuits are explicitly identified as historical. No period for the selected date means no determination is recorded; it does not mean good standing, probation or suspension.

Current assigned primary/additional advisors see the same minimal standing presentation in **My campus → Advising** when opening an advisee's program and degree progress. This uses the existing dated advisor/pursuit gate. It does not grant general student-read or editing permissions. Assignment expiry/removal, loss of advisor eligibility, disabled accounts or pursuit changes remove that scoped access. Student endpoints remain strictly owner-only, including when called by a staff account. Staff reasons and policy references are withheld from both student and advisor responses. Advisor reads record metadata-only access evidence.

A program change keeps the former pursuit's standing under its original identity. It does not copy a determination into the new pursuit. Closing a pursuit does not erase its recorded periods or turn them into a withdrawal from the institution.

## Private standing updates

After a registrar confirms a genuine standing change, the student's linked account receives **Academic standing updated**. An explicitly confirmed correction under a closed pursuit produces **Historical academic standing corrected**. Manual decisions and confirmed GPA/load proposals use the same publication path. Review screens, unconfirmed proposals, definition/policy edits and projection replay create no notice. Existing decisions are not backfilled.

Open the workspace or signed-in portal bell, find the standing notice in the combined list, and choose **View academic standing**. The detail verifies the protected determination and shows its retained codes, names and inclusive dates, including past and future periods. Program labels are current. A closed pursuit is identified as historical. An empty determination means that no periods are recorded; it does not imply good standing. This notice does not change registration eligibility, student activity, grades, charges or graduation.

**Back to notifications** returns to the same notification page. Opening a detail marks its displayed revision read; read notices remain until **Delete notification** physically removes the personal notice and read timestamp. Only the latest notice for each pursuit is kept. A later genuine standing change can create another notice, but retrying an already accepted confirmation, reopening a record or replaying its history cannot restore a deleted notice.

Opening or acknowledging a notice verifies the exact standing decision and whether it was a correction. Acknowledgment checks the protected decision again after audit. An unverifiable decision leaves the notice unread.

Notification access is strictly limited to the account linked to the canonical person when the change was accepted. Staff or advisor duties do not grant access to another person's notifications, and replacing the linked account does not transfer old notices. A genuine later decision can notify the new current account. Staff reasons, policy references, proposal calculations and raw events never appear in notification responses or storage. The detail uses the existing owner standing view rather than a second editable record.

Publication, standing projection, protected event and required audit share one transaction, with final owner/source/reference checks. The portable ULID table `sis_standing_updates` holds only routing, operation, version, status and timestamp references. Deletion preserves standing decisions, corrections and minimal administrative audit. No historical backfill, separate journal, external message delivery, report or background worker is introduced. See [notification controls and privacy](workspace-notifications.md#private-standing-updates).

### Open standing for a specific pursuit

Use **Open this pursuit’s standing** from the notice to see the exact program pursuit, not whichever program is primary today. For an active pursuit, the view separates the period in effect on the institution’s current date from earlier and upcoming periods. A closed pursuit shows its retained periods without implying a current determination. No recorded period does not mean good standing. The view does not establish registration clearance or graduation eligibility.

**Find a saved standing decision** opens the original periods for one decision on that
pursuit. Use the reference from the standing notification or request it from the registrar.
The original accepted dates remain available after a correction or a notice deletion.
**Return to current academic standing** refreshes the current periods. The original view
shows the retained standing labels and dates. Staff reasons, GPA proposal evidence and
enrollment-load evidence stay private.

The saved link shows the current verified record even after deleting the notice. **Refresh recorded standing** repeats the same private read without writing, acknowledging a notice or loading other student records. Another account cannot use it, and the view never includes staff evidence.

## Reporting

In Report Studio, choose **Academic standing periods**. Report access requires `sis:reporting:run`, `sis:student:read` and `sis:standing:manage`. Authorized report authors can select retained standing names/codes, dates, current student names/IDs and the relevant pursuit/program. The ordinary report configuration, private sharing, live/static captures and expiry controls apply.

The source has **one row per currently recorded period**, not one row per student. For a determination effective on August 10, filter **Effective from** on or before that date and **Effective through** either empty or on/after it. For headcounts use a distinct student count; several periods or joined registrations must not inflate a count. Pursuit status can distinguish current from closed programs. Person/program labels are current labels; standing labels are retained from the accepted determination.

This source reads bounded projections and does not decrypt or replay event history. It excludes staff reasons, policy references and raw events. Effective-date filtering describes the currently accepted periods; it is not a reconstruction of what staff knew before a later correction.

## Standing on transcripts

In **Transcripts → Transcript setup**, an authorized policy administrator can select **Include recorded academic standing**. This option is off by default and uses the existing encrypted, revisioned transcript settings. It requires the existing `sis:transcript:policy`, `sis:transcript:manage` and `sis:student:read` duties. Ordinary transcript operators need no standing-edit permission to prepare the institution-selected content.

When enabled, new previews and prepared PDF/HTML documents show the retained standing labels and inclusive dates under the primary program pursuit selected at preparation, subject to the definition selection below. The last-selected closed pursuit is supported. Periods that begin after preparation day are excluded. Other pursuits' standing is not imported into this document. With all definitions included, no available period means **No standing is recorded through this date**, not an inferred good standing. Staff reasons, evidence confirmations and policy references are never printed.

Each prepared artifact retains its content choice, cutoff, pursuit reference and verified source version. Changing transcript setup later applies to new preparations; it does not add or remove content from an existing original. Verification of that original uses its retained choice and cutoff. A later day, a renamed library definition, a private reference-only update or a future period beyond the cutoff does not change its printed standing. Pending preparation reviews still bind the complete source context and must be refreshed when it changes.

If a new accepted determination or correction changes standing facts printed in a prepared document, delivery requires fresh preparation. The earlier protected PDF/HTML remains readable, and a repeated accepted preparation still returns its original receipt. If current saved standing rows disagree with protected history, preparation/delivery stop for records review; access to protected originals remains available. Source checks share the existing transcript confirmation, rendering, final-audit rollback and delivery workflow rather than introducing a separate repair queue.

### Choose standing definitions for transcripts

After enabling **Include recorded academic standing**, choose **Standings to include**:

- **All recorded standing definitions** includes every retained standing period within the document's pursuit and preparation cutoff. This preserves the previous enabled behavior.
- **Selected standing definitions** includes periods associated with the definitions you deliberately choose. Pick one to twenty-five definitions. Search and use **More definitions**/**Previous definitions** to browse twenty results at a time; selections and unfinished release checks remain intact when paging or searching. **Remove** changes the proposed selection. Choose **All** explicitly to remove the filter; an empty selected list cannot be saved while standing is enabled.

For example, a fictional institution could include its `HONORS` and `ACADEMIC_REVIEW` definitions while omitting routine `GOOD` annotations. This controls printed annotations only. It does not delete or change the student's standing, degree progress, registration eligibility, activity or financial facts. If no selected period applies, the document says **No selected academic standing is included through this date**; it does not claim that the student has no recorded standing.

Definitions are selected by their stable identity. Renaming or retiring one does not change its membership in the selection or relabel a student's accepted periods. Retired definitions remain available because they can identify earlier recorded periods. Create a new definition when its institutional meaning changes; use renaming for label corrections. Definitions are maintained in **Students → Standing definitions** under their separate setup duty; transcript policy authority does not grant standing-edit authority.

Save setup to apply the selection to future preparations. Temporarily disabling standing retains an existing valid selection for later re-enabling. If setup changes elsewhere, a stale save preserves your draft for explicit reload/review. Edits made while a save is pending remain unsaved in the current drawer after the accepted revision returns. Lost policy authority clears the setup, and closed lookups cannot restore it. No drafts are placed in browser storage.

Each preparation retains its exact selection with the existing protected release evidence. Later setup changes do not rewrite an original PDF/HTML, its accepted preparation receipt or its selection. Current verification and delivery checks use that original selection and cutoff. A legitimate change to an excluded standing period alone does not change the printed standing facts; changed included facts still require fresh preparation as above. Delivery acknowledgements use the current release-check setup and do not replace the original document's content selection.

The selection extends the existing encrypted, revisioned configuration and artifact evidence, with current permissions, ordered reference locks and atomic required audit. Earlier settings/evidence without a selection field retain their actual previous all-definitions behavior when standing was enabled; they are not rewritten. New setup API commands explicitly provide `standing_definitions`: `null` for all, or one to twenty-five distinct definition ULIDs. Omission and an empty selected list are rejected, rather than silently broadening the content choice. The private reference lookup adds no report, student access grant, schema conversion or historical standing event.

### Choose periods and effective-date presentation

After enabling **Include recorded academic standing** in **Transcripts → Transcript setup**, choose **Standing periods to include**:

- **All recorded periods through preparation** includes selected periods whose start is on or before preparation day, including earlier ended periods. This is the default and preserves the previous behavior.
- **Only standing effective at preparation** includes a selected period only when its inclusive start/end contains preparation day. A period ending on that day still applies. This does not print the last expired period or infer good standing when the date falls in a gap.

**Print standing effective dates** is enabled by default. Clearing it prints retained codes/names without each period's start/end. The document's preparation cutoff remains visible; this is a presentation choice, not a change to standing records or staff access. Definition selection and period selection apply together: an effective but unselected definition is omitted, without substituting an older selected period. Empty current selections say **No selected academic standing is included for this date**. Without a definition filter, an empty effective period says **No standing is recorded for this date**.

Both controls retain their draft through definition search/paging, failed saves and temporary disabling of standing. They remain editable during a pending save; later edits stay visibly unsaved and the next save uses the accepted revision. Loss of setup authority clears private controls. No choices are kept in browser storage.

### Preserve presentation on originals and later corrections

A preparation review binds the complete policy, period/date choices, actual standing source and cutoff. A source or setup change requires another review even if the printed result would be unchanged. The protected PDF, accessible HTML, private preview and preparation evidence retain the accepted choices. Subsequent setup edits and later calendar days cannot reinterpret that original. Delivery uses the original cutoff and presentation, together with the current separate delivery-check setup.

A correction that changes an included label, number/order of printed periods, or effective membership at the original cutoff requires fresh preparation before delivery. A date-only correction requires it when dates were printed. When dates were omitted and the same periods remain effective/selected in the same printed order, the existing original can remain current. Changes to expired periods omitted by effective-only mode do not change that original. These rules never alter or erase a standing decision; original artifacts/receipts stay retained, and required audit/source failures roll back coupled writes.

Current settings and new preparation confirmations explicitly retain `standing_presentation` with `periods` (`through_cutoff` or `effective_at_cutoff`) and Boolean `show_dates`. New setup API commands must include both typed choices, even with standing disabled. Earlier encrypted setup packets and document confirmations without this field retain their actual original all-periods/date-visible behavior without being rewritten. Older standing snapshots remain in their original shape and their existing fingerprints remain verifiable. No migration, grant, report or additional event stream is needed.

## Historical and security boundary

`StudentStandingWasRecorded` decisions use one `StudentStanding` aggregate per pursuit in the existing `student_standing` stream type. The same authoritative `sis_history_events` journal protects actor, reason, confirmation time, correlation, exact dated periods, accepted definition identity/labels, prior operation and before-state fingerprint. Effective periods are explicit event facts; the event context records the confirmation time. Unknown earlier standing remains unknown. Migration creates no historical decisions.

`sis_student_standing` is the reconstructible current projection. `sis_standing_definitions` is an audited, revisioned CRUD library of labels; it is not an academic rule engine. Commands use student/definition locks, expected versions, expiring actor/instruction-bound reviews, bounded replay, required audit and one atomic transaction. Completion-time source, authority, definition, expiry and projection checks roll back failed decisions. Repeating an accepted confirmation returns its original receipt even after later changes or closure, without replacing later facts. `StudentStandingLedger` shares selected replay and protected-head/projection verification across maintenance, private reads and the internal transcript source port. Ordinary report/search pages remain bounded projection reads; a transcript without standing selected performs no standing-source verification.

Browser mutations keep framework CSRF; responses remain private/no-store with debug collectors suppressed. Drafts/proofs stay in page memory. Delayed responses cannot replace a later pursuit selection. Migration `20261120000008_CreateSisStudentStanding` adds ULID-based reference/projection tables and independent permissions without rewriting the existing journal. Schema compilation covers the five framework dialects; live multi-engine and institutional acceptance remain separate qualification work.

The migration was applied to the configured DDEV application database on November 20, 2026. All twenty recorded events remained intact; before/after checksums matched for the journal, stream heads and operation receipts. Existing role/user permission-grant counts stayed unchanged. The new tables start empty, with no invented standing or default institutional labels. Focused verification passed 66 PHP tests, nine browser scenarios, real-provider HTTP/CSRF/private-response checks and coding standards for the changed code. Browser scenarios ran with one worker and fictional records.

The follow-up permission-only migration `20261120000009_CreateSisStandingCorrectionDuty` was also applied on November 20. It added the protected correction duty without changing existing grants, transcript setup or documents. The same twenty events and all three history checksums remained unchanged. Connected verification passed 77 PHP tests, nine browser scenarios, real-provider standing/transcript HTTP checks and coding standards for the changed code, using fictional records and one browser worker. No event conversion, new journal or extra recovery workflow was introduced.

## Recover a standing confirmation

Manual standing changes, supported historical corrections and GPA/load proposals use shared private-confirmation recovery. Confirmation retains the exact reviewed rows, dates, reason, evidence acknowledgement and proposal proof until the write and current standing read succeed. An uncertain command or failed current read offers **Retry original request**, with **Keep editing**, Escape and drawer close locked. The server returns its original accepted receipt without creating another standing decision.

A definite refusal disables the obsolete confirmation and permits **Keep editing** with the draft retained. Recalculate a changed GPA proposal and obtain a fresh review; no new proof is silently substituted. Denied private reads or confirmations clear the current context. Closed or replaced tasks ignore late review/save/current-read results, and drafts/proofs stay outside browser storage. The same controls serve [load determinations](enrollment-load.md#recover-a-load-determination) and [registered-credit corrections](registered-credit-corrections.md#recover-a-registered-credit-confirmation).

The [connected load/standing bundle](student-browser-qualification.md#registered-credits-load-and-standing-bundle) verifies stale-GPA refusal, independent load-duty loss beneath a reviewed proposal, original accepted retries, owner standing updates and retained load snapshots. A new quantity determination does not replace the evidence chosen for an earlier standing decision. Standing itself changes no grade, registered quantity, registration, charge or automatic hold. Institutional census/backdating rules and wider standing criteria remain separate work.

### Find the original standing decision

Keep the **Standing decision reference** shown before confirmation. After a lost reply or a failed
current-record read, **Check saved standing decision** opens the original accepted periods without
submitting the command again. An unavailable lookup does not establish that nothing was saved.
Retry the read or resend only the original reviewed request.

After closing the drawer or tab, open **Academic standing** for the same pursuit and choose
**Find saved standing decision**. Only the submitting registrar with current standing and
student-record duties can retrieve it. Historical corrections also require the correction duty.
The receipt identifies the accepted version and periods, including an intentionally empty result.
The registrar receipt and the student's original decision view show the protected recording time
in the reader's time zone, alongside the separately recorded effective dates. A registrar receipt
also identifies a correction to a closed pursuit.
Decisions made from a GPA proposal also show the accepted GPA, assessment date, policy version
and assessment basis. For a decision that used a recorded load, the original load summary
requires current enrollment-load duty. The reason, raw calculation evidence and course rows
stay protected. **Read current academic standing** loads the current periods separately.

Choose **Compare with current academic standing** to keep the original receipt visible while checking the current periods and version. A later effective date can appear in the comparison while the original date and its evidence stay on the receipt. Retry a temporary read failure from the same receipt. A mismatched pursuit or conflicting version clears the private details.

Both student and registrar receipt views verify the protected standing decision after the required audit. A damaged receipt prevents either view from showing the earlier decision.

## Remaining policy work

This completes reviewed manual standing, historical corrections, setup, private display, optional transcript annotations with definition selection, and existing reporting. Reviewed GPA proposals, program/academic-level policies and optional selected-load requirements are implemented below. When a correction changes the GPA behind a decided GPA proposal, the office [reviews that standing again](#review-standing-after-a-correction). Further institutional criteria and graduation decisions remain separate work. Current-record term GPA is supported below. Transcript period selection and date presentation are supported below. [Enrollment-load bands and working reviews](enrollment-load.md) remain independent determinations; selecting one as proposal evidence does not make it an official census decision. Standing itself does not change student activity, account access, registration holds, grades, earned credits, enrollment, charges or graduation. Institutions should not rely on this label alone for automated financial-aid, immigration or other eligibility decisions.


## Reviewed GPA standing proposals

The institution can publish cumulative or term-GPA bands that suggest a standing for a new period. A proposal does not assign standing automatically. An authorized registrar chooses the effective dates, reviews the complete before/after periods, and confirms the determination. The existing manual workflow remains available independently.

### Publish institutional GPA bands

Open **Students → Standing definitions → Standing proposal policy**. Configuration requires `sis:standing:configure` and `sis:student:read`; ordinary standing management does not grant policy configuration. Existing permissions are reused and no role/user grants are added.

1. Create the institution's standing definitions first, then add up to twenty GPA bands and choose an active definition for each.
2. Enter increasing GPA floors between **0.000 and 10.000**. An enabled policy must start at **0.000**. The highest floor met applies, inclusively. For example, floors 0.000 / Academic review and 2.000 / Good standing would place exactly 2.000 in Good standing. These are examples, not seeded definitions or policy.
3. Optionally require a minimum number of **institutional GPA credits**. These are credits used in the verified GPA after retained repeat rules, rather than all registered or earned credits. Undefined GPA never becomes zero GPA.
4. Enable the institutional default, enter a reason, review the current and proposed policy, then publish. You can instead leave the default disabled and enable specific program or academic-level overrides below. Before the first publication the screen explicitly says that no proposal policy is published; the technical version-zero state is not an institutional decision.
5. If another administrator publishes first, refresh the policy version and review the latest rules before replacing them. Refresh, definition search, paging and failed saves preserve the draft, including unfinished numeric inputs. Access denial clears the private policy controls. Nothing is stored in browser storage.

One reviewed publication contains the institutional default and optional program/academic-level overrides. Policy publications retain the chosen definition identities and labels. Retiring or renaming a definition never relabels earlier policies or student decisions. If the currently proposed definition changes or retires, fresh proposals require policy review; disabling the policy remains possible without discarding its retained labels.

### Recover standing policy setup and publication

The policy workspace keeps the institutional default, program/academic-level overrides, enabled choices, GPA basis, raw numeric inputs and reason in page memory. Empty unfinished inputs remain empty. Optional recorded-load maximum/classification values retain their own blank-versus-zero meanings when requirements are toggled or lookup views are opened. **Keep editing**, **Back to proposal policy** and definition/target returns restore the existing draft and focus an editor control. Each definition/target context keeps its own entered search, query and page; reopening a lookup restores that position.

Initial/current policy and definition/target reads offer **Retry standing policy read** for their exact request. A failed comparison offers **Retry standing policy comparison** with the same rules, version and reason. **Refresh policy version** deliberately reads current published evidence while retaining all draft values; review those latest rules before proposing a replacement. Definite refusals disable obsolete confirmations and preserve the draft for another explicit comparison or version refresh. No read or comparison publishes rules.

Program and academic-level search pages verify the requested target type, query and cursor. The next candidate is checked before a continuation is shown. A mismatched page clears the private draft.

**Publish proposal policy** retains the exact publication identity, reviewed rule set, expected version, normalized reason and proof. An uncertain response offers **Retry original request**, locking editing, alternate choices, drawer dismissal and workspace links. The browser validates the original publication identity and next version before acknowledging success. An accepted retry after a later publication returns the original result without restoring old rules. **Review current standing policy** reads current evidence separately, with its own retry; known acceptance does not depend on that optional read. Successful publication consumes the completed draft, while accepted student standing periods retain their earlier evidence.

#### Find a saved standing policy publication

Keep the **Standing policy publication reference** shown in the review. If confirmation is interrupted, **Check saved standing policy publication** reads the original without publishing again. After closing the tab, open **Standing proposal policy** and choose **Find a saved standing policy publication**. Enter the reference to compare the original GPA, load and override rules with the current publication. Returning to the editor restores an unsent draft.

The original publishing account needs the current configuration duty. The lookup verifies the original and current protected operations after audit. It displays the retained rules without the private review reason.

The browser checks bounded rule/override structure, selected identities and source/result agreement. Definition, program and academic-level continuation lists stop at fifty manual pages; refine the search or reopen the policy for further bounded work. Denied or malformed reads/comparisons/receipts clear private drafts and controls. Closing, hiding, replacing or leaving the page retires requests and obsolete controls, including reattached editors or confirmations. A retired reply cannot overwrite a newer workspace. Source errors use translated recovery guidance rather than upstream response text.

The [connected policy recovery qualification](student-browser-qualification.md#standing-proposal-policy-setup-and-publication-recovery-completion-bundle) joins actual GPA and load evidence and student standing to lost publication replies, later policies, program-scoped rules, later disablement and independent-duty loss. The separate lookup uses the retained policy operations. Student proposal evidence recovery is documented in [Recover proposal evidence calculations and history](#recover-proposal-evidence-calculations-and-history). Broader institutional criteria and manual acceptance remain open.

### Configure program and academic-level overrides

From **Standing proposal policy**, choose **Add program policy** or **Add academic-level policy**. Search the appropriate reference library, use **More policy targets**/**Previous policy targets** to page, and select the target. Configuration authority is sufficient; catalog-management permission is not required. Up to twenty distinct overrides may be published together. Choosing an already selected identity reopens its draft rather than adding a duplicate.

Each override has its own enabled choice, up to twenty GPA bands and minimum institutional GPA credits. The same floor rules apply as for the default. **Back to proposal policy** preserves the override, default inputs and reason. Definition lookup, target lookup, review, Keep editing and explicit version refresh retain the draft in memory, including unfinished numeric values. Remove an override to restore the next applicable rule. Disabling an override deliberately prevents proposals for its scope. Review shows the current and proposed default and expandable details for every override before one reasoned publication.

For example, a fictional institution could leave the default disabled, enable undergraduate proposals at a 2.000 good-standing floor, and enable one program at a 2.500 floor. These are examples, not supplied policy. Target identities and labels are retained alongside the bands. **Re-select policy target** refreshes a renamed target or deliberately selects a different target of the same kind while preserving its GPA draft. A target already used by another override cannot be duplicated. A renamed/retired target must be reviewed before an enabled publication; an existing override may retain its old labels while being explicitly disabled or removed. Later reference edits do not rewrite earlier publications or accepted decisions.

### Resolve the applicable standing policy

For the student's current primary active pursuit, precedence is explicit:

1. Use the matching **program policy**, including its enabled choice.
2. Otherwise, use the matching **academic-level policy** from the student's actual assigned, verified published program cohort.
3. Otherwise, use the **institutional default**.

The first matching rule controls both GPA floors and minimum GPA credits. A disabled matching override stops the proposal; it never falls through to a broader enabled rule. Conversely, an enabled override can operate while the institutional default is disabled.

Academic level comes from the assigned retained cohort, not the program code, today's working program definition, a newer unassigned publication, or the selected degree's name. If academic-level overrides exist and no program override matches, an unknown/unverified cohort level requires a records review rather than silently using the default. A verified publication that explicitly has no academic level may use the default. An explicit program override does not require an unused academic-level lookup. Assigning a different cohort requires a fresh proposal even if the GPA and resulting label remain unchanged.

### Propose, review and confirm a new period

Open **Students → a student → Academic standing**, then choose **Propose from current GPA**. This requires the existing standing-management and student-read duties and a verified current primary, active program pursuit. Closed-pursuit corrections retain their separate manual evidence workflow.

The calculation uses that pursuit's selected retained requirements, grading publications, repeat-GPA rules and verified academic work. It evaluates **institutional GPA under the applicable cumulative or term basis**, excluding transfer work even when an overall-GPA policy includes transfers. Failing GPA-bearing work can produce a verified zero GPA. Missing requirements, undefined GPA, incompatible grading, unverifiable history, insufficient GPA credits or replay limits cannot produce a successful partial proposal. A proposal read writes no standing or academic decision.

The new period initially uses the calculation's current date. Complete its inclusive dates and retain or shorten earlier periods as appropriate; periods still cannot overlap. This is a calculation from **current recorded work**, not a reconstruction of GPA at an earlier effective date or a census calculation. A selected-term assessment uses that term’s current recorded work as described below. Effective dates remain the institution's reviewed determination.

When the proposed period starts before the GPA calculation, both the editor and
confirmation explain which date governs the GPA evidence. The saved decision and
standing history show the effective start and calculation date together for the
exact period that used the proposal. Later periods and corrections keep their
own dates. The proposal read verifies that the response belongs to the selected
student and pursuit before it adds a draft period.

The editor shows the proposed label, applied policy scope with retained target code/name where applicable, GPA, GPA credits, calculation date and published policy version. Degree-progress navigation preserves the draft, reason and proposal. **Use manual review instead**, changing the proposed standing, or removing its period clears the proposal evidence from the draft and announces that change. Manual review does not claim a verified GPA proposal. Recalculating replaces the pending proposed period while keeping its entered dates and optional reference.

Review and confirmation recheck the actual source, not merely the resulting standing label. Another completed course with the same GPA, a new publication with identical bands, a cohort/requirements change, an expired review or a retired definition requires a fresh proposal/review. Final required-audit, source, permission and expiry failures roll back the decision, period projections and receipt together. Original accepted retries return their original result after later grade, policy or definition changes.

### Retained evidence and privacy

A confirmed proposal retains its exact institutional-policy publication, rules, requirement publication reference, source fingerprints/positions, institutional GPA totals and compact frozen calculation inputs in protected metadata on the existing standing decision. The frozen grading/repeat settings and attempts reproduce the accepted GPA independently of later working records. Genuine policy replay verifies that the retained bands belong to the named publication. Identity routing binds the evidence to the exact student, pursuit and new period. Existing manual events remain unchanged and do not acquire inferred proposal evidence.

**Standing history** displays the accepted GPA, GPA credits, calculation date, policy version and applied scope with retained target code/name alongside the retained period. The compact attempts, source positions and internal hashes remain protected. Student/advisor standing reads, transcript annotations and the existing standing report continue to expose their established period fields; this adds no report, automated registration hold, activity change, grade, credit, charge or graduation decision.

Calculations share a bounded replay allowance, with a four-MiB/five-cooperative-second read budget and a separate one-MiB retained-evidence limit. At most five hundred frozen attempts are supported. The additive portable migration `20261125000003` creates only a zero-version policy counter; publications and accepted proposal evidence remain in the single protected journal. Native PostgreSQL DDL/preservation is qualified separately from the populated fictional SQLite workflows and bounded browser checks.

### Retain and verify the accepted policy scope

New proposal evidence also records the original receiving program and captured pursuit-stream position. When level rules must be considered, it retains the exact assigned academic-year/program-publication references and that publication's academic-level snapshot, including an explicitly absent level. Bounded historical replay verifies the captured pursuit position and its actual cohort assignment, then authenticates that original program publication. A genuine but unassigned publication cannot replace this evidence. Later cohort moves, new program definitions or policy changes do not reinterpret an accepted decision.

The same standing event, policy stream and protected journal retain these facts; no additional event table, projection field, permission or migration is introduced. Earlier three-field policy publications and standing evidence without scope keep their actual original shape and calculation. Their display explicitly says that scope was not recorded rather than supplying today's program or level. A genuinely unjournaled earlier pursuit can support a program/default rule through its verified immutable student/program identity, recorded with position zero and no invented cohort history; academic-level rules still require recorded assigned-cohort evidence.

Staff responses expose only the applied kind and retained target code/name. Internal program/cohort references, captured stream positions and frozen calculation inputs stay protected. Owner/advisor, transcript and existing report field boundaries are unchanged. No GPA proposal assigns standing automatically or adds a report.

### Choose cumulative or term GPA in each rule set

In **Students → Standing definitions → Standing proposal policy**, choose **GPA basis** in the institutional default or a program/academic-level override:

- **Cumulative GPA** uses the verified institutional work in the current receiving pursuit. This preserves the earlier behavior.
- **Term GPA** uses only verified institutional work posted to the term staff select when preparing a proposal. The same retained grading and repeat rules apply within that term; grades outside it cannot replace an attempt in this calculation.

Each rule set has its own basis, bands and minimum GPA credits. Program → assigned-cohort academic level → institutional-default precedence still selects the complete applicable rule set. A matching program rule can therefore use cumulative GPA while a broader rule uses term GPA. The highest met GPA floor applies as before. Minimum GPA credits are measured after repeat rules within the selected basis: six cumulative credits cannot satisfy a six-credit term minimum when only three qualify in that term.

Definition and target lookup, Back to proposal policy, version refresh and rejected reviews preserve the chosen basis with the rest of the draft. Publication review shows the current and proposed basis. Changing it creates a new genuine publication under the existing permissions, expected-version and audit rules; earlier publications and accepted decisions remain exact. No sample institutional policy is seeded. Earlier rule sets without `gpa_basis` retain their actual original cumulative meaning; new editor commands send `cumulative` or `term` explicitly.

### Select a posting term and calculate standing

Open the student's **Academic standing** editor. For a term-based policy, choose **Choose proposal term**, search or page through twenty calendar references at a time, and use the desired posting term. **Back to academic standing** preserves the draft and reason. These are current calendar reference labels, not evidence that the student has qualifying work. The chooser needs standing-management/student-read authority, without catalog-management authority. Closed or non-primary pursuits retain their separate manual correction workflow.

Choose **Propose from current GPA**. A term policy requires a term; a cumulative policy requires clearing it. This prevents a selected term from being silently ignored or missing selection from becoming cumulative GPA. An empty term has undefined GPA and cannot produce a zero-GPA determination. Verified failing GPA-bearing work can produce zero GPA normally.

Term membership uses the academic record's verified **posting term**, including a reviewed posting-term correction, rather than the original registration term, course dates, completion date or today's section setup. Work remains scoped to the receiving pursuit. Transfer awards remain outside institutional GPA even if an overall-GPA policy counts them. Work from a previously graduated program still needs formal receiving transfer approval, including same-institution work; choosing a term does not bypass that policy. Current source history must be verified before selection; choosing a term does not hide inconsistent or unknown academic history.

This is **current recorded work in the selected term**, not GPA as known at that term's end or an earlier historical cutoff. The calculation does not require or infer that the term is complete. Retained repeat rules operate within the selected term; cumulative degree-progress and undergraduate-to-graduate registration GPA rules remain separate and unchanged. Effective standing dates still require staff review and confirmation.

Changing or clearing a selected term removes the pending proposed row and its proof. Entered effective dates, optional policy reference and reason remain available for the next calculation, which replaces that pending proposal without duplicating it. **Use manual review instead** retains its existing explicit behavior. Private controls clear on lost chooser authority; late responses cannot replace a later record. No draft or proof is stored in browser storage.

### Retain and verify the accepted GPA assessment

New protected proposal evidence records the cumulative/term basis. Term evidence additionally retains the selected posting-term identity, its calendar code observed at calculation, and the verified posting-term identity on every frozen contributing attempt. Typed replay rejects missing/mismatched basis, mixed terms and transfer attempts in a term assessment, then recomputes GPA from the compact frozen inputs using the published rules. The same standing event, policy root, journal, bounds and original receipts are used; there is no new projection, schema or report.

Unaccepted proposals bind the exact term, label, source and policy. Posting corrections, calendar-label changes, new policy publications or other captured source changes require a fresh proposal even when GPA/band are unchanged. Final audit/source/authority failures roll back coupled source changes, the standing projection and receipt together. Accepted retries and history retain their original assessment after later term-label, posting, grade or policy changes.

Staff proposal/history summaries show only the applied basis and retained term code in addition to the existing minimized GPA evidence. Posting-term identities, attempts and source positions stay protected. Earlier evidence without assessment remains genuinely cumulative and is not rewritten. Student/advisor standing, transcript annotations and existing reports keep their established period-only fields; this adds no report, registration rule, credit, charge or automatic standing decision.

### Require recorded load for a standing proposal

In **Standing proposal policy**, an institutional default, program override or academic-level override may enable **Require a selected load determination**. Configure an inclusive minimum of registered credits, an optional inclusive maximum and an optional exact load classification code. Credit bounds support three decimals from 0 to 999.999. A blank maximum imposes no upper bound; a blank code accepts any classification, including an explicitly unclassified determination. To require only a recorded determination, use minimum zero and leave both optional fields blank.

The classification is the code retained by the selected determination, such as an institution-defined `FULL`. It is not looked up or reinterpreted under today's load policy. The institution must choose its own codes and thresholds. Each override has its own load requirement; existing program → cohort academic level → institutional precedence remains unchanged. Publish through the existing reasoned review/confirmation. Earlier policies with no requirement retain their GPA-only meaning. To remove the requirement from a new publication, clear its checkbox; an explicit null or incomplete API object is rejected rather than silently treated as removal.

This rule gates GPA proposals. Independently authorized manual standing review remains available; it does not pretend to have calculated GPA/load proposal evidence. The rule does not automatically change standing, student activity, registration, financial aid or graduation eligibility.

### Select and retain the load evidence

In the student's current pursuit **Academic standing** drawer, use **Choose recorded load determination**. Staff need both the ordinary standing/student duties and independent **`sis:load:determine`** authority. Select a term, then a dated record from the existing ten-item determination history; More/Previous controls retain the selected term. The picker shows each determination reference, retained date, registered-credit total and classification, without reopening source course details. Use the reference to distinguish records with the same date and quantities. It returns to the same standing draft with its reason and effective dates intact.

Choose a determination only if the applicable published policy requires it. GPA-only policies reject an extraneous load selection. **Clear load determination** removes the selection. Choosing, clearing or changing either source requires a fresh proposal; it never writes standing. Selecting a different source preserves the proposed period's draft dates and reason. Term GPA requires the load record to belong to the same selected posting term; cumulative GPA uses the explicitly selected determination's term. A record for another student/pursuit, a future determination, missing/damaged evidence or an unmet bound/classification stops the proposal.

The selection is deliberate: the system does not choose the latest record or infer an official census date. A later registration, credit change, load policy publication or newer determination does not recalculate that earlier record. Staff must select the institutionally appropriate dated determination. GPA still uses the existing verified current-work assessment; a dated load record does not reconstruct earlier GPA or establish eligibility on an earlier date.

Calculate the proposal, complete its effective dates, then review and confirm through the existing standing flow. The proposal proof binds the exact record ID and full accepted snapshot alongside its original GPA inputs and policy. Authenticated source/projection checks share the existing event/byte/time allowance. Confirmation rechecks current duties and the same source before and after the required audit; failure rolls back the decision, projection and receipt. A changed review is refused, while original accepted retries retain their original result after later records or review expiry. The selected determination is never updated by this workflow.

Accepted staff history displays minimized retained load evidence. Staff who later lack enrollment-load duty see a restricted-details explanation while retaining otherwise authorized standing/GPA history. Student/advisor standing responses receive no proposal input snapshot, reasons or load-source references. Access loss clears private drafts and requires reopening; late detached picker/calculation replies cannot restore them. Working selections remain in memory, with Bootstrap controls, keyboard support and narrow/enlarged-text reflow.

The existing standing/policy events carry optional protected evidence; older absent shapes remain unchanged. No backfill, new journal, permission grant, projection, table, migration or background job is required. Institutional date-selection rules and broader standing criteria remain separate roadmap work; corrections to GPA behind a decided proposal are reviewed as described in [Review standing after a correction](#review-standing-after-a-correction).

## Review standing after a correction

Past terms are never reopened; a grade or credit entered in error is fixed with the existing grade, credit or posting-term correction, and the original stays in the academic history. If such a correction changes the GPA behind a standing that was already decided from a GPA proposal, the office reviews that standing again. Standing never changes on its own.

**What is checked.** Every change to a student's academic record queues a check in the same transaction. The scheduled task `sis:standing:correction-reviews --apply --limit=50` runs every minute and checks queued students in batches, each under the student lock. For each standing period still recorded that was decided from a GPA proposal, it recalculates the GPA from the decision's own work with today's corrected grades and credits:

- A **cumulative** decision uses the same attempts it counted. Work recorded later, such as a following term's courses, is not added, so each decided period keeps its own scope. A correction to a course counted by several decisions opens a review for each of them.
- A **term** decision uses the work now posted to that term, so a posting-term correction that moves a course into or out of the term is followed, and corrections to other terms are not.
- The recalculation uses the **policy publication, grading and repeat settings retained with the original decision**, not today's policy. Undefined GPA stays undefined, never zero.

If the recalculated GPA differs from the recorded one, one review item opens for that period. Further corrections before the office decides refresh the same item instead of adding another. A correction that leaves the GPA unchanged, or that only touches work the decision did not count, opens nothing. If the period itself is later removed or replaced through the standing editor, its open review closes as replaced.

Manual standing decisions, and decisions recorded before GPA proposals existed, retained no GPA evidence, so the system cannot tell which corrections affect them and opens no review for them. A student whose academic history cannot be verified is not checked; their queued changes stay queued and are checked again on later runs.

**Reviewing.** Open **Students → Standing reviews** with `sis:standing:manage` and `sis:student:read`; no new permission is added. Opening the list and each review is audited. A review shows the period, the original decision with its GPA, GPA credits and calculation date, any earlier review of the same period, the corrected GPA, the retained policy version and basis, and the standing that policy now gives. Choose one:

- **Keep the earlier standing.** No standing decision is recorded. The review keeps who decided, when and the encrypted reason.
- **Change the standing to** any active standing, including one that differs from the recalculated outcome, since the institution made the original mistake. This records a new standing decision for the same period in the student's standing history, with the reason. The original decision and its GPA evidence stay in history. The student's existing standing notice is created as for any decision.

A reason is always required. The review version and the student's standing version must still match what was shown; otherwise the screen asks to reload. Repeating a confirmation after a lost reply returns the original result. A closed program's period can be changed only with `sis:standing:correct`, as a historical correction; staff without it see the review read-only. An active pursuit that is no longer the student's current primary program can be kept but not changed, matching the standing editor. The review screen offers only the choices the server will accept: for a pursuit that is no longer primary it hides **Change the standing to** and explains that the standing can only be kept, and for a closed program without `sis:standing:correct` it explains that someone with that duty must resolve it. Both use the same program checks as the change itself.

After a review is resolved, a later correction is compared with the GPA that review considered, so the same correction does not reopen it.

**Students** do not see open reviews. They see a changed standing through their ordinary standing view and notice once the office records it. Later decided terms are never changed automatically; each has its own review when its own GPA changed.

The support tables `sis_standing_rechecks` (a queue of students to check, emptied as they are checked) and `sis_standing_correction_reviews` (migration `20261229000001`) hold no academic facts of their own. Standing decisions stay in the single protected event journal.

## Recover a standing view for one pursuit

Use the internal pursuit reference to inspect without writing.

```sh
php codex sis:projections:standing --pursuit=PURSUIT_ULID --json
```

If inspection reports `needs_reconciliation`, preserve the original evidence and drain writers. During maintenance add `--apply`, then repeat inspection and expect `ready`. The command verifies the selected standing history, retained proposal evidence and current student-to-pursuit assignment. It restores only the disposable standing rows, preserving recorded periods, labels, decisions, and the original journal. After reopening, verify the ordinary authorized standing read and correction.

`not_tracked` is not permission to create standing from present rows. Journal damage, ambiguous routing, an exceeded replay allowance or changed evidence stops recovery. The command does not determine a new standing, recreate transcript originals, or post anything to academic credit or finance.

## Restore the standing proposal policy checkpoint

Use this repair when the institutional standing proposal policy fails to load because its version checkpoint is missing or stale.

```sh
php codex sis:projections:standing-policy --json
```

Inspection verifies the published policy history and its operation receipts. For `needs_reconciliation`, preserve a matched backup, drain writers and repeat with `--apply` during maintenance. Reinspect for `ready`, then confirm the authorized policy view shows the latest accepted publication.

The [pursuit standing repair](#recover-a-standing-view-for-one-pursuit) verifies every original standing operation receipt for that pursuit, including earlier decisions. A missing receipt stops recovery and reports the operation-receipt failure stage. Once verified, the repair restores the current standing periods. The original confirmation remains available through the ordinary receipt workflow.

Isolated PostgreSQL passed **3 tests with 51 assertions** across standing and related SAP recovery. The standing case covered read-only inspection, missing and stale policy checkpoints, refusal on a missing earlier standing receipt, and an original confirmation retry after recovery. The focused local suite passed **38 tests with 229 assertions**.
