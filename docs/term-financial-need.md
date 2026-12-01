# Reviewed term financial need

Financial aid staff can connect a student's USD term cost estimate to an actual reviewed ISIR and documented applicable other assistance. The calculation, sources and later corrections remain in the budget's history. This completes **reviewed source → qualified costs → assistance review → calculation → correction/withdrawal → private owner view**.

This planning workflow supports FSEOG, Federal Work-Study and Direct Subsidized Loan calculations for one term wholly within one award year. It does not authorize awards, determine general eligibility, calculate Pell, apply loan/program limits or prepare an annual package.

## Prepare the sources

Complete the person's [ISIR intake](isir-intake.md), [verification](isir-verification.md) and [conflict/source review](isir-conflicts.md) as applicable. The selected source must have a numeric SAI, current canonical-person match and **Intake reviewed** status with current blockers resolved. Known open person conflicts in other award years also block fresh use.

Publish an applicable [standard term budget](cost-of-attendance.md). This need feature requires USD and a complete term inside the selected July-to-June award year. Ordinary planning estimates keep their other currencies and overlapping-year scopes without a need review.

Qualify the student's actual program, intended period, enrollment circumstances and applicable cost allowances through the institution's approved process. Review all applicable assistance, including estimated Pell, institutional and outside awards where relevant, and resolve exclusions/offsets there. The SIS does not inspect the external evidence or automatically collect every award. Familiar cost-component labels do not establish federal allowability by themselves.

## Record a review

Open **Student account → Cost of attendance → Assign a term budget**, or **View budget → Revise cost estimate**, and choose a standard publication. Staff with ISIR read authority can enable **Include a term financial-need review**.

1. Choose **Funding program being reviewed**. Use **Load program pursuits** and **Load matched ISIR records**, then select **Program pursuit** and **Reviewed ISIR for this award year**. Choices are paged; a pending or missing-SAI case cannot supply a review. Current case conditions are checked again on the server.
2. Enter the **Private program and period cost-qualification reference** and **Private complete assistance-review reference**. Keep sensitive documents, tax data and personal narratives in the approved system.
3. Add up to forty included assistance entries with non-sensitive labels and exact USD amounts. Each entry is bounded at 99,999,999 cents; the total cannot exceed 999,999,999 cents. An empty list explicitly records that the documented review found no applicable assistance. The software does not invent exclusions or certify completeness.
4. Confirm **I qualified these costs for the funding program and period and reviewed all applicable assistance and exclusions.** Cost/source/reference/assistance changes clear the attestation. Add/remove/edit actions invalidate confirmation.
5. Enter **Private staff reason**, choose **Review attendance budget**, inspect the exact cost/source/assistance proposal, then **Confirm attendance budget**.

The accepted snapshot retains pursuit/program, original ISIR position/transaction and signed SAI, related source references, included assistance, qualification references, actual server review date and result. It creates no charge, aid offer, student acceptance, journal posting, refund or new person.

## Calculation

| Value | Exact calculation |
| --- | --- |
| Effective SAI | Full annual SAI with negative values treated as zero, converted to USD cents for arithmetic |
| Need before assistance | Maximum of zero and term COA minus effective SAI |
| Remaining need | Maximum of zero and term COA minus effective SAI minus documented applicable assistance |
| Remaining cost room | Maximum of zero and term COA minus documented applicable assistance |
| Assistance above costs | Maximum of zero and documented applicable assistance minus term COA |

The ISIR's original signed index is preserved. The annual SAI is not divided by terms or prorated to weeks/months. Amounts use integer cents, without persisted floating-point arithmetic.

For fictional term costs of $15,000, SAI of -500 and applicable assistance of $8,500, effective SAI is zero and remaining need is $6,500. With SAI of 2,500 instead, remaining need is $4,000.

These are planning figures. Assistance above costs prompts review rather than an automatic overaward determination, aid cancellation or Pell adjustment. Remaining cost room is not a non-need-based loan award. Eligibility, program limits, exclusions/offsets, Pell-first requirements and institutional packaging acceptance remain separate gates.

## Revise or withdraw

New ISIR transactions, rematching, identity changes or changed related casework can make the retained ISIR context stale. The detail view flags this without recalculating earlier figures. Reassess through a new budget revision with a currently reviewed source before further planning.

The source-current flag (`need_source_current`) covers ISIR/person/related case context only. It does not prove that externally reviewed costs and assistance remain complete, or automatically detect new institutional/outside awards. Explicitly revise those documented inputs when circumstances change.

Corrections require a new reasoned review and fresh attestation. To withdraw only the current need review, clear **Include a term financial-need review** and confirm the budget revision. The current estimate then has no need review; earlier reviews remain in history. Omitting existing review data without an explicit withdrawal is refused.

**Withdraw estimate** retains original costs and need evidence exactly while making the estimate inactive, even after source/publication retirement or source changes. A later active revision requires applicable current sources. Original accepted retries return their original receipt after later source changes or proof expiry, subject to current authority.

## Privacy and access

Existing current SQL cost/student/finance read and cost-assign duties protect the respective actions. **sis:isir:read** is additionally required for source choices, recording/revising/removing a need review, withdrawing an estimate containing one and accepted-operation retries. No permission or grant is added.

Staff lacking ISIR read can still read ordinary cost estimates; raw need details and relevant edit controls are omitted. Owners see only their own program/funding context, review date and aggregate planning results. ISIR IDs, original/effective SAI fields, assistance-entry labels, qualification references, staff attestations and raw casework are omitted. Payer links gain no access.

Browser mutations retain CSRF; responses are private/no-store without debug collectors. No private draft, proof or source reference is saved in browser storage. Expected versions, expiring actor/source/input-bound reviews, existing role/person/term locks, mandatory audits and final authority/source/expiry checks protect atomic acceptance. A final source change rolls back the protected write.

## History and limits

The genuine optional need_review extends AttendanceBudgetWasRecorded and the existing attendance_budget stream in the sole protected sis_history_events. Revisions/withdrawals retain earlier facts; earlier absent fields and hashes stay unchanged. The routing projection stores no SAI, assistance, result or evidence references. No migration, parallel journal, report or notification category is added.

Reads verify actual original ISIR positions and related references independently of today's disposition. Coordinated reads share 6,000-event /4 MiB /three-second allowances, with at most forty person cases and twenty source choices per page. Existing budget/list bounds also apply. Limits stop a read instead of accepting partial evidence as clear.

## Guidance and remaining scope

The Department's [2026–27 FSA Handbook, Volume 3, Packaging Aid](https://fsapartners.ed.gov/sites/default/files/2026-2027/2026-2027_Federal_Student_Aid_Handbook/_knowledge-center_fsa-handbook_2026-2027_vol3.pdf) explains full annual SAI, treatment of negative SAI, applicable assistance and the different Pell/non-Pell cost bases. Its [COA guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol3/ch2-cost-attendance-budget) describes cost allowances and institutional responsibilities. Sources reviewed November 29, 2026.

Documented [SAP assessments](satisfactory-academic-progress.md), [outcomes/notices](sap-outcomes-and-notices.md) and [appeals/plans](sap-appeals-and-plans.md) have their own implemented review workflows; they do not authorize a need review or funding. Annual/program-specific automatic COA qualification, crossover allocation, complete assistance aggregation/monitoring, Pell, general eligibility, full institutional qualification, federal packaging/limits/exchanges and institution-led funding acceptance remain separate requirements or unfinished work in the [roadmap](development-roadmap.md). This workflow enables no federal disbursements.

A separate [annual Pell cost calculation](federal-aid-eligibility.md#annual-pell-cost-calculation) now supports reviewed ordinary semester/quarter cases. It neither changes this non-Pell term-need calculation nor reuses term totals as qualified full-time costs automatically. Other annual costs and federal packaging remain open.
