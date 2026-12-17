# ACH application and official transcript fees

Institutions can offer hosted Stripe ACH for **USD application fees and official transcript fees**, either alone or beside cards. Applicants use their canonical person/sign-in account; they do not need a student account. A pending bank debit does not clear the fee or authorize submission.

## Set up each fee purpose

1. Configure the optional [application/transcript fee policies](service-fees.md). Existing quotes keep their original amount, currency and waiver terms.
2. If automatic journals are required, publish [service-fee accounting](service-fee-accounting.md) and open the posting period before preparing quotes. Earlier unmapped quotes remain unmapped.
3. Create a reviewed [ACH connection](ach-bank-payments.md#configure-a-bank-connection), selecting **ACH bank debit · USD payments**. The merchant must have active ACH capability. Keep the existing new-checkout deployment switch off until provider and institutional qualification are complete.
4. Open **Student accounts → Payment gateways → Payment routing → Assign payment route**. Select **Application fee** or **Official transcript fee**, USD, and the bank connection. Configure each purpose independently. To offer both methods, select the card connection and the bank connection under **Additional payment method**, or the reverse. Both must use the same live/test mode, with one connection per method.
5. Review both merchant/mode/clearing summaries and confirm. Set up the existing [bounded payment worker and webhook subscriptions](ach-bank-payments.md#configure-a-bank-connection). Changes to the route or either selected connection invalidate an unaccepted review.

Removing a method affects new checkouts. An earlier usable checkout retains its original method, merchant, amount, clearing assignment and provider parameters. A new fee attempt rechecks the selected route and connection after required audit before any provider session is created.

## Applicant and student workflow

An applicant selects the program and entry term and chooses **Continue to your application**. A student selects the official transcript request details and chooses **Request official transcript**. When a fee is required:

1. Read the retained quote. Choose a payment method when two are offered; a single offered method is displayed.
2. Choose **Review payment** and check the method, remaining fee and timing. Changing the method clears this review.
3. Choose **Pay securely** to enter payment details at Stripe. The SIS never stores bank account/routing numbers, bank sign-in credentials or a reusable mandate.
4. Return and use **Refresh payment status** or **Payment activity**. Application questions or the official-request continuation become available only after the actual receipt is verified and posted, or an independently authorized waiver clears the fee. Browser redirects and processing notifications do not establish payment.

ACH reserves the full original amount before its hosted URL is admitted. A competing receipt or waiver cannot silently reduce that debit. If the original amount no longer fits, the URL is withheld for review. Pending/received amounts prevent a second checkout; local expiry does not release a submitted debit. Before submission, **Resume original checkout** can reopen the same usable attempt with its retained method. After submission, the gate offers status and activity instead. Card checkouts retain their separate authorization and final balance-limited capture contract.

If the provider reports success but the accounting period is missing or unavailable, **Funds received** remains protected evidence and the fee remains uncleared. Finance resolves the posting boundary and requests verification again. The worker records the original money once without creating another debit. Application checkout returns to Applications; transcript checkout returns to Transcripts. Unofficial records remain available throughout.

## Verified returns and recovery

Only an authenticated exact full final bank return posts automatically. The worker first retains **Bank return verified · Awaiting reversal posting**, then records a separate `bank_return` fee decision and source-linked journal using the original receipt's clearing asset and quote's recognition policy. A missing posting period leaves that observation intact and blocks further fee decisions until posting recovers. Partial, ambiguous and non-final outcomes remain reconciliation cases in Payment activity.

The original receipt, independent refunds and accepted application/request remain recorded. Returning a fee payment does not unsubmit an application, cancel a request, revise an academic record or rewrite an issued transcript. Original accepted submission retries still return their original outcome. The fee shows its returned payment and remaining amount for institutional review.

For example, a $25.00 receipt, a separately completed $5.00 refund, and a later full $25.00 bank return retain all three actual facts. Net payments are then −$5.00 and the original $25.00 assessment shows $30.00 remaining. This exposes the possible duplicate customer credit for reconciliation; no replacement debit or additional charge is initiated. The retained recognition policy determines the journal's income/liability effects, including a debit balance requiring finance review when outgoing money exceeds net receipts.

Staff use **Person → More → Application and transcript fees → View fee** to inspect returns and history. After a completed return, **Record received payment** can record an actual replacement receipt, including for an already accepted request. It preserves that request and its original fee-clearance reference. Such an accepted assessment does not automatically open another owner checkout. Existing waiver and refund rules still apply; a returned original receipt cannot fund another refund. **Record completed refund** records money already refunded elsewhere and sends no instructions to Stripe.

## Privacy, history and qualification

Owner/link scope remains unchanged: shared payer links cover term accounts, not these service fees. Customer method lists contain only `card`/`ach`; merchant, connection, session, intent, credentials, staff reasons and bank details remain private. Existing CSRF, private/no-store/no-debug responses, staff duties, canonical person locks, expected versions, required audit and original-operation receipts apply. Access loss clears the fee editor and invalidates late checkout responses. No private choices enter browser storage.

Existing protected `service_fee` streams in `sis_history_events` retain bank reservations/progress, actual receipts and the new return action. A `bank_returns` state field appears only after an actual return. Earlier card events, receipt methods, absent fields, hashes and encrypted binding shapes remain unchanged. There is no migration, new event family, parallel journal, new report or notification category.

Stripe's [hosted ACH guide](https://docs.stripe.com/payments/ach-direct-debit/accept-a-payment?payment-ui=checkout) describes USD Checkout bank collection and delayed confirmation; its [ACH guide](https://docs.stripe.com/payments/ach-direct-debit) describes failures, mandates and disputes. Guidance reviewed November 29, 2026. Automated checks use fictional providers and an injected SDK transport. Live provider tests, institutional mandate/notice/accounting acceptance, wider return scenarios, external refund/cancellation tools and other providers remain separate gates. No real collection is enabled by this feature.

## Trace a return after a refund

**Fee decision history** shows the fee amount and remaining payment immediately after each verified bank return. A $25 payment followed by a $5 refund leaves $5 due on a $25 fee. If the bank then returns the full original payment, net payments fall to −$5 and the remaining amount becomes $30. **View original payment** shows the same figures for that return. A later payment can clear the current fee without changing those earlier balances. The original application or transcript request stays recorded.

A bank return can arrive after staff refunded part of a settled payment. The resulting net paid amount can be negative. Keep both movements visible and use the recorded balance when reviewing the amount still due. On the fee activity page, follow the original payment from the refund or return, including when it lies outside the current page. Compare the original amount and balance at that point with the later movement. The link uses the recorded payment version within the same authorized fee. Private reasons and payment instrument data stay out of the applicant view.
