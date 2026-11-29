# ISIR verification exclusions

Staff can record a documented verification exemption, called an **exclusion** in the federal guidance, without marking unverified information as verified. Open **Students / Student accounts → ISIR intake and review → View ISIR application → Verification follow-up → Record a verification exclusion**.

The same independent `sis:isir:verify` duty used for verification results is required, together with the existing ISIR/student read duties. Students and payers cannot inspect or change these records. No new permission is assigned automatically.

## Review and record

1. Match the current transaction to the correct existing person. Review the evidence in the institution's approved verification system.
2. Choose the exclusion basis. The drawer explains its scope and requires every applicable condition to be checked explicitly. Changing the basis clears its condition selections and any confirmation.
3. Enter the actual review date, a non-sensitive external case reference and a private reason. A previous-school exclusion also requires the valid ISIR transaction number identified in that school's letter. The review date cannot precede the current transaction's processing date or be in the future.
4. Review the exact person, award year, tracking group, basis, scope, conditions, reference and reason. Confirm only after checking the proposal. Confirmation expires after twenty minutes; changed input, source, person identity or current authority requires another review.

Keep letters, tax information, medical/death documentation, disaster evidence and contributor contact information in approved custody. This drawer stores the selected basis, explicit condition attestations and reference; it provides no evidence upload or free-form tax-data fields.

## Scope and remaining work

| Basis | Required review and effect |
| --- | --- |
| Student death | Retain the evidence reference and review the restrictions on further disbursements. This records the exclusion; it changes no person, account or payment. |
| Not receiving aid | Confirm that Title IV aid will not be received for a reason other than failure to complete verification. |
| Unsubsidized assistance only | Financial verification can be excluded. **V4/V5 identity verification still remains required.** |
| Verified at the previous school | Confirm completed verification before transfer, the same award year and unchanged FAFSA information; retain the school's verification letter reference and pertinent valid ISIR transaction number. |
| Selected after enrollment ended | Confirm selection occurred after enrollment ceased, no intended reenrollment for that award year and no further disbursements, including late disbursements. |
| Parent information | Confirm dependent status, the applicable death/incapacity/uncontactable-abroad/unobtainable-contact condition for all applicable parents, including a sole parent and no reason to believe the information is inaccurate. Only parent information is excluded. |
| Spouse information | Confirm independent status and the applicable equivalent spouse condition, with no reason to believe the information is inaccurate. Only spouse information is excluded. |
| Major-disaster relief | Confirm qualifying Individual Assistance relief, the affected person's circumstances, lost/destroyed records, attempted preservation/reconstruction and institution review of the applicable relief. The external case must document its applicability and any alternative procedures. A disaster declaration alone is insufficient. |

For parent/spouse exclusions, choose **Record verification result** after completing the remaining required work. Its financial attestation explicitly covers items outside the exclusion. The result retains the exact exclusion identity. A partial exclusion by itself cannot complete financial verification.

Existing identity requests, reporting receipts and 60/30-day deadlines remain intact for every basis. An outstanding reporting obligation still blocks completion. Earlier unsuccessful identity results remain retained. For death, nonrecipient and post-enrollment exclusions, staff can record an actual unsuccessful reporting receipt without inventing an identity success; no further funding is authorized. Previous-school and disaster exclusions still require review of known identity problems. Record the actual reviewed result/reporting work when applicable; do not invent a request or receipt.

Rejects, missing SAI, action-required status, C flags and open [conflicting-information issues](isir-conflicts.md) retain their existing controls. The [cross-year coordination workbench](isir-cross-year-conflicts.md) now checks known retained person cases. Exceptions to conflict resolution, institution-wide evidence coverage and general federal eligibility remain separate work. **Intake reviewed** remains a limited intake disposition. An exclusion neither authorizes an award/disbursement nor submits a COD verification-status code.

## Correct or reassess

One exclusion can be current for a selected source. Choose **Void or replace exclusion**, record its correction date/reference and reason, review and confirm. The earlier decision and evidence conditions remain visible; an earlier verification result is not restored. Record a fresh exclusion or verification result as appropriate.

A newer source transaction, changed/removed person match or recorded/corrected/voided verification request invalidates the current exclusion and result. Retained exclusions remain visible, with their original scope, so staff can reassess deliberately. Neither rematching the same person nor changing back to an earlier source silently restores an exclusion. A different person, application or award year cannot borrow it.

## Reviewed guidance and history

Rules are explicitly reviewed for **2026–27 and 2027–28**; the calendar year does not select them. Future years require review before recording exclusions. Institutional selection outside the supported FPS V1/V4/V5 cases and institution-specific relief beyond this catalog remain separate qualification work.

The catalog follows the Department of Education's [2026–27 verification exclusions](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/application-and-verification-guide/ch4-verification-updates-and-corrections), [2027–28 guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2027-2028/application-and-verification-guide/ch4-verification-updates-and-corrections), [34 CFR 668.54](https://www.ecfr.gov/current/title-34/subtitle-B/chapter-VI/part-668/subpart-E/section-668.54) and [GEN-17-08 disaster guidance](https://fsapartners.ed.gov/knowledge-center/library/dear-colleague-letters/2017-08-29/gen-17-08-subject-guidance-helping-title-iv-participants-affected-major-disaster). Staff must apply the institution's qualified procedures and current applicable guidance; recording a reference does not independently verify external evidence.

New exclusion/void decisions use the existing protected `isir_application` stream and event type. Original source transactions and earlier event payloads stay unchanged. Expected versions, original-operation retries, current SQL duties, mandatory audit and atomic projection writes apply. The existing 300-event / 1 MiB / two-second selected replay bounds remain. There is no migration, parallel journal, report, notification category or browser storage of private records.
