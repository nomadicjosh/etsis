# SAP academic-year reviews and second-year GPA

Institutions can publish reviewed program-length applicability and a second-year numeric qualitative standard, then retain the student's actual reviewed stage in a SAP assessment. This connects **policy publication → actual stage/calendar review → GPA comparison → correction → outcome/plan use → private owner history**. It complements [program schedules and credit progression](sap-policy-schedules-and-progression.md) and [recorded coursework](sap-recorded-coursework.md).

These controls apply to the existing semester/quarter credit-based numeric GPA workflows and record documented institutional reviews. The software does not infer completed academic years from credits, catalog cohort, class level or elapsed calendar time, inspect external evidence, certify an eligible program or authorize funding. Complete remaining-requirement derivation and general federal eligibility remain open.

## Publish the program's rules

Open **Students** or **Student accounts → SAP policies → Publish/Revise SAP policy**. Enable **Publish academic-year applicability** and choose **Reviewed program length in academic years**:

| Published length | Permitted review frequency | Second-year standard |
| --- | --- | --- |
| One academic year or less | Every payment period | Not applicable to this program length |
| More than one, up to two academic years | Payment-period or annual | Not applicable to this program length |
| More than two academic years | Payment-period or annual | Required |

An annual publication for a program of one academic year or less is refused. Existing warning rules still require payment-period evaluation. The institution reviews the actual program's academic-year definition and length; program credit length and calendar-cohort labels do not supply this classification automatically. The published **Policy reference** identifies the approved institutional policy.

For a program longer than two academic years, choose **Second-year qualitative basis**:

- **Institutional C-equivalent GPA**: enter the numeric threshold corresponding to the institution's applicable grading scale.
- **GPA consistent with graduation requirements**: enter the documented numeric threshold consistent with the institution's graduation standard at this stage. A graduated standard still needs institutional justification.

Enter the **Second-year minimum GPA** explicitly, with up to three decimal places, greater than zero and at most ten. No universal `2.0` or automatic scale conversion is supplied. This feature supports numeric GPA standards; comparable non-GPA norms, pass/fail-only programs and remedial qualitative measures require further qualification.

Review and confirm with the publication reason. Any edit invalidates the pending review. Later publications do not recalculate earlier assessments or move an existing schedule to a new policy revision. Older policies without these settings retain their original meaning and are not automatically labeled as qualified academic-year reviews.

## Record the student's actual stage

Open a student → **More → Satisfactory academic progress → Record SAP assessment**. Select the pursuit, completed review period and actual applicable policy, manually or through a published program schedule.

For a policy with academic-year settings, complete **Academic-year applicability review** before reviewing the assessment or calculating recorded coursework:

1. Choose **Reviewed student academic-year stage** at the selected review-period end. Programs longer than two years require either **Before the end of the second academic year** or **At or after the end of the second academic year**. Shorter programs require the explicit not-applicable choice.
2. Supply a **Private academic-year review reference** to the actual review held in the institution's approved system. Do not enter documents, diagnoses or other sensitive narratives.
3. Confirm **I verified the actual academic-year stage and required evaluation calendar.** The review covers actual enrollment, the institution's academic-year and payment-period rules, required evaluation points and applicable periods, including summer where relevant. Changing the stage or reference clears this attestation.

Missing stage, reference or affirmative review blocks acceptance. A shorter-program not-applicable choice cannot bypass a longer-program checkpoint. The calendar attestation records staff's actual external review; it does not establish that the SIS independently counted attendance, reconstructed historical enrollment or verified every required annual/payment-period evaluation.

Continue with cumulative measurements, remaining requirements, the complete-review reference/attestation and reason. With **Use recorded coursework totals**, the server uses the retained grading/source rules and the supplied year review together. The calculation date remains the actual current date. The year stage describes the selected review cutoff, not a guessed current class level.

## Understand the result

Before the second-year endpoint, the normal base or progression GPA applies. At and after the reviewed second-year endpoint, both the normal standard and the published second-year threshold must pass. A higher base/progression minimum is never weakened. Pace and maximum timeframe remain independent comparisons.

For a fictional institution that publishes a base GPA of `1.500` and a C-equivalent checkpoint of `2.000`:

| Reviewed stage | GPA | GPA result |
| --- | --- | --- |
| Before second-year end | 1.900 | Meets the base minimum |
| At or after second-year end | 1.900 | Fails the checkpoint |
| At or after second-year end | 2.000 | Meets both minima |

An unknown GPA leaves the applicable GPA comparison unresolved. A checkpoint that does not yet apply is displayed separately from a missing measurement. The final status continues to consider all GPA, pace and timeframe results; a known failed comparison is not hidden by another unknown value.

The exact review shows the retained program length, stage, applicable threshold and checkpoint result. Existing [outcome/warning](sap-outcomes-and-notices.md) and [appeal/plan](sap-appeals-and-plans.md) workflows consume the resulting GPA/status. A numeric pass does not itself grant a warning, approve an appeal, prove general eligibility or authorize aid.

## Correct and retain evidence

Corrections can deliberately change a mistaken stage, reference or measurement with a new reasoned review. A fresh calendar attestation is required. Original policy, review, GPA comparison, outcome and notices remain historical facts. A void must retain the original review evidence exactly; it cannot silently substitute another reference or stage. An accepted original-operation retry returns its original receipt after later publication retirement or proof expiry, subject to current authority and identity.

Later grade corrections can make a recorded-work assessment stale. Calculate and review again before a new outcome or plan action. A manually documented academic-year review is not automatically revised when the calendar advances or external evidence changes. Record the appropriate later assessment or reasoned correction explicitly.

Owners see the retained stage, program-length category and numeric result in their private SAP history. Private review references, staff attestation fields, reasons, proofs and event identifiers are omitted. Students cannot publish or edit these reviews.

## Access, storage and limits

Existing current SQL SAP/student-read plus SAP-manage or SAP-evaluate duties protect the respective actions. Browser mutations retain CSRF and private/no-store/no-debug responses. Existing expected versions, actor/source/input-bound twenty-minute proofs, original accepted retries, mandatory audits and final authority/source/expiry checks remain in force. No private draft or reference is saved in browser storage.

Optional genuine `academic_years` policy settings and `academic_year_review` measurements extend the existing `SapAssessmentWasRecorded` event and `sap_assessment` stream in the sole protected `sis_history_events`. Earlier absent fields remain absent; replay preserves original result shapes. The existing routing header remains reconstructible without new measurements columns. No schema migration, new permission/grant, report, notification category or parallel journal is added. Existing bounded replay and twenty-row paging remain unchanged.

## Research and remaining scope

[34 CFR 668.34(a)(3)–(4)](https://www.ecfr.gov/current/title-34/subtitle-B/chapter-VI/part-668/subpart-C/section-668.34) governs review cadence and the qualitative checkpoint for programs longer than two academic years. The [2026–27 FSA Handbook, Volume 1, chapter 1](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol1/ch1-school-determined-requirements) discusses numeric graduated standards and their documentation. Sources reviewed November 29, 2026.

Automatic academic-year/enrollment/calendar derivation, comparable non-GPA qualitative measures, special-program qualification, full remaining-requirement derivation, institution-qualified notice delivery, general federal eligibility, packaging and federal funding acceptance remain open in the [roadmap](development-roadmap.md). Reviewed settings and staff attestations do not close those broader gates.
