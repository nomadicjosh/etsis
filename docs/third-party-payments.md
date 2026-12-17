# Shared term-account payment links and email receipts

Students can share a reusable link so another person can pay one of their term accounts. Open **My campus → Student accounts → Share a payment link** beside the selected account. A link covers exactly that account and term, whether past, current or future. Ending the academic term does not expire the link or prevent payments toward its remaining balance. The institution still needs an enabled payment route and an open financial posting period when money is recorded.

These links use the existing [named Stripe connection](payment-gateways.md) and [balance-limited authorization and capture](payment-capture.md). They do not automatically debit a payer or enroll anyone in a payment plan.

## Create, copy, regenerate or revoke

1. Choose the intended term account. Read the limited-access explanation and check **I agree to share this limited term-account billing access.**
2. Choose **Create payer link**, review the change, and confirm. Only the actual signed-in owner of the canonical person can create or copy this link; staff permissions do not allow someone to impersonate that owner.
3. Choose **Copy payment link**, or select and copy the displayed URL if clipboard access is unavailable. Send it privately to the intended payer. Possession of the link authorizes its limited billing access; the SIS does not verify the holder's relationship to the student.
4. **Regenerate payer link** creates a replacement after consent, review and confirmation. The previous link stops permitting new access. **Revoke payer link** stops new access without creating a replacement. These actions retain their original accepted decisions.

A link has no term-end or fixed calendar expiry. It continues to show the selected term account, including when there is nothing available to pay. New checkouts require a positive unreserved balance. If a later legitimate adjustment reopens that account's balance, its still-active link can be used again. It never switches to another term or follows the student into a new account. Changing the canonical person/owner binding invalidates the earlier authorization; the current owner must create a replacement.

Regeneration or revocation does not discard an already submitted checkout. The server must finish verifying any earlier authorization or received money through its original payment connection. For the remainder of that browser's payment session, it can inspect only its own earlier attempt; revoked access no longer exposes the term's current balance or permits another payment.

## Recover a link change

If confirmation or its required current-link read is interrupted, keep **Retry original request** and retry that exact request. Consent, link actions, copying and refresh stay locked until acceptance and the current read finish. The owner dialog also protects close, navigation, replacement and page departure while the result is uncertain. An accepted retry retrieves the original decision and then reads the current grant; it cannot regenerate or revoke a later replacement.

A definitely refused or stale confirmation requires **Refresh payment link details** and a fresh review. A failed refresh retains the consent choice and rejected comparison. Successful refresh keeps that choice, reads the selected account/term again and replaces obsolete actions. Regeneration still requires consent; revocation does not require new consent. Changing consent invalidates an unfinished comparison, and pending refresh prevents another review or confirmation. Denied or mismatched sources clear the private link and controls. Closed/replaced tasks ignore late replies; closing removes the displayed link.

## What the payer sees

The standalone page shows only the term code, currency, current amount owed, amount currently available to pay, and that browser's payment attempt and requested payer-receipt status. It provides no student sign-in, name, student ID, academic record, itemized statement, student email or other payer's checkout. A third-party payment is recorded as a shared-link payment, without creating a fictional person or claiming that the student is the cardholder.

1. Open the link. The browser removes its secret fragment from the address/history before requesting payment information. The fragment is not sent as a normal URL query or to the payment provider.
2. Choose a **Payment method** when cards and ACH are both offered; a single available method is displayed. See [method choice and retained checkouts](payment-method-choice.md). Enter a positive **Payment amount**, up to the available balance, using the displayed currency precision. Partial payments are supported. The student can also choose a partial amount through **Pay bill**.
3. Optionally select **Email a receipt to the student** and/or **Email a receipt to the payer**. Enter a payer email only when requesting that receipt. Both options start unchecked and apply to this checkout. The student recipient is the canonical account email captured at checkout, without showing that address to the payer.
4. Choose **Review payment**, check the method, amount, timing and receipt choices, then **Continue to secure checkout**. Changing a field clears the preview. Card details are entered on the hosted provider page.
5. After a reload, **Resume original checkout** reopens that same browser’s still-open attempt with its original method, amount and receipt choices. In the student portal, **Pay bill** also resumes an existing owner checkout before offering another payment. A payer cannot resume an owner’s or another browser’s checkout. On return, use **Refresh payment status** or **Request payment verification**. A successful browser return is not proof that payment was collected or posted. Once a prior attempt is paid or its authorization is cancelled, **Start another payment** is available when the grant and available balance still allow it.

The browser session lasts twelve hours in an encrypted Secure/HttpOnly/SameSite cookie scoped to `/payer/`. Reopen the original shared link after session expiry; expiry does not revoke that link. Opening another link in the same tab exchanges its new fragment, removes it immediately and clears the earlier view. Exchanges run in order so an older cookie response cannot replace the newest session. Older status replies cannot restore a newer denied balance or erase a newer successful view; page departure clears private content. A delayed checkout reply cannot redirect a replaced link view. Earlier submitted payments still retain their separate server verification and accounting history. The page and API responses are private/no-store, disallow framing and use no-referrer. The token and receipt details are not kept in local/session storage. Framework CSRF protection remains enabled for anonymous mutations. A server peer-address budget limits public mutations; an account also permits at most five unexpired payer checkouts at once. Owner and payer checkouts do not share hosted checkout URLs.

For cards, the final captured amount can be lower than the amount requested if the balance falls before capture is reserved. All payers and owner payments share the same protected balance ceiling. See [payment activity and recovery](payment-capture.md#recover-uncertain-or-delayed-outcomes) for temporary authorizations, delayed posting and inconsistent provider results.

## Email receipts

Receipt choices become protected facts with the original checkout. Once the provider-authenticated payment is actually posted, its requested receipt jobs commit in that same transaction. **Funds received; recording pending** does not queue a receipt claiming that posting is complete. Browser closure does not prevent server processing.

The plain-text email contains the original `PAY-…` reference, genuine posting time in UTC, and actual received amount/currency. It omits student identity, term balance, statement, card data, provider identifiers and shared link. Later account corrections do not rewrite that original receipt. This is an acknowledgment of a recorded payment, not a current statement or evidence of bank settlement.

Students and authorized staff see delivery states in **Payment activity**. A payer sees only its requested payer receipt:

| State | Meaning |
| --- | --- |
| Queued for email | Waiting for the server worker. |
| Email processing | A worker has claimed the job. |
| Accepted by mail transport | The configured transport accepted the email; inbox delivery is not established. |
| Delivery outcome needs review | Sending failed or its outcome was lost. An email may already have arrived. |
| Receipt needs staff review | The source receipt could not be rendered or verified. |

There is no automatic resend after an uncertain result. An expired worker lease also becomes **Delivery outcome needs review**. Staff investigate the source and mail service before choosing **Payment activity → Review receipt resend**. Enter a reason, review and confirm; editing the reason requires a fresh review. A resend can create a duplicate email and sends the same original receipt to the originally selected recipient. This workflow does not replace the recipient or send a receipt for an unrecorded payment.

Reading staff activity requires `sis:finance:read`; receipt resending additionally requires both `sis:student:read` and `sis:finance:post`. Confirmation and retries recheck current authority. Review proofs are bound to the operator and expire after twenty minutes. Recipient addresses and email bodies are withheld from activity responses and ordinary audit metadata.

## Recover a receipt resend

If the response to **Confirm receipt resend** is lost, choose **Check receipt resend status**. The server checks the encrypted review proof, current staff permissions and the delivery attempt on the original payment receipt. A successful check is audited. It exposes no recipient address or message content and cannot enqueue a delivery. A later resend has its own attempt, so the earlier proof can no longer verify it.

Confirmation and status checks identify the same receipt, source payment, recipient role and delivery attempt. If the confirmation reply names a different attempt, verify the saved resend before moving on. If the current activity page temporarily omits that receipt after acceptance, retry the page from the same confirmation.

If the attempt cannot be verified, the form stays locked. Check again or use **Retry original request** to submit the same proof. Once the resend is known to be recorded, **Retry current payment activity** only reloads the authorized page. It does not request another email. The private reason, new review and refresh stay locked until acceptance and the current read finish. Close, task return, record replacement, navigation and page departure are protected while the result is uncertain. Confirmation queues an explicit delivery attempt; it does not send email in the browser or post another payment.

A definitely refused or stale confirmation requires **Refresh receipt details** before another review. Failed refresh retains the reason and rejected comparison. A successful read keeps the reason for a fresh eligible review, or returns to current activity if that receipt is already queued or is no longer on the selected page. Refresh and confirmation preserve that page's cursor; the screen does not scan an unbounded history to find a receipt. Editing the reason invalidates an earlier comparison. Pending refresh prevents another review/confirmation.

### Find and return to an older payment

**Previous page** returns to the preceding activity page. **Start from newest payment activity** begins a fresh discovery, including after the fifty-page limit. If changing pages fails, the last successfully loaded page stays visible. **Retry payment activity read** requests the exact failed account or fee and cursor. A mismatched or denied response clears private details instead of displaying it.

Returning from a receipt review rereads the same activity page and restores focus to that receipt, if still present. If the receipt is missing, the page says so without searching or selecting a different payment. The connected fictional journey verifies this with an original paid receipt behind twenty newer checkouts. An unavailable read after a confirmed resend does not queue a second attempt, and neither the activity reads nor the resend change the recorded balance or enrollment.

An accepted retry for the same delivery attempt can return its current status after worker processing or review expiry, without scheduling another send. A later separately reviewed resend replaces that operational attempt; an older proof is then stale and cannot replace it. This is separate from financial operation receipts and protected original checkout choices. Resending after a later account charge still uses the original recipient, recorded time and received amount. A requested resend can duplicate an earlier email, including one whose delivery acknowledgment was lost.

Denied reads/reviews/confirmations and mismatched receipt/payment/recipient-role sources clear private controls and the reason. Closed or replaced activity/editors ignore late replies. Owner activity remains read-only for receipt delivery; only staff with the existing independent duties can review a resend. An unavailable initial activity read offers **Refresh payment activity** for that selected page without exposing server diagnostics.

## Server setup and operation

Apply migration `20261128000005_CreateSisPaymentSharing.php`. It adds three ULID support tables and two nullable checkout references. Existing paid checkouts and their original sealed configuration remain intact; earlier payments do not gain invented payer grants or retrospective receipt choices.

Use a canonical HTTPS `APP_BASE_URL`, configured payment routing and the existing application scheduler. For requested emails, configure `SIS_MAIL_ENABLED=true`, a valid `SIS_MAIL_FROM`, and the installation's `MAILER_DSN`; keep `MAILER_DEBUG=false`. Use the existing institutional mail transport and review its provider/SMTP timeouts and privacy settings before deployment. No payment or mail credentials are exposed to the browser.

The scheduler runs `sis:payments:receipts --apply --limit=1` once per minute when institutional mail is enabled. Operators can run it through the normal application console. Omitting `--apply` displays usage without resolving mail. An explicit batch accepts one to five jobs; the worker starts no further job after a twenty-second processing budget. This is a between-job budget, not a hard timeout interrupting an in-flight mail transport. Apply suitable transport and supervisor limits; a killed or uncertain send requires the review above. Disabled delivery leaves queued jobs untouched. Maintenance mode pauses ordinary processing.

The work queue stores only payment/recipient-role IDs, state, attempts, scheduling and lease metadata. Addresses and immutable choices remain in protected checkout history; email bodies are constructed in memory. Do not put mail bodies, credentials, shared URLs or provider responses in logs or diagnostics. Retain delivery evidence under the institution's financial/privacy policy.

## History and acceptance boundary

Payer grants and immutable checkout choices use `payer_link` and `payment_checkout` streams in the existing protected `sis_history_events` journal. Current headers authenticate their event/version/source hash; link secrets remain encrypted outside the grant's token hash. Expected versions, canonical person/student/finance locks, original-operation receipts and mandatory audit protect acceptance. Capture metadata keeps a credential-free reference to the original authorization. Delivery scheduling is operational CRUD and does not create a second event store.

Automated qualification uses fictional owners, payers, mail and provider transports. Independent live Stripe test-mode acceptance, mail-service/inbox verification, broader native concurrency/load, settlement, refunds/disputes, other payment providers remain separate gates. These account links do not cover application/transcript service fees, recurring donations or automatic installment collection.

[ACH term-account payments](ach-bank-payments.md) now also support these shared payer links when USD account routing selects a reviewed bank connection. The payer sees reserved/processing/received/posted/return states, can resume only before submission, and can inspect the original attempt after grant revocation. Every new debit uses a fresh hosted authorization; no earlier mandate is reused.
