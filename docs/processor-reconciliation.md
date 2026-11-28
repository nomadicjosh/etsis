# Processor costs, credits and bank payout reconciliation

Open **Student accounts → Processor reconciliation**. The same tool is available from **General ledger**, **Chart of accounts**, and their record drawers. It connects a provider item to an explicit, reviewed accounting decision without changing the original student or service-fee payment.

This workflow supports individual Stripe card-payment fees, supported standalone processor fees/credits and paid bank payouts. It does not initiate a payment, refund or payout. Stripe exposes gross amount, fee and net movement separately in its [balance-transaction API](https://docs.stripe.com/api/balance_transactions/retrieve). A payout has its own [provider record and balance-transaction reference](https://docs.stripe.com/api/payouts/retrieve).

## Prepare access and accounting

1. Publish the currency's [accounting controls](student-ledger-accounting.md) and open the intended accounting period. Prepare classified **Asset** accounts for processor clearing and the bank, plus an **Expense** account for processing costs. Student receivables cannot be selected for these effects.
2. Configure a [named Stripe connection](payment-gateways.md). Its key needs permission to read its own merchant, balance transactions, charges/payment intents and payouts. Keep credentials in that connection; do not enter them in a reconciliation form.
3. Give the operator **all three** duties: `sis:payments:reconcile`, `sis:finance:ledger` and `sis:finance:read`. Migration creates the reconciliation permission definition and its self-implication, without granting it to a role or person. Configuration authority alone does not authorize reconciliation. No student/portal reconciliation endpoint is added.
4. Review earlier manually recorded costs and opening positions. An item already represented by an active manual journal must not be posted again here. This workflow cannot infer missing historical accounting or automatically match arbitrary earlier manual entries.

A disabled connection or the new-checkout deployment switch does not abandon earlier money; a usable credential for the same merchant/mode/currency can still inspect its items. Test-mode reconciliation is accepted only in installations that allow test payments. Nothing relabels a test decision as live money.

## Inspect one provider item

Choose **Inspect a provider item**, select the named connection, choose **Balance transaction** (`txn_…`) or **Bank payout** (`po_…`), and enter its exact provider reference. Choose **Inspect provider item**.

The server verifies the connection's merchant, retrieves only the requested resource and retains a minimized snapshot for review. It does not enumerate an entire provider account or request a bank operation. Provider requests have ten-second request and three-second connection limits; no further lookup starts after a twenty-second lookup budget. An in-flight lookup can extend that budget. Requests run outside database transactions.

The review shows provider dates in UTC, currency, gross amount, fee and net balance movement. Payment fees additionally require a genuine, already posted SIS capture with the same payment intent, actual received amount, merchant, mode and currency. A payment identifier supplied in provider metadata alone is insufficient. Its original captured receipt supplies the clearing asset, even after today's connection asset changes.

For a bank payout, the provider must currently report a paid payout to a bank account, with a matching payout/balance-transaction relationship and amounts. It must have no recorded failure/reversal reference. The operator must still match the actual bank entry. A provider's paid status is not an independent bank-statement match.

Stripe distinguishes automatic payout membership from manual payouts, for which it cannot identify the individual transactions included. This screen records the reviewed bank movement; it does not allocate a payout to individual students or claim that all merchant activity has been reconciled. See [Stripe's payout reconciliation guidance](https://docs.stripe.com/payouts/reconciliation).

## Review and confirm the accounting effects

1. For a payment fee, review its original clearing asset and select the classified expense account. For a standalone fee/credit or payout, deliberately select the applicable clearing asset. A connection's current asset is only a starting choice for those items.
2. For a payout, select a different classified bank asset and enter the **Matched bank entry reference**. Match that entry before confirming. Select an expense account as well if the payout itself has a nonzero provider fee.
3. Choose an explicit accounting date in an open period, no later than today, and enter a reason. Provider transaction dates remain separate retained facts; choosing an accounting date does not rewrite them.
4. Check **I verified that this provider item has no other active accounting entry.** This is especially important for earlier manual postings outside this workflow.
5. Choose **Review reconciliation**. Inspect the accounts, dates, reference, exact debit/credit lines and reason, then **Confirm reconciliation**. Changing a field clears the pending confirmation. A changed source, connection, chart selection or accounting publication requires fresh review; the ordinary draft remains available.

| Actual item | New debit | New credit | Original receipt |
| --- | --- | --- | --- |
| USD 100 card receipt with a USD 3 fee | Expense: 3 | Original clearing: 3 | Remains 100 |
| USD 1 standalone fee credit | Clearing: 1 | Expense: 1 | Unchanged |
| USD 97 bank payout without an additional fee | Matched bank: 97 | Selected clearing: 97 | Unchanged |

A payment fee of zero creates an accepted source check without a money journal. Embedded fees and supported standalone fee movements use their actual signed amounts; no estimated percentage is applied. Processing costs never become student charges or reduce the student's gross payment. Application/transcript fee assessments, receipts and recognition remain separate, unchanged facts.

The source is rechecked with the provider before a new reconciliation is accepted, and local sources, current duties, expected version, connection revision and accounting period are checked again in the transaction. The shared finance lock, original operation receipt and required audit protect the source decision and balanced journal together. A failed check commits neither side. Reviews last twenty minutes and are bound to their operator.

A balance transaction is identified once by provider, merchant, live/test mode and transaction reference, across named connections. Entering a payout ID or that payout's balance-transaction ID reaches the same source. Re-inspecting an already active reconciliation opens its record instead of creating another posting. A successful confirmation retried after a lost reply returns its original result, including after review expiry or later corrections, with current duties checked again.

## Inspect journals and correct a reconciliation

The record shows its accepted provider facts and exact journal lines. **Open reconciliation journal** opens the ordinary protected journal; **Back to reconciliation** returns. The journal also offers **View reconciliation** to an operator with the required reconciliation duty. It cannot be reversed independently through the manual journal action.

Use **Reconciliation actions → Offset this reconciliation** to correct a mistaken reconciliation. Choose an open accounting date, give a reason, review the opposite debit/credit lines and confirm. This posts an offset while preserving the original source decision, journal, bank reference and accounting date. It does not ask the provider or bank to return money. A later open period can carry the offset without rewriting an earlier closed period.

After an offset, **Review a replacement reconciliation** starts a fresh inspection and review of the same source. Only one active recognition is permitted. A replacement can select the correct accounts while retaining the same verified provider amounts. The record keeps earlier decisions and links to their original journals. At most 64 alternating reconciliation/offset decisions are accepted for one source; history reads share a bounded 64-event/one-MiB/1.5-second allowance. This is an operational bound, not a policy for deleting financial history.

The existing period-verification workflow authenticates each new journal against its genuine settlement decision, original accounting publication, period and exact lines. Settlement journals have no student-receivable effect. Posting, offsets and replacement retain independent original confirmation receipts.

## Storage, privacy and current boundary

Migration `20261128000006_CreateSisProcessorSettlements.php` adds one ULID header table plus the permission definition/self-implication. Headers contain only routing/state/version/event/hash and journal references. Accepted provider/accounting facts, reasons, original actors, corrections and operation receipts use `processor_settlement` streams in the existing protected `sis_history_events`; there is no second authoritative journal or historical backfill.

Credential, bank-account/card details, contact information and raw upstream bodies are omitted from the retained snapshot and browser responses. Review proofs remain encrypted and in page memory. Staff responses are private/no-store, suppress debug collectors, and retain framework CSRF for mutations. Provider exception details are discarded. No report, notification category, import job, scheduled provider feed or role grant is created.

This delivery covers exact item lookups and deliberate accounting review. It is not a bulk statement importer, automatic payout-membership reconciliation or complete provider account statement. Bulk ingestion/matching, association with earlier manual journals, refund/dispute and failed-payout adjustments, unsupported balance types, currency conversion, other providers and live institutional acceptance remain roadmap work. In particular, unsupported refund/dispute/reserve/transfer entries are refused rather than guessed into income, expenses or student payments. Any later bulk import must use the existing server background-import workflow and completion notice.

Automated qualification uses fictional source records and injected official SDK transport, with no real provider request or institutional money. Perform independent provider test-mode, banking, reconciliation and load/security acceptance before live use. Earlier unmapped service-fee quotes and missing opening positions keep their explicit historical boundaries; current expense recognition does not make those earlier books complete.
