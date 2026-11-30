# etSIS system glossary

This is a plain-language reference for terms used in etSIS screens, documentation and the development roadmap. Each definition explains what the term means in this project. The linked workflow guides and [roadmap](development-roadmap.md) describe the current implementation and remaining work.

For the technical language in the roadmap, start with [journal](#journal-event-journal), [projection](#projection-read-model) and [ULID](#ulid).

Find terms by topic:

- [People, accounts and access](#people-accounts-and-access)
- [Academic setup and curriculum](#academic-setup-and-curriculum)
- [Registration and academic work](#registration-and-academic-work)
- [History and reviewed decisions](#history-and-reviewed-decisions)
- [Student finance](#student-finance)
- [Reports and selected populations](#reports-and-selected-populations)
- [Server processing and technical terms](#server-processing-and-technical-terms)
- [Websites and integrations](#websites-and-integrations)


## People, accounts and access

### Person / canonical person

The main identity record for a human being. *Canonical* means this is the identity other records refer to. One person can be a student, employee and faculty member at the same time; adding a capability keeps the same person and their existing history. See [person identity and accounts](person-identity-and-accounts.md).

### Sign-in account

The account a person uses to authenticate and access etSIS. It is linked to the person. It is separate from a student's financial account. A staff-created account awaits private initial password setup.

### Institutional ID

The institution's identifier for a person, such as the student or employee number staff recognize. It is separate from the internal database identifier. A change of role does not require a second person identity.

### Role, permission and scope

A **role** groups permissions, such as an institution-defined Registrar role. A **permission** allows a particular action, such as reading student records. **Scope** determines which records that action covers, such as a student's own record or a faculty member's assigned section. Employment, department membership or a screen's visibility alone does not establish every permission. See [authorization](authorization.md).

### Authentication / authorization

**Authentication** establishes who signed in. **Authorization** checks whether that person can perform this action on this record. Being signed in does not by itself authorize access to another person's information.

### Owner

In an owner-only workflow, the person whose record or private artifact is being accessed. For example, a student can read their own permitted portal records. A separate staff permission is needed to read another student's record.

### Delegation

Assigning work or responsibility to another authorized colleague. A case assignment does not grant the colleague the permissions needed to read or decide that case. See [office queues](transcript-worklists.md).

### Super administrator

An enabled account holding the protected `super` role. This is distinct from an ordinary administrator role. Maintenance-mode sign-in checks require this protected role. See [maintenance mode](maintenance-mode.md).

### Institution-managed profile photo

A **profile photo** belongs to the canonical person. A staff-selected **institution-managed photo** is protected from personal upload, camera, Gravatar or removal changes; authorized staff make reasoned corrections. Recorded selections retain their history, while superseded image bytes follow a separate retention deadline. [Profile photos](profile-photos.md) explains the editors and reviewed server imports.


## Academic setup and curriculum

### Academic program / program code

A defined path of study offered by the institution. The **program code** is its institution-chosen label, such as `ARTS-UG` or `BA.ENG`. etSIS does not derive the award, academic level or department from that spelling; those are explicit settings. See [program publication](program-publication.md).

### Pursuit / student-program assignment

One student's particular instance of pursuing a program. The program describes the offering; the pursuit records this student's participation, start, status and retained curriculum context. Historical pursuits remain separate when the student changes programs. See [student-program assignments](student-program-assignments.md).

### Primary program / primary pursuit

The recorded program pursuit used as the student's primary context. Other pursuits and their histories remain separate. A primary designation does not itself prove that the pursuit is active, registration-eligible or graduated. See [primary-program history](student-primary-program-history.md).

### Award / degree

The qualification a program offers, such as a Bachelor of Arts or certificate. Configuring an offered award does not confer that qualification on a student. Actual graduation or credential-award decisions are separate from program setup and degree progress.

### Curriculum component

A selectable part of a program's curriculum, such as a major, minor, concentration, track or specialization. The interface groups these under **Majors, minors & specializations**. Published selection rules determine which combinations are required or allowed.

### Major / minor / specialization

A **major** identifies the main field of study; a **minor** identifies an additional curriculum area. A **specialization**, concentration or track identifies a configured focus. etSIS retains the chosen component types and requirements. A linked focus can require a particular major. For a broad `ARTS-UG` program, English and History can be separate major choices; the program need not be duplicated for each major. See the [worked broad-program example](program-publication.md#example-a-broad-ba-program-with-one-major-and-an-optional-minor).

### Institutional ceiling / program selection limits

The **institutional ceiling** sets the overall boundary for curriculum-component selections. A program sets its own permitted counts within that boundary, including type-specific counts where configured. For one required major and an optional minor, the published rules must allow the two components together. See [component selection rules](program-publication.md#majors-minors-and-curriculum-component-types).

### Department / school or college

A **department** is an organizational unit, such as English. A **school or college** can group departments, such as a College of Arts & Sciences. These describe responsibility; they are separate from academic level and award. A department can serve several academic levels, and a broad program can leave its own department blank. See [curriculum ownership](program-publication.md#departments-and-curriculum-ownership).

### Academic level / course level

**Academic level** classifies study, such as undergraduate or graduate. **Course level** is a separate institution-defined course classification, such as introductory (100 level) or advanced (600 level). Program and course codes do not automatically establish these classifications. See [course classifications](course-classifications.md).

### Course / course code / course number

A **course** is a catalog definition used to create offerings. Its **course code** identifies it in the institution's catalog, for example `HIST 101`. Its optional **course number** can be `101`; that number alone does not distinguish History from `MUSIC 101`. The subject and full course code provide the surrounding identity. See [course publication](course-publication.md) and [subjects](course-subjects.md).

### Course section / offering

A particular offering of a course that students register into, with its own term, dates, teaching arrangements, capacity and policies. One course can have several sections in the same or different terms. See [section publication](section-publication.md).

### Meeting plan

The published schedule of instructional meetings for a section. Working bookings and their approval are separate steps; changing a booking does not silently replace a retained published meeting plan. See the [meeting-plan guide](workspace-guides.md#meeting-plan-publication).

### Academic year / term / term type

An **academic year** organizes the institution's academic calendar and curriculum publications. A **term** is a configured teaching or enrollment period. A **term type** classifies it, such as semester or quarter. The institution defines the actual dates. See [calendar setup](academic-calendar-setup.md).

### Cohort / catalog year

In the student-program workflow, the retained academic-year program publication selected for that pursuit. The normal selection comes from the entry term; an authorized reviewed cohort change can select another publication. Later catalog edits do not automatically move existing students. Degree and component requirements are selected through their own workflows. See [cohort changes](student-program-assignments.md#review-a-cohort-change).

### Publication / retained definition

A deliberately accepted version of a course, program, policy or other meaningful definition. A **retained definition** is the exact publication kept with a student's decision or assignment. Updating today's draft does not rewrite that earlier context. See [program publications](program-publication.md).

### Degree requirements / course group

**Degree requirements** describe the published credits, GPA, courses, groups and policies used to evaluate a pursuit. A **course group** is a reusable set of course requirements, such as a set of electives. A program's descriptive publication and its degree requirements are separate publications. See the [degree-audit builder](degree-audit-builder.md).

### Contact hours / clock hours

**Contact hours** measure instructional contact under an institutional policy. etSIS's fallback uses 50 instructional minutes per contact hour, expressed per typical teaching week; the institution can publish another rule. **Clock hours** describe elapsed time, with 60 minutes in an hour. Neither is automatically an academic-credit or payroll award. See [teaching contact hours](human-resources.md#institutional-time-review-and-teaching-contact-policy). **Scheduled elapsed minutes** in reports measure the whole booked UTC interval, including breaks; they do not apply this contact-hour policy or prove attendance. See [meeting duration](workflow-review.md#scheduled-meeting-duration).

### CEU — continuing education unit

A separate unit used for continuing education and professional development. Offered CEUs and a student's earned CEUs are separate recorded quantities. They are not academic college credits, are not used as academic transfer credits, and appear through the dedicated CEU record/transcript workflow. See [earned CEUs](earned-ceu-records.md).

## Registration and academic work

### Course auditing / auditor

Attending a section under an explicit audit enrollment basis. An auditor uses a seat and pays the
institution's configured audit/term fees, with zero academic credits, GPA points or CEUs. Transcripts
use AU or AU/W designations. A degree audit evaluates degree progress; course auditing records
noncredit attendance. See [course auditing](course-auditing.md).

### Registration / enrollment

An accepted placement of a student into a course section. Registration checks, seat allocation, academic-attempt creation and applicable charges are coordinated by the registration workflow. A preview or waitlist request is not an accepted enrollment. See [registration history](registration-history.md).

### Academic-credit record / attempt

The student's record of a particular institutional or transfer course attempt and its accepted academic outcome. A record can exist while a final grade is pending or with zero earned credits. It is distinct from the course's catalog definition and from a financial posting. See [academic work](student-academic-work.md).

### Registered / attempted / earned credits

**Registered credits** describe the accepted enrollment quantity, including reviewed corrections. **Attempted credits** describe the academic quantity attached to the attempt. **Earned credits** describe the accepted award. These quantities have separate purposes and need not always match. See [credit policies](course-credit-policies.md) and [registered-credit corrections](registered-credit-corrections.md).

### Institutional credit / transfer credit

**Institutional credit** is recorded for the institution's own academic work. **Transfer credit** is an accepted award through the formal transfer-evaluation workflow. Recording an external course or creating an equivalency alone does not award credit to a student. See [transfer-credit history](transfer-credit-history.md).

### Same-institution receiving transfer

A separately reviewed transfer award accepting institutionally earned coursework from a genuinely conferred pursuit into another pursuit for the same student. It preserves the original attempt, grade, completion date and credential; the new receiving credit belongs only to the selected pursuit and provides no institutional residency credit. Ordinary course reuse is not this approval. See [same-institution transfer evaluation](same-institution-transfers.md).

### External course / transfer equivalency

An **external course** describes a sending institution's course. A **transfer equivalency** records its approved relationship to a receiving institution's course and applicable award rules. The individual student's transfer award is a separate decision. See [transfer publications](transfer-course-publications.md).

### Earlier-work reuse

Explicit approval to make eligible earlier work available to another pursuit under the supported institutional rules. It is separate from formal transfer evaluation. The project's required policy for work from a previously graduated program is formal transfer evaluation into the receiving pursuit; a general reuse approval is insufficient. Active or closed pursuit status alone does not prove graduation. See [completed-degree work](student-academic-work.md#work-from-a-previously-completed-degree).

### Prerequisite / co-requisite

A **prerequisite** is a requirement that must be satisfied for registration, such as eligible earlier coursework with the required grade. A **co-requisite** requires a companion enrollment under its configured rules. Their source, grade, date and pursuit conditions remain part of the registration check. See [course publication](course-publication.md) and [registration](registration-history.md).

### Waitlist / FIFO

A **waitlist** records requests for a section without enrolling or charging the student. **FIFO** means first in, first out: the supported queue uses accepted server-side request order and current eligibility. Browser click times do not establish accepted queue order. Each section must allow waitlisting. See [section waitlists](registration-history.md#per-section-waitlists).

### Drop / withdrawal / reinstatement

An **early drop** can remove current enrollment and academic rows and reverse the applicable charge while preserving restricted history. A **late withdrawal** retains the attempt with its accepted withdrawal outcome. **Reinstatement** is a separate reviewed decision to restore an eligible tracked withdrawal; it does not automatically resolve money or reopen every closed attempt. See [registration history](registration-history.md).

### Hiatus / institutional withdrawal

A student lifecycle case describing a break from study or institutional withdrawal. It is separate from a drop in one course section. The guided plan coordinates explicitly selected course outcomes and preserves the case's reasoned decisions. See [student activity history](student-activity-history.md).

### Completion date / posting term / recorded time

The **completion date** states when the work was actually completed, when known. The **posting term** states where it belongs in the local academic record. **Recorded time** states when etSIS accepted the decision. These are separate facts; a later correction does not mean the course was completed later. See [academic dates](academic-completion-dates.md).

### Gradebook / final grade

The **gradebook** contains working assignments, marks and calculation settings for a section. A **final grade** is an authorized academic decision, with its accepted grading evidence. A gradebook suggestion does not automatically become the student's authoritative final grade. See [academic-credit history](academic-credit-history.md).

### GPA — grade point average

A weighted academic result calculated from eligible credits and grade points under the retained grading, repeat and transfer policies. In the combined degree-progress review, institutional-only **cumulative GPA** is distinct from policy-controlled **overall GPA**, which can include eligible transfer work. Read the scope shown by the particular review. See [credits and GPA](student-credit-gpa-review.md#general-degree-minimums-and-distinct-gpa-scopes).

### Student load / academic standing / hold

**Load** classifies a student's study quantity under a policy, such as full-time. **Standing** records an academic status, such as probation. A **hold** restricts a particular action under its applicable dates and rules. They are separate decisions; one label does not automatically establish every restriction or financial-aid outcome. See [load](enrollment-load.md) and [standing](academic-standing.md).

### Degree audit / degree progress / graduation

A **degree audit** evaluates academic work against requirements. **Degree progress** presents the supported results, shortages and unresolved evidence for a pursuit. **Graduation** or credential conferral is a separate authorized award decision. A favorable review, a closed pursuit or a program's offered degree does not by itself establish graduation. See [degree progress](student-degree-progress.md) and its remaining [roadmap work](development-roadmap.md#3-student-degree-audit-evaluation).

### Exception / waiver / substitution

An **exception** is an explicitly approved adjustment within a pursuit and its retained requirements. A **waiver** removes a specified course requirement; it does not grant earned credit or automatically reduce every minimum. A **substitution** approves a particular replacement. See [student degree exceptions](student-degree-exceptions.md).

### Transcript / prepared original

A **transcript** presents the student's academic record using an approved layout and scope. A **prepared original** preserves the values and layout captured for that document. Later corrections can affect a newly prepared transcript while leaving an earlier issued original intact. Ordinary academic and CEU transcripts have separate scopes. See [transcript worklists](transcript-worklists.md) and [CEU transcripts](earned-ceu-records.md#separate-academic-and-ceu-transcripts).

## History and reviewed decisions

### Event / business event

A recorded fact that a consequential business action was accepted, such as a grade correction or payment posting. Opening a drawer, receiving a notification or clicking a button is not automatically a business event. Events describe accepted facts, rather than proposed actions.

### Journal (event journal)

The protected record of authoritative business events. etSIS uses one shared domain event journal, with related events organized into streams. For example, correcting a grade records a new accepted fact while preserving the earlier grade decision. This journal is distinct from a [financial journal](#financial-journal-general-ledger).

### Stream / stream position / stream head

A **stream** is the ordered history for one business record, such as one academic-credit attempt. Its **position** is the sequence number of an event within that history. Its **head** identifies the latest accepted position and associated integrity information. A position is not a student number, academic rank or browser click time.

### Event sourcing

Keeping meaningful accepted events as the authority from which the relevant state can be *reconstructed*. etSIS applies this selectively to consequential academic, person, lifecycle and financial workflows. Reference lists and working drafts can use ordinary editable storage. See [event-sourcing direction](event-sourcing.md).

### Projection (read model)

A prepared representation of data used to answer reads efficiently. For example, the academic-date projection supplies the currently accepted completion date to reports without replaying the journal each time. An event-derived projection can be reconstructed from verified recorded history; it does not replace that history. See [institutional academic-date reporting](institutional-academic-date-reporting.md).

For example, a recorded C grade is corrected to B. The journal retains both decisions; the current projection shows B. An earlier prepared transcript keeps its captured C; a newly prepared transcript uses B.

### Snapshot / retained context

A captured set of values kept for a particular decision, document or report. A student's retained course title, grading policy or curriculum publication explains the rules accepted at that time. A snapshot cannot supply earlier facts that were never recorded.

### Audit trail / access audit

A record of an action taken by a user or process, including some private reads. It serves a different purpose from the academic or financial event itself. For example, `waitlist.queue_read` records access to the queue; that entry alone does not mean someone joined, moved in or left the waitlist.

### Actor / reason / effective date / recorded time

The **actor** is the person or authorized process responsible for a decision. The **reason** explains why. The **effective date** is when the decision applies in the business record. **Recorded time** is when the system accepted it. A decision entered today can have a separately authorized earlier effective date; the recording time remains today's actual acceptance time.

### Review / confirmation / stale review

A **review** captures a proposed change and its relevant records, policies and authority. **Confirmation** asks the server to accept that reviewed change. A review becomes **stale** when something it depends on changes, or its permitted review period expires. Refreshing prepares a new proposal; it does not silently accept the old one.

### Expected version / concurrency

The **expected version** states which revision the caller reviewed. **Concurrency** means more than one request can act at the same time. The system rechecks the relevant versions and rules to prevent one request from silently overwriting another or allocating the last seat twice. Editor revisions, publication revisions and event positions are context-specific numbers.

### Operation ID / idempotency / operation receipt

An **operation ID** identifies a particular request. **Idempotency** means retrying that same accepted request returns its original outcome rather than performing it twice. An **operation receipt** retains that outcome for recovery. A retry does not restore old state after a later correction, and a receipt is not by itself proof that an external payment settled.

### Correlation reference

A reference connecting related actions across a wider workflow. For example, it can connect the separate registration and financial consequences of one decision. It helps follow the relationship without treating every related event as the same stream or request.

### Atomic transaction / rollback

An **atomic transaction** accepts its coupled database changes together. A **rollback** cancels those uncommitted changes when a required step fails. For example, a failed registration confirmation must not leave an accepted seat with a missing required academic or financial write.

### Replay / rebuild

**Replay** reads recorded events in their accepted order to reconstruct the supported state. A **rebuild** produces a replacement projection from that history. Replay must not send messages again, repeat payments, grant access or invent missing events. See the [history architecture](event-sourcing-architecture.md).

### Reconciliation / checkpoint

**Reconciliation** compares recorded evidence with the relevant current records or projection. A **checkpoint** retains information about the history processed so far, such as its position and integrity reference. Checkpoints and projections still require verification; they do not replace the journal or its backups. Follow the particular guide for whether a command only inspects or can deliberately repair a projection.

### Unknown / NULL / zero

**Unknown**, often stored as `NULL`, means the fact is not available or was not recorded. **Zero** is an actual recorded quantity of none. An unknown completion date or credit quantity must not be treated as a known date or zero just to finish a calculation.

### Immutable / correction

**Immutable** means an accepted historical fact is preserved. A **correction** records a new attributed decision that changes the accepted current result while retaining the original. It does not mean that staff can never correct a mistake.

## Student finance

### Student account / balance

A **student account** holds recorded financial postings for the student in its applicable context and currency. Its **balance** reflects those postings. A sign-in account and a student's earned academic credits are different records. See [Finance workflows](workflow-review.md).

### Charge / payment

A **charge** records an amount assessed to the student. A **payment** records money received or an accepted provider outcome under the payment workflow. A proposed registration charge is not yet a payment request or evidence that money was received.

### Account credit / withdrawal credit

An **account credit** reduces a charge under the accepted financial rules. A **withdrawal credit** is the reduction calculated from an institution's applicable published withdrawal schedule. Neither awards academic credit nor automatically returns cash. See [withdrawal credit schedules](withdrawal-credit-schedules.md).

### Refund / reversal

A **refund** records an authorized return of money through the supported payment workflow. A **reversal** offsets an earlier posting while preserving its history. These are separate from deleting a notification, dropping a course or awarding an account credit. See [payment refunds](workflow-review.md#refund-a-payment).

### Billing rule / retained charge source

A **billing rule** defines when and how an assessment is proposed. A **retained charge source** records the pricing and classification accepted for an actual posting. Later changes to today's prices do not silently reprice that original charge. See [account charge reports](account-charge-reports.md).

### Tuition schedule / credit bracket

A **tuition schedule** calculates term tuition from registered academic credits and an explicitly selected income account. A **credit bracket** defines a range with a flat amount and optional additional-credit rate. Student assignments override program assignments, which override term defaults; an existing bill retains its accepted schedule. CEUs do not increase this credit quantity. See [tuition and invoices](tuition-invoicing.md).

### Pending term bill / invoice

A **pending term bill** holds estimates awaiting staff review; it does not change the payable balance. An **invoice** retains the actual reviewed charges, including adjustments and zero-amount exclusions, and posts positive charges to the student account and general ledger atomically. Later payments and credits change the account statement without rewriting the invoice. See [invoice review](tuition-invoicing.md#review-and-issue-an-invoice).

### Refund policy / pending refund credit

An **invoice refund policy** defines dated percentages and eligible tuition/course fees, with a schedule default or account override. A **pending refund credit** is the captured proposed reduction from an accepted withdrawal. Finance must approve it before it reduces the account; it does not issue cash or rewrite the invoice. Earlier credits and pending proposals limit further credit against each original charge. See [tuition refund policies](tuition-refund-policies.md).

### Financial journal (general ledger)

A **financial journal** records balanced debit and credit lines. The **general ledger**, or **GL**, organizes those postings by financial account. This is a different use of *journal* from the shared business-event journal. [Student-account accounting](student-ledger-accounting.md) connects new accepted account transactions to their retained mapping and ledger journals. Existing balances use a separate reviewed opening-position conversion.

### Opening-position conversion

**Opening-position conversion** connects existing verified student balances to a newly configured general ledger. Finance reviews an approved source worksheet, confirms accounts in pages, reconciles both amounts owed and credit balances, then activates accounting. It establishes an opening accounting position without charging the student again, collecting cash or inventing earlier transactions. See [bring existing balances into accounting](student-ledger-opening-positions.md).

### Receivable control account / counterpart

The **receivable control account** is the financial account through which the institution records what students owe or have in credit. A **counterpart** is the other financial account used to balance a transaction, such as the selected charge or payment account. The control account stays connected once configured; correcting a charge retains its original counterpart even after a mapping change.

### Payment connection / clearing asset

A **payment connection** identifies a verified provider merchant, currency, live/test mode and encrypted credentials. A **clearing asset** records gross funds received through that provider before bank settlement. A **payment route** chooses a connection for a purpose and currency. Each checkout retains its own connection revision and clearing assignment; editing today's setup does not move an earlier receipt. See [Payment connections](payment-gateways.md).

### Processor reconciliation / bank payout

**Processor reconciliation** compares a provider item with genuine payment evidence and records separately reviewed costs, credits or bank movement. A **bank payout** moves money from processor clearing to the institution's bank asset; it is not another student payment. For example, a USD 100 receipt stays USD 100 while its USD 3 fee and USD 97 bank transfer receive separate journal entries. An offset corrects the accounting decision without asking a provider to refund money. See [Processor reconciliation](processor-reconciliation.md) for supported individual items and the separate remaining statement/matching boundaries.

### Card authorization / capture / reservation

A **card authorization** asks the provider to hold funds without recording an SIS payment. **Capture** collects an authorized amount. A protected SIS **capture reservation** allocates the balance still owed while the server completes or verifies that collection. For example, a USD 100 checkout can capture USD 75 if the balance falls before reservation. **Funds received** means collection is verified but the financial receipt still awaits posting; it is separate from **Payment recorded**. See [Balance-limited online payments](payment-capture.md).

### Shared payer link / payment receipt email

A **shared payer link** lets its holder contribute to one student term account without a student sign-in. The actual student owner creates, copies, regenerates or revokes it. The link keeps its selected past/current/future term and does not expire at term end. It shows limited billing information and supports partial payments; possession does not establish the payer's identity or relationship to the student.

A **payment receipt email** is an optional acknowledgment queued after a verified payment is actually posted, using the original amount received and posting time. **Accepted by mail transport** does not establish inbox delivery. An uncertain send requires deliberate staff review before resending. See [Shared term-account payment links and email receipts](third-party-payments.md).

### Unearned fees / income recognition / processing expense

**Unearned fees** are collected funds held as a liability before the institution's configured recognition point. **Income recognition** is the accounting decision to record eligible net collected fees as income; receiving money and recognizing income can happen at different times. A **processing expense** records an actual provider cost separately from the person's gross payment. For example, a USD 25 fee can first credit unearned fees, move to fee income when its request is accepted, and retain any processor cost as a separate expense. See [Service-fee accounting](service-fee-accounting.md).

### Accounting period / reconciliation / closing

An **accounting period** has inclusive dates in the institution's selected accounting timezone and is independent of academic terms. **Reconciliation** verifies its recorded activity against retained sources and checkpoints. **Closing** prevents further postings to that period; a reasoned authorized reopening retains the earlier closing decision. The accepted accounting date can differ from an academic or financial source's earlier business effective date. See [Reconcile and close](student-ledger-accounting.md#reconcile-and-close).

### Service fee / assessment / waiver

A **service fee** is an optional charge for one application or official transcript request. Its **assessment** retains the quoted amount, currency and policy for that person and target. A **waiver** is an authorized, reasoned decision excusing the remaining fee; it is distinct from money received. A **completed refund** records money actually returned against an earlier receipt. Neither a later refund nor a policy change erases the original receipt or accepted service. See [Application and official transcript fees](service-fees.md).

## Reports and selected populations

### Dataset / source / field

A **dataset** is an authorized starting set of report records, such as academic credits. A **source** supplies the relevant facts; a **field** is an available value, such as completion date. Hidden filters and related sources retain their own access requirements. See [Report Studio](workflow-review.md).

### Join / named copy

A **join** connects related records, such as students and their registrations. A **named copy** gives a supported relationship another independent branch, for example one branch for Fall registrations and another for Spring. Adding a join does not grant access to its data.

### Grain / fan-out / distinct count

**Grain** means what one record represents: one student, one registration or one payment. **Fan-out** occurs when a join produces several rows for the same original record. A **distinct count** counts unique chosen references rather than every joined row. Three registrations for one student are three registration records and one distinct student.

### Aggregate / summary

In a report, an **aggregate** combines values, such as a count, sum, average, minimum or maximum. A **summary** groups those results by selected fields. A maximum date by itself does not select all the other values from that same record; whole-record latest/earliest selection is a separate operation.

### Dynamic report / static result

A **dynamic report** runs its saved definition against current supported sources. A **static result** preserves the values captured when it was prepared. Later corrections can change a fresh dynamic result without rewriting the static one. Current authorization and retention controls still apply to saved results.

### Recorded cutoff / as-of report

A report using supported facts recorded on or before a selected point in time. It can only use history actually captured. Some labels can remain explicitly current, and a recorded cutoff is distinct from a business effective date. See [historical financial reporting](workflow-review.md#historical-student-financial-reports).

### Population / reviewed handoff

A **population** is a selected set of students matching an authorized source. A **reviewed handoff** passes an explicit selection to a permitted workflow, such as group registration, billing or messaging. Matching a report does not automatically register, bill or contact everyone in it. See [report-selected registration](workflow-review.md#register-students-selected-from-a-saved-report).

### Export / CSV

An **export** prepares report data for an authorized download. **CSV** is a plain-text format that spreadsheet applications can open. Complete background exports are prepared on the server with size, source-access and retention limits; a displayed page and a complete export are different scopes. See [complete report exports](workflow-review.md#complete-report-exports).

## Server processing and technical terms

### ULID

A generated, 26-character internal record identifier, such as `01K00000000000000000000001`. The name expands to *Universally Unique Lexicographically Sortable Identifier*: the identifiers can be ordered as text. Staff normally use meaningful codes or institutional IDs instead. A ULID identifies a record; it does not grant permission or prove the order of registration clicks or academic attempts.

### Primary key / foreign key

A **primary key** identifies a database row. A **foreign key** links a row to a record in another table. For example, a student's reference to their person record connects the two without copying the person's identity. New SIS records generally use ULIDs for these internal identities.

### CRUD

Short for *create, read, update and delete*: ordinary record management. Reference data and working drafts often use this approach, with appropriate permissions and change auditing. It is distinct from preserving consequential business decisions as events.

### CQRS

Short for *Command Query Responsibility Segregation*. In plain language, changing records and reading them have separate responsibilities. A registration command enforces enrollment rules; a report reads an appropriate prepared source. Reports do not need to replay the event journal to answer ordinary questions.

### Domain / DDD / aggregate

A **domain** is an area of institutional work, such as Admissions or Registration. **DDD**, or *domain-driven design*, organizes software around those business concepts and rules. An **aggregate** is a business model that keeps a related set of rules and changes consistent, such as a student account. This meaning of aggregate is separate from a report's sum or count. See [domain organization](domain-organization.md).

### Repository / adapter / DTO

A **repository** is a contract for storing or retrieving a particular kind of business data. An **adapter** implements a connection to storage or another service. A **DTO**, or *data transfer object*, carries a defined set of values between parts of the application. These are developer terms, not additional student records or office procedures.

### Background job / worker / scheduler

A **background job** is server work prepared for processing outside the browser request. A **worker** performs it; a **scheduler** starts eligible work at configured times. Uploading a file still involves a browser request, but the accepted import runs on the server. Background processing still has configured file, record, time and memory limits. See [server imports](catalog-imports.md#server-processing-progress-and-notifications).

### Queue / lease / outbox

A **queue** holds work awaiting processing. A **lease** temporarily assigns work to a worker to coordinate competing workers. An **outbox** retains pending external effects for controlled delivery. A queued or leased notice is not proof of successful delivery. These technical queues are distinct from an academic waitlist.

### Dry run / apply

A **dry run** inspects or previews the supported work without applying its business changes. **Apply** deliberately accepts the effect described by that command. Defaults and flags vary, so follow the command's own guide. For example, academic-date reconciliation inspects by default and requires `--apply` to install a verified replacement index.

### Migration / import / database conversion

A **migration** makes a controlled database structure or data change for an application version. An **import** brings external records through an intake workflow with identity and dependency checks. A **database conversion** moves an installation to another database engine. etSIS recommends choosing the engine at installation and keeping it; conversion needs separate verification. See [installation](../README.md#install-and-setup-for-alpha-testing) and [conversion notes](postgresql-conversion.md).

### PDO / database driver

**PDO** is the PHP database interface used by the application. A **driver** connects it to a database family, such as PostgreSQL or MariaDB/MySQL. Portable code and compiler tests support several engines, while actual installation/workflow qualification has its own scope. See [fresh-install qualification](fresh-install-qualification.md).

### Cache

A disposable stored copy used to avoid repeating work. Losing or clearing a cache must not erase authoritative event history. A cache is different from a database backup, a retained transcript or an encrypted artifact needed for recovery.

### Artifact / retention / backup

An **artifact** is a stored output or working file, such as a prepared transcript, reviewed import or report export. **Retention** determines how long it must be kept and when removal is allowed. A **backup** is a recovery copy of required data and files. Encrypted records also require their applicable keys for recovery; creating a new key does not recover old encrypted data.

An **encrypted backup bundle** pins the native database export, private files, source release and matching history checkpoint. Its **isolated recovery package** verifies recovered bytes in a new private directory; it does not import or activate the SIS. Keep the bundle's component snapshots together. See [encrypted backups](encrypted-backups.md).

### Encryption / sealed data / masking

**Encryption** protects stored contents using a key. **Sealed data** includes protection intended to detect unauthorized changes as well as conceal the protected contents. **Masking** limits what is displayed, such as showing only the last four digits of an identifier. Masking is a display rule, not a replacement for encrypted storage or access checks. See [person identifiers](person-ssns.md).

### CSRF / private, no-store response

**CSRF**, or *cross-site request forgery*, describes an attempt to cause an unwanted authenticated browser action; the application's request checks help protect mutations. A **private, no-store response** instructs caches not to retain that response. Neither setting replaces the action's record-access checks or changes database retention.

### UTC / local institutional date

**UTC** is a shared time reference used for recorded timestamps. A **local institutional date** is interpreted under the workflow's applicable institutional timezone. A local business date and a UTC timestamp are not interchangeable, especially around midnight.

### Tenant / SaaS

A **tenant** is an institution's installation context in a hosted service. **SaaS**, or *software as a service*, means the provider operates the software for its customers. The roadmap's multi-tenant plan calls for institution separation and separate databases; the term does not mean all of that hosting work is complete. See [multi-tenancy](development-roadmap.md#9-multi-tenancy).

## Websites and integrations

### Portal / workspace

The **portal** presents public or signed-in self-service features. The **workspace** presents authorized staff workflows. A person's role, ownership and assignments determine the records and actions available in each; opening one area does not grant access to all records.

### Application Form Library / website form

The **Form Library** designs admissions application forms for the account-based application workflow. A **website form** collects contact inquiries and similar public messages. Website submissions do not automatically create people, accounts or admission applications. Their reply access and deletion use their own workflow. See [website forms](website-forms.md).

### Page builder / layout / block

The **page builder** edits supported website content. A **layout** supplies the surrounding page structure; a **block** supplies a piece of content inside it. Static HTML blocks allow direct content editing. Server-rendered PHP blocks use their supported settings or designers for controlled edits. See [website publishing](website-publishing-and-menus.md).

### Notification / business history

A **notification** is a personal notice about an outcome or action needing attention. Deleting a notification removes that personal item, not the related registration, payment or academic decision. Notification preferences belong to the person's settings. See [workspace notifications](workspace-notifications.md).

A **notification email** is an optional generic sign-in prompt for a new private notice. Only
the owner can opt in using their verified current email. **Uncertain delivery** means the mail
server may already have accepted the message; an explicit duplicate-risk acknowledgment is
required before retry. Consent and pending work are disposable current state, without a delivery
archive. See [notification email delivery](notification-email-delivery.md).

### API / REST / webhook

An **API**, or *application programming interface*, is a defined way for systems to exchange requests and data. **REST** describes a commonly used approach to web APIs. A **webhook** is a request one service sends to a configured receiver when something happens. Each integration still needs its own permitted data, authentication and delivery rules. See [website newsletter integrations](website-newsletters.md).

### Reviewed LMS grade intake

A background collection of a linked LMS course total for an independent SIS grade review. Collection does not publish a grade. Authorized staff choose the published SIS grade, and the existing correction approval policy governs changes to earlier grades. See [Moodle grade intake](moodle-grade-intake.md).

### LMS / Moodle

An **LMS**, or *learning management system*, manages teaching activities and learning content. **Moodle** is the LMS integrated with this project. SIS enrollment records and LMS activity remain separate, with defined synchronization responsibilities. See [optional Moodle integration](optional-moodle-integration.md).

### SSO / OIDC / synchronization

**SSO**, or *single sign-on*, lets a supported sign-in flow connect access across applications. **OIDC**, or *OpenID Connect*, is a sign-in protocol; institutional OIDC remains an additional integration goal. The implemented opt-in [Moodle direct launch](moodle-direct-launch.md) has its own protected sign-in flow. **Synchronization** exchanges selected records, such as enrollment changes; it is a separate process from sign-in. A queued sync is not proof that the other system has applied it.

### Accessibility / WCAG 2.2 AA

**Accessibility** means people can use the interface with different abilities, devices and assistive technologies. **WCAG 2.2 AA** is the project's target for student-facing views, covering needs such as keyboard operation, focus, contrast, readable errors and narrow-screen reflow. The roadmap separately tracks verification of those requirements.

### Graduation eligibility / conferral / revocation

An eligibility decision retains reviewed academic evidence and institutional clearance; it does not award a degree. Conferral is the separately authorized credential decision and closes only its program pursuit. Revocation preserves the original award while removing its current conferred status; it does not reopen a pursuit or delete academic credit. See [Graduation and credentials](graduation-and-credentials.md).

**Payment plan:** a separately accepted arrangement of installment amounts and dates for outstanding eligible invoice charges. A student request needs staff acceptance; a plan does not itself collect money or change an invoice. See [Payment plans](payment-plans.md).

### ISIR / FAFSA / SAI / FTI

**FAFSA** is the Free Application for Federal Student Aid. An **ISIR** is an Institutional Student Information Record produced for a FAFSA transaction and award year. The **Student Aid Index (SAI)** is a FAFSA processing result used in aid assessment; it is not an award, bill balance or payment. **Federal tax information (FTI)** has separate federal disclosure, use and protection requirements. The SIS currently receives only an explicit non-FTI subset through its [restricted ISIR intake](isir-intake.md); an intake review does not establish federal eligibility, resolve verification or authorize funding.

### Verification tracking group and FPP receipt

An FPS **verification tracking group** identifies the items selected for review: V1 financial items, V4 identity, or V5 both. An **FPP receipt** records an actual identity-result submission through the FAFSA Partner Portal; saving it in the SIS does not submit a report. An actual identity-document request starts the reviewed initial reporting interval. Evidence already held does not require an invented request. See [ISIR verification follow-up](isir-verification.md).

### FPS C flag and source completion review

An **FPS C flag** indicates an eligibility concern identified by federal processing. Its associated comments determine the required resolution; a single flag does not explain the cause. An etSIS **source completion review** records an authorized review of the current intake case and its external supporting resolutions. It preserves the original flag and does not determine federal eligibility or authorize aid. See [ISIR conflicts and C flags](isir-conflicts.md).

### Cost of attendance

**Cost of attendance (COA)** estimates educational expenses for a specified period, including costs beyond the institution’s bill. An etSIS standard term budget can be assigned to a student and revised with retained evidence and history. The budget itself is separate from invoices, aid offers and annual federal awards; an optional reviewed term workflow can retain a source-linked need calculation. See [Cost-of-attendance planning](cost-of-attendance.md).

### Aid award year

An **aid award year** identifies a financial-aid application cycle, such as 2027–28. It is distinct from the current calendar year and the institution's academic terms. ISIR intake selects the award-year start explicitly (`2027` for 2027–28), and source observations, matching and intake decisions remain separate for each year. See [award-year intake](isir-intake.md#set-up-restricted-server-intake).

### Term financial-need review / other financial assistance

A reviewed non-Pell planning calculation connecting a student's qualified term cost estimate, actual annual Student Aid Index and documented applicable **other financial assistance (OFA)**. It uses the full annual SAI and treats a negative SAI as zero for arithmetic while retaining the original index. The assistance list is explicit staff input, not an automatically complete award inventory. See [term financial need](term-financial-need.md).

### Satisfactory academic progress (SAP)

**SAP** is the financial-aid progress review under the institution's written policy, including qualitative performance, completion pace and maximum timeframe. It is separate from academic standing and degree progress. An etSIS [documented SAP assessment](satisfactory-academic-progress.md) compares retained measurements with a published policy; a passing numeric result does not authorize aid or an appeal decision.

### SAP warning and notice acknowledgment

A **financial aid warning** is a SAP position for one named payment period under an institution's qualifying review policy. It differs from probation following an approved appeal. A **notice acknowledgment** records the actual signed-in owner's explicit acknowledgment of the retained notice; viewing a screen does not acknowledge it. See [SAP outcomes and notices](sap-outcomes-and-notices.md).

### SAP probation and academic plan

**SAP probation** follows a successful appeal and covers one named payment period. An **academic plan** records student-agreed conditions and a finite point for meeting SAP standards or completing the program; progress must be reviewed before another period is covered. A staff offer, notice acknowledgment and actual owner agreement are separate facts. Amendments require a new request, decision and agreement. See [SAP appeals and plans](sap-appeals-and-plans.md).

### SAP coursework sources and cutoff

A **recorded SAP coursework calculation** retains verified academic attempts and accepted program transfers through a selected posting-period end, with published repeat/withdrawal and grading treatment. Attempted hours, completed hours and GPA are distinct measures. It captures current facts on the actual calculation date, rather than reconstructing an earlier database state. Later corrections preserve earlier measurements and source references. See [recorded SAP coursework](sap-recorded-coursework.md).

### SAP program schedule

A published program set of inclusive review-period-end windows, optionally limited to retained catalog cohorts and recorded enrollment-load codes, each retaining an exact SAP policy publication. Overlapping windows must target disjoint categories; missing evidence has no fallback. Matching uses the completed period’s end, not the day a staff member evaluates it. See [SAP policy schedules](sap-policy-schedules-and-progression.md).

### SAP category evidence

The genuine assigned catalog cohort and explicitly selected recorded enrollment-load determination used to match a SAP policy. The cohort identifies the retained curriculum year, not elapsed attendance. A load record retains its original classification after later withdrawals; staff choose the appropriate actual record under the institution's policy. Neither supplies a federal census or second-year qualification. See [SAP applicability](sap-policy-schedules-and-progression.md#match-catalog-cohorts-and-recorded-load-categories).

### SAP academic-year review

A documented staff review of the student's actual stage at a selected review-period end and the institution's required evaluation calendar. It is separate from credit progression, catalog-cohort identity and elapsed calendar time. An optional published second-year GPA standard combines with the normal GPA minimum for programs longer than two academic years. See [SAP academic-year reviews](sap-academic-year-reviews.md).

### SAP progression band

Published cumulative attempted- or completed-credit thresholds that change the applicable minimum cumulative GPA and completion pace. The base standards apply below the first boundary. Credit bands do not establish academic years. See [progression standards](sap-policy-schedules-and-progression.md#publish-progression-standards).

### Statement accounting certification

An attributed complete-payout accounting review that retains every supported inventory entry, its accepted reconciliation/journal and the bank payout match. It preserves earlier facts through reopening and does not post money or certify an entire provider account. See [statement certification](statement-accounting-certification.md).

### Processor journal association

A reviewed link between a provider item and its earlier manual accounting journal. A whole-journal association consumes all its amounts; an explicit allocation assigns only this item’s exact signed amounts from a combined journal. Allocations cannot exceed the remaining account amounts. Removing one releases only its capacity and preserves the original money. Whole-statement certification requires complete allocation and retains its shared source version. See [earlier processor journals](manual-processor-journals.md).

### Verification exclusion

A documented basis for omitting specified FAFSA verification work under applicable guidance. An application-wide exclusion differs from a financial-only or parent/spouse-information exclusion; required remaining work and actual identity-reporting obligations stay separate. See [ISIR verification exclusions](isir-verification-exclusions.md).

### Cross-year financial-aid conflict

A documented discrepancy associated with a person and one or more affected award years. Each year has its own findings; an unresolved earlier-year issue can require investigation before a later intake review completes. The original source/person association remains retained after rematching. See [ISIR case coordination](isir-cross-year-conflicts.md).

## ACH bank debit

An authorized payment collected from a US bank account. [Hosted ACH term-account payments](ach-bank-payments.md) reserve the requested amount while the provider processes it; pending money does not clear the bill. A verified bank return preserves the original receipt and records its reversal. ACH is separate from card authorization/manual capture and from a provider refund requested by the institution.

### Payment-method choice

The customer's selection of card or ACH for one term-account checkout. [Method-choice routing](payment-method-choice.md) offers one reviewed connection per method and retains the original selection when resuming. Both methods use the same available-balance budget, but cards use authorization/capture and ACH uses a full pending reservation with delayed confirmation.

### Service-fee bank return

A verified final return of an application/transcript bank payment. The [service-fee ACH workflow](ach-service-fees.md#verified-returns-and-recovery) records the original payment and a separate return, updates the net payments and remaining balance and preserves any earlier accepted application/request. It is distinct from a staff-recorded completed refund and does not automatically initiate replacement collection.

## Transcript layout publication

A reviewed institutional presentation definition with its academic-level and official/unofficial scope, original version and journal reference. It controls appearance and section order while preserving required academic facts and copy status. Issued documents retain their original bytes after later design changes. See [Transcript layouts](transcript-layouts.md).

## Encrypted document placement and offline copies

A **placement receipt** identifies the exact encrypted object and version used for a private uploaded document. It is protected operational storage information, separate from an academic decision or publication version. An **offline copy** contains the same original ciphertext, checked against that receipt, so a verified backup can restore access without contacting the cloud provider. See [Private S3 documents](private-s3-documents.md).

## Browser operation receipt

A private encrypted record of an explicitly reviewed server maintenance or integrity operation. It keeps the original account, purpose and bounded outcome so a retry cannot repeat a maintenance change. An uncertain result requires inspection. It is separate from academic history and does not contain command output. See [Operations console](operations-console.md).

## Online class meeting connections and reconciliation

An **online meeting connection** is an institution-managed Zoom, Google Workspace or BigBlueButton configuration with encrypted credentials. A person's **host link** maps that instructor to an explicitly reviewed Zoom/Google provider user. BigBlueButton uses the assigned SIS instructor directly, without a separate provider account link. Its **preparation lead** schedules temporary-room creation shortly before class (default 60 minutes). See [BigBlueButton class meetings](bigbluebutton-class-meetings.md). A booked occurrence's **host binding** captures that link for the section's retained instructor. A **meeting intent** records local work for one booked class occurrence; booking approval permits background creation. An **uncertain creation** means the provider may have accepted a request without returning a confirmed receipt. **Reconciliation** verifies an existing meeting or records reasoned staff verification of absence before any deliberate retry. See [Online class meetings](online-class-meetings.md).


### SMS consent / verification / provider receipt

**Verification** proves temporary control of a mobile number; it does not authorize ordinary texts by itself. **SMS consent** is the owner's separate, optional agreement to institutional operational messages, bound to that verified number/account and a renewal deadline. Staff may stop it but cannot grant it for somebody else. A **provider receipt** describes a particular message attempt: acceptance, delivery and reading are different claims. Uncertain attempts and conflicting receipts need review rather than automatic resend. See [optional text messaging](text-messaging.md).
