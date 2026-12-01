# ISIR conflicts and C flags

Open **Students** or **Student accounts → ISIR intake and review → View ISIR application → Conflicts and C flags**. Staff can record an issue, resolve or reopen it, void an incorrect association and review completion against the current source. These are retained source-case decisions, connected across a person’s applications through [cross-year coordination](isir-cross-year-conflicts.md). They do not determine federal eligibility, waive a reject, submit a correction, offer an award or authorize funds.

The workflow requires an existing institutional person match. Keep evidence in the institution-approved system. Enter a non-sensitive issue summary, external case/reference, actual action date and private reason. Do not enter tax data, full SSNs, identity-document contents or copied ISIR comments containing sensitive information. This screen has no document upload or external submission.

## Access

Reads require both `sis:isir:read` and `sis:student:read`. Every issue or source-completion decision additionally requires `sis:isir:resolve`. The migration adds one system permission and its self-implication, without granting access to a role or user. Verification duties and ordinary intake-review authority remain separate. Recording an intake disposition still requires `sis:isir:review`. There is no student or payer endpoint.

## Open, resolve and correct an issue

1. Choose **Open conflicting-information issue**. Enter when the discrepancy was actually identified, a brief non-sensitive summary and the approved system's reference. An issue can be recorded even when FPS did not select verification. Confirm that the action and supporting reference were checked.
2. Review the proposed action, award year, person, date, summary, reference and reason. Confirm the exact proposal. The issue now blocks **Intake reviewed** for this person in this case, including when the source has no C flag.
3. Investigate using the approved institutional procedures. Choose **Resolve issue** only after the evidence supports the decision. Record the actual decision date, supporting reference and a reason explaining the finding without reproducing sensitive evidence. Resolving an issue does not submit FAFSA corrections or update FPS.
4. After resolving the issues, choose **Review current source completion**. Review the current source and its separate verification work, then record the actual review date and external evidence reference. If the original source has a C flag, explicitly attest that every applicable C-flag comment was reviewed and its required resolution documented in the approved system.
5. Return to the record and choose **Record intake review** when the displayed checks allow it. **Intake reviewed** completes this intake review only; it is not an aid eligibility decision.

Use **Reopen issue** when new information changes an earlier resolution. The issue becomes open again and the earlier completion review becomes historical. Use **Void incorrect issue** for a mistaken issue or association, with its actual correction date and reason. Voiding is terminal; record a new issue if one is later needed. Original associations, summaries, references, reasons and decisions remain retained under **Back to record → Retained intake decisions**. A later decision cannot be dated before the issue's preceding action. Future dates are refused.

An issue retains its opening person, award year and source transaction. Resolving or voiding an earlier association does not silently move it to today's match. The workbench displays all retained issues; current completion checks use issues associated with the currently matched person. Another person or year cannot borrow an issue decision or completion review.

## What completion checks enforce

| Current condition | Required action |
| --- | --- |
| No person match | Independently verify and match the existing person. |
| Reject codes, processing-action status or missing SAI | Obtain the appropriate corrected/processed source through the authorized federal process and import it. A staff checkbox cannot bypass these conditions. |
| FPS verification selection | Complete the applicable [verification follow-up](isir-verification.md). |
| Outstanding recorded identity-reporting obligation | Record the actual external submission receipt. A later source dropping verification selection does not erase that recorded obligation. |
| Open issue for the current person | Resolve it from evidence or correct a mistaken issue with a reasoned void. |
| Resolved issues or an original C flag | Record a fresh completion review of the current source and case decisions. |

The completion button remains disabled while known prerequisites other than the C-flag review itself are outstanding. Server validation enforces the same checks. A C-flag attestation is required only when the original source has that flag. It covers every applicable comment; a boolean C flag alone does not identify the cause or its required documentation. Staff must inspect the full authorized source and applicable guidance in the approved system. The SIS preserves the original C flag rather than replacing it with a false value.

The review date must be on or after the source's processing date and the recorded issue decisions. Dates use the application's configured timezone. A newer source, changed or removed match, verification action, new issue, reopened issue or void invalidates the current completion review. Earlier reviews remain visible. An older source transaction arriving later does not displace the current transaction or its review. Reassess a genuinely newer source even if some earlier evidence can still be used.

Source completion now checks the person’s [retained related cases](isir-cross-year-conflicts.md), including earlier matches and award years. Institutions still must investigate relevant information from other offices and qualify general federal eligibility. An empty issue list is not proof that no conflicting information exists. A known prior-year conflict must not be ignored when determining actual eligibility or disbursing aid. General eligibility, institution-wide evidence coverage, exceptions to conflicting-information resolution, post-disbursement recovery and fraud-referral handling remain separate work.

## Review security and retained history

Edits clear the confirmation. A twenty-minute review binds the current staff account, source/application position, person identity, exact inputs and reason. Confirmation checks current SQL duties, identity, source version, review expiry and mandatory audit before committing. A failure rolls back the whole decision. Retrying the exact accepted operation returns its original receipt; it does not recreate an issue, extend its review or replace newer casework. Current read and action authority are still required on a retry.

These actions extend the existing protected `isir_application` stream. No parallel journal, reporting source, historical backfill, grant, notification category or tax-document store is added. New completion reviews retain a reviewed rule source for 2026–27 or 2027–28; historical replay preserves that reference rather than substituting today's rules. A future year needs review before new completion decisions are enabled. Ordinary issue recording is year-neutral. The existing per-application replay and retention limits continue to apply.

The separate [institutional-grant workflow](institutional-financial-aid.md) retains its own student acceptance and accounting controls. [SAP](satisfactory-academic-progress.md), [cost-of-attendance planning](cost-of-attendance.md) and [reviewed term financial need](term-financial-need.md) have their own implemented review workflows; source completion does not authorize their decisions or an award. General federal eligibility, qualified annual/program-specific packaging, federal awards/disbursements, COD/NSLDS/SAIG exchange and institutional operational acceptance remain separate requirements or unfinished work.

## Federal guidance

The Department's [2026–27 conflicting-information guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/application-and-verification-guide/ch5-special-cases) and [2027–28 guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2027-2028/application-and-verification-guide/ch5-special-cases) require institutions to investigate relevant discrepancies, including information outside verification selection and concerns from earlier years. They also describe reviewing later ISIR transactions and documenting findings. This casework implements recording and review controls; it does not establish that an institution fulfilled every federal requirement.

The [2026–27 application-process guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/application-and-verification-guide/ch1-application-process-fafsa-isir) distinguishes C-flag resolutions from rejects and points to the official comment-code guidance for the required actions. Staff must use the applicable award-year source and approved procedures rather than treating all C flags as one issue.

[Cost-of-attendance planning](cost-of-attendance.md) now provides published standard term budgets and retained student estimates/adjustments, with private owner views. These estimates do not determine federal eligibility, change billed charges or authorize an aid offer or disbursement. Qualified annual/program-specific budgets and federal packaging remain separate work.

[Verification exclusions](isir-verification-exclusions.md) now retain reviewed source-bound decisions, partial-verification boundaries and reasoned corrections. Existing source/conflict controls and federal eligibility qualification still apply.
