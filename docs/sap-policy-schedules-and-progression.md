# SAP policy schedules and progression standards

An institution can publish one program SAP schedule, match an assessment to the exact applicable policy publication, and vary cumulative GPA and pace thresholds by cumulative credits. This completes **policy publication → program schedule → matching → applied progression band → assessment/correction → private student view**. It connects to the existing [recorded coursework](sap-recorded-coursework.md), [outcome and notice](sap-outcomes-and-notices.md), and [appeal and academic-plan](sap-appeals-and-plans.md) workflows.

These are institutional policy tools. Staff must still qualify the program, student category, credit unit, applicable coursework, evaluation cadence and remaining requirements. Matching does not establish federal eligibility or authorize funding. Catalog-cohort and recorded enrollment-load categories can be matched explicitly as described below. Other category types still require deliberate manual selection.

## Publish progression standards

Open **Students** or **Student accounts → SAP policies**. Publish or revise the approved policy and optionally select **Use credit-based progression standards**. Choose cumulative SAP **attempted** or **completed** credits as the basis. Add one to twenty bands, each with a positive starting credit value, minimum cumulative GPA and exact completion-pace numerator/denominator. The institution supplies every value; no thresholds are seeded.

The base policy GPA and pace apply below the first band. Each band starts inclusively and ends just before the next boundary; the last has no upper boundary. Boundaries must increase without duplicates. **Sort by starting credits** is an explicit editing action; confirmation never silently reorders a publication. Credits and GPA retain three decimal places and pace uses exact integer comparisons.

A fictional policy might use:

| Cumulative attempted credits | Minimum cumulative GPA | Minimum cumulative completion pace |
| --- | --- | --- |
| Below 30 | 1.500 | 1/2 |
| 30 to below 60 | 2.000 | 2/3 |
| 60 or more | 2.500 | 3/4 |

At 29.999 attempted credits the base standards apply; at exactly 30 the second row applies. With a completed-credit basis, the student's completed total selects the band, while pace still compares cumulative completed credits with cumulative attempted credits. The maximum-timeframe calculation remains program-wide. A missing GPA remains unknown rather than becoming zero or passing automatically.

Every assessment retains its applied band, exact thresholds and basis total. Existing policies and assessments gain no progression settings through this feature; only a genuine new publication or assessment records them. Editing today's policy does not recalculate an earlier assessment, outcome or plan review.

## Publish a program schedule

From **SAP policies → Program SAP schedules**, select a program and choose **Publish program SAP schedule**. Supply a schedule name, availability and one to twenty periods. Each period contains:

- **Review-period end on or after**: the inclusive lower date.
- **Review-period end on or before (optional)**: the inclusive upper date, or blank for an open-ended period.
- **Scheduled policy publication**: an exact available publication for this program.

Order periods by start date. Inclusive periods may overlap only when their category scopes are disjoint. Several disjoint categories may each have an open-ended period. Gaps are allowed, but matching refuses a review period in a gap. No policy is guessed from the evaluation date, latest edit or another program. Use **Sort by start date** when deliberately rearranging draft rows.

For example, a period ending December 20, 2026 matches a schedule window covering that date even when staff evaluate it in January 2027. The schedule retains the original policy revision and name. Publishing a later revision of that policy does **not** move the schedule. Revise the schedule explicitly to use the new publication. New entries require a current active publication for the program; a revision may keep its previously scheduled publication.

Review and confirm with a private publication reason. Any form edit invalidates the review. **Revise program SAP schedule** can change future windows or retire the schedule by clearing **Enable this program schedule**. Retiring the schedule, or retiring the selected policy, prevents fresh matches. Earlier selections and assessments remain readable. Retained schedules show the original periods and publication names.

If a confirmation reply is lost, **Retry original request** recovers the exact schedule publication. Once accepted, **Retry current SAP schedule** rereads it without publishing again. **Refresh program SAP schedule** checks the actual schedule after a refusal. It preserves the draft dates and entries when the same schedule is current, but staff must reselect a changed policy that was not already retained by the schedule. If another staff member has revised the schedule, refresh opens that publication instead. Losing policy-management authority clears the private form.

### Find a saved SAP publication

Keep the **SAP publication reference** shown during policy or schedule review. After a lost reply, choose **Check saved SAP publication** to verify it without submitting again. After closing the tab, reopen the same SAP policy or program schedule and choose **Find a saved SAP publication**. The receipt compares the original and current rules or periods, including a retirement. The submitting account must still have policy-management authority. The read verifies protected evidence after audit and preserves the policy selection on each recorded student assessment.

There is one schedule per program. Each period can apply to everyone in the program or to the explicit categories below. Demographic, special-program and other category types remain outside automatic matching.

## Match catalog cohorts and recorded load categories

Within a schedule period, enable **Limit this period to student categories**. Select a **Catalog cohort**, enter an exact **Enrollment-load classification code**, or use both. The cohort is the academic year retained by the student's assigned program curriculum; it is not the student's current year of attendance or the year of the review period. The choices use the actual academic-year identities and labels. The load code must agree with the institution's published enrollment-load bands, such as an institution-defined `FULL` or `PART`. Codes are case-sensitive; the schedule does not invent thresholds or translate labels into codes. Confirmation requires at least one category, and matching requires actual qualifying evidence.

Blank selectors mean any value for that dimension. For example:

| Same review-date window | Catalog cohort | Load code | Result |
| --- | --- | --- | --- |
| 2026-01-01 onward | 2024–25 | FULL | Exact policy A |
| 2026-01-01 onward | 2024–25 | PART | Exact policy B |
| 2026-01-01 onward | 2025–26 | Any | Exact policy C |

These rows are disjoint. An overlapping unrestricted row would intersect them and is rejected. There is no priority, specificity ranking or silent fallback. A missing category, uncovered code, unknown earlier cohort or unmatched date requires review.

The cohort must come from a genuine recorded program assignment or cohort change. A current curriculum row or entry-term date alone cannot establish missing earlier history. Record a reviewed cohort decision in the student's program pursuit when needed. Matching uses the genuinely recorded cohort assigned at the time of this review and retains its actual stream position and catalog identity. It does not infer which cohort applied on an earlier period-end date; earlier cohort decisions remain verifiable after later changes.

If the matching schedule requires a load classification, staff with current **`sis:load:determine`** authority enable **Use a recorded enrollment-load category**, select **Load recorded determinations**, and choose the actual retained determination for the same student, pursuit, program and review period. Ten-record pages include the actual date, classification and registered credits. Unclassified determinations cannot supply a category. Both period identity and original start/end dates must agree; a determination from another student, pursuit or period cannot be borrowed.

The institution decides which actual determination its written SAP policy uses. The system does not choose the latest determination automatically, infer a census, recalculate an earlier classification from today's registrations, or certify attendance. The selected record retains its original credits, policy bands and classification after later drops or policy revisions. Retain or deliberately select the appropriate evidence when correcting an assessment.

The matching preview and confirmed assessment show **Retained category evidence**. Changing the pursuit, period, selection method or selected load clears the pending match and review. Matching, review and confirmation recheck actual source history and current SQL duties. Unrestricted schedules continue to work without cohort evidence or load authority.

## Match, review and correct an assessment

Open a student → **More → Satisfactory academic progress → Record SAP assessment**. Choose the program pursuit and completed review period, then set **Policy selection method** to **Match the program schedule**. Select **Find applicable SAP policy**. The publication control becomes read-only, and the result displays the selected policy and date window. Changing the pursuit, period or selection method clears the match; obtain a fresh match before reviewing.

The server matches the completed period's retained end date and configured categories, verifies the actual program schedule, policy and category history, and rechecks them during assessment review and confirmation. Missing, retired, changed or corrupt sources block acceptance. A matching preview records an access audit, not a domain decision. Complete the measurements, remaining-requirement review, evidence reference, attestation and reason as described in [SAP assessments](satisfactory-academic-progress.md). Recorded coursework can supply qualified totals; manual measurements remain available. The resulting band feeds the normal assessment results and connected warning, outcome and plan workflows.

On **Correct SAP assessment**, **Keep this assessment’s original selection** is the default when it has one. It retains the exact original schedule, policy publication and actual selection date, including after retirement. Supply fresh assessment review evidence and a reason. Alternatively, deliberately match the current schedule or choose a publication manually. Every previous selection remains in history. A mistaken-record void keeps the original facts; an accepted request retry returns the original receipt without recalculating or restoring an earlier state.

The student's private assessment shows the applied progression band and selection date/window. It omits schedule identifiers, publication event identifiers, matching hashes and private reasons. Students cannot publish schedules or invoke the staff matching endpoint.

Assessment and outcome lists verify the extra record that controls the next page as well as the displayed records. If evidence changes during the read audit, the page stops without exposing an unverified result. The staff pursuit chooser verifies the assignment after the audit.

## Access, history and installation

Existing SAP read duties cover program schedules. Existing `sis:aid:sap:manage` authority publishes, revises and retires them; `sis:aid:sap:evaluate` authority matches policies and records assessments. Both also require SAP/student read authority. These actions always recheck actual signed-in identity and current SQL duties.

Schedules use the existing `SapAssessment` model, `SapAssessmentWasRecorded` event, protected `sis_history_events` journal and `sis_sap_assessments` routing projection. A deterministic program schedule identity prevents competing first publications. Assessments retain genuine schedule and policy publications; reads verify history and routing headers. No migration, new table, permission grant, event backfill, second journal, report or notification category is needed.

Existing expected-version concurrency, idempotent operation receipts, source-bound twenty-minute review proofs, required audits and atomic final source/authority/expiry checks protect writes. Preview/read responses remain private/no-store, mutations retain CSRF and debug collectors stay suppressed. History reads enforce event, byte and time limits; policy and cohort lists use twenty-row paging; recorded load choices use ten-row paging. Category verification shares bounded history allowances (6,000 events / 4 MiB / three seconds for the coordinated read). Very large histories can require a narrower workflow rather than unbounded loading. Private drafts and matching proofs are never saved in browser storage.

A later cohort change leaves the original assessment readable and correctable with **Keep this assessment’s original selection**. It makes that assessment's category evidence stale for a new outcome or plan decision until staff deliberately review and record the appropriate current selection. An unrelated status change does not change the retained cohort identity. Corrections and original accepted retries preserve earlier facts; retries using load evidence still require the current independent load duty. Owners see only cohort labels, the actual load date/classification and credit total, without private source identifiers or registration evidence.

## Regulatory scope

[34 CFR 668.34](https://www.ecfr.gov/current/title-34/subtitle-B/chapter-VI/part-668/subpart-C/section-668.34) requires consistent institutional policies, qualitative/quantitative standards and appropriate review cadence. The [2026–27 FSA Handbook, Volume 1, chapter 1](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol1/ch1-school-determined-requirements) explains graduated standards under the institution's written policy. These sources were reviewed November 29, 2026. Section 668.34(a)(2) permits institution-established student categories while requiring consistent application within a category. These selectors implement explicit institutional applicability, not a separate SAP position for each Title IV funding program.

Credit bands do not identify completed academic years. In particular, the separate numeric second-year checkpoint is supported through an explicit [academic-year review](sap-academic-year-reviews.md), rather than inferred from progression credits. Complete program/calendar and additional-category qualification, automatic derivation of remaining requirements, special-program rules, institution-qualified notice delivery, general eligibility and federal packaging/disbursement acceptance remain open in the [roadmap](development-roadmap.md).

[Reviewed academic-year applicability and second-year GPA](sap-academic-year-reviews.md) now retain explicit program-length rules, actual stage/calendar attestations and a numeric qualitative checkpoint. Existing outcomes and plans consume the combined GPA result. Automatic year/calendar derivation, comparable non-GPA standards and complete remaining-requirement qualification remain separate work.

## Restore a published SAP policy or program schedule

Use the original policy or schedule ULID from the accepted publication. The SAP recovery command uses the assessment selector for both kinds of policy record.

```sh
php codex sis:projections:sap --assessment=POLICY_ULID --json
php codex sis:projections:sap --assessment=SCHEDULE_ULID --json
```

Inspect each affected record. If inspection reports `needs_reconciliation`, preserve a matched backup, drain writers and repeat the selected command with `--apply` during maintenance. Reinspect for `ready`, then verify the authorized schedule and policy match for a representative student and period.

Policy recovery verifies the protected publications and their operation receipts. Schedule recovery also verifies the exact policy revisions selected by its entries and their receipts. After recovery each period still uses its selected revision, including when the policy has a newer publication. For unverifiable evidence, follow the [emergency recovery runbook](emergency-history-recovery.md).

Isolated PostgreSQL passed **2 tests with 36 assertions** across SAP publication and student outcome recovery. The publication case covered read-only inspection, refusal on a missing selected policy receipt, and a new assessment using the recovered schedule’s original policy selection. The focused local suite passed **28 tests with 142 assertions**.
