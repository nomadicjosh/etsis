# Associate an earlier processor journal

Finance staff can associate a supported provider item with a manual journal already posted in etSIS. This completes **inspect provider item → select exact earlier journal → reviewed association → original-journal navigation → reasoned unlink/replacement**, including the connected [whole-statement accounting certification](statement-accounting-certification.md).

The association records which existing accounting belongs to the item. It creates no journal, charge, payment, refund or GL movement. The original journal remains the financial fact, with its original date, author and accounting configuration.

## Review an earlier journal

1. Open **Student accounts → Processor reconciliation → Inspect provider item**, or inspect an entry from a completed automatic payout inventory. Use the authenticated provider lookup normally.
2. Select the expected clearing, expense and, for a payout, bank accounts. A captured student/service-fee payment retains its original clearing account; selecting another account cannot redirect the receipt.
3. Set **Accounting treatment → Associate an earlier manual journal**. Choose **Earlier manual journal** by its reference and original date. **More recorded journals** loads another bounded page. Unavailable entries remain visibly disabled.
4. The original journal date becomes read-only. The complete journal must match the provider item's currency and exact expected account amounts. For a payout, retain the actual bank evidence reference as in the normal payout workflow.
5. Confirm **I verified this exact earlier journal accounts for this provider item and has no other active association**, enter a private reason, then choose **Review reconciliation**. Inspect **Proposed journal association** and **Original journal amounts already posted** before confirming.

The picker and confirmation authenticate the original protected journal and its routing header. Eligibility requires a genuine manual posting with known retained accounting configuration and its actual published period. A reversed journal, an automatic student/service-fee/processor journal, an unknown earlier accounting basis, different currency/date/lines, extra lines or a journal claimed by another active item cannot be associated. Zero-cost payment verification creates no journal and offers no association.

The whole-journal treatment requires one exact journal for one item. Use the explicit allocation treatment below for a combined journal. Neither treatment infers a posting from a balance or converts unknown legacy history into a publication. A positive provider fee and a provider credit require their actual signed amounts; matching an absolute total is insufficient.

## Allocate a combined manual journal

Choose **Accounting treatment → Allocate part of an earlier manual journal** when one recorded
journal covers several supported provider items. Each item still goes through authenticated
inspection, exact account selection, review and confirmation. No automatic amount splitting or
new financial posting occurs.

1. Select the combined journal. **Manual journal allocations** displays its active allocation
   count and remaining signed amounts by account. The original date stays read-only.
2. Select the exact clearing, expense and, when applicable, bank accounts for this provider item.
   A captured payment keeps its original clearing assignment. Confirm that this item belongs to
   the combined journal and its amounts have not already been assigned.
3. Review **Amounts assigned to this provider item**, the original journal reference/date and
   the reason. Confirm the reconciliation. The accepted record shows the new remaining amounts
   and provides contextual links to its other active allocations.
4. Repeat with another item after a fresh inspection/review. A review made before another
   allocation or release must be refreshed; it cannot silently claim a different journal state.

For example, a journal may debit processing expense 5.00 and credit processor clearing 5.00.
Allocating an authenticated 2.00 cost leaves 3.00 on each side. A second 3.00 cost completes the
journal. A combined fee-and-bank-payout journal can similarly allocate the fee and the bank
movement separately while retaining the original gross student receipt.

Each allocation must balance and fit the remaining recorded debit or credit amount on every selected account.
Positive costs cannot consume negative credit capacity. Recorded opposing debit/credit lines on
the same account are tracked independently, as described below. Same-sign repeated journal lines
may be combined for capacity checks, without rewriting their original lines. Unknown accounting history,
unrelated accounts/currencies, reversed journals, zero-cost items and over-allocation fail closed.
Supported source types remain captured-payment costs, signed standalone provider costs/credits
and verified bank payouts; allocation does not enable refunds, disputes or failed-payout handling.

**Remove journal association** releases only the selected item's allocation. Other active
allocations and the original money remain. Its original period can stay closed. A fresh replacement
must be inspected and reviewed separately; accepted earlier retries never restore released state.
Earlier exclusive whole-journal associations retain their original event/reference shape and can
be released before making new allocations. No earlier allocation is invented or backfilled.

Whole-statement certification requires the entire shared journal to be allocated, including
amounts assigned to other items. It verifies active counterpart settlement facts and retains the
shared allocation version/hash. Releasing or replacing another allocation makes an earlier
certification require review even when this item's own amounts remain unchanged. Reopen and
recertify through the existing workflow; do not edit the saved certification.

The existing 64-decision per-journal history limit remains. A fresh claim reserves space for all
active claims to be released, rather than exhausting that limit with unreleasable allocations.
Picks, proofs, current counterparts and final source checks share bounded history budgets;
incomplete or corrupt evidence never supplies available capacity or partial certification.

Stripe's [balance-transaction documentation](https://docs.stripe.com/reports/balance-transaction-types)
identifies the distinct source activities, while its
[payout reconciliation guide](https://docs.stripe.com/reports/payout-reconciliation) distinguishes
payout activity from actual bank arrival. The SIS allocation rules above are explicit application
controls, not provider-generated accounting or proof of bank receipt. Provider source guidance reviewed December 3, 2026.

### Opposing recorded debit and credit lines

When a genuine earlier manual journal contains both debit and credit lines for the same account,
the allocator keeps separate remaining amounts for each side. **Unallocated journal amounts**
shows one account row with independent Debit and Credit columns. Each supported provider item
still requires its own exact authenticated source, account selection, attestation and confirmation.

For example, suppose the original journal records expense debit 7.00, expense credit 2.00,
clearing credit 7.00 and clearing debit 2.00. The 7.00 cost can consume the recorded expense debit
and clearing credit; the 2.00 provider credit consumes the expense credit and clearing debit.
Either item can be allocated first. After only the cost is allocated, 2.00 remains in each
opposing column. The journal is fully allocated only after both verified items are accepted.

A zero net balance does not establish full allocation. Equal recorded debits and credits remain
unallocated until their actual sides are claimed. Releasing one item restores only its originally
claimed amounts; another item's allocation and the original journal remain intact. Earlier accepted
retries never restore a released allocation. A changed allocation cycle requires fresh review,
even when the other item uses an opposing side.

This workflow uses the gross lines actually recorded in the original protected journal. If the
journal records only net expense debit 5.00 and net clearing credit 5.00, it does not provide a
recorded 7.00 debit and 2.00 credit. The current individual-item allocator cannot consume those
larger opposing items from that net-only posting. A future explicit multi-item net reconciliation
must preserve the original posting and independently verify every component; it remains open work.

Whole-statement certification verifies all active allocations sharing the manual journal, including
a supported credit associated with an item outside the selected payout inventory. Every recorded
side must be fully allocated. A later release changes the shared source check and requires reopening
and recertification. Original single-sided journal summaries and their captured certification hashes
retain their meaning. The extension changes neither retained event fields nor monetary postings.

## Original facts, corrections and replacements

The accepted reconciliation displays **Earlier journal associated** and links to the original journal. **Back to reconciliation** returns to its source record. Earlier revisions retain their original journal references. Changing the draft invalidates its review; changed sources, a new claim, an expired review or lost authority prevent fresh acceptance. A stale response preserves the draft; access loss clears private fields.

Use **More → Remove journal association** when the link was mistaken. Review the reason and original journal date before confirming. The original journal and its money effects remain intact. Unlinking also works when its original accounting period has closed; it neither reopens that period nor changes its movement totals. The association/unlink is recorded on the actual acceptance date, while the original journal date remains a retained source fact.

After unlinking, inspect and deliberately review the correct replacement. The released journal may be associated again through a fresh review. An old review cannot claim a later released cycle. If the original manual accounting itself is wrong, use the authorized journal correction workflow separately; removing a link does not correct money. A later manual-journal reversal flags the active association for review and prevents it from supplying current statement certification. It remains possible to unlink the historical association after that reversal.

Accepted original retries keep their original receipts after expiry or later changes, without another provider call, event or restoration of old state. Current duties still apply.

## Whole-statement review

[Statement accounting certification](statement-accounting-certification.md) recognizes both normal settlement journals and these explicitly associated manual journals. It verifies the original posting, exact lines, current active allocation and source versions. A later unlink or reversal makes an earlier certification require review; the saved certification and original journal remain historical facts. Resolve the accounting and use the existing reopening/recertification workflow rather than silently replacing the saved sources.

## Access, history and limits

Existing `sis:payments:reconcile`, `sis:finance:ledger` and `sis:finance:read` duties protect the picker, source reads, review, association, unlink and accepted retries. Actual signed-in identity and current SQL grants are rechecked. No roles receive new permissions. The staff-only routes retain framework CSRF for mutations, private/no-store responses and debug suppression. References, private reasons and review tokens stay out of browser storage and queued jobs.

A genuine `existing_journal` source reference extends new `ProcessorSettlementWasRecorded` decisions only. Earlier settlements retain their original shape and behavior. `ProcessorJournalLink` / `ProcessorJournalLinkWasRecorded` record signed allocation/release facts (including earlier exclusive claims) in the same protected `sis_history_events`. Each journal has a deterministic typed association stream addressed by its existing ULID; no new table, migration, competing event store, compatibility wrapper or historical backfill is required.

Association and source decisions commit atomically with finance/role locks, expected versions, original-operation receipts and required audits. Their original journal event, association cycle, settlement identity, actor, reason and operation must agree. A final authority, expiry, journal/source or audit failure rolls both streams back. Unlinking preserves the same original journal rather than emitting an offset journal. Ordinary financial posting and its existing period controls remain separate paths.

Journal candidates use twenty-row keyset pages. Selected association histories retain at most 64 claim/release decisions, with bounded replay and a 256 KiB/1.5-second default allowance. Journal/configuration inspection and statement qualification share the existing bounded source budgets. Large histories fail visibly rather than presenting a journal as available or certifying partial accounting. Independent provider/bank/institutional acceptance, opposing-sign netted allocations, unsupported refunds/disputes/failed payouts and other processors remain open in the [roadmap](development-roadmap.md).
