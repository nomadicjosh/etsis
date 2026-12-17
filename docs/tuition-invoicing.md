# Tuition schedules, pending charges and student invoices

Open **Student accounts → Tuition and invoices**. The same tool is available from **Term billing**, **Journals** and **Chart of accounts**. This workflow connects an institutional tuition schedule to accepted registrations, staff review, an issued invoice and balanced accounting entries.

A pending estimate does not change the student's account balance or the amount available for online payment. Confirming an invoice creates its actual charges. The student can review pending estimates and issued invoices in **My campus → Student accounts**, including before an account has been opened.

## Prepare and assign a schedule

1. Create a classified **income** account in **Chart of accounts**. Publish the currency's [accounting mapping and an open accounting period](student-ledger-accounting.md). The tuition income account must use the same currency and cannot be the receivable control account.
2. Open **Tuition and invoices → Tuition schedules → Create tuition schedule**. Enter its name, currency, income account and credit brackets. Supply an institutional reason, review the exact definition and confirm it.
3. Choose **Assign a tuition schedule**. Select a student, academic program or term, choose the published schedule, give a reason, review and confirm. Assignment is also available from the student record's **More** menu and program/term record actions.
4. Register courses through the ordinary staff, portal, grouped schedule or waitlist workflow. An accepted registration creates pending tuition and applicable fees in that student's term bill. Registration, its pending billing decision and required audit are atomic.

Assignment precedence is **student → current academic program → term**. The student assignment applies to that student across terms; the program assignment applies when that program is the student's primary program at the start of a new term bill. Clearing an assignment uses the next available fallback. A term assignment establishes the default for students without a higher-priority assignment.

An existing term bill retains the selected schedule, assignment, accounting publication and additional-fee definitions. Editing today's schedule or changing the student's primary program does not rewrite that bill. Before its first invoice, authorized staff can use **Review current schedule repricing** to deliberately adopt the current assignment and additional fees. The review becomes stale if those sources change before confirmation. Once any invoice is issued, the term keeps its retained pricing; use a reasoned account adjustment to correct issued charges.

## Credit brackets

Open **How tuition was calculated** on the student or staff term bill to see the retained schedule, inclusive range, flat amount and any credits priced above the threshold. Separate fees do not count toward this figure. The estimate uses registered academic credits and rounds the variable amount once to the nearest minor unit, with halves rounded up.

For example, a flat 100.00 plus half a credit at 100.01 gives 150.01. If the office reviews that quote and invoices only 120.00, a later estimate of 180.00 leaves 29.99 of tuition pending. The earlier discount stays settled. A lower estimate can also fall below a previously reviewed quote, even when the office excluded the whole charge. Check the account for actual credits or refunds.

Each bracket uses:

**Flat amount + amount per additional credit × academic credits above the specified threshold.**

A bracket may also set a **Tuition cap**. Apply it to the flat amount plus rounded variable tuition, before any separate fees or invoice adjustments. The term bill shows the amount before the cap, the cap and the resulting quote. An issued invoice with capped tuition shows those amounts as of issuance and the earlier quotes already reviewed.

Ranges include both endpoints. Cover **0 through 999.999 academic credits** exactly once, without gaps or overlaps, using up to twelve brackets. Amounts use the selected currency's decimal precision. Credit quantities support thousandths; the final calculated amount rounds once to the nearest minor currency unit, with halves rounded up.

An illustrative schedule, in a currency with two decimal places:

| From credits | Through credits | Flat amount | Rate per additional credit | Rate applies above |
| --- | --- | --- | --- | --- |
| 0 | 11.999 | 0.00 | 100.00 | 0 |
| 12.000 | 18.000 | 1,000.00 | 0.00 | 12.000 |
| 18.001 | 999.999 | 1,000.00 | 100.00 | 18.000 |

This example charges 300.00 for three academic credits, 1,000.00 for twelve through eighteen credits and 1,200.00 for twenty credits. It is an example of configuration, not a recommended institutional rate. A bracket can deliberately change the total at a boundary; inspect those boundaries before publishing.

Zero academic credits produce zero tuition. Auditing does not contribute academic credits; its accepted audit/section fee can still be pending. CEUs are a separate measurement and do not increase the tuition credit quantity. Accepted offering and student-selected academic credits supply the quantity; later academic corrections do not silently reprice an issued invoice.

## Additional fees and existing records

On student and staff term bills and issued invoice screens, each per-credit fee shows that registration’s credits, retained rate and full fee before adjustments. For example, three credits at 5.00 give a 15.00 fee. If the office invoices 10.00, an early drop reverses the charged 10.00. A later registration has a separate fee. Opening the earlier invoice continues to show the original calculation and charge.

**Term billing** continues to define additional fees, either once per term or per registered academic credit. New tuition authoring uses **Tuition schedules**. Earlier tuition-rule definitions and their charges remain readable and can be retired; they are not converted into invented schedule publications. Resolve active earlier tuition rules before using a schedule for the same term/program.

For an assigned schedule, the first accepted registration retains applicable additional-fee definitions and their original accounting counterparts. A flat fee already posted to the term account is not charged again. Section fees retain the accepted section code, quantity and amount. Additional fees can be explicitly refreshed by repricing before the first invoice; they are frozen afterward. Publish the intended fees before accepting registrations.

A term without an assigned schedule or an existing term bill continues its existing immediate section/additional-fee workflow. Assigning a tuition schedule deliberately enables pending invoice pricing for that student's new term bill. It does not manufacture pending charges or historical registration facts from old balances.

Activation refuses to start a term bill alongside other already-recorded registrations in that term. Existing term registrations need a separate explicit opening-billing review; automatic historical conversion is outside this feature. Start with a new term or use the institution's existing reviewed manual account workflow for older work. Ordinary batch billing cannot bypass invoice review for a student term covered by a schedule or retained bill.

## Review and issue an invoice

1. Open a pending term bill. Inspect the student, term, registered academic credits, schedule and each pending line. These estimates are **not yet payable**.
2. Choose **Review and issue invoice**. Check the due date, which initially proposes thirty days from today. Select an explicit current or future date under institutional policy.
3. Adjust each line's amount as necessary. **Remove from this invoice** sets its amount to zero; **Restore quoted amount** restores the estimate. Give the reason for the complete billing decision.
4. Choose **Review billing decision** and inspect the quoted and proposed amounts. Editing any field discards the review. Confirm only after checking the complete invoice.

A zero line remains on the issued invoice as an explicit exclusion. Its quoted quantity is settled by that review, so the excluded or discounted amount does not silently reappear on the next invoice. A later course produces only new positive pending increments against the previously reviewed quote. An invoice containing only excluded lines creates no student account, money posting or GL journal.

In **How tuition was calculated**, students and staff can reconcile the reviewed tuition quotes with **Tuition originally invoiced**. All original tuition lines on this term bill count, including those outside the current invoice page. Increases and reductions are shown separately. A $300 quote excluded in full contributes $300 to reviewed quotes and $0 to invoiced tuition. Separate fees, account credits, payments and refunds do not change these original tuition amounts.

When a later withdrawal lowers the estimated tuition below the quotes already reviewed, the staff term bill shows the difference between those quotes. A positive difference can also appear after an invoice excluded the entire tuition charge. Use the issued invoice, withdrawal credit and account records to verify the actual financial outcome.

For positive lines, confirmation commits the retained invoice, student-account charges, original income counterparts, balanced journals, invoice index and audit together. A missing/closed accounting period, stale registration/account/profile, expired review or failed required write rolls the entire new issue back. Pending charges remain available for a fresh review. An already accepted original confirmation can be retried after its twenty-minute review expiry without issuing or charging again; current authority still applies.

Each invoice retains its original student name and institutional ID, reference, issue time, due date, currency, quoted amounts, actual amounts and source pricing. Opening it later shows these issued facts. Account payments, credits and refunds affect the current statement separately. Staff can open the linked account with a return to the invoice. Staff and the verified student owner can print the private invoice or save it through the browser's Print action. Issued invoices are paged and retained; there is no public invoice URL or email attachment in this workflow.

In the student portal and staff workspace, an adjusted invoice line shows the retained quote beside the invoiced amount. A line issued at zero from a positive quote is marked **Excluded from this invoice**.

## Recover a billing confirmation

Schedule publications, assignments, unissued repricing and invoice issue share the same reviewed-form recovery as [invoice refund decisions](tuition-refund-policies.md#recover-a-refund-decision). If a response is interrupted, choose **Retry original request**. The original proof, due date, line amounts/exclusions, bracket values/order, income selection, assignment target and schedule remain locked. Refresh, return, native drawer closure and workspace navigation cannot abandon an uncertain confirmation. An accepted command must also complete its current-source read before leaving the comparison; a failed or conflicting read retains that exact original retry.

On a saved billing receipt, choose **Compare tuition then and now**. Finance can see the verified registered credits, quote, reviewed amount, originally invoiced amount and pending tuition at the original decision and today. The comparison uses the original decision’s position in protected billing history. It is a review of recorded facts and does not post another charge. Retry the comparison from the same receipt if the current read fails.

A definite refusal disables the old confirmation. Choose **Refresh billing details** to read the current schedule, assignment or term bill before reviewing again. Failed reads retain the comparison and draft. Successful invoice refresh preserves proposed amounts by their source keys, including zero exclusions, while displaying any new pending lines. Schedule and assignment refresh retain draft values and selections; accepted repricing or issue can return to its verified current record. Another review stays paused while a source refresh or earlier review is pending. Edits, target changes and fresh reads invalidate obsolete review responses.

Current readers verify the selected record and relevant bill, owner scope or currency. Denied private reads clear the local owner/staff view, and an expired owner session uses the existing sign-in flow. An opening owner dialog waits for its native opening event before starting the guarded read; a closed/replaced task cannot display a late result or start a follow-up private read. Invoice/account, refund and payment-plan return paths remain available. Proofs and drafts stay in page memory.

The [connected billing qualification](student-browser-qualification.md#pending-billing-invoice-increments-and-recovery-bundle) covers discounted/excluded charges, genuine later registrations, a separate received payment, actual discounted early-drop reversals, explicit unissued repricing, zero invoices without an account and later positive issue. Original receipts preserve the later academic/financial facts and exact issued invoice bytes. This evidence leaves retrospective assessments, institutional pricing policies, bulk issue and independent release acceptance open.

## Recover an owner bill or invoice read

When returning from **Payment plan** or **Withdrawal credits**, **Back to term
bill** loads the same bill and invoice page. Once the read succeeds, keyboard
focus returns to the action that opened the previous view, including after
a retry.

**Retry billing read** repeats the exact term-bill directory page, invoice list page or selected invoice. Temporary errors keep the last accepted page visible but pause its actions. Retry the requested page or choose **Keep the last loaded billing view** to return to the accepted page. **Previous page**, **Next page** and **Refresh this billing view** use the same scoped, bounded reads. Going back from an invoice rereads its originating bill page and focuses the original invoice if it is still listed. Going back from the bill similarly returns to the selected term bill. These reads never issue an invoice or act on a payment plan.

Opening an invoice verifies its bill, currency and original line total before showing a print link. On a denied or mismatched response, private billing content is cleared, while unrelated account services remain separate. Closing or replacing the billing task retires pending responses.

An invoice page can continue only from an issued invoice on the selected bill. The bill and schedule worklists verify the next record before offering another page. A changed invoice route or inconsistent retained bill stops the read.

## Registration changes and refunds

An early drop removes that registration from pending tuition/fees. If its course-linked section or per-credit fee was already invoiced, the existing exact reversal returns the actual issued amount, including a reviewed discount. It retains the original price basis and income counterpart. A section replacement reviews the pending replacement and makes the actual early-drop/account effects explicit.

Term tuition is one aggregate term charge. It is not apportioned into invented per-course charges. If invoiced term tuition exceeds the new estimate after a drop, the bill displays an adjustment warning for finance. Check pending and approved policy credits before recording another manual adjustment against the original charge. The [assigned invoice refund policy](tuition-refund-policies.md) can create a separately reviewed pending credit; no cash refund is inferred. A manual adjustment also does not reset the invoice's retained pricing baseline or silently create replacement charges.

Later withdrawals retain their accepted registration pricing. Existing course-linked [withdrawal credit schedules](withdrawal-credit-schedules.md) continue to apply within their documented scope. [Tuition-specific schedule defaults, account overrides and pending credit review](tuition-refund-policies.md) are now available. [Payment plans](payment-plans.md) have their own reviewed arrangement workflow. Automatic cash refunds, bulk invoice issuance and provider settlement are outside this invoice-review workflow.

## Permissions, privacy and storage

Staff reads require both `sis:finance:read` and `sis:student:read`. Invoice review/issue additionally requires `sis:finance:post`. Publishing schedules, assigning them and repricing additionally require `sis:finance:ledger`. These duties are rechecked at confirmation and accepted retries; the feature does not grant roles automatically. Setup target lookups also respect their existing directory permissions.

Portal invoice reads always verify the actual person/account owner, including when the reader also has a staff role. Student responses omit private staff reasons, source publications, account assignments and profile-history references. Browser mutations retain framework CSRF; responses and printable invoices are private/no-store with debug collectors suppressed. Private bills, review tokens and invoices are not stored in browser storage.

Schedule publications, assignments, pending-registration changes and invoices use the existing protected event table. Four support tables provide verified current headers and invoice routing. They do not form a second authoritative event store. Per-term replay is bounded to 500 decisions, fifty retained courses, one hundred pending lines and a two-MiB retained state. Directory pages contain twenty records with a shared replay budget. These are interactive safeguards; larger historical conversion and bulk/background invoice runs require their own workflow.

## Payment plans

[Payment plans and student requests](payment-plans.md) now connect issued invoice charges to reviewed installment arrangements. Schedule defaults supply a starting template; staff accepts account arrangements and owner requests. Original invoices remain unchanged, and later invoices require deliberate plan recalculation.

## Recover an invoice or repricing decision

Save the **Billing decision reference** displayed during review. After an interrupted confirmation, choose **Check saved billing decision**. After closing the drawer, open the same term bill and use **Find billing decision receipt**. A lookup reads the recorded decision without issuing another invoice or repricing the bill. If no receipt can be confirmed, check the reference and current bill before taking further action.

An invoice receipt opens the original invoice. A repricing receipt identifies the original schedule publication even after invoicing. Only the original staff member with current student read, finance read and posting access can retrieve a receipt. Repricing also requires ledger authority.
