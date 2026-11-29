# SAP policy schedules and progression standards

An institution can publish one program-wide SAP schedule, match an assessment to the exact applicable policy publication, and vary cumulative GPA and pace thresholds by cumulative credits. This completes **policy publication → program schedule → matching → applied progression band → assessment/correction → private student view**. It connects to the existing [recorded coursework](sap-recorded-coursework.md), [outcome and notice](sap-outcomes-and-notices.md), and [appeal and academic-plan](sap-appeals-and-plans.md) workflows.

These are institutional policy tools. Staff must still qualify the program, student category, credit unit, applicable coursework, evaluation cadence and remaining requirements. Matching does not establish federal eligibility or authorize funding. Policies for additional student categories require deliberate manual selection.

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
- **Review-period end on or before (optional)**: the inclusive upper date, or blank for an open-ended final period.
- **Scheduled policy publication**: an exact available publication for this program.

Order periods by start date. Inclusive periods cannot overlap, and only the final period may be open-ended. Gaps are allowed, but matching refuses a review period in a gap. No policy is guessed from the evaluation date, latest edit or another program. Use **Sort by start date** when deliberately rearranging draft rows.

For example, a period ending December 20, 2026 matches a schedule window covering that date even when staff evaluate it in January 2027. The schedule retains the original policy revision and name. Publishing a later revision of that policy does **not** move the schedule. Revise the schedule explicitly to use the new publication. New entries require a current active publication for the program; a revision may keep its previously scheduled publication.

Review and confirm with a private publication reason. Any form edit invalidates the review. **Revise program SAP schedule** can change future windows or retire the schedule by clearing **Enable this program schedule**. Retiring the schedule, or retiring the selected policy, prevents fresh matches. Earlier selections and assessments remain readable. Retained schedules show the original periods and publication names.

There is one schedule per program. This milestone handles program-wide date applicability; it does not select among demographic, enrollment-category, special-program or other category-specific policies. Use the documented manual assessment process for those cases.

## Match, review and correct an assessment

Open a student → **More → Satisfactory academic progress → Record SAP assessment**. Choose the program pursuit and completed review period, then set **Policy selection method** to **Match the program schedule**. Select **Find applicable SAP policy**. The publication control becomes read-only, and the result displays the selected policy and date window. Changing the pursuit, period or selection method clears the match; obtain a fresh match before reviewing.

The server matches the completed period's retained end date, verifies the actual program schedule and policy history, and rechecks them during assessment review and confirmation. Missing, retired, changed or corrupt sources block acceptance. A matching preview records an access audit, not a domain decision. Complete the measurements, remaining-requirement review, evidence reference, attestation and reason as described in [SAP assessments](satisfactory-academic-progress.md). Recorded coursework can supply qualified totals; manual measurements remain available. The resulting band feeds the normal assessment results and connected warning, outcome and plan workflows.

On **Correct SAP assessment**, **Keep this assessment’s original selection** is the default when it has one. It retains the exact original schedule, policy publication and actual selection date, including after retirement. Supply fresh assessment review evidence and a reason. Alternatively, deliberately match the current schedule or choose a publication manually. Every previous selection remains in history. A mistaken-record void keeps the original facts; an accepted request retry returns the original receipt without recalculating or restoring an earlier state.

The student's private assessment shows the applied progression band and selection date/window. It omits schedule identifiers, publication event identifiers, matching hashes and private reasons. Students cannot publish schedules or invoke the staff matching endpoint.

## Access, history and installation

Existing SAP read duties cover program schedules. Existing `sis:aid:sap:manage` authority publishes, revises and retires them; `sis:aid:sap:evaluate` authority matches policies and records assessments. Both also require SAP/student read authority. These actions always recheck actual signed-in identity and current SQL duties.

Schedules use the existing `SapAssessment` model, `SapAssessmentWasRecorded` event, protected `sis_history_events` journal and `sis_sap_assessments` routing projection. A deterministic program schedule identity prevents competing first publications. Assessments retain genuine schedule and policy publications; reads verify history and routing headers. No migration, new table, permission grant, event backfill, second journal, report or notification category is needed.

Existing expected-version concurrency, idempotent operation receipts, source-bound twenty-minute review proofs, required audits and atomic final source/authority/expiry checks protect writes. Preview/read responses remain private/no-store, mutations retain CSRF and debug collectors stay suppressed. History reads enforce event, byte and time limits; lists use twenty-row paging. Very large histories can require a narrower workflow rather than unbounded loading. Private drafts and matching proofs are never saved in browser storage.

## Regulatory scope

[34 CFR 668.34](https://www.ecfr.gov/current/title-34/subtitle-B/chapter-VI/part-668/subpart-C/section-668.34) requires consistent institutional policies, qualitative/quantitative standards and appropriate review cadence. The [2026–27 FSA Handbook, Volume 1, chapter 1](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol1/ch1-school-determined-requirements) explains graduated standards under the institution's written policy. These sources were reviewed November 28, 2026.

Credit bands do not identify completed academic years. In particular, this feature does not certify the separate second-academic-year C/equivalent or graduation-consistent standing requirement. Complete program/calendar/category qualification, automatic derivation of remaining requirements, special-program rules, institution-qualified notice delivery, general eligibility and federal packaging/disbursement acceptance remain open in the [roadmap](development-roadmap.md).
