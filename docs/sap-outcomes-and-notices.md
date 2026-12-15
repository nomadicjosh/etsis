# SAP outcomes, warnings and notices

Financial aid staff can now record a SAP outcome from a completed [documented assessment](satisfactory-academic-progress.md), identify the following enrolled payment period, issue a qualifying one-period warning, and retain the exact student notice. Staff record actual completed delivery through the institution's approved process; students can read and explicitly acknowledge their own notice in the portal. Incorrect outcomes and delivery records have separate reasoned void/replacement paths.

This completes the **assessment → SAP outcome/warning → retained notice → delivery record or actual owner acknowledgment → correction** workflow. The [appeal and academic-plan workflow](sap-appeals-and-plans.md) now adds actual requests, probation, agreed finite plans, amendments and monitoring. General federal eligibility and packaging/disbursement remain open in the [development roadmap](development-roadmap.md). A positive SAP outcome alone does not authorize an award or payment.

## Publish the decision settings first

Open **Students** or **Student accounts → SAP policies → Publish/Revise SAP policy**. Select **Enable outcome decisions and student notices for this publication** when it will support decisions. Choose whether one-period warnings are permitted and enter **Student notice instructions for recovery, appeals and contacting the aid office**. Instructions must reflect the approved written policy; they are not evidence notes. The published policy view shows the settings and notice instructions.

Warnings can be enabled only when the publication specifies evaluation after every payment period. The service retains explicit institutional settings rather than assuming an institution offers warnings. Read the official [34 CFR 668.34(a), (b) and (c)](https://www.ecfr.gov/current/title-34/subtitle-B/chapter-VI/part-668/subpart-C/section-668.34) for evaluation cadence, one-period warning/probation and notification requirements. This implementation records the supported SAP decision; it does not qualify every policy requirement in that regulation.

Older publications without these settings remain unchanged facts. Publish an actual revision and deliberately use that publication in a new or corrected student assessment before recording an outcome. Editing today's policy does not add instructions or warning authority to an earlier assessment or notice. Policy retirement likewise leaves retained instructions intact.

## Open the student's case

Open a student → **More → Satisfactory academic progress → SAP decisions and notices**. The portal entry is **Degree progress → Satisfactory academic progress → SAP decisions and notices**. The existing Bootstrap action menu and contextual return buttons keep navigation tied to the student and assessment.

| Staff duty | Required permissions |
| --- | --- |
| Read cases, original notices and history | `sis:aid:sap:read` and `sis:student:read` |
| Record/review outcomes or void a mistaken outcome | Read duties plus `sis:aid:sap:decide` |
| Record completed delivery or void an incorrect delivery record | Read duties plus `sis:aid:sap:notify` |

The migration adds independent duty definitions and their self-implications; it grants no user or role authority. Owners need no staff permission to read or acknowledge their own notice. Every request checks the current signed-in owner or actual current SQL staff duties. Staff reasons, prior-position references, delivery evidence and source internals are omitted from owner output.

There is one continuing case per actual program pursuit. Use **Record SAP outcome** for its first decision; open the existing case for a later or corrected outcome. Initial duplicates are refused. Distinct pursuits remain separate cases.

## Record the outcome and covered period

Select the current, non-voided assessment and the following enrolled payment period. The assessment must have complete GPA, pace and maximum-timeframe measurements plus a policy publication with outcome settings. Blank GPA/zero-attempt pace cannot establish a complete decision, even if another measurement already fails. All periods and policy applicability remain subject to the staff review described in the assessment guide; recorded cumulative totals require the explicit qualification described in the coursework guide.

The covered period is an explicitly selected institutional term with finite dates, beginning after the assessed period ends. Staff attest that all applicable enrolled payment periods, including intervening/summer periods, have been reviewed and that the policy applies. This attestation must be supported by the institution's records; the selector does not infer the next enrolled period from the calendar.

Enter the actual decision date, on/after the documented assessment date and no later than today or the covered period's end. Historical decisions can be recorded with their actual date while retaining today's attributed recording timestamp. The case records a SAP position for this one named period, not an ongoing approval for future periods or proof of general eligibility.

All measured standards passing produces **SAP standards met**. Failed standards produce **SAP requirement not met**, unless staff deliberately requests a permitted warning. Staff cannot override a numeric result into satisfactory status. The review displays the assessed period, assessment revision, prior position, covered period/dates, outcome, actual decision date and exact published notice instructions before confirmation.

## One-period warning controls

A warning requires every-payment-period review, enabled published warning authority, a passing maximum-timeframe comparison and a verified satisfactory prior position or a verified first evaluation. Unknown earlier history cannot support a warning. The maximum-timeframe hard stop uses an appeal process where applicable; this workflow does not waive it.

For an opening case, choose **Earlier position unknown**, **Verified first SAP evaluation**, or **Documented satisfactory prior evaluation**. The latter two require a non-sensitive reference to the complete external review. This records a genuine opening declaration with its attribution; it does not manufacture historical SAP events. Staff must verify that an older satisfactory result is applicable and that no intervening enrolled period was omitted.

Once the case advances, the service uses its genuine previous outcome and decision revision. The new assessment must cover the payment period named by that prior decision. Staff cannot substitute a new opening position, skip that review, reset the case by changing policy, or grant consecutive warnings. A corrected outcome for the same assessment period keeps its prior case basis. If a warning was recorded for that review, a correction or void/replacement cannot move it to another payment period.

The FSA handbook describes warning as temporary and distinguishes it from probation following a successful appeal. Academic plans require their own conditions and follow-up; neither is an extension of warning. See the official [2026–27 FSA Handbook, Volume 1, chapter 1](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol1/ch1-school-determined-requirements). Actual appeals, plan agreements, probation and plan monitoring are available through the [connected workflow](sap-appeals-and-plans.md).

If a first or replacement outcome or a void may already have been recorded, **Retry original request** recovers the exact reviewed decision. Once accepted, **Retry current SAP decision** only reads the case. A refused review can be refreshed against the actual case and chosen assessment. If the assessment revision changed, staff must reselect it and recheck period coverage. A different current notice replaces the stale draft rather than carrying the earlier decision forward. Loss of decision authority clears the draft.

## Notice delivery and owner acknowledgment

Each genuine outcome decision creates a new retained notice identity with its exact outcome, covered period, actual decision date and original published instructions. The case shows **Notice follow-up required** until an actual delivery record or an owner's explicit acknowledgment exists. Merely opening a case or reading the portal does not create an acknowledgment event.

Use **Record completed notice delivery** only after the institution has actually delivered this exact notice. Select email, postal mail, in person or an approved institutional system, then provide the actual date, non-sensitive delivery reference, exact-notice attestation and a staff reason. The receipt does not send email or claim a provider accepted it. A later correction produces another notice and resets its follow-up; an older receipt cannot close the new notice.

In the portal, the actual owner opens the full notice, chooses **Acknowledge this notice**, then confirms. The protected event records the actual authenticated actor and date. It acknowledges reading, not an aid-package acceptance, appeal waiver or agreement with the decision. A repeated read is unchanged; an already accepted request retry retains its original receipt. An old review cannot acknowledge a different later notice.

If an outcome page or notice cannot load, **Retry SAP notice read** rereads that same selection. A failed continuation keeps the last loaded page available. **Back to SAP decisions** rereads the same page and returns focus to the original notice when it is still there. Denied or mismatched reads clear the private view.

If the acknowledgment response is lost, **Retry original request** resends the unchanged reviewed command for the same notice. When the server confirms acceptance but the current notice cannot load, **Retry current SAP notice** performs only a read. The dialog retains the pending acknowledgment until its result is known. If staff have issued a replacement in the meantime, the student sees that the earlier acknowledgment was recorded and does not apply to the replacement.

For staff delivery records and delivery corrections, **Retry original request** recovers the same reviewed receipt after an interrupted confirmation. Once acceptance is known, **Retry current SAP delivery** only reads the case. If a confirmation is refused, **Refresh SAP delivery details** checks the exact notice and receipt before allowing a new review. If the notice has been replaced or the target receipt already corrected, the form returns to the current case instead of carrying the old attestation forward.

This workflow supports documented external delivery and actual portal acknowledgment. Institutions must use their approved notification process and determine its suitability for required notices. It does not add a bulk sender, new bell category, silent email claim or automatic federal reporting.

The owner’s notice history checks recorded dates and verifies that each void refers to an earlier delivery entry. If a date or delivery reference cannot be verified, the screen clears the notice and its acknowledgment action.

## Correct mistakes and preserve earlier facts

An assessment correction does not rewrite the outcome. The case shows that its supporting assessment changed and requires review before staff rely on it. Use **Review the next or corrected outcome** to record the current source and a new notice. Previous outcomes, instructions and delivery/acknowledgment facts remain in history.

Use **Void mistaken outcome** for a decision recorded in error. It preserves the original notice and all delivery history; a reviewed replacement may follow. It cannot move a previously recorded warning forward. A covered-period correction after voiding a non-warning remains an explicit attributed decision, subject to the same review and chronological controls.

Use **Void mistaken delivery record** to correct only an incorrect receipt. The service identifies its original revision, retains the evidence and requires an actual correction date and reason. If no other active delivery or owner acknowledgment remains, notice follow-up becomes pending again. Record the corrected completed delivery separately. Duplicate active receipts and repeated receipt voids are refused. Voiding a delivery does not invalidate an actual owner acknowledgment or change the SAP outcome.

Changes to fields invalidate a browser review. Changed sources, current authority, owner identity, expired reviews and competing versions are rechecked at confirmation. Failed confirmations keep the draft unless access has been lost; access loss clears private controls. No private case facts, references or proofs are stored in browser storage.

## Storage, installation and qualification boundary

`SapOutcome` / `SapOutcomeWasRecorded` use one `sap_outcome` stream per pursuit in the existing protected `sis_history_events`, with expected versions, actor/source-bound twenty-minute reviews, original-operation receipts, bounded replay and atomic required audit/header writes. No earlier decisions or notices are synthesized from current rows. Policy/student measurements remain in their existing assessment streams.

The new ULID table `sis_sap_outcomes` is a reconstructible routing header, with student/pursuit, current SAP status, notice-follow-up flag and verified version/event/hash. It holds no GPA, measurements, notice body, staff reason or evidence reference. Replay validates original assessments and policy publications, acknowledgment attribution and decision/receipt transitions. Corruption fails closed.

Selected cases and related sources share event/byte/time limits; directories use twenty-row keyset paging with a shared budget. Browser mutations retain CSRF protection, owner reads enforce canonical ownership, and responses remain private/no-store without debug collectors. Migration `20261128000014_CreateSisSapOutcomes` adds the empty routing table and two duty definitions/self-implications without role grants, policy defaults or institutional cases. All five supported schema compilers and populated repeat/preservation checks are qualified; broader native contention/load and institutional federal acceptance remain open.

Active appeals, pending offers and agreed plans must be resolved through their [own review or correction paths](sap-appeals-and-plans.md#amend-or-correct-a-plan) before ordinary outcome replacement/void. Each actual appeal/plan result creates a new retained notice and reuses the delivery/acknowledgment controls above.

When an assessment uses [recorded coursework](sap-recorded-coursework.md), relevant source changes also set its review-needed flag. A fresh outcome or current-source appeal/plan action requires a corrected assessment. The earlier outcome and notice remain retained; adding later-period enrollment alone does not invalidate the previous period’s measurements.

[Program SAP schedules and progression standards](sap-policy-schedules-and-progression.md) now support exact program/date matching with retained catalog-cohort and recorded enrollment-load categories and optional cumulative credit-based GPA/pace thresholds. Assessments retain the applied selection and band; existing outcome and plan reviews use those measured results. Full category/program/calendar eligibility and remaining-requirement qualification still require institutional review.

[Catalog-cohort and recorded-load applicability](sap-policy-schedules-and-progression.md#match-catalog-cohorts-and-recorded-load-categories) matches disjoint categories using genuine retained evidence. Later cohort changes block fresh outcome/plan use of an old assessment until reassessment; original decisions remain readable. Additional categories, automatic program/calendar/year derivation and complete remaining-requirement qualification remain separate work. The supported documented stage and second-year GPA checks are described in the academic-year guide below.

[Reviewed academic-year applicability and second-year GPA](sap-academic-year-reviews.md) now retain explicit program-length rules, actual stage/calendar attestations and a numeric qualitative checkpoint. Existing outcomes and plans consume the combined GPA result. Automatic year/calendar derivation, comparable non-GPA standards and complete remaining-requirement qualification remain separate work.

## Restore student SAP assessment and outcome views

Use this procedure for a missing or damaged student assessment or outcome view. Select the original internal assessment or outcome ULID from the accepted decision.

```sh
php codex sis:projections:sap --assessment=ASSESSMENT_ULID --json
php codex sis:projections:sap --outcome=OUTCOME_ULID --json
```

Inspect each affected scope. If inspection reports `needs_reconciliation`, preserve a matched backup, drain writers and repeat the same command with `--apply` during maintenance. Reinspect for `ready` and open the authorized assessment or outcome view.

Assessment recovery verifies the protected assessment and its original receipts. Outcome recovery also verifies the exact assessment version retained in the decision and restores the current notice status from recorded delivery and acknowledgment events. The repaired views reflect the original academic measurements and aid decision. For damage to protected history or receipts, follow the [emergency recovery runbook](emergency-history-recovery.md).

Isolated PostgreSQL passed **3 tests with 49 assertions** across SAP and related student recovery. The SAP case verified read-only inspection, refusal on a missing assessment receipt, rollback when maintenance ended, and student acknowledgment of the original delivered notice after recovery. The focused local suite passed **16 tests with 176 assertions**.
