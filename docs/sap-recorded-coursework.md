# Recorded coursework for SAP assessments

Financial aid staff can calculate cumulative attempted credits, completed credits and institutional GPA from verified academic work for a student's actual program pursuit. The review retains the exact coursework, grades, posting periods, source revisions and published SAP treatment that produced the measurements. Staff still review remaining program requirements and confirm the scope before accepting the assessment.

This completes **published coursework rules → source calculation → staff qualification → retained SAP assessment → source-change detection and correction**. It connects to [SAP outcomes and notices](sap-outcomes-and-notices.md) and [appeals and academic plans](sap-appeals-and-plans.md). A calculation is not general federal eligibility or funding authority.

## Enable an institutional policy publication

Open **Students** or **Student accounts → SAP policies → Publish/Revise SAP policy**. Select **Enable recorded coursework calculations**, then explicitly choose:

| Setting | Choices |
| --- | --- |
| Completed institutional repeat credits | Every eligible attempt, or highest earned credits per course. |
| Institutional repeat GPA | Every eligible attempt, highest eligible grade per course, or latest eligible posting period per course. |
| Withdrawal GPA treatment | Exclude withdrawals, or use published withdrawal grade flags. |

Publish the institution's [grading scale](grading-scale-setup.md) first. The SAP publication retains the program's resolved published scale, including its global fallback when configured. An unpublished default is refused. GPA uses institutional work; accepted transfer credits affect attempted/completed SAP hours rather than institutional GPA. This calculator supports common semester/quarter credit units, which staff must verify; it does not convert units or calculate clock hours.

These are new institutional choices, with no automatic defaults added to earlier publications. A later grading or SAP policy change never rewrites an accepted assessment. Identical republications of the same grading scale can be recognized after verifying their actual definitions. Different scales, changed definitions and grades with unknown publication provenance require reconciliation or the separately documented manual assessment path.

## Calculate and review the sources

Open a student → **More → Satisfactory academic progress → Record SAP assessment**. Select the actual pursuit, completed review period and applicable SAP publication. Enable **Use recorded coursework totals**, then choose **Calculate recorded coursework**.

The server verifies the academic, registration, transfer and pursuit-attribution histories and their projections. Relevant older history gaps, unassigned work, corrupt projections and exceeded replay limits block calculation. The calculation does not create grades, credit awards or missing historical events. Work belonging to an earlier graduated pursuit is not automatically reused; the existing [work-attribution and transfer rules](student-academic-work.md) continue to control its use.

Review the total attempted/completed SAP credits, institutional GPA, GPA credits and accepted transfer credits. Expand **Review coursework and exclusions** to inspect every source's recorded quantities, grade, posting period and GPA treatment. The view distinguishes the actual source quantities from the cumulative SAP totals after repeat treatment. Equivalent GPA repeats count once; an ambiguous repeat choice blocks the calculation.

The following rules apply:

- All applicable institutional attempts count toward SAP attempted hours, including failed courses, withdrawals, incompletes and repeated attempts. There is no filter based on whether aid was received or a bill was paid.
- Institutional completed hours follow the published repeat choice. Withdrawals earn no completed credits. Published credit/GPA flags control actual grades, including an explicitly recorded incomplete. An ended course without a grade is not silently treated as an incomplete or zero GPA.
- Accepted program transfer hours count as both attempted and completed. Unaccepted transfer work requires resolution. Transfer grades do not enter institutional GPA; CEUs are never converted into academic transfer credits.
- Later posting periods, audit enrollment, CEU-only work and voided transfer awards are excluded and identified. Verified early removals remain restricted source references and contribute no current credits.
- A latest-GPA choice uses the captured posting period's start, rather than event time, entry order or ULID order. Incompatible same-period alternatives require resolution.

Review-period and source posting-period dates come from the institution's finite term setup and are retained in the accepted assessment. Coursework in periods ending after the selected review period is shown as later work. Overlapping sessions, unusual calendars, program changes and special-course treatment require an actual institutional applicability review. A posting-period cutoff is not a reconstruction of what the database contained on a past date.

## Qualify and accept the assessment

Calculated attempted credits, completed credits, GPA and evaluation date become read-only in this mode. The evaluation date is the actual server calculation date. The source review cannot be backdated to imply an unrecorded historical calculation. If historical external measurements are needed, use the [documented manual assessment workflow](satisfactory-academic-progress.md).

Enter credits still required to finish the program, a non-sensitive complete-review reference, the full cumulative-review attestation and a private reason. A simple subtraction from program length cannot establish remaining requirements: substitutions, required courses, components and actual degree progress still need review.

Explicitly confirm that pursuit applicability, all relevant periods, common units, accepted transfers, repeats, withdrawals, incompletes and special coursework were verified. This is an attributed staff qualification, not a claim that the software inspected external evidence or certified an eligible program. If the institution's rules cannot be represented by the retained choices, use documented reviewed measurements instead of accepting an inapplicable calculation.

Choose **Review SAP assessment**, inspect the measures and standards, then confirm. The server calculates again, verifies the captured source identity and rejects altered calculated values. Changes to pursuit, period or publication clear the source calculation and qualification. Other field changes invalidate the review proof. Stale confirmations preserve the draft; lost access clears private fields. No draft, source reference or review token is stored in browser storage.

## Source changes and corrections

An accepted assessment retains its original source rows and measurements. Opening it does not replace them with today's totals. Its detail view warns when relevant coursework or posting-period facts have changed. New SAP outcomes and appeal/plan actions that require a current assessment cannot use an obsolete source calculation.

Use **Correct SAP assessment** and calculate again to record the supported replacement. Earlier measurements, grades, source revisions, policy publications and notices remain in history. A mistaken-assessment void retains the exact original source evidence, even after a grade correction. A later enrolled period alone does not invalidate an earlier period's calculation. Accepted original retries return their original receipt after later source changes or expiry.

Manual documented measurements remain an explicit alternative. Switching to that mode for a reasoned correction does not erase the earlier source calculation. Existing assessments without recorded-work evidence keep their original shape and meaning; they are not automatically relabeled as verified calculations.

## Access, history and limits

Calculation requires actual current `sis:aid:sap:evaluate`, `sis:aid:sap:read` and `sis:student:read` authority. Policy publication additionally uses the existing manage duty. The staff-only calculation endpoint keeps browser CSRF protection, private/no-store responses and debug suppression. Owners can read their own curated measurements and source-current status, with private evidence references, raw source rows, identifiers, hashes and grading-publication internals omitted. No new permission, report or notification category is added.

The existing protected `sap_assessment` stream in the sole `sis_history_events` journal retains the optional coursework evidence. `sis_sap_assessments` remains a routing/version/hash projection, with no source rows or GPA columns. Current student/person and role locks, expected versions, expiring reviewed proofs, required audits and final source/authority/expiry checks protect atomic acceptance. Preview creates no domain event or financial effect.

The calculator supports up to 150 source records/references, at most 128 KiB of coursework evidence, and a shared bounded replay of up to 6,000 events/4 MiB/three seconds. Directory and connected-outcome reads share their existing request budgets. New assessment writes also check a conservative history-size allowance before appending, so a large source record cannot make its stream exceed its normal replay byte limit. Limits fail visibly rather than returning partial totals. No database migration, policy seeding, role grant or existing-row conversion is required.

## Research and remaining work

[34 CFR 668.34(a)(5)–(6)](https://www.ecfr.gov/current/title-34/subtitle-B/chapter-VI/part-668/subpart-C/section-668.34) distinguishes completion pace and written treatment of incompletes, withdrawals, repetitions and accepted program transfers. The [2026–27 FSA Handbook, Volume 1, chapter 1](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol1/ch1-school-determined-requirements) provides the broader SAP context. These sources informed the supported calculation; institutional qualification remains necessary.

Additional-category applicability, special-program/calendar qualification, complete remaining-requirement derivation, institution-qualified notices, general eligibility and federal packaging/disbursement remain open in the [roadmap](development-roadmap.md). Future rule changes require deliberate policy publications and qualification; the model is not fixed to a calendar or award year.

[Program SAP schedules and progression standards](sap-policy-schedules-and-progression.md) now support exact program/date matching with retained catalog-cohort and recorded enrollment-load categories and optional cumulative credit-based GPA/pace thresholds. Assessments retain the applied selection and band; existing outcome and plan reviews use those measured results. Full category/program/calendar eligibility and remaining-requirement qualification still require institutional review.

[Catalog-cohort and recorded-load applicability](sap-policy-schedules-and-progression.md#match-catalog-cohorts-and-recorded-load-categories) now matches disjoint categories using genuine retained evidence. Later cohort changes block fresh outcome/plan use of an old assessment until reassessment; original decisions remain readable. Additional categories, automatic program/calendar/year derivation and remaining-requirement derivation remain open.

[Reviewed academic-year applicability and second-year GPA](sap-academic-year-reviews.md) now retain explicit program-length rules, actual stage/calendar attestations and a numeric qualitative checkpoint. Existing outcomes and plans consume the combined GPA result. Automatic year/calendar derivation, comparable non-GPA standards and complete remaining-requirement qualification remain separate work.
