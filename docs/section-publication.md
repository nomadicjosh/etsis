# Published section details

Implemented 2026-11-09. Authorized catalog staff can review and retain a section's instructional dates and current offering facts as an immutable publication. Later publications preserve every earlier version. This is the first section-definition stage in the [development roadmap](development-roadmap.md), extending the existing [course publications and section bindings](course-publication.md).

## Staff workflow

Sections can now choose [fixed offering credits within the selected course's published range](course-credit-policies.md). New publications retain that quantity and reviews show it. Change **Offering credits**, publish and select the new definition before registering against it. A later amendment applies to future registrations; earlier student references and quantities remain unchanged. Earlier publications without an explicit offering quantity remain unrecorded.

1. Open **Academic catalog → Sections → a section → Published section details**.
2. If necessary, use **Choose course definition** first. Retain an explicitly selected published course version, then choose **Publish section details** from that screen. The publication workflow verifies both the binding decision and its cached course definition against protected history.
3. Enter **Instruction starts on** and **Instruction ends on**, with a reason for publication. The first setup suggests the term dates; staff must review the actual instructional period. Later setup starts from the latest section publication's dates.
4. Choose **Review section publication**. Check the section, instructional dates, term and term dates, capacity, delivery, instructional method, campus/site, reporting group, faculty, section fee and retained course reference. Reviewing writes no publication.
5. Use **Revise section publication** to change dates or reason without losing the draft. **Publish reviewed section details** records the decision and required audit together.
6. Open **View section publications** to inspect retained versions. History is paged, oldest first. Paging preserves unsaved date/reason entries in page memory; browser storage is not used.

The source remains the existing section editor: save changes to capacity, delivery, teaching assignment, code or fee there before reviewing another publication. Actual instructional dates belong to the reviewed publication in this stage; no inferred date backfill or duplicate writable date column is introduced.

Publication takes effect on confirmation. Staff cannot backdate its decision time. The explicit instructional period may describe past or future teaching dates; those dates are not a claim that the publication decision occurred then. Dates outside the selected term are highlighted for explicit review rather than silently clipped or forbidden by an assumed institutional rule. Registration and drop deadlines still follow configured term policy.

## Check retained publication history

Open **Academic catalog → Sections → a section → Published section details → Check section publication history**. Catalog maintenance, history-verification and audit-read duties are all required. **Run history check** compares recorded course definitions/binding, section publications and offering-selection history with retained references under one 200-event browser allowance.

**Back to record** rereads the same publication page, restores keyboard focus and retains unfinished instructional dates, publication reason and Moodle-creation choice. The check does not publish these entries, select/amend an offering, contact Moodle, inspect a roster or change registrations/charges. Unpublished and unselected states remain distinct; later drafts/publications do not rewrite earlier references.

Previous results are restricted observations, not approvals or continuing guarantees. Access loss clears results/receipts; late responses cannot reopen a closed view. See [selected catalog verification](event-history-foundation.md#selected-course-and-section-publication-checks) for operator modes, limits and preserved personal-receipt routing.

A deployment operator can check the published meeting pattern separately with `sis:history:verify --meeting-plan=SECTION_ULID`. It checks the recorded plan chain, current published-plan reference and the retained offerings used by the current meetings. Working booking changes remain separate from the last deliberate publication. See [meeting-plan verification](event-history-foundation.md#selected-section-meeting-plan-verification) for the command, results and limits.

## Instructional methods and campuses

In **Academic catalog → Curriculum**, use **Instructional methods** and **Campuses & sites** to create your institution's definitions. A method describes the teaching format, such as lecture, seminar or laboratory. Delivery mode still separately means in person, online or hybrid. A campus/site is optional and does not reserve or require a room. No institution-specific definitions are seeded.

Open **Sections → a section → Section classifications** to choose these references and an optional reporting group in one editor. Search results are bounded, and returning from a search preserves the other choices. You can add a definition while choosing it, clear any choice and save once. **Review publication** becomes available after saving. This reuses the course-classification library/editor; ordinary reference setup and draft assignments remain audited CRUD.

New section-publication reviews display the exact method/campus labels being retained. Confirmation records their ULIDs, codes and names as protected `offering_classifications` metadata on the existing `SectionDefinitionWasPublished` event. Its original schema-1 payload remains unchanged. Publication reasons remain protected and are not included in the curated history page. Reference edits or assignment changes after review require a fresh review; an accepted retry returns the original publication without rewriting it.

Publishing is separate from selecting a version for registration. On a section with a selected offering, changing assigned reference IDs pauses new registrations until staff publish and explicitly select an updated offering version. This applies to student, staff and grouped registration. Existing accepted retries and student offering references remain intact. Renaming or retiring a reference alone does not rewrite the selected publication or stop registrations under its retained identity. Retired definitions cannot be newly assigned; an unchanged existing assignment may be retained.

The offering-plan review/activation flow includes these saved choices as well. A changed definition invalidates its pending review; accepted activation retains the publication and selection atomically. Draft plans and reusable templates do not automatically assign a campus or instructional method.

Existing publications without this metadata remain **Not recorded in this publication**. They are never decorated from today's section setup. New publications with explicitly blank choices show **Not specified**. Their cached references use format 2 and a required `sis_section_version_classes` row; format-1 caches retain their original fingerprints and unknown earlier classification history. A missing format-2 snapshot stops verification rather than becoming an apparent unknown. Both are reconstructible projections of the same authoritative journal, not parallel event stores.

Migration `20261117000012` creates `sis_section_classifications` for draft identities and `sis_section_version_classes` for retained publication labels. The migration does not change events, older caches or student records, and does not infer assignments. Snapshot identities intentionally have no foreign key to a mutable reference definition. The existing section-publication lock order extends to reference identities in sorted order after section/course/term locks. Current-row reads protect reviews after waiting for locks; publication, its caches and required audit remain one transaction.

Report Studio exposes **Current instructional method** and **Current campus/site** code/name fields on sections. Academic-credit reports expose **Retained instructional method** and **Retained campus/site** fields through the student's accepted offering reference. These use indexed one-to-one joins, not current reference labels or event replay. Earlier unknown references remain blank. A removed early drop does not reappear because its retained routing exists. Ordinary reporting cannot expose raw events or protected publication reasons.

## Reporting groups

Implemented November 23, 2026. A reporting group is an optional institution-defined period or label shared by sections. For example, sections in instructional terms **26/FA-A** and **26/FA-B** can both belong to **2026-FA — Fall reporting**. Each section keeps its own instructional term and dates; the common group provides an additional reporting relationship.

1. Open **Academic catalog → Curriculum → Reporting groups**. Create the institution's code and name. Definitions have stable ULID identities; codes are labels, not relationships inferred from section names or dates. Retire definitions when they should no longer be assigned.
2. Open **Sections → a section → Section classifications**. Choose the group alongside method and campus/site, then **Save section setup**. Search, paging and creating a definition preserve the other draft choices. A section can explicitly have no group.
3. Choose **Review publication**, review the exact group code/name with the offering dates, and publish the reviewed section details. Publishing retains the group identity and labels; editing a reference later does not relabel that publication.
4. For a selected offering, use the existing reviewed initial selection or **Amend offering for future registrations** as appropriate. Changing an assigned group ID pauses new registrations until a matching publication is deliberately selected. Earlier students and accepted retries keep their original offering references. Renaming or retiring the same reference alone preserves registration under its retained identity.

Group assignment does not change credits, CEUs, charges, registration/drop deadlines, census dates, student load or degree requirements. It does not declare a student's official reporting period or attendance location. A term can provide a deliberately copied draft preset as described below. There is no inferred or live inherited assignment. Templates and draft offering plans do not choose a group automatically; plan publication retains the saved section choices through the existing review/activation flow.

### Term reporting-group defaults

Implemented November 25, 2026. A term default is an optional **preset for section drafts**, separate from the section's explicit reporting-group assignment. It does not automatically fill new sections, act as a fallback when a section has no group, or update sections in bulk.

1. Open **Academic catalog → Terms → a term → Reporting-group default**. Choose an active group from the shared library, then **Save term default**. Search, paging and returning from the picker preserve the proposed choice. **Clear term default** removes the preset after saving. **Back to record** returns to the term.
2. Open a section in that term and choose **Section classifications**. The reporting-group card shows the term preset alongside the section's own choice. **Copy term default** rereads the current preset and fills only the reporting-group draft; it preserves unsaved method/campus choices. A blank or retired preset cannot be copied.
3. Review the choice and **Save section setup**. Copying alone does not save. Staff can choose another active group or explicitly clear the section's group instead. Saving validates the reference again, including retirement and category, through the ordinary classification workflow.
4. Review and publish the section, then select its offering or confirm a future-registration amendment as appropriate. The existing publication retains the exact saved section choice and labels.

Changing, renaming, retiring or clearing a term preset never changes an existing section assignment, accepted publication, enrollment or student academic record. A copied choice becomes an ordinary explicit draft selection; later preset changes do not override it or invalidate it solely because its source preset changed. Retirement still blocks a new assignment through ordinary section validation. Existing publication reviews remain bound to the section's actual choices.

Term setup requires **sis:catalog:manage**, uses private/no-store responses and browser CSRF, and requires the displayed revision. A changed term, definition or default requires reopening setup before saving. A technical revision counter rejects edits even after a preset is changed away and back. Term and reference locks, final source/actor checks and required atomic auditing protect saves. Defaults are ordinary reference configuration, with no new academic event or parallel journal. No reporting template, dataset, census assignment or reporting hierarchy is introduced.

Apply **20261125000011_CreateSisTermReportingDefaults** before using the controls. It adds one empty table keyed by the existing term ULID, with a nullable reporting-group reference and revision counter. It seeds no choices and changes no earlier term, section, publication or academic fact. Schema compilation covers MySQL, PostgreSQL, SQLite, SQL Server and Oracle; the configured PostgreSQL migration and before/after preservation checks are recorded in the handoff. Populated multi-engine write-contention qualification remains separate.

### Reporting-group hierarchies

Implemented November 25, 2026. A reporting group can have one optional parent. For example, **2026 — Reporting year** can contain **2026-FA — Fall reporting**, which can contain **2026-FA-A — First short session**. A group without a parent is a root. These are explicit reporting relationships; they do not infer academic-year membership, instructional dates, billing periods or census assignments.

1. Open **Academic catalog → Curriculum → Reporting groups** and choose **Reporting hierarchy** on a group.
2. Review the **Saved hierarchy**, then **Choose parent group**. Search, paging and returning from the shared picker preserve the proposed parent. Choose an active group or **Clear parent group** to make this group a root.
3. **Save reporting hierarchy** commits the configuration and required audit together. Cycles, self-parenting and paths longer than eight groups are refused. Moving a group validates its existing descendants as well. Setup supports at most 500 saved hierarchy entries, including explicit roots; larger configuration needs a separate bounded setup workflow. Existing retired-parent links can remain or be cleared; a retired group cannot become a newly chosen direct parent. Retirement does not automatically cascade through descendants.
4. Open **Sections → a section → Section classifications** to see the current path. Saving a new group choice resolves its current ancestors; **Review publication** displays the complete path. Publishing retains the leaf and each ancestor's exact identity, code and name in the existing protected section event.
5. For a selected offering, publish the changed path and use the existing reviewed future-registration amendment when that new definition should apply. A parent-only change does not switch the selected offering; registrations continue to retain its original path until a matching new publication is deliberately selected.

Changing a parent or label never relabels accepted publications or student records. Publication reviews reject changed paths. Accepted publication retries return the original result after later configuration changes. Earlier publications without hierarchy evidence remain **unknown**, even when their leaf group was recorded; today's parents are never attached to them retrospectively. New explicit blanks, root-only groups and multi-level paths remain distinct.

Hierarchy configuration requires **sis:catalog:manage**, private/no-store responses, browser CSRF and the displayed revision. A shared database guard serializes topology changes; nonlocking path collection precedes ordered reference locks, and a changed path is rechecked before following another reference. The revision rejects changes away and back, and final source/actor/topology checks roll back failed saves or required audits. Ordinary group label editing remains in the reference library. Hierarchy setup is audited CRUD; publication history remains in the single authoritative journal.

Apply **20261125000012_AddSisReportingHierarchy** before using the workflow. It adds an empty relationship table, one technical lock/revision row, and nullable retained ancestor/root columns with an earlier-unknown flag. It seeds no hierarchy choices and changes no historical event. Verified publication caches reconstruct these fields from genuine recorded metadata and reject malformed paths or mismatched root labels. The maximum eight-group Unicode path is supported without increasing existing review-token limits; compact proof serialization leaves decoded facts and event hashes unchanged.

### Current and retained reporting fields

The existing Report Studio **Sections, teaching & enrollment counts** source exposes **Current reporting group reference/code/name** from current section setup. The existing academic-credit source exposes **Retained reporting group reference/code/name** from each institutional credit's accepted offering, plus **Reporting group choice recorded in accepted offering**. These extend existing student-related sources; no additional report template or dataset is created.

| Retained evidence | Recorded field | Group fields |
| --- | --- | --- |
| New publication with a selected group | Yes | Accepted identity, code and name |
| New publication explicitly without a group | Yes | Empty |
| Earlier classification snapshot without this relationship | No | Empty; earlier choice is unknown |
| No retained classification snapshot or no institutional offering link | Empty | Empty; no choice is inferred |

The same academic-credit source also provides **Retained root reporting group reference/code/name** and **Reporting hierarchy recorded in accepted offering**. Group by the root reference to combine accepted child groups under one retained reporting period. Use distinct student references for headcounts. Retained labels can differ after a rename; adding a label as another grouping column splits those versions. Count distinct students at root-reference grain when one combined root count is required. A student may have several credit rows under one root. Never sum a headcount separately calculated for each child group. Current hierarchy changes do not move accepted credit rows between roots.

For new known root-only groups, the root is the selected group itself. An explicit blank has the hierarchy-recorded flag set and empty root fields. Earlier publications with no hierarchy metadata have flag **No** and empty root fields; a missing retained offering has empty fields/flag. Use the flag to distinguish unknown history from an explicit blank. These extend the existing student-related credit source and shared report/save/static/export pipeline; no report template or dataset is added.

Use stable group references when combining short sessions. Credits remain credit rows; use distinct student references for headcounts and review the chosen dataset grain. A student's multiple credits can belong to the same group. Transfer work and earlier unknown facts are not assigned a group from today's setup. Current reference edits can change current section-report labels while accepted academic-credit labels remain unchanged.

### Migration and preservation

Apply **`20261123000000_AddSisSectionReportingGroups`** before using this workflow. It adds a nullable current reference and nullable retained identity/code/name, with a recorded flag defaulting to zero for earlier snapshots. It changes no existing event, registration, term, credit, publication or assignment. Earlier two-field `offering_classifications` metadata remains exactly two fields; new publications explicitly include `reporting_group`, even when blank. Both use the same protected journal and reconstructible cache. Malformed retained combinations fail verification; normal reads do not repair them.

Catalog management, private responses, CSRF, stale revisions, sorted reference locks and final source/authority/required-audit checks use the existing boundaries. Fictional integration checks cover different short-session terms sharing a group, current versus retained labels, future amendments, original retries, unknown earlier evidence and audit/source rollback. Portable migration checks cover five schema dialects and a populated earlier SQLite schema. Native MariaDB application and history-preservation checks are recorded in the handoff; live multi-engine qualification remains open.

## Facts retained

`SectionDefinitionWasPublished` schema 1 retains a new publication ULID, its predecessor reference and the following frozen definition:

| Facts | Historical meaning |
| --- | --- |
| Course and course-publication ULIDs | The exact previously retained course definition; its published titles, credits and prerequisites remain resolvable without copying that whole definition. |
| Term ULID, code and start/end dates | The term context seen for this publication. Later term edits do not replace it. |
| Section code and capacity | Offering facts explicitly reviewed now. Capacity here is a published value, not an assertion about past seat decisions. |
| Faculty person and sign-in account ULIDs, or both null | Canonical teaching identity is retained independently of the current login link. Current names help staff review; names are not copied into every event. This is the primary instructor. |
| Additional instructors (person and sign-in account ULIDs), when any | [Team teaching](#team-teaching): recorded only when the section has additional instructors, in account order, so earlier publications stay unchanged. Part-of-term teaching dates and workload shares are not recorded. |
| Delivery mode | In person, online, hybrid or explicitly unspecified. A physical room is not required. |
| Section fee in integer minor units and currency | The reviewed fee reference value. This publication makes no account or ledger posting. |
| Explicit instructional start/end dates | Actual offering dates confirmed by staff; the end must be on or after the start. |

The definition has strict, versioned fields and types. Course, retained course version and term ownership cannot switch within a section publication stream. Changed offering facts and dates can be published as subsequent versions under the same section identity; earlier definitions remain unchanged.

The trusted actor, protected reason, operation/correlation identity, effective time and recording time use the shared event context. Curated history returns definitions, version references and effective/recording times; it omits actors, reasons and raw envelopes. Historical teaching references remain available even if the current person-to-login link changes.

## Security, transactions and retries

`SectionPublicationService` belongs to Domain; the thin Application controller uses existing persistence ports and provider wiring. Reads, reviews and confirmation require current `sis:catalog:manage`. Registration or faculty authority alone does not grant publication. Commands recheck actor and permission after acquiring section, course and term locks in the existing offering lock order.

Authenticated encrypted review tokens bind purpose, section, staff member, operation, expected publication version, predecessor, definition, reason and a hash of the reviewed source context. An unconfirmed review expires after 20 minutes. Changes to section/term setup, course binding, faculty identity or displayed faculty context require another review. A competing publication invalidates an earlier unconfirmed review, even if visible settings later return to their original values.

An exact completed retry returns the original event receipt after expiry, later section edits, later publications or changes to the sign-in link. It never republishes an old version or restores earlier settings. Current permission and actor checks still apply. Publication and required metadata audit commit together; audit failure rolls back the event, stream head and durable operation receipt.

All events use **`sis_history_events`**, the existing authoritative journal. The original publication stage adds no migration. The indexed-reference stage below requires its projection migration; it adds no event table or current-row conversion. Existing event schemas and bytes remain unchanged. Bounded replay retains only the latest definition in aggregate state; history cursors freeze their initial committed boundary and cannot be reused for another section.

The four browser endpoints are POST requests under `/sis/sections/{id}/publication/`: `setup/`, `review/`, `commit/` and `page/`. They retain framework CSRF protection, private/no-store responses and debug suppression. Date/reason fields have native labels; review and history support keyboard interaction and narrow screens.

### Verify the final completion context

Publication, initial offering selection and future-registration amendment now recheck the current reviewer, catalog duty, review expiry and complete reviewed offering source after the required audit. The retained publication/cache and committed publication/selection head must still identify that exact decision. A change to term, fee, capacity, delivery, faculty context, classifications, credits, contact policy or eligibility cannot be accepted merely because the earlier review succeeded. A failed check rolls back the event, projection/pointer, operation receipt and required audit together.

Initial selection also checks the registration-decision sequence across confirmation. A registration followed by an early drop still changes that sequence even when no current enrollment rows remain. An amendment rechecks both the reviewed headcount and committed seat sequence. These checks never recreate removed enrollment/transcript projections or alter existing grades, charges or retained student references.

When completion is rejected, use the existing **Revise** control to retain the entered reason and prepare a fresh review. An exact already accepted retry still returns its original receipt after expiry or a later selection; it never restores older setup, and current authority remains required.

Contact-hour maps and current publication fingerprints now compare map keys independently of serialization order while preserving scalar types, actual list order and the difference between absent and explicitly unknown fields. This fixes publication/selection/registration with a real contact calculation. The configured database contained one retained publication and no offering-selection streams, selection rows or enrollment-version references requiring fingerprint conversion. No recorded event or publication row was rewritten, and no schema migration, compatibility wrapper or journal was added. This workspace inspection does not certify another installation's earlier stored selections; release/conversion qualification remains separate.

Command replay of each section-publication or offering-selection stream is bounded to 2,000 events, 4 MiB and five cooperative seconds per replay, using the shared history-budget component. Ordinary curated history remains paged. These limits are not archive-wide completeness, a global request deadline or larger-history recovery qualification; exceeding them withholds the decision rather than accepting partial verification.

## Integration boundary and next stage

Published definitions now support explicit initial offering selection for new registrations, as described below. Existing unselected sections keep their staged behavior; no publication is retrospectively assigned to earlier enrollments or credits. Offering-plan confirmation now explicitly reviews and retains the section versions with activation; see [the connected plan workflow](course-publication.md#publish-offering-plans-with-retained-definitions). Operational section settings, teaching authorization and term deadlines remain separate from historical publication references.

New individual/self-service and group registrations now retain indexed section-version references when an initial offering version was explicitly selected. Reviewed future-registration amendments are now available below. Remaining stages must integrate broader policy definitions while preserving unknown earlier definitions and exact original receipts, invalidating pending reviews when the selected version changes, and retaining early-drop history without resurrecting removed transcript rows. Journal replay must stay out of routine per-student catalog lookups.

The entry-point review distinguishes these boundaries:

| Path | This stage and required follow-through |
| --- | --- |
| Direct section creation and catalog editing | Continue maintaining operational section rows and delivery. Publication reads and reviews their current values; it does not silently publish an edit. |
| Offering-plan draft save and activation | Review course definitions, per-section instructional dates and offering facts together. Confirmation atomically retains course bindings, section publications, initial selections, activation and the receipt; existing matching selections remain intact. |
| Individual/self-service, group registration and hiatus/drop effects | Continue their existing academic, seat and financial streams. Initial section-version selection now reaches new individual/self-service/group registrations and preserves references through drops, without changing earlier receipts or billing policy. |
| Gradebook and teaching access | Continue using the operational teaching assignment for authority. A retained publication reference is historical evidence, not a grant of present-day access. |
| Portal, staff lists, reports and transcripts | Continue their existing authorized sources. This stage adds the private catalog publication/history screen; it does not relabel today's section values as a student's retained offering. |

Further definition work includes grading and eligibility policy versions, additional classifications, student-selected quantities within one section and separate CEUs, teaching teams, typed fee components and corrections that affect already enrolled students. Published instructional dates alone do not change add/drop precedence or institute a new refund policy.

## Verification

Fictional isolated tests cover explicit review/confirmation, confirmation-time attribution, protected reasons/payloads, preserved earlier event bytes, strict date/schema validation, repeated and competing confirmations, expiry, actor/permission checks, permission revocation during a wait, audit rollback, canonical faculty identity, binding/projection verification, incremental/framework replay, frozen history pages and preservation of existing enrollment/credit/financial history.

Real-provider/router checks verify CSRF, private responses, dependency resolution, permissions and exact receipts. Browser checks cover revision, unsaved drafts across history pages, explicit term/date differences, literal rendering, keyboard confirmation, accessibility scans, narrow-screen reflow and absence of browser storage. No working database or DDEV service was used as a fixture.

## Indexed section-version references

Apply `20261109000010_CreateSisSectionVersions` before deploying the reference-cache stage. It creates **`sis_section_versions`**, a reconstructible, normalized cache keyed by publication ULID, with an indexed unique section/stream-position pair. It contains the verified schema-1 definition and its section identity/position, not reasons, names, raw envelopes or a second event payload store. Faculty references deliberately have no foreign key to a replaceable login link. Rollback refuses to discard retained references; maintenance needs a verified rebuild instead.

New publication confirmation saves this cache in the same transaction as the event, receipt and required audit. A cache or audit failure rolls back the entire publication. Reusing a cached version requires an exact definition/section/position match; conflicting contents are rejected, not overwritten. Cached numeric values are validated without silently coercing malformed text.

Earlier actual publication events are left unchanged. The migration does not infer definitions from current section rows or backfill guessed versions. The internal, catalog-authorized `SectionPublicationService::cacheVersion(section, publication)` verifies the exact selected version by bounded protected-stream replay under the section lock, then retains its reference cache. It can prepare earlier recorded versions for a future explicit selection command. Repeating preparation changes no journal or audit facts. Unknown and cross-section publications are rejected. No HTTP endpoint exposes arbitrary cache writes.

Completed publication retries return their original receipts without repairing or creating cache rows. This preserves the behavior of confirmations accepted before the cache existed. Missing old cache entries require explicit verified preparation; conflicting existing entries require investigation. The cache has no independent authority, and its existence does not mean any student selected that version.

Initial registration/credit version selection, its offering-level pointer and batch-review invalidation are now implemented below. Reviewed future-registration amendments are implemented below; offering-plan integration is now described below, while controlled operational rebuild/swap tooling remains subsequent work. No per-student journal replay or automatic latest-version selection is introduced. Isolated checks cover atomic cache writes, earlier-version preparation, immutability, malformed numbers, foreign-section/permission rejection and projection-failure rollback. The 101 SIS table definitions compile through the framework's five schema compilers; runtime checks here use SQLite, not live engine certification.

## Select an initial offering version for new registrations

Implemented 2026-11-10. Apply **`20261110000001_CreateSisSectionOfferingSelections`** after the section-version migration. Open **Sections → a section → Published section details**, expand the intended retained version and choose **Use this version for new registrations**. Enter a reason, review the exact offering and dates, then **Confirm offering selection**. Revising preserves the reason and returning to the publications preserves the unsaved publication draft.

Selection requires current `sis:catalog:manage`, an empty section and no earlier offering selection. Any current enrollment record, including a closed late drop, prevents initial selection. A registration completed after review also prevents confirmation. Earlier removed early drops are not assigned a guessed definition; an explicitly selected version applies only to future registrations. Selecting is separate from publishing, activating, reserving a room or charging an account.

The selected version must match the current section/course binding and reviewed term/offering facts. Merely publishing a newer version does not switch the selection. Initial selection records the first decision; changing it requires the separate reviewed amendment workflow below. If code, capacity, faculty account, delivery or fee changes after selection, new registrations stop for registrar review rather than claiming that the changed offering matches the retained definition. Existing enrollment retries, drops, earlier academic facts and financial postings remain intact. Arrange these offering details before initial selection. After selection, publish and explicitly accept the changed offering for future registrations using the amendment workflow below. Operational activity and self-registration controls remain current eligibility checks.

### History and read models

**`SectionOfferingVersionWasSelected`** records the publication ULID and a canonical definition fingerprint in the existing authoritative journal, with trusted actor, protected reason, operation, and actual confirmation/recording times. Its stream is keyed by section identity and accepts one initial decision. Review tokens bind purpose, section, staff member, operation, source context and definition, and expire after 20 minutes. Commands recheck permission after the existing section/course/term lock order. Competing decisions cannot replace the accepted selection. Exact retries return the original receipt after enrollment, later publications or expiry, without new events, grants or postings.

The migration creates two reconstructible reference tables, with no event payloads or backfill:

- **`sis_section_offering_versions`** maps the section to its selected, verified publication.
- **`sis_enrollment_section_versions`** maps each newly accepted enrollment to that publication. Its foreign key uses retained registration routing rather than the removable current enrollment row, so restricted early-drop evidence survives. This table requires the same restricted access and retention treatment as registration history.

Catalog setup and section reads use indexed projections. Before accepting a new registration, the command verifies the protected latest selection decision against the selected reference, selection position and cached definition fingerprint. This is bounded independently of publication history: it does not replay the course or section publication stream for each student. Missing or conflicting selected references stop acceptance. The separate initial selection command verifies the actual selected publication history before creating its projection.

For a selected offering, new **`EnrollmentWasEstablished`** and **`InstitutionalCreditWasEstablished`** events carry the same optional `section_version_id` metadata reference. Their existing payload schema contracts remain unchanged; earlier events retain absent/unknown references. Enrollment and academic aggregates preserve the reference during replay, grade changes and drops; current projections are checked against the retained enrollment reference. No earlier application, enrollment, credit or issued transcript is relabeled.

Enrollment, retained reference, academic credit, seat ordering, applicable charge, receipts and required audit commit together. A reference-write or audit failure rolls everything back. Early drop removes current academic/enrollment projections and reverses the original course charge while retaining the protected reference. A new registration after an early drop receives a distinct enrollment identity and its own reference; late-drop billing policy is unchanged. An initial selection made after a group-registration review invalidates that review, even when visible prices or capacities match.

The two new POST endpoints are `/sis/sections/{id}/publication/selection-review/` and `select/`; they retain CSRF, private/no-store responses and debug suppression. Publication pages show the selected version without replaying its stream. History and initial selection remain explicit staff actions. Fictional checks cover both event references, replay, source changes, stale/expired/competing reviews, permissions, retries after enrollment, rollback, early-drop/retake preservation, corrupt/missing references and group-review invalidation. Real-provider checks exercise CSRF and authorization; browser checks exercise revision, keyboard confirmation, reflow and accessibility. The 103 SIS table definitions compile through the framework's five schema compilers; runtime fixtures use SQLite.


## Amend the offering for future registrations

Implemented 2026-11-10. Apply **`20261110000002_AddSisOfferingSelectionPosition`** after the initial-selection migration. It adds `stream_version` to the existing offering pointer, defaulting earlier pointers to position 1 because the preceding contract permitted exactly one initial selection. It creates no event table, rewrites no recorded event and assigns no inferred publication to a student. The alteration compiles for the framework's five supported databases; runtime upgrade checks use SQLite.

1. Save changed code, capacity, delivery, faculty or fee in the existing section editor, then publish those reviewed section details. For instructional-date changes alone, publish the new dates directly.
2. Open **Published section details**, expand the intended publication and choose **Use this version for future registrations**. The section must already have an initial selection; current enrollment does not prevent an amendment.
3. Enter a reason and choose **Review future offering amendment**. Compare the previously selected offering and proposed offering, including dates, fee and current enrollment count.
4. Choose **Revise future offering amendment** if needed, or **Confirm future offering amendment** to accept the change. New registrations use that version. **Offering selection history** shows the initial decision and amendments in private, bounded pages.

The selected publication must belong to the same section, course, retained course version and term, and match current operational offering facts. Publishing alone still does not change the selection. Returning to an earlier publication is an explicit new amendment and requires matching current setup. Selecting the already selected version is rejected as no change.

Existing enrollment and academic-credit references, grades and charges keep their original facts. This workflow does not reprice, refund, cancel or relabel an existing student's attempt. A reduced capacity does not remove enrolled students; normal capacity checks govern subsequent registrations. Corrections affecting existing students, course-version rebinding remain separate work. Offering-plan activation now uses this initial-selection foundation without implicitly amending existing selections. Historical faculty references do not grant current teaching access.

### Confirmation safeguards

Review and confirmation require current `sis:catalog:manage`, including a permission recheck after acquiring section, course and term locks. The encrypted review binds the reviewer, section, operation, previous/proposed publication fingerprints, expected selection position, reason, source context, enrollment count and committed seat-decision sequence. An unconfirmed review expires after 20 minutes. A registration or drop requires another review even if the headcount later returns to the same number. Changes to operational setup or an intervening selection also prevent stale confirmation. Group-registration reviews retain the selection position as well as the publication identity, so changing away and explicitly returning still requires a fresh group review.

**`SectionOfferingVersionWasAmended`** schema 1 retains the previous and proposed publication ULIDs plus the proposed definition fingerprint in the existing selection stream and authoritative journal. The trusted context retains actor, protected reason and actual confirmation time. The append, verified definition cache, compare-and-set selection pointer, operation receipt and required audit commit together. A failure rolls back all of them. Exact accepted retries return their original receipt after later amendments, enrollments or expiry; they do not change today's selection.

Amendment commands replay the selection chain in bounded pages, verify predecessor continuity and compare the resulting state with its projection. Registration's current-selection check reads the authenticated committed head and its self-contained event through indexed lookups. This verifies the current selection; it is not an inspection of every earlier event. Full replay and integrity/reconciliation checks remain necessary for historical verification and recovery. Course and section publication streams are not replayed for each student registration.

The three additional POST endpoints under `/sis/sections/{id}/publication/` are `amendment-review/`, `amend/` and `selection-page/`. They retain framework CSRF, private/no-store responses and debug suppression. Curated selection history omits actors, reasons and raw envelopes. Ordinary catalog setup still uses read models without journal replay or write locks.

Fictional checks cover old/new student references and separate charges, preserved event bytes, confirmation time, Unicode reasons, framework/incremental replay, expiry, actor/permission rechecks, audit rollback, conflicting setup, selection-position drift, registration/drop races, stale reviews after a return to an earlier selection, exact retries and frozen history pages. Actual provider/router checks exercise all three endpoints and their CSRF/privacy/permission guards. Browser checks cover before/after review, revision, keyboard confirmation, history, narrow-screen reflow, accessibility scans and no browser storage. No working database migrations or DDEV services were run.



### Compare and verify future offering changes

In the amendment review, **Previously selected offering** and **Offering for future registrations**
are separately named sections. Compare dates, delivery, instructor identity and fee before
confirming. The enrollment count explains how many current records will keep their earlier offering.
Publishing a version by itself does not select it. An explicit amendment changes the offering
reference for new registrations, not the academic credit or charge from an earlier acceptance.

**Offering selection history** shows both retained definitions. The [qualification](student-browser-qualification.md#future-offering-amendment-qualification)
covers a changed instructional start followed by early removal and separate re-registration, plus
changed delivery, a different single instructor and two distinct charges. It does not qualify
dated teaching teams or all possible grading and registration policies.

## Offering-plan activation

The saved-plan **Review publication** workflow now includes per-section instructional dates and offering definitions. On confirmation, unselected empty drafts receive their reviewed section publication and initial selection before activation, within the same transaction. Matching independent selections are reused; a newer publication is never silently substituted. Drafts with student records require separate review and cannot receive a retrospectively inferred version. See [plan setup, safeguards and compatibility](course-publication.md#publish-offering-plans-with-retained-definitions).

The plan receipt retains exact selected section publication references. New registrations consume those references through the existing enrollment/academic-credit paths; activation itself reserves no seats, creates no credit awards and posts no charges. New publication/selection events name the plan as their causation in protected context. Earlier completed plan receipts remain readable and retryable without adding missing historical references. No new migration or event schema is introduced in this integration stage.


## Published meeting plans

Implemented 2026-11-15. **Academic catalog → Sections → a section → Meeting plan** publishes the approved working schedule as a separate, immutable academic fact. **Plan class meetings** continues to use the shared booking planner. Staff need both `sis:catalog:manage` and `sis:scheduling:manage` for plan setup, review, publication and retained history.

1. Request physical or online/hybrid meetings through **Plan class meetings**, using the section's selected published offering and instructional dates. Several patterns and rooms can belong to one section.
2. Approve or cancel pending requests. The meeting-plan screen lists undecided requests in pages of twenty and opens each booking with **Back to meeting plan**, which reloads the current decisions.
3. Open **Meeting plan**, inspect **Approved working meetings**, and enter a publication reason. Meeting times use the named institutional timezone, with explicit offsets; lists show twenty meetings per page.
4. Choose **Review meeting plan**. The review identifies the earlier publication, if any, and the exact meetings to retain. Reviewing writes no academic event or projection. Go back to revise the reason without losing it.
5. Choose **Publish reviewed meeting plan**. For an asynchronous section or a fully canceled schedule, the explicit action is **Publish plan with no scheduled meetings**. Active pending requests block both cases.
6. Use **View published plan** or **Publication history** to inspect retained versions. Later booking cancellations, moves, room/building renames or new approved meetings do not rewrite them. The screen identifies a working schedule that differs from its publication; review and publish those changes deliberately.

A publication retains section/term labels, the named timezone, explicit UTC start/end instants, source booking and occurrence ULIDs, and each meeting's exact original offering publication ULID. Room locations are normalized within the definition, with retained room and building identities/codes/names; online meetings have no room. Different approved bookings may retain different publications of the same section. Review and confirmation verify those references against protected offering history and check their instructional dates/delivery. Booking purposes, owners, category labels, people, rosters, join URLs and credentials are omitted. Relabeling a booking category alone does not require another academic publication.

`SectionMeetingPlanWasPublished` schema 1 uses the existing **`sis_history_events`** journal. Its root identity is the section ULID, its playhead counts plan publications, and each publication has a new ULID and predecessor. Actor, reason and confirmation time use protected event context. Working room, building, category and booking changes remain audited CRUD. There is no retrospective publication backfill, second event journal, enrollment change, financial posting or Moodle operation.

Migration `20261115000012_CreateSisSectionMeetingPlans` adds a reconstructible current-publication pointer/hash/version and an active-occurrence index by booking. It preserves existing records and journal bytes. The five framework database dialects compile through the existing schema library. Ordinary selected-plan reads verify one protected committed head and its pointer, without replaying publication history or taking write locks. Confirmation replays only the selected section, five events at a time, capped at 1,000 publications. The common offering-reference check needs one protected offering head; older references use bounded selected-section history. History pages contain five curated publications and freeze their initial head.

The configured MariaDB test upgrade added an empty pointer table; its section foreign key and booking index were verified. Existing facility/booking records and all twenty earlier event rows remained byte-for-byte unchanged.

Actor-bound, encrypted reviews expire after twenty minutes and bind the approved source revision, selected offering context, expected publication version, predecessor, definition and reason. Confirmation locks candidate rooms, bookings and buildings in stable order, then the section, before establishing its read snapshot. A changed source, competing publication, lost permission or audit failure rejects/rolls back the entire decision. A completed exact retry returns its original receipt after expiry, later booking changes, another publication or section retirement, without restoring an old plan. A current-pointer/history mismatch stops the operation for investigation rather than rewriting history automatically. Browser POST endpoints under `/sis/sections/{id}/meeting-plan/` retain CSRF protection, private/no-store responses and debug suppression; drafts stay in page memory.

Plans support up to 500 active occurrences and 100 distinct physical rooms, with a separate bounded encrypted-payload size. Excess results are rejected before returning or publishing an incomplete plan. Owner-only student/faculty timetables are now available below. Student registration conflict policy, faculty publication checks and public campus events are available. Dated team teaching and additional resource types remain subsequent work. Published plans support authorized staff review, historical evidence and minimized owner-only timetable reads. Private booking purposes and protected publication reasons remain restricted to staff workflows.


## Team teaching

Implemented 2026-12-28. A section can have several instructors. One is the **primary instructor**; the others are **additional instructors** (up to 20).

1. Open **Academic catalog → Sections → a section → Instructors**. This needs `sis:catalog:manage`.
2. The primary instructor is the section's faculty account. Choose it in **Edit catalog record**, or use **Make primary** on an additional instructor. Make primary swaps the two in one step: the former primary stays as an additional instructor.
3. To add someone, search faculty and choose **Add**. Only accounts with the faculty role and a person record can be added. A section needs a primary instructor before anyone else is added, and the same person cannot be listed twice.
4. **Remove** ends an additional instructor's assignment. The assignment is kept with who removed it and when; nothing is deleted.

Every change is checked against the list you reviewed, so two people editing at once cannot overwrite each other, and each change is audited. The section editor refuses to clear the primary while others still teach, or to make an additional instructor primary there (use **Make primary** instead).

What each instructor gets:

| | Primary | Additional |
| --- | --- | --- |
| Named in the public course catalog and in **My timetable** | Yes | No |
| Grades, rosters, attendance, assignments, final-grade certification and contact hours for the section | Yes | Yes, from the moment they are added |
| Section appears in their teaching list and **My timetable** | Yes | Yes |
| Moodle teacher role, schedule conflict checks and advisor teaching calendar | Yes | Yes, once the offering is published and selected again |
| Join the class's online meeting as an instructor | Yes, as the meeting owner | Yes (see [online class meetings](online-class-meetings.md#team-teaching)) |
| Shown on transcripts | No | No |

Grading access follows the current instructor list. Moodle access, faculty conflict checks and advisor calendars follow the published offering, the same way a change of primary instructor does. After adding or removing an instructor on a section that already has a selected offering, publish the section details again and amend the offering. Until then, registration and Moodle synchronization ask for registrar review because the offering changed.

There are no part-of-term teaching dates or workload shares. Instructors are never printed on a transcript.

## Faculty conflicts before meeting-plan publication

Implemented 2026-11-20. In **Registration → Timetable policy**, an authorized policy administrator chooses **Block overlapping classes** (the default) or **Warn and allow publication** for faculty. This is independent of the student registration overlap setting. Reading settings requires `sis:registration:manage`; changing them also requires `sis:registration:policy`. Existing roles receive no additional grants.

Open a section's **Meeting plan** to see the faculty assessment beside its approved working meetings. The review compares assigned faculty against other published section meeting plans, including different terms and synchronous online/hybrid classes. It shows the other section, term and exact overlap in UTC. Back-to-back meetings and overlapping meetings within the same section are not treated as double-bookings. No student identities, rosters, private reservation purposes or faculty account inventories appear in the summary.

Blocking mode requires resolving the overlap before reviewing publication. Warning mode shows the same details during review and asks staff to acknowledge them before confirming. Unassigned meetings are explicitly unassessed; they never become proof of a clear faculty schedule. Empty plans need no faculty comparison. Changing a working booking does not rewrite an earlier published timetable; publish the revised plan to change the schedule used by future assessments. Faculty identities come from each meeting's retained offering, so editing today's section assignment cannot change who taught its earlier published meetings.

New publications retain the reviewed policy revision, exact compared plan references and bounded overlap evidence as protected metadata on the existing meeting-plan event. The physical meeting definition and its fingerprint remain independent of this assessment. Earlier publications show **Faculty conflict review was not recorded**; their history is not backfilled or relabelled. A repeated accepted confirmation returns its original receipt, even after later policy, schedule or publication changes.

Meeting publications and timetable policy writes share the existing policy-row lock before taking section/booking locks. A confirmation recomputes its evidence: another compared publication or policy revision requires a fresh review. Required audit, final authority, review expiry, working-source and current-pointer checks remain in the same transaction as the journal and projection. Ordinary timetable/registration reads do not take this publication lock. The change adds no event table or per-faculty recovery workflow.

Discovery uses an index on retained section faculty/instructional dates and verifies each candidate's protected published head. Each assessment supports up to 20 assigned faculty identities, 50 compared sections, 2,000 compared meetings and the existing 500-meeting candidate limit; historical offering lookups share a 400-page/2,000-event budget. Exceeding a bound stops the review rather than returning a partial clear result. Counts include all detected overlap pairs; the screen retains and shows at most 20 representative intervals. These checks cover the current single-faculty offering model. Dated team-teaching assignments and additional resource types remain unfinished. Publishing a schedule does not cancel student registrations or reverse charges.


## Personal academic timetable

Implemented 2026-11-15. Signed-in students and instructors can open **My timetable** from the campus services sidebar or the staff workspace footer, at `/portal/timetable/`. One person can learn and teach; a section shared by both roles appears once with **Learning & teaching**. The page loads only timetable data, avoiding the student overview's profile, financial and application reads.

Under **My classes in this term**, a section taken by the signed-in student links to **Assignment scores for …**, even if it has no published meeting times. Teaching access alone does not show the link. The reader checks current learner ownership and active enrollment, loads only that section’s working scores, and never reads the student overview or transcript. Refreshing after a drop clears the scores. See [coursework from My timetable](academic-credit-history.md#open-coursework-from-my-timetable).

The separate [advising appointment calendar](academic-advising.md#advising-appointments-on-my-timetable) now appears beside class times for the signed-in student's own appointments across pursuits. It loads independently, including without a course term. Its dates and records do not enter the published-class overlap comparison or establish teaching/registration eligibility.

The timetable selects an owned academic term, preferring a current term, then the nearest future term, then the latest past term. Choose **Week** or **Month**, select a calendar date, and use **View timetable**, **Previous**, **Next** or **This week**. **Find another term** searches only terms attached to the signed-in person's registrations or current teaching assignments, with twenty-result pages. Term changes reset the displayed date to today when it belongs to the term, or to the term's start otherwise. Delayed responses cannot overwrite newer dates, terms or views.

Day cards show complete published-meeting counts and open daily details in pages of twenty. Physical and online meetings share the same view; physical locations retain the published room/building names. Times show the institutional timezone and UTC offsets, including clock changes and overnight continuations. The shared `CalendarPeriod` supplies civil week/month boundaries and grouping for staff booking calendars and personal timetables. The portal offers keyboard controls, labelled inputs/status/errors, visible focus and narrow-screen reflow across its three themes.

A class list distinguishes **Meeting times have not been published yet**, **Published without scheduled meetings**, and **Meeting times published**. These states explain a quiet calendar without exposing pending room requests. New approved booking times, cancellations and location changes reach the personal timetable through another reviewed meeting-plan publication. Course labels come from the retained course-publication projection; current catalog renames cannot substitute today's title. The plan supplies retained section labels and locations.

Access uses the signed-in account's canonical person/student relationship and current enrolled registrations, or its current section teaching assignment. Staff-created and self-service registrations share that enrollment source. Dropped, withdrawn and canceled registration statuses cease contributing learning access; reassignment removes the earlier instructor's current access. Administrator or scheduler permissions alone grant no access to another person's personal timetable. Each request checks the owner again and rechecks membership/assignment and publication references after reading. This is a current-membership view; retained publications and academic history keep their separate review workflows.

`PublishedSectionMeetingPlanReader` now supplies the same verified current head/pointer check to staff publication setup and personal timetable reads. It reads one self-contained protected journal head per selected class, with no stream replay or write locks. Personal responses contain class labels, role flags, scheduled instants and location labels; booking purposes/owners/IDs, publication reasons/actors, rosters, contact data and credentials are omitted. The reader remains internal; its calling services enforce their distinct authorization boundaries.

The read is bounded to fifty unique sections per selected term and five hundred meeting occurrences per requested period. Excess results produce an actionable error rather than partial totals. Owner/term queries start from indexed ownership and enrollment/teaching paths, with no institution-wide list on page load. Migration `20261115000013_AddSisPersonalTimetableIndexes` adds owner/person, person/student, student/term/status and instructor/term indexes. It adds no authoritative records, event types, event tables or historical conversions. The existing protected publication events remain unchanged. The configured MariaDB upgrade verified all four index definitions and preserved the existing foreign keys, profile/enrollment/facility records and twenty recorded events. Native owner-query checks returned no records for a fictional account. Index removal requires a reviewed replacement because InnoDB may use the new indexes to support existing foreign keys.

GET `/portal/api/timetable/context/` and POST `terms/` and `view/` under `/portal/api/timetable/` retain authenticated owner checks, private/no-store responses and debug suppression. Browser POST reads retain framework CSRF protection. The API accepts a term/date/view, and obtains the owner exclusively from the authenticated session. Drafts and results remain in page memory; no browser storage, scheduled jobs, reservation changes, conflict enforcement or notifications are added by viewing a timetable. Dated team teaching and additional resource types remain on the roadmap. Current student/faculty conflict policies and public campus-event publication have their separate workflows.


### Download a private class calendar

Before offering a download, the timetable checks that the displayed days meet at midnight in the institution’s time zone. An overnight class must appear on each day it overlaps with the correct continuation labels. A class ending at midnight belongs only to the preceding day. Missing or contradictory entries clear the private timetable and its download control.

In **My timetable**, select an owned **Academic term**, choose **Week** or **Month**, and load the dates. Under **Take your class timetable with you**, choose **Download class calendar (.ics)**. Save or import `my-timetable.ics` using your calendar application. The download rechecks the current published meetings for that entire period; the selected day, daily page and **Show overlapping meetings only** filter do not restrict it. Advising appointments remain a separate calendar and are not included. Meetings crossing the period boundary keep their full times and appear once.

Student registrations and current instructor assignments use the same owner-only source. A person who learns and teaches the same section receives each meeting once. Unpublished or explicitly unscheduled classes supply no invented times. Times and retained room/building labels come from the verified published plan; a working booking cancellation or reschedule reaches a fresh download only after another reviewed plan publication, as in the on-screen timetable.

The file contains private course/section labels, actual meeting times and locations. It omits names, emails, rosters, source identifiers, booking purposes, conferencing credentials, protected reasons and raw journal content. Opaque meeting identifiers remain stable across republication for this account, with the protected plan sequence and publication timestamp. UTC instants preserve overnight and daylight-saving times. The canonical link returns to the signed-in **My timetable** page; no account token or private subscription URL is created. The public-event feed's enable switch is independent of this private download.

Files use the shared [RFC 5545](https://www.rfc-editor.org/rfc/rfc5545.html) encoder with private classification and busy-time entries. That classification is descriptive metadata; the signed-in owner and CSRF-protected request enforce application access. Store the downloaded file securely. **Copies do not update or get recalled** after a drop, teaching reassignment or schedule revision. Check the live timetable and deliberately replace old imported copies when necessary. Import, duplicate handling and calendar sharing settings belong to the receiving application and require institution-selected client acceptance.

Preparation verifies membership and protected plan heads before rendering and again after the required `timetable.calendar_prepared` actor/term audit, inside one transaction. Failed audit, changed owner/membership/plan or source corruption withholds the file and rolls back preparation metadata. The audit records server preparation, not proof that a user saved or imported a file. No calendar artifact is retained on the server, and no academic/registration decision or notification is recorded. The existing fifty-section/five-hundred-meeting limits and a two-MiB output ceiling prevent partial downloads.

POST `/portal/api/timetable/export/` requires the revision from the reviewed timetable for the signed-in owner, term, dates and view. A changed membership or publication withholds the file. **Retry timetable view** reloads the same selection before another download. Access loss clears the private class view. The endpoint preserves private/no-store/debug/CSRF boundaries, and ordinary timetable JSON carries the revision without exposing the publication metadata behind it. The client permits one preparation at a time, bounds its request to fifteen seconds, cancels it when dates or views change or the page leaves, ignores detached results and releases temporary blob URLs. Calendar data and labels stay out of browser storage.

### Possible schedule overlaps

**My timetable** now includes a private advisory review of overlapping published meetings in the selected term and week/month. It uses the same captured, authorized timetable response. Current registrations or teaching assignments establish access; unpublished requests, another person's schedule and other terms are outside this comparison. This review helps a student or instructor discuss class times with the institution. Registration-blocking rules, travel-time allowances, shared-section exceptions and institutional override authority remain separate policy work.

The summary shows the complete number of overlapping meeting pairs, affected meetings and distinct classes. **Review possible overlaps** selects the first affected day and enables **Show overlapping meetings only**. Day cards keep their complete published-meeting counts and separately identify meetings with overlaps. The filter affects the daily display and stays visible while browsing another date, term or view.

Choose a meeting's **Review … overlaps** button to open its comparisons inline. Each comparison shows the other class, the person's learning/teaching role, the actual shared time and elapsed duration, and the retained location. Comparisons are paged twenty at a time and reuse only the existing response; opening, paging and closing them make no additional private request. **Back to meetings** restores keyboard focus to the selected meeting. Day changes and daily paging focus the daily heading; comparison paging focuses its heading. Changing the period clears the open comparison, and delayed responses cannot restore an earlier term's review.

Back-to-back times are allowed by the comparison's half-open intervals. Multiple physical/online patterns of the same section are not flagged against one another. Distinct sections sharing time are marked as possible overlaps, including a person learning in one and teaching another; the review does not infer an institutional prohibition. Absolute instants and published UTC offsets govern comparisons across daylight-saving changes. Overlaps are clipped to the selected period and actual civil days: an overnight meeting's Monday overlap does not mark its Tuesday continuation when that shared time has already ended. A pair spanning several days counts once in the period summary and on each day where it overlaps.

`TimetableOverlapReview` is a transient domain read model. It sorts the bounded meetings, stops comparisons once later starts reach the current end, and retains numeric per-meeting/per-day counts rather than a potentially large pair graph. The existing fifty-section/five-hundred-meeting bounds remain in place. The dense 500-meeting/50-section case retains all 122,500 cross-section pair counts; the UI still renders twenty daily meetings or comparisons at once. Owner, membership and publication-reference checks run again after deriving the review. No database migration, journal event, persistent warning, registration/reservation change or notification is introduced.

### Recover timetable reads, downloads and joining options

**My timetable** now recovers its class sources independently of the advising calendar. An initial context failure offers **Retry timetable context**; an initial or later period failure offers **Retry timetable view** for the exact submitted term, date and week/month. **Refresh timetable context** rechecks current owned term choices, including a later loss of all class relationships. Failed period reads clear the old displayed times and download eligibility. Retrying the same period restores the selected day, daily page and overlap inspection when those meetings remain present; changed or removed results are clamped to their current available pages.

**Find another term** retries its exact submitted search/cursor while preserving unsubmitted search edits and the loaded timetable. **Previous terms** and **More terms** follow the last completed search. The selected term stays available independently of search results. Twenty-row sources stop at fifty manual pages, after which a narrower search can continue. A newer submitted search may supersede a pending one; an earlier success/refusal or finalizer cannot replace the current search. Duplicate/malformed choices and repeated/cyclic cursors clear the class view rather than presenting partial private context.

Every class-period response must match the selected term, civil period and institutional timezone, with bounded unique class/meeting identities, complete daily references/counts and supported publication/role states. Private source refusals and malformed/mismatched responses clear class details, controls, queries and temporary downloads. Hidden, detached, replaced and exited views suppress late results and retained actions. The advising calendar keeps its separate source and recovery boundary. No class read adds a registration or academic decision.

A private class-calendar preparation belongs to one displayed source. A changed date, term, period or redrawn display aborts the obsolete client request; an old finalizer cannot unlock or overwrite a newer preparation. The existing fifteen-second timeout, complete-period export, two-MiB bound and temporary blob cleanup remain. A completed downloaded copy retains its original bytes after later registration or publication changes; it cannot be recalled from another calendar application.

**Online meeting** rechecks the exact current published occurrence. Temporary failures offer curated local guidance and another check of the same meeting. Joining replies, provider links and BigBlueButton launch forms stay bound to their source and rendered view, including same-term redraws. Retired links/forms cannot launch from a replaced view. Existing private server membership/provider checks, fixed provider URL forms and framework CSRF remain authoritative; this work enables no real provider account or synchronization.

The [connected timetable recovery evidence](student-browser-qualification.md#academic-timetable-read-export-and-joining-recovery-completion-bundle) starts with genuine billed registration against a published classroom schedule. It qualifies exact read/export retries and a private calendar whose preparation leaves academic/financial facts unchanged. A later genuine early drop removes the learner's current class access and reverses its charge; original registration replay preserves the drop and earlier calendar bytes. Another continuation holds an accepted period response while a later drop causes a current private 403; releasing the older response cannot refill the cleared timetable. A person with a separate current teaching assignment retains that independently verified capability. The isolated setup uses a real fictional room and a named institutional timezone, matching the publication rules. Protected writers, publication/receipt contracts, grants and schema are unchanged. Dated team teaching, further resources/policies, larger/native contention, provider/calendar-client acceptance, retention and institutional/manual qualification remain separate gates; Pell remains separate.

## Student self-registration setting

Use this setting to make future registrations **staff only** or re-open them for students. Save the section draft, publish the changed definition, then review and confirm its future offering amendment. In selection history, compare **Student self-registration** across the retained versions. Neither saving nor publishing changes which version is selected. An unselected draft is not permission to register under new terms.

In the [connected qualification](student-browser-qualification.md#future-self-registration-amendment-qualification), a student who already registered online keeps the original accepted offering, academic-credit reference and charge when staff-only registration is selected. After a separate early drop reverses the charge, only the registrar can start a new reviewed registration in that section. Selecting a later self-service version lets the student register again after a separate early drop. Both new attempts carry their own offering and charge. Retrying the first accepted operation does not change the newest attempt.

New section publications retain whether student self-registration is allowed. This setting appears with the reviewed offering details and shared registration readiness. After selecting an offering version, changing the working section's setting requires a new reviewed publication and future-registration amendment before further registrations. Final offering checks prevent an unpublished setting change from being accepted during confirmation. Existing enrollments keep their original section-publication references and charges.

Earlier publications that did not record the setting keep that fact absent. The nullable `sis_section_versions.web_registration` column preserves the distinction between unknown and explicitly disabled. Earlier offerings retain their existing current-setup behavior until a new publication records the setting; no historical value is inferred from today's row. This uses the current section definition, not another numbered model. See [registration windows and limits](registration-history.md#publish-registration-windows-and-course-limits) for the connected term-policy workflow.

## Minimum enrollment targets

A section can have an optional **Minimum enrollment target**, entered when offering/editing the section or preparing an offering plan. Targets may also be retained in reusable offering templates. Use zero or leave the field blank for no target; a positive target cannot exceed section capacity. This is the institution's advisory planning threshold, not a prerequisite, waitlist, registration hold, cancellation instruction or billing rule. A section can be published and accept its first student before its target is met.

New section publications explicitly retain the reviewed target; zero means no target. A known published target belongs to that offering version. Change the working target, publish the reviewed offering and select its future-registration amendment before further registrations use the changed offering. Already accepted enrollments/credits keep their original offering references and charges. Earlier publications without a target retain that fact as unknown. Their missing targets are not filled from today's setup, and the existing untracked-definition boundary remains explicit.

Open **Academic catalog → Course offerings → Enrollment targets**, or the **Enrollment targets** shortcut in Registration. Choose a term, search and review sections below target, at target, without a target or across the full scope. Inactive sections are excluded unless requested. The table compares current enrollment/capacity and working targets with the selected offering's retained target; changed drafts and unknown earlier targets are distinct. Open a section to edit or review publication, then return to the same term/search scope. The live review uses fifty-row cursor pages and never loads a student list.

Counts include current `A`/`N` registrations. Dropped, withdrawn and voided rows do not occupy seats in this review; early-drop rows that were removed likewise do not count. Counts describe current registration projections, not attendance, payment, student activity or a historical headcount at an earlier date. They may change as registrations change. The worklist is an advisory read: it creates no academic event, charge, cancellation or access grant. Catalog or registration duty is required, with current authority checked again after the read. Source publications continue to be verified by the existing selected-record commands rather than replaying history for every list row.

### Enrollment reporting

The **Sections, teaching & enrollment counts** source in Report Studio now offers current minimum target, active enrollment count, below-target status and selected offering target. The academic-credit source separately offers **Accepted offering enrollment target**, using the original enrollment's retained offering reference. Later target changes therefore do not relabel earlier student facts. Missing earlier published values remain blank.

Active counts include sections with zero registrations without joining student records. A report person with catalog/reporting duty can use these section-level fields without acquiring student-record access. Student names, enrollment references and other private fields retain their separate permission checks. For the legacy “less than 12” example, filter **Active enrollment count → less than → 12**; the threshold is freely configurable and does not require a target to have been configured. Add **Active section** and term conditions when appropriate.

**Below current enrollment target** is blank when no positive target is configured, true below target and false once met. Numeric/Boolean conditions preserve those distinctions. Section counts, capacities and targets may be totaled at section grain; the server rejects Sum/Average through joins that would repeat sections. Use matching-record conditions or explicitly choose one related row before such totals. Ordinary per-enrollment detail remains a different grain. Saved dynamic/static reports, shares and private exports reuse the existing reporting workflow.

The worklist and reports share the same prepared SQL count using the existing section/status index; no additional count table, journal, queue or per-row publication replay is introduced. Migration `20261120000004_AddSisSectionEnrollmentTargets` adds nullable columns to current sections and retained offering projections, without backfilling earlier facts. SQLite integration and compiler checks cover the five supported database dialects; live engine/load qualification remains separate. The configured MariaDB upgrade preserved all existing protected events and stream/operation checksums.


## Meeting plan guide

The shared [captured-review guides](workspace-guides.md) explain next steps from the current response and focus existing details without fetching records or changing decisions. Refresh the review after records change.

## Weekly teaching contact hours

Open **Academic catalog → Sections → section → Contact hours**. Enter **Weekly instructional minutes** for a typical teaching week, then **Save working contact time**. Blank means unknown; zero is an explicit known value. The current calculation displays instructional minutes, the minutes-per-contact-hour divisor, rounding, calculated weekly contact hours and institutional-policy/default provenance. This is a section-owned draft component, separate from course academic credits and employee timesheet intervals.

The [institutional time and contact policy](human-resources.md#institutional-time-review-and-teaching-contact-policy) defaults to 50 instructional minutes per contact hour, rounded half up to the nearest thousandth. Institutions can change the divisor and rounding. Arithmetic uses integers; for example, 150 instructional minutes produces 3.000 weekly contact hours under the fallback, or 2.500 under a sixty-minute institution policy. No academic credits, weeks-per-term, meeting pattern, preparation time, pay rate or faculty allocation is inferred.

Review and publish **Published section details** to retain the contact calculation in the existing section-definition event and projection. Each new publication captures either an explicit unknown value or the actual minutes, conversion/rounding, result and policy reference. Earlier publications without this field remain unrecorded; they do not gain an invented zero or fifty-minute policy. Draft edits and later institutional publications do not rewrite an earlier offering. Current planning for an already selected offering preserves its captured contact calculation; deliberately republish/select/amend the offering to change prospective published meaning.

The selected offering and current draft appear separately in the contact editor. Assigned instructors can open **My teaching → section → Section contact hours** as a read-only view; HR can inspect section contact information, while saving working minutes still requires catalog maintenance. Names, student rosters and compensation are not part of this reader. Publication confirmation rechecks the contact source/policy after required audit, so a concurrent policy/draft change cannot be accepted silently. Optimistic draft revisions, current authorization, private/no-store responses and framework CSRF apply.

The additive nullable projection leaves earlier retained definitions unchanged. Historical contact calculations remain part of the single protected section-publication journal. This does not add contact hours to earned-credit/GPA/load totals, determine payroll, infer a typical week from exceptions/cancellations, or allocate work across a teaching team. Those policies require their own explicit contracts.

### Recover section contact time and current calculations

The active private contact editor preserves raw weekly instructional minutes, including leading zeros and an empty field. Blank means unknown; zero is an explicit quantity. **Compare current contact time** reads saved minutes, the current conversion and the selected offering separately. **Retry contact-time read** retries that read locally. **Return to contact-time draft** retains the unfinished input. **Use current source and keep my contact-time draft** explicitly adopts the current version without replacing the input; **Replace contact-time draft with current settings** deliberately replaces it.

A refused save requires that comparison before another save or publication review. An interrupted ordinary draft save is marked **unknown**: current settings do not prove whether the earlier write was accepted, and the editor does not manufacture an acceptance receipt or blindly repeat the write. A valid successful save acknowledgement is different: the editor reads the current calculation separately. If that follow-up read fails, it preserves **The save was acknowledged** and offers a read retry without resubmitting the write. A later saved value is compared with the retained instruction before staff choose which draft to keep. These acknowledgements are not permanent operation receipts.

A verified saved draft can open **Review offering publication**. Returning from that workflow freshly reads contact settings. Publication, selection and future amendments keep their existing independent confirmations; working minutes alone do not replace an earlier student's accepted offering or alter credits, grades, fees, pay or meeting times. Current conversions may follow a later institutional policy, while selected/earlier publications retain their own calculation and policy reference.

Native close, section return and workspace navigation are blocked while a save is in flight. Once that request ends, ordinary draft recovery may be compared or deliberately left. Source and follow-up reads validate minutes, versions, exact arithmetic, policy provenance and selected-history distinctions. Earlier unrecorded contact information, recorded unknown values and explicit zero remain distinct. Denied or malformed reads/acknowledgements clear private details; retired replies and reattached forms cannot restore or submit an earlier draft. Sign-in expiry follows the workspace login redirect. Inputs stay out of browser storage, and recovery messages withhold upstream details.

Assigned instructors use the existing **My teaching → section → Section contact hours** reader. It provides independent read retry/refresh and contains no save or publication controls. An instructor role with workspace entry still needs catalog authority to write; an account-level dashboard grant alone cannot establish an institutional workspace role. The [connected contact-time qualification](student-browser-qualification.md#section-contact-time-and-offering-recovery-completion-bundle) covers genuine future publications, retained enrollment references, instructor write refusal, acknowledgements with unavailable reads, stale drafts and catalog-duty loss. Broader institutional contact/teaching rules, dated team teaching, long/native histories and contention, retention and independent institutional/manual acceptance remain open.

## Eligible programs for a section

Open **Academic catalog → Sections → a section → Eligible programs**. Search the paged program list and select up to twenty eligible programs. An explicit empty list allows all programs; the separate campus rule below can still apply. Save the working draft, then **publish and select the offering** (or review an offering amendment when the section already has student records). Saving a draft alone does not change an accepted registration or authorize unpublished rules for new registration.

Eligibility compares the student's verified active receiving **program pursuit** with the retained program identities. It does not infer the program from its code, use an unrelated pursuit, or assume that choosing a major changes the program. A broad `ARTS.UG` program can therefore be eligible regardless of which permitted major its student selects. Graduate-course approvals remain a separate institutional rule; they do not override this list.

The active private drawer retains selections across searches, source comparisons and search-page retries, uses a saved revision to prevent stale replacement, supports deliberate clearing, and offers **Back to record**. Leaving this workflow clears the private draft; a fresh opening reads saved settings. Labels describe the current program catalog; the published policy preserves program identities. Earlier section publications without this field continue to say that program eligibility was not recorded; their original events and projections are not rewritten into an invented historical rule.

Student, staff, group and schedule registration share the same eligibility check. A changed draft requires a matching new selected publication before it can govern a new registration. Original accepted receipts and previously retained academic facts keep their original result.


### Recover unfinished program and campus eligibility drafts

**Compare current eligibility settings** reads the saved policy separately from your unfinished selected programs and campus checkbox. An unavailable source offers **Retry eligibility source read**. **Return to eligibility draft** retains the selections, checkbox, raw search and selected search page. **Use current source and keep my eligibility draft** explicitly adopts the current revision while retaining those choices; **Replace eligibility draft with current settings** explicitly replaces them. Neither action publishes a policy or reinterprets accepted student records.

A refused or interrupted save requires that comparison before another save or publication review. An interrupted ordinary draft save is marked **unknown**: a current read does not prove that the earlier write was accepted, and the editor does not invent an original-save receipt or blindly repeat the write. That requirement remains visible while editing, including when a separate selection-limit error is shown. A known successful save validates the exact program identities, campus choice and revision. **Review offering publication** is available only when the local draft matches verified saved settings. Publication, selection and future amendments retain their existing separate review/confirmation steps.

Program search keeps raw input separately from the trimmed submitted query. **Retry program search** repeats the failed query and cursor; it does not silently restart on page one or substitute later text. Selections persist across pages and source comparisons, up to twenty distinct programs. Previous-page navigation restores the selected checks. A superseding search retires earlier replies, and continuation stops after fifty pages until a new search begins. Renamed labels describe the current catalog; the policy still binds program identities. Removing the final program explicitly leaves **All programs**, while the separate campus checkbox retains its own value.

Each draft read and save response must identify the selected section. Program search must also identify the submitted search and cursor, including when there are no results.

Native close, record return, search and mutation controls are locked while a save is in flight. Once that request ends, an unknown ordinary draft may be compared or deliberately left. Denied or malformed source/search/save bindings clear private details. Retired replies and reattached controls cannot restore or save an earlier draft. Sign-in expiry follows the existing login redirect. Drafts and search state stay in private page memory and out of browser storage; recovery messages withhold upstream details.

The [connected eligibility-recovery qualification](student-browser-qualification.md#section-program-and-campus-eligibility-recovery-completion-bundle) covers actual later drafts, future-only offering amendments, retained earlier registration receipts, missing-cohort campus blocking and current catalog-duty loss. Broader institutional program/site rules, cohort conversion, long/native histories and contention, retention and independent institutional/manual acceptance remain open.

## Require the assigned program cohort to include the section campus

In **Sections → a section → Eligible programs**, enable **Require program cohort to include the section campus** when that offering should be available only at a campus included in a student's assigned published program cohort. The setting starts off. It works independently of the eligible-program list: an empty program list allows any program that satisfies the enabled campus rule and the other registration checks.

1. Assign the section's campus in **Section classifications**.
2. Save the campus rule in **Eligible programs**.
3. Review, publish and select the offering, or complete its reviewed amendment. A required rule cannot be published without a section campus. A draft that differs from the selected offering requires a matching publication before new registration.
4. Assign the student's verified published program cohort through the ordinary program/cohort workflow. The program publication must include the section campus as its primary campus or an additional offering site.

For example, an assigned `ARTS.UG` cohort published with Main as its primary campus and East as an additional site satisfies the rule for either Main or East sections. A later draft or a newer program publication containing West does not make that student eligible at West. The student must be deliberately moved to the appropriate published cohort. Changing a major alone does not change this program-level rule.

The comparison uses retained campus identities, so renaming a campus does not change membership. It does not assign the student's personal attendance location, require a room, or infer a campus from a program code. Graduate-course approvals and waitlist priority do not waive this rule.

A verified positive match in either retained location field qualifies. If no match exists and the earlier cohort lacks historical location information, registration is blocked with a review message; missing facts are not treated as a complete empty list. A missing or unverifiable assigned cohort likewise requires review. With the rule off, these campus checks add no restriction. Earlier section publications continue to show that their campus eligibility choice was not recorded.

Staff and owner registration reviews display the same concise readiness result. Individual, group, schedule, section-change and waitlist registration use the shared gate. A changed cohort, even another publication with the same campus, invalidates a pending confirmation. Accepted decisions retain exact program-cohort, section-publication and campus references in protected enrollment evidence. Later drafts, cohort assignments and reference edits do not reinterpret an accepted enrollment or its original retry. Supported late-withdrawal reinstatement is a fresh eligibility decision: it retains the freshly reviewed cohort while preserving the original attempt, offering and billing lineage.

The drawer preserves an unsaved checkbox in page memory through searches and failed saves; saving requires its current revision and catalog authority. No private draft or evidence is stored in browser storage. This workflow adds no report or automatic institution-wide location policy.


## Restore retained section publications and offering selection

Inspect by the original section ULID.

~~~sh
php codex sis:projections:section-offering --section=SECTION_ULID --json
~~~

The command verifies the section's protected course binding, publication and offering-selection streams, their operation receipts, and the bound course publication. It restores the course-version route, retained section versions and their classifications, and the recorded offering-selection pointer together. A later publication does not replace an earlier selection. Existing enrollment bindings, academic credit, bookings and charges retain their original facts.

For `needs_reconciliation`, preserve a matched backup, drain writers, and repeat with `--apply` during maintenance. Reinspect for `ready` and verify both the latest publication and the selected offering in the authorized catalog view. A competing section or publication position requires source investigation. If a course source or operation receipt fails verification, use the [emergency recovery procedure](emergency-history-recovery.md).

Isolated PostgreSQL passed three related recovery tests with 35 assertions. The section case restored both retained publications, their classification rows and the earlier offering selection. It also confirmed refusal when an original publication receipt was missing and verified that enrollment records were unchanged by repair.


If the bound course projection is also damaged, [restore the course publication views](course-publication.md#restore-retained-course-versions-and-published-reporting-text) before running section recovery.
