# Tuition refund policies and pending account credits

Open **Student accounts → Tuition and invoices**. **Refund policies** publishes reusable institutional rules; **Tuition refund credits** is the finance review queue. A tuition schedule can supply the default policy, and an individual student account can override it.

A policy calculates a proposed reduction of **invoiced charges** when a course withdrawal is accepted. It creates a pending credit. Finance must review and approve the actual amount before it changes the account balance. A credit does not send money; [cash refunds](workflow-review.md#refund-a-payment) remain a separate authorized workflow.

## Publish and assign a policy

1. Choose **Refund policies → Create refund policy**. Name the policy and select eligible **Invoiced term tuition**, **Invoiced section fees**, **Invoiced per-credit fees**, and/or **Invoiced flat term fees (prorated by original credits)**. Flat term fees start unchecked; an earlier policy that omits them keeps its original scope.
2. Enter up to twelve periods with **Through day from term start (inclusive)** and **Credit percentage**. Day 0 is the term start, day 1 is the next calendar day and negative days precede the term. Day offsets must increase; percentages must stay the same or decrease. Percentages support hundredths, from 0 through 100. After the final period, the percentage is zero. No percentage is enabled automatically.
3. Give a reason, choose **Review refund decision**, inspect the exact periods and charge types, then confirm. Editing a field requires another review. Publishing a later version preserves earlier publications and accepted proposals.
4. Open **Tuition schedules** and choose **Set schedule refund default** on the relevant schedule. Select **Use selected refund policy**, choose the policy, provide a reason, review and confirm.
5. For an individual exception, open its term bill after an account exists and choose **Set account refund override**. Choose an explicit policy, **Manual adjustment only**, or **Use schedule default**.

An account selection takes precedence over the default of the schedule retained by its term bill. **Manual adjustment only** explicitly suppresses automatic invoice-policy proposals and the older course-credit calculation for that covered bill. **Use schedule default** clears the account exception. A schedule default can also be set to manual handling.

When no invoice refund assignment exists, term tuition requires manual adjustment; an independently configured older [course withdrawal credit schedule](withdrawal-credit-schedules.md) can still govern its course-linked fees. Where an invoice policy is selected, it controls the financial credit for covered withdrawals, including which fee types are refundable. It supersedes the older course-credit percentage; the system does not apply both. Academic grade/date windows continue to govern the academic outcome.

A new withdrawal uses the policy and assignment current when it is reviewed and accepted. It retains those publications and the term-start date used for the calculation. A later policy change does not reprice an already accepted pending credit. Backdated withdrawals use their explicit effective date against that captured term start; this is not a reconstruction of which policy was active on the earlier date.

### Find a saved refund policy or assignment

Keep the publication reference shown in review. If a confirmation reply is interrupted, choose **Check saved refund policy publication**. To check later, use **Find a refund policy publication** from the policy list or the original schedule or account assignment.

The lookup verifies the original publisher, current setup authority and the protected operation after audit. It shows the original policy or assignment beside the current settings. An account assignment also verifies the same account, student, canonical person and term bill, and shows the current directory privacy notice. A lookup creates no withdrawal credit, payment refund or new policy.

The policy list verifies the selected page after audit. A reply for a different position is refused, including when the reply contains no policies.

## How the amount is calculated

The policy uses the actual invoiced amount, including any invoice discount, rather than today's rate or the original unadjusted estimate.

- **Term tuition and selected flat term fees:** each actual invoice line is prorated by the withdrawn course's original academic credits divided by the total academic credits present when that invoice was issued. Round that share to the nearest minor currency unit, with halves rounded upward. Apply the policy percentage to that share and round half upward again. This flat-fee choice explicitly adopts credit proration; it does not claim the whole fee for each course or infer an institution's refund policy.
- **Section and per-credit fees:** use the actual invoiced charge tied to that enrollment and apply the percentage, rounding half upward.
- **Earlier credits:** earlier manual credits offset the proposed entitlement. The system retains how much was allocated to each withdrawal proposal so that the same earlier credit is not deducted repeatedly for later courses. Active approved policy credits are identified from their actual recorded entries. Pending proposals reserve their amounts; no source charge can be credited beyond its remaining original amount.

For example, suppose an invoice contains 1,000.00 tuition for twelve academic credits, and a three-credit course is withdrawn in a 75% period. Its tuition share is 250.00 and its proposed tuition credit is 187.50. A refundable 40.00 section fee adds 30.00. Finance reviews 217.50 before acceptance, subject to existing credits and reservations. This illustrates configuration; institutions supply their own dates, percentages and eligible fees.

Each incremental invoice retains its own course/credit basis. A later registration or catalog change does not change that earlier basis. CEUs and auditing do not increase the academic-credit fraction; an auditor's invoiced section fee can still qualify if the policy includes it. With no original academic credits, the tuition/flat-fee share is zero; institutions needing another allocation must use a separately reviewed adjustment. Independent manual charges and application/transcript service fees remain outside this invoice-policy calculation and use their own adjustment/refund workflows.

A discounted flat term fee of 10.01 invoiced across two equal-credit courses has a 5.01 share for each course. At 50%, each proposal is 2.51 before earlier credits or reservations. At 100%, pending proposals can reserve only 5.01 and 5.00: combined credits cannot exceed the original 10.01. This rounding example does not prescribe institutional dates or percentages.

The amount displayed during a withdrawal review is an estimate. Source balances, earlier-credit allocation and proposals committed together can reduce the final pending amount. Staff review the captured proposal and current account before approving any money effect. Reservations follow accepted server decisions, not browser-click order.

## Withdraw a course or a selected group

Individual staff/student drops, selected-course drops and guided hiatus/withdrawal plans use the same coordinator. Their review shows that an invoice-policy credit requires finance approval. They cannot choose a different percentage or grant themselves a credit. The academic outcome, protected proposal/index, required audit and original drop receipt commit together; failures roll the entire withdrawal back.

An early drop continues to reverse its actual course-linked charges under the existing drop/add workflow. The invoice policy can separately propose the tuition and selected flat-term-fee shares; it does not propose a second credit for those already-reversed course fees. A later withdrawal retains the original charges and proposes the selected tuition/fee credit. Posted academic grades, original invoices and historical registration facts remain intact.

If no issued charge qualifies or the period is over, the retained outcome is **No invoiced credit due** and no money is posted. It does not enter the pending queue. Unissued estimates still need deliberate invoice review; an invoice issued after an earlier withdrawal does not silently generate a retrospective refund. Existing-record conversion, retrospective reassessment and bulk/background billing remain separate work.

Open a withdrawal credit to check each original invoice amount, eligible share and amount at the retained policy percentage. Half cents round up. An earlier credit counted toward this proposal reduces that amount. The amount available on the charge at proposal time also limits the result. A pending reservation can lower the available amount without posting a credit. The proposed and approved amounts remain separate, including an approved zero.

Students and Finance use the same retained breakdown. Finance checks the reviewed case, action, original charge references and entered amounts before confirmation. A mismatch removes the review. Open the credit again to check its current details.

## Finance review

1. Open **Tuition refund credits** and choose **View refund credit**. Check the student, section, term, effective withdrawal date, captured term start, policy percentage and each proposed amount.
2. Use **Open original invoice** to inspect the retained source and return with **Back to refund credit**. **Open term bill** provides the broader invoice/account context. Each term bill also has **Withdrawal credits** for that bill's complete paged outcomes, including declined and zero-due decisions.
3. Choose **Review credit approval**. Staff may reduce or exclude individual amounts, but cannot increase them beyond the captured proposal or remaining source charge. Give a reason, review the exact amounts and confirm. **Review decline** records zero amounts with a reason and retains the original proposal.

Confirmation records the decision, linked account credits, balanced journals using the original charge counterparts, routing and required audit atomically. A missing/closed accounting period, changed bill/account, expired new review, lost authority or failed audit leaves the proposal pending. Refresh the source and obtain a new review. An accepted original confirmation can be retried after expiry or later activity without repeating credits; current authority still applies.

The original invoice remains the issued document. Its current account statement includes approved credits separately. Pending credits have no effect on balances or payment amounts. A pending policy credit prevents academic reinstatement; finance must decline it or finish the review first. Active approved policy credits must be resolved through the existing reviewed reversal process before reinstatement. Reinstatement itself never refunds cash, reverses credit or reprices tuition.

Students see their own proposals and accepted amounts through **My campus → Student accounts → term bill → Withdrawal credits**. They have no approval controls. Ordinary owner responses omit staff reasons, account-source operation identifiers and internal publication references. Having a staff role does not bypass the owner boundary on a portal route.

## Check a decision from the original withdrawal

In **Find your saved course drop or withdrawal**, open your receipt and choose **Check tuition credit decision**. Compare the original proposal with the amount Finance approved, including partial approvals. A decline or a decision that no credit was due applies only to that withdrawal. Check your account for later adjustments and the current balance.

If the lookup fails, choose **Retry tuition credit check**. This reads the same withdrawal again without submitting another request. A later withdrawal after reinstatement has its own decision.

## Review withdrawal credits

Students and staff can page through 20 summaries at a time. Opening a case checks access again before showing its charge details. Use Retry withdrawal credits after an interrupted list read. Returning from details restores focus to the selected case if it is still on that page. A notice explains when it has left the page.

## Trace a refund after a paid invoice

When a student withdraws after paying the invoice, the proposal leaves the statement unchanged until Finance decides it. An approved reduction can create a credit balance. Record money returned to the student separately against the payment that funded it. Use **Refund payment** on the original payment and check the amount and completed refund reference. After an interrupted confirmation, use **Check saved account decision** before attempting any further posting.

In **Student accounts**, the student can choose **View statement**, open the payment link on the refund and return to the same statement row. **Review term bill → Withdrawal credits** shows the separate tuition decision. The issued invoice keeps its original figures.

In the original invoice, **Open student account** opens the current statement when the account reference matches the selected term bill and is available in the student's account list. The statement shows posted credits and payments. **Back to invoice** reloads the issued document and restores focus to the account button.

In the fictional browser example a $400.01 payment clears the bill. Finance approves $160.00 of the proposed $200.01 reduction. The statement then shows a $160.00 credit. The system rejects a $160.01 refund. Recording the completed $160.00 refund against the original payment brings the balance to zero while the withdrawal remains recorded.

## Recover a refund decision

Policy publications, schedule/account assignments, credit approvals and declines share the same confirmation recovery. If a reply is interrupted, choose **Retry original request**. The exact original proof and draft remain locked, including amounts, periods, fee choices and policy selection. Return, refresh, native drawer closure and workspace navigation cannot abandon the uncertain confirmation. A successful command must also finish its required current-source read before leaving the review. A conflict or interruption during that read retains the original retry rather than enabling another decision.

A definite refusal disables the old proof. Choose **Refresh refund details** to read the actual proposal, publication or assignment before reviewing again. Failed reads retain the comparison and draft. Successful refresh preserves the reason, per-source amounts, ordered periods, eligible fee choices and selected policy, including a choice from a later page without duplicate options. A proposal already decided by another accepted command returns to its current details. Pending reads pause new reviews/confirmations, and edits or a refresh invalidate earlier pending review responses.

Denied private reads clear the current owner or staff context; an expired owner session uses the portal's sign-in flow. Inactive replies cannot restore private details, initiate a follow-up current read or reopen a closed view. Existing invoice and term-bill return paths remain available. The [connected qualification](student-browser-qualification.md#invoice-withdrawal-proposals-finance-decisions-and-recovery-bundle) covers both reduced approval and deliberate decline through later reinstatement and a separate withdrawal, preserving original invoices and accepted receipts. External cash refunds, retrospective reassessments and institutional acceptance retain their separate scope.

### Recover the student’s withdrawal-credit view

**Retry billing read** repeats the same term-bill list cursor or selected refund case. If a continuation fails, the last accepted page stays visible with its actions paused. Retry the continuation or keep that page. **Back to withdrawal credits** rereads the originating page and focuses the selected case if it is still present. Returning to the bill preserves its selected invoice page. The reader verifies the returned bill and cursor even when the page is empty. Denied or mismatched data clears the private reader, and a closed dialog cannot be brought back by a delayed response.

The owner view keeps each charge’s proposed amount separate from the approved amount. Pending and declined cases have no approved line amount. An explicitly approved zero is shown as zero. **Open original invoice** on a charge opens the specific issued invoice through the private reader for the same bill. After a failed read, retry that invoice. **Back to withdrawal credit details** reloads the case and returns focus to the selected charge’s invoice action. The response supplies the invoice reference for that link and withholds accounting source identifiers, internal evidence and staff reasons.

## Permissions and preservation

Reads require `sis:finance:read` and `sis:student:read`. Reviewing/accepting credits additionally requires `sis:finance:post`; publishing policies and assigning defaults/overrides additionally requires `sis:finance:ledger`. Duties are checked again at confirmation and accepted retries. The feature grants no roles automatically.

Policy publications, assignments, proposals and credit decisions use the existing protected event table. Three ULID support tables hold verified policy/assignment headers and indexed case routing; they are not a second history store. Existing tuition streams and invoice facts remain unchanged. Invoice course bases are derived from their genuine accepted registration prefixes, not fabricated from current catalog rows. Required reasons, expected versions, original-operation receipts and person/student/finance locks protect acceptance. Ordinary reads do not mutate cases or replay side effects.

Case directories use twenty-record keyset pages and a shared bounded replay allowance. Existing per-term limits remain 500 decisions, fifty current retained courses, one hundred proposal lines and two MiB retained state. Browser mutations retain CSRF protection; private reads and review responses are no-store with debug collectors suppressed. Private data and review tokens stay out of browser storage. No notification, report, external payment request or automatic cash refund is generated.

## Recover a credit decision

Save the **Refund decision reference** at review. If the confirmation reply is lost, use **Check saved refund decision**. To check later, open **All term bills and invoices → Review term bill → Withdrawal credits**, select the same credit, and use **Find refund decision receipt**. The original reviewer needs current student read, finance read and posting permissions.

The receipt shows the recorded approval or decline, timestamp and amounts by original charge. Checking it never posts a second credit. A credit reduces the account balance. Any return of funds to the payer has its own payment refund record. If a receipt cannot be confirmed, verify the reference and current case before acting.
