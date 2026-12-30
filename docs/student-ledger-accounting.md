# Student-account accounting and period closing

Open **Student accounts → Accounting controls**. The same tool is available from **Journals** and **Chart of accounts**. It connects future student-account transactions to balanced general-ledger journals and provides reviewed accounting-period setup, reconciliation, closing and reopening.

Automatic mapping starts off for every currency. Publish a mapping deliberately before opening student accounts or posting journals in that currency. Ordinary activation supports a currency with no existing financial records. For existing recorded accounts or journals, use the [reviewed opening-position conversion](student-ledger-opening-positions.md), including a currency-scoped pause, verified account pages, separate gross source totals and complete reconciliation before activation. Neither workflow infers earlier transactions.

[Tuition and invoices](tuition-invoicing.md) uses these accounting controls: assigned schedules retain classified tuition income and additional-fee counterparts, registration creates pending estimates, and invoice confirmation posts the reviewed charges and balanced journals together. Pending estimates are excluded from account balances and online payment amounts. [Tuition refund policies](tuition-refund-policies.md) now propose protected credits for finance review and post accepted credits against the original source journals. [Payment plans](payment-plans.md) support staff-reviewed installments and student requests without creating another account balance.

## Set up the accounts and mapping

1. In **Chart of accounts**, create the counterpart accounts with their institutional codes, titles and currencies. For a simple example, these might be a tuition counterpart and a bank account. Select the appropriate account classification when creating each account. The finance office determines its recognition policy. Earlier unclassified accounts can be reviewed through [Payment gateways → Clearing accounts](payment-gateways.md#prepare-the-chart-of-accounts).
2. Open **Accounting controls**, select the currency, and choose **Review mapping setup**.
3. Enter the accounting timezone and the proposed accounts-receivable code/title. Activation creates this currency's accounts-receivable control account. It cannot subsequently be disconnected or replaced; its code and title can be corrected through a later reviewed mapping.
4. Select the default charge counterpart, payment counterpart and refund disbursement counterpart. Every account must have the same currency, and a counterpart cannot be the receivable control account.
5. Expand **Optional source and payment-method mappings** when needed. Charges can have separate counterparts for staff entries, section fees, term tuition/fees and per-credit tuition/fees. Payment-method overrides include cash, check, card, bank/wire transfer, money order, PayPal, loan, scholarship, grant and other. Blank overrides use the selected default.
6. Enter a reason, review the complete selection, and confirm. Editing any field removes the pending confirmation and requires another review.
7. Open an accounting period covering today's date in that timezone before recording student transactions.

Mapping publication and accounting setup require `sis:finance:ledger`. Current account labels are checked again at confirmation. Changing a mapping does not move earlier postings. Accepted publications retain the original account identities, codes, titles and timezone; the current chart labels shown on a journal are explicitly labeled as current reference data.

The charge counterpart does not have to mean immediately earned tuition revenue. An institution may need deferred revenue or another account under its accounting policy. A payment method labeled loan, grant or scholarship records a receipt classification; it does not establish an aid award, approve eligibility or automatically choose an aid liability account. Those are separate financial-aid workflows.

## How student activity reaches the ledger

The SIS creates a balanced journal in the **same database transaction** as each new monetary student-account decision. Registration charges, term billing, staff postings, charge credits, corrections, refunds and reversals use the shared account writer. A failure in either side, its required audit or the period checkpoint rolls the operation back together. A retry returns its original result without a second charge or journal.

For a simple bank/revenue configuration:

| Student transaction | Debit | Credit |
| --- | --- | --- |
| Charge of 100 | Accounts receivable: 100 | Selected charge counterpart: 100 |
| Payment of 120 | Selected payment counterpart: 120 | Accounts receivable: 120 |
| Refund of 10 | Accounts receivable: 10 | Selected refund counterpart: 10 |

This example leaves a student credit balance of 10. These are recorded accounting effects; recording a refund does not itself send money through a bank or gateway. The distinction between student financial transactions and their general-ledger accounting lines is also described in [Oracle's Student Financials GL interface documentation](https://docs.oracle.com/cd/F85282_01/cs92pbr30/eng/cs/lssf/UnderstandingGLInterfaceProcessing-ab5030.html).

Corrections preserve their original lineage:

- A charge credit reduces receivables against the original charge counterpart.
- A monetary correction offsets the original recorded amount and posts its replacement against that original counterpart, even after a mapping change. Both original and correction journals remain retained.
- Reversing a charge also offsets its active linked charge credits. Reversal uses the recorded source amounts and original counterpart.
- Changing only a receipt's method/reference does not move money or remap the earlier journal.
- An automatic journal cannot be reversed directly from **Journals**. Use **Open student account** and its existing reviewed correction, credit or reversal workflow.

New automatic journals use the current acceptance date in the published accounting timezone. The original source's business effective date remains separate. For example, a withdrawal effective in August but accepted in September can have its financial adjustment recorded in the open September accounting period without changing the closed August ledger. Academic effective dates, original charges and retained financial history remain unchanged.

Manual journals retain their explicitly selected accounting dates. Once mapping is enabled, manual journals cannot post to the student receivable control account; use the student account so the two sides remain connected. Manual journals and their permitted reversals participate in period verification. A closed period blocks both new dated manual postings and reversal of its manual journals. An institution can deliberately reopen a period under the separate closing authority when required.

A [balance brought forward from another system](catalog-imports.md#import-opening-balances) posts against the asset or equity opening balance account chosen at import, never income or cash: an owed balance debits receivables and credits that account, and a credit balance does the reverse. The ledger checks each entry against its recorded import verification before placing the journal.

For a configured online student-account receipt, the [checkout's retained gateway clearing asset](payment-gateways.md) overrides the generic payment counterpart. It records the gross processor receipt, with a credit to receivables. Changing the connection or default payment mapping cannot move that earlier receipt or its linked reversal/correction. [Service-fee income/liability and actual processor-expense journals](service-fee-accounting.md) use the same period and verification controls while remaining separate from student receivables. [Reviewed individual processor reconciliation](processor-reconciliation.md) adds exact source-linked fee/credit and bank-payout journals, reasoned offsets and replacement without moving original receipts. Supported [automatic payout inventories and whole-statement certification](statement-accounting-certification.md) have their own retrieval and review workflow. Independent provider and bank acceptance remain separate requirements.

[Online card capture](payment-capture.md) reserves the balance still owed before collecting funds. Reservation and provider-observation events do not create money entries or GL journals; they protect the budget and retain actual received-money evidence. Receipt posting releases the reservation and commits the payment/journal together. Missing or closed periods leave verified funds in **Funds received → Awaiting ledger posting**, rather than losing the observation or requesting another payment. Resolve the period/setup boundary and resume server verification through **Payment activity**. While a reservation is active, conflicting credits, receipts, corrections and reversals cannot reduce its available balance.

## Open an accounting period

Choose **Open an accounting period**, enter its label and inclusive first/last accounting dates, record a reason, review and confirm. Periods in the same currency cannot overlap. Their dates are independent of academic terms, so do not use term codes as accounting-period identities.

If today's accounting date has no open period, a new automatic student posting cannot complete. This also protects registration or billing when it has a financial effect. The response explains that the finance office must resolve the accounting period; no enrollment, partial charge or partial ledger journal is accepted by that failed transaction. Account readers and earlier accepted retries remain available.

## Reconcile and close

1. Choose **Reconcile period**. Both `sis:finance:ledger` and `sis:finance:read` are required.
2. Review the verified journal page and net student-receivable movement. **View journal** opens its actual lines; **Back to reconciliation** returns to the verification. Automatic journals link to their student account without exposing the protected source event; **Back to journal** preserves the reconciliation return.
3. Use **Verify next entries** until the complete period is verified. Progress and its continuation stay in page memory, with no private browser-storage copy. Verification appends no financial event and repeats no business action.
4. With `sis:finance:close`, choose **Review period closing**, enter the reason, inspect the dates/action and confirm. The ledger and student-finance read duties are also required at confirmation.

Verification compares each retained journal with its protected source and the period's authenticated movement count, ordered fingerprint and receivable total. It detects missing/reordered routing rows, altered sources, wrong retained mappings and inconsistent amounts. Manual activity is checked too, while student receivable movement remains separately identified. These are private operational checks, not a new Report Studio dataset or a source of raw event payloads.

Every new posting or manual reversal advances the period checkpoint. If activity changes during verification or before closing confirmation, start verification again; a stale confirmation cannot close an unverified period. An already accepted confirmation remains retry-safe after later changes or review expiry.

Closing retains the period and its verified checkpoint; it never deletes financial history. For an authorized correction to an earlier period, choose its **More accounting actions → Review period reopening**, record a reason, review and confirm. Reopening preserves the earlier closing decision and requires a fresh verification before another close. An ordinary student-account correction posted today can instead affect today's open period while retaining its older source.

## Recover an uncertain accounting confirmation

The review shows the server's normalized reason alongside the actual accounts, dates and amounts. This applies to mapping, service-fee setup, processing expenses, period decisions and opening-position conversion.

If the confirmation result is unknown, the screen keeps that exact confirmation and locks its reviewed entries. Choose **Retry the same accounting confirmation** to recover the original result. Do not start a second expense under a different reference to resolve an uncertain reply. The screen makes no automatic retry and stores no private draft or confirmation in browser storage; leaving the page loses this in-memory recovery option.

A stale or invalid review removes the confirmation and retains the editable entries. Check them, then choose **Review accounting change** again. A failed replacement review also removes the earlier confirmation. Loss of access clears private entries and review details; an expired session follows the sign-in screen.

New confirmations recheck their retained book and relevant period after the required audit. Actual processing expenses also recheck both selected account classifications and labels. A changed source rolls back the new decision and its related writes. An accepted original retry still returns its original receipt after later reversal or review expiry, subject to current authority. Period reconciliation rechecks the book and period after its required read audit: it refuses a stale completion without undoing a separately committed financial posting. Start reconciliation again to include the current activity.

## General Ledger activity report

From **Student accounts**, **Journals** or **Chart of accounts**, choose **General Ledger report**.
Both `sis:finance:ledger` and `sis:finance:read` are required, including for empty results,
subsequent pages and returns from an individual journal. Choose the uppercase currency and
inclusive **First posting date** / **Last posting date**, then **Run ledger report**.

The summary lists each account with activity, cumulative **Debits**, **Credits** and
**Net debit / (credit)**. Positive net is a debit; negative net is a credit. All-account totals
cover the complete selected range, including accounts on later pages. Zero-net accounts with
activity remain visible. **View account activity** opens the original journal reference,
posting date, recording timestamp, decision, line number, debit and credit. **View journal**
and **Back to ledger detail / summary** preserve the selected range and recheck its source.
Dates and currencies never combine across a report. Decimal amounts use the currency's
known ISO precision; unknown precision is shown explicitly as exact minor units.

This is a current activity report by the journals' original accounting posting dates.
A manual reversal is a retained decision on its original journal, with no separately dated
offset journal. Its inverse movement therefore appears against that original date, and the
detail shows its actual recording timestamp. For example, reversing an August 10 debit of
100 USD adds a 100 USD credit to that same date's current activity. The original debit is
still present. This report does not claim what was known as of a past recording time,
calculate opening/closing balances, certify period reconciliation or prove bank settlement.
Account names are current chart labels; original publications and journal facts are retained.

Each response verifies protected journal facts before applying date/currency filters, so a
missing routing row or altered routing date/currency cannot quietly omit activity. A changed
posting, reversal or used chart label invalidates subsequent pages and detail returns;
**Run ledger report** again. The encrypted actor/filter/source-bound proof expires after
15 minutes. It is sent only in protected POST bodies, with framework CSRF protection;
responses are private/no-store and suppressed from debug collection. Read auditing and
final current-permission/source checks must succeed together. No financial event is emitted.

Interactive verification currently supports at most 1,000 discovered journals and 10,000
posting/reversal lines across the ledger, with 8 MiB/2,000 events/1,000 pages/four seconds
per source capture; results have 20 rows per page. Discovery must verify the entire journal
inventory before filtering, so narrowing dates does not bypass these limits. An exceeded
limit produces no partial successful totals. A qualified larger-ledger reporting/recovery
workflow remains open for beta review. The report also cannot authenticate records erased
from all indexes and protected storage; independently protected integrity anchors and
backup/restore acceptance remain separate requirements.

## Operational and historical boundaries

There is still one authoritative protected domain-event table. Book publications, period decisions/checkpoints and the existing account/journal facts use separate streams in that same store. New ULID routing tables support bounded lookup and reconstruction; they are not independent monetary authorities. Commands serialize through one installation-local finance gate, with expected stream/projection versions and atomic receipts. Ordinary reads do not take that gate.

Verification processes at most twenty movements per request and can return a smaller page near its time budget. Linked-credit reversal verification uses the protected account prefix once, with at most 2,000 events, an eight-MiB payload budget and a three-second allowance. No read runs unbounded event-table analytics. Period totals use exact integer arithmetic, including totals larger than a single transaction limit. The current book catalog permits at most 1,000 nonoverlapping periods. Production throughput and native locking/recovery acceptance remain release-qualification work.

Ordinary initial activation refuses existing financial records, including a retained financial stream whose routing row is missing. [Opening-position conversion](student-ledger-opening-positions.md) explicitly establishes the reviewed receivable and counterpart positions without changing student balances or earlier journals. Unjournaled current rows are not accepted as historical evidence. No earlier actor, journal, mapping or opening balance is manufactured.

External GL exports, independent bank settlement and revenue-recognition schedules are outside this student-account writer. [Institutional aid awards](institutional-financial-aid.md) and [processor reconciliation](processor-reconciliation.md) use their own reviewed workflows. [Service-fee accounting](service-fee-accounting.md) supports prospective receipt/recognition/refund journals and reviewed actual processor costs; earlier unmapped fees need explicit opening-position handling. It adds no operational/workforce reports or student notification category.

Selected qualification covers fictional SQLite workflows, actual framework/HTTP providers, CSRF/private/no-debug responses, five-dialect schema compilation, browser reflow/accessibility and the additive installed PostgreSQL migration. It is not a claim of full native business-write, production load, recovery or independent accessibility certification.

[Payment plans](payment-plans.md) retain separate installment decisions and owner-request outcomes in the same protected journal. They do not post account entries or General Ledger journals; existing charge/payment/credit accounting remains authoritative.

## Recover owner account reads

From an account’s **Payment activity**, choose **View account statement** to
read its current balance and posted entries. **Back to payment activity**
reloads the same page and restores focus to the statement button, including
when you were looking at older receipts.

When an online checkout has a matching posted payment, **View posted payment in statement** opens the current statement and focuses the exact payment entry. Returning reloads the original activity page and focuses that payment’s action if it is still available.

In the staff account drawer, a refund review must match the entered total, payment references and shares. If the review returns different allocations, the confirmation stays unavailable and the draft stays in place for another review.

On **View statement**, a payment with recorded refunds shows **Current refunds linked to this receipt**. The payment detail opened from an individual refund shows both that refund’s share and the current total. The total follows the receipt through recorded payment corrections. A tuition or withdrawal credit affects the account balance and appears separately from a cash refund.

For example, a $15 refund can allocate $5 to one payment and $10 to another. If a later $3 refund uses the first payment, the original allocation still shows $5 and the current linked total shows $8. The statement requires distinct payment references and positive shares that add up to the recorded refund.

**Student portal → Student accounts** now mounts its account overview before requesting the private owner context. First-load and later refresh failures offer **Retry account overview**. **Refresh balances and accounts** obtains current owned membership and authoritative balances; removed accounts leave no usable retained action. Invoices load independently after that context is verified, so an invoice-list failure does not hide account actions. Balances remain separate by account and currency. Zero is a current balance, and a negative balance remains an account credit requiring separate cash-refund review.

**View statement** opens its dialog with loading feedback before reading the selected account. A temporary failure offers **Retry account statement** for that exact account. Successful keyboard retries focus the recovered table region; narrow screens scroll the table locally. Retained registration quantities/rates, charge-source descriptions, reversed postings, linked refund references and charge-credit deductions remain visible. The displayed balance comes from the authoritative account; the browser does not derive it by adding rows.

Select a refund's **For payment** reference to compare that original payment with the total refund and the portion linked to it. Both entries show whether they were posted or reversed. **Back to account statement** returns keyboard focus to the same reference. If the payment cannot be matched in the statement, the reference remains visible without a link. This view uses only the authorized statement already open and does not confirm bank settlement.

**Pay bill** first reads that same account's current statement, then checks payment methods, pending collection and available amount. A temporary failure offers **Retry payment options**, repeating those reads for the same account. The existing reviewed checkout flow receives the freshly read balance and the separate server-provided availability. Zero availability and pending bank reservations do not become a new payment offer. A returned checkout URL does not prove payment; verified capture and ledger posting remain separate. These reads cannot promise that an amount stays unchanged before checkout, whose authoritative checks still apply.

Closed/replaced dialogs, hidden/detached workspaces and page exit suppress earlier replies. Repeated retained clicks cannot open a second reader, and a late payment-options reply cannot replace a later statement or create a checkout form. Active private confirmation recovery blocks overview refresh until resolved. Authorization refusal or mismatched/malformed account, currency, monetary or membership data clears the balances, invoice context, actions, reader contents and account-specific title. Expired sessions use the existing sign-in redirect. Explicit overview refresh obtains current access again; clearing a view changes no recorded financial fact.

The account overview uses a narrow private GET at `/portal/api/accounts/context/`, returning only owned student IDs, current account identity/term/currency/balance and a fresh checkout identity. It omits unrelated profile, contact, admissions, news and transcript-request data. Each protected account must match its projected student, term and currency; explicit canonical ownership checks apply even to a signed-in Finance staff member. Final person/account/student and signed-in-account checks run inside its transaction. The statement service also uses a transaction and rechecks account/student ownership and the signed-in account before returning. Its owner response contains posting identity/type/amount/currency/reversal state, the retained source label, the registration price explanation and linked refund references. Nested price/refund fields are explicitly selected. Internal checkout origins, provider/capture metadata, accounting/correction internals and unrelated identifiers remain in their protected records. This narrows the alpha response contract; it does not convert financial history, alter a writer or change original receipts, balances, event shapes or schema.

The [connected account-read completion evidence](student-browser-qualification.md#student-account-reads-and-payment-access-completion-bundle) includes genuine charged registration, reviewed checkout, injected external capture/mail providers, actual financial workers, later reviewed charges, original retries and an actual refused outsider read. Live provider settlement, wider financial policy/reconciliation, larger institutional populations, retention and independent acceptance remain open. Pell remains separate.
