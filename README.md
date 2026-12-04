# etSIS

eduTrac SIS (etSIS) brings admissions, student records, registration and billing together to help colleges and universities spend less time chasing information and more time supporting students.

## The eduTrac SIS Difference

A student's record tells a story that matters long after graduation. When a grade is corrected, etSIS keeps the earlier grade, who approved the correction and why. The course and program rules used for their studies also stay with their record when requirements change. Your staff can answer questions with a clear account of what happened, even years later.

Benefits for your institution:

- **Less repeat paperwork.** An applicant who becomes a student, or a student who later becomes an employee, keeps their existing record. Staff can build on information already provided.
- **Offices working together.** Admissions, registrar and finance teams can follow decisions and next steps across departments, making it easier to pick up where a colleague left off.
- **Clearer answers for students.** Students can check their applications, progress toward graduation and bills themselves, with fewer routine calls and visits to campus offices.
- **Policies that fit your institution.** Set your own academic requirements, grading rules and tuition policies, and apply them consistently.
- **Control over sensitive information.** Choose who can view or change private records according to their responsibilities. Students have private access to their own information.
- **More choice for the future.** Choose your hosting and support arrangements, and adapt the software as your institution's needs change.

Explore the [development roadmap](docs/development-roadmap.md) to see what is available and what is still being built.

Use the [etSIS system glossary](docs/glossary.md) for plain-language definitions of academic, financial and technical terms used throughout these guides.

## Version 10 - A New Beginning

Configure optional [application and official transcript fees](docs/service-fees.md), including confirmed payment, staff receipts and reasoned waivers. Both fees start disabled.

## Alpha development

etSIS is currently an early development release for evaluation and testing. It is not yet a production release. Setup and configuration may change between updates, so use a separate test installation when exploring whether it fits your institution.

The SIS targets a **mid-December 2026 beta** and an **early-spring 2027 release**. Completing the other workflows takes priority for beta. Optional Pell integration targets the **2027–2028 award year** and has its own readiness gates; incomplete federal annual rules do not postpone beta or the core SIS release. Unqualified Pell financial actions remain disabled until their actual rules, institutional setup and exchange acceptance are qualified. See the [development roadmap](docs/development-roadmap.md) and [Pell completion plan](docs/pell-completion-plan.md) for the separate acceptance scopes. These are targets; the alpha status above remains current until acceptance is demonstrated.

## Install and setup for alpha testing

PostgreSQL is recommended for new installations. Choose the database family at installation and plan to keep it for that installation's lifetime. Existing supported database choices remain supported; an engine conversion is an exceptional, separately qualified operation, because differences in collations, types and constraints can affect data and later upgrades.

Developers are welcome to try etSIS and help improve it. Use a separate local installation with fictional data: alpha code and schemas can change between updates. The walkthrough below uses the included DDEV configuration, which provides PHP 8.4, MariaDB and Node.js 24. Install Git, DDEV and a supported container provider before starting.

>   You will need to follow this along with the [CodefyPHP docs](https://codefyphp.com/docs/getting-started/installation/) as well for an installation with or without DDEV.

### 1. Get the project and install dependencies

```sh
git clone https://github.com/nomadicjosh/etsis.git
cd etsis
ddev start
ddev composer install
ddev composer setup-environment
```

`setup-environment` creates `.env` from `.env.example` when needed and fills `APP_BASE_PATH` with the project path inside the container. Keep that generated path. The command preserves an existing configured environment.

### 2. Configure the local environment

Edit `.env` for the included DDEV project:

```dotenv
APP_NAME=etsis
APP_BASE_URL=https://etsis.ddev.site
APP_DEBUG=false
DB_CONNECTION=mysql
DB_DSN="mysql:host=db;port=3306;dbname=db;charset=utf8mb4"
DB_USER=db
DB_PASSWORD=db
COOKIE_SECURE=true
COOKIE_DOMAIN=''
COOKIE_PATH=/
COOKIE_SAMESITE=lax
```

`db`/`db` are DDEV's local database credentials. Set `APP_KEY` to your own generated value; `ddev exec openssl rand -hex 32` generates a suitable value in your terminal. Keep `.env` private. If you change the DDEV project name, use its corresponding HTTPS URL in `APP_BASE_URL`. Optional external services can remain disabled.

### PostgreSQL installations

PostgreSQL is the recommended database for a new installation. PostgreSQL 18.7 is qualified for fresh migrations, registration and initial administrator access. Provision an empty database and a role that owns its installation schema, enable PDO PostgreSQL in the selected PHP runtime, and configure the private `.env` with `DB_CONNECTION=pgsql`, `DB_COLLATION=default` and a `pgsql:host=HOST;port=PORT;dbname=DATABASE` DSN. Supply that database's own user/password; keep the examples private and replace every placeholder. Continue with the same commands below.

See [fresh-install qualification](docs/fresh-install-qualification.md) for the exact checks and limits, and the [historical PostgreSQL conversion notes](docs/postgresql-conversion.md) for this development database. A supported existing MariaDB installation should normally remain on MariaDB. The current development sidecar and MariaDB rollback source are separate from a new empty installation. Broader engine/workflow, institutional upgrade and full restore acceptance remain open.

### 3. Create the encryption key, database tables and frontend assets

```sh
ddev codex generate:key:file
ddev codex migrate
ddev exec npm ci
ddev exec npm run build:assets
```

Generate `.enc.key` **once for a new installation**. Reuse it when it already exists, retain it with your database backups, and keep it outside version control. Recorded encrypted history cannot be recovered simply by generating a replacement key. The application requires writable `storage/` directories; DDEV handles the normal local permissions.

[Encrypted backups and isolated recovery](docs/encrypted-backups.md) covers private operator setup, PostgreSQL/SQLite native exports, local/optional S3 Restic repositories, independent checkpoints, recovered keys/files and deliberately isolated restoration.

### 4. Create the first administrator account

After migrations, run this command from an interactive terminal:

```sh
ddev codex sis:access:bootstrap --create
```

The command checks the application encryption key before asking for private details. Migrations can succeed without `.enc.key`, but administrator creation cannot. If the key has not been generated on a new installation, run `ddev codex generate:key:file` once, then retry. If an existing key is unreadable or invalid, restore its access or original valid copy.

Enter the administrator's given name, family name, email and password, repeat the password, then confirm. All identity and password inputs are hidden. The password uses `auth.password_min_length`, which defaults to **26 characters**. The system generates the internal username and atomically creates one canonical person, linked sign-in account and first `super` assignment. It creates no prospect application or password-setup email. Public **Apply** can remain disabled; it is for prospective applicants, not staff onboarding.

If the intended administrator already has an account, run `ddev codex sis:access:bootstrap` without `--create`, enter the existing email at the hidden prompt and confirm the first role assignment. Creation never adopts an existing email or resets its password. Both modes refuse further first-administrator grants once a super administrator exists; use **Roles & access** for later access changes and [private staff account setup](docs/person-identity-and-accounts.md) for subsequent staff.

`db:seed` is not an account-installation step. The old `UserSeeder` demonstration accounts and shared preset password have been removed; invoking it now directs operators to the bootstrap command. Migrations create system/reference setup without an administrator login.

Sign in at [the etSIS login page](https://etsis.ddev.site/login/) and open [the staff workspace](https://etsis.ddev.site/admin/). Explore the public portal at [Campus portal](https://etsis.ddev.site/portal/). A fresh installation has system roles and permissions, but no demonstration student/course records. Start with [academic calendar setup](docs/academic-calendar-setup.md) and [grading scales](docs/grading-scale-setup.md), then create fictional catalog and student data as you explore.

### 5. Test, update and give feedback

Run the PHP checks with a bounded memory limit:

```sh
ddev exec php -d memory_limit=192M vendor/bin/phpunit
```

For an existing alpha checkout, review the [roadmap](docs/development-roadmap.md) and relevant migration/setup notes, then update dependencies, migrations and assets:

```sh
git pull
ddev composer install
ddev codex migrate
ddev exec npm ci
ddev exec npm run build:assets
```

Preserve your encryption key and environment when updating. Some alpha changes may require an explicit data conversion or a new disposable test database; a fresh-install walkthrough is not a data-upgrade procedure.

Please [open a GitHub issue](https://github.com/nomadicjosh/etsis/issues) with your commit (`git rev-parse --short HEAD`), environment, steps to reproduce, expected result and actual result. Include a sanitized error or screenshot using fictional data when useful. Workflow and accessibility feedback are welcome. Keep passwords, keys, tokens and real student/staff data out of reports; use a private reporting channel for security findings.

## Screenshots

Screenshots use a test campus and demonstration data. No real student or staff records are shown.

### Campus portal

The public portal welcomes prospects and connects students with applications, courses, campus updates, and student services. [Campus news](docs/campus-portal.md#news-editor-and-publication) now includes self-hosted Tiptap rich-text authoring, author/publisher review, scheduled visibility and safe rendering through Vihzhuo news blocks.

![Campus portal with academic artwork, application links, and student service navigation](docs/screenshots/portal.png)

### Backend dashboard

The staff workspace brings campus metrics, student intake, admissions, and review queues into one dashboard.

![Backend dashboard showing fictional student metrics, an intake chart, admissions counts, and staff review queues](docs/screenshots/admin-dashboard.png)

## Setup documentation

[Online class meetings](docs/online-class-meetings.md) covers editable encrypted Zoom, Google Meet and [BigBlueButton](docs/bigbluebutton-class-meetings.md) connections, reviewed section hosts, bounded server processing, cancellation/reconciliation and private timetable joining. Provider settings are managed in the workspace.

[Profile photos](docs/profile-photos.md) covers personal and institution-managed photos, private cropping/camera capture, optional consented Gravatar, reviewed background photo imports and retention setup.

The [application form studio](docs/application-submission-history.md#application-form-studio) supports a searchable, paged library, institution-defined academic levels and program overrides, responsive containers with one to three columns, sortable field cards, radio choices, question limits, conditional questions, previews and reviewed publication.

[Term types, academic years and terms](docs/academic-calendar-setup.md) explains calendar setup and automatically derived matriculation cohorts. [Initial student matriculation](docs/student-matriculation.md) explains the admissions review, first-program history and retry behavior.

[Application submission history and answer revisions](docs/application-submission-history.md), [admissions decisions](docs/admissions-decisions.md), and [outcome corrections](docs/admissions-corrections.md) describe retained history, staff permissions and reviewed corrections before matriculation.

[Admissions workbench](docs/admissions-workbench.md) covers shared checklists, office routing, handoffs, follow-up queues, private applicant next steps, an admissions inbox and protected documents. [Application withdrawal and return to review](docs/admissions-decisions.md#withdraw-an-application-or-return-it-to-review) preserve earlier outcomes. [Optional checklist enforcement](docs/admissions-decisions.md#checklist-policy-before-acceptance) retains the checklist used for a new decision. [Admission offers](docs/admissions-offers.md) provide private letters and applicant responses. [Applicant withdrawal](docs/admissions-decisions.md#applicant-withdrawal) adds institutional policy, a shared request panel and staff resolution before matriculation. [Deferment](docs/admissions-decisions.md#defer-an-accepted-application) retains the original application and answers while approving a later intake and fresh offer.

[Course subjects](docs/course-subjects.md) explains explicit subject setup, draft assignment and historical publication references.
[Departments and levels](docs/course-classifications.md) explains their searchable setup, combined course assignment and retained publication/report labels.

[Saved report settings](docs/workflow-review.md#saved-report-results-and-automatic-removal) covers static captures, live dynamic reports, optional expiry and scheduled cleanup.

[Report-selected registration](docs/workflow-review.md#register-students-selected-from-a-saved-report) explains choosing up to 25 distinct students from a saved detail report and opening the existing group-registration review, with independent permissions and no enrollment or charge before confirmation.

[Latest registration reporting](docs/workflow-review.md#latest-registration-reports) finds each student’s latest term by dates, including an optional list of students with no retained registration. [Related-record conditions](docs/workflow-review.md#related-record-conditions) require or exclude matching registrations and other records without duplicating report rows. [General report design](docs/workflow-review.md#general-report-design-and-named-joins) covers independent named joins and connected admissions, registration and recorded-credit sources. [Submission-date reports](docs/application-submission-history.md#submission-date-reporting) filter actual applications by recorded submission dates while keeping earlier unknown dates explicit.

[Published program details](docs/program-publication.md) explains combined program/award setup, academic-year publication and retained student cohort labels. Program publications also retain offered specializations and selection limits: institutional ceilings/defaults, program-specific restrictions and optional or required selection. Staff can [review specialization choices within a student’s pursuit](docs/student-program-assignments.md#specialization-choices-within-a-pursuit) against that retained publication. The [specialization requirements builder](docs/degree-audit-builder.md#specialization-requirements) now reuses the group composer, retained publication/cloning and independent runtime student tests. Staff can [assign exact specialization requirement publications](docs/student-program-assignments.md#assign-published-specialization-requirements) from the student pursuit with reviewed history and retained version inspection. An [independent specialization progress review](docs/student-degree-progress.md#assigned-specialization-review) now uses the assigned publication and verified current work through the existing evaluator. Program publications now retain [configurable sharing between degree and specialization requirements](docs/program-publication.md#course-sharing-between-curriculum-components), and the normalized allocator enforces component and group-sharing rules separately. A [combined curriculum progress review](docs/student-degree-progress.md#combined-curriculum-progress) now connects exact assigned components to one verified input collection and sharing-aware search, with captured drilldowns and no saved academic result. The same workflow now supports [specialization exceptions and reviewed course routing](docs/student-degree-exceptions.md#specialization-exceptions-and-course-routing), plus owner-only portal progress. Retained final evaluations and graduation decisions remain separate roadmap milestones.

## Development priorities

[Development roadmap](docs/development-roadmap.md) summarizes working foundations, remaining milestones, relative effort and release acceptance, with historical integrity and security first.

Security, student privacy and historical academic integrity lead continued development. Read the [event-sourcing direction](docs/event-sourcing.md), [architecture and retrofit review](docs/event-sourcing-architecture.md), and [legacy academic field review](docs/academic-history-field-review.md) before changing academic or financial workflows. These reviews distinguish existing capabilities from required implementation work.

[Institutional credit history](docs/academic-credit-history.md) now connects registration, reviewed final grades, reasoned registrar corrections and early/late drops in the shared journal. Credits retain known grading-policy references; older facts are explicitly observed without invented prior authors or dates. [Transfer award history](docs/transfer-credit-history.md) now preserves reviewed source facts, effective-dated corrections and void/reinstatement grading policy in that same journal.

[Registrar prerequisite exceptions](docs/registration-history.md#registrar-prerequisite-exceptions) connect reviewed, expiring pursuit/section approvals to shared student/staff registration and retained history, without awarding prerequisite credit or bypassing other eligibility rules.

[Undergraduate access to graduate courses](docs/graduate-course-registration.md) connects an institution-selected registration-time GPA minimum (default 2.000), assigned-advisor approval, a separate registrar override and an optional minimum in every completed graduate course for continued enrollment. [Section eligible-program lists](docs/section-publication.md#eligible-programs-for-a-section) govern new registration through published offering rules. Earlier accepted enrollment and earned credit remain preserved.

[Registration policies](docs/registration-history.md#publish-registration-windows-and-course-limits) now connect reviewed term windows/course limits, published section self-registration settings and the exact policies accepted with new enrollments. Staff maintain them from the term drawer; later changes preserve earlier decisions and charges.

[Registration history](docs/registration-history.md) now preserves accepted seats, early/late releases and committed section decision order, with registrar-only access to restricted early-drop history. Staff and students can also [review a section change during add/drop](docs/registration-history.md#change-sections-during-adddrop), with the original drop, replacement registration and course-charge changes saved together. [Nested prerequisite routes](docs/course-publication.md#nested-prerequisite-routes) connect counted rule authoring, retained course publications and student/staff registration explanations. [Funding-method reports](docs/workflow-review.md#funding-method-reports) add payment-source summaries and missing-method reviews while keeping private receipt references out of reporting. [Academic advising](docs/academic-advising.md) connects dated primary/additional advisors, registrar review and scoped program/degree-progress access. [Academic standing](docs/academic-standing.md) adds institutional labels, reviewed dated determinations, historical corrections, private progress display, optional retained transcript annotations and Report Studio sources.

[Enrollment load](docs/enrollment-load.md) now connects reviewed institutional/program credit bands with on-demand staff, student and advisor reviews. Active registrations across program changes use their originally registered credits; drops, unknown history and policy inheritance remain explicit. Official census determinations remain separate roadmap work.

[Program campuses and sites](docs/program-publication.md#program-campuses-and-sites) now share the campus library with sections, retain cohort-specific publication labels and offer a Report Studio comparison with current setup. Program locations remain optional and do not restrict online delivery or registration.

[Co-requisites and linked drops](docs/registration-history.md#co-requisites-and-linked-drops) connect retained course requirements, institutional policy, student/staff schedule plans and atomic companion-course drops. Qualifying prior completion avoids duplicate registration and charges; explicit earlier-pursuit reuse remains required. [Section drop policies](docs/registration-history.md#section-drop-policy-overrides) support short-session overrides and reviewed restoration of term inheritance.

The [single protected event store](docs/event-history-foundation.md) serves the framework and domain ports. Its migration converts and verifies existing User/financial events before removing the old event table. Academic writers and richer command attribution still require the documented staged conversion.

Operators can run `php codex sis:history:verify` for a bounded, read-only check of protected event chains, event references and retry receipts, including orphan detection and original request-fingerprint verification. [Limits, continuation and exit codes](docs/event-history-foundation.md#read-only-operator-verification) explain its scope; [Selected account verification](docs/event-history-foundation.md#selected-financial-account-verification) adds read-only balance/posting comparison with `--account=ULID`. [Selected person/profile verification](docs/event-history-foundation.md#selected-person-profile-verification) compares identity, linked account names and encrypted contact/address/emergency/education projections with `--person=ULID`, preserving earlier unknowns and withholding private values. [Selected graduate policy and approval verification](docs/event-history-foundation.md#selected-graduate-policy-and-approval-checks) checks protected publications/decisions, technical counters and original retained references through `--graduate-policy` or `--graduate-approvals=PURSUIT_ULID`. Further projection domains and verified restores remain subsequent work.

The first [published course-definition workflow](docs/course-publication.md) preserves reviewed course codes, catalog/transcript titles, descriptions, fixed credits and prerequisite identities. Course reviews expire after 20 minutes; confirmation retains the actual decision time, while earlier events and completed receipts remain intact. Empty sections can explicitly retain a selected publication; offering-plan publication now reviews and retains those choices with activation in one transaction. New institutional credits preserve the selected reference. [Published section details](docs/section-publication.md) now retain reviewed instructional dates, capacity, delivery, canonical teaching identity and fees. A verified indexed section-version cache now accompanies new publications. New registrations can retain explicitly selected section versions; reviewed amendments update the selection for future registrations while preserving earlier student references and charges. Offering-plan activation now retains reviewed section versions and instructional dates in the same transaction. Complete policy definitions remain subsequent stages; institutional credit creation, grades and drops already use the shared journal described above.

[Optional Moodle integration](docs/optional-moodle-integration.md) combines installation approval, reviewed person-account linking/creation, direct launch and mapped-section student/instructor access in the existing workspaces. Institutions enable each external effect explicitly; normal SIS workflows remain available without Moodle.

Download the [connector 0.7.0-alpha ZIP](dist/moodle/local_etsis-0.7.0-alpha.zip), verify its [SHA-256 checksum](dist/moodle/local_etsis-0.7.0-alpha.zip.sha256), then follow the [installation guide](integrations/moodle/local/etsis/README.md). Upgrade in place to preserve installation identity and receipts. Rebuild distributions with `python3 tools/package-moodle.py`.

[Account setup](docs/moodle-person-links.md) supports linking an existing Moodle account or requesting creation with institutional SSO or a password-setup email. The bounded worker retains the resulting link automatically. Bounded automatic retries and the existing reviewed original-account recovery cover uncertain outcomes; no additional recovery workflow is planned without a demonstrated need. [Direct Moodle launch](docs/moodle-direct-launch.md) uses separate native cookies with a retained etSIS sign-in deadline and server-side validation.

[Section access synchronization](docs/optional-moodle-integration.md#section-course-mapping-and-background-access) links a published SIS section to an existing Moodle course, then reconciles current student and instructor access in bounded background runs. Drops, role changes and instructional access windows suspend connector-owned access while retaining learning records. Section publication can queue course creation under an automatically synchronized subject or department category, selected in etSIS. Existing Moodle categories can be linked explicitly. Opt-in first-use provisioning creates and links eligible missing student/faculty accounts through the existing account worker before roster access. Gradebook import and native institutional acceptance remain open.

[Space scheduling](docs/backend-workspace.md#recurring-meeting-requests) supports recurring room requests with weekday patterns, closures, overnight meetings and a paged conflict review. Approval checks every occurrence together; accepted requests retain explicit UTC meetings without a recurring worker. Rooms have separate codes and names, with searchable building setup and linked building identities. The campus booking calendar adds building/text filters and institution-timezone day views across rooms, with approved/requested counts and connected booking decisions. Campus and room calendars share week/month switching, daily details and filters that survive connected booking actions. Staff can cancel or review a room/time move for one meeting while preserving the rest of its booking and the original meeting history. Label entries with accessible categories and link course-section room meetings to their exact published offering, using its instructional dates in the shared planner. Category changes preserve the actual class link; rescheduling keeps the retained offering reference. Online and hybrid sessions use the same planner without a physical room, and can move between online and room locations. The calendar filters by location. [Section meeting plans](docs/section-publication.md#published-meeting-plans) now publish the approved physical/online schedule through a reasoned review, retaining earlier times, rooms and offering references. [My timetable](docs/section-publication.md#personal-academic-timetable) now gives students and assigned instructors an owner-only term/week/month view of published class times, with retained locations and combined learning/teaching roles. [Possible-overlap reviews](docs/section-publication.md#possible-schedule-overlaps) now identify overlapping published times and offer inline comparisons. Team teaching and institutional conflict policies remain future work.

[Public campus events](docs/public-campus-events.md) now publish explicitly reviewed invitations and approved room and online meeting dates in a searchable portal calendar, with week/month views, daily pages and a live Vihzhuo block. Public content stays separate from internal purposes and class meetings; cancellations hide affected dates and replacements require review. Staff can prepare an editable announcement from the published invitation, then review recipients and delivery through the existing encrypted Communications workflow.

[Booking updates](docs/booking-updates.md) give requesters a private place to review approvals, cancellations and rescheduled meetings. Read tracking keeps newer changes visible without changing the booking revision or sending email.

[Multi-site programs](docs/program-publication.md#additional-offering-sites) now support an optional primary campus and additional offering sites in one editor. Academic-year publications preserve the reviewed locations for existing cohorts; separate current and cohort report templates keep their meanings clear.

[Calendar reporting](docs/workflow-review.md#calendar-period-reports) now groups approved dates by day, month or year in the existing column settings, with monthly admissions, meeting and payment starters. Saved reports and exports retain those choices; missing dates stay unknown and financial totals remain currency-separated.

[Reviewed catalog imports](docs/catalog-imports.md) now share one field-mapping and reconciliation workflow for catalog reference lists, courses and academic programs. Import subjects, departments, levels and other reference lists first, then resolve their codes in course/program imports. Explicit links, exclusions, optional references and guarded retries preserve existing publications and student cohorts. New courses remain inactive drafts; programs return to the normal editor for deliberate academic-year publication.

[Report Studio](docs/workflow-review.md#report-studio-controls) now separates Fields, Filters and Results, with compact actions, grouped All/Any matching cards, drag/keyboard moves and disclosed templates and join filters. Approved record cards also support [latest/earliest whole-row selection](docs/workflow-review.md#latest-and-earliest-related-records), with explicit ties and person-linked application summaries. [Conditional summaries](docs/workflow-review.md#conditional-report-summaries) add per-column rules for side-by-side counts and totals. The same grouped rules apply to saved/shared reports, static captures and reviewed student handoffs. [Scheduling reports](docs/workflow-review.md#scheduling-reports) connect rooms, buildings, booking occurrences and retained offerings, with explicit UTC filters and separate approval/cancellation facts.

[Payment connections and clearing accounts](docs/payment-gateways.md) covers reviewed named Stripe connections, purpose/currency routing and retained checkout assignments. [Balance-limited online payments](docs/payment-capture.md) explains server-controlled partial capture, protected reservations, payment activity and reconciliation; live provider acceptance and settlement remain separate gates.

[Card and ACH choices](docs/payment-method-choice.md) explains how to offer both methods for a USD term account, review the customer's choice and resume its original checkout while sharing one available-balance budget. [ACH application/transcript fees](docs/ach-service-fees.md) extends bank collection to prospect and official-request fee gates, with delayed clearance and preserved original acceptance after returns.

[Shared term-account payment links and email receipts](docs/third-party-payments.md) covers owner-authorized recurring use of one past/current/future term link, partial payments, minimal payer access, server-delivered receipts and reasoned resend review. Links remain usable after term end while money is owed.

[Processor reconciliation](docs/processor-reconciliation.md) connects reviewed individual Stripe costs/credits and bank-matched payouts to original payment evidence and balanced journals, with source deduplication, offsets and retained journal returns. Bulk statements and live provider/bank acceptance remain separate.

[Service-fee income and processing expenses](docs/service-fee-accounting.md) covers prospective retained accounting, recognition choices, gross receipt/refund journals, period controls and reviewed actual processor costs without reducing student payments.

[Student-account accounting](docs/student-ledger-accounting.md) connects student transactions to financial accounts and supports reconciliation and period closing. [Bring existing balances into accounting](docs/student-ledger-opening-positions.md) explains the reviewed process for an institution already using student accounts, while preserving its earlier transactions.

[Student-account reports](docs/workflow-review.md#student-account-reports) now use the same Report Studio for outstanding balances, available credit and billing-term charge/payment/refund summaries. Current balances update atomically with financial events, so report reads need no replay. Currency separation, safe joins and independent finance/student permissions apply to live, shared and fixed reports. [Financial posting reports](docs/workflow-review.md#financial-posting-reports) add original/replacement detail, reversed-posting filters, payment totals and latest payment-posting choices through atomic read models in the same workflow. [Complete exports](docs/workflow-review.md#complete-report-exports) prepare CSVs in the background, with private status/cancellation/download and 24-hour encrypted artifact retention.

[Section enrollment targets](docs/section-publication.md#minimum-enrollment-targets) connect offering setup/publication, a term-filtered staff review and Report Studio. Staff can find under-enrolled sections without loading student lists; earlier accepted offering targets stay intact. Targets are advisory and never automatically cancel a class or change a bill.

[Alternative prerequisite routes](docs/course-publication.md#alternative-prerequisite-requirements) let staff require one or several course requirements while preserving each course count and grade minimum. The editor, publications, cloning and student/staff registration share the same rule; earlier accepted decisions stay unchanged.

[Prerequisite authoring](docs/course-publication.md#prerequisite-choices) supports alternatives and counts such as two of three courses, plus a writing requirement, with courses reusable across requirements and optional per-course grade-point minima. Published rules, shared student/staff registration checks and retained acceptance evidence preserve the accepted meaning.

[Program classifications](docs/program-publication.md#schools-colleges-and-fields-of-study) now include optional schools/colleges and institution-defined fields of study, with searchable setup, retained cohort labels and historical report fields.

[Transcript preparation](docs/workflow-review.md#choose-and-preview-a-transcript-layout) offers Classic and Modern layouts on Letter or A4 paper, with private previews before confirmation. Both the PDF and accessible HTML are retained as prepared; later layout changes cannot reformat an original document. [Institutional release checks](docs/workflow-review.md#institutional-transcript-release-checks) can be configured separately for preparation and delivery, with protected setup authority and retained confirmations.

[Account postings and corrections](docs/workflow-review.md#account-postings-and-corrections) require a reason and the displayed account position. [Review a transaction](docs/workflow-review.md#review-a-transaction) shows the resulting balance and available refund credit before confirmation, sharing the amount-correction service and editor. Payments and refunds support optional [payment methods and private receipt/check references](docs/workflow-review.md#receipt-details), including loan, grant and scholarship. The same editor supports reasoned receipt corrections without changing money and [reviewed reversals](docs/workflow-review.md#reverse-an-entry) with the original amount and resulting balance. Refreshing preserves form values; accepted retries preserve the original posting and reason after later activity. Staff and automated commands retain trusted attribution in the existing protected journal, while earlier unknown context remains unchanged.

[Credit a charge](docs/workflow-review.md#credit-a-charge) applies a reviewed partial or full deduction to a specific charge while retaining the original bill. Staff and student statements show the linked credit; charge totals reflect the reduction. Reversing the charge also reverses its active credits, including during early course drops. A credit balance and an issued refund remain separate decisions.

[Credit-based registration prices](docs/workflow-review.md#credit-based-registration-prices) support term/program rates alongside flat term fees. Each accepted registration retains its credits, rate and rounded charge. Early drops reverse those original charges; late drops retain them. Later price/course changes leave earlier accounts intact, and statements explain the calculation.

[Refund a payment](docs/workflow-review.md#refund-a-payment) records one issued refund across up to ten payment receipts, checking account credit and each receipt’s remaining allowance. The same editor supports reviewed allocation corrections with immutable originals; redistributing a refund does not move more money. Reversing a payment preserves issued refunds. Incoming and outgoing receipt details stay separate and restricted to finance staff; student statements show the payment link. Recording does not send money through a bank or gateway.

[Correct a recorded amount](docs/workflow-review.md#correct-a-recorded-amount) previews the balance change for an explicitly staff-recorded entry, then retains its original and linked replacement together. Stale reviews preserve form values; accepted retries preserve the original correction after later account activity. Automated charges and gateway payments stay with their source workflows.

[Private entry history](docs/workflow-review.md#entry-history) shows an entry's posting, amount/receipt corrections and reversals with recorded times, attribution, retained receipt values and protected reasons. Captured pages require explicit refresh for newer activity; earlier missing details stay unknown. This staff-only read preserves financial events and balances.

[Finance review tasks](docs/workflow-review.md#finance-review-evidence) connect directly to student statements. Authorized reviewers can link existing entries to the encrypted completion outcome, preserving the amounts and status they reviewed. Refreshing stale evidence keeps the note and selection; registrar views continue to show progress only. Completing a task does not post money or certify settlement.

[Billing rules and ledger journals](docs/workflow-review.md#billing-rules-and-ledger-journals) share those financial safeguards: required reasons, stable creation IDs, stale-change checks and atomic audits. Term billing now has searchable names, term/program context, currency amounts and status through an atomic read model. Its bounded upgrade preserves existing events and receipts; repeated creation preserves later retirement/reversal. Workspace monetary entry respects the currency's decimal precision.

[Review student bills](docs/workflow-review.md#review-student-bills) previews flat fees and resulting balances for up to 25 students before confirmation. Previously charged/reversed fees remain distinct, currencies stay separate, stale reviews require another look, and all charges commit together. Repeated confirmations preserve the original result after later account activity.

[Choose students for billing](docs/workflow-review.md#bill-students-selected-from-a-saved-report) hands a checked shortlist from a saved dynamic report to that same review. Student-account detail reports are supported, students appear once, and report access grants no billing or registration authority. Selecting students creates no charges.

[Choose students for messaging](docs/workflow-review.md#message-students-selected-from-a-saved-report) resolves selected students to their current person accounts, then opens the existing composer and recipient review. Draft, queue and background-send confirmations remain separate, with current permissions and the existing sending progress display. Report values are not inserted into messages.

[Holds and restriction history](docs/registration-history.md#holds-and-restriction-history) now preserves person-owned placements and reasoned end-date changes in the shared journal. Authorized staff can review earlier decisions; registration checks the current hold inventory against that history. Private notes remain separate and encrypted. A dedicated office worklist and dated staff delegation now use a separate hold-management permission. [Set up office scope](docs/registration-history.md#set-up-offices-and-delegate-hold-work) through Roles & access. Designated coordinators can [review an office handoff](docs/registration-history.md#hand-off-a-hold-to-another-office), explicitly approve the receiving office's private-history access and retain the original hold effects and decisions. [Individual follow-up](docs/registration-history.md#individual-follow-up) now adds colleague assignment, optional dates and personal/due filters within that same worklist, without granting access or creating another queue.

[Communications](docs/communications.md) connects person, student and application records to one reviewed messaging workflow, with private templates, reviewed institutional template sharing, independent draft copies, searchable recipient checkboxes and a complete message-and-audience review. Send now or schedule a future start in the institution's time zone, confirm once, then leave the screen; the server worker sends bounded batches and the campaign's progress bar shows scheduled status, confirmed sends and messages needing attention. A running server scheduler and configured delivery service are required. Optional [text messaging](docs/text-messaging.md) uses verified, voluntary mobile consent, short reviewed notices and the same background workflow; staff cannot opt somebody else in. Email and SMS can be enabled independently.

[Human resources](docs/human-resources.md) combines job/pay-grade setup, retained hire/end/rehire dates, dated employee position agreements, employment change history and weekly time review. Pay grades, jobs and retained agreements support hourly, monthly and annual rates without automatic conversion. Ending employment reviews and saves affected position closures together. New time entries retain the worked position and its accepted version, while submission and approval check the recorded employment and assignment dates. Earlier unassigned work stays explicit. Position changes retain the reviewed job and compensation terms while closing the old agreement and recording the new one together. Private HR access and protected history preserve the canonical Person identity; payroll remains future work.

[Session-reference housekeeping](docs/sign-in-session-retention.md) now provides a bounded operator command that previews by default and explicitly removes eligible expired references with a grace period, preserving unexpired revocations and remaining launch references. It runs independently of normal page loads and leaves academic history unchanged.

[Optional catalog authoring assistance](docs/optional-authoring-assistance.md) adds consent-based readiness suggestions, course/program description drafts and saved-description rewrite/expansion, plus saved-section, reusable-group and selected degree-composition readiness checks with separate action permissions and replaceable providers. It is disabled until the institution configures a service and approves its data policy. The [degree-progress guide](docs/student-degree-progress.md#dockable-local-guide) stays local and explains captured staff and owner-only student-portal reviews without sending student data to a provider.

The [course group library and degree audit builder](docs/degree-audit-builder.md) provide independent reusable course groups and visual program/year compositions, with checkboxes, drag-and-drop and expandable requirement previews. Degrees retain exact published group versions and institutional policy inputs. A [reviewed student-program assignment](docs/student-degree-requirements.md) retains a specific degree version and actual pursuit start date. Protected [student exceptions](docs/student-degree-exceptions.md) now support course waivers, reviewed substitutions and credit/GPA minimum reductions within one program pursuit. Course groups support credit or course-count totals and optional per-course grade-point minimums. [Global/program grading scales](docs/grading-scale-setup.md) retain score ranges, GPA treatment and approved publication snapshots. The scale editor supplies immutable grade definitions to final-grade, transfer and late-drop workflows; existing records retain their exact grade IDs. A [paged academic-work review](docs/student-academic-work.md) verifies current institutional/transfer records and retained grade facts; **Check requirement matches** explains potential uses against retained requirements and approved exceptions without allocating courses. A [bounded structural allocation engine](docs/degree-audit-allocation.md) now handles overlapping groups and named/quantity constraints. A [retained repeat-credit/GPA calculation core](docs/degree-audit-calculations.md) now separates earned awards, weighted GPA and unresolved historical inputs. [Pursuit-specific academic-work review](docs/academic-input-verification.md#which-pursuit-can-use-the-work) now confines prerequisites and audit inputs to the selected pursuit, with explicit registrar approval for earlier-work reuse. [Registration history](docs/registration-history.md#retained-prerequisite-evidence) now retains exact prerequisite support, and group registration shows readiness before confirmation. The shared command also [rechecks access, deadlines and dated holds before completion](docs/registration-history.md#registration-completion-checks), rolling back all coupled effects on failure. A [single-screen program change](docs/student-program-assignments.md#change-program) creates/selects the new pursuit and closes the former one atomically while preserving student activity and original academic work. Its next action opens [earlier-coursework review](docs/academic-input-verification.md#registrar-review), with cross-page selection and one atomic confirmation for up to 20 reuse approvals. Each work card also opens [attribution and reuse history](docs/academic-input-verification.md#attribution-and-reuse-history) without losing the selection or reason. An on-demand [academic input verification](docs/academic-input-verification.md) cross-checks available current and historical references under bounded replay, without returning partial inputs or removed-record details. The [Credits & GPA review](docs/student-credit-gpa-review.md) now connects verified current inputs and the selected degree policies, explains record contributions and keeps unknown totals distinct from zero. New degree publications can retain [repeat-attempt ordering](docs/repeat-attempt-ordering.md), and latest-attempt GPA can use exact retained instructional dates. An on-demand [course-group placement review](docs/student-course-placement.md) now applies verified work, group eligibility, repeat-credit rules, sharing and approved exceptions without returning speculative partial plans. The combined [Degree progress review](docs/student-degree-progress.md) includes local next-step guidance and compares approved credit/GPA minimums and course-group placement from one verified read, with separate cumulative and overall GPA scopes. Archive-wide completeness, remaining historical equivalence/chronology evidence, complete degree evaluation, retained results and specialization exclusions remain subsequent stages.

Registrar staff can now approve [course-placement preferences](docs/student-degree-exceptions.md#course-placement-preferences), reserving a curriculum course for a chosen group in one pursuit and degree publication. The existing exception history retains approval and revocation; eligibility, earned credits, GPA and charges keep their independent rules.

Course-group reviews now [explain clear shortages](docs/student-course-placement.md#understanding-shortfalls) in eligible credits, distinct courses and required-course evidence. They also [explain supported shared-course shortages](docs/student-course-placement.md#shared-course-shortages) when overlapping groups compete under the retained one-group policy. These explanations reuse the same bounded inputs without additional replay and keep unresolved evidence separate from unmet requirements.

Degree progress also provides an [unused and pending work review](docs/student-degree-progress.md#unused-and-pending-work). Local filters distinguish completed work unused in a proposed group plan, placement alternatives, institutional attempts awaiting final grades and other recorded outcomes. Posting-term filters and 20-record pages reuse the captured result; earned-credit and GPA treatment remain independent.

Authorized registrars can now [review actual course completion dates](docs/academic-completion-dates.md) separately from grade entry. Reasoned corrections preserve earlier dates in the existing academic stream, and completion-date repeat policies use those retained facts without treating later grade posting as later course completion.

New [transfer awards retain an explicitly selected course publication](docs/transfer-course-publications.md), including its accepted transcript title. The retained reference supports exact course-group matching while equivalency credits remain independent. Earlier unknown awards are not backfilled. Registrar staff can now [review an existing award’s accepted definition](docs/transfer-course-publications.md#review-an-existing-awards-accepted-course), preserving earlier decisions and financial facts while correcting its publication reference and transcript labels.

Transfer staff with academic read access can also [review the sending institution's academic-period start](docs/transfer-academic-periods.md). The existing transfer stream preserves source-period corrections separately from completion dates and local posting terms, and term-based repeat-GPA ordering uses the retained source evidence.

New registrations can now retain an explicitly selected [section offering version](docs/section-publication.md#select-an-initial-offering-version-for-new-registrations), with shared enrollment/academic references and preserved early-drop history. [Reviewed offering amendments](docs/section-publication.md#amend-the-offering-for-future-registrations) change that selection for later registrations without rewriting earlier students or charges. People and student directories are search-first using AJAX, with results limited to 50 per request.

Optional [Pell-specific evidence review](docs/federal-aid-eligibility.md#optional-pell-specific-evidence-review) now extends the retained general eligibility case with qualified findings and private owner outcomes.

A reviewed [annual Pell cost calculation](docs/federal-aid-eligibility.md#annual-pell-cost-calculation) now retains qualified full-time term costs and academic-year definitions, applies exact proration and exposes private student totals for supported ordinary semester/quarter cases. Other cost rules, federal packaging and funding remain separate milestones.

[Reviewed Pell Scheduled Award calculations](docs/federal-aid-eligibility.md#pell-scheduled-award-calculation) now connect actual retained 2026–27 ISIR indicators, published year amounts and exact annual costs, with preserved history and private student results. Payment-period limits, complete packaging and funding remain separate milestones.

[Traditional Formula 1 Pell term calculations](docs/federal-aid-eligibility.md#traditional-formula-1-term-calculations) now retain reviewed enrollment evidence, rounded intensity and exact annual/term formula bases, with protected corrections and private student results. Remaining payment limits, cumulative rounding, broader scopes and funding stay separate. [Award-year catalog maintenance](docs/federal-aid-eligibility.md#award-year-catalog-maintenance) requires explicit qualification before another year is enabled.

[Reviewed Pell payment limits](docs/federal-aid-eligibility.md#pell-payment-limit-reviews) now connect same-day COD lifetime evidence, actual all-school annual use and reconciled constant-basis payment history to exact caps and cumulative rounding, with protected history and private student ceilings. Broader reconciliation, fund reservations, full packaging and federal funding remain separate milestones.

[Recorded-prior Pell reconciliation](docs/federal-aid-eligibility.md#reconcile-recorded-prior-pell-terms) now links genuine prior review versions and settled net payments, handles changed term intensity/cost bases and reductions, and applies each payment against its own Scheduled Award. Historical sources remain preserved; full-year recalculation orchestration, broader scopes, reservations and federal funding remain open.

[Recorded-term Pell recalculation](docs/federal-aid-eligibility.md#recalculate-a-recorded-pell-term) now revises Scheduled Award and term bases from a reviewed ISIR while preserving the original eligibility, SAP, costs and enrollment evidence. It retains earlier calculations and clears the outdated payment ceiling. Bounded award-year coordination is covered below; broader scopes and funding remain open.

[Coordinated Pell award-year recalculation](docs/federal-aid-eligibility.md#coordinate-recorded-pell-terms-for-an-award-year) now inventories recorded cases across a student’s pursuits, requires explicit applicable-period completeness, and confirms all supported term recalculations atomically. Changed inventory/source indicators, original receipts and private historical results preserve earlier facts; broader scopes, returns and funding remain open.

[Supported financial no-award results](docs/federal-aid-eligibility.md#record-a-supported-financial-no-award-result) now retain source-bound zero recalculations for the ordinary SAI ceiling or below-minimum route, with preserved original eligibility, historical amounts and private owner explanations. Unknown inputs remain blockers; actual payment/debt/return resolution and funding remain separate work.

[External Pell payment evidence reconciliation](docs/federal-aid-eligibility.md#reconcile-completed-external-pell-payment-evidence) now records qualified settled disbursements and matched completed return allocations for supported financial no-award terms. Exact dated net positions, pending work, immutable observations and linked corrections preserve private history. Student liability, actual cash/COD processing, federal closeout and funding remain separate.

[Institutional-error Pell correction reviews](docs/federal-aid-eligibility.md#review-an-institutional-error-pell-correction) now connect qualified school responsibility to current coordinated calculations, same-day payment evidence and separately attested external completion. Finance-posting authority protects decisions and dependent removals; private history survives reassessment and withdrawal. Student debt, cash movement, federal submission and award-year closeout remain separate.

[Annual student-responsibility Pell assessments](docs/federal-aid-eligibility.md#assess-a-complete-original-student-responsible-overpayment) now combine complete supported institutional periods, reject cross-case duplicate observations, and distinguish a small original overpayment from the remaining balance of a larger one. Protected reassessment/withdrawal history and private student stages preserve original financial facts. Formal notices, objections, collection/reporting and actual funding remain separate.

[Written Pell notice and objection evidence](docs/federal-aid-eligibility.md#record-written-pell-notice-and-objection-evidence) now records qualified external notice dispatch, separate delivery evidence and reasoned objection consideration in that same protected assessment history. Original amounts, decisions and financial facts remain retained; owner statuses stay private. Actual sending, repayment, eligibility and federal reporting/referral remain separate.

[Actual repayment agreements and settled receipt evidence](docs/federal-aid-eligibility.md#record-actual-repayment-agreements-and-settled-student-cash) now retain exact actual installment terms, original resolution periods, performance observations and linked student-cash corrections without changing program returns or financial balances. The [full Pell completion plan](docs/pell-completion-plan.md) tracks the remaining feature and integration gates, using institution-managed SAIG exchange with an optional gateway/provider adapter.

[The federal exchange foundation](docs/federal-exchange.md) supplies the reviewed 2026–27 COD 5.0d wire codec, exact response correlation, encrypted immutable file custody and managed-SAIG/default transport with optional installed provider selection. Protected origination APIs and the staff exchange drawer are connected; COD disbursement reporting, corrected-value reconciliation and live federal acceptance remain open.

[Pell award authorizations](docs/pell-awards.md) reserve exact reviewed amounts in the protected journal, with source-bound staff review, amendments/cancellation, original receipts and private owner history. The [staff account-credit drawer](docs/pell-awards.md#use-the-staff-account-credit-drawer) connects separately qualified partial credits and balanced journals with actual source choices, original cash deadlines and exact uncertain retries. Actual credits and retained federal files restrict ordinary unpaid changes. Failed-payment remedies, program returns and broader federal reconciliation remain open.

[Recipient payments](docs/pell-awards.md#record-actual-recipient-payments) now record qualified actual institution-managed student cash, exact original lot allocations and separate receipt/failure outcomes through a private reviewed staff drawer. Global allocation identity, protected award links, paired account/balanced-journal/checkpoint/audit writes and original retry receipts preserve the actual history. Owners receive curated payment statuses. Failed-payment remedies, program returns and federal reconciliation remain open; this screen calls no bank/provider.

[Failed-payment bank restoration](docs/pell-awards.md#record-actual-bank-restoration) now records actual partial/full incoming funds against the original payment, with separate bank/accounting dates, original allocations and unchanged deadlines. Protected cash/account/balanced-journal/checkpoint/audit writes save together; a global journal identity prevents known incoming allocation reuse. Owners see the restored amount and pending status. Qualified ordinary recipient reissue is connected below; program return and federal reconciliation remain separate required work.

[Recipient reissue](docs/pell-awards.md#record-an-actual-recipient-reissue) now records a separate actual payment from unused restored original allocations, with atomic predecessor/award/account/GL links, preserved deadlines and private staff/owner controls. Partial and later failed attempts retain their histories and safeguards. Program returns, corrections and federal reconciliation remain required work.

[Actual Pell program returns](docs/pell-awards.md#record-an-actual-pell-program-return) now couple genuine original-credit reductions with independently initiated G5 cash returns, exact unused restored allocations and balanced protected accounting. Staff review actual dates and known or unknown settlement; owners see returned/net amounts separately from original gross credits. Downward COD reconciliation remains pending. Unclaimed-check void/stop accounting, later bank outcomes, corrections and broader federal integration remain open.

[Unclaimed-check cancellation](docs/pell-awards.md#record-an-actual-unclaimed-check-cancellation) now records an actual never-cleared check void/effective stop for an institutional program-return decision, restoring the original book cash through protected accounting without inventing an incoming bank transfer or rejected payment. Staff and owners see actual unclaimed/void dates and separate cancelled amounts. The connected program-return step and independent downward COD reconciliation remain distinct; later bank outcomes, corrections and other disposition scopes remain open.

[Annual Pell settings](docs/pell-awards.md#institutional-setup) are configured through **Students → More → Pell settings**, with delegated configuration authority, review/confirm, retained publication history and installed optional provider choices. Pell environment variables are no longer used.

[Protected Pell origination APIs](docs/federal-exchange.md#protected-origination-operations) now connect real approved awards to atomic outbox links/fences, reviewed private handoff/download, transfer evidence and matched response intake. The [staff exchange drawer](docs/federal-exchange.md#use-the-staff-exchange-drawer) connects these reviewed actions to the annual award screen with private status/history, exact uncertain retries and independent operator duties. Student financial history stays curated. Global queues, failed-payment remedies, COD disbursement/correction reconciliation and live acceptance remain open.

[G5 bank outcomes and retries](docs/pell-awards.md#record-actual-g5-bank-outcomes-and-retries) now preserve the original student credit reduction through actual settlement, failure, fund recovery and new return attempts. Bank/liability accounting stays separate from student-account entries and downward COD reconciliation. Private staff controls, curated owner totals and exact uncertain retries are connected; broader Pell completion gates remain tracked.
