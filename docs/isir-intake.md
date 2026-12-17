# ISIR intake and staff review

An **Institutional Student Information Record (ISIR)** is a FAFSA Processing System result for a particular FAFSA transaction and award year. The intake workflow receives a selected set of non-tax fields, matches the application to an existing institutional person, and retains staff review decisions. The connected [verification follow-up](isir-verification.md) records actual external requests, results and reporting receipts. These workflows do not determine federal eligibility, offer federal awards or authorize disbursement. See [institutional financial aid](institutional-financial-aid.md) for the separate institutional-grant workflow.

## Set up restricted server intake

Intake is disabled by default. The institution must first approve its source custody, federal-data access, staff duties, server safeguards and retention procedures. A private directory alone does not establish federal compliance. An ISIR can contain federal tax information (FTI), so an operator must use an institution-approved source already held in its authorized server environment. This feature does not retrieve SAIG mail, authenticate an upstream delivery or qualify an institution to receive FTI.

Configure `config/isir.php` through deployment settings:

| Setting | Purpose |
| --- | --- |
| `ISIR_INTAKE_ENABLED` | Set to `true` only after the institution approves intake. Defaults to `false`. |
| `ISIR_SCHOOL_CODE` | The institution's six-character federal school code, including leading zeroes. |
| `ISIR_PRIVATE_INBOX` | An absolute, canonical directory outside `public/`, accessible only to its server owner. Directory permissions must exclude group/other access, usually `0700`. |

Files must also exclude group/other access, usually `0600`. Symlinks, paths outside the configured inbox, sources beneath `public/`, changed files, unlisted institutions and unsupported layouts are refused. The school check confirms that the configured code appears among the student's listed colleges; the institution must independently verify the delivery's origin and intended recipient.

The importer uses reviewed, trusted layout definitions for each supported award year:

| Award year | Command selection | Published layout | Source processing precision |
| --- | --- | --- | --- |
| 2026–27 | `--award-year=2026` | September 2026 Volume 4A, 7,944 bytes | Supplied processing date; no time is invented. |
| 2027–28 | `--award-year=2027` | September 2026 Volume 4A, 7,944 bytes | Supplied Central Time timestamp, retained with its explicit UTC offset. |

An **award year** identifies the aid application cycle. It is independent of the computer's current calendar year, the date an operator receives a file, and an institution's academic terms. A source processed in 2026 can belong to award year 2027–28. Operators must select the file's full award-year start explicitly; the importer never guesses it from today's date or the file's single-digit year indicator. Source records must agree with the selected layout. Mixed-year files and unreviewed years are rejected before any extraction is queued. `sis:isir:queue --help` lists the installed layouts.

The business model, separate application identities and staff review screens handle award years independently. A future year's raw-file support requires a reviewed entry in the trusted layout catalog and qualification against its official specification; a new encoding or field meaning may also require parsing work. The shared matching/review workflow does not need annual duplication. Retiring an intake layout does not invalidate the earlier retained source facts. Annual specification maintenance remains necessary; this feature does not accept unknown future formats automatically.

Files may contain contiguous records or LF/CRLF separators. Intake accepts up to 5,000 records, approximately 40 MB for the installed layouts, with a ten-second extraction deadline. Split larger files; background processing does not remove resource limits. Keep this inbox separate from ordinary uploads, shared folders, public assets and disposable application caches.

Assign duties deliberately. The migration adds permission definitions, with no automatic role or user grants:

| Work | Required duties |
| --- | --- |
| Read the ISIR queue, transactions and decisions | `sis:isir:read` and `sis:student:read` |
| Queue and process an institutional source | Both read duties, `sis:isir:import` and `sis:import:manage` |
| Match a person or record a disposition | Both read duties and `sis:isir:review` |
| Record or correct verification requests/results | Both read duties and `sis:isir:verify` |
| Record an actual FPP identity-reporting receipt | Both read duties and `sis:isir:report` |
| Record conflicts and source-completion reviews | Both read duties and `sis:isir:resolve` |

General finance, institutional-award, student, reporting or import privileges alone do not expose ISIR records. The queue is staff-only; there is no student/payer ISIR endpoint or report source.

## Queue and process a source

An authorized operator runs the following on the server, substituting an authorized sign-in account's ULID and the approved source path. Use a non-sensitive batch reference, without student names, SSNs, tax values or copied source contents.

```sh
./codex sis:isir:queue --award-year=2027 --actor=AUTHORIZED_ACCOUNT_ULID --file=/private/approved-inbox/batch.dat --reference=ISIR.BATCH.001
./codex sis:imports:run --limit=2
```

The first command authorizes the account, streams the source, extracts only approved fields and queues an encrypted working artifact. It does not create people or ISIR application history. Import messages and job-status rows contain identifiers and counts, rather than source contents or paths. Raw ISIR records are neither staged in the queue nor offered as browser downloads. The source remains in its institution-controlled inbox; the SIS does not copy, delete or assume retention responsibility for that file.

The shared import worker receives at most twenty records per transaction, rechecks current duties and intake policy, and commits progress atomically with those observations. The existing scheduler/worker setup processes remaining chunks. The importing account receives the existing **Imports** completion or attention notification. **Imports → Import activity** shows progress and cancellation; cancelling stops unprocessed chunks and preserves records already accepted. Completion, cancellation and attention clear the encrypted working artifact. A failed chunk retains no partial writes from that chunk; earlier committed chunks remain. Fix the source or authority issue and queue another approved batch to continue. Exact retained records are skipped on redelivery.

## Match and review in the workspace

Open **Students** or **Student accounts → ISIR intake and review**. The tool appears only with the required read duties. Open an application to inspect its award year, latest source transaction, person match, disposition, prior corrections and retained decisions.

1. Choose **Match an existing person**. Enter that person's existing institutional ID. Verify at least two independent identifiers against approved institutional records, confirm the verification checkbox and enter a private reason. A similar name by itself is insufficient.
2. Choose **Review ISIR decision**. Inspect the resolved institutional ID and person name, then choose **Confirm ISIR decision**. No person, sign-in account, student or program pursuit is created. Corrections to this matching decision use **Correct person matching**, with the earlier decision retained. Use **Remove person matching** when an association is incorrect and the correct person is not yet known; record a reason, review and confirm the removal.
3. Choose **Record intake review** and select a disposition. **Intake reviewed** records completion of this intake review only. **Follow-up required** retains a case requiring additional work. **Excluded from further intake processing** records a reasoned exclusion; it does not delete the source. Follow-up and exclusion can also be recorded before a person is matched.
4. Review and confirm the exact decision. A twenty-minute grant binds the staff account, award-year application identity, application version, source state, target person, disposition and reason. Editing the form clears its grant. Current duties, source position, target identity and expiry are checked again on confirmation and after mandatory audit.

Rejected, action-required or missing-SAI records cannot be marked **Intake reviewed**. A verification-selected record also requires completed [verification follow-up](isir-verification.md), including applicable identity-reporting receipts. [Conflicts and C flags](isir-conflicts.md) records retained issue decisions and an explicit external review of every applicable C-flag resolution. Open issues block completion even without verification selection; resolved issues and C flags require a fresh source-completion review. Original source flags are retained. New intake reviews also check [retained person cases across award years](isir-cross-year-conflicts.md). General federal eligibility and evidence outside those recorded cases still require institutional qualification. If an institutional person changes after matching, verify the matching decision again before recording an intake disposition. Drawers provide explicit returns to the record and queue; source text remains plain text.

The queue verifies the exact page and the record that determines whether a later page exists. It checks the page again after audit, including an empty page. The workspace verifies the requested application on intake, verification and conflict screens, and the requested person and page on cross-year coordination. A result for a different application, person or page clears private details.

### Recover a saved ISIR decision

Keep the ISIR decision reference shown in the review. If a confirmation reply is interrupted, choose **Check saved ISIR decision** to look up that exact decision without sending the confirmation again. If the lookup cannot verify it, **Retry original request** uses the captured confirmation. To check after closing the drawer, reopen the same application and use **Find a saved ISIR decision** with the original reference.

The lookup verifies the original staff account, current duty, application and protected operation receipt after the required audit. It returns the original action, version and recording time and flags when later history exists. It does not include the reasons, identity evidence or source fields in the receipt. Verification and conflict decisions share the same reference lookup and keep their separate current duties.

## Corrections, duplicates and retained facts

One application stream represents a FAFSA UUID and award year. The same UUID in another year has a different stream; matching and review are separate decisions. A correction or calendar change cannot alter the other year's retained facts. Every received transaction retains its transaction UUID and number, source processing date and the exact timestamp/offset when supplied, FAFSA/person UUIDs, student name and date of birth, SAI, processing status, verification group, C flag, reject codes, configured school code and institutional batch reference. Source snapshots and reasoned matching/review decisions use the same protected event journal as the other consequential domains. The routing table contains reconstructible position/status information, not a second event store. These accepted facts are not deleted through the notification drawer or ordinary import activity.

Repeated transaction identities with the same retained fields are skipped, even if the operator uses another batch reference. Conflicting retained fields for the same transaction UUID or number stop the chunk. A changed FAFSA person UUID or institution cannot be silently substituted within an application. A newer numbered transaction resets intake review, preserving its person binding and all prior decisions. An older transaction received later is retained without displacing the higher transaction or its review. Correcting or removing person matching also resets review.

The adapter deliberately drops SSNs, tax fields, tax-derived allowance/income fields, parent/spouse data and all other non-allowlisted bytes. It does not retain a digest of the raw tax-bearing record. Consequently, duplicate comparison covers only retained fields; it does not certify equality of excluded FTI or other omitted content. The original source remains under the institution's separate custody. Staff must not paste excluded information into reasons or references.

The 2027–28 processing timestamp is validated against its explicit CST/CDT designation and Central Time, including daylight-saving gaps and overlaps. A date-only 2026–27 observation retains its original precision. Later source corrections that change a timestamp are distinct facts; a conflicting timestamp for the same retained transaction is refused.

Each application permits up to 99 distinct source transaction numbers and 300 total source/decision events, including verification and conflict/source-review actions, with a bounded replay of 1 MiB/two seconds. Reaching a limit requires administrative review; the SIS does not truncate history or silently discard older facts. This milestone does not introduce federal packaging, general federal eligibility, COD/NSLDS/SAIG exchange, loans, work-study, required federal notices, excess-aid cash payments, federal returns or institution-led production acceptance.

## Official specifications

The 2026–27 layout's byte positions were checked against the Department of Education's [2026–27 FAFSA Specifications Guide, November 2026 update](https://fsapartners.ed.gov/knowledge-center/library/guides-worksheets/2025-02-26/2026-27-fafsa-specifications-guide-november-2026-update) and [Volume 4A record layouts](https://fsapartners.ed.gov/sites/default/files/2025-05/202627FAFSASpecificationsGuideVolume4ARecordLayouts.pdf). The [ISIR Guide](https://fsapartners.ed.gov/sites/default/files/2025-05/202627FSGVol6ISIRGuide.pdf) explains processing results and transaction review. The separation of approved FAFSA data from tax information follows [GEN-25-08 data-use guidance](https://fsapartners.ed.gov/knowledge-center/library/dear-colleague-letters/2025-09-30/guidance-use-federal-tax-information-fti-free-application-federal-student-aid-fafsar-data-and-non-fafsa-data); enabling this limited intake does not establish satisfaction of those institutional obligations.


The 2027–28 definition was independently checked against [the 2027–28 guide's November 2026 update](https://fsapartners.ed.gov/knowledge-center/library/guides-worksheets/2026-05-05/2027-28-fafsa-specifications-guide-november-2026-update) and its [September 2026 Volume 4A](https://fsapartners.ed.gov/sites/default/files/2026-05/2728FSGVol4ARecordLayouts.pdf). For example, the SAI field moves from bytes 176–181 to 221–226, while its permitted range remains the same in these layouts. That is a file-position change; it does not establish a change in the SAI calculation. FSA publishes award-year specifications and can revise them within a processing cycle, so the importer uses verified definitions instead of assuming all years share one layout.

[Verification exclusions](isir-verification-exclusions.md) now retain reviewed source-bound decisions, partial-verification boundaries and reasoned corrections. Existing source/conflict controls and federal eligibility qualification still apply.

[Cross-year conflict coordination](isir-cross-year-conflicts.md) now connects retained person/source cases, per-year findings, earlier-year intake blockers and bounded person-index repair. Changing a match does not remove original issues or authorize aid.

[Reviewed term financial need](term-financial-need.md) connects current reviewed same-person/year ISIRs to qualified USD term costs and documented applicable assistance. Cross-year conflicts stop fresh use; original source facts and need reviews remain. Award authorization, annual/program-specific packaging qualification and complete assistance aggregation remain separate.


## Retained 2026–27 Pell calculation indicators

New 2026–27 extraction additionally retains the published maximum/minimum Pell indicators at bytes **191/192**, the OBBBA version at **193**, IASG/CFH at **2793/2794**, and Pell eligibility at **3951**. These one-byte fields are independently allowlisted and validated; they do not add tax data or a digest of excluded bytes. Recorded blanks remain blanks. The separately reviewed 2027–28 offsets and version width are described below.

The [reviewed Pell Scheduled Award calculation](federal-aid-eligibility.md#pell-scheduled-award-calculation) consumes the actual retained source only after its separate general/Pell, annual-cost and authority checks. Intake itself still makes no award or payment. Earlier source events without these indicators remain unchanged and insufficient for that calculation. A different retained shape under the same transaction identity is a conflict, including an attempt to attach new fields to an older minimized transaction. Use an authentic later transaction rather than inventing missing indicators or overwriting history.

The updated [FTI classification guidance](https://fsapartners.ed.gov/knowledge-center/library/electronic-announcements/2023-05-12/access-and-use-federal-tax-information-fti-federal-student-aid-programs-beginning-2024-25-fafsa-processing-cycle-updated-september-17-2025) explicitly distinguishes SAI/Pell eligibility indicators from FTI. Approved FAFSA-data use, restricted access, encryption and institutional custody requirements still apply. Calculation source details are withheld from ordinary reporting and owner summaries.

## Retained 2027–28 Pell processing indicators

Release planning prioritizes **2027–28**. The independently reviewed [September 2026 Volume 4A](https://fsapartners.ed.gov/sites/default/files/2026-05/2728FSGVol4ARecordLayouts.pdf), printed pages 6–7, 46 and 78, defines maximum/minimum Pell indicators at bytes **236/237**, a **three-byte ISIR version at 238–240**, IASG/CFH at **2793/2794**, and Pell eligibility at **3987**. New extraction retains these approved non-tax fields using each field's actual width. The initial reviewed version **`1.0`** stays `1.0`; it is not converted to the earlier one-byte `1`. A missing version, or an unreviewed version such as `1.1` or `2.0`, cannot reuse the installed offsets. The other processing indicators retain their supplied blanks; missing fields cannot grant eligibility.

The real parser, protected queued import and replay retain the actual year-specific indicators and supplied Central Time timestamp without retaining tax fields or raw records. Earlier events remain unchanged. Additional fields cannot be retroactively attached to an older minimized transaction under the same identity; use genuine later source evidence or its separately qualified reconciliation workflow. Native intake was empty when this direct alpha validation change was introduced, so no recorded facts needed conversion.

The [2027–28 SAI/Pell eligibility guide](https://fsapartners.ed.gov/sites/default/files/2026-06/2728StudentAidIndexSAIandPellGrantEligibilityGuide.pdf) provides published methodology. Intake does not qualify final annual dollar amounts, general/Pell review, payment-period calculations or COD exchange. [Year-specific institutional setup](pell-awards.md#institutional-setup) can be prepared with authorizations disabled while those release-year requirements are implemented and qualified.
