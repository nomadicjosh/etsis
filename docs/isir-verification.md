# ISIR verification follow-up

Open **Students** or **Student accounts → ISIR intake and review → View ISIR application → Verification follow-up**. This workbench connects a matched ISIR to actual verification work performed in the institution's approved system. It records requests, results and FAFSA Partner Portal (FPP) reporting receipts. It does not send a request, collect documents, submit a federal report, resolve other eligibility flags or authorize aid.

Keep tax information, identity documents and other evidence in the approved verification system. Enter only a non-sensitive case or receipt reference and a brief private reason here. Never paste tax values, full SSNs or document contents. The original FPS selection, rejects, C flag, SAI and source transactions remain unchanged.

## Access and supported years

Every read requires both `sis:isir:read` and `sis:student:read`. Recording or correcting a request, voiding an incorrect request, and recording a review result additionally require `sis:isir:verify`. Recording an actual FPP submission additionally requires `sis:isir:report`. The permission migration creates definitions and self-implications only; administrators assign duties deliberately. The existing `sis:isir:review` duty remains separately required for intake dispositions. Students and payers have no access to this workbench.

Reviewed rules are installed for **2026–27 and 2027–28**, independently of the current calendar year. A newly recorded request or result captures its award year, rule source and reporting intervals. Replay uses that retained snapshot. A future year requires review of its official verification guidance as well as its [intake layout](isir-intake.md#set-up-restricted-server-intake); the current rules are not automatically assumed for unpublished years.

| FPS tracking group | Result recorded here |
| --- | --- |
| V1 | Whether required financial items have been verified in the approved system. |
| V4 | Identity verification result. |
| V5 | Both financial verification completion and an identity verification result. |

This workbench covers these FPS selections. Documented [verification exclusions](isir-verification-exclusions.md) now retain their exact scope and remaining work. Institutional selection outside these FPS groups and general eligibility decisions remain separate work. [Conflicts and C flags](isir-conflicts.md) records evidence-based issue decisions and source review for this intake case. A completion checkbox is a staff attestation to reviewed evidence, not an SIS calculation or automatic verification of tax information. Financial information received through the authorized FA-DDX process may already be verified; do not request extra documents solely to populate this screen.

## Record the work that actually happened

1. Match the ISIR to an existing institutional person using the [independent-identifier review](isir-intake.md#match-and-review-in-the-workspace).
2. If the institution sent a request, choose **Record a request already sent**. Enter its actual date and external reference. Explicitly select **Identity documentation was requested** when applicable. V4 requests require that choice; V1 financial requests do not use it. A V5 request may cover financial items alone or also request identity documents.
3. Choose **Record verification result**. Enter the actual review date, reference, applicable financial completion and identity result. If acceptable evidence was already held, select that attestation instead of inventing a request. An actual identity-document request still creates its reporting obligation even when evidence was already held. A no-response result requires an actual identity-document request.
4. Review the exact proposal, including the award year, person, group, actual date, results and private reason, then confirm. Attest that the action and supporting reference were verified. Editing any input clears confirmation. Current authority, person identity, source position, version and the twenty-minute review expiry are checked again when saving.
5. When identity reporting is required, submit the result through the institution's authorized FPP process. Then choose **Record FPP reporting receipt**, enter its actual submission date and non-sensitive confirmation reference, review and confirm. Saving this receipt does not make a network request to FSA.

Use the actual accepted identity method to select a result:

| Code | Meaning used by the workbench |
| --- | --- |
| 1 | Identity verified in person. |
| 2 | Identity verified through an accepted remote method. |
| 3 | Acceptable identity documentation was not received. |
| 5 | No applicant response or applicant could not be located. |

Codes 4 and 6 are reserved in the reviewed guidance and are not offered. Code 2 does not approve every remote process; staff must follow the applicable federal documentation requirements in the approved verification system. Codes 3 and 5 remain unresolved identity outcomes after reporting.

## Reporting dates and changed results

For a V4/V5 FPS selection, the initial identity-reporting obligation is based on the institution actually requesting identity documentation. The first recorded, non-void identity request for that person in that award year starts the **60-day** interval. A financial-only request does not start it. The workbench shows the due date and overdue state; entering a later request does not extend the original interval. Dates use the application's configured timezone rather than a browser's clock.

If a previously reported identity result changes, record a fresh result and the actual date the institution learned of the change. Its **30-day** update interval starts from that awareness date. Repeating the same changed assessment does not move the earliest pending awareness date forward. Record the actual new FPP receipt after submission. The previous receipt remains in history. If reassessment confirms the same published code, a duplicate submission is not required by this workflow.

When acceptable evidence was already held and no identity documents were requested, no initial request date or request-based reporting deadline is invented. An institution can record an actual voluntary FPP receipt with no initial due date. A later changed published result still requires the recorded update and its 30-day interval.

Late submissions can be recorded as actual facts. Their retained deadline remains visible and the screen identifies a receipt submitted after that deadline. Recording a late receipt does not establish that federal timing or eligibility requirements were met. Dates in the future are refused.

## Corrections and new source transactions

**Correct request details** changes an incorrect actual date, reference or identity-document choice with a reason; it retains the original person, source transaction, group and rule snapshot. The earlier request event remains visible under **Back to record → Retained intake decisions**. **Void incorrect request** is appropriate for a mistaken association; it preserves the original action and its attributed correction. Neither operation deletes history.

Record another verification result to correct or update a result. Record the latest actual identity result's FPP receipt after external reporting; earlier results and receipts remain retained. Each receipt keeps the deadline applicable when it was recorded. Correcting a request later does not rewrite that earlier receipt.

A newer ISIR transaction, changed person match, removed match, corrected request or voided request invalidates the current verification assessment. Reassess the current source deliberately; earlier results and receipts remain facts. For the same person and award year, an earlier identity request and already reported identity code can still apply. For example, a move from V4 to V5 needs fresh financial review but does not invent a second first request or require resubmitting an unchanged identity code. Another person or award year cannot borrow that verification case.

Completed verification follow-up can permit **Intake reviewed** only when the other intake checks also pass. Rejects, action-required status, missing SAI or a missing match still block that disposition. Open conflicts and original C flags require the separate [conflict/source-review workflow](isir-conflicts.md); completing verification alone cannot bypass them. Neither **Intake reviewed** nor this component's completion establishes federal eligibility, an award offer or permission to disburse.

## Retention and remaining federal workflow

Actual verification actions use the existing `isir_application` stream in the protected event journal, with actor, reason, expected version, original-operation retry and atomic projection/audit. Source snapshots and earlier action bytes are preserved. The existing per-application replay limits still apply; there is no document upload, tax-data store, reporting source, second event journal or notification category.

The [verification-exclusion workflow](isir-verification-exclusions.md) is implemented. [Cross-year case coordination](isir-cross-year-conflicts.md) checks known retained ISIR issues. [SAP assessments](satisfactory-academic-progress.md), [cost-of-attendance planning](cost-of-attendance.md) and [reviewed term financial need](term-financial-need.md) have separate implemented workflows; recording verification does not authorize those decisions or an award. General federal eligibility, institution-wide evidence coverage, qualified annual/program-specific packaging and institutional qualification remain separate requirements or unfinished work. COD/NSLDS/SAIG exchange, loans/work-study, required federal notices, excess-aid payments, federal returns and institution-led operational acceptance also remain separate milestones. The [institutional-grant workflow](institutional-financial-aid.md) retains its own student acceptance and accounting controls.

The tracking groups, reporting codes and 60/30-day intervals were checked against the Department of Education's [2026–27 verification guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/application-and-verification-guide/ch4-verification-updates-and-corrections) and [2027–28 verification guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2027-2028/application-and-verification-guide/ch4-verification-updates-and-corrections). The latter year's acceptable-documentation guidance is also published in [2027–28 acceptable-documentation guidance](https://fsapartners.ed.gov/knowledge-center/library/dear-colleague-letters/2026-10-26/2027-28-award-year-fafsar-information-be-verified-and-acceptable-documentation). These references guide the recorded workflow; they do not certify an institution's compliance or replace its approved verification procedures.
