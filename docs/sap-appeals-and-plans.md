# SAP appeals, probation and academic plans

Students can submit a private appeal against their current SAP requirement-not-met notice. Authorized financial aid staff review the request, record a denial or a feasible recovery decision, and offer a finite academic plan when needed. The student must explicitly agree to the offered plan. Staff then review progress before covering another payment period. Each action retains the original request, decision, terms and notice.

This completes the connected **appeal → staff decision → one-period probation or student-agreed plan → progress review → completion/failure or reasoned correction** workflow. It extends [SAP outcomes and notices](sap-outcomes-and-notices.md). These are SAP records; general federal eligibility, award authorization, funding and institution-led acceptance remain separate [roadmap](development-roadmap.md) work.

## Publish the institution's options

Open **Students** or **Student accounts → SAP policies → Publish/Revise SAP policy**. Enable outcome decisions and notices, provide the written policy's student instructions, and choose:

- **Permit student SAP appeals** to enable actual student requests.
- **Permit agreed academic plans after successful appeals** if the institution offers this route.
- An optional appeal deadline of 1–365 calendar days from the retained notice's decision date. A blank deadline adds no day-count limit. The covered payment period still bounds submission and approval.

These settings belong to a genuine policy publication. Earlier publications and recorded cases are unchanged. To use new options, deliberately select the publication in a complete student assessment and record its outcome. Accepted plans retain the appeal settings under which they were agreed, including for later amendment requests; editing today's policy does not rewrite that agreement.

Student instructions and decision messages are plain text intended for the student. Keep staff evidence references in the designated private reference fields. This feature does not upload medical records or other appeal attachments; keep supporting documents in the institution's approved restricted process and enter a non-sensitive reference.

## Duties and navigation

Staff open a student → **More → Satisfactory academic progress → SAP decisions and notices**, then the current case. Students use **Degree progress → Satisfactory academic progress → SAP decisions and notices** in the portal. Each action has a contextual **Back to SAP outcome** return.

Staff need both `sis:student:read` and `sis:aid:sap:read`. Additional independent duties are:

| Duty | Allows |
| --- | --- |
| `sis:aid:sap:manage` | Publish or revise SAP policy options. |
| `sis:aid:sap:evaluate` | Record the documented assessments used in decisions and progress reviews. |
| `sis:aid:sap:appeal` | Read private appeal explanations, decide requests, offer plans and void mistaken appeal/plan records. |
| `sis:aid:sap:decide` | Record outcomes and review progress on an agreed plan. |
| `sis:aid:sap:notify` | Record or correct actual notice-delivery receipts. |

The migration adds the appeal permission definition, with no automatic role or user grant. Read, notice and progress-review duties do not themselves disclose private appeal explanations or private appeal-review references. Students see their own explanations, public messages, terms and curated history. Staff cannot submit or agree on a student's behalf through these endpoints. The authenticated canonical owner must make those actual decisions.

## Submit, withdraw or decide an appeal

An owner opens the current SAP requirement-not-met notice and chooses **Submit SAP appeal**. Provide why the standards were not met and what has changed to support future progress, then review and confirm. Each explanation permits 2,000 characters. Submission alone leaves the SAP result unchanged. Only one request or unaccepted offer can be pending at a time.

An owner can withdraw a pending request through a separate review and confirmation. Withdrawal retains the submission and current outcome. It does not erase the private explanation or restore SAP.

Authorized staff choose **Review student appeal**, examine the restricted explanations and approved-system evidence, and enter the actual decision date, private review reference, student-facing message and private reason. A denial records an actual denial notice and retains the current SAP outcome or existing plan.

Approval requires an explicit documented feasibility attestation and one of two recovery routes:

1. **One payment period:** the institution determines the student can meet the standards by the end of the covered period. Approval records probation for that one named period. This route cannot resolve a maximum-timeframe failure or amend an academic plan.
2. **Academic plan:** record exact student-facing terms, a finite finish date covering at least the initial payment period, and a goal of meeting SAP standards or successful program completion. The plan must be enabled under the retained published policy. Approval creates an offer; an initial case remains **Plan awaiting agreement** until the owner agrees.

Approval requires a current underlying assessment and a decision within the covered period. Source corrections block approval of the obsolete association. Resolve the mistaken appeal association explicitly, then record the corrected outcome; earlier requests and decisions remain in history.

## Agree to or decline the exact plan

The owner opens the offer, reads its exact terms, finish date, goal and notice message, then chooses **Agree to academic plan** or **Decline academic plan** and confirms. Agreement activates the plan and records probation for the initial period. Staff approval, opening the screen and acknowledging the notice each remain distinct from plan agreement.

An old review cannot accept changed or voided terms. A current source and unexpired covered period are required to agree. The owner can still record an actual decline after a source correction or period end; decline never activates the plan. Declining an initial offer leaves SAP requirement not met. Declining amended terms retains the original active plan.

## Recover an interrupted student decision

If the reply is lost after submitting or withdrawing an appeal, requesting a plan change, or agreeing to or declining a plan, choose **Check saved SAP action**. The audited read verifies the original reviewed operation and current authority. If it cannot verify a receipt, **Retry original request** sends the same reviewed action. The reviewed action remains locked while acceptance is uncertain. If acceptance is known but the current case cannot load, **Retry current SAP appeal** rereads the case.

If a confirmation is refused, **Refresh SAP appeal details** checks the actual current case before allowing another review. It preserves unsubmitted explanations when the same notice and action still apply. If the offer or notice has changed, it returns to the current outcome. Earlier consent never applies to replacement terms.

Staff appeal decisions and reasoned corrections offer the same exact-request recovery. When the decision is already recorded, **Retry current SAP appeal** only reads. Refresh after a refusal retains the draft only for the same notice and applicable appeal or plan. Loss of the independent appeal-review duty clears the private statements and draft even if ordinary SAP read access remains. An approved offer still requires the student's separate agreement.

## Review progress before another period

For an active plan, staff choose **Review academic plan progress**. First record a complete current SAP assessment for the case's previously covered payment period. The progress review selects that assessment and, when continuing, the following enrolled payment period. Confirm complete period coverage, record whether the agreed conditions were met, and provide the actual date, approved-system progress reference, student-facing message and private reason.

The result follows the retained measurements and plan:

- General SAP standards met: close the plan as completed and record SAP standards met.
- Standards still unmet, conditions met, and both the reviewed period and next covered period fit the finite plan: continue under the plan for the named next period.
- Conditions unmet or the next period exceeds the finite deadline: record SAP requirement not met and a failed plan. A staff attestation cannot extend the deadline.

For successful program completion with no following enrolled period, select the completion option. It requires zero remaining credits, conditions met and a completed reviewed period within the plan's finish date. The approved goal must allow program completion, or general SAP standards must also be met. The record closes as **Academic plan completed** using the completed period itself; it does not invent another term, confer a degree, close the pursuit or authorize funds.

The plan's credit unit must match the new assessment. A pending amendment must be resolved before progress review. All measurements remain documented institutional inputs requiring the complete source review described in the [assessment guide](satisfactory-academic-progress.md). This feature does not automatically qualify transcript/GPA/transfer totals or inspect the referenced external evidence.

A successful appeal without a plan supports only its one probation period. Review the actual next assessment through the ordinary outcome workflow. A continuing failure cannot become another warning or silently continue probation.

The reviewed comparison identifies the exact completed-period assessment revision. If it changes after selection, **Refresh SAP appeal details** reloads the options. Staff reselect the assessment and review again. A failed confirmation reply can be recovered with **Retry original request**. Once acceptance is known, **Retry current SAP appeal** only rereads the case. Loss of outcome-decision authority clears the draft and comparison even when ordinary SAP reads are still allowed.

## Amend or correct a plan

An owner with an active plan chooses **Request an academic plan change** and submits a new explanation. The original plan stays in effect while the request is pending. Staff review the actual request and offer complete revised terms when approved. Revised terms take effect only after a fresh owner agreement. A denial, withdrawal or decline preserves the original plan, its conditions and deadline. An amendment does not restart probation or move the current covered period.

Use the reasoned appeal/plan void action to correct an incorrectly recorded request, decision or agreement. A void retains the original facts and creates a new notice. Voiding an amended agreement can restore its previously active plan when it still covers the current period; otherwise the applicable outcome becomes requirement not met. Staff can also void the original active plan after a later amendment was denied or withdrawn. A genuine satisfactory result is not erased by an appeal correction.

Ordinary outcome replacement/void is blocked while a request, offer or active plan must first be resolved. Correct the appeal/plan association explicitly, then record the supported replacement. Never use a void to manufacture a new warning, move a covered period or erase an actual owner decision.

## Notices, history and privacy

Each actual denial, withdrawal, recovery decision, agreement/decline, plan progress review or correction creates a new retained notice identity with its student-facing message and original published instructions. Use the existing [delivery and acknowledgment workflow](sap-outcomes-and-notices.md#notice-delivery-and-owner-acknowledgment). No message is sent automatically. A receipt must refer to actual completed delivery; reading a case does not acknowledge it. A new notice requires its own delivery or actual acknowledgment.

Requests and decisions are protected facts in the existing `sap_outcome` stream and sole `sis_history_events` journal. The existing routing projection remains reconstructible and contains no appeal narratives, plan terms or review references. No parallel case table, missing historical facts, policy defaults, award, financial posting, report or notification category is created. Earlier cases with no appeal actions retain their original protected state shape and hash.

Current ownership and SQL duties, source identities, expected versions, expiring review proofs, required audits and final authorization/source checks protect acceptance. Accepted original retries retain their receipt. Browser mutations keep CSRF protection; responses are private/no-store with debug collectors suppressed. Drafts and review proofs stay in page memory. Replay remains bounded by the existing case and related-source limits; invalid history or projection corruption fails closed.

## Research and remaining qualification

The successful-appeal routes, one-period probation and student-agreed finite plan follow the distinctions in [34 CFR 668.34(b)–(d)](https://www.ecfr.gov/current/title-34/subtitle-B/chapter-VI/part-668/subpart-C/section-668.34). The [2026–27 FSA Handbook, Volume 1, chapter 1](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol1/ch1-school-determined-requirements) describes the student's explanation of failure/change, progress under a plan and appeals to amend plans. These sources informed the workflow; they do not certify the institution's policy, evidence, notices or federal processing.

[Recorded coursework measurements](sap-recorded-coursework.md) are available with retained sources and staff qualification. [Cross-year case coordination](isir-cross-year-conflicts.md), [cost-of-attendance planning](cost-of-attendance.md) and [reviewed term need](term-financial-need.md) have their own implemented workflows; an appeal or agreed plan does not authorize those decisions. Complete source/program/calendar qualification, remaining-requirement derivation, special-program qualification, general eligibility, qualified annual/program-specific packaging, required federal processing and institution-led acceptance remain separate requirements or unfinished work. The model is not fixed to a calendar or award year; future rule changes require deliberate review and genuine policy publications.

[Program SAP schedules and progression standards](sap-policy-schedules-and-progression.md) now support exact program/date matching with retained catalog-cohort and recorded enrollment-load categories and optional cumulative credit-based GPA/pace thresholds. Assessments retain the applied selection and band; existing outcome and plan reviews use those measured results. Full category/program/calendar eligibility and remaining-requirement qualification still require institutional review.

[Catalog-cohort and recorded-load applicability](sap-policy-schedules-and-progression.md#match-catalog-cohorts-and-recorded-load-categories) matches disjoint categories using genuine retained evidence. Later cohort changes block fresh outcome/plan use of an old assessment until reassessment; original decisions remain readable. Additional categories, automatic program/calendar/year derivation and complete remaining-requirement qualification remain separate work. The supported documented stage and second-year GPA checks are described in the academic-year guide below.

[Reviewed academic-year applicability and second-year GPA](sap-academic-year-reviews.md) now retain explicit program-length rules, actual stage/calendar attestations and a numeric qualitative checkpoint. Existing outcomes and plans consume the combined GPA result. Automatic year/calendar derivation, comparable non-GPA standards and complete remaining-requirement qualification remain separate work.
