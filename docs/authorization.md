# Database authorization

During [maintenance](maintenance-mode.md), sign-in remains available only to enabled accounts with the current protected `super` assignment. Existing sessions are rechecked against current account/session authority and the database role; ordinary administrators, broad delegated permissions and stale role text do not bypass the pause. Maintenance keeps normal CSRF, rate limiting, ownership and command authorization in place. Operators retain the existing console bootstrap safeguards for recovery.

`Application\Provider\RbacServiceProvider` binds `Domain\Access\Repository\AccessRepository` to `Infrastructure\Persistence\Repository\SqlAccessRepository`. Access services live in `Domain\Access\Service`; protection of user account edits lives in `Domain\User\Service\UserAccountAccess`. The existing Codefy `Gate` contract and `gate('sis:student:read')` calls remain compatible. Runtime authorization does not load `config/rbac.php`, `RbacLoader`, a JSON permission file, or a PHP role/permission graph.

The migration `20261106000005_CreateSisAccessTables.php` creates seven tables with ULID primary keys: roles, permissions, role permissions, user roles, user permissions, permission implications, and a serialization/bootstrap marker. Foreign keys and unique indexes enforce valid, distinct assignments. Definition names and both directions of assignment/implication pairs are indexed. The existing users key width is retained for compatibility.

## Roles and authority

The legacy `20160916002812_initial_schema.php` seeds role IDs 8–12: Super Administrator, Faculty, Parent, Student, and Staff. `20170706151405_db_schema_update.php` revises Super Administrator's permissions but adds no other default roles. The new equivalents are `super`, `faculty`, `parent`, `student`, and `staff`. The current skeleton's `admin`, `user`, and `manager` roles are retained as well.

| Role | Default authority |
| --- | --- |
| `super` | Every Gate permission check, including future permissions. Only an actual holder of this protected role can assign or revoke it. |
| `admin` | Explicit administration, website and SIS permission groups, plus the standalone `admin:institution:configure` and `admin:security-notices:review` duties. No automatic access to other standalone permissions or access management. |
| `faculty` | Dashboard, own profile and explicitly shared/owned report execution. Class access still requires the section's assigned faculty identity. |
| `student` | Portal only; own profile and owner-authorized academic/account services. |
| `parent` | Portal only; own profile. Dependent records require a separate relationship/consent policy. |
| `staff` | Dashboard and own profile. Office privileges are assigned explicitly through custom roles or direct grants. |
| `user` | Portal only; own profile. New accounts receive this baseline. |
| `manager` | Workspace and own profile; editor duties require their explicit permissions. |

Legacy inquiry, raw SQL, FTP, impersonation, and broad staff screen permissions are not converted into unrestricted campus-wide management rights. This is intentional: modern owner and assigned-faculty policies remain in force. An institution can create a registrar, HR, bursar or other custom role and explicitly grant appropriate existing backend permissions.

All seed definitions have `is_system = 1`. Neither super administrators nor ordinary access administrators can edit/delete those definitions or change system role permission lists. Assigning/removing system roles on users is supported, with additional protection for `super`. Custom definitions can have their descriptions changed or be deleted. Names are immutable application identifiers, rather than editable labels. Deleting a custom definition removes its associated grants atomically.

`admin:access:manage` authorizes administration reads and writes. It is a separate permission, outside the `admin` permission group. Super users have it automatically; a super user may delegate it to other users or custom roles. Such delegated managers cannot promote themselves to `super`, remove another user's super role, or edit a super account through the existing profile editor. A super account's role must be revoked before account deletion, and the final super role assignment cannot be revoked.

Normal role grants and direct user grants are additive. There are no implicit permission-name wildcards, explicit-deny rules, executable database rule classes, or role nesting. The protected `super` role is the sole unrestricted authority. Permissions such as `sis:student:read` are ordinary text values, bound as parameters. Colons do not require special database column syntax. Names accept 1–80 lowercase ASCII letters/digits, colons, underscores and hyphens, starting with a letter.

## Workspace and portal audiences

Accounts with only `parent`, `student` or `user` roles use the portal. Login landing and the **Staff workspace** link use the same current `admin:dashboard` decision. These roles keep `admin:profile` for owner account commands; that permission does not grant access to the backend profile page.

Workspace entry requires an enabled account with the protected system `super` assignment or a non-portal role that actually grants `admin:dashboard`, directly or through its permission group. `staff`, `faculty`, `manager` and `admin` supply their seeded entry grants. An institution can explicitly grant this permission to a custom staff role. A direct account grant alone, a stale dashboard grant on a portal role, or an unrelated custom role combined with either cannot establish workspace entry. Other permissions remain additive, and individual staff tasks still check their own duties and record scope.

A person can be both a student/parent and staff/faculty. Keep the same canonical person/account and assign the separate authorized role; the portal role does not cancel legitimate staff access. Removing the qualifying role takes effect on the next server check without ending legitimate portal access. Employment, student and instructor records alone do not grant workspace authority.

`WorkspaceAccessMiddleware` runs after current session validation and request binding. It guards all `/admin/` pages and mutations, including `/admin/profile/`, plus `/sis/ui/` workspace endpoints. A signed-in portal-only reader is redirected to `/portal/student/`; workspace mutations and API requests are denied. Owner portal APIs and their shared self-service endpoints retain their existing ownership/CSRF checks. Private responses remain no-store and debug collectors stay suppressed.

Migration `20261202000003_RemovePortalWorkspaceGrants.php` removes only the three direct dashboard relationships on the canonical portal roles under the existing access-state lock. It preserves all other assignments, profile authority, people and historical events. It is idempotent and refuses rollback that would restore these grants. Runtime SQL also enforces the audience before migration cleanup, including inherited and direct-account grant attempts.

[Institutional SSO](institutional-sign-in.md) has its own staff audience and optional student eligibility. An SSO identity or a successful password login does not confer workspace access.

## Registrar duties and academic access

Registrar is an institutional job function, not an automatic grant to every staff member. Create custom roles and/or assign individual permissions in the Access workspace. The protected `staff` baseline remains dashboard and `own` profile only. The existing broad `admin` role includes the seeded SIS functions; `super` remains unrestricted.

| Duty | Required permission |
| --- | --- |
| Maintain sending institutions, external courses, equivalencies and award credit | `sis:transfer:manage` |
| Read student academic records and transcripts for evaluation | `sis:student:read` |
| Edit academic programs, terms, courses, sections and grade definitions | `sis:catalog:manage` |
| Configure institutional specialization ceilings/defaults | `sis:catalog:policy` (independent of catalog management) |
| Process official transcript requests and record fulfillment | `sis:transcript:manage` |
| Change student activity/program assignments or staff registration | `sis:registration:manage` |

Specialization program settings and publication use `sis:catalog:manage`. The institutional boundary editor additionally checks the protected standalone `sis:catalog:policy` permission. No default role or user grant is added, and `sis`/`sis:catalog:manage` do not imply it. Super administrators have universal authority and can explicitly delegate this permission through a custom role or direct grant. Changing a policy affects future publication reviews; existing student/publication facts stay retained. [Student specialization choices](student-program-assignments.md#specialization-choices-within-a-pursuit) require `sis:student:read` for reads/history and additionally `sis:degree-audit:assign` for reviewed changes. Catalog-management authority alone cannot read or change a student’s choices. These are explicit staff decisions; no self-service assignment grant is added. Specialization requirement authoring/publication uses the existing `sis:catalog:manage` permission; runtime student tests additionally require `sis:student:read`. A specialization requirement version cannot be assigned as the student’s degree baseline. Assigning or replacing it for a selected specialization uses `sis:student:read` plus `sis:degree-audit:assign`; inspecting its exact retained requirements requires student-read authority without catalog-management access. Closed pursuits and changed cohorts cannot receive new assignments until their relevant workflow permits it. No new permission or role grant is introduced.

A recommended transfer evaluator role combines `sis:transfer:manage` and `sis:student:read`. This enables review of the student's current program, activity, and existing academic credits inside the award form. Student-read currently authorizes campus-wide academic reads; it does not implement advisor/cohort-based row restrictions. It does not grant financial accounts, employment, account administration, program mutation, or transcript-request processing. [Academic standing](academic-standing.md) and [advising](academic-advising.md) decisions retain their own independent duties; this evaluator role does not grant those decisions.

A catalog specialist or transcript clerk can receive only their respective duty. A registrar supervisor can combine these duties in one custom role, while selected users may receive extra individual grants. No role-name convention implicitly grants these permissions. Revoking a direct grant leaves an inherited role grant effective; revoke both sources to remove a duty.

For institutions that separate evaluation from posting, transfer management alone supports a minimal recipient lookup (name, institutional ID, activity and internal references), read-only institutional course selection, and the awards for the reviewed equivalency. It does not grant full academic history. The academic preview is unavailable without `sis:student:read`; the corresponding server endpoints enforce that check independently. Transfer permission never authorizes catalog mutation or official transcript-request queues. All staff workspace users also need `admin:dashboard`, supplied by the baseline staff role.

## Reads and writes

After resolving the signed-in identity, each `Gate::can()` performs one prepared existence query for that user and permission, with indexed joins for role grants, direct grants and the protected super role. It returns at most one row. It does not hydrate all roles or permission arrays, or execute one query per assigned role. The implication table preserves seeded group grants (`sis`, `admin`, `webmaster`) without runtime graph traversal. Custom permissions have an exact-match self implication and require explicit grants.

There is no stale permission cache: a grant/revocation affects the next permission check, including within the same request. Concurrent requests already in progress retain the usual database transaction semantics. Administration writes and existing account edits/deletions acquire one database row lock before rechecking authority. Definition/assignment writes and metadata audit records share the same portable transaction. Administration lists use ULID cursors and are capped at 100 rows. Permission checking does not take the administration write lock.

The SQLite integration suite includes a role with 2,500 permissions and verifies that checking one permission issues a single query and its query plan uses indexes rather than scanning permission/grant tables. This validates query structure, not production latency on every database engine. New tables compile for all five framework databases; only SQLite has been executed locally.

## Initial migration and first super administrator

Run the normal project migration command using the configured PHP 8.4+ interpreter:

```sh
/usr/local/bin/php84 codex migrate
```

The new migration reads `config/rbac.php` **once** as the initial system seed, preserves current `users.role` assignments by seeded role name, and falls back to `user` for unrecognized values. It imports user IDs/roles in bounded batches and does not read password/token fields. The persisted marker prevents a rerun from restoring revoked assignments or reapplying config changes. Existing `admin` users remain ordinary administrators; they are not silently promoted to `super`. This migration imports the current application's users, not legacy person-role tables from another database. The legacy numeric role IDs listed above are reference mappings for a future data importer.

If no super administrator exists, a deployment operator can create the first person/account directly:

```sh
ddev codex sis:access:bootstrap --create
```

Run interactively. Given name, family name, email, password and repeated password use hidden prompts; the final confirmation creates the person/account and first `super` role in one transaction. The internal username is generated. The configured password minimum defaults to 26 characters. This console-only setup works while public Apply is disabled and creates no prospect application or setup-email job. Existing-email conflicts and required-audit failures cannot leave a partial or adopted administrator. Demo user seeding is not part of installation.

For an existing account, omit `--create` to select its email interactively, or select its user explicitly:

```sh
/usr/local/bin/php84 codex sis:access:bootstrap USER_ULID
```

The bootstrap operation is console-only, transactional, audited, and refuses to run once a super user exists. No default privileged account or password is created. Existing account creation always grants the `user` role atomically with the user projection. The old single `users.role` field and `RoleWasChanged` event are compatibility metadata and no longer authorize requests. Profile forms do not assign effective roles. Use **Roles & access** and the **Access** tab in the person workspace to manage assignments. No migration or bootstrap command has been run against an institutional database during development.

## Administration endpoints

All endpoints require a signed-in identity with `admin:access:manage`, and retain global browser CSRF protection, private/no-store responses, debug suppression, and generic error normalization. Bodies use the existing parsed-body conventions. The administration UI is available in the campus workspace.

| Method | Path under `/sis/access` | Operation |
| --- | --- | --- |
| GET, POST | `/roles/` or `/permissions/` | List definitions or create a custom definition (`name`, optional `description`). `is_system` cannot be set by clients. |
| PATCH | `/roles/{id}/` or `/permissions/{id}/` | Update a custom definition's description. |
| DELETE | `/roles/{id}/` or `/permissions/{id}/` | Delete a custom definition and its grants. |
| GET | `/roles/{id}/permissions/` | List directly assigned permission IDs. |
| PUT, DELETE | `/roles/{id}/permissions/{target}/` | Grant/revoke a permission on a custom role. |
| GET | `/users/{id}/roles/` | List a user's assigned role IDs. |
| PUT, DELETE | `/users/{id}/roles/{target}/` | Assign/revoke a role for a user. Super assignments require a super actor. |
| GET | `/users/{id}/permissions/` | List a user's additional permission IDs. |
| PUT, DELETE | `/users/{id}/permissions/{target}/` | Grant/revoke an individual permission independently of roles. |

List query parameters are `limit` (1–100, default 100) and optional `after` (the previous `next_after` ULID). Responses use `items` for definitions or `target_ids` for assignments, plus `next_after`. Definition objects expose `id`, `name`, `description`, and `is_system`. Assignment PUT/DELETE calls are idempotent. Revoking an individual grant leaves inherited access intact, and revoking a role leaves independent direct grants intact. Audit entries carry actor/subject IDs and action codes, never request payloads or credentials.
# Framework storage integration

`RbacServiceProvider` binds the framework `StorageResource` interface to `Infrastructure\Security\Rbac\SqlStorageResource`. The original framework `Auth`/`Sentinel` implementation remains in use. Its RBAC dependency now resolves against the same database definitions used by access administration.

`load()` does not hydrate roles or permission graphs. Named lookups query the database on demand, and a role's `checkAccess()` performs one existence query, including system permission implications and the protected `super` role. User authorization continues through `UserAuth` and `SqlAccessRepository::allows()`, preserving multiple roles and additional individual permissions. Explicit `getPermissions()` enumeration is available, but authorization never needs to enumerate a role's permissions.

Storage mutations commit immediately through `AccessService`, preserving administrator checks, system-definition protection, audit metadata and last-administrator safeguards; `save()` therefore has no deferred snapshot to persist. Bulk `clear()`, role inheritance, changes to protected permission implications and executable rule classes are rejected. This avoids a second configuration-backed permission graph or an alternative write path around access administration.

## Database role names and bounded editors

The access browsers provide **Find**, **Clear search**, **Refresh** and paging above their results. Find and the direct-assignment filter begin a new page sequence; Clear resets the search and page; Refresh rereads the currently viewed search/page. Failed reads retain the accepted page and filter with an explicit refresh message. Paging and read controls stay disabled while loading, and unavailable page buttons remain disabled. Each request still uses the existing fifty-definition UI page limit.

Permission definitions appear as full-width rows with a name, description, System/Custom badge and opening arrow. Role and person assignment lists give each checkbox and its label their own columns. Rows grow with their content; long identifiers and descriptions wrap, and the drawer scrolls through the page without a separate height-constrained permission box. This keeps large permission pages readable on narrow screens and with enlarged text.

Permission definitions have **Back to permission definitions**, which restores the last loaded search and page with a fresh directory read. Editing or deleting a custom definition provides **Back to permission** or **Back to role**. Role returns reload the viewed permission assignments and direct-only filter. Saving a permission description or confirming its deletion returns to its definition library; deleting still requires the explicit confirmation. System definitions and system-role grants retain their protected behavior, and `super` needs no permission-list read.

Direct-assignment checkboxes save immediately through their existing grant/revoke endpoints. The UI distinguishes Direct from Inherited access and explains that removing a direct assignment can leave inherited permission in place. A denied refresh clears the affected access view and cached role directory. Denial within a person's Access tab clears both assignment panels while keeping the independently authorized person workspace. Closing during an accepted save or grant change does not undo that server decision; its delayed result does not reopen the closed drawer. Navigation state stays in memory and adds no role, permission or assignment by itself.

`Domain\User\ValueObject\UserRole` validates the same identifier syntax as access definitions, through `Domain\Access\ValueObject\AccessName`. It can replay built-in and custom names without changing an enum. The enum in `Domain\User\Enum` supplies built-in labels only; it is not an authorization allowlist. Historical `users.role` and role events remain compatibility metadata. Creating or editing a sign-in profile cannot grant access, including when a caller supplies `role=super`. Public and staff account creation retain the protected default `user` assignment. Actual assignments require the access service and its database definition checks.

POST `/sis/access/directory/{roles|permissions}/` supplies the workspace's paged editor. Its protected body supports `search`, `after`, `limit` (1–100, UI default 50), optional `grant`/`subject`, and `assigned_only`. Grant kinds are `role_permission`, `user_role` and `user_permission`; definition/grant mismatches are rejected. A page returns definition metadata, direct `assigned` state, `effective` state for permission pickers, `assignable`, and `next_after`. Permission-group and role inheritance are distinguished from direct checkboxes. Removing a direct grant does not remove inherited access. Super role assignment is disabled for delegated managers and remains checked again during writes. System role grant lists remain read-only.

The editor replaces its current page on navigation. It no longer downloads every definition and assignment or stops silently at 5,000 definitions. A person's Access tab loads only when opened. Definition and assignment state are read together in one bounded query per page, in addition to authorization/subject checks. Indexed runtime authorization remains unchanged. Tests include 2,500 permissions, one-query page reads, escaped searches, cursor boundaries, inherited/direct distinctions and protected super controls.


Report request cases reuse `sis:reporting:run` for own requests and `sis:reporting:manage` for the specialist queue. Requesters can never list another user’s cases. Assignment does not grant report ownership, report administration or data-source access. Only the assigned specialist may clarify or hand off a report; taking over a case requires a reason. The specialist must own the selected report or have `sis:reporting:admin`. Handoff adds an explicit report share, never a role or direct data permission. Current source-data grants are still required for advanced execution. Cancelling/reopening a case does not revoke existing shares; sharing changes remain explicit report-owner/administrator actions. Original actors and current authority are required to recover mutation receipts.

## Degree requirement assignments

`sis:degree-audit:assign` is a protected, independent office permission; it is not implied by `sis`, catalog, registration or ordinary staff access. Assignment requires this permission **and** `sis:student:read`. Super administrators retain their existing universal authority. An access administrator may grant it to a custom registrar role or as an additional user permission. The new migration registers the definition without modifying existing grants/revocations. Owners may inspect their assigned requirements and curated decision references without authoring access. See [the reviewed assignment workflow](student-degree-requirements.md).

## Student requirement exceptions

`sis:degree-audit:adjust` plus `sis:student:read` is required to approve/revoke a course waiver or minimum exception. Catalog, registration and requirement assignment alone do not grant this. It is an independent protected system permission with no automatic expansion of office/user grants; access administrators may grant it to a custom registrar role or user. Owner/student-read authority permits curated reads only. [Setup and scope](student-degree-exceptions.md) describe the one-pursuit boundary and immutable approval history.

[Assigned specialization progress](student-degree-progress.md#assigned-specialization-review) is a staff read requiring `sis:student:read`, independent of catalog management or degree-assignment permission. It verifies student-program scope and rechecks the original actor/current authority after collection. It adds no owner-only portal route or role grant, and does not apply student-specific exceptions or perform combined degree/specialization allocation.

The program's [cross-component course-sharing setting](program-publication.md#course-sharing-between-curriculum-components) uses `sis:catalog:manage`, the existing policy revision and program lock/audit transaction. It grants no student access or institutional-policy authority. Publishing retains the setting through the existing program publication workflow; saving it changes no student decision or permission grant.

[Combined curriculum progress](student-degree-progress.md#combined-curriculum-progress) requires staff `sis:student:read` independently of catalog/assignment/adjustment authority. It verifies the student/pursuit before collection, after the student lock and against the original actor before returning. The private CSRF-protected endpoint derives every component, policy and academic input on the server; it adds no owner-only portal route, access grant or mutation permission. Existing degree approvals keep their retained scope, and pursuit-wide course waivers apply across components; individual exclusions and specialization-specific approvals remain separate work.

## Student-related contact reports

[Current account email reporting](student-contact-reporting.md) requires the independent protected `sis:reporting:contact` permission together with the report and dataset duties. It applies to five existing student-related sources, including contact-only predicates, conditions, matching, named copies, saved/shared/static results, messaging handoffs and CSV/complete exports. The metadata is hidden without that authority. Account/profile editing and ordinary administrator/reporting groups do not implicitly grant it; the new migration adds no role or user grants. The protected super role retains its existing behavior. Only the email of the exact account linked to the canonical person is exposed; no credentials, alternate contacts, raw profile payloads or new person dataset are added.


## Announcement audiences

[Selected-role campus announcements](campus-announcements.md#selected-account-roles) use actual
current account-role assignments, independently of permission implications or person capabilities.
Matching any selected role permits reading while the publication is available. The Super role
does not bypass this recipient scope. Existing content-management and publishing duties remain
separate from ordinary reading and from role administration. The authoring lookup exposes
bounded role labels without members or grants; private reader responses omit the selected-role
definition. Role deletion or a new same-named role never broadens an earlier selection.

## Institutional sign-in configuration

The [institution name](campus-portal.md#name-the-institution), the [optional security notice switches](campus-portal.md#security-notices), the [Moodle privacy switch](campus-portal.md#moodle-privacy) and the [enrollment verification letter switch](campus-portal.md#enrollment-verification-letter-switch) on the same screen require current workspace entry and the protected `admin:institution:configure` duty. It sits outside the `admin` permission group, so other roles that include that group do not gain it, but the system `admin` role carries it directly: `config/rbac.php` seeds it for new installations and migration `20261226000004_GrantAdminInstitutionProfile` adds it to that role on existing ones (idempotent, under the access-state lock, refusing rollback). Super holds it through its universal authority and can also delegate it to a custom role or an individual account in the Access workspace. `staff`, `manager`, `faculty` and portal roles do not have it.

[Uncertain security notice review](person-identity-and-accounts.md#review-uncertain-notices) requires current workspace entry and the protected `admin:security-notices:review` duty. Like the institution name, it sits outside the `admin` permission group, and the system `admin` role carries it directly: `config/rbac.php` seeds it for new installations and migration `20261227000001_AddSisAccountSecurityNoticeReview` creates it and adds it to that role on existing ones (idempotent, under the access-state lock, refusing rollback). Super holds it through its universal authority and can delegate it. No other role has it. Communications permissions do not grant it: these are account security messages, not campus communications.

[Institutional sign-in setup](institutional-sign-in.md#prepare-an-institutional-connection) requires current workspace entry and the independent protected `admin:sso:configure` duty. It is outside `admin` and access-management groups, with no automatic role/account grants. Super retains its existing universal authority; an access administrator may deliberately delegate this duty to an authorized staff account or role. Owning a profile, opting students into future provider login, or holding only a portal role cannot open this workspace setup. Settings reads and reviewed changes recheck enabled-account authority after required auditing and before returning.

[Reviewed institutional identity links](institutional-sign-in.md#review-an-existing-persons-provider-identity) separately require `admin:sso:link`, current workspace entry, person management and the applicable own/other account-edit permission. A delegated operator cannot manage a protected super account. Configuration authority alone cannot link identities. Existing enabled staff accounts, or explicitly eligible owned student accounts, must be independently verified; neither email nor provider claims create a person or grant roles. Current selected-person reads and every review/confirm/retry recheck authority and protected sources. Removal retains the original subject ownership and decision history. Provider verification, revocable sessions and private browser initiation/callback/cancellation are delivered. These grant no workspace role. [Wrong-person reservation correction](institutional-sign-in.md#correct-a-wrong-person-reservation) additionally requires the current protected super role, both existing people and an exact evidence/reason/impact review. It atomically removes only a matching old link and corrects the reservation without granting the target a link or roles. Delegated linking authority cannot recover ownership. Duplicate-person reconciliation and institutional/provider/deployment qualification remain open.

[Institutional session validation](institutional-sign-in.md#revocable-institutional-sis-sessions) requires a matching protected server record and current accepted identity/account/binding context on both cookie and integration-reference checks. Disabling a provider/account/student policy, unlinking or changing accepted source references closes provider sessions. These checks grant no role or workspace permission. Method downgrade or missing/corrupt metadata cannot fall back to ordinary password authority. Maintenance admission retains the current-super exception; normal password Login and owner logout CSRF remain independently protected.

## Advising record retention

[Uploaded document retention](document-retention.md) review uses no new permission: the screen and every removal or keep decision need workspace entry, `sis:admissions:manage` and the protected `sis:admissions:documents:retain` duty, held by the same staff member. Holds stay with the existing admissions document preservation controls. Whoever released the person's most recent person or application hold cannot approve removing that person's documents.

[Advising record retention](advising-record-retention.md) uses two protected duties: `sis:advising:retention` (retention period, review list, approve deletion or keep longer) and `sis:advising:legal-hold` (place and release legal holds). Both also require workspace entry and `sis:student:read`, because the screen names students. Migration `20261227000003_CreateSisAdvisingRetention` creates them and grants them to no role; super holds them through universal authority. Advising check-in, appointment and assignment duties do not grant them. Whoever released a student's most recent legal hold cannot approve deleting that student's records.

## Standing reviews after corrections

[Standing reviews after corrections](academic-standing.md#review-standing-after-a-correction) add no permission. The list, each review and keeping or changing a standing use `sis:standing:manage` with `sis:student:read`; a closed program's period also needs `sis:standing:correct`. Opening reviews is audited. Finding the affected decisions is a scheduled task with no signed-in actor; it never changes standing.

## Applicant answer corrections

[Applicant answer corrections](admissions-workbench.md#ask-to-correct-one-submitted-answer) add no permission. Applicants act only on their own applications. Staff read requests and decline them with `sis:admissions:manage`; approving, which records the corrected answer, also needs `sis:admissions:amend`, the same duty that requests and records revised answers. Approval is possible before and after a decision. Keeping a recorded decision after answers were corrected following it needs `sis:admissions:correct`, the duty that corrects recorded decisions; reading the review needs only `sis:admissions:manage`. Staff without super authority cannot act on a super account's requests. Staff reads are audited.

## Term census enrollment

[Team teaching](section-publication.md#team-teaching) adds no permission. Listing and changing a section's instructors uses `sis:catalog:manage`. An additional instructor gains the same section-scoped teaching access as the primary instructor (gradebook, roster, attendance, final-grade certification and contact hours) without any role change, and loses it when removed.

[Term census enrollment](enrollment-load.md#term-census-enrollment) adds no permission. Setting, changing or clearing a term's census date uses `sis:catalog:manage` with workspace entry; viewing a census, its student list and the Report Studio **Census enrollment** source uses `sis:student:read`. Recording the census is a scheduled task with no signed-in actor.

## Student history import

[Student history import](catalog-imports.md#import-students) adds no permission. Importing or updating imported students needs `sis:import:manage`, `sis:person:manage` and `sis:registration:manage` together; assigning a supplied institutional ID also needs `sis:person:assign-id`, and a name change in update mode also needs the account editing duty. Listing imported records needs `sis:student:read`, and opening the list is audited. Verifying or rejecting a record, one at a time or for a whole import, needs `sis:registration:manage` and `sis:student:read`, with a reason. Server batches recheck the submitting account's current permissions. **Verify these records as they're imported** additionally needs `sis:student:read`; the confirming account is the verifier.

[Opening balance import](catalog-imports.md#import-opening-balances) adds no permission. Importing opening balances needs `sis:import:manage`, `sis:student:read` and `sis:finance:read`; listing and opening imported balances needs `sis:student:read` and `sis:finance:read` and is audited. Verifying, per student, per import or as imported, and rejecting need `sis:finance:post` with those read duties and a reason. Server batches recheck the submitting account's current permissions.

[Course history import](catalog-imports.md#import-course-history) adds no permission. Importing past grades or transfer credit needs `sis:import:manage` and `sis:student:read`; listing and opening imported rows needs `sis:student:read` and is audited. Verifying, per student, per import or as imported, and rejecting need `sis:gradebook:amend` and `sis:student:read`, plus `sis:transfer:manage` for transfer rows, with a reason. Correcting a verified imported grade needs `sis:gradebook:amend` and `sis:gradebook:closed`; imported transfer credit is corrected with the ordinary transfer award duties. Server batches recheck the submitting account's current permissions.

## 1098-T figures

[1098-T figures](1098-t-figures.md) need `sis:student:read`, `sis:finance:read` and `sis:finance:tax-forms` together. That covers:

- the yearly list, a student's details and the printable copy
- filer details
- marking whether a manual charge qualifies
- staff answers and exceptions

The filer file also needs `sis:person:ssn:read`, a reason and a confirmation, because it carries whole taxpayer identification numbers. Staff cannot view, print or change their own figures. Every read, change and download is audited.

## Future primary-position scheduling

Scheduling, replacing and cancelling a pending primary-position change require `sis:hr:manage` and `sis:hr:primary` together, the current signed-in actor and the existing canonical employee/Person protection. History still requires HR management and audit reading together. Owner reads expose only minimized current/pending designation context; owners receive no HR reasons, pay, review proofs or scheduling controls from ownership alone. New schedule review/confirmation routes inherit framework CSRF and private/no-store/debug suppression. Current duties, actor, employee/source versions and calendar date are rechecked within the locked audited transaction; accepted original retries require the same actor/instruction/proof and current authority. No role grant is inferred from a primary-position plan.
