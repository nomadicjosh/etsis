# Native workflow qualification

The focused native suite exercises admissions, matriculation, registration, academic corrections, transfer awards, billing, waitlist, drop and recorded-refund contention and process-loss recovery against a generated disposable database on the configured development server. Its only seed data comes from a new fictional SQLite fixture. Application records are never test fixtures.

On November 24, 2026, the original ten cases passed on **MariaDB 11.8.8**, with **REPEATABLE READ** isolation and strict transactional SQL mode. After the development application moved to PostgreSQL, the same ten cases passed on **PostgreSQL 18.7** under **READ COMMITTED**, in **21.397 seconds / 36 MiB**. An additional composite stream-position uniqueness/rollback case passed separately (**3.888 seconds / 34 MiB**, two assertions). Thus eleven selected PostgreSQL cases are qualified; the earlier MariaDB result covers the original ten. The subsequent [fresh-install qualification](fresh-install-qualification.md) covers PostgreSQL/SQLite installation and initial access. MySQL 8, other engines/versions, production load and full backup/restore acceptance remain separate work.

On December 16, 2026, eight current cases passed on **MariaDB 11.8.8** with 225 assertions in three runs. Current migrations supplied the schema in disposable loopback containers. Cases covered archived attendance attribution and its original receipt, concurrent matriculation, two overlapping registration outcomes, interrupted self-booking with later cancellation, legacy hold verification and void, a 25-student registration from a 100-place waitlist, and a 513-student CSV after a privacy election and legacy verification. Both containers were removed after testing. The configured application and institutional records were untouched.

Four financial recovery cases also passed on SQLite, PostgreSQL and MariaDB with 59 assertions per engine. They cover service-fee and paid-checkout recovery, payment-plan acceptance and later cancellation, and both outcomes of a competing refund after a drop. The recovery diagnostics for fees and plans ran with database writes disabled. Payment results came from fictional gateways.

Twelve recovery cases passed on SQLite, PostgreSQL and MariaDB with 353 assertions per engine. They exercise booking policy and timetable publication, recurring availability and check-ins, application withdrawal and long admissions casework, institutional grants and attendance budgets, SAP outcomes, and drop policy publications. The diagnostics ran with database writes disabled, and the tests verified full rollback when restoring a recurring offer or withdrawal hit a database error.

A combined pass on PostgreSQL and MariaDB completed 65 tests with 707 assertions per engine, including those twelve cases plus appointment and booking guard contention, enrollment agreements and directory privacy. MariaDB exposed a stale snapshot during a competing signature. Acquiring the student and person locks before loading agreement history now lets the second confirmation return the original receipt.

Nineteen selected catalog, admissions, academic and finance recovery cases passed on SQLite and MariaDB with 562 assertions per engine. They also passed as part of a 21-case PostgreSQL run with 755 assertions. The selection covers retained program and requirements publications, application and answer routing, ledger and settlement records, payment-plan and SAP policies, prerequisite decisions, and coupled billed enrollment, credit and balance repairs. A separate MariaDB matriculation routing case verified 186 assertions, including rollback after an injected application write failure and recovery of the original admission and matriculation receipts.

The complete person and catalog import recovery selection passed on PostgreSQL and MariaDB with 11 tests and 460 assertions per engine. It covers person intake through billed registration, interrupted batches, revoked import duties, a changed remaining email, and competing job claims and confirmations. The 50-student class certification and 10-candidate atomic conferral also passed on MariaDB, after their earlier SQLite and PostgreSQL checks.

The earlier extended **20-case PostgreSQL suite** passed in **33.520 seconds / 42.5 MiB**, including nine new admissions/academic cases and all eleven earlier cases. See [admissions and academic recovery](#admissions-and-academic-recovery). These are selected service/transaction checks under fictional fixture policies, not certification of all admissions forms, institutional policies, authentication, artifacts or graduation.

The subsequent selection added [ten coordinated FIFO waitlist cases](#coordinated-waitlist-recovery), for **30 qualified PostgreSQL cases / 393 assertions**. They pass in separate bounded batches: the earlier twenty cases in **32.865 seconds / 42.5 MiB** (235 assertions), and the new ten in **26.572 seconds / 38.5 MiB** (158 assertions). The complete thirty-case selection also passes on disposable SQLite in **11.482 seconds / 42.5 MiB** (393 assertions). This is selected recovery/contention coverage, not a 25-student native FIFO or long-history/load claim.

The graduate extension adds [fourteen policy, approval and registration cases](#graduate-policy-approval-and-registration-recovery), bringing the selected PostgreSQL coverage to **44 cases / 505 assertions**. The new fourteen pass in four sequential batches (1/8, 4/36, 4/29 and 5/38 cases/assertions), each under a thirty- or thirty-five-second outer deadline, with a peak PHP allocation of **42.5 MiB**. The final explicit charge-reversal assertion is covered by a one-case overlapping rerun, giving **14 distinct new cases / 112 assertions**. The earlier thirty-case result and the new fourteen are separate qualification runs, not one full-suite or production-load claim.

The advising extension adds [twenty-one appointment, self-booking and recurring-offer cases](#advising-appointment-booking-and-recurring-offer-recovery), bringing selected PostgreSQL coverage across these separate qualification runs to **65 cases /631 assertions**. The new cases pass in five sequential bounded batches with **36 MiB** peak PHP allocation. They preserve the configured application and qualify operational advising transactions independently of academic decisions, deployed sign-in/role policy and broader calendar conflicts.

The booking-guard extension adds [eight policy, quota and participant-calendar cases](#booking-policy-and-participant-calendar-recovery), bringing selected PostgreSQL coverage across these separate runs to **73 cases /658 assertions**. The new eight pass in three bounded batches with at most two private workers; neither installed records nor application privileges become fixtures.

The variable-credit extension adds [six group, seat and waitlist recovery cases](#variable-credit-group-recovery), bringing selected PostgreSQL coverage across these separate runs to **79 cases /812 assertions**. The new six pass in three short two-case batches. Exact student choices, integer price rounding, original policy references, early-drop reversal and queue outcomes are preserved without using application records as fixtures.

The import extension adds [ten server queue, cursor and identity cases](#server-import-recovery), qualified on PostgreSQL in five separate bounded batches. The same ten definitions pass on SQLite; running them on both engines does not double the distinct case count. Other database families, larger deployment populations and full restore remain separate gates.

The agreement/privacy extension adds [22 protected decision and original-document cases](#enrollment-agreement-and-directory-privacy-recovery), qualified on PostgreSQL in three bounded batches (**6/58**, **10/70** and **6/40** cases/assertions). All 22 definitions also pass on disposable SQLite, whose deferred-upgrade conflicts use explicit unchanged-command retry rather than a native row-lock claim. Canonical admission/matriculation and a genuinely charged registration precede the decisions. This selection qualifies the stated transaction/retry boundaries; institutional terms, privacy disclosure policy, full restore and broader engines/load remain separate.

## Supported database acceptance, December 30, 2026

etsis 1.0 supports PostgreSQL, MariaDB and MySQL 8, with SQLite for evaluation; see [supported databases](supported-databases.md). On December 30, 2026 every engine in that set ran the complete current native selection (`phpunit.native.xml`, 285 cases) against a freshly migrated database:

| Engine | Fresh migrations | Native suite | Backup round trip |
| --- | --- | --- | --- |
| MySQL 8.4.13 | 329 of 329 | 284 passed, 5,667 assertions, 1 opt-in measurement skipped, 7 min 05 s | `mysqldump`/`mysql` 8.4 export and restore into an empty disposable database |
| MariaDB 11.8.8 | 329 of 329 | 284 passed, 5,667 assertions, 1 opt-in measurement skipped, 9 min 07 s | covered by the earlier MariaDB backup run |
| PostgreSQL 18.7 | the configured development server | 285 passed with 5,667 assertions, 1 opt-in measurement skipped; 284 in the full run (20 min) and the one separate-process case on its own after a host php84 startup warning broke it | covered by the earlier PostgreSQL practice restore |
| SQLite (PHP's bundled library) | every ordinary test run | the same cases in the regular suite | `sqlite3` read-only dump |

MySQL ran in a temporary container, against a private copy of the project with its own `.env`. The container, its data and the copy were removed afterward. MariaDB used a new database on the development MariaDB server, which was dropped afterward. Neither run touched the configured application database. No `etsis_qualify_` database was left on any server.

MySQL found three real portability faults, all fixed for every engine:

- Two views cast `NULL` to `VARCHAR`, which MySQL rejects. `PortableView::nullString()` now writes a bare `NULL` on MySQL, which takes the column type from the view's first branch, and keeps the explicit cast elsewhere.
- A MySQL 8 database created with the server default collation (`utf8mb4_0900_ai_ci`) makes those views fail with "Illegal mix of collations", because the application connects with `utf8mb4_unicode_ci`. Create the database with `utf8mb4_unicode_ci`, as the supported databases page now says.
- Recovery tests used SQLite-only statements on MySQL: `PRAGMA query_only` to make the session read-only, and `RAISE(ABORT)` failure triggers. MySQL now uses `SET SESSION TRANSACTION READ ONLY` and `SIGNAL SQLSTATE '45000'` triggers, so the read-only and rollback checks run on all three server engines.

### Long histories

`tests/Integration/LongHistoryScaleTest.php` checks that long histories stay readable and verifiable within bounded memory and time. Sizes default to a small run and can be raised with `ETSIS_SCALE_STREAMS`, `ETSIS_SCALE_STREAM_EVENTS` and `ETSIS_SCALE_COURSES`. `ETSIS_SCALE_REPORT` names a file that receives one JSON line of timings per case. Recorded runs:

| Case | Size | Result |
| --- | --- | --- |
| Global verify and triage, SQLite | 5,000 streams / 50,000 events | verify 31.7 s through its cursor, triage 11.7 s over 10 calls, healthy; memory grew 0.2 MiB while checking |
| Global verify and triage, MySQL 8.4 | 5,000 streams / 50,000 events | verify 42.4 s, triage 22.3 s, healthy |
| Global verify and triage, MariaDB 11.8 | 5,000 streams / 50,000 events | verify 44.0 s, triage 23.2 s, healthy |
| Global verify and triage, PostgreSQL 18.7 | 5,000 streams / 50,000 events | verify 67.4 s, triage 30.1 s, healthy |
| One long stream | 2,100 events | the selected stream check reports `limited` at 500 and 2,000 events, never "verified"; a paged replay returns all 2,100 events in order in 0.4 s |
| Long academic record | 60 courses over 12 terms, repeats and failures | degree progress 0.11 s; GPA and credit totals 0.10 s and exact |

The native rows use `--filter testGlobalVerificationAndTriageFinishALargeJournalOnANativeDatabase` with the native environment below, in an owned disposable database.

The long-stream case found a real fault. Triage reported a journal as `healthy_journal` even when one stream was longer than its per-stream allowance and so had been checked only in part. Triage now reports `limited`, lists the streams in `partially_checked_streams` and exits with code 3. The operator then checks each listed stream on its own; see [emergency history recovery](emergency-history-recovery.md). No other bottleneck was found at this size, so no other performance change was made.

### Failed and retried background jobs

Each worker was checked for four cases. A transient failure retries and succeeds once. A lost process is reclaimed after its lease and finishes once, or, where a repeat could reach a person or a provider twice, is held for review instead. A permanent failure stops and stays visible. Maintenance mode defers the work.

| Worker | Tests |
| --- | --- |
| Notification email | `NotificationEmailTest`: transient preflight waits; interrupted preflight recovers; an interrupted send becomes uncertain and needs owner acknowledgement; no automatic repeat |
| Imports | `BackgroundImportTest` (expired leases recover); native `ImportWorkflowRecoveryTest` (process loss, competing claims and confirmations, interrupted batches resume from their cursor) |
| Payment capture | `PaymentCaptureTest`: an expired lease cannot capture twice; an audit failure retries without collecting again |
| Payment receipts | `PayerPaymentsTest`: an unready mail transport defers without claiming; a lost worker's receipt becomes uncertain after its lease and is never mailed again automatically; staff review a resend |
| Moodle section sync | `MoodleSectionSyncTest`: an uncertain course creation is kept; the retry budget is bounded |
| Moodle accounts | `MoodleAccountRequestTest`: an uncertain result reconciles after its lease; stops after five uncertain attempts; a reclaimed lease invalidates the older worker |
| Moodle grades | `MoodleGradeImportTest`: an expired lease resumes; a read failure stops; no duplicate grade |
| Campaigns | `CampaignBackgroundTest`: an interrupted claim is held and never resent; an unknown transport outcome is held; attempts are bounded |
| Newsletter | `WebsiteNewsletterTest`: transient retries are bounded; an expired delivery lease is never resent automatically |
| Report exports | `ReportExportTest`: a reclaimed lease finishes; repeatedly interrupted exports stop |
| Admission documents | `AdmissionDocumentsTest`: an abandoned scan lease is reclaimed |
| Registration batches | native `WorkflowRecoveryTest` and `CoordinatedWaitlistRecoveryTest` process-loss cases |
| Maintenance mode | `MaintenanceModeTest`; `tests/Unit/MaintenanceCommandPolicyTest.php` (while paused, every command except the named recovery commands exits 75, so workers run on a later schedule) |

The payment receipt test was the only missing case and was added in this round.

## Reference institution load

`tests/Integration/ReferenceInstitutionLoadTest.php` builds a fictional institution through the ordinary write paths in an owned disposable database. It then measures registration, billing, reports and web response times. It is opt-in (`ETSIS_REFERENCE_LOAD=1`) and skips in ordinary runs. Results go to standard error as counts and timings only.

| Setting | Default | Meaning |
| --- | --- | --- |
| `ETSIS_REFERENCE_STUDENTS` | 10,000 | active students in the current term |
| `ETSIS_REFERENCE_SECTIONS` | 2,000 | sections; about 30% are left with 0 to 3 open seats and every tenth with 1 or 2 |
| `ETSIS_REFERENCE_PER_STUDENT` | 4 | distinct sections each student registers for |
| `ETSIS_REFERENCE_WEB=1` | off | also serve the built database and drive the web measurement |
| `ETSIS_REFERENCE_WEB_WORKERS`, `_WEB_SECONDS`, `_WEB_PORT` | 8, 60, 8139 | built-in server workers, seconds per concurrency level, loopback port |
| `ETSIS_REFERENCE_WEB_WRITES=0` | on | leave out the measured web registrations |
| `ETSIS_REFERENCE_PROFILE=1` | off | record per-route statement counts and database time (statement shapes only) |
| `ETSIS_REFERENCE_RUSH_WORKERS`, `_RUSH_OPERATIONS`, `_RUSH_SECTIONS`, `_RUSH_STUDENTS` | 16, 25, 200, 2,000 | registration rush size |
| `ETSIS_REFERENCE_TRANSCRIPTS` | 500 | unofficial transcripts produced one after another in the transcript batch |

Prior terms were not built. Each student has only current-term registrations, so transcript and degree-progress reads were measured on short records; [long histories](#long-histories) covers long records separately.

**Environment.** These are conservative numbers from a development machine. The DDEV PostgreSQL 18.7 container is capped at half a CPU core, 256 MiB of memory (32 MB of `shared_buffers`) and 20 connections. The DDEV MariaDB 11.8.8 server has no CPU limit and allows 100 connections. PHP ran on the same 12-core host. The committed DDEV configuration was not changed.

### Term cohort

Every registration went through `RegistrationService`, which records the protected registration history, the enrollment, the academic credit and the section charge in one transaction.

| Run | Registrations | Registration time | Per registration | Checks |
| --- | --- | --- | --- | --- |
| **PostgreSQL, 10,000 students / 2,000 sections** (December 31) | 40,000 | 3,390 s (3,812 s with sections and students) | p50 74 ms, p95 124 ms | exact |
| **MariaDB, 10,000 / 2,000** (December 31) | 40,000 | 1,800 s (1,852 s in all) | p50 35 ms, p95 76 ms | exact |
| Round 2: PostgreSQL, 10,000 / 2,000 | at least 36,000 of 40,000 before the run stopped | 342 to 529 s per 1,000 students, with no upward trend from the first 1,000 to the ninth | about 85 to 130 ms | stopped by the disk; see below |
| PostgreSQL, 3,000 / 600 | 12,000 | 1,017 s | p50 74 ms, p95 142 ms | exact: no duplicates, no oversold section, balances equal section fees |
| MariaDB, 3,000 / 600 | 12,000 | 753 s | p50 44 ms, p95 108 ms | exact |
| Round 3: PostgreSQL, 3,000 / 600 | 12,000 | 873 s | p50 64 ms, p95 111 ms | exact |
| Round 3: MariaDB, 3,000 / 600 | 12,000 | 478 s | p50 33 ms, p95 64 ms | exact |

Round 3 ran the same cohort with the shared term lock and, on MariaDB, `READ COMMITTED` sessions. A single registration does not wait for anything in this sequential build, so the faster times are run-to-run and server differences rather than a lock effect. They show the change did not slow an uncontended registration.

**Full size, December 31.** With the development disk enlarged, the reference size ran end to end on both engines: every one of the 40,000 registrations was recorded and billed once, with no duplicate and no oversold section, and balances equal to section fees. On MariaDB registration time stayed flat from the first 1,000 students to the last (160 to 192 s per 1,000). On the half-core PostgreSQL it rose from 248 s for the first 1,000 to 397 s for the last, about 62 ms to 99 ms per registration. The likely cause is the container's 32 MB of `shared_buffers`: as the term grows, more of each registration's index pages come from the operating system instead of the database cache (see the readiness check below). It was not traced further. The PostgreSQL database was **1,341 MiB for 40,000 registrations, about 34 KB per registration**, including the students, the protected history, the census and the indexes; use it when you size the disk.

Round 2's full-size PostgreSQL run had stopped after 83 minutes, past its 9,000-student line, when the server closed the connection on a development disk with about 400 MB free; rounds 2 and 3 therefore measured 3,000 students. Those rows are kept for comparison.

### Reports and exports

| Report | 3,000 students on MariaDB | 3,000 students on PostgreSQL | 10,000 students on MariaDB | 10,000 students on PostgreSQL |
| --- | --- | --- | --- | --- |
| Report Studio complete export, students | 0.7 s (3,000 rows) | 0.6 s | 7.2 s (10,000 rows, 300 KB) | 4.6 s |
| Report Studio complete export, accounts | 0.4 s (3,000 rows) | 0.6 s | 5.6 s (10,000 rows, 421 KB) | 4.0 s (9.7 s in the first run) |
| Report Studio complete export, credits | 1.3 s (12,000 rows, 324 KB) | 1.5 s | refused at 25,000 rows after 7.5 s | refused after 8.9 s |
| 1098-T candidates, every page | 120 pages in 1.5 s, p95 20 ms per page | 120 pages in 2.2 s, p95 45 ms | 400 pages in 11.1 s, p95 45 ms | 400 pages in 11.9 s, p95 49 ms |

Peak PHP memory stayed at or under 65 MiB. A complete export is limited to 25,000 rows or 16 MiB. With 40,000 registrations, the export of every credit in the term is refused on the row count with "This complete report exceeds its row or size limit. Narrow its filters; no partial result was saved." No partial file is written, and the test checks that exact refusal above 25,000 registrations. (The 40,000 one-column rows would come to under 2 MB, so the size limit was not the cause.)

**A financial report's readiness check at 10,000 accounts.** Before an accounts or ledger report runs, Report Studio checks every student account's balance row against its history stream head in one indexed statement. At 10,000 accounts on the half-core PostgreSQL it took about 3.1 s: 10,000 index lookups into the 130,000-row stream table at about 0.3 ms each, because with 32 MB of `shared_buffers` the roughly 8,000 stream pages it touches are read again on every run. A forced merge join took 8.9 s, and statistics were current. An index that included the stream version would avoid those reads, but the version changes on every history append, and indexing it would end PostgreSQL's in-place (HOT) updates of stream heads on every registration and payment, so no index was added. On a server with ordinary memory those pages stay cached.

In the second full-size run that check ran past the qualification harness's 5-second per-statement guard while autovacuum worked through the new data, and the database error reached the test instead of a report refusal. Report reads now bound each statement by the report's own work limit (30 s for a complete export) with a transaction-local `statement_timeout` on PostgreSQL, and a statement the server stops at its time limit (PostgreSQL 57014, MySQL 3024, MariaDB 1969) becomes "This complete report reached its work limit. Narrow the report; no partial result was saved." Nothing is kept. `tests/Integration/ReportReadTimeLimitTest.php` holds the dataset's table from a second PostgreSQL session and checks that a one-second read is refused after about a second with no rows accepted, that the session's own timeout is unchanged, and that the same read completes once the table is free; `tests/Unit/ReportStatementTimeLimitTest.php` checks which errors count as the time limit. The limit was kept: 25,000 rows took well under the time and memory available, and a narrower report (one term part, program or subject) is the normal request. The general ledger activity report's existing bound (1,000 journals or 10,000 posting lines per request) was not changed.

### Term-wide runs

Measured after the cohort, in batches of 500, the largest batch the commands accept:

| Run | MariaDB, 3,000 | PostgreSQL (half core), 3,000 | MariaDB, 10,000 | PostgreSQL (half core), 10,000 | Result |
| --- | --- | --- | --- | --- | --- |
| Census (`sis:census:snapshot`), in batches of 500 | 51.8 s; p50 8.4 s per batch | 75.8 s; p50 12.7 s, max 14.3 s per batch | 203 s in 21 batches; p50 10.5 s, max 13.1 s | 277 s; p50 13.7 s, max 17.1 s | complete: every student counted once |
| Standing recheck run (`sis:standing:correction-reviews`), every student queued | 1.2 s | 41.1 s; p50 6.8 s per batch | 5.2 s | 98 s; p50 4.0 s, max 9.4 s per batch | every queued student checked, none failed, queue empty |
| Unofficial transcripts, one after another | 500 in 12.7 s; p50 25 ms, p95 33 ms | 500 in 26.0 s; p50 45 ms, p95 78 ms | all 10,000 in 297 s; p50 29 ms, p95 40 ms | all 10,000 in 508 s; p50 43 ms, p95 69 ms | 91 MiB of documents for 10,000, peak PHP memory 65 MiB |

**Enrollment load.** There is no separate term-wide load job. The census records each student's credits and load status at the census moment, so the census run above is the enrollment-load run at volume. Per-student load determination is a staff decision taken one student at a time.

**Transcript batch.** There is no batch transcript command; a registrar produces transcripts one at a time. The batch above is that request repeated for every student: 10,000 transcripts took 5 minutes on MariaDB and 8.5 minutes on the half-core PostgreSQL, as the 3,000-student rate predicted.

At reference size the census took 3.4 minutes on MariaDB and 4.6 minutes on the half-core PostgreSQL, linear in the number of students. A census batch holds its term exclusively while it runs, so registrations in that term wait for the batch: up to 17 s for a 500-student batch on the half-core PostgreSQL. The command's default batch of 100 keeps that wait to about 3 s. Run the census outside registration hours, or keep the default batch size, when late registrations are still open.


### Web response times

`tests/Load/reference-router.php` serves the built database through the real container, routes and middleware with PHP's built-in server and OPcache. Only sign-in is replaced, by a fictional person chosen through a private state file. CSRF protection stays on. Pages use the normal token middleware, and form posts must present a per-run token. `tests/Load/drive.mjs` (Node, no dependencies) runs 25 and then 50 concurrent fictional people. Each person cycles through eight reads and the student registration flow, which reviews and then confirms. A 409 or 422 counts as a clean refusal; most attempts were refused by the five-course term limit.

MariaDB, 3,000 students, 12 server workers (milliseconds):

| Route | 25 users p50 / p95 / max | 50 users p50 / p95 / max |
| --- | --- | --- |
| Student registration page | 247 / 674 / 958 | 541 / 918 / 1,315 |
| Registration context | 218 / 611 / 1,196 | 532 / 898 / 1,672 |
| Account context | 227 / 614 / 1,089 | 530 / 912 / 1,148 |
| Timetable | 133 / 545 / 792 | 448 / 804 / 1,084 |
| Unofficial transcript | 272 / 701 / 1,169 | 569 / 903 / 1,222 |
| Staff student search | 148 / 536 / 907 | 453 / 813 / 1,299 |
| Staff class roster | 134 / 513 / 1,333 | 440 / 810 / 1,140 |
| Report Studio catalog | 149 / 537 / 965 | 453 / 833 / 1,256 |
| Student registration, review and confirm (write) | 1,115 / 1,801 / 3,301 | 1,689 / 2,260 / 3,526 |

Every read met the 1.0 s p95 budget at both levels. The registration write met its 2.0 s budget at 25 users and missed it at 50 (2.26 s). No request failed. Every confirmed registration was recorded once and billed exactly.

**Round 3 recheck, same day, MariaDB, 12 server workers** (p95, milliseconds):

| Route | Before, 25 users | After, 25 users | Before, 50 users | After, 50 users |
| --- | --- | --- | --- | --- |
| Reads, slowest to fastest route | 700 to 895 | 695 to 947 | 1,270 to 1,523 | 1,328 to 1,561 |
| Student registration, review and confirm (write) | 2,009 | 1,915 | 3,271 | 3,096 |

The machine was slower on the day of round 3: both versions completed about 2,300 requests a minute at either level, where round 2's reads took 0.81 to 0.92 s at p95 with 50 users, so the 12 PHP workers were saturated and the 50-user reads missed the 1.0 s budget for both. The term-lock change did not move the web write. During the web run each registration waits for a PHP worker, not for the term, because only 12 requests run at once. The write met its budget at 25 users and missed it at 50 users in both versions. At that level the limit is web capacity: add PHP-FPM workers and database CPU (see [sizing](supported-databases.md#sizing)).

**10,000 students, December 31** (p95, milliseconds; no request failed, and every confirmed web registration was recorded once and billed exactly):

| Route | MariaDB, 12 workers, 25 users | MariaDB, 50 users | PostgreSQL, 6 workers, 25 users | PostgreSQL, 50 users |
| --- | --- | --- | --- | --- |
| Student registration page | 901 | 1,498 | 2,267 | 4,418 |
| Registration context | 864 | 1,464 | 2,695 | 4,485 |
| Account context | 888 | 1,491 | 2,887 | 4,500 |
| Timetable | 734 | 1,308 | 2,200 | 4,172 |
| Unofficial transcript | 1,044 | 1,532 | 2,806 | 5,184 |
| Staff student search | 795 | 1,370 | 2,192 | 4,387 |
| Staff class roster | 712 | 1,321 | 2,387 | 4,400 |
| Report Studio catalog | 738 | 1,346 | 2,206 | 4,269 |
| Student registration, review and confirm (write) | 1,964 | 3,162 | 5,697 | 9,531 |
| Requests completed in 60 s | 2,193 | 2,235 | 761 | 785 |

Throughput at 10,000 students matched 3,000 students on both engines (about 2,200 requests a minute on MariaDB, about 750 on PostgreSQL), so the larger term did not slow individual requests; the p95 is queueing for the 12 PHP workers or the half-core database. At 25 users on MariaDB every read but the transcript (1.04 s) met the 1.0 s budget and the write met its 2.0 s budget (1.96 s); at 50 users both missed, as on the same day's 3,000-student rerun in round 3. The remedy is capacity, not a query change: see [sizing](supported-databases.md#sizing).

PostgreSQL, 3,000 students, 6 server workers:

| Route | 25 users p50 / p95 / max | 50 users p50 / p95 / max | Mean server time (statements) |
| --- | --- | --- | --- |
| Student registration page | 1,622 / 2,618 / 3,302 | 3,710 / 5,104 / 6,011 | 360 ms (14) |
| Registration context | 1,592 / 2,487 / 2,929 | 3,584 / 4,708 / 6,438 | 286 ms (4) |
| Account context | 1,688 / 2,698 / 3,602 | 3,602 / 5,004 / 7,695 | 331 ms (20) |
| Timetable | 1,580 / 2,486 / 3,803 | 3,469 / 4,715 / 7,996 | 250 ms (16) |
| Unofficial transcript | 2,095 / 3,211 / 3,388 | 4,197 / 5,205 / 7,313 | 788 ms (205) |
| Staff student search | 1,423 / 2,705 / 3,704 | 3,414 / 4,400 / 6,192 | 197 ms (3) |
| Staff class roster | 1,521 / 2,688 / 4,383 | 3,503 / 4,192 / 7,993 | 285 ms (19) |
| Report Studio catalog | 1,690 / 2,498 / 3,010 | 3,502 / 4,594 / 5,604 | 284 ms (13) |
| Student registration, review and confirm (write) | 5,127 / 6,596 / 6,770 | 8,678 / 10,690 / 11,294 | 1,026 ms (110) + 1,269 ms (267) |

About 720 requests completed in each 60-second level, with no failures, and every confirmed registration was recorded once and billed exactly.

On PostgreSQL the half-core database is the limit. Mean server time per request was 200 to 360 ms for most reads (790 ms for the transcript), about 50 ms of which was opening the connection. The system therefore saturated at about 12 requests a second, and with 25 or 50 people waiting the p95 is queueing time. The reads do not meet the budget in this container. See [sizing](supported-databases.md#sizing).

### Registration rush

`tests/Support/RegistrationRushWorker.php` processes start together on a file signal. Each runs its share of registrations, waitlist joins and drops against 200 sections that each have one or two seats and a FIFO waitlist. The pool is 2,000 students who each already hold one roomy section. A stale reviewed version is resubmitted up to three times, as a person would.

| Engine | Workers | Operations | Wall time | Accepted | Refused | Storage errors | Latency p50 / p95 / max |
| --- | --- | --- | --- | --- | --- | --- | --- |
| MariaDB | 50 | 1,250 | 30.7 s (40.7 operations/s) | 297 registrations (295 distinct seats), 111 waitlist joins, 110 drops | 710 registrations and 22 waitlist joins: 586 domain refusals (section full, term limit) and 146 validation refusals | 0 | registrations 667 / 3,494 / 6,263 ms; waitlist joins 3,933 / 12,224 / 18,095 ms |
| PostgreSQL | 8 (the 20-connection cap, with about 10 connections used by other services) | 624 | 30.9 s (20.2 operations/s) | 263 registrations (262 distinct seats), 36 waitlist joins, 63 drops | 234 registrations and 28 waitlist joins: 208 domain refusals and 54 validation refusals | 0 | registrations 340 / 897 / 1,802 ms; waitlist joins 1,103 / 2,265 / 2,550 ms |

Both engines kept every invariant. No section was oversold, no student held a seat twice, and every final-seat enrollment matched a distinct accepted registration. Balances equalled section fees, and every refusal was a clean domain or validation refusal; no deadlock or lock timeout reached a person. Two accepted requests asked again for a seat the student already held. They returned the original registration without creating a second, so the test counts distinct seats.

Those were the first measurements (round 2). Each registration then took an exclusive lock on its term's record, so every registration in a term committed one at a time. Round 3 changed that lock; see [term lock](#term-lock) below.

### Term lock

**What it protects.** A registration, drop, section change or waitlist request reads term-wide rules that must not change partway through the decision: the registration window and course limit (`sis_reg_windows`), the term and section drop policies and the term calendar, and the graduate-course registration policy. Waitlist requests also read current access. Publishing any of those rules must wait until every decision that read the old version has committed, and every decision that starts afterwards must read the new one. Seats, duplicate registrations and charges are protected separately, by the section, student and account locks; the term lock was never what kept a seat from being sold twice.

**Design.** The term lock is now a reader/writer lock, the standard pattern for this case. Decisions take a **shared** lock on the term record and on the policy rows they read: PostgreSQL `FOR SHARE`, MariaDB and MySQL `LOCK IN SHARE MODE`. Many registrations can hold it at once. Publishing a registration window, a drop policy or the graduate policy, and changing roles or permissions, still take the **exclusive** lock, which waits for every shared holder to commit and blocks new ones until the publication commits. A registration that read the old window and has not yet locked it is still refused with "The registration window changed" and reviews again. SQLite serializes writers at the database, so it is unchanged. Oracle has no shared row lock and keeps the exclusive one. A transaction never upgrades a row it holds shared to exclusive, because two transactions doing that deadlock. `SqlRecords` refuses the attempt with a `LogicException`, and the whole PHP suite runs with that check.

The census run, enrollment-load determination, transfer credit, hiatus impact, aid and other staff workflows still take the term lock exclusively. They are not rush paths.

**Lock order.** Every path takes its locks in this order, never backwards:

1. Access state, shared (waitlist requests only; role changes take it exclusively first).
2. Student, then person.
3. Sections, in identity order, then section classifications.
4. Course.
5. Section waitlist state.
6. Term, shared, then the registration window, shared (registration and waitlist), or the section and term drop policies, shared (drop and section change).
7. Graduate registration policy counter, shared.
8. History stream heads, the general ledger gate (exclusive), then account balance and entry heads.

Publishers take the section (drop policy) and then the term exclusively before the policy row, so they never hold a policy row while waiting for the term.

**MariaDB and MySQL isolation.** The first MariaDB rush with the shared lock failed: about 2,800 history appends hit deadlocks and one reached a person. Under the server default `REPEATABLE READ`, each history append's locking read of a row that does not exist yet (the new operation receipt, a new stream) also locks the index gap after it. Receipts use time-ordered ULIDs, so concurrent appends lock the same gap and deadlock when they insert. The exclusive term lock had hidden this by letting only one registration append at a time; registrations in different terms, or a registration beside a payment, could already meet it. etsis connections to MariaDB and MySQL now set `READ COMMITTED` for the session (`MysqlConnection`), as PostgreSQL uses by default. Gap locks are then not taken for those reads, and every decision still relies on its explicit row locks. Readers that need one snapshot (Report Studio, the PostgreSQL converter, the backup dump) already set their own isolation.

**Before and after** (round 3, same machine and fixture: 200 final-seat sections, 2,000 students; "before" is the committed round 2 code):

| Engine | Code | Workers / operations | Wall time | Accepted registrations a second | Accepted | Storage errors | Registration p50 / p95 / max | Waitlist join p95 | Drop p95 |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| MariaDB | before | 50 / 1,250 | 30.0 s | 9.9 | 297 registrations (295 distinct seats), 113 waitlist joins, 110 drops | 0 | 941 / 3,402 / 5,594 ms | 17,002 ms (max 22.5 s) | 3,917 ms |
| MariaDB | after | 50 / 1,250 | 14.4 s | 20.6 | 296 registrations (295 distinct seats), 93 waitlist joins, 110 drops | 0 | 1,344 / 2,540 / 4,097 ms | 1,114 ms | 2,911 ms |
| PostgreSQL | before | 8 / 624 | 26.9 s | 9.8 | 263 registrations, 36 waitlist joins, 63 drops | 0 | 274 / 698 / 1,819 ms | 1,666 ms | 1,214 ms |
| PostgreSQL | after | 8 / 624 | 26.1 s | 10.1 | 263 registrations, 37 waitlist joins, 63 drops | 0 | 560 / 775 / 2,133 ms | 371 ms | 878 ms |

The "before" MariaDB row matches round 2 (11.4 accepted a second, waitlist joins 12.2 s p95). A first "before" run on the same day did not finish: after a long wait behind the term lock, one worker's history read went past its time limit (`HistoryReadLimitException`), which the rush counts as a failure. With the shared lock, MariaDB finished the same work in half the time and accepted twice as many registrations a second, and waitlist joins no longer queue behind every registration in the term (17.0 s to 1.1 s at p95). On the half-core PostgreSQL with 8 workers the server CPU is the limit, so throughput barely moved, but waitlist joins and drops waited less. Every run kept every invariant: no oversold section, no duplicate seat, balances equal to section fees, and no deadlock or lock timeout reached a person.

**Rush with a 10,000-student pool, December 31** (the same 200 final-seat sections, every student already holding one roomy section, current code):

| Engine | Workers / operations | Wall time | Accepted registrations a second | Accepted | Retries / storage errors | Registration p50 / p95 / max | Waitlist join p95 | Drop p95 |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| MariaDB | 50 / 1,250 | 24.1 s | 12.3 | 296 registrations (295 distinct seats), 92 waitlist joins, 113 drops | 0 / 0 | 2,231 / 3,780 / 5,402 ms | 1,271 ms | 3,126 ms |
| PostgreSQL | 8 / 624 | 33.7 s | 7.8 | 264 registrations, 35 waitlist joins, 65 drops | 0 / 0 | 696 / 1,096 / 2,571 ms | 212 ms | 1,122 ms |

Every invariant held at full size. With five times the students and enrollments in the database, the MariaDB rush took 24 s where the 2,000-student pool took 14 s: the serial general ledger gate (below) took about 60 ms per posting instead of about 35 ms. Waitlist joins, which do not post money, stayed near 1.3 s at p95.

What still runs one at a time is the end of each decision that posts money: the general ledger gate (`sis_gl_gate`) is exclusive because each posting extends the accounting period's hash chain. That is why a MariaDB registration's p50 rose while throughput doubled: 50 workers now reach the gate together instead of queueing at the term. On the half-core PostgreSQL with 8 workers, the server CPU remains the limit.

### Fixes

| Problem | Fix | Before | After |
| --- | --- | --- | --- |
| The Report Studio catalog ran one permission query for every field of every dataset | `RelationalReportService::catalog()` decides each duty once per catalog. Which datasets and fields are shown does not change | 789 permission queries, 13.9 s server time per request (PostgreSQL, half core) | 13 queries, 0.21 s |
| `SqlRecords::tableExists()` listed every table in the schema, about 375 rows from `information_schema`, on every call. Event-history adapters and projection verifiers call it on ordinary reads | One targeted lookup per call, still never cached, so a table created or dropped in the same process is seen at once | about 40 ms per call on PostgreSQL; transcript view 670 ms database time | about 2 ms; transcript view 245 ms |

| Registrations, drops, section changes and waitlist requests in one term committed one at a time behind an exclusive term lock | Shared term and policy-row locks for decisions; exclusive only for publishing and access changes ([term lock](#term-lock)) | MariaDB rush: 9.9 accepted registrations a second, waitlist join p95 17.0 s | 20.6 a second, waitlist join p95 1.1 s |
| MariaDB and MySQL sessions at `REPEATABLE READ` deadlocked concurrent history appends on index gap locks | `MysqlConnection` sets `READ COMMITTED` per session | about 2,800 deadlocked appends and one storage error reaching a person in a 50-worker rush with the shared lock | none |
| At 10,000 accounts a financial report's readiness statement could outlast a statement time limit, and the database error reached the caller instead of a report refusal | `SqlReportResultReader` bounds each PostgreSQL statement by the report's work limit (transaction-local `statement_timeout`) and turns a server time-limit stop into the calm "reached its work limit" refusal, with nothing kept | second 10,000-student PostgreSQL run: `PDOException` (57014) out of the accounts export | third run: the export completed in 4.0 s; a forced one-second limit is refused cleanly in `ReportReadTimeLimitTest` |

Regression tests: `RelationalReportTest::testTheCatalogDecidesEachDutyOnceAndStillHidesUngrantedSources` fails on the previous code; `tests/Unit/SqlRecordsTableExistsTest.php` checks case-insensitive matching, base tables only and later schema changes. `tests/Integration/SharedRowLockTest.php` checks each engine's shared-lock SQL and the refused upgrade on SQLite, and on PostgreSQL and MariaDB that two readers hold a term together, that a writer waits for them and readers wait for a writer, and that MariaDB sessions read committed data. `RegistrationConcurrencyTest::testAWindowPublicationWaitsForARegistrationInProgressWhileOtherRegistrationsProceed` pauses a real registration before commit, then checks that another registration's window check proceeds, that publishing a new window times out waiting, and that the next registration uses the published window. `SharedRowLockTest::testEveryPolicyPublisherWaitsForADecisionInProgressAndTheNextDecisionSeesItsChange` holds the shared locks a registration, waitlist decision or drop takes, then checks on a second connection that the registration-window, drop-policy, offering-amendment, role and graduate-policy publishers each time out waiting, and that the next decision waits for a publication and reads its new version. Four SQLite tests that used to publish a change inside the registration's or withdrawal's own transaction (`GraduateRegistrationTest`, `RegistrationCompletionBoundaryTest`, `PrerequisiteCompletionWindowTest`, `WithdrawalCreditTest`) now expect that nested change to be refused, and still check that nothing from either one is kept; the native tests above cover the real case, a publisher on its own connection.

### Still open

- Each decision that posts a charge or refund still takes the general ledger gate exclusively, because every posting extends the accounting period's hash chain. That is now the step that runs one at a time during a rush.
- A census batch holds its term exclusively, so late registrations wait for it; keep the default batch of 100 while registration is open. The census locks the term before each student, while a registration locks the student before the term, so a census batch and a registration for the same student can deadlock; the database rolls one back. This was already so before round 3.
- Prior terms were not built, so transcripts and standing ran on current-term records; long records are measured separately under [long histories](#long-histories).
- On the half-core PostgreSQL with 32 MB of `shared_buffers`, a financial report's readiness check reads about 8,000 stream pages at 10,000 accounts (about 3 s). It is bounded and refused cleanly past the report's work limit; give production PostgreSQL ordinary memory (see [sizing](supported-databases.md#sizing)).
- The unofficial transcript still runs about 200 statements for a four-course record, and the registration review and confirm about 110 and 210 to 440. They met the budgets at 25 users; they grow with record length.
- The development machine's disk (a USB SSD holding both `/` and `/home`) takes about 50 to 60 ms per forced write under load, whether nearly full or not. On it, the fresh-install check in `AlphaInstallTest` passes its 30-second migration limit inside DDEV on the committed and current code alike: SQLite commits each of the 329 migrations with forced writes. On the host, whose `/tmp` is in memory, it passes in about two seconds. The same disk made the native harness's PostgreSQL `CREATE DATABASE` and `DROP DATABASE` pass its 5- and 15-second limits, which failed a fixture and left interrupted drops marked invalid in three full runs. Both now run under one 120-second bound (`NativeQualificationDatabase::CONTROL_STATEMENT_TIMEOUT`, checked by `NativeQualificationControlTimeoutTest`), and the full native PostgreSQL run then passed with nothing left behind.

## Run the selected cases

The December 13, 2026 rerun passed all **191 distinct recovery cases** then selected by `phpunit.native.xml`
on the local development PostgreSQL server. The cases ran in sequential batches with disposable
database leases. The run manifest was checked against PHPUnit's full case list, including data
sets, and overlapping reruns were counted once. The native fresh-install and encrypted
backup/restore cases also passed separately.

The suite then added six archived registered-credit and CEU correction cases, bringing its
current selection to **197 cases**. All six passed on SQLite and in the latest isolated
PostgreSQL run with 116 assertions. They cover exact receipt recovery, audit rollback,
bounded correction history, source receipts, mid-read authority changes and routing recovery after re-registration.
The CEU case verifies that the replacement offering
can carry a different ceiling without changing the original archive. Use the native environment
below with `--filter 'RemovedAttemptArchiveTest|ArchivedCeuAwardTest'`.

Use the project's configured PHP interpreter with PDO SQLite for the fictional seed and the PDO driver selected by `.env` (`mysql` or `pgsql`). Process-loss cases require POSIX signals. The current runner is `phpunit.native.xml`; `phpunit.mysql.xml` and the MySQL-specific opt-in names have been replaced rather than retained as development-era aliases.

If `.env` uses a container hostname and PHP runs on the host, set `ETSIS_QUALIFICATION_ENDPOINT` to the explicitly published loopback endpoint, `127.0.0.1:PORT`. This changes only the host/port used by the test process. It preserves the configured database identity, runtime credentials and `.env` itself. Never repoint the application to the retained MariaDB rollback source to run fixtures.

For PostgreSQL, keep the application role free of `CREATEDB`. Supply `ETSIS_QUALIFICATION_CONTROL_FILE`, a private mode-0600 JSON file with `username` and `password` for a trusted development database-creation operator. The parent uses those credentials only to create an empty database owned by the application role and remove that exact owned database afterward. Use the database-creation identity declared for that server; do not assume its name is `postgres` or reuse an application identity without creation privileges. The control connection selects the maintenance database `postgres` on the same configured server; neither host/port nor database selection can be overridden by the credential file. Control credentials never reach workers. Prepare this secret through the institution's private tooling, outside source control and process arguments, with a private parent directory.

For the currently configured host interpreter, PDO PostgreSQL is a project-private module. The private directory `storage/framework/runtime/php84-pgsql/qualification-ini/` contains an INI file pointing at that module. Extending the normal scanned INI directories loads it in both the parent and its children:

```sh
ETSIS_WORKFLOW_NATIVE_QUALIFICATION=1 \
ETSIS_QUALIFICATION_ENDPOINT='127.0.0.1:54329' \
ETSIS_QUALIFICATION_CONTROL_FILE='/absolute/private/control.json' \
PHP_INI_SCAN_DIR='/etc/php84/conf.d:/absolute/project/storage/framework/runtime/php84-pgsql/qualification-ini' \
XDEBUG_MODE=off timeout --kill-after=10s 45s nice -n 19 \
    /usr/local/bin/php84 -d memory_limit=128M -d zend.exception_ignore_args=1 \
    vendor/bin/phpunit -c phpunit.native.xml \
    --filter RegistrationConcurrencyTest --stop-on-error --stop-on-failure
```

This command selects registration contention and stream position checks. Run other suites in
sequential method batches within the outer deadline. Adapt paths to the configured interpreter.
Installations that already load PDO PostgreSQL need no extra INI directory. For a MySQL-family
development installation, omit the PostgreSQL control file and extension setup. Its configured
user needs permission to create and remove a disposable database. The selected MySQL branch
retains its existing schema-copy and seed checks. The current rerun covers PostgreSQL.

Selecting the native configuration without `ETSIS_WORKFLOW_NATIVE_QUALIFICATION=1` fails before
environment and database access. The ordinary configuration continues using disposable SQLite
fixtures. Use `--list-tests` with `phpunit.native.xml` to inspect its selected recovery and archive
cases, then use `--filter` to run a case or batch. Each invocation manages its own disposable
database leases.

For the graduate extension, use the same environment and run these filters **sequentially**, each with a thirty-five-second deadline and the existing cleanup grace period:

```text
GraduateWorkflowRecoveryTest::testPolicyPublication
GraduateWorkflowRecoveryTest::testApprovalAndRevocation
GraduateWorkflowRecoveryTest::test(ConcurrentApproval|AdvisorRevocationAndRegistrar)
GraduateWorkflowRecoveryTest::test(ReviewedGraduateRegistration|RegistrationAndAdvisorRevocation|RaisedGpaFloor|EveryCompletedGraduate)
```

Pass one filter to `--filter` per invocation. These select 1, 4, 4 and 5 cases respectively. Keep the two-worker, memory, server and SQL limits; increasing parallelism is unnecessary.

The parent is capped at 128 MiB. At most two children run concurrently, each limited to 96 MiB, ten seconds and private stdin waits. Protocol waits stop after four seconds; lock waits after three seconds. PostgreSQL also enforces five-second statement and eight-second idle-transaction timeouts. The existing PostgreSQL service remains limited to 256 MiB and half a CPU. Keep the external deadline's cleanup grace period.

## Verified archive, privacy and billing decisions

The isolated PostgreSQL archive and received-privacy tests passed seven cases with 48 assertions. They retained a fictional mark’s original attribution after a void, verified the prior receipt, and preserved the student’s enrollment and financial rows. The received-privacy cases preserved independent online choices and later corrections through interrupted confirmations.

Two further PostgreSQL cases passed with 16 assertions. A fictional archived mark with a repeated void failed history verification, and a fictional legacy hold verification and its retraction remained recoverable after lost replies. Three connected browser journeys verified attribution for current, withdrawn and early-removed registrations.

SQLite, PostgreSQL and MariaDB each passed the 51-mark archive check with 17 assertions. The check walks all three pages, refuses a cursor belonging to a different student and attributes the final fictional attendance mark. The original archive, current enrollment, academic credit and account records remain intact.

Each database also passed the 20-record coursework reuse check with 32 assertions and the linked enrollment and credit reinstatement check with 23 assertions. The coursework check refuses a damaged member or group receipt after audit and preserves a later revocation. The reinstatement check refuses damage to either operation receipt and preserves the original drop and account records.

The self-booking and signed-agreement recovery cases passed three tests with 33 assertions. The capped tuition case passed eight assertions covering the retained invoice, a later registration and the original and current tuition comparison. These runs used fictional records in disposable databases.

## Isolation and schema fidelity

`NativeQualificationDatabase` owns one unpredictable `etsis_qualify_…` database, reused across the selected cases. It rejects application-database targets, mismatched driver/DSN families, ambiguous DSNs, unsafe identifiers and invalid mapped endpoints. A private lease is written before creation. A random marker inside the created database binds it to this invocation; workers verify both their selected database and the marker before handling any command. Fixture objects refuse serialization and redact debugging output.

The PostgreSQL schema reader uses a separately connected, explicitly read-only application connection. It reads only system-catalog DDL for the declared fixture tables. It copies native column types, defaults, primary/check constraints, indexes and foreign keys into the empty fixture. Following the installed-schema normalization, collatable columns must use the ordinary PostgreSQL default; unexpected custom collations stop qualification rather than introducing a conversion-specific collation into the fixture. PostgreSQL 18's separate NOT NULL metadata is represented by the copied column declarations. The 215-table fixture retains the installed SIS definitions; its six-field fictional sign-in scaffold uses the installed identity-key type/collation. Password authentication is outside this scaffold's coverage.

PostgreSQL seeds follow the verified foreign-key dependency order. Normal foreign-key enforcement stays enabled throughout copying, resetting, seeding and workflow execution. Resets truncate the complete declared fixture table set without `CASCADE`, then insert bounded fictional rows in one transaction. Cyclic/external dependencies and unsupported serial/generated SIS columns stop qualification instead of silently weakening the schema. The source's protected data, custom collations and tables remain unchanged.

The MySQL-family branch continues using installed `SHOW CREATE TABLE` DDL, bounded fictional seeds, explicit relationship validation and restored foreign-key enforcement before workflow execution. No application rows enter either branch. Both branches bound inventories to 400 tables, fewer than 1,000 seed rows per table and 2,000 total seed rows. Only fictional keys/configuration cross the private worker pipes. Connection exceptions and command/proof payloads stay out of output.

## Qualified workflows

The same workflow services used by the application exercise:

- Two connections competing for the final seat, and two retries of the same registration, with one enrollment and one charge.
- Two connections attempting overlapping sections for the same student. PostgreSQL confirmed a lock wait before the competing request proceeded. A committed registration blocked the overlap. When the first worker stopped before commit, the competitor enrolled, leaving one academic credit and its charge. The full registration contention selection passed five PostgreSQL tests with 40 assertions. The two overlap cases also passed on SQLite with 17 assertions.
- Termination before commit, preserved course/offering publications, the complete 25-student reviewed batch and original receipts after later drops/new registrations.
- Waitlist priority, atomic registration/academic/billing completion and one private notification; owner deletion persists after an accepted retry.
- Interrupted early drops, protected seats/charge reversals and retries that cannot remove a later enrollment.
- Recorded payment/drop/refund recovery, competing full-refund claims, exact payment allowances and original receipts after later postings.
- Composite `UNIQUE(stream_id, position)` enforcement: different row/event IDs cannot duplicate an existing stream position, and rejection preserves all recorded facts.

These are SIS recorded-money checks. Provider checkout, actual cash movement, settlement, full authentication, independent security/accessibility review, larger cohorts and full restore remain outside this qualification.

## Admissions and academic recovery

`AcademicAdmissionsRecoveryTest` adds nine cases that run unchanged against disposable SQLite or the selected native server. The private parent/worker factory supplies the same application services; it contains no alternate business rules or fixture creation. Each case uses at most two live workers and the existing time, memory, connection, statement and lock limits.

| Workflow | Qualified behavior |
| --- | --- |
| Direct submitted application → planned-program correction → acceptance → matriculation | Terminate each of the three decisions at its final staged audit boundary. Another connection sees no partial history, current projection, update or receipt; termination rolls the operation back. Lose an accepted reply and retry the original proof. Original intake/submission and canonical person remain intact; stale original-program acceptance fails. All three original confirmations still return their exact receipts after matriculation and review expiry. |
| Concurrent retries of one matriculation | Two connections submit the same reviewed confirmation. Both receive the same accepted result, with one canonical person, one student and one program pursuit. Subsequent original retry changes no facts. |
| Independent approval of an institutional grade or combined grade/academic-unit correction | Requesting the correction leaves the posted grade unchanged. Terminate the approver after staged history/request/credit writes, then lose a successful reply. The eventual approval applies once, keeps accepted offering references and original registered units, and leaves financial postings/accounts intact. An accepted retry cannot overwrite a later pending academic request. |
| Two independent officers approve the same pending grade correction | If the first officer commits, the competing reviewed intent is rejected. If the first process dies before commit, the second officer can accept. One resolved request and one corrected academic version remain; the winning intent stays retryable. Expected concurrency conflicts use the worker's fixed rejected result; unexpected exceptions still fail the worker. |
| Transfer amendment, followed by a later void | Terminate an amendment at its staged boundary and lose its committed reply. The accepted credit/grade and retained receiving-course publication agree. Original amendment retry returns its exact receipt after expiry without undoing the later void or changing financial facts. |

Final selected academic/application verifiers reuse the ordinary protected readers against the native projections. Comparisons now include application/intake/update/revision/submission rows, grade-change requests and transfer/receipt routing alongside the existing academic, financial, person and event fingerprints. No raw institutional data, exception body, credential, review proof or private decision reason is logged. Source schema metadata is read separately; all business writes occur in the owned fictional database.

The admissions cases use direct applications, genuine protected person/application/decision/matriculation events and the existing fictional linked-account scaffold. The grade cases use real reviewed course/offering publications and initial grades, then the fixture's explicit independent-approval policy. Transfer work begins with a genuine recorded award. These checks do not qualify production sign-in/role deployment, shared/program-specific forms, document/PDF retention, resubmission, every grade/CEU/closed-attempt policy, student-selected credits, actual external payments or award/graduation decisions. The separate [fresh-install checks](fresh-install-qualification.md) cover real initial account access; broader institutional release acceptance remains open.

## Coordinated waitlist recovery

A 100-place queue and 25-student registration batch passed on SQLite, PostgreSQL and MariaDB. Terminating the worker before commit preserved the queue, protected history, academic records and charges. Retrying registered exactly the first 25 students. The original last-page cursor still showed the same 20 requests with updated positions, and retrying the accepted command preserved all resulting facts.

The coordinator reuses the verified queue within its locked transaction. Each staged seat checks the protected stream head and current projection. A full replay after the final audit rejects damage to an earlier event and rolls back the entire group within the existing bounds.

`CoordinatedWaitlistRecoveryTest` covers registration, queue, academic-source, account and owner-notification services. The fixture accepts requests in reverse student-identity order, so FIFO completion differs from canonical lock and proof ordering. An early drop frees the fictional section before group review. The selected course and offering are protected publications.

| Cases | Qualified behavior |
| --- | --- |
| Five-student staged interruption and committed reply loss (two cases) | Another connection sees no staged group facts. Termination rolls back the complete pending group, preserving all five requests. Original confirmation eventually accepts the group once in FIFO order with one academic credit, original published references, charge and private notice per student. A later real drop, owner notice deletion, replacement registration and one-day review expiry leave the original accepted receipt unchanged; retry restores no enrollment, charge or notice. |
| Duplicate three-student confirmations (one case) | A second connection waits for the first transaction, then returns the same accepted group receipt. Queue, credits, charges and notices are applied once. |
| Overlapping two/three-student prefixes (two cases) | An accepted smaller prefix leaves the third request waiting and makes the old larger proof stale. Terminating the smaller prefix allows the larger group to accept; its receipt cannot be replaced by the original smaller command. |
| Ordinary later registration against a two-student prefix (two cases) | If the group commits, the third request becomes oldest and can register. If the group dies, ordinary registration cannot skip the earlier requests; all three remain waiting without partial enrollment/notices. |
| Reviewed priority bypass against a two-student prefix (two cases) | Group completion invalidates the older bypass proof. Group rollback preserves the original reviewed exception's queue boundary, allowing the bypass with retained explicit evidence while the earlier requests remain waiting. An ordinary group never implies bypass authority. |
| Private worker bootstrap with unavailable inherited application path (one case) | A two-student confirmation succeeds using only private minimal bootstrap/configuration and a plain fallback translator. It does not load the institution's application providers to translate the selected-predecessor explanation. |

Every native competing case waits for PostgreSQL to report the second worker's `wait_event_type = Lock` before releasing or terminating the first worker. A one-second bounded metadata poll selects only that worker's fixed `application_name` in the owned current database. It reads no query text, private parameters or unrelated application sessions. SQLite runs the same business scenarios without this PostgreSQL-specific observation.

The original private worker protocol, two-worker cap and time/memory limits remain in force. The parent supplies a fixed minimal bootstrap and locale-domain configuration in its mode-0700 directory; teardown removes these exact files. Workers register a fallback translator, keeping the real service translation calls intact. Expected validation, domain and concurrency refusals return a fixed rejected result; unexpected exceptions still fail with no exception body. Reviewed bypass inputs and all fictional proofs remain in private stdin. The fixture uses its existing access-policy scaffold; full deployed sign-in/role, large-cohort, long-lived queue and retention/restore acceptance remain separate.

## Waitlist scale and scheduled-offer contention

On December 26, 2026, the seven `WaitlistScaleTest` cases and six new `WaitlistOfferContentionTest` cases (four scenarios, two of them with a committed and an interrupted first run) passed on **PostgreSQL 18** and **MariaDB 11.8.8**, as well as on disposable SQLite. Both test files are in `phpunit.native.xml`.

| Cases | Qualified behavior |
| --- | --- |
| Full 100-request queue (one case) | Offered seat by seat through registrations, drops and expiries: offers always go to the earliest waiting requests in policy order and never exceed open seats, and an immediate rerun records nothing. 100 offers, 34 registrations and 66 expiries, with one private notice per request. |
| 100-request lottery (one case) | Drawn once after its draw time; offers follow the draw, with the priority group first. |
| Ninety requests in three priority groups (one case) | Group order holds through offers and expiries. |
| Paging, ineligible requests and a failing section (three cases) | One scheduled run reaches every section across several pages; an eligible request behind thirty ineligible ones receives the open seat; a section whose history cannot be verified during a run is retried by the next run without repeating the others. |
| Reserved history (one case) | After the last permitted policy change, fifty-one waiting requests still resolve completely within the 2,000-event stream; a later policy change is refused without recording anything. |
| Competing scheduled runs (two cases) | The first run pauses inside its section transaction with two offers staged; no other connection sees them. A second run waits for the section lock. If the first commits, the second offers nothing; if the first dies, the second makes the same two offers. Either way each open seat is offered once, with one notice per offer. |
| Registration racing a staged offer (two cases) | An ordinary registration by a student outside the queue waits for the staged offer's lock and is refused whether that offer commits or dies; the seat never goes to the outsider, and a later run makes the offer if the first run died. |
| Run interrupted between sections (one case) | The run commits the first section, then dies inside the second. The committed offer stays; the next run offers the other two sections without repeating the first. |
| Two full runs at once over twelve sections (one case) | Two unpaused runs, five sections per page, together offer each of the twelve sections exactly once, with nothing unavailable. |

On PostgreSQL every competing case waits until the second worker reports `wait_event_type = Lock` before the first worker continues or is terminated, as in the [coordinated waitlist cases](#coordinated-waitlist-recovery). MariaDB runs the same scenarios without that observation.

Several scale cases take longer than the thirty-five-second deadline used for recovery batches, because they build and resolve full queues one request at a time. Run them one filter per invocation with a 300-second outer deadline (`timeout --kill-after=10s 300s`, otherwise the command shown under [Run the selected cases](#run-the-selected-cases)):

```text
WaitlistOfferContentionTest::testCompetingScheduledRuns
WaitlistOfferContentionTest::testARegistrationRacing
WaitlistOfferContentionTest::test(AnInterruptedRun|TwoFullRuns)
WaitlistScaleTest::test(OneScheduledRun|AnEligibleRequestBehind|ASectionThatFails)
WaitlistScaleTest::testPolicyChangesCannotSpend
WaitlistScaleTest::testAHundredRequestLottery
WaitlistScaleTest::testPriorityGroupsKeep
WaitlistScaleTest::testAFullHundredRequestQueue
```

On PostgreSQL the eight invocations passed **13 cases / 1,410 assertions**, run sequentially: the contention batches in 13.5, 13.8 and 19.1 seconds, the three shorter scale cases in 19.3 seconds, and the reserved-history, lottery, priority-group and full-queue cases in 76.5, 33.9, 50.5 and 86.4 seconds. Peak PHP allocation was **62.5 MiB**; the PostgreSQL service kept its 256 MiB and half-CPU limit.

On MariaDB the same **13 cases / 1,410 assertions** passed, one filter per invocation, the longest in 126.5 seconds (reserved history), with the same peak allocation. MariaDB needs a MySQL-family environment: the run used a private copy of the project whose own `.env` pointed at a new database on the development MariaDB server, migrated with the current migrations, so the application's `.env` never changed.

After the [scheduled offer run](#scheduled-offer-run-at-term-scale) began selecting sections, on December 27, 2026 the same eight invocations passed again on PostgreSQL and on MariaDB (a new private copy and a freshly migrated MariaDB database, removed afterward). The new `WaitlistOfferScheduleTest` also passed on both: **5 cases / 32 assertions** in one invocation, run as `--filter WaitlistOfferScheduleTest`. Contention batches took 7 to 14 seconds on PostgreSQL and 33 to 49 seconds on MariaDB; the longest scale case took 63 seconds and 93 seconds respectively.

The PostgreSQL configured database was compared before and after with a read-only fingerprint of every table: **339 tables / 1,350 rows**, with unchanged contents, unchanged application role flags and **zero** remaining `etsis_qualify_…` databases. Temporary control credentials were removed afterward. The MariaDB run used a separate, freshly migrated database on the development MariaDB server, never the retained rollback database, and that database was removed afterward along with every generated qualification database. The [scheduled offer run at term scale](#scheduled-offer-run-at-term-scale) is measured below. MySQL 8 and production traffic remain separate work.

## Scheduled offer run at term scale

On December 27, 2026, the scheduled offer run was measured against a fictional institution-sized term on **PostgreSQL 18.7**, the development application's engine. This is a fixture measurement, not production load from an institution.

**Fixture.** `WaitlistTermScaleMeasurementTest` builds the term through the ordinary write paths: section and course records, student records, registrations, staff-reviewed policies, owner-reviewed waitlist requests and drops. No history is written directly. The default term has:

- **3,000 sections**, 1,000 of them full, with capacities of one to three
- **22,270 waiting requests**, 5 to 40 per full section, from 7,424 students who each wait in about three sections
- a policy mix across the full sections: half first-accepted with 48-hour offers, 15% priority groups, 10% lotteries due before the run, 5% lotteries drawn later, 10% one-hour offers that expire before the run, and 10% first-come with no offers
- 100 offers made by an earlier run and lapsed by the time of the measured run, and 100 seats freed by drops since then

Building the term took about **30 minutes**, measured separately from the runs. Sizes, the seed and the share of each kind are set with `ETSIS_WAITLIST_TERM_*` variables, so smaller terms build in a minute or two.

**Measured runs.** Each run calls the service the console command calls, with the same arguments the scheduler passes (`--limit=100`, every page). Times are wall-clock seconds for the whole run. "Section" times cover one section's transaction, which is also how long that section's seat lock is held.

| Run | Before: sections, seconds | After: sections, seconds | Section lock p50 / p95 / max (after) | Statements (before → after) |
|---|---|---|---|---|
| Busy minute: 100 lotteries drawn, 100 offers expired, 200 offers made | 1,000 sections, **29.2 s** | 250 sections, **11.6 s** | 36 / 90 / 595 ms | 22,475 → 12,648 |
| Idle minute: nothing due | 1,000 sections, **21.9 s** | 0 sections, **0.18 s** | none | 13,916 → 4 |
| Hourly every-section pass (new) | none | 1,000 sections, **24.1 s** | 17 / 46 / 844 ms | 14,916 |

Both versions recorded the same decisions in the busy run. Every remaining offer went to the earliest waiting requests in policy order and never beyond the open seats. An immediate rerun recorded nothing. Peak PHP allocation was **78 MiB** in both versions.

**What was slow and why.** Every minute, the run replayed and verified the full sealed history of every section with waiting requests: about 16 statements, one decryption per recorded event and a projection check per section. It did this whether or not anything was due. In an idle minute, 1,000 waitlisted sections cost about 22 seconds of work, and that cost grows with the number of waitlisted sections, not with the work due. PHP time (8 s) and statement time (4 s) account for only part of the wall time. The rest was waiting on the database service, which is capped at half a CPU.

**What changed.** Each waitlist change now also stores three plain facts beside the sealed state, in the same transaction: the earliest pending lottery draw or offer deadline, whether the policy offers seats, and how many recorded offers hold seats. The migration `20261227000002_AddSisWaitlistOfferSchedule` adds these columns. The minute run selects only sections that may have work: an arrived deadline or draw time, a seat-offering policy whose capacity exceeds counted enrollments plus held offers, or facts not yet recorded. That selection is one query of about **11 ms** over the whole term (a hash join over entries, states and sections, with the enrollment-count index used only for candidates). It is a superset of the sections where a run records anything, so skipped sections would have recorded nothing.

**Coverage of skipped sections.** A new hourly pass, `--every-section`, verifies every section with waiting requests as the old minute run did and corrects any stored facts that differ from the verified history. Facts that are missing count as due, so states saved before the migration are picked up by the next run and recorded then. The new `WaitlistOfferScheduleTest` covers facts after every change, selection, lotteries, missing facts and wrong facts. It passes on SQLite, PostgreSQL and MariaDB.

**Scheduler fit.** The kernel runs the narrow pass every minute and the every-section pass hourly. Each is limited to one instance, and the scheduler's lock lasts 120 seconds. Both measured runs finish well inside that, so overlap is not expected at this size. If a run ever did outlast the lock and overlap the next one, [competing runs](#waitlist-scale-and-scheduled-offer-contention) are already shown to offer each seat once. The scheduler runs its tasks one after another in the foreground, so a long run also delays the tasks after it. Before the change, a busy minute took half the minute on its own.

**Limits.** Live registration traffic during the run was not simulated at this size. Registration on a section waits at most for that section's transaction, as the lock-hold figures show. Seat races themselves are covered by the contention cases above. The database service kept its 256 MiB, half-CPU limit, and PHP ran at the lowest scheduling priority. Faster hardware shortens every figure.

The configured application database had the same read-only fingerprint before and after these runs (**342 tables / 1,363 rows**), with unchanged application role flags and no remaining `etsis_qualify_…` databases. The temporary control credential was removed afterward.

To reproduce, use the environment under [Run the selected cases](#run-the-selected-cases) with `ETSIS_WAITLIST_TERM_MEASUREMENT=1`, a two-hour outer deadline and a 384 MiB PHP limit, and filter on `WaitlistTermScaleMeasurementTest`. Results go to standard error and contain counts, timings and statement text only, with no identifiers. Without the opt-in variable the case is skipped, so the ordinary suite never builds the term.

## Graduate policy, approval and registration recovery

`GraduateWorkflowRecoveryTest` adds fourteen cases using the same application services and disposable SQLite or opted-in native database. The existing graduate fixture now accepts the harness's isolated connection and cipher; it creates genuine course, section, program, grading, requirements, advisor and academic history there. No application record is copied into a fixture. A fictional undergraduate pursuit begins exactly at a **2.000** verified institutional GPA, with an actual assigned advisor and a separate registrar identity. The selected graduate offering charges a fictional 12.50 in the fixture currency.

| Cases | Qualified behavior |
| --- | --- |
| Policy publication (one) | Interrupt after the protected append, technical-counter advance and required audit but before transaction commit. Another connection observes no staged change; termination rolls everything back. Lose a committed reply, then preserve its exact original receipt after a later policy publication and review expiry. |
| Advisor approval, registrar override and each revocation (four) | Exercise the same fully staged interruption and lost committed reply for each action. Preserve counters, receipts and audit atomically. Advisor revocation clears its dependent registrar decision; original accepted retries never restore revoked consent or replace later rules. |
| Duplicate advisor/registrar confirmations (two) | Two actual connections submit one reviewed operation. Observe PostgreSQL's second worker waiting on a lock before releasing the first. Both return the same accepted result, with one decision and original receipt. |
| Advisor revocation versus a reviewed registrar override (two) | If revocation commits first, the stale override is rejected. If revocation's process dies before commit, the still-valid override accepts. No registration, credit or charge is implied by either approval. |
| Reviewed graduate registration (one) | Interrupt staged enrollment/academic/financial effects, then lose a committed reply. A successful retry retains the selected offering, 3.000 attempted academic credits and one 12.50 charge. A later actual early drop reverses the charge; a stricter policy and review expiry leave the original receipt intact without recreating enrollment or billing. |
| Registration versus advisor revocation (two) | A completed registration remains valid after later revocation and stricter GPA policy, and can receive its final credit. If the pending registration rolls back, subsequent revocation blocks its old confirmation without partial enrollment, credit or charges. |
| Raised GPA floor and every-completed-course floor (two) | A floor of 2.001 blocks the fictional 2.000 pursuit and invalidates its unaccepted registration review. An earlier failing graduate attempt remains relevant after a later passing graduate course; enabling the optional per-course minimum blocks further registration despite the now-sufficient cumulative GPA. Rejections leave all recorded facts unchanged. |

Graduate decisions audit before appending their protected event. The worker therefore injects a test-only `UnitOfWork` decorator that pauses **after the ordinary service callback has finished, inside its real transaction and before commit**. It does not add an outer transaction, change service rules or introduce a production hook. Other recovery actions retain their existing staged-audit pause. The parent passes the fictional clock through private stdin, so children evaluate actual fixture review times rather than resetting them. Proofs, commands, fixture keys and credentials remain outside process arguments and output.

The ordinary graduate approval service now locks the student **before** reading person routing. This preserves the current routing boundary and avoids a read transaction preceding the competing write lock. Existing person/section/course locks, repeated authority and source checks, expected versions and original operation contracts remain in force. The selected contention cases pass on both SQLite and PostgreSQL; no debugger session was needed for this source-level ordering correction.

Final checks authenticate graduate policy/approval history and original retained definitions. Recovery fingerprints include both technical graduate counters alongside protected history, receipts, enrollment/academic, finance and audit projections. Before/after server-enforced read-only comparisons preserved every original value across the configured **226 tables / 1,065 rows**, unchanged application-role privileges and **zero** leftover qualification databases. Its original **17 streams / 20 events / 20 receipts** remain unchanged. No migration, application grant, configured business event, support receipt, report or new journal is introduced.

These selected cases use fictional access-policy scaffolding; they do not qualify deployed sign-in/roles, every program/level mapping, full authentication, all grading/closed-attempt policies, larger cohorts/long histories, every database driver or institutional restore acceptance. The earlier MariaDB result is not extended by the new PostgreSQL run.

## PostgreSQL account-opening correction


The native check found that the installed query builder appends `RETURNING` to PostgreSQL inserts even when no return expression was supplied. Xdebug observed a `PDOException` with SQLSTATE **42601** at `QueryBuilder.php:295`, reached from `EventSourcedAccountRepository::save()` during a fictional registration. The transaction rolled back. Source inspection identified the unset return expression; no private SQL parameters were printed.

The existing application `DatabaseService` now supplies a constant `RETURNING 1` for ordinary PostgreSQL inserts. Explicit return selections remain available. Its factory now constructs the application subclass, and the PostgreSQL connection adapter routes direct connection consumers through the same builder as dependency injection. This fixes new account, program and term inserts without vendor edits or returning private row contents. Other ordinary MySQL/SQLite insert SQL is unchanged. Focused compilation tests cover the factory, parameters, explicit selections and other engines; the native registration/payment/refund cases qualify actual account creation and related journal/projection writes.

## Cleanup and preservation

Workers stop before fixture release. Successful runs remove the exact generated database and its lease; PostgreSQL cleanup verifies the marker and uses the control connection to close lingering connections only to that owned disposable database. It never terminates application-database sessions. Before/after read-only checks compare the configured application's protected journal, heads and receipts, and verify there are no remaining generated qualification databases. The captured development history remained **17 streams / 20 events / 20 receipts**, with an unchanged fingerprint. The earlier extended run also compared all existing person, student, enrollment, academic-credit and transfer-award rows (eight bounded tables in total). The coordinated waitlist run adds queue state, queue entries, personal registration notices and group receipts, comparing twelve bounded tables in total. All fingerprints match; zero generated qualification databases remain. The application role retains neither superuser nor database-creation privileges.

A failed/killed process can leave a private `native-database-lease.json` under `/tmp/etsis-workflow-recovery-…`. It contains the exact generated database name, ownership marker and fixed phase, not credentials or student rows. Verify that name against the live database and marker before manual cleanup. If creation was interrupted before the marker could be written, inspect the exact lease and creation boundary privately. Never remove databases by wildcard or use the configured application schema as cleanup. SIGKILL, host crashes and lost connections still require this explicit recovery procedure.

Temporary control files used for qualification should be deleted after the run. Retain the application, its keys and the separately protected migration backups. Passing these selected cases does not complete the roadmap's broader engine matrix, operational restore or institution-led release acceptance.

## Advising appointment, booking and recurring-offer recovery

`AdvisingWorkflowRecoveryTest` exercises ordinary advising services through the existing isolated runner. Fictional canonical students, enabled advisor accounts, actual current program pursuits and genuine protected advisor assignments are created inside the owned fixture database. No installed student, appointment, availability or academic row is copied into it. The worker receives current actor/time/timezone and protected fixture configuration through private stdin. Two workers are the maximum; each stays within its existing ten-second process, four-second phase and database lock/statement bounds.

| Cases | Qualified behavior |
| --- | --- |
| Scheduling and rescheduling (two) | Interrupt after the row/receipt/audit writes and before commit; an independent connection observes no staged change. Termination rolls back all working facts. Losing a committed reply still yields the original receipt after later cancellation or expiry, with the original meeting time retained. |
| Rescheduling versus cancellation (two) | A second command waits for the real transaction lock. Committed rescheduling invalidates an older cancellation version; process loss instead permits cancellation of the original scheduled time. Only one change is accepted. |
| Held/no-show and later corrections (two) | Interrupt and lose committed replies for both attendance and its opposite correction. Keep the original recorded outcome and correction reason separately; exact retries cannot restore an earlier outcome or manufacture completed check-ins/academic history. |
| Dated offer creation/closure (one) | Both operations survive pre-commit process loss and lost committed replies. Expired original retries preserve the accepted receipts and the later closed offer. |
| Owner booking and duplicate retries (two) | Preserve original slot/source evidence after window closure, owner cancellation and expiry. Two identical concurrent requests share one appointment and original result. |
| Two students, one actual slot (two) | Committing the first booking rejects the second without partial work. Killing the first permits the waiting student to book. The canonical host remains single-booked. |
| Booking and offer closure in both orders (four) | A committed closure prevents the waiting new booking; its rollback permits it. A committed booking survives later closure, while its rollback leaves no appointment. Closure never becomes an implicit appointment cancellation. |
| Recurring creation, remaining closure and duplicate retries (three) | Parent and all exact members commit or roll back together. Preserve earlier individual closures, fully expired members, original receipts after later closure/expiry and a confirmed appointment's original source. Duplicate confirmations create one parent and member set. |
| Maximum twenty-window transactions (one) | Interrupt and lose committed replies for creation and closure of the complete interactive maximum. Preserve one thousand Unicode instruction characters exactly through the worker transport and encrypted records. No subset is accepted. |
| Series versus individual closure (two) | First-commit and first-rollback outcomes retain the accepted reason and exact remaining set. Neither command overwrites a different accepted closure or closes unrelated members. |

Every PostgreSQL competing case observes the second worker's actual `Lock` wait before releasing or terminating the first, using only its fixed application name inside the owned current database. The fixture's privacy-preserving fingerprints now include advisor assignments, appointments, individual/recurring offers, check-ins and disposable advising updates alongside the existing protected journal, academic, registration, financial and audit tables.

Self-booking and appointment changes now acquire the existing role/student lock **before** reading their stored appointment, offer or participant routing. Canonical participant locks remain sorted and follow that boundary. This prevents a SQLite read transaction from retaining an earlier snapshot before it can acquire its write lock; PostgreSQL uses the same ordering with its real row locks. The change preserves business rules, earlier stored facts and original receipt hashes and adds no production hook, schema, permission or report.

The private worker wire now uses UTF-8 JSON with strict decoding. A maximum-Unicode fixture exposed rejection of the escaped-surrogate frame; the accepted source and retry checks verify exact original text, with no substitution or silent normalization. Unexpected failures expose only fixed categories for invalid frame depth/encoding/syntax, invalid type, database failure or an unspecified internal failure. Exception bodies, keys, credentials, command text and proofs remain outside output. No worker configuration is persisted for debugging. The configured interpreter/debugger inspected command size and process status in memory; no private encryption key or command payload was written to a debug artifact.

Use the same explicit native environment described above and run these filters **sequentially**, each with a thirty-five-second outer deadline and five-second cleanup grace. A larger combined run is deliberately excluded from qualification when it reaches that deadline:

```text
AdvisingWorkflowRecoveryTest::test(ScheduleProcessLoss|RescheduleIsAtomic|RescheduleAndCancellation|AttendanceAndLater)
AdvisingWorkflowRecoveryTest::test(DatedWindow|BookingProcessLoss|DuplicateOwnerBookings)
AdvisingWorkflowRecoveryTest::test(TwoStudentsCompete|WindowClosureSerializes|ConfirmedBookingSurvives)
AdvisingWorkflowRecoveryTest::test(RecurringOfferProcessLoss|RecurringClosureRecovery|DuplicateRecurringOffers)
AdvisingWorkflowRecoveryTest::test(MaximumTwentyWindow|SeriesClosureAndIndividual)
```

Validation completed November 25, 2026: **21 new native PostgreSQL cases /126 assertions**, passing in five sequential batches: appointment changes **6 /42** (12.875s), dated offers/booking **3 /18** (8.511s), slot/closure races **6 /24** (11.629s), recurring receipts **3 /20** (7.036s), and maximum/member closure **3 /22** (11.820s). Each peak is **36 MiB**. The earlier combined attempt reached its thirty-five-second deadline; its partial results add no cases. Ownership-checked cleanup succeeded even at that deadline, with no application change or leftover fixture database. An earlier overlapping one-case native probe is not an additional case.

The final disposable SQLite checks pass **245 distinct focused cases /1,451 assertions** in sequential batches: new advising scenarios plus native-runner guards **41 /167** (8.325s,36MiB), earlier registration/admissions/academic recovery **17 /212** (9.760s,42.5MiB), coordinated waitlist/graduate recovery **24 /270** (19.822s,44.5MiB), existing appointment/availability/calendar cases **107 /566** (13.168s,38MiB), and series/actual-provider private/CSRF checks **56 /236** (8.813s,42.5MiB). The same twenty-one scenarios on a second engine are not additional distinct test definitions. Seven explicit PHP files pass syntax and full coding standards; native PHPUnit XML, documentation targets and whitespace pass. No UI or translation catalog change was needed, and no browser or full-suite run is claimed for this bundle.

Before/after server-enforced read-only comparisons preserve all **231 installed tables /1,079 rows**, including every original SIS grant, person/student/advisor/appointment/availability fact, authoritative journal, support receipt and audit byte. The configured role flags are unchanged and **zero generated qualification databases** remain. Final history verification authenticates the same **17 streams /20 events /20 receipts /20 associated references**. No migration, installed business event, operational receipt, application grant, environment/collation/key change or production background worker was introduced. Temporary creation credentials were held privately for the ordinary owned-database runner and removed afterward; unsafe debug-state persistence was rejected, and no key/payload debug artifact was written.

These checks use fictional access-policy scaffolding and current installed native definitions. They do not qualify deployed role/sign-in configuration, every native engine, class/teaching/resource conflicts, long-lived populations, institutional retention/disposition or complete artifact/database restore. The earlier MariaDB result is unchanged.


## Booking policy and participant calendar recovery

`AdvisingBookingGuardRecoveryTest` completes the current built-in booking guards with eight scenarios on disposable SQLite and PostgreSQL. The same original fixture/protocol is reused; production classes receive no test hook. Ordinary services perform the reviewed policy save, actual meeting-plan publication and owner booking. Genuine protected offerings, current advisor assignments, enrollments and approved class bookings supply the sources.

- Policy saves interrupted after their required staged audit leave no partial revision, receipt or audit. A lost committed reply keeps its exact original result after a later policy and review expiry.
- Competing reviewed policy confirmations wait on the native guard. First commit rejects the stale review; first-process loss permits the other original review. Only one revision remains.
- A real class publication holds the shared meeting-policy lock before an owner booking reads its sources. First commit blocks the overlapping booking under enabled student/teaching rules; first-process loss releases the booking without inventing a published class.
- A booking that commits first remains accepted when a later class publication introduces an overlap. Its original booking retry returns the same result without rewinding either history.
- Two different offered slots compete under one active-appointment cap. First commit refuses the extra booking; first-process loss releases capacity for the second confirmation.

Each PostgreSQL competitor is observed actually waiting on a native lock before release or termination. Configured-application rows and grants remain outside the owned database; no control credential, encryption key, command, proof or exception body reaches worker output. Recovery fingerprints now include booking-policy revisions and class-plan projections as well as the original journal, appointments, availability, student and financial facts.

The new PostgreSQL cases pass in three sequential batches: policy recovery/concurrency **3 /11** (7.610s,36MiB), class publication/booking order **3 /11** (7.363s,40.5MiB), and active caps **2 /5** (5.790s,36MiB). Repeat these using the existing private native environment and these filters, one per invocation under a thirty-five-second deadline with cleanup grace:

```text
AdvisingBookingGuardRecoveryTest::test(PolicyProcess|CompetingReviewed)
AdvisingBookingGuardRecoveryTest::test(ClassPublication|BookingCommits)
AdvisingBookingGuardRecoveryTest::testActiveLimit
```

Migration **20261125000009_AddSisAdvisorCalendarIndex** adds a portable canonical-person/date index to retained offering discovery. It changes no business row or grant. Bounded server-enforced read-only fingerprints preserve all **232 original tables /1,087 original rows**, every original role flag and **zero** leftover qualification databases; only the normal new migration ledger row is excluded. The configured protected journal still authenticates **17 streams /20 events /20 receipts /20 associated references**. Temporary qualification-operator credentials are removed after use; original environment/keys/backups remain intact. Additional engines/load, room reservations, dated team teaching, external providers and institution-led retention/sign-in acceptance remain outside this selected qualification.


## Variable-credit group recovery

`VariableCreditRecoveryTest` uses the existing bounded private worker/owned-database harness and ordinary credit setup, publication, registration, academic and financial services. A five-student section has distinct 1.000, 1.500, 2.500, 4.000 and 6.000 academic-credit choices under a retained 1–6 range. The fictional rate is 101 currency minor units per credit, alongside a fixed 1,250-minor-unit section fee. This exercises exact half-up rounding at fractional credits as well as independent academic quantities.

Two scenarios terminate the whole group before commit or after acceptance but before its reply. Before commit, another connection sees none of the staged enrollment, credit, charge, source/reference, receipt or audit changes. Original confirmation accepts the group exactly once. After a genuine future offering amendment switches to fixed section credits and the first student takes an early drop, the original charge reverses exactly to zero. The expired original registration confirmation returns its earlier receipt without restoring that enrollment or changing later facts. Reusing that operation with a different explicit choice is rejected.

## Variable-credit final-seat contention

Two students request the last seat with different quantities: 1.500 and 4.500 credits. The second PostgreSQL connection must be observed waiting on a real lock before the first is released or terminated. First commit keeps the first quantity and refuses the competitor. First-process loss releases the seat and the competitor records its own quantity. Each outcome retains one enrollment, one academic record and one account with the correct recorded load and exact charge; the other student's partial work does not survive.

## Variable-credit waitlist recovery

Two waiting requests retain different 1.500/4.500-credit choices in accepted queue order, deliberately opposite canonical student-lock order. Following the filler's ordinary early drop, a genuine offering amendment opens two seats. The group confirmation supplies **no replacement credit choices**: allocation must consume the original accepted requested quantities under the selected offering.

Staged process loss preserves the full original queue, ordering, encrypted choices and all coupled facts. Lost accepted replies return the original group receipt. Successful allocation records each student's exact academic/load and charge quantities, completes the queue and creates one private outcome per student. Another accepted confirmation changes none of these facts and creates no duplicate notice. These scenarios do not qualify automatic notification delivery, held-seat offers, a 25-student variable-credit queue or long-history/native production load.

The new PostgreSQL batches pass **2 /84** group cases/assertions (7.682s,40.5MiB), **2 /27** seat cases/assertions (6.383s,40.5MiB), and **2 /43** queue cases/assertions (7.442s,40.5MiB). Run the following filters sequentially in the existing private native environment, with a thirty-five-second deadline and five-second cleanup grace per invocation:

```text
VariableCreditRecoveryTest::testGroupLoss
VariableCreditRecoveryTest::testFinalSeat
VariableCreditRecoveryTest::testWaitlistGroupLoss
```

The same six definitions also pass on SQLite. The broader focused SQLite regression batch passes **58 cases /568 assertions** (19.846s,46.5MiB), including existing registration, coordinated queue, graduate recovery and native-runner guards. Native execution of the same six definitions is not six additional distinct test cases. The worker now passes exact single/per-student credit inputs to the same ordinary services; it adds no alternate eligibility or billing implementation. Recovery fingerprints include current course/section setup, retained publications and selected-reference projections as well as the existing protected journal, academic, queue, finance, notice and receipt facts.

No application migration, production UI/runtime code, permission/grant, report or authoritative event was added. Bounded before/final read-only fingerprints preserve **232 tables /1,092 rows**, all application-role flags and **zero** qualification databases. No migration row is excluded in this test-only bundle. The protected application journal remains **17 streams /20 events /20 receipts /20 associated references**. Temporary native control credentials are removed after qualification; the original environment, keys and backups remain unchanged. Other engines, larger populations, institutional policies, backup/restore and release acceptance remain open.

## Server import recovery

`ImportWorkflowRecoveryTest` forwards private fictional commands to the ordinary `ImportQueueService`, `ImportWorker`, catalog importer and protected person/account creation services. Its adapter contains no alternative import rules. The existing owned-database harness copies installed SIS schema definitions and uses freshly generated fictional rows, keys and account scaffolding. It never imports configured application rows into a fixture. Source inspection remains read-only; native foreign-key enforcement stays enabled.

The person fixture now discovers its working sign-in columns through the framework schema API instead of SQLite-only `PRAGMA`. Missing account-projection columns are added only to the disposable account scaffold. It still uses a deliberately unusable fictional password hash for the submitting account, so this qualifies current server permission/account-state checks, not actual password authentication, MFA or deployed account schema acceptance. New people use genuine account/person creation, linked names, basic authority and encrypted private password-setup records; no mailbox or external sender is used.

| Scenario | Required result |
| --- | --- |
| Process loss before terminal commit | Person/account events, profiles, setup records, operation receipt, progress, source deletion, notice and required audit are staged in one transaction. Another connection sees none of those uncommitted effects. SIGKILL rolls them back; the earlier committed claim remains recoverable after its lease expires. |
| Terminal commit followed by a lost reply | The accepted person batch survives process loss. A later pass/retry creates no duplicate accounts, business receipts or notification. Deleting the notification physically, advancing beyond the submission/processing window and retrying still preserves the accepted job without recreating the notice. |
| Interrupted second batch | A 21-person import commits ten people first. Interruption during the next ten preserves exactly the first ten and their history. Lease recovery resumes at that cursor, then finishes with 21 people, three bounded receipts and one notice. |
| Lost catalog batch reply | A 101-course import loses the response after its first hundred inactive drafts, source mappings, receipt and cursor commit. The next pass creates only the final draft. No course is activated, no source is reapplied and source artifacts are removed at completion. |
| Person duty revoked between batches | Current database grants block the next batch. The job stops at ten of eleven with one private outcome and no source artifact; earlier linked accounts and protected history remain byte-for-byte unchanged. |
| Email occupied after review | A separately created genuine person/account occupies the remaining email. The next batch stops with a conflict; it never merges, relinks or replaces that person and does not advance its cursor. |

The two terminal-loss variants count as two cases. The remaining rows count as one each, plus the four competing cases below, for **ten distinct cases /438 assertions** on each selected engine. A test advances its fictional clock to expire a lease; it does not shorten the real application's two-minute lease or processing window.

## Competing import claims and confirmations

Two actual connections exercise both outcomes at each boundary:

- **Worker claim:** pause after the first candidate's claim update but before its commit. The second worker reads the still-queued candidate and waits on the job lock. Committing the claim lets only its owner process the reference import; the competitor returns idle. Terminating the claim transaction lets the competitor acquire it and complete. Both outcomes leave one reference, one mapping/receipt and one notification.
- **Queue confirmation:** pause after the first required queued audit but before commit. A second confirmation of the exact actor-bound proof waits on the same job. Commit returns the same queued job to both; process loss lets the other confirmation queue it. Neither HTTP-equivalent submission creates a person, import receipt or completion notification. The subsequent server pass creates the one requested person.

Every PostgreSQL competing case observes the second connection's actual `wait_event_type = Lock` inside the owned database before releasing or terminating the first. Only its fixed application name is inspected, never query text, source rows or unrelated sessions. The same scenarios run on SQLite without claiming PostgreSQL-specific lock observation there. There are at most two private worker processes, with ten-second child and existing connection/statement/lock limits. Commands/proofs, application worker credentials and fictional keys stay in private pipes; creation-operator credentials never reach workers or command arguments.

Run these filters **sequentially** under the existing private native environment, with a thirty-five-second outer deadline and ten-second cleanup grace per invocation:

```text
ImportWorkflowRecoveryTest::testPeopleCompletion
ImportWorkflowRecoveryTest::test(InterruptedSecondPeopleBatch|LostCatalogBatchReply)
ImportWorkflowRecoveryTest::testCompetingClaims
ImportWorkflowRecoveryTest::testCompetingQueueConfirmations
ImportWorkflowRecoveryTest::test(RevokedPersonDuty|ChangedRemainingEmail)
```

All five PostgreSQL batches pass: **2/54** cases/assertions (5.134s), **2/193** (5.867s), **2/21** (4.516s), **2/36** (4.254s), and **2/134** (4.691s), peaking at **40.5 MiB**. Ordinary SQLite passes the first eight in **9.625s/304 assertions**, and the last two in **0.914s/134 assertions**. Existing registration, academic/admissions, coordinated waitlist and native-runner regressions pass **47 cases/411 assertions** (11.189s/44.5MiB). Adjacent people/background-import/account-foundation regressions pass **30 cases/182 assertions** (9.468s/46.5MiB). These separate selections total **87 distinct focused PHP cases/1,031 assertions**; the ten native executions repeat their SQLite definitions rather than add ten distinct cases. No full-suite, production throughput or other-engine importer acceptance is implied.

Recovery fingerprints now also cover sign-in projections, institutional IDs, pending setup, person import receipts, catalog operation/source mappings, import jobs, encrypted artifacts and disposable import notices. Claim state, revision and lease deliberately commit before domain work; interruption checks compare all other facts and separately require unchanged progress. Terminal commit includes progress, source removal and notice together.

This qualification adds no application migration, runtime/UI behavior, grant, report or authoritative event type. Before/final server-enforced read-only checks match **all 239 configured tables/1,103 rows**, all application-role flags and **zero** leftover qualification databases; no migration-ledger exception is needed. The configured protected journal still verifies **17 streams/20 events/20 receipts/20 associated references**. The temporary creation credential file is removed. Production keys, environment, schema, grants, original rows and running import-worker configuration remain unchanged. Authentication, institutional import policies, other engines, longer histories, higher load and artifact/database backup restoration remain open.

## Enrollment-agreement and directory-privacy recovery

`PrivacyAgreementRecoveryTest` uses the same private two-worker protocol, generated ownership-marked database, copied installed DDL, enforced constraints and fictional-only seed. The canonical owner is created through registration, genuinely admitted and matriculated, then registered into a published course/offering with an actual account charge. No application person, academic fact, agreement, privacy choice, grant or credential is used as a fixture.

The 22 selected cases cover:

- Six before-commit process-loss/after-commit reply-loss cases for agreement publication, assignment and electronic signature. Uncommitted protected events, headers, operation receipts, encrypted HTML/PDF parts and audits remain invisible to a separate connection and disappear after worker termination. Retried confirmations accept exactly once. Later publication retirement, assignment withdrawal and separately unsigned replacement remain current under original expired receipts.
- Four online request/rescission cases retaining later opposite choices and an independently received restriction. The shared protected stream retains every genuine decision; retry never removes the separate source or changes an enrollment, credit or account.
- Six externally received request/rescission/void cases retaining later rescissions or corrections, original actor/input/proof and independent online choice. An expired original proof recovers its original receipt after a later reasoned void without restoring the superseded state. Required receipt-read audits remain genuine separate access facts.
- Six two-worker cases: duplicate signature confirmations produce one retained original document set; signature versus decline produces one valid winner; and online versus received choices share one expected-version chain. Each pair runs with either a committed first decision or a killed uncommitted first process. PostgreSQL's actual `Lock` wait is observed before releasing or killing the first worker; no browser-click ordering is inferred.

Signed HTML/PDF bytes are read through the ordinary authorized service and authenticated against their protected references. The tests compare original copies and encrypted parts after later publication/withdrawal and original retries, and ensure private names are absent from stored ciphertext. Full fingerprints cover journal/support/projection/document/audit facts during interruption. Academic and financial fingerprints retain canonical persons/accounts, applications, student/pursuit, published enrollment/credit references, account entries and balances throughout the selected decisions.

Run these filters **sequentially**, each with the ordinary private configuration, two-worker/memory/SQL caps and a forty-five-second outer deadline:

```text
PrivacyAgreementRecoveryTest::test(Agreement|AssignmentReplacement)
PrivacyAgreementRecoveryTest::test(OnlinePrivacy|ReceivedPrivacy)
PrivacyAgreementRecoveryTest::test(ConcurrentSignature|SignatureAndDecline|OnlineAndReceived)
```

The native runs pass **22 cases / 168 assertions**, with at most **67 MiB** parent PHP allocation across the separate batches. Their ordinary SQLite definitions pass **22 cases / 168 assertions**, covering the same scenarios with the explicit retryable-storage boundary. SQLite can refuse a deferred read-to-write upgrade with busy/locked instead of waiting for the first writer. The private worker reports only that fixed category, and the parent repeats the identical command/proof after both workers end. Other driver/errors remain failures. This retry belongs to the qualification harness; production transaction/error behavior is unchanged.

Both worker connections are prepared before staging the first command so fixture bootstrap is separate from the actual lock test. A startup failure exposed the development server's reserved-connection budget: the database library wrapped the PDO capacity error in `RuntimeException`. The harness now releases the completed read-only schema-copy connection and idle creation-operator connection. Operator settings remain only in private parent memory, never worker frames or leases, and are cleared after cleanup. The parent reconnects for `DROP` only after verifying the original ownership marker and closing owned worker/fixture connections. No server connection limit, application privilege or unrelated session is changed.

Before/after preservation compares all **318 configured application tables / 1,330 rows**, plus column/index/constraint fingerprints and the exact pre-existing disposable-database inventory. The original 21 protected events and existing role/user grants remain unchanged. Exact owned fixture cleanup leaves no new test database. Native setup/control credentials and payloads remain outside repository files, process arguments and logs. The baseline/comparison artifacts contain only counts and hashes; temporary task credentials are removed after verification. These checks do not constitute a complete backup/restore or deployed identity/role-policy qualification.

## Coupled registration, credit and billing projection recovery

The selected recovery command is documented in [Recover a billed enrollment and its academic and billing views](registration-history.md#recover-a-billed-enrollment-and-its-academic-and-billing-views). The final native run passed **2 tests and 26 assertions in 7.761 seconds** on the isolated PostgreSQL harness. The test fixture never used installed application rows as business data. It checked these two cases.

- A fixed-fee registration lost its current enrollment, credit, balance, postings and posting checkpoint. PostgreSQL-enforced read-only inspection detected the gap. A damaged academic anchor, missing billing receipt, and injected balance-insert failure all stopped recovery without partial writes. Restoring the views recovered the original accepted registration receipt unchanged. A normal later early drop reversed the charge, and a second repair restored the balance without recreating the removed academic or enrollment rows.
- A registration with only per-credit tuition restored the same original fractional credit selection, publication binding and exact 253-minor-unit charge. An original retry was harmless, and a later ordinary early drop reversed the recorded charge to zero.

Run these two cases with the [native command environment](#run-the-selected-cases) and `--filter testCoupledProjectionRepair`. The qualification does not cover damaged routing indexes, external settlement, unsupported legacy streams, or a production cutover.

## Registration and academic-credit routing index recovery

The final disposable PostgreSQL run passed **4 tests, 58 assertions in 12.096 seconds** with `--filter 'testCoupled(Routing|Projection)Repair'` in the [native runner](#run-the-selected-cases). It paired the routing scenarios with the earlier coupled-view repair regression. Native cases verified read-only inspection, misrouted and missing indexes, wrong-pair/occupied-slot/missing-receipt refusal, rollback after an injected decision-insert failure, exact retries and an ordinary early drop. Rebuilding an academic route restored a recorded earned-CEU award and preserved its original receipt. Installed application data was not used as fixture data.

Follow the [routing runbook](registration-history.md#recover-registration-and-academic-credit-routing-indexes). Section-wide ambiguities or unknown historical identifiers remain separate institutional recovery work.

## Section waitlist view recovery

The isolated PostgreSQL `testWaitlistViewRecovery` case passed **16 assertions in 7.969 seconds**. It qualified read-only inspection, refusal without a receipt, rollback when insertion failed, restoration of an archived entry without reissuing a dismissed update, and a later valid registration at the retained queue head. No installed application records were used as fixtures. See the [operator procedure](registration-history.md#recover-a-section-waitlist-view).

## Application intake view recovery

The final isolated PostgreSQL selection `--filter 'testIntakeViewRepair|testWaitlistViewRecovery'` passed **2 tests, 38 assertions in 9.379 seconds**. The admissions case inspected under server-enforced read-only mode, refused a competing source reference, an unrecorded submission, a damaged journal and a missing original receipt, and rolled back an injected update failure. It restored the original intake view even after submission, program correction, acceptance and matriculation had all been recorded. Original retries returned their retained outcomes. The waitlist case checks the shared recovery evidence verifier as a regression. No configured application records were used as fixture data.

## Student activity and registration-hold view recovery

The isolated PostgreSQL run with `--filter 'testStudentActivityRepair|testRestrictionViewRepair'` passed **2 tests, 29 assertions in 6.557 seconds**. It verified read-only comparison, missing receipt and office-route refusal, injected write failures with full rollback, and exact restoration. Original retries were harmless and normal later activity and hold decisions remained usable. The test fixture did not use installed application records.

## Pursuit status and cohort recovery

The isolated PostgreSQL selection `--filter 'testPursuitRecovery|testStudentActivityRepair'` passed **2 tests and 36 assertions in 6.975 seconds**. The pursuit test verified read-only inspection, a missing binding rebuild from an exact retained cohort, publication and receipt refusals, an injected status-write rollback, and exact recovery of a later closure. The primary program and original decision retries remained unchanged. The selected student activity test passed as a companion regression. See the [operator procedure](student-program-assignments.md#recover-a-pursuit-status-and-cohort).

## Primary-program designation recovery

The final isolated PostgreSQL run with `--filter 'testPrimaryDesignationRepair|testPursuitRecovery'` passed **2 tests and 36 assertions in 7.511 seconds**. The primary-program case qualified read-only inspection, rollback after an injected pointer update failure, refusal of a closed target and a missing target-pursuit receipt, and exact restoration after a later designation. Original retries did not reselect the older closed pursuit. A subsequent authorized selection succeeded. See the [operator procedure](student-program-assignments.md#recover-a-primary-program-designation).

### Leave-case projection recovery

The isolated PostgreSQL selection `--filter 'testHiatusRecovery|testStudentActivityRepair'` passed **3 tests and 40 assertions in 7.753 seconds**. It verified read-only inspection, receipt refusal, rollback after a failed action insert, restoration of damaged or missing recorded action evidence, safe return retry, a subsequent authorized correction and preservation of unrecorded legacy evidence. See the [operator procedure](student-activity-history.md#restore-a-recorded-leave-case-view).

### Enrollment-load determination recovery

The isolated PostgreSQL selection `--filter 'testLoadDeterminationRecovery|testHiatusRecovery'` passed **3 tests and 40 assertions in 8.031 seconds**. See the [load recovery operator procedure](enrollment-load.md#restore-a-recorded-enrollment-load-determination).

### Recorded degree-progress recovery

The isolated PostgreSQL selection `--filter 'testDegreeProgressRecordRecovery|testLoadDeterminationRecovery'` passed **2 tests and 36 assertions in 7.712 seconds**. The disposable fixture uses the production transfer-source view definition. See the [operator procedure](student-degree-progress.md#restore-a-recorded-degree-progress-view).

### Enrollment-load policy recovery

The isolated PostgreSQL selection `--filter 'testEnrollmentLoadPolicyRecovery|testLoadDeterminationRecovery'` passed **2 tests and 40 assertions in 7.673 seconds**. See the [operator procedure](enrollment-load.md#restore-a-published-enrollment-load-policy-view).

### Advisor assignment recovery

The isolated PostgreSQL selection `--filter 'testAdvisorAssignmentRecovery|testScheduleProcessLossAndLostReply'` passed **2 tests and 24 assertions in 7.063 seconds**. See the [operator procedure](academic-advising.md#restore-a-pursuits-recorded-advisor-assignments).

### Graduation case and credential view recovery

The isolated PostgreSQL selection `--filter 'testGraduationCaseRecovery|testPursuitRecovery'` passed **2 tests and 38 assertions in 9.423 seconds**. See the [operator procedure](graduation-and-credentials.md#restore-a-graduation-case-and-its-credential-view).

Using the same native fixture settings, run
`vendor/bin/phpunit tests/Integration/GraduationEvaluationTest.php --filter testSavedProgressSupportsASeparateEligibilityDecisionOnlyForMatchingEvidence`
with the configured PHP interpreter. The isolated PostgreSQL run passed 13 assertions. It
verified that losing a linked progress receipt during the final group write rolls back both
credentials and restores the receipt. The original reviewed group then succeeds on retry.

### Current application routing recovery

The isolated PostgreSQL selection `--filter 'testApplicationRoutingRecovery|testIntakeViewRepair'` passed **2 tests and 38 assertions in 9.794 seconds**. See the [operator procedure](admissions-workbench.md#restore-current-application-routing).

### Degree requirement selection recovery

The isolated PostgreSQL selection `--filter 'testRequirementSelectionRecovery|testDegreeProgressRecordRecovery'` passed **2 tests and 36 assertions in 10.861 seconds**. See the [operator procedure](student-degree-requirements.md#restore-a-pursuits-recorded-requirement-selection).

### Transfer award route recovery

The isolated PostgreSQL selection `--filter 'testTransferRoutingRecovery|testTransferCorrectionsAndVoidsPreserveOriginalReceipts'` passed **3 tests and 33 assertions in 12.006 seconds**. See the [operator procedure](transfer-credit-history.md#restore-a-transfer-awards-journal-route).

### Transfer award and academic-credit fact recovery

The isolated PostgreSQL selection `--filter 'testTransferFactRecovery|testTransferRoutingRecovery'` passed **4 tests and 41 assertions in 14.872 seconds**. See the [operator procedure](transfer-credit-history.md#restore-damaged-transfer-award-and-academic-credit-rows).

### Transfer course-version binding recovery

The isolated PostgreSQL selection `--filter 'testTransferCourseBindingRecovery|testTransferFactRecovery|testTransferRoutingRecovery'` passed **5 tests and 62 assertions in 19.909 seconds**. See the [operator procedure](transfer-credit-history.md#restore-a-transfer-course-version-binding).

### Transfer pursuit attribution recovery

The isolated PostgreSQL selection `--filter 'testTransferAttributionRecovery|testTransferRoutingRecoveryPreservesSameInstitution|testTransferCourseBindingRecovery'` passed **3 tests and 49 assertions in 13.212 seconds**. See the [operator procedure](transfer-credit-history.md#restore-a-transfer-awards-pursuit-attribution).

### Institutional coursework pursuit attribution recovery

The isolated PostgreSQL selection `--filter 'testInstitutionalAttributionRecovery|testTransferAttributionRecovery'` passed **3 tests and 40 assertions in 14.054 seconds**. See the [operator procedure](student-academic-work.md#restore-institutional-coursework-pursuit-attribution).

### Institutional grade-change request recovery

The isolated PostgreSQL selection `--filter 'testInstitutionalGradeChangeRecovery|testInstitutionalAttributionRecovery'` passed **3 tests and 40 assertions in 16.141 seconds**. See the [operator procedure](academic-credit-history.md#restore-institutional-grade-change-request-views).

### Class grade-certification summary recovery

The isolated PostgreSQL selection `--filter 'testGradeCertificationRecovery|testInstitutionalGradeChangeRecovery'` passed **2 tests and 35 assertions in 9.989 seconds**. The summary migration ran on the disposable target only. See the [operator procedure](academic-credit-history.md#restore-class-grade-certification-summaries).

### Institutional grade-comparison policy checkpoint recovery

The isolated PostgreSQL selection `--filter 'testGradeComparisonPolicyRecovery|testGradeCertificationRecovery'` passed **2 tests and 40 assertions**. The policy recovery required no new migration and preserved the journal, receipts and recorded student facts. See the [operator procedure](academic-credit-history.md#restore-the-institutional-grade-comparison-policy-checkpoint).

### Published grading scale recovery

The isolated PostgreSQL selection `--filter 'testGradingScaleRecovery|testGradeComparisonPolicyRecovery|testGradeCertificationRecovery'` passed **3 tests and 65 assertions**. No new migration was required. See the [operator procedure](academic-credit-history.md#restore-published-grading-scales-and-grade-definitions).

### Recorded institutional grade view recovery

The isolated PostgreSQL selection `--filter 'testInstitutionalGradeRecovery|testInstitutionalGradeChangeRecovery|testGradingScaleRecovery'` passed **3 tests and 56 assertions**. No new migration was needed. See the [operator procedure](academic-credit-history.md#restore-a-recorded-institutional-grade-view).

### Recorded institutional posting-term recovery

The isolated PostgreSQL selection `--filter 'testInstitutionalPostingTermRecovery|testInstitutionalGradeRecovery|testInstitutionalGradeChangeRecovery'` passed **3 tests and 54 assertions**. The selected repair preserved the original registration and latest retained term label without a new migration. See the [operator procedure](academic-completion-dates.md#restore-a-recorded-institutional-posting-term).

### Institutional awarded-course view recovery

The isolated PostgreSQL selection `--filter 'testInstitutionalCourseRecovery|testInstitutionalPostingTermRecovery|testInstitutionalGradeRecovery'` passed **3 tests with 58 assertions**. No migration was required. See the [operator procedure](academic-credit-history.md#restore-an-institutional-awarded-course-view).

### Earned CEU view recovery

The isolated PostgreSQL selection `--filter 'testEarnedCeuRecovery|testInstitutionalCourseRecovery|testInstitutionalGradeRecovery'` passed **3 tests with 59 assertions**. No migration was required. See the [operator procedure](earned-ceu-records.md#restore-a-recorded-earned-ceu-view).

### Recorded institutional grade and attempted-credit recovery

The isolated PostgreSQL selection `--filter 'testInstitutionalGradeUnitRecovery|testInstitutionalGradeRecovery|testInstitutionalGradeChangeRecovery'` passed **3 tests with 52 assertions**. No migration was required. See the [operator procedure](academic-credit-history.md#restore-attempted-credits-after-a-recorded-grade-correction).

### Missing posted institutional credit recovery

The isolated PostgreSQL selection `--filter 'testMissingInstitutionalCreditRecovery|testInstitutionalGradeUnitRecovery|testInstitutionalGradeRecovery'` passed **3 tests with 60 assertions**. No migration was required. See the [operator procedure](academic-credit-history.md#restore-a-missing-posted-institutional-credit).

### Grading recovery bundle

The isolated PostgreSQL grading selection passed **18 tests with 312 assertions**. It covered grade-change policy and requests, grading scales, comparison policy, certification, institutional grade and credit variants, posting terms, awarded courses, attribution, and earned CEUs. See the [grading recovery bundle](emergency-history-recovery.md#grading-recovery-bundle).

### Graduate registration checkpoint recovery

The isolated PostgreSQL selection `--filter GraduateWorkflowRecoveryTest` passed **15 tests with 134 assertions**. The disposable fixture installs the transfer-source view from its application migration. See the [graduate checkpoint procedure](graduate-course-registration.md#restore-graduate-registration-checkpoints).
