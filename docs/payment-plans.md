# Payment plans and installments

Payment plans arrange when an institution expects payment of existing invoice charges. Open **Student accounts → Tuition and invoices**. **Payment plan templates** holds reusable arrangements; **Payment plan requests** is the staff review queue. Open a term bill and choose **Payment plan** to arrange or review that account's installments.

Students cannot enroll themselves. They can request an arrangement, view staff's decision and accepted installments, and pay through the existing student account payment workflow. Institutions may also arrange a plan directly without a student request.

## Publish a reusable template

1. Open **Payment plan templates → Create payment plan template**. Enter a name and currency, and select eligible invoiced term tuition, term fees, section fees and/or per-credit fees. Unissued estimates, independent manual charges and application/transcript service fees are outside these plans.
2. Add one to twelve installments. **Due day from term start** is a calendar-day offset: day 0 is the term start and negative days precede it. Due days must increase. Positive percentages, with up to two decimal places, must total exactly 100 percent.
3. Give a reason, review the definition and confirm. Editing the draft requires another review. Later publications retain earlier template definitions and do not alter accepted account arrangements.
4. To suggest this template for a tuition schedule, open **Tuition schedules → Set schedule payment plan default**, choose the template, give a reason, review and confirm. Its currency must match the schedule. **No default payment plan** clears the suggestion.

A schedule default supplies the starting template for staff review. It does not automatically enroll students or change invoices. An individually accepted account arrangement takes precedence for that account until staff explicitly adjusts or cancels it. Changing a schedule default does not replace those arrangements.

Template percentages operate on integer minor currency units. Each installment except the last is rounded down; the last receives the exact remaining amount. Zero amounts are omitted for very small balances. No money is lost to rounding. For example, 100.01 split as 33.33%, 33.33% and 33.34% yields 33.33, 33.33 and 33.35.

### Find a saved template or schedule default

Keep the publication reference shown at review. After a lost reply, choose **Check saved payment plan receipt**. To check later, open **Find a payment plan publication** from the template list or the same schedule’s default editor. The lookup verifies the original publisher, current setup authority and the protected operation. It shows the approved definition next to the current settings, including a cleared schedule default or a later replacement. It saves no new publication or account arrangement.

Template and pending-request pages recheck their selected position after audit, including the record that determines whether another page exists. The template picker refuses a reply for a different position even when it contains no rows.

## Student request

In **My campus → Student accounts**, open **Review term bill → Payment plan → Request a payment plan**. Enter a preferred installment count, preferred first payment date and an optional note for finance. The account needs an issued invoice and a positive balance. A student can have one pending request per account; after a decision they may submit another request, including a request to revise an active arrangement.

Sending a request creates no payment plan, charge, account credit or automatic payment. Its status is **Awaiting staff review**. The student can return to this screen to see acceptance or decline. A decline includes the explanation staff deliberately shared with the student. Requests and notes remain private to the actual account owner and authorized finance staff. Staff roles do not bypass ownership on a portal route.

There is no student self-enrollment or student confirmation endpoint for activating a plan.

## Staff acceptance or decline

1. Open **Payment plan requests → View payment plan**. Review the student's preferred dates, installment count, note and current account context.
2. Choose **Review an arrangement for this request**. Select the retained account template, the schedule default or another explicit template, then choose **Load current eligible charges**. A student's preferences are requests; staff determines the arrangement to approve.
3. Inspect the current eligible outstanding amount. Adjust individual dates and amounts, add or remove installments as needed, and give a reason. One to twelve positive installments must total that exact amount and have ascending current/future dates within ten years. Template dates that are already past must be adjusted deliberately.
4. Review the complete arrangement and confirm. Plan acceptance and acceptance of the pending request commit together. If a request is pending, it must be included in this review; staff cannot silently leave it pending while activating another arrangement.

If the pending requests page fails, **Retry payment plan details** reloads the same page. **Previous page** returns to the preceding page. Coming back from a request rereads that page and focuses the same request if it is still pending. The selected account and request reference are both verified before the arrangement opens.

To decline instead, choose **Decline payment plan request**. Enter **Explanation for the student**, review and confirm. This explanation is shared with the student. Decline preserves the request and changes neither an existing plan nor the account balance.

Without a pending request, staff can use **Arrange installments** directly on the term bill's payment-plan screen. No institution policy or plan is enabled by the migration.

## Balances, coverage and payments

Eligible amounts come from genuine issued invoice charges, including actual invoice discounts. Accepted source-linked credits reduce those charges; pending refund proposals have no balance effect. Reviewed charge corrections follow their actual recorded correction chain without replacing the original invoice. Reversed charges no longer contribute to the eligible balance.

Payments are recorded on the student account. The plan does not claim that a receipt paid a particular invoice or installment. Its conservative coverage calculation lets other account charges take precedence, then estimates the remaining plan amount as the lesser of its eligible source charges and the positive account balance. Coverage reduces the earliest installments first. It includes payments and charge reductions, so **Covered by account activity** is distinct from an individual payment receipt.

Students return to **Student accounts → Pay bill** and enter the desired outstanding installment amount. Existing checkout authorization, currency checks, account-balance limits, protected reservations and provider qualification continue to apply. A plan does not initiate automatic collection, store payment credentials, add finance charges or waive overdue balances. Existing invoices retain their original issued due dates; accepted installment dates are a separate arrangement.

Subsequent payment reversals or additional account activity can reopen estimated installment coverage. A zero remaining amount displays **Covered in full** without manufacturing another financial decision. This is current account information, not a historical cash-allocation reconstruction or an external settlement statement.

## Recover an interrupted request or decision

Sending a student request captures its original operation, request version, installment preferences and exact note. The fields stay locked while sending. If the reply is lost or unreadable, or the required current-plan read fails after acceptance, **Retry original request** sends that same instruction and verifies current information. An unavailable current read cannot be treated as a refused write. An accepted original retry preserves a later staff decision or newer student request.

Staff confirmation similarly locks the reviewed fields and pauses new reviews. An uncertain result keeps the original proof and offers **Retry original request** until both the original outcome and required current source are verified. This covers template/default publications, arrangements, cancellations and declines. Recovery cannot issue a second arrangement or replace a later cancellation. Back, source refresh, native close, Escape and ordinary navigation remain paused during confirmation uncertainty.

A definite refusal disables the obsolete confirmation. **Refresh payment plan details** obtains current authorized context before another review, retaining exact reasons, template selection, installment dates/amounts and student preferences. A failed refresh leaves the draft available. Refreshing an arrangement also rereads its eligible charges without replacing custom installments; staff must deliberately adjust them to any changed balance. A changed pending-request identity requires returning to current information rather than approving a different request with an earlier draft. An unavailable explicit charge load retains existing custom rows; a successful explicit load deliberately replaces them with the selected template's current suggestions.

An unavailable initial account-plan read offers **Retry payment plan details** locally. Bound bill, currency, schedule/template and receipt data refuse mismatched private output. Lost access clears private fields and focuses the denied status. Read-only tasks and unconfirmed reviews can close; their late responses and earlier controls cannot restore the task. Proofs and drafts remain in memory, with no browser storage or new financial history format.

The [confirmation/current-read qualification](student-browser-qualification.md#payment-plan-confirmation-and-current-read-recovery) adds two actual-provider continuations. An accepted owner request recovers after a genuine later decline and a newer request; an accepted arrangement recovers after a separate cancellation. Exact original retries retain those newer outcomes, original invoice bytes, canonical academic identities and account facts. Ordinary subsequent cash-payment coverage remains available. Native-close protection, raw-draft recovery, independent ownership/duties, keyboard access and narrow/enlarged-text presentation are verified separately from institution-led provider/settlement acceptance.

The [connected payment-plan journeys](student-browser-qualification.md#payment-plan-requests-decisions-and-account-coverage) exercise actual registration, reviewed invoice issuance, owner requests, SQL-authorized staff acceptance/decline and deliberately lost successful replies. A separately reviewed fictional cash payment verifies conservative coverage: a 400.00 account contains 300.00 of plan tuition and 100.00 outside the plan; recording 150.00 leaves 250.00 of plan balance, covering only 50.00 of its first installment. The original invoice remains unchanged. Later cancellation preserves the payment and accepted original retries cannot reactivate the plan. These are isolated application checks; they do not qualify a live provider, external cash evidence, settlement or institution-selected policy.

## Adjust, recalculate or cancel

Choose **Adjust or recalculate installments** on the account's payment-plan screen. **Use the retained plan template** preserves the original template publication. **Use schedule default** or **Choose another template** deliberately selects the current published alternative. Load current eligible charges, review the new dates/amounts and confirm with a reason.

Recalculation schedules the currently outstanding eligible amount as a new arrangement. Prior schedules remain protected historical facts. New invoices are not silently added to an existing arrangement; **Additional eligible charges need a reviewed recalculation** identifies that boundary. If account activity increases the covered source balance beyond the accepted schedule, the screen requests recalculation for that excess as well. Original accepted retries cannot replace a newer arrangement.

**Cancel payment plan** records a reviewed, reasoned cancellation. It leaves the original invoice, charges, payments and account balance unchanged. Staff can later review a new arrangement. Cancellation does not resolve a separate pending student request; staff must accept or decline that request explicitly.

Students opening a cancelled plan see the amount scheduled before cancellation
and the current outstanding eligible balance. **Back to term bill** reopens
the bill that used the plan. Use **Pay bill** in Student accounts for any
outstanding balance.

Use **Open original invoice** to inspect the issued document behind one or more plan charges. The student view groups charges from the same invoice. It shows the amounts included in the plan separately from the amounts and due date on the original invoice.

**Back to payment plan** reloads the arrangement and restores keyboard focus to the invoice button you used. If the read is temporarily unavailable, retry it from the plan screen. If the invoice is no longer a plan source, the current plan explains that change without showing an obsolete link. Normal **Back** navigation returns to the term bill or request queue.

## Authorization and historical protection

Staff reads require `sis:finance:read` and `sis:student:read`. Plan acceptance, adjustments, cancellation and request decisions additionally require `sis:finance:post`. Publishing templates and schedule defaults also requires `sis:finance:ledger`. Current duties apply at confirmation and original accepted retries. No roles are granted automatically.

New reviews are actor-bound, encrypted and expire after twenty minutes. Changed account/bill positions, template/default publications, plan versions, request decisions or lost duties require another review. Confirmation uses person/student/finance locks, expected versions, original operation receipts and mandatory audit. Failed or stale acceptance rolls back both the arrangement and request decision. An accepted original request or confirmation remains safely retryable after later decisions or expiry, with current ownership/authority checks.

Template/default publications, account arrangements and request decisions use the existing protected event journal. Four ULID header/index tables contain verified routing, status, version and source hashes; request notes and arrangement details are protected journal payloads. No separate authoritative event store or historical opening data is created. Reads do not write financial facts. Lists use twenty-record keyset pages; the request queue shares a bounded replay allowance. Customer routes are private/no-store, suppress debug collectors and retain framework CSRF on browser mutations. Drafts and review proofs stay out of browser storage.

[Shared term-account payer links and email receipts](third-party-payments.md) now let students authorize a payer for one selected term, including after term end. Pay bill and payer checkout support partial amounts and optional receipt emails. A payment plan does not authorize automatic debit, add late fees, settle external provider funds or perform financial-aid/ISIR processing. Those decisions and workflows remain separate. No notification or report is added by payment plans.

## Restore a published payment plan template or schedule assignment

Inspect one original payment plan template ULID or one original tuition schedule ULID. Use the schedule ULID for both a recorded default and a recorded removal of that default.

~~~sh
php codex sis:projections:payment-plan --template=TEMPLATE_ULID --json
php codex sis:projections:payment-plan --schedule=SCHEDULE_ULID --json
~~~

For each `needs_reconciliation` result, preserve a matched backup, drain writers and repeat the same command with `--apply` during maintenance. Reinspect for `ready` and check the recovered template and default in the authorized staff screens. If both views need repairs, complete both before reopening. `unrecorded` means no publication or view was found for the selected scope. For `not_verified`, follow the [emergency recovery runbook](emergency-history-recovery.md).

Template recovery verifies the publication history and original operation receipts before restoring the latest accepted view. Assignment recovery verifies the assignment history and receipts, the tuition schedule, and the protected publication history and receipts of the currently selected template. A recorded assignment selects a template identity, so new quotes use that template's latest accepted publication. A recorded removal leaves the default empty. Existing account arrangements retain their recorded installments, and repair leaves the protected journal and receipts intact.

Isolated PostgreSQL passed both payment plan recovery cases with 36 assertions. The cases cover read-only inspection, refusal when an original receipt is missing, later template publications, and a recorded removal of a default.

## Restore a student payment plan and request view

Use the original internal student account ULID to inspect a missing or damaged payment plan or request view.

```sh
php codex sis:projections:payment-plan --account=ACCOUNT_ULID --json
```

For `needs_reconciliation`, preserve a matched backup, drain writers and repeat with `--apply` during maintenance. Reinspect for `ready` and verify both statuses through the authorized payment-plan view.

Recovery verifies the account and tuition bill, both recorded histories, and the original operation receipts. An accepted request must link to its recorded plan activation. Both views are restored in one transaction. If the plan was later cancelled, the plan remains cancelled and the accepted request retains its own outcome. The account balance and existing installments retain their recorded values. If the protected evidence fails verification, follow the [emergency recovery runbook](emergency-history-recovery.md).

Isolated PostgreSQL passed **3 tests with 54 assertions** across payment plan and companion student aid recovery. The payment plan case verified read-only inspection, earlier receipt refusal, rollback of both views when maintenance ended, and exact acceptance and cancellation retries. The focused local suite passed **15 tests with 173 assertions**.

## Find an original payment plan receipt

Keep the **Payment plan reference** shown before you submit a request or confirm a decision. Choose **Check saved payment plan receipt** after a lost reply. If you have already left the page, open the same term bill, choose **Payment plan**, and use **Find payment plan receipt**. Nothing is sent to Finance or posted to the account by a lookup.

Students can verify their own original submission, preferred installment count and first date even after a new request. Submission alone does not activate an arrangement. Finance staff with current student read, finance read and posting permissions can recover their own decline, recorded schedule or cancellation. A schedule receipt shows the installments at the time of that decision. Choose **Check current payment plan** to compare the original action with the latest request and arrangement status on the same term bill. A different request is identified as a separate submission. If the read fails, retry without leaving the receipt. **Back to payment plan** opens the full current view. Private notes and reasons stay out of receipts.
