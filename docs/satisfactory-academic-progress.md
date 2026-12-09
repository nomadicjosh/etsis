# Satisfactory academic progress assessments

Financial aid staff can publish institutional SAP standards and record a documented assessment for a student's program pursuit and completed review period. Corrections, mistaken-record voids and explicit replacements preserve every earlier revision. Students can privately read their own assessment, standards and history.

This milestone completes the **policy → measurements → reviewed assessment → correction/void/replacement → owner view** workflow. An assessment alone does not determine federal eligibility, change academic standing or release an award. The connected [SAP outcome and notice workflow](sap-outcomes-and-notices.md) now supports documented decisions, qualifying one-period warnings, actual delivery records and explicit owner acknowledgment. The connected [appeals, probation and academic-plan workflow](sap-appeals-and-plans.md) is also available. General federal-aid gates and institution-qualified notice delivery remain open in the [roadmap](development-roadmap.md).

## Access and where to begin

Staff open **Students** or **Student accounts → SAP policies**. Open a student record → **More → Satisfactory academic progress** to record or review that student's assessments. Contextual return buttons lead back to the list, assessment, policy or student.

| Duty | Permission |
| --- | --- |
| Read policies and private student assessments | `sis:aid:sap:read` and `sis:student:read` |
| Publish, revise or retire a policy | Both read duties and `sis:aid:sap:manage` |
| Record, correct, void or replace an assessment | Both read duties and `sis:aid:sap:evaluate` |

The migration defines permissions without granting them to users or roles. Current SQL authority and the actual signed-in identity control access. Publishing authority does not imply evaluation authority. Portal owners need no staff permission: **Degree progress → Satisfactory academic progress** opens their own student's records. Staff reasons, approved-system references, actors, review tokens and internal source identifiers are omitted from owner responses.

## Publish an institutional policy

Select a program and enter its approved SAP policy name, undergraduate/graduate scope and semester/quarter credit unit. Supply the published program length, minimum cumulative GPA, exact minimum completion ratio, maximum timeframe ratio, review frequency and a non-sensitive reference to the institution's approved written policy. There are no seeded institutional thresholds.

For example, a fictional 120-semester-credit program could use GPA `2.000`, completion pace `2 / 3`, maximum timeframe `3 / 2`, and review every payment period. These are explicit institutional choices, not universal defaults. The institution must establish which policy applies to the student's circumstances and evaluate any program-specific requirements outside this calculator.

A publication retains the entered program length and rule values. It does not infer eligible program status or the published credit requirement from today's mutable catalog. The written-policy reference must support the entered scope and length. A name can distinguish institutional groups when the same program has multiple policies; staff must select the applicable publication deliberately. The credit-based calculator supports base GPA/pace/timeframe comparisons and optional [published credit progression standards](sap-policy-schedules-and-progression.md). Clock-hour/calendar-time measurements, special program requirements and institution-specific rounding require additional qualification before use.

Credits and GPA allow three decimal places. Credits are stored as exact thousandths; ratios use integer cross multiplication. A two-thirds requirement stays exactly two-thirds and is not changed into `67%`. Policy limits are 1–1,000 credits for program length, GPA 0–10, ratio parts 1–1,000, completion pace at most 100%, and an undergraduate maximum timeframe at most 150%. Graduate maximum timeframe is entered by the institution. Review frequency records the approved cadence; the system does not schedule or certify completion of every required review.

Use **Revise SAP policy** to publish a change or retire a policy. Program identity, level and credit unit remain fixed. Retired publications remain readable and can support corrections to assessments that already retained them. Manual new assessments must use a current available publication. A published program schedule can deliberately retain an earlier active publication; a later policy edit does not move that schedule. Changing or retiring a policy never recalculates students.

## Record a complete cumulative assessment

Open the student, choose **Record SAP assessment**, and select the actual program pursuit, completed review period and applicable policy publication. Period selection uses the institution's finite term dates. Enter:

- Cumulative attempted and completed credits under the written SAP policy.
- Credits still required to finish the program.
- The cumulative GPA, or leave it blank when a numeric GPA cannot be established.
- The actual evaluation date, on or after the retained period end and no later than today.
- A non-sensitive reference to a complete review in the institution's approved system, the completeness attestation and a private staff reason.

These measurements use **documented staff inputs** by default. The optional [recorded coursework workflow](sap-recorded-coursework.md) can now supply attempted/completed credits and institutional GPA from verified sources, with explicit staff qualification and frozen evidence. Remaining requirements still need separate review. Manual entries are not presented as automatically verified transcript, GPA, degree-audit or transfer totals. Do not copy a degree-progress summary without checking the written SAP treatment of all applicable work. The attestation covers applicable periods, including those without aid, transfer work, repeats, withdrawals, incompletes and other coursework. It does not inspect the referenced evidence or establish its legal sufficiency. Do not enter tax information, diagnoses, family circumstances or source documents into references/reasons.

Review displays the proposed measurements, separate standard results and retained policy before confirmation. Any form change invalidates the review. A changed source or expired review requires another review; a failed confirmation preserves the draft unless access has been lost. No private draft, evidence reference or token is persisted in browser storage.

There is one assessment record per pursuit/review-period pair. A duplicate first assessment is refused: open the existing record to correct it. Separate pursuits and periods retain separate identities, including historical closed pursuits. Assessing a historical pursuit does not reopen it or enroll the student.

## Understand the calculation

| Check | Exact comparison |
| --- | --- |
| Cumulative GPA | Entered GPA ≥ retained minimum GPA |
| Completion pace | Completed credits × pace denominator ≥ attempted credits × pace numerator |
| Maximum timeframe | (Attempted credits + credits still required) × maximum denominator ≤ published program length × maximum numerator |

Completed credits cannot exceed attempted credits. Zero attempted credits cannot establish pace; a blank GPA cannot establish the GPA comparison. Any known failed comparison gives **Measured standards not met**. Otherwise, a missing comparison gives **Additional measurements needed**. All three passing gives **Measured standards met**. A voided record displays **Voided assessment**.

For a 120-credit program with a 150% maximum, 160 attempted credits plus 20 remaining can fit within 180; 160 plus 20.001 cannot. This detects inability to finish within the limit before the attempted total itself reaches 180. It relies on the documented remaining-requirement measurement, including applicable substitutions and repeat treatment.

## Correct or void without losing history

Use **Correct SAP assessment** to record revised measurements, the reviewed publication, new evidence reference/attestation and a reason. The prior measurement, rule publication and result remain unchanged in history. A correction may retain its exact original publication after retirement or choose a current available publication deliberately. Original review-period dates remain fixed even if the institution later changes today's term definition. A different student, pursuit or period requires its own record.

Use **Void mistaken assessment** when the association or assessment was entered in error. The void retains the original measurements and publication exactly and requires a fresh reasoned review. Its result is clearly voided; it is not quietly deleted or represented as meeting standards. **Replace voided assessment** requires another complete reviewed assessment. The original, void and replacement remain in one history; a repeated void is refused. An accepted request retry returns its original receipt after later revisions or expiry without restoring older state or adding another event.

**Retry original request** recovers an interrupted first assessment, correction, void or replacement confirmation without recording it twice. Once acceptance is known, **Retry current SAP assessment** only reads the record. After a refusal, **Refresh SAP assessment details** checks the current revision and selected policy. A first assessment recorded by another reviewer or a newer revision replaces the stale draft. The earlier proof cannot change it. If the same revision is still current, staff can keep their measurements and reason, but must qualify the evidence and review again. Losing evaluation authority clears the private form even if ordinary SAP reads are still allowed.

Publishing, revising or retiring a policy has its own recovery. **Retry original request** returns the original publication receipt after a lost reply. Once accepted, **Retry current SAP policy** only reads. **Refresh SAP policy details** checks the current publication after a refusal, keeps the draft if it still applies, and returns to a newer publication if someone else revised it. Losing policy-management authority clears the form. Retirement stops new use without rewriting the policy retained by an earlier assessment.

## Read or compare an assessment as a student

Open **Degree progress → Satisfactory academic progress → View SAP record**. **Retained SAP revisions** shows each recorded assessment beside the policy publication used for it. The history identifies changed measurements and status, including a void that leaves the measurements untouched. Private staff reasons and evidence references are omitted.

A failed read can be retried at the same record or page. If a continuation is unavailable, the last loaded page can be kept. Returning from an assessment rereads the same page and restores keyboard focus to that record when it is still present. Unavailable access clears the private reader. **SAP decisions and notices** is a separate view for the same student. Reading an assessment or its history does not record an aid decision.

## Research and remaining federal boundary

SAP includes qualitative and quantitative standards, with institutional written rules for applicable coursework. The FSA handbook distinguishes evaluation cadence, warning and appeal provisions, sets the undergraduate credit maximum and requires evaluation of whether completion remains possible within it. Academic standing or these three numeric comparisons alone cannot resolve the complete SAP determination. See the official [2026–27 FSA Handbook, Volume 1, chapter 1](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol1/ch1-school-determined-requirements).

Remaining work includes complete source/program/calendar qualification, remaining-requirement derivation, additional-category applicability and special-program qualification, institution-qualified notice delivery, and federal packaging/disbursement acceptance. Outcome decisions, qualifying warnings, prior-status controls and actual notice records are covered in the [connected outcome workflow](sap-outcomes-and-notices.md); actual appeals, probation, student-agreed finite plans, amendments and monitoring are covered in the [plan workflow](sap-appeals-and-plans.md). Do not interpret a positive assessment as authority to fund a student. The model is not tied to a calendar or award year; future federal and institutional rule changes still require review and new publications.

## History and installation

`SapAssessment` policies and student assessments use typed `sap_assessment` streams in the existing protected `sis_history_events`. The single added ULID table, `sis_sap_assessments`, contains routing and verified version/event/hash headers. It contains no measurements, GPA, reasons or evidence references. Headers can be reconstructed from genuine history; mismatches fail closed instead of being silently repaired. No events are created from legacy current-state rows.

Fresh confirmations lock current role state and student/person identity, use expected versions and actor/source-bound twenty-minute reviews, and atomically persist the protected event, header and required audit. Final authorization, source and expiry checks roll back all writes on failure. Selected histories and lists have explicit event/byte/time limits and twenty-row keyset paging. Browser mutations retain CSRF; staff and owner responses are private/no-store and suppress debug collectors.

Migration `20261128000013_CreateSisSapAssessments` is additive and portable through all five supported schema compilers. It installs an empty projection, three permission definitions/self-implications and a receipt; it assigns no roles, policies, assessments or aid. It does not change financial balances, enrollment, grades or academic standing.

[Recorded SAP coursework](sap-recorded-coursework.md) adds optional genuinely published treatment and retained source evidence in this same model. Earlier policies/assessments are unchanged. Source changes flag review-needed status and block fresh outcome acceptance; correction and void preserve earlier sources. No schema migration or automatic history conversion is needed.

[Program schedules and progression standards](sap-policy-schedules-and-progression.md) add published program/date and retained cohort/load applicability, exact automatic selection and optional cumulative credit bands. The applied policy, schedule and thresholds remain historical facts. Credit bands do not establish completed academic years or satisfy second-year qualification by themselves.

[Catalog-cohort and recorded-load applicability](sap-policy-schedules-and-progression.md#match-catalog-cohorts-and-recorded-load-categories) now matches disjoint categories using genuine retained evidence. Later cohort changes block fresh outcome/plan use of an old assessment until reassessment; original decisions remain readable. Additional categories, automatic program/calendar/year derivation and remaining-requirement derivation remain open.

[Reviewed academic-year applicability and second-year GPA](sap-academic-year-reviews.md) now retain explicit program-length rules, actual stage/calendar attestations and a numeric qualitative checkpoint. Existing outcomes and plans consume the combined GPA result. Automatic year/calendar derivation, comparable non-GPA standards and complete remaining-requirement qualification remain separate work.
