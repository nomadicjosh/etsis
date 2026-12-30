# Bring existing student balances into accounting

Open **Student accounts → Accounting controls → Opening-position conversion**. This connects existing recorded student-account balances to a newly configured general-ledger receivable control account. It leaves the original charges, payments, credits, account balances and earlier journals intact.

Use ordinary **Review mapping setup** for a currency with no financial records. Opening conversion is for a currency that already has student accounts or journals but has no student-account accounting mapping. Qualification of unknown earlier records remains separate work.

**Balances from another system.** Bring a former system's balances in first with [Import opening balances](catalog-imports.md#import-opening-balances). Each verified balance is one recorded entry, **Balance brought forward**, on the student account, so it is an ordinary existing balance here: the conversion picks it up with the rest. Imported balances still unverified are not on any account and are left out. While a conversion is in progress, opening balance imports and verification are refused for that currency. Once accounting is active, verification posts each balance's journal directly against the opening balance account chosen at import, and no conversion is needed for it.

## Prepare the cutover

An officer needs all three current duties: `sis:finance:ledger`, `sis:finance:read` and `sis:finance:close`. Existing permissions are reused; this feature grants no additional access.

Before starting:

1. Independently reconcile the existing student accounts with the institution's earlier ledger and approved source worksheet. Include every account in the selected currency, including inactive students, completed terms, credit balances and zero balances.
2. Record the **total amounts owed** and **total credit balances** separately. Equal net totals do not prove that the two populations agree. Enter currency amounts without thousands separators; the system preserves exact minor units, including large totals.
3. Prepare the opening counterpart in **Chart of accounts**. It must be a classified asset or equity account in this currency. The finance office determines whether an earlier receivable or an approved opening clearing/equity account is appropriate. The conversion does not choose recognition policies or reconcile an external general ledger automatically.
4. Choose the new receivable control code/title and the default charge, payment and refund counterparts. These selections establish the explicitly reviewed basis for converted entries without a retained counterpart. An existing explicit receipt, invoice or aid counterpart takes precedence and remains bound to its original source. Review that treatment with the finance office.
5. Choose the accounting timezone, today's opening date, and an inclusive first accounting period containing that date. Starting confirmation checks the date again, so an unfinished review crossing midnight needs another review.
6. Record the approved worksheet reference and reason, attest to the independent review, inspect the complete proposal and confirm.

Missing protected account or journal history, or a missing/outdated balance checkpoint, blocks setup before the currency is paused. Full account/entry verification also occurs when reviewing each page. Do not manufacture earlier transactions from current-state rows to get past a verification failure; use the institution's controlled qualification and recovery process.

## What starting confirmation does

Confirmation retains the reviewed mapping in **Conversion in progress**, creates the receivable control account and opens the first period atomically. New monetary postings, new accounts and new payment reservations in this currency pause until conversion is completed. Registration, invoicing and other work with a financial effect cannot partly commit against the paused currency.

Private record reads and other currencies remain available. Actual provider observations and receipt-detail updates can still be retained, so received funds are not discarded while ledger posting waits. This conversion neither contacts a payment provider nor transfers cash. A pending verified payment can finish its ordinary posting after activation.

Starting is a deliberate accounting cutover. The published decisions and accepted opening journals cannot be deleted or silently canceled. Resolve verification issues and finish the conversion; do not remove routing rows or reset the mapping in SQL.

## Review the existing accounts in pages

Choose **Review next accounts**, select a maximum of one, five, ten or twenty accounts, and enter a reason. The server reconstructs the actual protected account histories and compares their identity, balance and posting projections. A changed source invalidates the unaccepted review. Missing, damaged or unsupported evidence is a stop for review, never a zero balance.

Inspect the current student/term labels, verified account versions and recorded balances. Confirming the page:

- retains a genuine opening-position decision for each account;
- posts a balanced opening journal for each nonzero position;
- retains zero positions without inventing a money journal;
- advances the conversion's count, separate debit/credit totals and verification fingerprint; and
- leaves every original student-account entry and balance unchanged.

For an amount owed, the opening journal debits the new receivable control and credits the reviewed opening counterpart. A credit balance reverses those signs. The journal establishes the conversion position; it does not recreate an earlier payment or tuition charge. An opening entry on the student's own statement would double count the balance, so no such student posting is added.

Each page is atomic. A journal, source, permission or mandatory-audit failure rolls back the whole page. Repeating an accepted instruction returns its original result without another journal. Saved progress is on the server, so another authorized officer can resume by reviewing the next page. Unaccepted reviews belong to their original officer and expire after twenty minutes; private drafts and proofs are not stored in browser storage.

The browser checks that the returned review matches the requested conversion action and currency. If a confirmation response cannot be verified against that review, retry the same confirmation to recover its result while the original entries remain locked.

Choose a smaller page when a long history exceeds the verification allowance. If one account still cannot be verified, stop for controlled history/recovery qualification rather than increasing limits or rewriting its sources.

## Correct a source worksheet total

If a transcription or reconciliation review changes the independently approved gross totals, choose **Review revised source totals**, provide both totals, the new worksheet reference, attestation and reason, then review and confirm. This retains a new decision. Earlier publications, accepted page references and journals remain unchanged.

Changing a total does not repair a student balance or change the accepted opening journals. Resolve actual account discrepancies through verified source/recovery procedures. Activation requires the accepted account count and both gross totals to match the reviewed source population.

## Reconcile and activate

After every account is processed:

1. Choose **Reconcile opening period**.
2. Review the actual opening journals. Use **Verify next entries** until the complete period is verified; a partial page cannot authorize activation.
3. Choose **Review accounting activation**, record a reason, inspect the proposal and confirm.
4. Check **Completed and active**. New monetary work can now use the [ordinary accounting controls](student-ledger-accounting.md). Open another accounting period if today's date is no longer covered by the first period.

Activation rechecks the current currency/population, count, separate gross totals, complete period proof, receivable movement, current duties and review expiry. A changed or incomplete review cannot activate the mapping. Original accepted retries remain stable after later decisions or expiry, subject to current authorization.

The opening period verifies the journals recorded under this accounting control. Earlier manual journals retain their original facts and are not retroactively assigned to the new period merely because their dates fall within it. Independent reconciliation of those earlier balances remains part of the cutover preparation.

## Inspect accepted positions and later corrections

**Recorded opening positions** shows twenty accepted positions per page, with their original balances, account versions, dates, source worksheet references and opening counterparts. Student names and term labels identify current records. **Open student account** and **View journal** return to this list through the contextual Back control. Zero positions have no journal link.

In the page review or recorded positions, staff with separate student-read access can choose **Check directory privacy** for one account. The current notice must match the verified student and account. Changing pages or opening an account or journal clears the previous notice.

Later credits, reversals and monetary corrections to converted active entries use their retained, explicitly reviewed correction basis. Changing the future default charge or payment mapping cannot remap those converted entries. Ordinary new transactions use the applicable current mapping. Earlier journals and original student transactions are preserved throughout.

## Operator and qualification notes

All financial facts remain in the existing protected event store. `ledger_opening` streams retain genuine conversion decisions and their actual account/source versions; the new routing table contains references, not a second balance ledger. Earlier histories gain no inferred journal or default conversion. The currency's finance gate serializes conversion pages with ordinary financial writers.

Account-stream replay has a shared 2,000-event / four-MiB / three-second review allowance. Confirmation shares 4,000 account events / eight MiB / three seconds across its source checks. Related retained evidence uses bounded point lookups within the same page time check. Each account page is at most twenty, and period reconciliation and accepted-position lists are also paged. A single account beyond the allowance requires further operational qualification. The currency population itself is not limited to one page.

Fictional qualification covers multi-page populations, separate credit/debit totals, zero balances, unknown sources, original retries, competing reviews, source/audit rollback, current duties, registration rollback, received-funds preservation, later mapping/corrections, existing journals and other currencies. Actual framework routes retain CSRF, private/no-store and no-debug boundaries. Compiler checks cover all five schema dialects; full institution-led cutover, large/long-lived native histories and independent production recovery acceptance remain release gates.

The 25-account conversion, mixed debit/credit and zero positions, preserved correction lineage, and rollback of a blocked charged registration passed on SQLite, PostgreSQL and MariaDB using fictional records. The same engines passed checks for received funds waiting during cutover, preservation of an earlier gateway asset, rollback after source drift and refusal to label an opening position with another student's identity.

Oracle's [Student Financials conversion guidance](https://docs.oracle.com/cd/E56917_01/cs9pbr4/eng/cs/lsfn/task_ConvertingStudentFinancialsData-ab5870.html) discusses transferring and reconciling existing student transaction information. The reviewed opening-position workflow above is etSIS's implementation choice; it does not claim to import every legacy transaction or certify an institution's accounting treatment.
