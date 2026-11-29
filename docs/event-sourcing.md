# Event sourcing direction

[Cost-of-attendance planning](cost-of-attendance.md) now records genuine standard term/year publications and student estimate/revision/withdrawal decisions in `attendance_budget` streams in the same protected journal. Assignments retain exact original publications, component amounts and term snapshots; later edits cannot recalculate them. Private evidence references/reasons stay out of owner views and routing projections. Current independent duties/ownership, expected versions, source-bound expiring reviews, original accepted retries, term/person locks and atomic audit/projection writes apply. No charge, journal posting, inferred earlier budget, parallel event table, report/category or federal eligibility/award calculation is added.

[ISIR conflicts and C flags](isir-conflicts.md) now retain genuine issue opening/resolution/reopening/void and current-source completion reviews in the existing protected `isir_application` stream. Original source flags and prior decisions remain facts. New sources, match changes, verification actions and changed issues invalidate the current review; ordinary earlier streams gain no default state or invented history. The shared case coordinator preserves expected versions, actor/source/person-bound expiring reviews, current independent resolve duty, original retries and atomic audit/projection writes. Completion concerns the current intake case only, with no tax documents, reject override, federal eligibility determination, money, parallel journal or historical conversion.

[ISIR verification follow-up](isir-verification.md) now appends genuine external request/correction/void, V1/V4/V5 review and FPP receipt actions to the existing `isir_application` stream. New actions retain actual dates, actor/reason, person/source scope and reviewed award-year rule snapshots; explicit identity-document requests and existing-evidence attestations prevent invented outreach. Current verification assessments reset on relevant source/match/request changes, while source flags, earlier actions and receipt deadlines remain facts. Source hashes of earlier streams remain unchanged until a genuine new action. Expected versions, source-bound expiring reviews, current independent duties, original retries and atomic audit/projection writes apply. No tax documents, federal eligibility determination, live submission, parallel journal, historical backfill or automatic grant is added.

[Restricted ISIR intake](isir-intake.md) now records genuine award-year non-FTI source observations (verified 2026–27 and 2027–28 layouts), deliberate canonical-person matching/removal and reasoned intake dispositions in `isir_application` streams in the same protected journal. Newer transactions reset review; older transactions and earlier decisions remain facts. Only encrypted minimized artifacts use the shared import queue, with cancellation and existing completion notices. No raw tax-bearing source, full SSN, automatic person creation, eligibility determination or aid posting is introduced. Federal verification/packaging and institution-led acceptance remain separate work.

[Institutional financial aid](institutional-financial-aid.md) now retains award-type publications, package offers,
actual student decisions, disbursement and source returns in the same protected journal. New account credits and
balanced journals commit with the package decision and original mappings; replay performs no external aid operation.
Federal eligibility, external cash settlement and institution-led qualification remain separate milestones.

[Graduation and credentials](graduation-and-credentials.md) now record reviewed eligibility, authorized conferral, wording corrections and revocation in the existing journal. Conferral closes only its pursuit atomically; bounded group confirmations retain individual decisions and receipts. Historical awards are not inferred from current status or legacy fields.

The [etSIS system glossary](glossary.md#history-and-reviewed-decisions) explains events, journals, streams, projections, replay and reconciliation in plain language.

Security, student privacy and historical academic integrity are the highest development priorities. This document supersedes the earlier assumption that only finance should be event sourced. The [architecture and retrofit review](event-sourcing-architecture.md) makes the direction actionable and distinguishes current capabilities from required changes. The [legacy academic field review](academic-history-field-review.md) identifies missing data and its correct ownership.

The rationale below describes benefits, not a claim that the current application already has these protections. Event streams still require authorization, concurrency control, protected storage, explicit retention and tested replay. Accepted server-side ordering can be recorded; client click order and clock precision alone do not establish fairness. Retrospective projections can use only facts actually captured at the time.

A **Student Information System (SIS)** is actually filled with other high-stakes business processes that can significantly benefit from event sourcing. In an academic setting, *how* a student arrived at a specific status is often just as critical as their current status.

These core areas of an SIS heavily benefit from an event-sourced model:

1\. Academic Records &amp; Degree Audits

In a traditional CRUD database, if a registrar fixes a typo or updates a student's grade, the original data is often lost or buried in an unstructured database log.

- **The Benefit:** Graduating a student requires validating their exact academic timeline. Event sourcing records `CourseEnrolled`, `GradeAssigned`, `GradeAmended` (with a reason code), and `IncompleteStatusExtended`.
- **Why it matters:** If a student challenges their graduation eligibility or a transcript discrepancy arises years later, you can replay the stream to see exactly when a grade changed and who authorized it.

2\. Course Registration &amp; Enrollment Waitlists

Course registration is a high-concurrency, time-sensitive event where students battle for limited seats.

- **The Benefit:** Seat allocation still needs a concurrency boundary and atomic capacity validation. Within that boundary, record explicit events such as: `SeatRequested`, `WaitlistJoined`, `SeatAllocated`, or `RegistrationDropped`.
- **Why it matters:** You can use these events to build a high-performance Read Model (using CQRS) for the frontend. If a student complains that they clicked "Register" before a class filled up, the event log can establish the order in which the server durably accepted requests and made allocation decisions. It cannot prove the order of clicks on different client devices.

3\. Admissions &amp; Recruitment Funnels

The journey from a prospective applicant to a fully matriculated student involves a complex, multi-stage pipeline.

- **The Benefit:** Events like `ApplicationSubmitted`, `DocumentUploaded`, `InterviewScheduled`, `ScholarshipOffered`, and `AdmissionAccepted` preserve the full velocity of the funnel.
- **Why it matters:** Business requirements change constantly. Next year, the dean might ask: *"What is the average number of days between a student receiving a scholarship offer and accepting admission?"* With CRUD, if you didn't think to track that specific timestamp beforehand, you can't answer it. With event sourcing, a new projection can replay the historical events if those events actually recorded the necessary offers, decisions and timestamps. Missing historical facts cannot be reconstructed from current state alone.

4\. Student Status &amp; Enrollment Lifecycle

Tracking whether a student is Active, Part-Time, Suspended, on Medical Leave, or Graduated has massive funding and legal compliance implications.

- **The Benefit:** Capturing events like `LeaveOfAbsenceApproved`, `SuspensionLifted`, or `CreditLoadDroppedBelowFullTime`.
- **Why it matters:** Government reporting (like visa compliance for international students or federal financial aid eligibility) requires knowing the *exact day* a student stopped being full-time. Events must explicitly distinguish when a change became effective from when it was recorded, retain the applicable policy version, and support reproducible as-of queries.

⚠️ A Critical Warning for your Architecture

While these areas benefit from event sourcing, **do not event-source the entire SIS**.

Event sourcing introduces a lot of cognitive overhead, eventual consistency complexities, and boilerplate code. Treat your SIS as a collection of **Bounded Contexts** (Domain-Driven Design):

| Bounded Context                                           | Best Persistence Pattern | Reason                                                                                                      |
|-----------------------------------------------------------|--------------------------|-------------------------------------------------------------------------------------------------------------|
| **Student Finance / Ledger**                              | **Event Sourcing**       | Non-negotiable audit trail, balance sheet recreation.                                                       |
| **Course Registration**                                   | **Event Sourcing**       | High concurrency, strict ordering, timeline verification.                                                   |
| **Academic Records**                                      | **Event Sourcing**       | Historical academic evidence, transcript history and attributable corrections.                                              |
| **Person profiles: students, parents, staff, faculty and other people** | **Event Sourcing** | Preserve attributed identity, contact, address, emergency-contact and privacy changes under the canonical person identity, with a mandatory linked sign-in account for every new person. Protect sensitive values and apply institutional retention controls. |
| **Campus Facilities**               | **Standard CRUD**        | Low complexity, standard data storage needs.                                                                |

Use event sourcing where the institution needs the original facts and an attributable sequence of changes: finance, registration, academic records, consequential lifecycle/admissions decisions, published academic definitions and person profiles. Reference setup, physical facilities, working drafts, report definitions/sharing and ordinary settings remain CRUD where appropriate, with authorization, concurrency checks, auditing and retention. A reporting projection derived from an existing event is a read model, not another event-sourced workflow.

[Term-account payer authorizations and immutable checkout choices](third-party-payments.md) now share the same protected journal. Original account payments retain their credential-free authorization reference, while receipt-delivery jobs remain minimized operational CRUD. Term end does not invalidate a grant or rewrite a payment.

Public website contact/inquiry forms remain encrypted working CRUD with explicit department/form access and permanent submission deletion. They are separate from admissions applications and consequential admissions evidence; see [Website forms](website-forms.md). No inquiry answers are copied into the academic event journal.

The profile boundary was clarified by the user on 2026-11-14. Student, parent, staff and faculty roles share the canonical person identity; do not duplicate the same personal facts into independent role-specific profile histories. Role-specific academic or employment decisions can retain their own domain boundaries. Existing recorded User events must be preserved, while missing earlier person history stays explicitly unknown. The [person/account foundation](person-identity-and-accounts.md) now coordinates creation, names, directory privacy and institutional IDs with the existing User credential stream. Existing preferred-name, phone and mailing-address changes now share that person stream. Ordered emergency contacts now share that stream and one owner/staff editor. Dated purpose-specific addresses now share the same person stream, with explicit mailing-source selection and retained earlier text/history. Employment title/active-status changes now retain their own HR decisions in the same journal, referencing the canonical person without copying shared personal details. Further role-specific decisions and operational rebuild/retention controls still need their remaining history work.

## SAP policy and assessment history (2026-11-28)

[SAP policies and documented assessments](satisfactory-academic-progress.md) use one current `SapAssessment` model with policy/student scopes and typed `SapAssessmentWasRecorded` events in the existing protected journal. Each assessment pins its actual student/person/pursuit/review-period identity, original term dates, exact policy publication, documented cumulative measurements and calculated result. Corrections, exact-fact voids and reviewed replacements retain earlier versions. No academic-standing decision, automatic GPA source, warning/appeal approval, eligibility certification or award posting is inferred. Owner output omits staff reasons, approved-system references and source internals. An additive ULID header projection stores only routing and verified version/event/hash metadata; replay is bounded and rejects corrupt headers. Expected versions, actor-bound expiring proofs, current SQL duties, identity/source fences, required audits and original accepted retries protect atomic writes. There is no parallel journal or historical backfill.

## SAP outcomes and actual notice facts (2026-11-28)

[SAP outcomes and notices](sap-outcomes-and-notices.md) add genuine `SapOutcomeWasRecorded` facts in typed `sap_outcome` streams in the existing protected journal. One continuing pursuit case retains its exact assessment/policy, prior-position basis, covered period and student instructions. Later corrections cannot rewrite earlier notices or move a recorded warning to a different period. External baseline declarations remain explicit evidence-backed facts, not fabricated historical decisions. Current measured source changes are surfaced as a review-needed flag without inventing another outcome. Actual external delivery, reasoned delivery voids, and explicit owner acknowledgment remain distinct from views or message sending. Source-linked receipt correction reopens pending follow-up when appropriate. A reconstructible ULID header stores routing/status/follow-up and verified version/event/hash only. Bounded source replay, current independent duties/ownership, expected versions, expiring source-bound reviews, required audit and atomic writes preserve accepted retries and reject corruption. Earlier publications gain outcome settings only through genuine new revisions; no existing bytes or missing history are replaced. No financial award, journal, academic-standing/lifecycle mutation, notification category or report source is added.

## SAP appeals and agreed plan history (2026-11-28)

[SAP appeals, probation and academic plans](sap-appeals-and-plans.md) extend the existing `SapOutcomeWasRecorded` contract with actual owner submissions/withdrawals, independent staff decisions, explicit owner agreement/decline, finite plan progress and reasoned voids. There is no second aggregate, journal or case table. Earlier publications gain optional appeal settings only through genuine revisions; cases without actual appeal actions retain their original state/hash. Private explanations and review references require independent appeal authority; owner output remains curated. A pending offer is not an agreed plan. Amendments retain the original plan until fresh owner agreement and never reset probation. Progress pins the genuine next assessment and accepted plan version, rejects skipped/overdue coverage and supports actual completion without inventing another period. Existing notice identities, completed delivery and acknowledgments remain distinct. Current SQL duties/owner, source/head locks, expiring proofs, mandatory audit and atomic final fences protect acceptance and original retries; bounded replay/header verification still fail closed. A permission-only portable migration adds no grants, plans, policy defaults or historical events. No eligibility certification, award, journal entry, degree conferral, new report or notification category is inferred.

## Recorded SAP coursework evidence (2026-11-28)

[Recorded SAP coursework](sap-recorded-coursework.md) adds optional genuine policy choices and student evidence to the existing `SapAssessment` / `SapAssessmentWasRecorded` contract. Internal academic/registration/transfer verification and pursuit attribution precede calculation; recorded source positions, posting periods, grade facts, exclusions, common-scale treatment and exact measures are frozen in protected history. Institutional GPA reuses the shared evaluator; SAP attempted hours retain repeats/withdrawals and accepted program transfers enter both attempted/completed totals. Current calculations cannot be backdated or presented as a historical database cutoff. Qualified remaining requirements remain separate staff inputs. Existing policy/case shapes and hashes stay unchanged without actual new actions; no table, wrapper, second journal, defaults, grants, funding or inferred earlier history is introduced. Current source changes require assessment correction before new outcomes/appeals/plans, while earlier notices remain facts. Owner output omits raw rows, private references and source internals. Student/person/role locks, expected versions, source-bound expiring proofs, final audits/authority/expiry checks, shared bounded reads and conservative pre-append history-size checks protect acceptance and original retries. Browser-only previews append no domain event; no new report or notification category is added.
