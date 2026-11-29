# ACH bank payments for term accounts

Institutions can configure hosted Stripe ACH bank debits for **USD student term accounts**, including their shared payer links. The workflow connects reviewed setup, protected balance reservations, delayed confirmation, bank failures, original receipts and source-linked bank returns. A pending debit does not clear a bill.

[Application and official-transcript ACH](ach-service-fees.md) now uses the same bank connections through separate fee-clearance workflows. This feature does not create recurring debits, store bank credentials, offer microdeposit verification or send refund instructions to Stripe. USD account routing can now offer [cards and ACH as explicit choices](payment-method-choice.md), using one reviewed connection for each method.

## Configure a bank connection

1. Complete [student ledger mapping and accounting periods](student-ledger-accounting.md) and [gateway clearing-account setup](payment-gateways.md).
2. In Stripe, enable ACH Direct Debit for the merchant and prepare its required customer notices and operational procedures. Use an isolated provider test environment before live use.
3. Open **Student accounts → Payment gateways → Connections → Add Stripe connection**. Select **ACH bank debit · USD payments**, USD, the actual merchant/mode, clearing asset and credentials. Keep the new-checkout deployment switch off during qualification.
4. Review and confirm. The server verifies merchant identity and active ACH capability. Collection method, merchant, currency and mode cannot change on a saved connection; create a separate connection for a different identity. Credentials and asset assignments retain their reviewed edit workflow.
5. Assign that connection to **Student account · Tuition and fees / USD** in **Payment routing**. Application/transcript bank routing is described in the [service-fee ACH guide](ach-service-fees.md). With a single bank connection, new checkouts use bank debits. To offer both, select a card connection and use **Additional payment method** for the bank connection, or the reverse. Earlier checkouts keep their original method and capture contract.
6. Configure the existing [bounded server payment worker](payment-capture.md#enable-server-processing). Subscribe the installation's HTTPS `/portal/payments/webhook/` endpoint to `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `checkout.session.expired`, `charge.dispute.created`, `charge.dispute.closed` and `charge.dispute.funds_withdrawn`.

The checked capability is a setup gate, not a completed provider payment test or institutional approval. No migration creates a connection, credential, route, policy or permission grant automatically.

## Pay and follow progress

Students use **Student accounts → Pay bill**. Authorized external payers use the student's [term-bound shared link](third-party-payments.md). Choose ACH when both [payment methods](payment-method-choice.md) are offered, then choose a positive amount within the available balance and optional receipt delivery, review and continue to hosted checkout.

Stripe collects bank information, performs instant verification and records the customer's mandate. The SIS requests only Financial Connections' payment-method permission. It stores no bank account/routing numbers, bank sign-in credentials or reusable payment method. Each new checkout requires a new hosted authorization; the SIS never retries a debit using an earlier mandate.

Before returning a hosted bank URL, the server atomically reserves its entire requested amount against the same protected account balance used by card captures and staff financial changes. ACH cannot be reduced later through partial manual capture. If intervening balance changes leave insufficient room, the URL is withheld; the original amount is not silently changed. An unexpected external collection remains a reconciliation case.

Reserved and processing amounts reduce what is available for further payment. Conflicting charge credits, reversals and other balance reductions wait for verification. An original bank checkout can resume before submission while its retained full reservation and provider session remain usable. After submission, the student sees a verification message instead of another checkout button. Local expiry alone never releases a processing debit.

Open **Payment activity** on the account, or refresh the shared payer screen:

| State | Meaning |
| --- | --- |
| Bank checkout reserved | The requested amount is held within the account's payment budget. No payment is posted. |
| Bank payment processing | The authenticated provider reports a pending debit. The bill remains outstanding. |
| Funds received | Success is verified, but account/journal posting must finish. |
| Payment recorded | The original payment, gross clearing journal and paid checkpoint are committed. |
| Bank checkout ended or debit failed | A terminal provider checkout/payment has no received funds. Its reservation is released. |
| Bank return verified | A full final bank return is retained; its source-linked reversal still needs posting. |
| Bank payment returned | The original receipt remains in history and its account/journal reversal is recorded. |
| Bank-return reconciliation required | The observed return needs staff resolution; no unsupported automatic reversal is made. |

Bank confirmation can take several business days. Redirects and signed notification bodies do not post funds. They only wake the worker, which retrieves and checks the actual matching merchant/mode, session, original amount/currency, payment method and payment intent. **Request verification** remains available for recorded bank payments when a return notification is missing or delayed.

## Bank returns and accounting recovery

A final full ACH dispute must match the original bank charge, intent, mode, currency and received amount. An authenticated retrieval records the observed return before attempting its financial reversal. The original payment and journal are preserved; a new reversal restores the amount owed using the original clearing assignment. Repeated notifications/retries do not reverse it twice.

If an accounting period is closed or unavailable, **Bank return verified · Awaiting reversal posting** preserves the observed fact. Other postings, refunds, credits, corrections and reversals wait so that an unposted bank return cannot leave apparent credit available to spend. Its own source reversal can proceed independently of another pending bank return. Finance resolves the period/setup boundary and requests verification again; the worker posts the already recorded reversal without initiating another debit. Received-but-unposted payments use the same separate recovery principle.

An earlier refund remains a separate financial fact. A later full bank return does not erase that refund or reduce its original amount. For example, a $100 charge/payment followed by a $10 charge credit permits an issued $10 refund. A later full $100 bank return leaves $100 owed: $90 in net charges plus the retained $10 refund. The charge credit and original refund are both preserved. Reconcile possible duplicate customer credits through institutional procedures.

Partial, ambiguous, non-final or otherwise unsupported disputes require reconciliation. No automatic dispute contest, bank fee, new charge, provider refund or replacement collection is created. Ordinary staff reversals and external refunds remain separately attributed actions; the SIS does not rewrite them to manufacture a new bank transaction.

Keep authenticated credentials for the same original merchant/mode/currency available for unresolved payments and later returns, even after disabling new checkouts or rotating keys. Provider delivery and deliberate verification are the triggers after a completed payment; there is no claim that every historical payment is continuously polled.

## Privacy and retained facts

Existing owner authorization, shared-link scope, independent current setup/finance duties, browser CSRF and private/no-store responses apply. Current balance and payment activity are curated; session, intent, bank details, keys and provider bodies are withheld from ordinary browsers and jobs. Staff configuration reviews clear credential inputs and invalidate confirmation on edits. No private browser persistence, report or notification category is introduced.

The existing account capture/progress and entry-reversal events retain reservations, actual intent binding, observations and source reversals in the sole protected event journal. Earlier card events and encrypted checkout bindings retain their original shape. No earlier payment is relabeled as ACH. The nullable indexed `sis_portal_payments.provider_intent` routes authenticated bank-return notifications; it is reconstructible routing data, not authority to reverse a payment. Actual receipt and intent evidence must still verify against protected history and authenticated provider reads.

The existing worker keeps one to three attempts per invocation, a forty-second admission budget, twelve-second provider request/four-second connection timeouts and minimized leased jobs. Normal scheduled processing remains one attempt per minute. Bank dispute reads are bounded to two records and reject incomplete/ambiguous evidence. Replay limits still apply. Test fixtures use fictional accounts and an injected official SDK transport.

## Provider guidance and remaining acceptance

Stripe documents [delayed ACH confirmation, failures, disputes and mandates](https://docs.stripe.com/payments/ach-direct-debit), [hosted bank checkout](https://docs.stripe.com/payments/ach-direct-debit/accept-a-payment?payment-ui=checkout) and [authenticated dispute lookup](https://docs.stripe.com/api/disputes/list). Guidance reviewed November 29, 2026.

Live provider test-mode acceptance, institution-approved mandate/notice/reconciliation procedures, external refund/cancellation operations, processor fees/payout settlement, wider return scenarios and independent production/load qualification remain operational or separate roadmap work. This implementation alone does not certify regulatory compliance or enable real payments on an unconfigured installation.
