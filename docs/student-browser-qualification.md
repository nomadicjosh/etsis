# Connected student browser qualification

The December 3, 2026 student-first acceptance increment connects real portal screens to the actual HTTP routes, dependency providers, framework CSRF token/cookie and validation middleware, protected journal, academic projections and account writers. The separate browser fixture persists a fictional SQLite database between requests. It supplies no canned application API responses.

## Qualified scenarios

- An applicant submits the published application in the portal. Reviewed staff HTTP commands accept the application and issue a required offer. Matriculation remains blocked until the applicant reviews and accepts that offer in the portal. Reviewed matriculation and its original retry retain one Person and Student. That owner can then register and incur the actual course charge.
- The owner follows public course discovery into registration, reviews and confirms the actual charge, reads the account, drops before the deadline and sees the reversal. The current enrollment and academic-credit projections disappear while additional protected events remain. Re-registration creates a distinct attempt and one current charge, preserving the canonical identity.
- A missing submitted CSRF token refuses a mutation. Another fictional owner cannot review the student's registration/drop or read their statement. Owner routes return nondisclosing 404 responses; the missing-token response is 403. Denials preserve the protected event digest, current attempt and balance, keep responses private/no-store and omit debug collectors.
- The drop command reaches the server and commits before its response is deliberately discarded. The owner recovers the original receipt through **Check saved drop**, registers again, then retries the original drop. The retry preserves the newer attempt, balance and protected event digest.
- A separately authorized staff HTTP review records a fictional payment already received. An owner early drop leaves account credit. The owner cannot record a refund; a staff review separately records an already completed partial check refund. Re-registration consumes the remaining credit, and an original refund retry preserves the newer charge and history. This scenario makes no claim that software sent money.

The first scenario covering course registration/drop/re-registration also checks the actual account page with automated WCAG 2.2 A/AA rules, 320-pixel reflow and empty local/session storage. These checks do not replace manual assistive-technology acceptance across all screens.

## Run the checks

Resolve the PHP interpreter configured for this project in PhpStorm, then run from the repository root:

```sh
ETSIS_TEST_PHP=/path/to/configured/php npm run test:student-workflows
```

The dedicated configuration starts a loopback server on port 8128 and runs one browser worker. The ordinary view-fixture browser configuration excludes this specification, so it cannot accidentally run against canned APIs. Every case receives its own randomly named private fixture directory, database and fictional encryption keys. The runner removes these directories when its owning process exits. If the runner is forcibly killed, remove only its abandoned `etsis-student-browser-*` temporary directory after confirming that its server has stopped.

The test router is available only through this dedicated CLI server with an explicitly supplied temporary root and loopback requests. It is never included by a production entry point. No configured institutional database, real account, mailbox or external payment service is used. Fictional authentication and staff authority are injected by the fixture; production sign-in, role administration and live provider qualification remain separate checks. All actual applicant/student transitions and monetary postings use application commands; the fixture does not insert those business outcomes directly.

## Evidence and remaining acceptance

The five connected browser cases pass. The related lifecycle, drop, registration, application-submission, admission-offer, matriculation, account-entry and ledger regression selections pass **140 PHP tests / 796 assertions**. These browser scenarios add cross-request and screen-to-service evidence to the earlier [production-service journeys](development-roadmap.md#8-release-qualification-and-operations).

Full browser admissions-to-graduation/transcript delivery, waitlist/late-withdrawal and other exception journeys, actual sign-in/role combinations, live provider effects, other native engines, production load, independent security/manual accessibility review and institution-led acceptance remain open. The broad release checklist remains unchecked. Student-workflow gaps continue to take priority over optional peripheral extensions.
