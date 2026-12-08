# Application and official transcript fees

Institutions can require an application fee or an official transcript request fee. Both are optional and start at zero. Unofficial academic and continuing-education records remain free. A prospect can pay an application fee using their person/sign-in account before they have a student record or student account.

## Configure fees

In **Admissions**, **Students** or **Transcript requests**, open **Service fee policies**. The `sis:fees:configure` permission controls these settings.

For each service, choose the amount, currency and whether staff may grant an individual waiver with a recorded reason. Enter amounts in the displayed currency’s ordinary units: `25.00 USD`, `2500 JPY`, or `2.500 KWD`. Zero disables the fee for new assessments. Save each service’s policy separately. A concurrent policy change requires reloading instead of overwriting it.

The policy applies institution-wide. An assessment retains its quoted amount, currency and waiver policy. A later policy change applies to new assessments; it does not rewrite existing quotes, receipts, waivers or accepted requests. An outstanding existing quote remains payable under its retained terms even if new fees are subsequently disabled.

Finance can separately enable [service-fee accounting](service-fee-accounting.md) through **Accounting controls**. New quotes retain the reviewed income/liability/asset assignments and recognition policy; earlier unmapped quotes stay unchanged. Receipts, completed refunds and recognition then post source-linked journals atomically. Actual processor costs use a separate reviewed expense journal and never reduce the person’s payment.

## Applicant workflow

1. Sign in, select the academic program and entry term, and continue to the application. Complete any required email verification first.
2. If a fee applies, read the quote, choose an offered payment method, and choose **Review payment**. Check its amount and timing, then choose **Pay securely**. The institution’s configured hosted Stripe checkout collects payment details.
3. Return to Applications and select **Resume application**, or choose the same program and term again. The quote and payment status come from the server. Use **Refresh payment status** if confirmation is still pending.
4. Once payment or an authorized waiver clears the fee, complete and review the application answers, then submit.

Payment precedes the application questions so leaving for checkout does not discard a long application draft. Neither answers nor checkout credentials are saved in browser storage or continuation URLs. Returning from checkout does not establish payment: the server requires a provider-authenticated confirmation matching the original payment, session, amount and currency.

The fee covers one accepted application for the selected program and entry term. An unsubmitted assessment is reused across tabs/reloads for the same person, linked payer and target. An accepted submission retains its original retry identity. A second, distinct application requires its own clearance when a fee applies. Staff-assisted form submissions and direct staff application creation use the same server gate.

## Official transcript workflow

Select the student record, delivery method and recipient when needed, then choose **Request official transcript**. A required fee appears before the request is accepted. After checkout, return to Transcripts, select the same student record and request the transcript again. The server reuses the pending assessment; it does not require another payment for that quote. Refreshing confirmed payment in the still-open request form resumes that request.

A cleared fee is consumed by one official request. The registrar still reviews the request, prepares a protected document, and records delivery through the existing [transcript workflow](transcript-worklists.md). Payment does not automatically send a transcript or override release policy. Canceling a request does not automatically refund money. Previously accepted requests are not charged retrospectively.

Unofficial record controls remain available while an official-request fee is outstanding. Academic and CEU transcript purposes remain separate. [Institutional transcript layouts](transcript-layouts.md) have their own reviewed design and publication workflow; fee clearance neither publishes a layout nor prepares a document. External signatures and automatic delivery integrations remain separate work.

### Recover an owner request or cancellation

An interrupted official request keeps its original student, delivery method, recipient and request reference. When a fee applies, that reference remains the same cleared assessment. Use **Retry original request** until the original submission and a current owner read can be verified. Recovery does not prepare another fee, create another request or restore an earlier request status over later preparation, delivery or cancellation. Delivery choices, other transcript actions and navigation remain locked while the outcome is uncertain; the retry remains keyboard accessible. The browser keeps this intent only in memory.

A definite refusal requires **Refresh transcript requests** before another submission. Refresh keeps the selected student and delivery draft when that student remains available. Failed refresh leaves the draft visible and submission paused. Editing the student, delivery method or recipient discards an older fee panel, including a late clearance reply after changing a value and changing it back. Choose **Request official transcript** again to obtain the current assessment for those choices. An inner payment review stays in its fee checkout preview without submitting the parent transcript form.

**Cancel request** is available only for pending requests. If cancellation has an uncertain outcome, use **Check cancellation status**. This reads the actual request first: an already cancelled request needs no further write, while a prepared, delivered or newer pending revision replaces the obsolete cancellation. Only an unchanged pending revision permits retrying the original cancellation. Failed status reads keep recovery locked. This uses the existing expected-version status contract; it does not manufacture an original-result cancellation receipt. Cancelling does not refund the fee or alter academic facts or retained documents.

Current reads verify the signed-in person, student and exact request context before replacing the workspace. Denied, missing or mismatched context clears private fields; sign-in expiry follows the normal login flow. Replies received after leaving or replacing the view cannot restore the draft or start another current read. Recipient details, request intent and checkout credentials stay out of browser storage. See the [connected owner request qualification](student-browser-qualification.md#owner-transcript-requests-fee-clearance-and-cancellation-recovery-bundle).

## Staff receipts, waivers and completed refunds

Open the **Person record → More → Application and transcript fees**. Staff need both `sis:fees:manage` and the existing `sis:person:manage` permission. Configuring fees does not grant access to individual financial records, and owning an account does not grant staff authority. No roles receive these new permissions automatically.

The person drawer lists ten assessments at a time. Select **View fee**, or prepare an application/transcript assessment for that person. A transcript assessment must identify that person’s own student record. The staff-assisted application setup can open an outstanding assessment before displaying the questions.

- **Record received payment:** enter money actually received, its method, an optional receipt reference, and a reason. Partial receipts reduce the remaining balance but do not clear it prematurely. References are for receipts; never enter card numbers, bank account details or credentials.
- **Review fee waiver:** where the assessment’s retained policy permits waivers, enter the authorization/reason. A waiver can clear the remaining balance after a partial payment. The original charge and receipts remain recorded.
- **Record completed refund:** select the original receipt, amount, completed refund reference and reason. Complete the actual refund through the institution’s payment process first. This action records that completed refund; it does not call Stripe to send money. Cumulative refunds cannot exceed the original receipt.

Review the decision and confirm it within twenty minutes. A changed balance or lost staff authority requires fresh review. Returning from review preserves the draft fields. Retrying an already accepted decision returns its original receipt without adding another payment, waiver or refund.

### Recover an interrupted staff decision

If a payment, waiver or completed-refund confirmation has an uncertain result, use **Retry original request**. The comparison retains its original operation and reviewed proof. Editing, drawer closure and workspace navigation stay paused until the original result and current fee can be verified. This also applies when the command succeeded but the following current-fee read failed. Repeating this confirmation records no duplicate receipt or refund.

A definite refusal disables the obsolete confirmation. Choose **Back to fee** to refresh the current assessment and revise the retained amount, method, receipt selection, reference and reason before requesting a fresh review. If that refresh fails, the comparison and draft remain available. Losing current fee or person authority clears private details and controls. Late replies after leaving or replacing the task cannot reopen it or restore private values.

See the [connected transcript-fee qualification](student-browser-qualification.md#transcript-fee-receipts-waivers-and-completed-refunds-bundle) for partial payments, refunds before and after acceptance, independent staff duties and original transcript artifacts.

A refund before submission can make an unwaived fee payable again. A refund after acceptance preserves the accepted application/request and its original fee clearance; it does not unsubmit the application, cancel the request, alter academic records or rewrite an issued transcript. Hosted card authorizations capture only the remaining fee balance. If staff already waived or applied the fee before reservation, the server cancels the authorization instead. Once capture is reserved, conflicting staff payments or waivers wait for verification. Earlier actual receipts remain recorded; unexpected external-provider captures retain their received-money evidence for institutional reconciliation.

Staff can review bounded decision history and recorded reasons. Owners receive their own assessments, payment/refund amounts and curated status/history; private staff reasons, receipt references and provider session identifiers are withheld. Relinking a person’s sign-in account does not expose the earlier payer’s assessments to the new account.

In the portal, **Fee decision history** opens the selected assessment's dated record. A temporary failure can be retried without restarting the application or transcript request. The last loaded page stays visible if a continuation fails, and **Back to fee list** rereads the same page and restores focus to the selected fee when it is still there. Mismatched or denied reads clear the private fee view. Browsing the list or timeline does not verify payments, change clearance or resubmit an accepted request.

## Payment setup and recovery

[ACH fee payments](ach-service-fees.md) now support USD application/transcript purposes, alone or beside cards. Full pending reservations, delayed verified posting, original-session resumes and source-linked bank returns share the existing fee history. Pending money never clears the fee; a later return preserves accepted applications/requests and original receipts.

Hosted payment uses the existing [portal payment configuration](campus-portal.md#optional-bill-payment): an explicitly assigned named connection for each fee purpose/currency, matching live/test mode, HTTPS application URL and authenticated webhook. [Connection setup](payment-gateways.md) retains the merchant and clearing assignment; mapped fee receipts debit that original clearing asset and use their quote’s recognition policy. Automated settlement and processor-fee ingestion remain separate work. Application checkout returns to Applications; transcript checkout returns to Transcripts. No live settlement was exercised by the isolated tests.

If online payment is unavailable, the quote remains pending and directs the owner to the institution. Authorized staff can record an actual external receipt or an allowed waiver, subject to any protected capture reservation. A provider timeout leaves recoverable work with the same idempotency identity. Expired attempts can be replaced, but local expiry cannot release an uncertain reservation. New and earlier attempts share the same protected outstanding-balance budget; duplicate notifications cannot post money twice. **Payment activity** beside the fee and in its detail drawer shows progress and lets an authorized owner or staff member request server verification. See [Balance-limited online payments](payment-capture.md) for worker setup, holds, cancellation and reconciliation.

The authoritative financial decisions are `service_fee` streams in the existing protected event journal: assessment, capture reservation/progress, actual receipt, waiver, application to an accepted service, completed refund, and separately authenticated bank return. Routing/hash/version rows are support projections. Policies remain audited CRUD. Source verification, person locks, the shared finance lock, expected versions, operation receipts, required audits and shared transactions protect the fee and its consuming application/request together. No earlier fees or payments are inferred from existing records. There is no new report source or second event table.

This milestone covers optional per-request fees and retained financial clearance. Automated provider refunds/disputes, institution-wide settlement reconciliation and further charge-adjustment operations remain later finance operations work.
