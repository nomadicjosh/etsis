# Application and official transcript fees

Institutions can require an application fee or an official transcript request fee. Both are optional and start at zero. Unofficial academic and continuing-education records remain free. A prospect can pay an application fee using their person/sign-in account before they have a student record or student account.

## Configure fees

In **Admissions**, **Students** or **Transcript requests**, open **Service fee policies**. The `sis:fees:configure` permission controls these settings.

For each service, choose the amount, currency and whether staff may grant an individual waiver with a recorded reason. Enter amounts in the displayed currency’s ordinary units: `25.00 USD`, `2500 JPY`, or `2.500 KWD`. Zero disables the fee for new assessments. Save each service’s policy separately. A concurrent policy change requires reloading instead of overwriting it.

The policy applies institution-wide. An assessment retains its quoted amount, currency and waiver policy. A later policy change applies to new assessments; it does not rewrite existing quotes, receipts, waivers or accepted requests. An outstanding existing quote remains payable under its retained terms even if new fees are subsequently disabled. When a later policy revision exists, the student and staff fee summaries explain that the outstanding assessment keeps its original amount and currency.

If a policy save is interrupted or refused because the revision changed, choose **Refresh current fee policy**. The workbench keeps the draft and reads the current amount, currency and waiver setting before allowing another save. It reports whether the current settings match the draft without claiming who recorded them. The application and transcript policies are checked independently.

Finance can separately enable [service-fee accounting](service-fee-accounting.md) through **Accounting controls**. New quotes retain the reviewed income/liability/asset assignments and recognition policy; earlier unmapped quotes stay unchanged. Receipts, completed refunds and recognition then post source-linked journals atomically. Actual processor costs use a separate reviewed expense journal and never reduce the person’s payment.

## Reassess an unapplied fee

When the policy changes, the staff fee detail shows the currently published amount, currency and waiver setting alongside the recorded quote. Staff can compare them even when existing activity prevents reassessment.

Open the person's fee and choose **Review fee reassessment** when a newer policy is available. Enter a reason and compare the previous and new amounts, currencies and waiver settings before confirming. The new terms come from the published policy. The same assessment reference remains available and fee history retains both quotes.

Reassessment requires a linked payer, a newer published policy and a fee that has not been applied to an accepted service. Staff can reassess a fee with manual receipts and their recorded refunds if the new policy uses the same currency. A checkout attempt, provider payment or active waiver excludes the fee from this workflow. New activity, a changed policy or lost authority prevents confirmation under an old review. A student who already reviewed the old quote must refresh before starting checkout under the new terms. A zero-fee reassessment keeps its clearance reference when the service is accepted.

When a new policy uses a different currency, staff can review the currency change on an unused
quote. Both amounts and currencies stay in its history. Once a payment is recorded, the fee
drawer explains when its original currency prevents reassessment. It also explains when the
fee was already applied, the payer account changed, or payment or waiver activity prevents
the change.

A reassessment moves no money. Review shows the balance due or the excess remaining on the fee. Under receipt-based accounting, a changed recognized amount may move value between fee income and the retained liability account without touching cash. The fee summary shows the amount as **Excess payment on this fee** until it is resolved.
A separate completed refund records any money actually returned. The reason and quote comparison are recorded in the existing protected fee stream. Staff can retry an uncertain result with the original proof or find the original decision by reference, including after a later reassessment or service acceptance. The owner's fee history shows the previous and new terms without the staff reason or accounting configuration.

### Reopen an earlier fee draft

When staff edit or review a draft after the assessed quote changes, the drawer shows both quotes and the earlier entries for reference. The amount keeps its original currency. Return to the fee to start a fresh decision against the new quote.

## Applicant workflow

1. Sign in, select the academic program and entry term, and continue to the application. Complete any required email verification first.
2. If a fee applies, read the quote, choose an offered payment method, and choose **Review payment**. Check its amount and timing, then choose **Pay securely**. The institution’s configured hosted Stripe checkout collects payment details.
3. Return to Applications and select **Resume application**, or choose the same program and term again. The quote and payment status come from the server. Use **Refresh payment status** if confirmation is still pending.
4. Once payment or an authorized waiver clears the fee, complete and review the application answers, then submit.

**Resume application** checks the selected fee by reference. If another tab already submitted the application with that fee, refresh your application status. Resuming an older quote cannot create a replacement assessment.

The applicant fee preparation request includes the person reference from the open application page. The server compares it with the current signed-in account before assessment. If the account changed, reopen Applications under the intended account. A rejected request creates no fee.

Payment precedes the application questions so leaving for checkout does not discard a long application draft. Neither answers nor checkout credentials are saved in browser storage or continuation URLs. Returning from checkout does not establish payment: the server requires a provider-authenticated confirmation matching the original payment, session, amount and currency.

The fee covers one accepted application for the selected program and entry term. An unsubmitted assessment is reused across tabs/reloads for the same person, linked payer and target. An accepted submission retains its original retry identity. A second, distinct application requires its own clearance when a fee applies. Staff-assisted form submissions and direct staff application creation use the same server gate.

### Resume after a fee changes during submission

If a payment is refunded while you review your answers, the balance may reopen. The application remains unsubmitted. Keep the original page open. Your answers stay in memory while the page checks the fee for that program and entry term. Choose **Recheck application fee** if the read fails.

After the institution records the remaining payment or approves a waiver, choose **Refresh payment status**. Check your answers again, then submit. The application uses the same assessment. Returning through a new tab, leaving for hosted checkout or changing the program or term can discard the in-memory answers. An inaccessible fee, an already used assessment or a different reference cannot reopen the draft. A refund after successful submission preserves the accepted application.

### Staff-assisted intake after a fee changes

If a previously cleared fee reopens during submission, keep the intake drawer open. Staff with admissions, person and fee management access can use **Recheck application fee**. Resolve the original fee in another tab or have the responsible office handle it. Checking clearance reads the same applicant, linked payer, program, term and fee. It never creates an assessment, records a payment or submits answers.

An interrupted check leaves the answers off screen and available in this drawer. Once the fee clears, review the answers again and submit. A different or already applied fee, a changed applicant or lost authority clears the drawer. Closing the drawer discards unfinished answers.

## Official transcript workflow

Select the student record, delivery method and recipient when needed, then choose **Request official transcript**. A required fee appears before the request is accepted. After checkout, return to Transcripts, select the same student record and request the transcript again. The server reuses the pending assessment; it does not require another payment for that quote. Refreshing confirmed payment in the still-open request form resumes that request.

A cleared fee is consumed by one official request. The registrar still reviews the request, prepares a protected document, and records delivery through the existing [transcript workflow](transcript-worklists.md). Payment does not automatically send a transcript or override release policy. Canceling a request does not automatically refund money. Previously accepted requests are not charged retrospectively.

Unofficial record controls remain available while an official-request fee is outstanding. Academic and CEU transcript purposes remain separate. [Institutional transcript layouts](transcript-layouts.md) have their own reviewed design and publication workflow; fee clearance neither publishes a layout nor prepares a document. External signatures and automatic delivery integrations remain separate work.

### Recover an owner request or cancellation

An open official request held by an [institution's transcript hold rule](workflow-review.md#official-transcript-holds) is still accepted. Its status page and the request list show **On hold** with what to do: contact the hold's owning office, or pay the balance due. Hold codes, notes and amounts are not shown. Resolving the hold does not send the transcript automatically; the registrar continues the request.

Transcript notices check the request time, delivery choice and notice time against the selected update before marking it read. Refreshing the exact request or recovering a cancellation checks the original request time and delivery choice again. An impossible calendar date, an older revision or a status change at the same revision clears the result. A newer revision must be reviewed before a new cancellation.

When a fee is due, each payment refresh checks the original transcript fee, student and current use before submitting any delivery details. If the fee has already been used or no longer matches, reopen Transcripts and check the existing request first.

If a request moves beyond the 50 most recent entries while you submit or cancel, the page checks the exact submission receipt or cancellation status and opens the individual status page. A still-pending request needs a fresh cancellation decision there.

The request status page shows next steps for a pending, prepared, delivered or cancelled request. For a prepared pickup, contact the registrar for instructions. A prepared mail request says the registrar will seal it and mail it to the address you entered. An earlier electronic request asks you to check the page for a delivery update. After cancellation, use **Open transcript requests** to start a new request if needed.

For a prepared request, the status page displays the preparation time in the browser's local time zone when it agrees with the retained document for that request revision. If the time cannot be verified, the page still shows the current status and next steps. A response containing an invalid calendar timestamp is refused, so the browser never displays a different date after normalizing the value.

After delivery, the page checks preparation against the exact document revision immediately preceding fulfillment. A refresh rejects a delivery that skips the preparation revision, an apparent preparation before the request, or a changed verified delivery time at the same revision. It can show both times. If one record cannot verify its timestamp, the other remains available independently. When the recorded delivery predates preparation, contact the registrar to check the discrepancy. Refreshing cannot reopen a prepared or closed request for cancellation or substitute another previously verified fee.

When the original fulfillment record verifies the delivery time, the status
page displays it in the browser's local timezone. A closed request without a
verified delivery time directs you to the registrar for details. The status
page keeps recipient addresses, staff evidence and transcript contents private.

When a fee was applied to the request, **View fee assessment for this request** opens that exact assessment and its decision history. The link remains available after cancellation or a later refund. If the retained fee relationship cannot be verified, the status page directs the student to the registrar for fee details. Opening the assessment does not prepare another fee.

If you lose the reply to an official transcript request, keep the **Transcript request reference** and choose **Check saved transcript request**. The check compares your original student record, delivery method and recipient privately. It opens the current status without another submission or fee assessment. A paid request uses its cleared assessment reference. If the check cannot verify a request, you can check again or choose **Retry original request** with the same details. The browser keeps this information only in memory.

Submission and cancellation verify the saved request, recipient and linked fee before confirming success. A change during the required audit rolls back the request or cancellation. The read-only submission check verifies a linked fee against its original use.

After closing the tab, return to **Transcripts**. Open a reference in **Your requests** or choose **Find a transcript request**, enter the reference and select **View request status**. If you do not have the reference, choose **Older transcript requests** or **Newer transcript requests** to move through 50 entries at a time. On an earlier page, open a request to check its current status or cancel a pending request. **Retry loading transcript requests** repeats the failed read and keeps your draft. The page requires a signed-in owner and shows the current status without revealing an email address, transcript contents or delivery evidence. A reference alone does not establish acceptance.

A definite refusal requires **Refresh transcript requests** before another submission. Refresh keeps the selected student and delivery draft when that student remains available. Failed refresh leaves the draft visible and submission paused. Editing the student, delivery method or recipient discards an older fee panel, including a late clearance reply after changing a value and changing it back. Choose **Request official transcript** again to obtain the current assessment for those choices. An inner payment review stays in its fee checkout preview without submitting the parent transcript form.

**Cancel request** opens a review for the selected pending request, showing its reference and the effect on its fee. **Keep request** closes the review, and **Confirm cancellation** submits the displayed revision. From the individual status page, the result refreshes after confirmation. If that read fails, **Check transcript request status** only reads. A still-pending request requires a fresh cancellation choice.

From the recent list, if cancellation has an uncertain outcome, use **Check cancellation status**. This reads the actual request first. For example, an already cancelled request needs no further write, while a prepared, delivered or newer pending revision replaces the obsolete cancellation. Only an unchanged pending revision permits retrying the original cancellation. Failed status reads keep recovery locked. This uses the existing expected-version status contract; it does not manufacture an original-result cancellation receipt. Cancelling does not refund the fee or alter academic facts or retained documents.

Opening or refreshing the transcript page uses `GET /portal/api/transcript-context/`. It returns the name and identifier used on the unofficial record, student and program references, the latest request page and a fresh request reference. Recovery sends the original person reference in `X-Profile-Person`. A change of owner clears the form and any open record.

Current reads verify the signed-in person, student and exact request context before replacing the workspace. Denied, missing or mismatched context clears private fields; sign-in expiry follows the normal login flow. Replies received after leaving or replacing the view cannot restore the draft or start another current read. Recipient details, request intent and checkout credentials stay out of browser storage. See the [connected owner request qualification](student-browser-qualification.md#owner-transcript-requests-fee-clearance-and-cancellation-recovery-bundle).

### Official transcript delivery

An official transcript is printed on the institution's official paper. On **Transcripts**, choose how to receive it:

- **Pick up in a sealed envelope from the registrar.** Contact the registrar for pickup instructions once the status page says it is prepared.
- **Mail it to an address.** Enter the recipient's name, the street address, the city or town and the country. The organization or office, a second address line, a state, province or region, and a postal code are optional, because many countries use none of them. Enter the address exactly as it should appear on the envelope.

The mailing address is encrypted with the request and shown only to you and transcript staff. Your status page names the recipient and place, such as the receiving college and its city and country, but never the street lines. Your request list never shows the address. Staff see the whole address when preparing and recording the mailing. They print, seal and mail the transcript, then record the date and time it was mailed, with a mailing reference such as a postage receipt. The status page then shows **Recorded mailing time** in your local time zone, with full time-zone names.

The transcript fee is the same for pickup and mail; there is no separate postage charge. Hold rules, fee clearance and release checks apply to both choices in the same way.

Electronic delivery is not offered. New requests are refused for any choice other than pickup or mail. Requests saved with the earlier electronic choice stay readable, keep their original confirmation and can still be completed by staff. Electronic delivery through services such as Parchment or the National Student Clearinghouse is planned as a separate optional module for institutions that subscribe.

## Staff receipts, waivers and completed refunds

Open the **Person record → More → Application and transcript fees**. Staff need both `sis:fees:manage` and the existing `sis:person:manage` permission. Configuring fees does not grant access to individual financial records, and owning an account does not grant staff authority. No roles receive these new permissions automatically.

The person drawer lists ten assessments at a time. Select **View fee**, or prepare an application/transcript assessment for that person. A transcript assessment must identify that person’s own student record. The staff-assisted application setup can open an outstanding assessment before displaying the questions.

- **Record received payment:** enter money actually received, its method, an optional receipt reference, and a reason. Partial receipts reduce the remaining balance but do not clear it prematurely. References are for receipts; never enter card numbers, bank account details or credentials.
- **Review fee waiver:** where the assessment’s retained policy permits waivers, enter the authorization/reason. A waiver can clear the remaining balance after a partial payment. The original charge and receipts remain recorded.
- **Record completed refund:** select the original receipt, amount, completed refund reference and reason. Complete the actual refund through the institution’s payment process first. This action records that completed refund; it does not call Stripe to send money. Cumulative refunds cannot exceed the original receipt.
- **Move to student account:** select the original receipt, amount and the student’s account for a term, then give a reason. No money is returned to the payer. See [Move paid money to the student account](#move-paid-money-to-the-student-account).

Review the decision and confirm it within twenty minutes. A changed balance or lost staff authority requires fresh review. Returning from review preserves the draft fields. Retrying an already accepted decision returns its original receipt without adding another payment, waiver or refund.

### Correct a mistaken waiver

Open the original application or transcript fee under **Application and transcript fees**. Choose **Correct a mistaken waiver** and compare the original waiver reference, quoted amount, payments and balance after correction. Record the reason, review and confirm. If interrupted, check the recorded decision or look up its reference later on the same fee.

The correction applies only to the selected active waiver on an unused quote with a positive unpaid balance. It is unavailable during a pending payment or return review, for a negative net payment or after submission. A different waiver requires a new review. Once a request has used a waiver, its recorded clearance remains intact.

The original waiver and all payments remain in history. Correcting a waiver reopens the unpaid amount at the original price. It records no new payment, refund, charge or revenue journal entry. With a $25 quote and $5 paid, the balance reopens at $20. The applicant can clear the balance and return to the answers still held in the open tab.

### Reassess after a waiver correction

After a verified correction, staff may separately review a newer policy for an unapplied fee in the original currency. A replacement waiver invalidates the review. Existing checkout, payment-provider and payer restrictions still apply.

For example, correcting a mistaken $20 waiver on a $25 quote with $5 paid first restores a $20 balance. A separate reassessment to $15 leaves $10 due. Fee history keeps the $25 quote, the waiver, its correction, both payments when received and the reassessment. Any excess belongs to the fee until staff separately record a completed refund or [move it to the student account](#move-paid-money-to-the-student-account). Neither decision moves cash or creates a student account credit.

### Split a completed refund across decisions

Choose **Record completed refund** and select the receipt that funded the refund. Only receipts with money remaining are available. A bank return removes that receipt from the choices. **Available to refund** subtracts all earlier refunds on that receipt. For a $25 receipt with a $10 completed refund, the next refund can be at most $15. The review shows the receipt reference, identifier and remaining amount after the proposed entry, using the balance verified at review time.

Record only money already returned through the institution’s payment process. If another decision exhausts the receipt while the review is open, **Back to fee** explains why the draft cannot continue. Return to the current fee and verify the evidence before starting any new entry. The system never transfers a draft to another payment.

Use a distinct completed refund reference for each separate refund against the same receipt. The refund form and the review endpoint refuse a reference already recorded against that payment, even when there is money left to refund. Retry an interrupted confirmation with its original proof to recover the same decision. Earlier recorded decisions remain in history.

### Move paid money to the student account

Staff can move money already paid on a fee to the student’s account as a credit instead of returning it. The staff member needs the fee permissions above, plus `sis:finance:post` and permission to read the student. Choose **Move to student account**, select the receipt, amount and student account for a term, then give a reason. Review it, then confirm.

- **Distinct from a refund.** No money leaves the institution. The fee lists the move under **Moved to the student account**, with its own total, separate from **Completed refunds**. The student account shows a payment entry labelled **Moved from an application or transcript fee**.
- **Shared limit.** Refunds and moves draw on the same receipt. For a $30 receipt with a $10 completed refund, at most $20 can move. A bank return removes the receipt from both choices.
- **Who can receive it.** Only a person with a student record can receive account credit, and only in a student account in the fee’s currency. An applicant with no student record can receive only a completed refund. The fee explains why the choice is unavailable.
- **Accounting.** The fee must have an accounting assignment when its currency has an active ledger. The fee itself posts no journal. The student account posts one journal, described in [service-fee accounting](service-fee-accounting.md#move-money-to-the-student-account).
- **The request stays.** Before acceptance, the move reopens any unpaid amount, as a refund would. After an application or official transcript request used the fee, the move keeps that request and reduces income recognized from the fee.
- **Afterward.** The account cannot reverse or correct the moved entry. It becomes ordinary account credit that pays charges or can be refunded from the account under the usual rules. Only [correcting the credit on its fee](#correct-an-entry-recorded-in-error) reverses it.

The applicant or student sees the amount and date in fee history, without the staff reason or account identifier. Expected versions, idempotent confirmation and **Check recorded fee decision** recovery work as for other staff decisions. A retry returns the original decision without posting another account entry.

### Correct an entry recorded in error

When staff recorded a payment, completed refund or account credit by mistake, correct it on the fee rather than recording an opposite entry. **Entries recorded in error** lists what can be corrected now, with each entry's amount and reference. Choose **Correct payment**, **Correct refund** or **Correct account credit**, give a reason, review it, then confirm.

- **The original stays.** The entry remains in fee history and in the original decision lookup. The fee lists it under **Corrected as recorded in error**, and it no longer counts toward net payments. History shows the correction as its own dated decision with the reviewer's reason, linked to the original payment.
- **Staff entries only.** Only payments staff recorded by hand can be corrected. Checkout payments and bank returns go through [payment reconciliation](processor-reconciliation.md). A refund or credit on a receipt with a bank return cannot be corrected here.
- **Order.** Correct any refund or account credit taken from a payment before the payment itself. A corrected payment cannot be refunded or moved afterward.
- **What each correction does.**
  - A corrected **payment** removes that receipt from net payments. Before acceptance, the fee can become payable again. After an application or official transcript request used the fee, the request stays, as it would after a refund.
  - A corrected **refund** restores the receipt's refundable amount and net payments.
  - A corrected **account credit** returns the amount to the fee and reverses the matching credit on the student account in the same transaction. If that credit had already paid charges or been refunded from the account, the account shows the amount as due again, as an aid return would. Staff need `sis:finance:post` and permission to read the student, as for the move itself.
- **No money moves.** A correction records that the entry was made in error. Complete any actual return of money through the institution's payment process first.
- **Final.** A correction cannot itself be corrected. If a correction was wrong, record a new payment, refund or credit with its own reason.
- **Accounting.** A separate journal reverses the original entry's effect; the original journal is never edited. See [service-fee accounting](service-fee-accounting.md#correct-an-entry-recorded-in-error). Corrections post in the current open period.

The applicant or student sees the corrected entry's kind and amount, and the correction in fee history, without the staff reason, receipt reference or account identifier. Expected versions, idempotent confirmation and **Check recorded fee decision** recovery work as for other staff decisions. A retry returns the original decision without posting another journal or account entry.

### Resolve an excess payment

When net payments exceed the quoted fee, the fee shows **Resolve the excess payment** with the exact excess. **Record a completed refund of the excess** and **Move the excess to the student account** open the form prefilled with exactly the excess and the first receipt that can cover it. If no single receipt covers the whole excess, the form uses the receipt with the most money left, up to what it holds, and the box says so; resolve the rest from another receipt afterward. Staff still review and confirm each decision. The excess remains on the fee until one is recorded.

### A cancelled request or withdrawn application

When the official transcript request a fee paid for is cancelled, or the application is withdrawn, the staff fee view says so. Nothing is refunded automatically. Whether to refund is the institution’s decision. Where it applies, record a completed refund or move the money to the student account. The notice appears only to staff.

### Recover an interrupted staff decision

If the reply to a payment, waiver, waiver correction or completed refund is lost, choose **Check recorded fee decision**. This private read checks the original reviewer, fee, operation, reviewed details and reason. Both person and service-fee permissions must still be active. It does not record a payment, waive a balance, issue a refund or post a journal. A missing or mismatched result leaves the comparison locked. Check again or choose **Retry original request** to submit the same proof.

Once the decision is verified, a failed refresh offers **Reload current fee**. It requests only the latest assessment. A stale response cannot replace the accepted decision. Editing and navigation stay paused until the assessment loads. The proof remains in this open task only.

A definite refusal disables the obsolete confirmation. Choose **Back to fee** to refresh the current assessment and revise the retained amount, method, receipt selection, reference and reason before requesting a fresh review. If that refresh fails, the comparison and draft remain available. Losing current fee or person authority clears private details and controls. Late replies after leaving or replacing the task cannot reopen it or restore private values.

See the [connected transcript-fee qualification](student-browser-qualification.md#transcript-fee-receipts-waivers-and-completed-refunds-bundle) for partial payments, refunds before and after acceptance, independent staff duties and original transcript artifacts.

A refund before submission can make an unwaived fee payable again. A refund after acceptance preserves the accepted application/request and its original fee clearance; it does not unsubmit the application, cancel the request, alter academic records or rewrite an issued transcript. Hosted card authorizations capture only the remaining fee balance. If staff already waived or applied the fee before reservation, the server cancels the authorization instead. Once capture is reserved, conflicting staff payments or waivers wait for verification. Earlier actual receipts remain recorded; unexpected external-provider captures retain their received-money evidence for institutional reconciliation.

### Check earlier fee decisions

From the person record, open **Application and transcript fees** and choose **View fee**. Staff can read up to 20 decisions at a time, including recorded reasons. Choose **Earlier decisions** for older entries. Each staff history read is audited. If a list, fee or history page fails to load, **Retry fee read** repeats only that read. A failed continuation keeps the visible entries. The drawer clears private information and return controls if access changes or a reply identifies the wrong person, fee or page.

Owners receive their own assessments, payment/refund amounts and curated status/history; private staff reasons, receipt references and provider session identifiers are withheld. Relinking a person’s sign-in account does not expose the earlier payer’s assessments to the new account.

In the portal, **Fee decision history** opens the selected assessment's dated record. A temporary failure can be retried without restarting the application or transcript request. The last loaded page stays visible if a continuation fails, and **Back to fee list** rereads the same page and restores focus to the selected fee when it is still there. Mismatched or denied reads clear the private fee view. Browsing the list or timeline does not verify payments, change clearance or resubmit an accepted request.

The fee list verifies the assessment used as the page boundary and the first assessment beyond the page. An unverifiable assessment keeps the page from offering a continuation.

### Find an assessed fee after closing the tab

Keep the **Fee assessment reference** shown with the quote. This identifies one fee. A staff decision, a check or a payment provider receipt has its own reference.

In the portal, open **Apply** for application fees or **Transcripts** for official transcript fees. Enter the assessment reference and choose **Find fee by reference**. The list includes up to ten fees for that service at a time. Lookup also reaches older assessments. A fee from the other service gives the same result as an unknown reference. Open **Fee decision history** to trace a payment or a correction. **Back to fee list** returns to the selected assessment. **Return to the previous fee page** reopens the original list page.

### Open the record that used a fee

On **Apply**, choose **View the application for this fee**. The portal reads the current status of
the specific application linked to the payment or waiver, even after a subsequent refund. Choose
**Return to latest applications** to restore the list. This option also appears if another tab used
a fee while you were resuming that application. The check leaves your fee and draft unchanged.

From the application's **Next steps**, choose **View application fee assessment in a new tab**.
The portal verifies the fee against the original submission and opens that assessment even after
a later refund. An unfinished application stays in the original tab.

On **Transcripts**, choose **View transcript request status in a new tab**. The new tab checks
your access to the saved request and shows its current status without the recipient address.
Close it to return to the assessment or an unfinished transcript request in the original tab.

### Staff fee lookup

Staff can open **Application and transcript fees** on the person record and use **Find fee by reference** across both services. Choose **View fee** to check the decision history or verify a decision receipt. **Back to fees** from the search result opens the current list again. An unsuccessful search does not prepare a replacement assessment.

The private portal POST to `/portal/api/service-fees/page/` requires `person_id` and `purpose` (`application` or `transcript`). The server checks the signed-in person and original payer. The staff page takes the person from the authorized record path. Both accept either an older-page boundary (`after`) or an exact assessment reference (`fee_id`). Neither is needed on the first page.

### Find a recorded fee decision after closing the tab

At review, keep the **Fee decision reference** with the protected case record. This reference identifies one proposed payment, waiver, waiver correction or completed refund. The confirmation creates the receipt. The reference alone grants no access.

Open **Application and transcript fees** on the person record. Enter the **Fee decision reference** and choose **Find recorded fee decision**. You can do this without the assessment number. Choose **Open original fee assessment** on the receipt to check the current fee. If you already selected **View fee**, the same search checks only that assessment.

The lookup verifies the protected operation and its fee history. The original staff member must retain both person and fee permissions. After the required audit, the lookup verifies the fee’s person and operation receipt again. The receipt shows the recorded amount and net payments immediately after the decision. A waiver shows the remaining amount waived. A refund identifies its original payment. **Clear fee receipt** removes the result. Later refunds, waivers or use of the service remain separate.

Choose **Compare with the current fee** to read the current quote, total payments, completed refunds, verified bank returns and remaining payment beside the original receipt. For example, a $5 payment receipt can still show $5 in net payments at that time while the current fee shows a completed $5 refund and $0 net. Retry an unavailable comparison from the same receipt. If access changes or the comparison identifies a different fee, the drawer clears the private details.

### Review a completed refund

Check the amount left on the selected receipt and the net payments across the entire fee.
The review shows how much remains due or how much excess payment would remain.
An accepted application or transcript stays recorded. Confirm only a refund already completed.

### Open the original fee from reconciliation

Choose **View journal**, then **Open service fee**. Staff need both person and fee
management access. The journal provides the fee reference. A separate authorized
read retrieves the fee, its application or transcript target and its current history.
A mismatched journal, fee reference or currency clears the private view. Use
**Back to journal** and **Back to reconciliation** to retrace the selection.
Opening the fee does not post a payment or change the original accounting entry.

### Trace a payment from fee history

**Fee assessed** shows the original amount in its recorded currency. Each reassessment
shows the previous and new quotes, net payments at that decision and the resulting amount
due or excess on the fee. A later payment or completed refund changes the current balance.
The original comparison stays available in fee history and on the staff receipt. An excess
on a quote does not establish that money was returned or posted to a student account.

For each **Refund recorded** entry, compare the fee at that time with the remaining amount due or excess. The calculation uses the quote, payments, waiver and application status immediately after that refund. If the fee had already been used or a waiver covered it, the entry explains why no further payment was due. Later reassessments and waiver corrections do not rewrite those amounts. The original staff decision lookup shows the same calculation.

The breakdown lists each completed refund and verified bank return for the selected payment in decision order. Compare the original amount with the running net after each entry. The list includes changes on earlier history pages. It excludes changes to other payments on the same fee.

Staff history verifies the selected fee and its protected decisions after recording the required audit. If the recorded facts and the current fee record disagree, the history read fails before showing the selected refund.

Choose **View payment breakdown** on a payment, or follow **View original payment**
from a refund or bank return. Following a refund or return shows the net on that
receipt immediately after the selected decision. Two equal refunds on one payment
can have different results. The current breakdown shows completed refunds, verified bank
returns and the net amount for that payment. A full bank return after a partial
refund can leave a negative net. The overall quote and remaining payment appear in
the separate fee summary.

In a fee’s **Payment activity**, **View recorded fee payment** opens the same breakdown for the checkout’s posted receipt. A retry checks that exact payment, and returning reloads the activity page and focuses its original action.

When a fee has a completed refund or verified bank return, its summary shows the original
quoted fee, total payments received, completed refunds, and verified bank returns separately.
Use net payments and the remaining payment to check the current balance. For an applied fee,
the accepted application or transcript request remains on record after a refund.

Open **Fee decision history** on the application or official transcript fee. Payment, waiver, waiver correction, refund and bank return entries show the amount and the net paid at the time. A reservation alone does not establish payment. Payment numbers identify entries within this fee’s history. They are separate from the private receipt and check references.

For a payment, waiver or waiver correction, history and the original staff receipt show the quote and balance immediately after that decision. The amounts come from the verified fee history in the decision's own currency. If an unused dollar quote is reassessed in euros while another tab is open, the new euro receipt remains in euros when that tab opens history.

Staff can expand a payment, refund, bank return or waiver correction in the fee drawer. The decision number identifies the selected entry when several refunds refer to one payment. Expand **View original payment** to compare the net on that receipt immediately after the refund with its current net. Closing the details removes the breakdown. **Retry fee read** repeats only the selected lookup.

Choose **View original waiver** beside a correction to compare the amount waived with the balance reopened. Waiver numbers are local to this fee. A completed refund in between can change the amount. For example, if $5 was paid on a $25 quote, the waiver covered $20. After a $2 refund, correcting that waiver reopens $22. A later reassessment at $15 leaves the earlier $25 waiver basis intact. Choose **Back to fee history** to return to the selected correction.

For a [verified bank return](ach-service-fees.md#trace-a-return-after-a-refund), compare the fee and remaining payment at that return with the current balance. An earlier completed refund still counts. Payment history checks the same decision and its balance when reopening the original payment.

Choose **View original payment** beside a refund or bank return, including when the payment is on an earlier page. **Retry fee read** checks the same entry. **Back to fee history** returns to the selected refund or return. If a full bank return follows a partial refund, net payments can be negative. For example, a $25 payment, a $5 refund and a $25 return leave net payments of −$5 and a remaining payment of $30 on an unwaived $25 fee.

## Payment setup and recovery

[ACH fee payments](ach-service-fees.md) now support USD application/transcript purposes, alone or beside cards. Full pending reservations, delayed verified posting, original-session resumes and source-linked bank returns share the existing fee history. Pending money never clears the fee; a later return preserves accepted applications/requests and original receipts.

Hosted payment uses the existing [portal payment configuration](campus-portal.md#optional-bill-payment): an explicitly assigned named connection for each fee purpose/currency, matching live/test mode, HTTPS application URL and authenticated webhook. [Connection setup](payment-gateways.md) retains the merchant and clearing assignment; mapped fee receipts debit that original clearing asset and use their quote’s recognition policy. Automated settlement and processor-fee ingestion remain separate work. Application checkout returns to Applications; transcript checkout returns to Transcripts. No live settlement was exercised by the isolated tests.

If online payment is unavailable, the quote remains pending and directs the owner to the institution. Authorized staff can record an actual external receipt or an allowed waiver, subject to any protected capture reservation. A provider timeout leaves recoverable work with the same idempotency identity. Expired attempts can be replaced, but local expiry cannot release an uncertain reservation. New and earlier attempts share the same protected outstanding-balance budget; duplicate notifications cannot post money twice. **Payment activity** beside the fee and in its detail drawer shows progress and lets an authorized owner or staff member request server verification. See [Balance-limited online payments](payment-capture.md) for worker setup, holds, cancellation and reconciliation.

The authoritative financial decisions are `service_fee` streams in the existing protected event journal: assessment, capture reservation/progress, actual receipt, waiver, waiver correction, reviewed reassessment of an unapplied fee, application to an accepted service, completed refund, and separately authenticated bank return. Routing/hash/version rows are support projections. Policies remain audited CRUD. Source verification, person locks, the shared finance lock, expected versions, operation receipts, required audits and shared transactions protect the fee and its consuming application/request together. No earlier fees or payments are inferred from existing records. There is no new report source or second event table.

This milestone covers optional per-request fees and retained financial clearance. Automated provider refunds/disputes, institution-wide settlement reconciliation and further charge-adjustment operations remain later finance operations work.
