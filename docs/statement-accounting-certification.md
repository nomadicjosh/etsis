# Whole-statement accounting certification

Finance staff can certify the accounting for a complete, supported automatic payout inventory. The certification retains every normalized inventory entry, its exact accepted reconciliation and journal reference, the matched bank payout, the actual review date and a private reason. It closes **completed server inventory → all-source accounting review → certification → source-change detection → reasoned reopening and recertification**.

This is an accounting observation about one payout. Certification and reopening post no charges, payments, fees, journals or refunds. They do not certify an entire processor account, perform an independent bank feed match or make an unsupported item eligible. Existing [individual processor reconciliation](processor-reconciliation.md) remains the workflow for actually recording costs and bank payouts.

## Complete the sources first

[Combined manual-journal allocations](manual-processor-journals.md#allocate-a-combined-manual-journal)
can account for multiple items without duplicate money. Every signed journal amount must be
allocated before certification. The saved source also pins the shared allocation version/hash,
so another item’s release or replacement requires review of the earlier certification.

1. Open **Student accounts → Processor reconciliation → Automatic payout statements**. Queue the server retrieval and wait for its completion notification. Existing two-pass retrieval checks the inventory and net payout amount; it does not certify accounting.
2. Resolve every entry through **Inspect a provider item** and the normal reviewed accounting workflow. Use [manual-journal association](manual-processor-journals.md) where an exact earlier posting already exists. Even a zero-fee payment needs its accepted reconciliation. No amount is assumed to be accounted for merely because it appears on a page.
3. Complete the separate **Bank payout reconciliation**, using actual bank evidence and the correct clearing and bank assets. All statement entries must use the same clearing asset as the payout. Amounts, currency, provider, merchant, mode, transaction identity, dates and original source identities must agree.
4. Open **View statement certification → Certify complete statement accounting**. Give a concise private reason and confirm the complete review, including possible earlier manual entries. Choose **Review statement accounting decision**, inspect the whole-inventory count and payout total, then confirm.

The server reads **every** entry, including those outside the current twenty-row display page. It verifies the accepted settlement histories and actual protected journal postings, their exact lines, dates, currency and settlement-source links. A reversed required journal blocks certification. Known supported entries are charges and the existing provider-fee types. Refunds, disputes, failed payouts, converted currency, unmatched/offset/different sources, duplicated entries, incompatible clearing assets, incomplete inventories and inconsistent totals block the entire decision. There is no partial certification.

The complete-review attestation records staff responsibility; it does not inspect external bank documents or discover every earlier manually posted journal. Use the [manual-journal association workflow](manual-processor-journals.md) for an exact whole posting or explicitly allocated slices of a combined journal. Recorded opposing debit/credit lines are verified as independent capacities; the whole shared journal, including supported items outside this payout, must be allocated. Unknown earlier accounting and multi-item reconciliation against net-only postings still require separate work. Do not enter bank account numbers, card data or documents into the reason.

## Changes, reopening and original facts

The saved certification shows the actual date, entry count, payout total and retained history. Its paged entry links open the original reconciliation records with a contextual return button. A payout reconciliation also offers **View statement certification**, so an accepted certification remains accessible after its disposable working inventory has been removed.

Later reconciliation offsets/replacements or journal reversals flag **Accounting sources changed**. Opening a certification does not overwrite its original sources or append a domain event. Use **Reopen statement accounting review** with a fresh reasoned review, resolve the sources through their existing workflows, and certify the complete current working inventory again. Reopening changes the certification status; it does not reverse a journal or undo an earlier financial decision.

Earlier certifications, reasons and reopenings remain separate historical facts. Expand the retained history and choose **View retained certification** to inspect an earlier certificate’s paged sources, even after reopening. Historical views identify the earlier revision and provide **Back to current certification**; they offer no decision controls. The exact original operation can be retried after review expiry, later reopening or working-inventory removal without duplicating events or restoring an old status. Current permissions and original actor/intent still apply. Changing the draft invalidates its review; changed sources, an expired review or failed final audit prevent acceptance. A stale response preserves the draft, while access loss clears private fields.

## Access, history and bounded execution

Existing `sis:payments:reconcile`, `sis:finance:read` and `sis:finance:ledger` duties protect certification reads and reopenings. Fresh certification also requires `sis:import:manage` and ownership of the completed working inventory. No role receives new authority automatically. Private staff routes retain CSRF for mutations, no-store responses and debug suppression; portal owners cannot access them. There is no report, notification category, credential copy or private browser persistence.

`StatementCertification` / `StatementCertificationWasRecorded` use a deterministic stream identity for provider, merchant, live/test mode, currency and payout. These typed streams share the existing protected `sis_history_events`, expected-version stream heads and idempotency receipts. They require no new table, migration, separate history store or inferred earlier certification. Acceptance locks actual role state and finance control, uses source-bound twenty-minute review proofs and required audits, and checks sources, authority, stream position and expiry again before committing atomically.

Working inventories retain the existing 5,000-entry limit. A certification snapshot is bounded to 512 KiB, below the protected event envelope limit. Source verification shares at most 1,000 pages, 10,000 events, 8 MiB and three seconds per pass; long or large source histories can reach that limit before 5,000 entries. Certification history retains at most 64 decisions with an 8 MiB/two-second replay allowance and conservative 7,000,000-byte pre-append limit. Limits stop the whole review visibly; the system never certifies a subset or omits older entries to fit. Larger-history/background certification qualification remains future work.

## Provider and institutional qualification

Stripe's [balance-transactions API](https://docs.stripe.com/api/balance_transactions/list) restricts the payout filter to automatic payouts. Its [payout reconciliation guidance](https://docs.stripe.com/reports/payout-reconciliation) distinguishes a settled batch from full balance reconciliation and from actual bank receipt. Those official sources were reviewed November 28, 2026; this feature adds no new provider request or report import.

Automated qualification uses fictional sources and injected provider transports. [Combined manual-journal allocations](manual-processor-journals.md#allocate-a-combined-manual-journal) are included through their explicit source-verification workflow. Refunds/disputes/failed-payout and unsupported balance adjustments, additional providers, larger histories, real provider test environments, independent banking and institution-led acceptance remain open in the [roadmap](development-roadmap.md). A saved certification does not enable live collection or bypass those boundaries.
