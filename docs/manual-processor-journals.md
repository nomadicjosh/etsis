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

This workflow supports one exact manual journal for one provider item. It does not split a combined journal across several transactions, infer an earlier journal from a current balance or convert unknown legacy history into a publication. Review those cases through institutional reconciliation and the remaining conversion/adjustment workflows. A positive provider fee and a provider credit require their actual signed amounts; matching an absolute total is insufficient.

## Original facts, corrections and replacements

The accepted reconciliation displays **Earlier journal associated** and links to the original journal. **Back to reconciliation** returns to its source record. Earlier revisions retain their original journal references. Changing the draft invalidates its review; changed sources, a new claim, an expired review or lost authority prevent fresh acceptance. A stale response preserves the draft; access loss clears private fields.

Use **More → Remove journal association** when the link was mistaken. Review the reason and original journal date before confirming. The original journal and its money effects remain intact. Unlinking also works when its original accounting period has closed; it neither reopens that period nor changes its movement totals. The association/unlink is recorded on the actual acceptance date, while the original journal date remains a retained source fact.

After unlinking, inspect and deliberately review the correct replacement. The released journal may be associated again through a fresh review. An old review cannot claim a later released cycle. If the original manual accounting itself is wrong, use the authorized journal correction workflow separately; removing a link does not correct money. A later manual-journal reversal flags the active association for review and prevents it from supplying current statement certification. It remains possible to unlink the historical association after that reversal.

Accepted original retries keep their original receipts after expiry or later changes, without another provider call, event or restoration of old state. Current duties still apply.

## Whole-statement review

[Statement accounting certification](statement-accounting-certification.md) recognizes both normal settlement journals and these explicitly associated manual journals. It verifies the original posting, exact lines, current exclusive association and source versions. A later unlink or reversal makes an earlier certification require review; the saved certification and original journal remain historical facts. Resolve the accounting and use the existing reopening/recertification workflow rather than silently replacing the saved sources.

## Access, history and limits

Existing `sis:payments:reconcile`, `sis:finance:ledger` and `sis:finance:read` duties protect the picker, source reads, review, association, unlink and accepted retries. Actual signed-in identity and current SQL grants are rechecked. No roles receive new permissions. The staff-only routes retain framework CSRF for mutations, private/no-store responses and debug suppression. References, private reasons and review tokens stay out of browser storage and queued jobs.

A genuine `existing_journal` source reference extends new `ProcessorSettlementWasRecorded` decisions only. Earlier settlements retain their original shape and behavior. `ProcessorJournalLink` / `ProcessorJournalLinkWasRecorded` record exclusive claim/release facts in the same protected `sis_history_events`. Each journal has a deterministic typed association stream addressed by its existing ULID; no new table, migration, competing event store, compatibility wrapper or historical backfill is required.

Association and source decisions commit atomically with finance/role locks, expected versions, original-operation receipts and required audits. Their original journal event, association cycle, settlement identity, actor, reason and operation must agree. A final authority, expiry, journal/source or audit failure rolls both streams back. Unlinking preserves the same original journal rather than emitting an offset journal. Ordinary financial posting and its existing period controls remain separate paths.

Journal candidates use twenty-row keyset pages. Selected association histories retain at most 64 claim/release decisions, with bounded replay and a 256 KiB/1.5-second default allowance. Journal/configuration inspection and statement qualification share the existing bounded source budgets. Large histories fail visibly rather than presenting a journal as available or certifying partial accounting. Independent provider/bank/institutional acceptance, grouped manual allocations, unsupported refunds/disputes/failed payouts and other processors remain open in the [roadmap](development-roadmap.md).
