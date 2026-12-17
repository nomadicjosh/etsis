# Cost-of-attendance planning

Cost-of-attendance budgets estimate educational expenses for a term. They help staff and students understand costs beyond the bill, such as books, housing, food and transportation. A budget is separate from an invoice, payment plan, aid offer or financial eligibility decision.

This workflow provides published standard budgets, student assignments, documented individual adjustments, withdrawal and private portal views. An optional [reviewed term financial-need workflow](term-financial-need.md) connects a qualified USD term estimate, actual reviewed ISIR and documented assistance. The [annual Pell cost calculation](federal-aid-eligibility.md#annual-pell-cost-calculation) separately retains qualified full-time costs for supported semester/quarter cases. Pell awards, other annual federal budgets and program-specific funding limits remain separate.

## Set up a standard term budget

Open **Student accounts → Standard term budgets → Publish standard budget**. Enter:

1. A descriptive name identifying the students and assumptions covered, such as **Fall 2026 undergraduate, full time, on campus**. Create separate standards for groups with different reasonable cost assumptions; assignment is a deliberate staff choice.
2. The award-year start, term and currency. `2026` means July 1, 2026 through June 30, 2027. The term must overlap that award year. The year is selected explicitly and is independent of today's calendar year. Future years are supported when the corresponding term exists.
3. Non-negative estimates for tuition, required fees, books/materials/equipment, housing, food, transportation, personal expenses, dependent care, disability-related expenses, loan fees and professional licensing/certification. Enter zero for components that do not apply. Component names do not automatically establish federal allowability.
4. Availability and a private publication reason. Review the complete term dates, year, currency, amounts and total, then confirm.

Amounts use the selected currency's decimal precision. For example, JPY uses whole units and KWD permits three decimal places. Each component is bounded at 99,999,999 minor units and the total must be positive and at most 999,999,999 minor units. No floating-point amount is persisted.

**Publish a new revision** changes a standard prospectively. Year, term identity and currency are fixed; create a separate standard for another scope. The publication retains the actual term code/dates. If current term dates change, republish the standard before new assignments. Earlier publications and assignments keep their original term facts. Retiring a standard prevents new use; it does not erase students' estimates.

No institutional average costs are seeded. Staff must establish reasonable amounts and group assumptions from approved institutional sources.

## Assign and revise a student's estimate

Open an existing **Student account → Cost of attendance → Assign a term budget**. The publication picker shows available standards for that account's term and currency, with twenty-item paging. Select the applicable group and review its assumptions and amounts against the student's circumstances. The workflow does not infer enrollment status or choose a group automatically.

The budget list verifies the requested page and distinguishes the account list from the standard picker. A further page is offered only after the extra estimate or standard publication has been verified.

Review the costs and enter a private reason. If the costs differ from the selected publication, supply a non-sensitive **Individual adjustment evidence reference** from the approved institutional system. Review and confirm the complete proposal. One estimate is maintained for each account and award year; use **Revise cost estimate** for an existing estimate rather than assigning another one for the same year.

A student estimate retains the exact standard publication, original term dates, amounts, person/student/account scope and staff decision. A later standard revision does not recalculate it. To apply a new standard publication or update individual costs, explicitly revise the student's estimate and review the differences. When revising against a new standard, amounts retained from the earlier estimate may themselves require an adjustment reference if they differ from the new standard.

These adjustments are planning decisions. Recording a reference here does not exercise federal professional judgment, resolve conflicting information or approve a particular federal expense. Follow the institution's approved process before using an amount in actual federal packaging. Keep sensitive documents, tax information and medical or dependent details in the approved system; do not copy them into references or reasons.

**Withdraw estimate** marks the current estimate withdrawn while retaining its exact amounts and history. Withdrawal remains available when its original standard is retired or current term dates have changed. It cannot replace costs or evidence through the withdrawal action. An authorized staff member can later use **Revise cost estimate** with a currently available, applicable publication. Earlier active and withdrawn decisions remain history.

Accounts and their charges are not created by this workflow. A cost decision does not alter the account balance, invoices, accepted aid, financial journals or accounting periods.

## Recover a budget confirmation

If the result is uncertain, leave the editor open and choose **Retry original request**. The editor keeps the exact reviewed command locked in memory. If the server already recorded it, the retry returns the original decision. If confirmation succeeded but the history could not be loaded, choose **Reload recorded budget**. This only reads the budget and verifies the recorded revision against the decision and event references.

Check the current estimate and **Budget revisions** before making another change. Closing the tab discards the local review. A rejected review requires another review before confirmation. The [directory notice](student-directory-privacy.md#institutional-grants-and-cost-estimates) follows the student through the estimate and its supporting records.

## Find a recorded budget decision

At review, keep the **Budget decision reference** in the protected case record. After closing the drawer or tab, open the same account, choose **Cost of attendance** and select **View budget** for the original year. For a standard publication, reopen the record under **Standard term budgets**. Choose **Find recorded budget decision** and enter the reference.

The original reviewer needs current access to that decision, including ISIR access when the revision included or removed a need review. The lookup checks the recorded operation and source publication, then reloads the exact budget. Compare the original estimate, reason and date with **Current budget details**. An earlier adjustment can still be verified after withdrawal. If the current read is interrupted, retry the lookup with the same reference. A lookup cannot confirm an unfinished review or change a bill.

## Student portal

The signed-in account owner opens **Student accounts → Cost of attendance** to see the current estimate, its retained term dates and component totals. **View budget → Budget revisions** shows the retained estimates, including withdrawn ones. Each revision lists the changed amounts against the previous revision and identifies withdrawal or restoration separately. The first estimate has no comparison.

A temporary read failure offers a retry of the same page or budget. If the next page cannot load, the last loaded page stays visible and can be kept. Returning from a budget rereads the same page and returns keyboard focus to that budget if it is still there. Unavailable access clears the private view.

Staff editing, private reasons, external evidence references, actor identities and internal review metadata are omitted. Students cannot assign, adjust, withdraw or accept a budget as an aid package. Existing aid offers retain their separate acceptance workflow.

## Duties and review controls

| Work | Required authority |
| --- | --- |
| Staff reads, term choices and publications | `sis:aid:costs:read`, `sis:finance:read` and `sis:student:read` |
| Publish or retire standards | All read duties plus `sis:aid:costs:manage` |
| Assign, revise or withdraw student estimates | All read duties plus `sis:aid:costs:assign` |
| Revise or withdraw an estimate with an attached financial-need review, or select/record/revise/remove its protected need sources | Applicable existing duties plus `sis:isir:read`; the same additional duty applies to accepted-operation retries |
| Portal estimate/history | The actual current canonical owner of that student account |

Staff without ISIR-read authority can still read ordinary cost estimates, while protected need details and relevant edit controls are omitted. Revising the costs of an estimate that contains a need review also crosses that review's source boundary. See [term financial-need privacy and access](term-financial-need.md#privacy-and-access).

The migration adds definitions and self-implications only, with no role or user grants. Every private request rechecks the signed-in account and current authority. Browser mutations retain framework CSRF protection; responses are private/no-store with debug collectors suppressed.

Twenty-minute reviews bind the staff actor, exact amounts, reason, publication/source state and expected budget version. Editing a field clears confirmation; delayed responses cannot authorize a changed form. Confirmation rechecks current duties, person/account routing, term and publication state, expiry and required audit. A failed check rolls back the event and projection. The exact accepted operation can be retried after expiry or later changes to retrieve its original result, without overwriting newer decisions. Current action authority is still required.

Publications and student revisions share the existing protected event journal through `attendance_budget` streams. The ULID routing table is reconstructible and stores no component amounts, evidence or reasons. Reads authenticate the retained history, projection and referenced original publication. There are no inferred historical budgets or automatic notifications. Replay is bounded: at most 64 revisions per budget, 1 MiB/two seconds for a selected stream, with shared limits for lists. Limits stop the operation rather than truncating facts.

## Federal packaging boundary

The Department's [2026–27 cost-of-attendance guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol3/ch2-cost-attendance-budget) explains educational cost estimates, standard student groups and allowable components. Federal rules restrict particular components and circumstances; this planning editor does not enforce every such rule or establish federal compliance.

Pell uses an annual full-time cost basis and program-specific enrollment rules, discussed in the [Pell enrollment and COA guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch3-pell-grant-enrollment-intensity-and-cost-attendance). A term estimate is not a Scheduled Pell Award or a qualified annual Pell budget. Do not simply sum term estimates, apply an SAI or prorate them to infer an award. Terms crossing award-year boundaries require deliberate allocation in the eventual packaging process; separate planning estimates must not be double-counted.

General federal eligibility, qualified annual/program-specific COA, federal packaging, COD/NSLDS/SAIG exchange, loans/work-study and federal funding/recovery are outside this term-planning feature. [Cross-year conflict coordination](isir-cross-year-conflicts.md), [verification exclusions](isir-verification-exclusions.md), [SAP](satisfactory-academic-progress.md) and [reviewed term financial need](term-financial-need.md) have separate implemented review workflows; they do not authorize an award automatically. [Institutional grants](institutional-financial-aid.md), [ISIR verification](isir-verification.md) and [conflict/source review](isir-conflicts.md) keep their own controls.


## Restore standard budgets and student estimates

Use the original internal standard budget or student estimate ULID.

~~~sh
php codex sis:projections:attendance-budget --preset=PRESET_ULID --json
php codex sis:projections:attendance-budget --estimate=ESTIMATE_ULID --json
~~~

For `needs_reconciliation`, preserve a matched backup, drain writers, and repeat the same command with `--apply` during maintenance. Reinspect for `ready` and check the authorized budget view. When both rows need repair, restore both before reopening. A `not_verified` result requires the [protected evidence procedure](emergency-history-recovery.md).

The repair checks original decisions and receipts. A student estimate must match its recorded account, student, and term, and the exact standard publication selected by each estimate decision. The repair verifies retained need-review evidence when present. Later standard revisions leave earlier estimates intact, and previously withdrawn estimates remain withdrawn. The command restores only the selected view, preserving recorded costs, adjustments, and account activity.

Isolated PostgreSQL passed the budget recovery case and two related ledger cases with 38 assertions. The budget case checked read-only inspection, refusal for a missing original publication receipt, and restoration of a withdrawn estimate after the standard was revised and retired.
