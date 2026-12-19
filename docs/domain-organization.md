# Domain organization

For plain-language definitions of domain, aggregate, repository, adapter, DTO and related terms, see the [etSIS system glossary](glossary.md#server-processing-and-technical-terms).

The existing `src/Domain/User` context is the project template. It groups the business workflow and its command/query handlers inside the domain, including the context's services, DTOs, validation and repository contracts. The migrated SIS contexts use the same organization and the PSR-4 namespaces already declared in `composer.json`.

| Location | Responsibility | Examples |
| --- | --- | --- |
| `Domain/{Context}/` | Entities, aggregates and business models | `Person`, `AdmissionApplication`, `StudentAccount` |
| `Domain/{Context}/Service/` | Business workflows, policies and service contracts | `AdmissionsService`, `AccessService`, `InstitutionalIdGenerator` |
| `Domain/{Context}/Repository/` | Persistence contracts | `AdmissionsRepository`, `AccessRepository`, `AccountRepository` |
| `Domain/{Context}/Command/` | Business commands and their handlers | `MatriculateStudentCommand`, `RegisterStudentCommand` |
| `Domain/{Context}/Query/` | Business queries and their handlers | `FindStudentQuery`, `StudentTranscriptQuery` |
| `Domain/{Context}/Dto/` | Input/output data shapes | `StudentProfile`, `StudentAccountProfile`, existing user data transformers |
| `Domain/{Context}/Validator/` | Context-specific validation, following User's existing validators | `StoreUserValidator`, `UpdateProfileValidator` |
| `Domain/{Context}/Enum/`, `ValueObject/`, `Exception/` | Typed business values, statuses and failures | `EntryType`, `InstitutionalId`, `InstitutionalIdUnavailableException` |
| `Domain/Shared/` | Shared domain contracts, values and failures | `EntityId`, `Clock`, `UnitOfWork`, `StudentAccess` |
| `Application/Http/` | HTTP controllers, middleware, request parsing and response serialization | `SisAccessController`, `SisPrivacyMiddleware`, `FormInput` |
| `Application/Console/` | Console entry points | `BootstrapAccessCommand` |
| `Application/Provider/` | Framework registration, the command and query buses | `BusServiceProvider`, `RbacServiceProvider` |
| `Application/Provider/Context/` | One dependency provider per bounded context | `AidServiceProvider`, `FinanceServiceProvider`, `BoundedContexts` |
| `Infrastructure/` | Concrete database, identity, security, encryption, clock and transport adapters | `SqlAccessRepository`, `EventSourcedAccountRepository`, `GateStudentAccess` |

Domain code depends on domain-owned contracts rather than importing Application or Infrastructure classes. Providers bind those contracts to concrete adapters. The existing framework command/query interfaces and User's established DTO/validator conventions remain in use; this organization does not require event sourcing for every context. Financial event sourcing and existing stored event class names are preserved. The governing [event-sourcing architecture](event-sourcing-architecture.md) now extends the target to registration, academic facts, consequential lifecycle/admissions transitions and canonical person profiles; several existing SQL write paths still require conversion. Historically meaningful catalog/section/policy definitions need immutable published revisions, as detailed in the [legacy field review](academic-history-field-review.md).

## Commands, queries and providers (2026-12-18)

Controllers dispatch through CodefyPHP's command and query buses. They do not call domain services directly.

- **Writes.** A controller builds a command and passes it to the injected `Codefy\CommandBus\CommandBus`. A command is a `final readonly` class implementing `Codefy\CommandBus\Command`, in `Domain/{Context}/Command/`. Its handler is `{Command}Handler` in the same namespace, implements `CommandHandler` and returns nothing. The bus finds the handler by that name.
- **Reads.** A controller passes a query to the injected `Codefy\QueryBus\QueryBus`. A query implements `Codefy\QueryBus\Query`, in `Domain/{Context}/Query/`, and its `{Query}Handler` returns the read model.
- **After a command**, the controller asks a query for the state or receipt to return. A command does not double as a read.
- **Inside handlers.** Authorization, validation, transactions, idempotency and event recording stay in the handlers and the domain services and repositories they use. Controllers parse input, dispatch and shape the response.
- **One container.** `BusServiceProvider` builds both buses on the application container, so handlers receive the same bindings as every other service. Application code uses the injected buses, not the `command()`/`ask()` helpers, which build a separate container from `config/commandbus.php` and `config/querybus.php`.
- **Results of a write.** The caller supplies the identifier: a client id the screen already sends, such as `payment_id`, or one the controller generates with `EntityId::generate()`. The handler returns nothing, and a narrow, authorized query reads the result back by that identifier. For example, an SSN correction receipt, a staged photo draft or a checkout page.
- **One-time secrets.** When a write hands back a secret stored only as a hash, the controller generates it and passes it in the command, for example `MoodleLaunchTicket`. No query ever reads the secret back.
- **Audited reads stay queries.** A read that only writes an audit entry, or issues a review proof without changing the record, is still a query. For example, SSN review.
- **Worked example.** The Pell grants screen (`PellParticipationController`, `ChangePellParticipationCommand`, `PellParticipationQuery`).
- **Retrofit.** Most existing controllers still call domain services directly. `tests/Support/controller-bus-baseline.txt` lists them. `BusConventionTest` refuses new entries and requires removing an entry once its controller is retrofitted. It also checks that every command and query has its conventional handler, and that the real application resolves each one. Retrofit in the order of the [event-sourcing architecture](event-sourcing-architecture.md) gap review, starting with student workflows. The student-facing portal batch is done: progress, timetable, payments, Moodle, profile and person screens, and tax form requests. The admissions batch is also done: applications, decisions, corrections, matriculation, casework, documents, holds, retention, offers, withdrawals, deferrals, change requests, enrollment agreements, answer revisions and the application form builder. The registration batch is also done: registration, batches, windows and policy, waitlists and bypasses, prerequisite permissions, graduate approvals, section changes, drop plans and drop policy, auditing and program policy, enrollment load and reinstatement, and registered credit. Tests that build controllers from service instances use `tests/Support/ServiceBuses.php`.
- **Delegating handlers.** A retrofitted handler may delegate to the context's existing domain service, which keeps owner authorization, locking, verification and auditing in one place. The service's write method then returns nothing. When the screen needs the written state, the service also offers an owner-scoped read with the same checks, and the controller calls it through a query after the command.
- **Retrofitted: student notification feeds (2026-12-18).** The academic, admission, advising, course-registration, waitlist-registration, graduation, standing, transcript and booking feeds (`*UpdatesController`, `PortalBookingUpdatesController`). Each context has `Mark{Kind}UpdateReadCommand` and `Delete{Kind}UpdateCommand` (booking: `AcknowledgeBookingUpdateCommand`), `{Kind}UpdatesQuery` for the page and `{Kind}UpdateQuery` for one notice. Marking a notice read no longer returns notice details. Advising, course-registration and waitlist-registration screens open their source from the read notice, so `AdvisingUpdatesService`, `EnrollmentUpdatesService` and `RegistrationUpdatesService` gained `notice()`, an owner-scoped read that verifies the notice against its source. The admission read reply reports `unread` from `AdmissionUpdateQuery`. Deleting an absent notice still succeeds, so a retry and a foreign reference look the same. Response shapes are unchanged.

Dependency bindings are divided by bounded context. Each `Application/Provider/Context/{Context}ServiceProvider` binds the ports declared under `Domain/{Context}` in `ports()`, and wires that context's constructor definitions and delegates in `wire()`. `BoundedContexts::PROVIDERS` lists them for `bootstrap/app.php`. A context that installs an adapter into another context's port, such as Aid's `AidSourceLedger` for Finance's `ExternalSourceLedger`, does so in `wire()` with a comment. `BoundedContextProvidersTest` checks ownership, that adapters implement their ports, that no port is bound twice, and that every provider is registered.

This refactor changes PHP namespaces and file locations, including shared contract/exception locations. Controllers, providers, adapters, bus configuration, migrations and tests reference the new names. Stored financial event classes, permission names, HTTP paths and workflow behavior are preserved. The later single event-store migration replaces the original event table after verified conversion. Existing generic framework services and helpers in Application retain their original locations.

`DomainBoundaryTest` checks that Domain source does not introduce dependencies on Application or Infrastructure namespaces. Workflow and router tests continue to verify behavior across the three layers.


The protected journal port and immutable context/page DTOs live in `Domain/Shared/EventSourcing`; authenticated encoding, reviewed schema readers and SQL persistence live in `Infrastructure/EventSourcing`. This uses the installed Codefy event types and Defuse encryption. The framework adapter delegates to the same journal; there is one event table, with supporting heads and receipts. Authorization remains in calling domain workflows; no generic HTTP history reader/writer is exposed. See [the implemented foundation](event-history-foundation.md) for boundaries and pending domain conversions.

`Domain/Catalog` now owns `CourseDefinition`, `CoursePublication` and its registered publication event. `CoursePublicationService` coordinates authorized review and publication through the shared journal and existing catalog contracts; its HTTP controller only parses inputs and delegates. Incremental replay consumes verified pages and retains only the latest version identity in aggregate memory. See [course publication](course-publication.md) for the current boundary and remaining version pinning.

During alpha, evolve one current domain model rather than introducing numbered wrapper classes for each field addition. CourseDefinition owns course facts, CourseText, an optional SubjectSnapshot and CourseClassifications; PublishedCourseDefinition adds publication identity. Publication revisions remain historical business facts. Necessary schema changes and migrations are authorized, and external compatibility is stabilized during release-candidate planning.

`ProgramDefinition` and `ProgramClassifications` describe the working/published program facts. `ProgramPublicationService` coordinates authorized draft saves and academic-year publication through domain ports; `PublishedProgramReader` verifies the year-specific definition inside authorized entry commands. SQL repositories maintain the catalog/reference projections, and the HTTP controller parses inputs without owning publication rules. Degree-audit requirement composition remains a separate domain workflow.

## Canonical person and capabilities

`Domain/Person` owns the shared identity and protected profile history. `Domain/User` owns the linked credential account, while Admissions/Student and HumanResources own their child business records. One person can be a student, employee and faculty member concurrently or at different times. Public registration and staff creation use the same coordinated person/account service; neither creates a duplicate person when capabilities change. See [person identity and accounts](person-identity-and-accounts.md).

## Nullable and optional parameters

Use an explicit `= null` for nullable inputs that callers may omit. A nullable type alone accepts an explicit null but still requires an argument; omission raises `ArgumentCountError`, a subtype of `TypeError`. Put optional parameters after required parameters, and use named arguments when reordering DTO constructors. An optional calculation value stays unknown when omitted; do not turn it into zero or today's policy.

Required nullable inputs still have a purpose. For example, an expected projection version or owner identity can require the caller to deliberately pass a value or null. Preserve those concurrency and authorization contracts rather than making every nullable command input optional. The read-cursor and calculation DTO contracts in `Domain/DegreeAudit` explicitly allow appropriate omissions.
