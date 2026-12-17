# Institutional financial aid

Open a **Student account → Institutional financial aid** in the workspace. Students find the same term's offers under **Student accounts → Institutional financial aid** in their portal. This workflow supports institutional grants applied to existing term charges: published award types, an exact package offer, the actual student's acceptance/decline, staff disbursement, withdrawal of an unposted offer, and reasoned return of a posted package to its original award sources.

Offers and accepted packages remain separate from actual account credits. They never reduce the bill or authorize a cash payment by themselves. This institutional-grant workflow does not process federal awards, loans, work-study payroll or student cash refunds. [Restricted ISIR intake](isir-intake.md) and [reviewed term financial need](term-financial-need.md) have their own implemented workflows; neither authorizes institutional disbursement automatically. General federal packaging and the remaining loan/payroll/cash-payment workflows retain their separate [roadmap scope](development-roadmap.md#11-student-accounts-additional-implementationsfeatures).

## Prepare accounting and access

1. Publish the currency's [student-ledger controls](student-ledger-accounting.md) and prepare an open period. The existing receivable control account remains authoritative. Classified **Liability** accounts hold the balances applicable to the institutional award sources.
2. Establish and reconcile the actual funding separately under the institution's approved accounting policy. Selecting a liability in this screen neither receives cash nor proves that the award is funded. For a cash-funded scholarship, the earlier funding journal can debit the bank asset and credit the applicable liability. The institution's treatment of its own scholarship expense, discounts or restrictions needs its own accounting policy; the application does not infer that journal from an offer.
3. Give staff the duties needed for their work. All aid staff reads require `sis:aid:read`, `sis:finance:read` and `sis:student:read`. Publishing award types additionally requires `sis:aid:manage` and `sis:finance:ledger`. Offering/withdrawing packages requires `sis:aid:award`. Disbursement and return additionally require `sis:aid:disburse`, `sis:finance:post` and `sis:finance:ledger`. The migration defines these permissions without assigning them to anyone. Duties are checked again at confirmation and on accepted retries.
4. Open **Institutional award types** from the Student accounts toolbar or an account's aid drawer. Choose **Publish an award type**, enter the name/currency, load classified liability choices, and select the account. Enrollment verification defaults on; institutions may explicitly turn it off for an award type. Review the mapping and confirm it with a private reason.

Award-type revisions are protected publications. The currency cannot change under an existing type. Revised names, liability mappings and enrollment settings apply to future packages; earlier offers retain their exact definition. Deactivating a type prevents new offers and new disbursements, while preserving earlier offers/decisions and allowing return of already disbursed funds. Revising or deactivating a type does not itself withdraw a package.

## Offer a package and obtain the student's decision

Within the term account choose **Offer an aid package**. Enter a title, plain-text student-facing conditions, an acceptance deadline and an earliest disbursement date. The deadline is inclusive through that UTC date; the disbursement date uses the accounting book's local date. Add one to ten distinct published institutional grants in the account currency. Amounts use that currency's decimal precision and exact integer minor units. The package total cannot exceed the supported monetary limit.

The private staff reason belongs to the aid history, not the student's offer. Never enter ISIR, tax, FAFSA or unnecessary sensitive evidence into titles, terms, reasons or references. These are institutional grant fields, not a federal-data intake channel. Review and confirm the complete package. Confirmation rechecks the selected award publications and account/person scope; changed or inactive types invalidate the pending review. No charge, payment, journal or pending-aid deduction is made by offering it.

The actual canonical account owner opens **View aid package** in the portal, reviews its terms/amounts, and chooses **Accept aid package** or **Decline aid package**. They explicitly acknowledge the decision, review and confirm it. Staff permissions never substitute for ownership or authorize a proxy acceptance. Student reads omit accounting mappings, funding references, private staff reasons and actor identifiers. The student sees the retained grant names/amounts, terms, dates, status and dated decision sequence.

This implementation accepts or declines the complete institutional grant package. To change one award or its terms, staff withdraws the unposted package and offers a replacement for a fresh student decision. A declined or withdrawn offer stays in history. An expired offer cannot be newly accepted; the student may still decline it, or staff may withdraw it and offer a current package if appropriate. There is no automatic acceptance, loan origination, email delivery or inferred consent.

The [current directory notice](student-directory-privacy.md#institutional-grants-and-cost-estimates) follows the selected student from the account through package review. Staff should verify the student before discussing the award. A mismatched package or review clears the private view.

## Disburse accepted aid

Staff opens an accepted package and chooses **Disburse accepted aid**. Give a private reason and a bounded funding-verification reference, and explicitly confirm institutional eligibility, award conditions and available funding. Required enrollment means at least one currently registered section in this account's term. This is an institutional registration gate, not a federal enrollment-intensity, satisfactory-academic-progress or need calculation.

The earliest disbursement date must have arrived and today's accounting period must be open. This delivery applies the full package to outstanding term charges, so the total must fit the current account balance. Active online-payment reservations retain their existing capture budget; resolve them before confirming aid that would consume that budget. It does not create an excess-aid cash refund or automatically change an accepted package to a smaller amount. If charges/payments changed, staff can withdraw the unposted package and offer the appropriate replacement.

The review shows the original grant liabilities, amounts, accounting date and account balance before/after. On confirmation, each grant creates its own protected account credit and balanced journal in one transaction with the package decision, period checkpoints, projections and mandatory audit:

| Decision | Debit | Credit | Student balance |
| --- | --- | --- | --- |
| Disburse a 300 institutional grant | Retained award liability: 300 | Student receivables: 300 | Decreases by 300 |
| Return that grant to its award source | Student receivables: 300 | The same original liability: 300 | Increases by 300 |

The receipt is classified as a grant and retains its package identity. It is not a card/bank receipt. Changed account positions, funding availability publications, enrollment counts, accounting configuration, periods, ownership or authority invalidate a pending financial review. All package lines commit together or all roll back. A failed required audit commits neither aid decision nor account/journal/projection changes.

## Withdraw or correct a package

**Withdraw this offer** ends an offered or accepted package with a reason, before disbursement. The earlier student decision is preserved. It creates no financial journal.

**Return disbursed aid** restores the whole package to the original liabilities on today's open accounting date. Review the exact opposite effects and confirm with a reason. The original credit, journal, mapping, date, student acceptance and source reference remain unchanged; the package records a separate return. An earlier period may remain closed while the return is recorded in a later open period. Return is an accounting correction and does not send cash to a bank, student or grant provider.

An aid credit cannot be changed, reversed, edited as a manual payment, or allocated to a cash refund through the general account editor. While active aid exists, ordinary cash refunds must explicitly identify non-aid payment receipts. Financial aid staff must resolve institutional aid if a later charge adjustment or withdrawal produces credit. New federal return calculations and external settlement are separate workflows. Offer a new package for a replacement award; it requires a fresh student decision.

## Historical integrity and operational limits

`aid_fund` publications and `aid_package` offers/decisions use the existing protected `sis_history_events`. The two new ULID tables are reconstructible routing/version/hash projections. Package history contains at most four actual decisions: offer, acceptance, disbursement and return; decline/withdrawal ends the corresponding branch. Award types permit sixty-four publications as a bounded operational limit. No older awards or funding are inferred from current account rows.

Actual financial effects use the existing StudentAccount and Journal streams, projection machinery and accounting-period verification. Source checks authenticate each new journal against the genuine package/fund publications and original account operation. General account reconstruction retains the new source metadata; replay never disburses again. Earlier events retain their exact original bytes and semantics.

Reviews last twenty minutes and bind operator, scope, instruction and source positions. Expected versions, person/student/finance locks and one transaction govern acceptance. Final scope, source, period, account and authority checks run after mandatory audit. A retry of an accepted instruction returns its original outcome even after expiry, a later return or closed period, with current authority and actual ownership still checked. Lists/choices use twenty-item keyset pages; package and account replay remain bounded. Browser responses are private/no-store with CSRF and debug suppression; drafts/proofs stay in page memory.

The migration adds no grants, fixtures, institutional awards, opening balances, bank requests, reporting source or notification category. Native PostgreSQL migration/preservation and fictional business/browser tests do not qualify federal processing or institutional accounting policy.

## Recover a student grant read

If the aid list or a selected package cannot load, choose **Retry aid read** to request the same page or package. If a later page cannot load, the last loaded page stays visible and can be kept. **Back to aid packages** rereads the same page and returns keyboard focus to the selected package when it is still there. Denied or mismatched reads clear the private view. These controls do not submit a decision.

Package detail shows the actual accounting dates once aid is applied to the term account or returned. These dates are separate from the offer's earliest disbursement date and from the dates on which the decisions were recorded. The owner view checks that the dates agree with the recorded status and that the history follows the accepted grant decisions before displaying the package.

Award type and package lists verify the requested page and check the next eligible record against protected history before offering another page. A response for a different page clears the private list.

## Recover a grant decision

New/revised award types, offers, student acceptance/decline, staff withdrawal, disbursement and return share the reviewed-form recovery used by billing and invoice refunds. After an interrupted response, choose **Retry original request**. The exact proof and original draft stay locked, including award choices/amounts, terms/dates, private funding reference and explicit acknowledgments. Refresh and return are paused. Native drawer/modal closure, owner navigation, replacement dialogs and page departure cannot silently abandon an uncertain confirmation. When the confirmation succeeds but the next read fails, choose **Reload recorded aid decision**. This reads the current award type or package without repeating confirmation. A later package decision stays in effect. The recorded revision must still match the original decision.

A definite refusal disables the obsolete proof. Choose **Refresh aid details** to read the actual record before reviewing again. Failed reads retain the comparison and draft. Successful refresh preserves the funding reference, reason, eligibility/owner acknowledgment, distinct awards and amounts, including later-page selections without duplicate choices. Offer revision reads only its current account scope and up to ten selected award types. If another command has already decided the package, refresh returns to its current details instead of keeping an unavailable action. Pending source reads and earlier reviews pause new reviews; edits or choice loading invalidate obsolete comparisons.

Staff comparisons display the server-normalized private reason. Owner previews and history continue to omit staff reasons, funding references, liabilities and actor IDs. A protected `GET /sis/aid/funds/{id}/` reads one verified current award publication under the existing independent read duties, with private/no-store responses and debug suppression. It creates no decision or audit-history backfill. Denied/mismatched private sources clear local context, expired owner sessions use the existing sign-in flow, and late replies cannot restore a closed task or initiate another current read. A blocked owner dialog replacement keeps focus in the recovery notice without a success toast covering the retry control.

The [connected institutional grant qualification](student-browser-qualification.md#institutional-grants-owner-decisions-and-source-return-bundle) joins actual registration and invoices to published awards, the canonical owner's decisions, two-source disbursement and return, later decline/withdrawal and original-receipt recovery. It also verifies stale account activity and independently revoked disbursement, award and read duties. Original course/credit identities, charges and printable invoices remain intact. This is selected fictional qualification of institutional grants; real funding/accounting acceptance, external cash effects and the federal-aid boundaries below remain separate.

## Verify an award publication

When publishing or revising an award type, keep the **Award publication reference** in the protected case record. If confirmation is interrupted, choose **Check recorded award publication**. A successful check reads the recorded publication and reloads the current award type without posting it again.

After closing the tab, open **Institutional award types** and choose **Find award publication receipt**. The original publisher must still have management and ledger duties. Compare the original name, liability account, currency, enrollment requirement and availability with the current publication. A later change to the liability affects new offers. It does not move an earlier grant to that liability. Package references cannot retrieve award publications.

## Find a package receipt by reference

At review, save the **Aid decision reference** privately. If the reply is interrupted, choose **Check recorded aid decision**. The check reads the receipt without sending another confirmation. A failed check leaves the original review locked. **Retry original request** uses the same reviewed command.

After closing the tab, open the original term account and choose **Institutional financial aid** → **Find aid decision receipt**. Students can verify their own acceptance or decline. Staff can verify their own offer, withdrawal, disbursement or return while they retain the duties needed for the original action. An award type publication is separate from a package decision.

The receipt shows the original amount, decision and date alongside the status of the same package today. A disbursement receipt can show the original payment alongside a later return. The account must still contain each payment linked to the original award line and the corresponding return when one was recorded. The lookup rechecks the protected receipt and financial source after its audit. It omits private reasons, funding evidence and liability accounts.

## Research and the federal-aid boundary

Research reviewed on **2026-11-28** used the current **2026–27** FSA Handbook and official provider documentation. These sources informed the separation between offer, student response, disbursement and accounting; the specific institutional package acceptance requirement comes from this project's user requirements.

The [FSA disbursement chapter](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol4/ch2-disbursing-title-iv-funds) describes distinct federal notifications, authorizations, permitted account credits and direct-payment rules. Portal acceptance of an institutional grant is not proof that those program-specific requirements were satisfied. [FSA's FAFSA-to-ISIR guide](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/application-and-verification-guide/ch1-application-process-fafsa-isir) also requires resolution of relevant eligibility issues; a valid file or SAI alone cannot authorize disbursement.

[GEN-25-08](https://fsapartners.ed.gov/knowledge-center/library/dear-colleague-letters/2025-09-30/guidance-use-federal-tax-information-fti-free-application-federal-student-aid-fafsar-data-and-non-fafsa-data) distinguishes FAFSA data, FTI and school-originated data, with different use/disclosure constraints. FTI and covered derived values require their applicable safeguards and CUI labeling. This is why the first institutional workflow does not add raw ISIR uploads to ordinary documents, package payloads, reports or grant reasons.

[Restricted award-year ISIR intake](isir-intake.md) now implements the selected non-FTI server-intake, matching, correction-lineage and staff-disposition milestone using the official [ISIR specifications](https://fsapartners.ed.gov/sites/default/files/2025-05/202627FSGVol6ISIRGuide.pdf). [Verification follow-up](isir-verification.md) and [conflict/source review](isir-conflicts.md) now record actual external casework. [Verification exclusions](isir-verification-exclusions.md) retain their reviewed scope and remaining work. [Cross-year ISIR case coordination](isir-cross-year-conflicts.md) is implemented. General federal eligibility and complete institutional evidence qualification remain open. Then complete federal packaging/limits, loan and work-study distinctions, COD/NSLDS/SAIG integration, required notices, credit-balance payments, returns, reconciliation and institution-led acceptance. Future imports must follow the existing server background-processing requirement; none of those gates is satisfied by this institutional package feature.

For the liability-to-receivable model, [Populi's award-type documentation](https://support.populiweb.com/hc/en-us/articles/223793467-Step-three-set-up-financial-aid-award-types) is a concrete SIS reference consistent with this project's accounting outline. It is not a universal rule for institutional financial statements. Each institution still configures its own funded liabilities and approved treatment of scholarships and discounts.

The [SBCTC institutional accounting manual](https://www.sbctc.edu/colleges-staff/programs-services/accounting-business/clam/student-financials/student-financials-processes.aspx) illustrates why applied aid, unapplied student liability, subsequent refunds and fund/chartstring balancing must remain explicit accounting concerns. This project's present grant workflow covers application to term charges; it does not claim to implement that institution's chartstrings or the separate excess-aid payment lifecycle.

## Restricted ISIR intake

[ISIR intake and staff review](isir-intake.md) now documents the separate award-year private server-inbox workflow, with verified 2026–27 and 2027–28 layouts, explicit non-FTI field selection, shared background processing, deliberate existing-person matching, correction lineage and retained intake dispositions. It does not connect imported data to grant eligibility or authorize federal awards or disbursements.

[Cost-of-attendance planning](cost-of-attendance.md) now provides published standard term budgets and retained student estimates/adjustments, with private owner views. These estimates do not determine federal eligibility, change billed charges or authorize an aid offer or disbursement. Qualified annual/program-specific budgets and federal packaging remain separate work.

## Document SAP standards and measurements

[Published SAP policies and documented assessments](satisfactory-academic-progress.md) provide reviewed cumulative GPA, exact completion pace and completion-within-timeframe comparisons for a specific pursuit and completed period. Corrections, voids and replacements preserve original evidence and standards; private owner views omit staff references/reasons. The measurements require a complete institutional review and are not inferred from degree progress. Assessments alone do not determine warnings or close required notices; the connected outcome workflow below covers those records. The [appeal/plan workflow](sap-appeals-and-plans.md) records actual requests and agreed recovery conditions. General federal eligibility remains a separate gate; institutional grant acceptance/disbursement is unchanged.

[Retained SAP outcomes and notices](sap-outcomes-and-notices.md) now connect assessments to a named covered payment period, qualifying one-period warnings, actual external-delivery records and explicit owner acknowledgment. Corrections preserve earlier decisions and notice instructions. These SAP records remain separate from package acceptance and general eligibility/funding authority; [appeals/probation/plans](sap-appeals-and-plans.md) are available, while full source/policy qualification and institutional notice-process acceptance remain open. Optional [recorded coursework calculations](sap-recorded-coursework.md) now supply source-pinned SAP hours and institutional GPA with staff qualification; remaining program requirements remain separately reviewed.

[Program SAP schedules and progression standards](sap-policy-schedules-and-progression.md) now support exact program-wide date matching and optional cumulative credit-based GPA/pace thresholds. Assessments retain the applied selection and band; existing outcome and plan reviews use those measured results. Full category/program/calendar eligibility and remaining-requirement qualification still require institutional review.

[Verification exclusions](isir-verification-exclusions.md) now retain reviewed source-bound decisions, partial-verification boundaries and reasoned corrections. Existing source/conflict controls and federal eligibility qualification still apply.

[Reviewed term financial need](term-financial-need.md) connects current reviewed same-person/year ISIRs to qualified USD term costs and documented applicable assistance. Cross-year conflicts stop fresh use; original source facts and need reviews remain. Award authorization, annual/program-specific packaging qualification and complete assistance aggregation remain separate.


## Restore institutional grant funds and award packages

Inspect one original grant fund or award package ULID.

~~~sh
php codex sis:projections:institutional-aid --fund=FUND_ULID --json
php codex sis:projections:institutional-aid --package=PACKAGE_ULID --json
~~~

For `needs_reconciliation`, preserve a matched backup, drain writers, and repeat with `--apply` during maintenance. Reinspect for `ready` and verify the authorized fund or award view. If both views need repair, restore both before reopening.

Fund recovery verifies publications and original receipts. Award recovery checks the original package decisions, the student account, the exact selected fund publications, and the linked account postings and journals for disbursement or return. A retired fund stays retired. Earlier awards retain their original publication, and a later return remains the current outcome. Repair changes the selected view only, leaving the original account entries and journals intact.

If a linked journal view is damaged, [restore the journal header](emergency-history-recovery.md#restore-settlement-and-general-ledger-journal-views) first. For `not_verified`, follow the [emergency recovery runbook](emergency-history-recovery.md).

The isolated PostgreSQL recovery suite passed four related tests with 54 assertions. The grant case restored a returned award and its retired fund, verified the original publication, and refused repair after an original receipt or journal route was damaged.
