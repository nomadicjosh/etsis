# Financial-aid conflicts across award years

Open a **Person → More → Financial-aid conflicts across years**, or use the same action from an ISIR record or its **Conflicts and C flags** drawer. The workbench collects that person's retained ISIR cases across award years, including applications that were later unmatched or assigned to another person. It shows twenty issues per page and links directly to the source case for decisions.

This is documented case coordination. It does not calculate general federal eligibility, submit FAFSA corrections, certify all institutional evidence, offer aid or authorize a disbursement.

## Record and investigate a discrepancy

1. Open the relevant ISIR application's **Conflicts and C flags** drawer. A new issue requires a verified match to the existing institutional person.
2. Choose **Open conflicting-information issue**. Enter a non-sensitive summary, actual action date, external case reference and private reason.
3. List the **Affected award years** using each starting year: `2026` means 2026–27. The current source year is the initial selection; explicitly add or remove years according to the evidence. One to twenty distinct years are allowed. They can include earlier years without importing another raw federal file.
4. Review the exact person, source, affected years, date, reference and reason, then confirm. Editing a year or another input invalidates confirmation.
5. Investigate through the institution's approved system. Keep tax information, full identifiers, documents and sensitive findings there. Record only the limited summary/reference and appropriate private explanation in this drawer.

A discrepancy learned from another office can be recorded against a matched ISIR case with its external evidence reference. This component does not automatically discover every relevant record held by every institutional office or external agency. An empty workbench is not proof that no conflicting information exists.

## Decide each year separately

Each affected year has its own position and supporting reference:

| Action | Result |
| --- | --- |
| **Resolve issue** within a year | Records the documented findings for that year. Other open years remain open. |
| **Record no effect for this year** | Records an evidence-based finding that the discrepancy does not affect that year. It does not close other years or waive their investigation. |
| **Reopen issue** within a year | Reopens that year's findings when new evidence requires investigation. Earlier findings remain retained. |
| **Add affected award year** | Adds a new open review without removing the original scope or decisions. A duplicate year is refused. |
| **Void incorrect issue** | Corrects a mistaken issue association as a whole. Original years, evidence references and decisions remain visible. Do not use it to hide unresolved information. |

An issue stays open until all its affected years have a recorded resolution or no-effect finding. Adding or reopening a year makes it open again. Dates cannot precede the issue's latest recorded action or be in the future. An earlier issue with one source-year decision retains its original shape; adding a year deliberately expands its current review structure using those genuine earlier facts.

## Complete a current intake review

A known open issue for the person blocks **Review current source completion** and a new **Intake reviewed** decision, including when the issue concerns a different application or an earlier year. Its original owner is the person recorded when the issue was opened. Changing or removing today's match does not transfer or hide it.

After investigating all known open issues, record a fresh source-completion review on the application being processed. Its date must be on or after the related source processing, verification/exclusion and case-decision dates. The review retains exact verified positions for the related cases. A material source, match, verification, exclusion or issue change requires reassessment. Completing another source review or recording another intake disposition does not make otherwise unchanged reviews invalidate each other.

Earlier **Intake reviewed** events remain historical decisions if another case later changes. Current screens show the new blockers, and new approval requires fresh review. Retrying the exact earlier accepted operation returns its original receipt; it does not approve the changed circumstances.

Original rejects, SAI, processing status, verification selection and C flags are preserved. Their existing controls still apply. A [verification exclusion](isir-verification-exclusions.md) does not automatically resolve a conflict. Institutions must separately qualify any applicable exception to conflict resolution, post-disbursement remedy, federal correction or fraud-referral process. This milestone does not implement those decisions or general eligibility checks.

## Access, scope and limits

Reads require current `sis:isir:read` and `sis:student:read`; recording issue/year/source decisions additionally requires `sis:isir:resolve`. Intake dispositions retain their separate `sis:isir:review` duty. There is no student/payer endpoint or automatic role grant. Responses are private/no-store, browser mutations retain CSRF protection, and permission loss clears the drawer.

Issue-year facts are independent of today's calendar year. Source-completion guidance still needs deliberate annual review; the installed rules cover 2026–27 and 2027–28. Recording an earlier affected year does not install a raw-file layout or federal award policy for it.

Collections verify at most forty related applications under a shared 6,000-event / 4 MiB / three-second replay budget. Each application retains its existing 300-event limit. A missing, corrupt, unindexed or over-limit source fails review; no partial collection is treated as clear. These bounds also apply to issues beyond the visible workbench page. Related-case reads avoid target-dependent row locks and retry a moving source once within the same allowance; write confirmations still serialize through the existing authority lock and recheck their exact sources.

## Installation and index repair

Migration `20261128000016_AddSisIsirPersonLinks` adds the rebuildable `sis_isir_person_links` lookup and an indexed readiness marker on the existing routing projection. Existing protected events and original person/source/financial facts are unchanged. New writes maintain the lookup atomically, retaining every person actually matched in the application's history.

Before reopening ISIR work or processing imports on an installation with earlier applications, a trusted server operator must run `sis:isir:rebuild-people --json` through the application's console using its configured PHP interpreter. Each invocation verifies and rebuilds up to twenty applications. If the status is `more`, repeat with `--after` and the returned `next_after` reference until complete. Coordinated reads remain blocked while an earlier application is unindexed. Repeating a repair is safe; it rebuilds support rows from genuine verified history without inventing events or changing business decisions. It prints fixed statuses/counts and a resume reference, never evidence or credentials.

The migration supports all five installed schema compilers. The configured PostgreSQL installation had no ISIR applications when upgraded, so no historical index backfill was needed. Projection recovery and broader institution-led acceptance remain separate operational responsibilities.

## Guidance and retained facts

The Department's [2026–27 conflicting-information guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/application-and-verification-guide/ch5-special-cases), [2027–28 guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2027-2028/application-and-verification-guide/ch5-special-cases) and [administrative coordination requirements](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol2/ch3-title-iv-administrative-and-related-requirements) support investigating relevant earlier-year discrepancies and retaining justified findings. This workflow records the work performed under an institution's qualified procedures; it does not independently verify external evidence or certify federal compliance.

New scope/year decisions and source-review snapshots use the existing protected `isir_application` stream and event type. Earlier payloads and sources remain unchanged. Expiring exact reviews, expected versions, current identity/SQL duties, shared write locks, mandatory audit, original retries and final related-source checks protect acceptance. No second event journal, tax-data store, new report or notification category is introduced.


For a selected ISIR application with a missing or damaged header or person links, use [federal aid view recovery](federal-aid-eligibility.md#restore-general-eligibility-and-isir-views). It can restore the header and links together from verified history.
