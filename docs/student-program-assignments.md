# Student-program assignments and changes

Use **Change program** for the usual registrar change from the current pursuit to a new one. The additional-assignment tools remain available for exceptional cases. Assignments begin their history at actual creation; initial matriculation, later status decisions and program-change closure use the same assignment-status stream. Older untracked assignments remain explicit observations rather than invented creation events.

## Change program

Use **Students → the student → Student programs → Change program** for the usual change from one program to another. Choose the new program and its entry term, record the reason, review both programs and the derived new cohort, then confirm once. Revising the review preserves the entered form values.

Confirmation creates the new pursuit/cohort, makes it the current primary pursuit, and closes the former pursuit in one transaction. It records a distinct `StudentProgramWasReplaced` decision in the existing program-status stream, linked to the new pursuit, alongside the assignment and primary-selection decisions in the same protected journal. The status history labels it **Program change**. It does not record institutional withdrawal or graduation, deactivate the student, drop existing enrollments, alter bills, rewrite the original institutional entry term or move earlier coursework/requirements.

Earlier work remains owned by the former pursuit. After confirmation, authorized registrars can choose **Review earlier coursework** to open [Work attribution & reuse](academic-input-verification.md#registrar-review) directly for the new pursuit, or **Back to student**. The workbench supports selecting up to 20 records across pages and approving them together with one reason and confirmation. It does not require a degree-requirements publication or assignment first. Both `sis:academic-work:scope` and `sis:student:read` are required; the program change itself grants no automatic cross-pursuit reuse. Choose the new pursuit's published degree requirements through the existing requirements review; a current program or cohort change does not silently replace retained curriculum selections.

The review is staff-bound, expires after 20 minutes, and checks the original pursuit/status, primary-selection version and reviewed new-program context again on confirmation. Required assignment initialization, all decisions/projections and the audit either commit together or roll back together. A repeated accepted confirmation returns its original result after later program changes without reopening the former pursuit or changing the current selection.

A combined dual-degree program, majors/minors and specializations can be organized within one pursuit; an additional independent pursuit is not required merely to describe those components. The existing additional-assignment and status tools remain available for exceptional administrative cases. [Major/minor curriculum roles and per-type limits](program-publication.md#majors-minors-and-curriculum-component-types) now use the shared component-selection and requirements workflow; a component is not another awarded degree.

## Recover a program decision

Additional assignments and program changes share the same confirmation recovery controls. While confirmation is pending, **Revise assignment** or **Revise program change** is disabled. A lost or unreadable result retains the original reviewed proof and offers **Retry original academic decision**; revising cannot turn that proof into another decision. A definite changed/invalid result disables confirmation and requires revision and a new review.

Revision opens a fresh private record read before restoring the supported program, entry-term and reason draft. The old confirmation becomes inactive immediately. Editing a pending review also invalidates its reply. Lost access clears private decision details with a focused status; closing or replacing the task suppresses late reads, reviews and accepted replies rather than reopening a completed task.

The [connected transition bundle](student-browser-qualification.md#program-change-coursework-reuse-and-registration-bundle) follows actual program replacement into a separate grouped earlier-work approval and owner registration. Changing the primary pursuit never grants reuse, moves original work or changes an existing charge. Earlier-work approvals and their later revocations remain separate protected decisions; a revoked prerequisite approval invalidates an unaccepted registration review. Curriculum selection, backdated corrections and completed-degree receiving transfers retain their separate workflows.

Assignment confirmation rechecks the retained program, entry term, cohort binding and original receipt after audit. Program replacement also verifies the new assignment, primary selection and original pursuit closure together. If the confirmed context or protected proof changes, the new operation rolls back. An exact retry preserves later changes.

## Staff workflow

Open **Students → a student → Assign an additional program**. Select the academic program and its entry term, enter a reason, then choose **Review program assignment**. The review shows the program, entry term and cohort derived from the academic year linked to that term. There is no separate catalog-year field to enter.

If an applicable published curriculum revision exists, the review identifies it. If one must be created by the existing cohort setup workflow, the review says it will be created on confirmation. Merely reviewing does not create a curriculum, assignment, cohort binding or event. **Revise assignment** preserves your entered choices and reason.

If the entry term is not linked to an academic year, the review clearly says that calendar setup needs attention. Staff can confirm an assignment without a cohort and review its calendar setup separately. etsis does not guess a year from overlapping dates or silently invent curriculum requirements. Degree-audit requirements are selected through their own reviewed workflow.

**Confirm program assignment** creates an active additional assignment. The student's primary program, original institutional entry term, existing assignments, earned credits and posted charges remain connected to their existing records. Use **Make primary** separately if appropriate. This action takes effect on confirmation; it does not establish a backdated program start or record graduation or withdrawal.

An existing active assignment to the same program blocks another one. A closed assignment with the same program and entry term must be reviewed for reopening instead of recreated. Reviews expire after 20 minutes and must be repeated if they cross into another institutional date or if the relevant student, program labels, term/cohort mapping or curriculum proposal changes.

## Creation and later history

**StudentProgramWasAssigned** is the first event for a genuinely new additional assignment. It retains its identity, student/program/entry-term references, starting status, program and term labels, and the cohort/curriculum reference actually assigned, when one is available. The protected context retains the trusted actor, entered reason, operation identity and actual confirmation time.

**Program status history** distinguishes **Program assigned** from an observation of an older record. New assignments retain their creation context through later closure or reopening. The history shows the original program/term/cohort information as assigned even if today's labels or cohort assignment later change. It excludes protected reasons, actor details and raw event envelopes. Earlier untracked assignments still show **Observed current assignment**, with earlier history explicitly unknown.

If Biology is added and later closed, resending the original add confirmation does not add another Biology assignment or reopen it. etsis recognizes the completed request and returns its earlier creation result while the current assignment stays closed. The workspace reloads the current record after confirmation.

The student record, primary-program history, program-status history and transcript preparation can resolve a recorded primary pursuit after it closes. These reads use its exact recorded assignment; they do not require an active pursuit or grant registration eligibility. The workspace labels the closed pursuit and omits actions that require it to be active. Older untracked records can use one unambiguous closed assignment when there is no active assignment to the primary program; multiple closed candidates need review rather than an inferred latest choice. Reading never creates an observation event or reopens a pursuit. This does not implement graduation or institutional-withdrawal decisions.

## Review a cohort change

The original cohort is still derived automatically from a program's entry term. For an exceptional registrar correction or approved curriculum change, open **Students → the student → Student programs → More → Matriculation cohort → Review cohort change**. Choose an explicitly published curriculum for that same program and enter a reason. The paged choices show academic year, revision and retained program title. Selected choices and the reason survive paging, **Revise change** and **Refresh cohort**. There is no separate catalog-year setup form or automatically applied change when a new academic year is published.

**Review change** shows the old and proposed cohort. **Confirm change** binds that exact decision to the reviewing staff member for twenty minutes. Confirmation rechecks current registrar authority after student/program locks and verifies the pursuit, current binding, selected program publication, reason and review age. A closed pursuit retains its cohort/history but cannot receive a new change. A repeated accepted confirmation returns its original result after later changes, expiry or closure without restoring its old selection.

`StudentCohortWasChanged` joins the existing per-pursuit `student_program_status` stream and checkpoint in the canonical journal. It retains the previous/current catalog identities and labels, the prior binding revision and whether earlier cohort history is unknown. Creation, status and cohort decisions share one expected-version sequence; no additional aggregate, event table, checkpoint table or migration is introduced. The binding, protected event, encrypted retry receipt and required audit commit together. Lost authority, expiry, stale context or a failed audit rolls back the whole change.

An older untracked pursuit is observed only when a genuine change is accepted. Earlier encrypted cohort receipts remain untouched; they are not converted into inferred historical events. **Cohort history** loads on demand and presents recorded decisions with their retained before/after labels. Its frozen pages cover up to ten underlying pursuit decisions, so a page can contain fewer cohort changes. **Earlier receipts** is a separate bounded view of original receipts, with an explicit warning that their calendar labels come from current reference data. Neither view exposes protected reasons, actors or raw events.

Selected degree requirements and specialization choices/bindings stay retained and show their existing cohort-change review warning. Coursework, grades, earned credits, financial facts, original program-entry dates and student activity stay attached to their original records. The shared pursuit reader now verifies a recorded cohort projection before supplying transcript, degree-requirement or specialization context. A later accepted cohort change requires fresh transcript preparation; an original protected document remains readable and unchanged. Broader historical reconciliation and graduation decisions remain separate work.

### Recover a cohort decision and its evidence

Completed December 7, 2026 for the selected [cohort recovery bundle](student-browser-qualification.md#matriculation-cohort-decision-and-evidence-recovery-completion-bundle). **Retry cohort source** repeats an unavailable current read locally. Published-curriculum pages retain the accepted position and the exact selected publication/reason across failed reads, paging, history visits and **Revise change**. Revision or a definite review/confirmation refusal requires **Refresh cohort** before another review. A failed refresh keeps the draft available through **Resume cohort draft**. Refreshing never chooses a different publication automatically; an already-current selection receives an explanation, and a closed pursuit keeps its draft/history without requesting active-only choices.

The picker checks the requested page and verifies the cursor and next published curriculum for the same program. A changed publication label stops the read. Earlier curricula without a recorded publication continue to use their retained catalog records.

Unknown confirmation results freeze the original catalog, binding version, raw reason, operation identity and protected proof. **Retry original request** repeats that exact command while editing, revision and exits remain locked. After acceptance, **Accepted cohort decision** stays separate from **Current matriculation cohort**. A failed current-source read preserves the acknowledgement and retries only that read. Returning from history rereads current source, so an earlier accepted cohort can remain visible beside a later genuine cohort without restoring the earlier selection. An honestly absent opening cohort remains absent until a genuine reviewed decision is accepted.

**Cohort history** maintains independent accepted positions for protected decisions and earlier receipts. Each has previous/next, refresh, exact failed-request retry and deliberate first-page discovery. A request carries only its own cursor, so a retry does not change when the other collection advances concurrently. Returning to the draft retains both page positions. Protected continuations retain their original cutoff; a page covers ten underlying pursuit decisions and can contain no cohort changes. Receipt pages cover fifty original rows before excluding modern protected receipts, so an empty page can still have a continuation. They remain separate original records with the existing current-reference-label warning, never inferred events. Each browse stops at fifty pages.

Student/assignment/program identifiers and current binding/shared-stream versions verify private source, choice, review, receipt and history responses. Earlier receipt revisions are returned consistently as integers across drivers. Current authority/CSRF, no-store responses and debug suppression remain in force. Denial clears private proof/drafts and the parent privacy context; closed or superseded tasks cannot restore them. Reasons and tokens stay in memory, outside browser storage. The shared task navigation keeps one return control at each depth.

The selected evidence includes real publication references, actual cohort changes, a later billed enrollment, exact original retries, unavailable accepted-source reads, independently retried sparse/frozen pages and actual duty loss while an earlier source reply is held. Requirements, specialization decisions, academic work, original entry dates and financial facts retain their separate histories. No migration, protected proof/event format, journal/checkpoint change, production grant or inferred history is introduced. Institutional policy/retention, backdated program intervals, wider native histories/contention/rebuilds and independent manual acceptance remain open. Other unfinished student workflows stay ahead of Pell and peripheral extensions.

## Authorization, storage and checks

Assignment review and confirmation require `sis:registration:manage`; student ownership and `sis:student:read` alone do not grant creation authority. The command locks the student, term and program before reading the decision context and rechecks the staff actor's permission after waiting for those locks. Existing activity, primary-selection and program-status histories are verified where used. Browser mutations retain CSRF protection, private/no-store responses and suppressed debug collection. Review tokens stay in browser memory, with authenticated encryption and student/actor/purpose binding.

The assignment, derived curriculum if needed, cohort binding, creation event, checkpoint, operation receipt and required audit commit together. A failed audit or a cohort result that differs from the reviewed proposal rolls back the whole operation. The existing program-status checkpoint supports the creation event without a database schema change. All authoritative events continue to use `sis_history_events`; existing events, receipts and older observation schemas remain unchanged. No working database was migrated during this work.

Fictional integration checks cover write-free previews, existing and newly created curriculum references, explicitly unlinked terms, replay from creation, primary selection, closure and exact retries, duplicate and stale reviews, changed calendar/curriculum setup, ownership and permission rechecks, protected reasons, invalid event shapes and complete rollback. The workspace browser check covers review, revision, confirmation and history with keyboard/focus, accessibility and narrow-screen checks.

Complete admissions/lifecycle/standing decisions, backdated program corrections and operational projection rebuild/swap tooling remain later stages. An initial cohort snapshot records what was assigned at creation; later cohort corrections append to the same pursuit stream without rewriting that event.

## Specialization choices within a pursuit

For a broad program such as Undergraduate Arts leading to a BA, these choices can represent an English major and an optional History minor. See the [worked setup for one required major plus an optional minor](program-publication.md#example-a-broad-ba-program-with-one-major-and-an-optional-minor), including the overall maximum of two, type-specific limits and separate requirements assignments. Current screens may still call all these components “specializations.” Component cards also show the [responsible department and school/college](program-publication.md#departments-and-curriculum-ownership) retained by the selected program publication; current reference edits do not relabel the student's choices.

Open **Students → a student → Student programs → Specializations** for the relevant program assignment. This workflow uses the exact [program publication](program-publication.md#program-specialization-setup) retained by that pursuit's matriculation cohort, including its offered choices, required count and maximum. Today's active flags, names and institutional policy do not replace those facts. Offering new choices for a later cohort does not add them to earlier students automatically.

A linked concentration, track or specialization requires the exact major retained in this pursuit's program publication. Cards identify that major. Select both; removing only the major keeps the child checked and blocks review until you reselect its major or deliberately remove the child. Choosing a different major does not satisfy the relationship. Both choices count toward the overall maximum, and the ordinary type limits also apply. This uses [required-major setup and publication](program-publication.md#required-major-relationships), preserves earlier unknown relationships and never consults today's draft to reinterpret a recorded selection.

Search by code/title and select choices with checkboxes. Pages contain at most twenty choices; searches and page changes preserve checked choices. Descriptions expand on demand. Enter a reason, choose **Review specialization selection**, inspect **Before** and **After**, then confirm. **Revise selection** preserves entered choices and reason. A rejected review offers revision with those fields retained; refresh source before reviewing again. The default published minimum is zero (optional), while each program publication determines its required and maximum counts. An empty selection deliberately records removal when that publication permits it; it does not delete history. Duplicate/foreign choices, counts outside the retained limits and unchanged selections are rejected.

Selection changes take effect when confirmed. The encrypted review binds the staff actor, student, pursuit, retained program revision, cohort-binding revision, status history, current selection position, reason and twenty-minute expiry. Confirmation rechecks current authority after the student lock and replay and checks expiry again before writing. Two competing reviews cannot overwrite each other. If staff resend an accepted confirmation, etSIS returns its original receipt without restoring old choices, even after later selections, expiry or pursuit closure.

A closed pursuit remains readable but cannot receive a new selection. A cohort change preserves its previous selection and shows a warning; staff must deliberately review a new selection against the changed cohort. Even a cohort change subsequently reversed invalidates a pending review because the binding revision changed. An earlier unversioned cohort has no inferred offered choices and requires review of its cohort/publication setup. Missing or inconsistent recorded publication evidence stops the workflow.

Reads/history require `sis:student:read`; changes additionally require the existing independent `sis:degree-audit:assign` permission. Catalog management and student ownership alone grant neither. Student self-service specialization changes are not exposed yet. Browser mutations preserve framework CSRF, private/no-store responses and debug suppression; no student data or review token enters browser storage.

**Specialization history** shows the originally selected program labels, choices, cohort revision and effective/recorded times in frozen ten-decision pages. It excludes actors, protected reasons and raw event envelopes. Each decision retains references to the exact program publication, rather than copying editable specialization definitions into student events. The per-pursuit specialization stream uses the same protected `sis_history_events` journal, expected versions, predecessor decisions and operation receipts as other academic decisions. Choice events (`StudentSpecializationsWereSelected`) and requirement assignments (`StudentSpecializationRequirementsWereAssigned`) share that stream and its ordering. Each event, current projections and required metadata audit commit or roll back together. Replay verifies the projection and uses one shared request budget across status, selection, program and explicitly inspected requirements streams (at most 400 pages/2,000 events); it performs no external effects.

`20261113000003_CreateSisStudentSpecializations` adds one ULID-keyed, reconstructible `sis_student_specializations` read model, scoped to the pursuit and student, with references to the retained program/year. It adds no event table or permission grants and creates no selections from existing rows. The configured application database was inspected before migration; the additive migration was applied with before/after comparisons verifying that existing academic history, student/cohort records, specialization setup and access grants were unchanged. The schema compiles for the framework's five supported dialects; SQLite tests and the local MariaDB migration are execution checks, not certification of every driver.

Specialization choices record academic intent. Staff can [compose, publish and independently test specialization requirements](degree-audit-builder.md#specialization-requirements), then assign an exact publication using the workflow below. These decisions do not allocate courses, change earned credits/GPA, confer an award or post charges. Combined degree/specialization sharing, exclusions and degree-progress evaluation remain subsequent work. Fictional checks cover retained labels/limits, required/empty choices, cohort changes, stale/expired/wrong-actor reviews, permission rechecks, closed pursuits, original retries, unknown earlier cohorts, projection corruption, protected history, frozen pages, replay bounds and audit rollback. Provider/router checks include CSRF and private responses; browser checks include keyboard use, preserved checkbox drafts, paging/search, narrow-screen accessibility and literal text rendering.

### Recover specialization selections and history

Completed December 7, 2026 for the selected [specialization recovery bundle](student-browser-qualification.md#specialization-selection-and-history-recovery-completion-bundle). **Retry specialization source** repeats an unavailable read locally. The exact checkbox draft, raw search, choice page and reason survive source failure, **Revise selection** and history visits. Revision or a definite review/confirmation refusal requires **Refresh specialization source** before another review. A failed refresh keeps **Resume selection draft** available with review disabled until fresh context is obtained. A changed cohort retains the draft; unavailable identities require **Remove unavailable draft choices** or deliberate replacement, never automatic substitution.

The editor retains overall/type limits, required-major relationships, incompatible choices, historically unknown fields and explicitly unassigned departments. Empty optional selection remains a deliberate recorded removal. Closed pursuits or reduced assignment authority are read-only; requirements and historical selections keep their existing read boundaries. Recorded-selection requirement links start the separate requirements workflow; returning reloads current selection source. Requirements assignment and independent progress reads have their own [recovery workflow](#recover-specialization-requirements-and-progress) below.

If confirmation is uncertain, the original sealed proof stays in memory. **Retry original request** sends exactly that token, with editing, revision and exits locked until its result is resolved. After acceptance, **Accepted specialization selection** shows the reviewed choices under their matching original receipt, while **Current specialization selection** reads current choices independently. A failed current-source read retains the acknowledgement and retries only that read. Returning from history rereads current source; a later genuine empty removal remains current without restoring earlier choices. **Start another selection** deliberately starts fresh work.

History retains the exact accepted cursor on returns and retries the requested failed page while keeping earlier evidence visible. Ten-decision continuations retain their original cutoff. Each response must match the requested cursor, cutoff and consecutive decision positions. **First specialization history page** starts current discovery. Choice decisions and requirements assignments remain distinct in their shared timeline, with retained labels and genuine effective/recording times, including unknown effective times. Browsing stops at fifty pages. Protected reasons, actors and raw envelopes are excluded. Report-originated reads retain **Back to report** for refreshed results, including a denied read; dismissed requests cannot reopen the drawer.

Minimal student/person/pursuit/original-operation and current-version metadata verifies source, preview, receipt and history presentation. Current student-read and independent degree-assignment authority, framework CSRF, no-store responses and debug suppression remain enforced. Denial clears unfinished private work and its parent privacy context; closed, superseded or reattached controls cannot revive it. Reasons/proofs stay outside browser storage. No migration, proof/event format, permanent receipt, journal/checkpoint change or historical backfill is introduced. Institutional policy/retention, broader native histories/contention/reconstruction and independent manual acceptance remain open. Other unfinished student workflows remain the priority; Pell and peripheral extensions stay separate.

### Assign published specialization requirements

From a recorded choice, choose **Requirements for … → Choose a requirements publication**. The chooser pages through published versions, showing which match this pursuit's exact retained program revision. A matching specialization name or academic year alone is insufficient: the specialization, program, academic year and program publication must all agree. Other revisions remain visible with an explanation and cannot be assigned. If none are published, a catalog author must first publish the matching requirements.

Enter a reason, choose **Review publication …**, inspect the previous and proposed versions, then **Confirm requirements assignment** within twenty minutes. **Inspect reviewed requirements** opens the existing full-width requirements preview; returning preserves the same review. **Revise requirements assignment** preserves the entered reason. A rejected review keeps the reason available for correction. **Inspect assigned requirements** resolves the exact retained publication, groups and program definition. Later publications never replace the assigned version.

Unchanged choices keep their assigned publications when other choices are added or removed within the same cohort binding. Removing a choice removes its current requirements binding, while preserving the original event. Adding that choice again requires a fresh requirements assignment; it does not silently restore the earlier one. A cohort change leaves earlier requirements inspectable with a warning. Staff must review the specialization choices against the new cohort before assigning new requirements; that choice review clears the old bindings. Changing the cohort and changing it back still requires fresh reviews.

Reads and inspection require `sis:student:read`. The chooser, review and confirmation additionally require `sis:degree-audit:assign`; catalog-management permission is unnecessary for these student decisions. Closed pursuits remain readable. Actor/authority, pursuit ownership, cohort revision and stream position are checked again after waiting/replay. A repeated accepted confirmation returns its original receipt after later assignments, removal, expiry or closure, without restoring the earlier binding. Competing or expired unconfirmed reviews write nothing. Required audit failure rolls back the event, receipt and both projections.

After assignment, **Review specialization progress** opens an [independent comparison](student-degree-progress.md#assigned-specialization-review) against verified current work. It uses the exact retained publication, with captured minimum, placement and contribution details and an explicit refresh. Approved exceptions for that exact component assignment and pursuit-wide course waivers apply. This independent comparison does not evaluate cross-component sharing or course routing and does not establish combined degree completion. Use **Degree requirements → Combined curriculum progress** for the [joint assigned-component review](student-degree-progress.md#combined-curriculum-progress), including the published sharing rule, applicable approvals and course routing. It still does not establish graduation eligibility.

**Specialization history** includes choices and requirements assignments in the same frozen ten-decision pages. It shows retained names, publication numbers and effective/recorded times, excluding protected reasons, actors and raw events. Full requirement definitions are resolved only on explicit inspection or assignment review, rather than once for every choice on the base screen.

`20261113000005_CreateSisStudentSpecializationRequirements` adds the ULID-keyed `sis_student_specialization_requirements` projection, unique per pursuit/specialization. Its small retained reference is checked against replay of the existing specialization stream. It contains no copied requirement tree, additional event journal or inferred earlier decisions. The migration adds no access grants and preserves the existing choice projection. The migration was applied to the configured MariaDB database after bounded inspection; before/after comparisons verified unchanged student/cohort records, catalog setup, access grants and all twenty existing journal events with their stream heads and receipts. The new projection remained empty: no student assignments or historical facts were invented. Five-dialect compilation, SQLite execution, actual provider/router/CSRF checks and fictional browser workflows cover this addition. The combined assigned-component review is now available; individual component exclusions and specialization-scoped exceptions remain the next stages.

Assigned specialization requirements now connect to **Specialization exceptions**, the shared reviewed approval/revocation editor, and to combined staff/student progress. Minimums, substitutions, course-publication acceptances and group placements retain their exact component assignment; course waivers remain pursuit-wide. Use **Degree requirements → Student exceptions → Course routing** to reserve a course for one component. See [the consolidated exception workflow](student-degree-exceptions.md#specialization-exceptions-and-course-routing) for changed assignments, obsolete approvals and safe retries.


### Recover specialization requirements and progress

Completed December 7, 2026 for the selected [requirements/progress recovery bundle](student-browser-qualification.md#specialization-requirements-and-progress-recovery-completion-bundle). **Retry requirements source** repeats an unavailable assignment read. In the publication chooser, the exact selected publication, reason and accepted page survive source/page failure, **Revise requirements assignment** and returns to assigned requirements. **Retry requirements page** repeats the failed cursor. Previous/next, explicit page refresh and first-page discovery are bounded to fifty pages. Publications from a different retained program revision remain unassignable. A definite refusal or changed source requires **Refresh requirements source** before another review; **Resume requirements draft** retains work while refresh is unavailable. Closed pursuits and reduced assignment authority remain read-only.

**Inspect reviewed requirements** opens the retained tree while disabling the parent controls. **Back to builder** or Escape restores the same proof and focus; inspection does not issue another review. Assigned inspection follows the same keyboard return. When confirmation is unknown, **Retry original request** sends only the original sealed token; editing, inspection and exits stay locked. A matching original receipt presents **Accepted requirements assignment** independently of **Current requirements assignment**. An unavailable current read retains that acknowledgement and retries only source. Later genuine assignments or removal remain current, and an old receipt never restores the previous binding.

**Review specialization progress** starts a separate current read, using the existing retained-definition and academic-work renderer. An unavailable or inconsistent read shows no earlier or partial totals and offers **Retry specialization progress** plus **Back to specialization requirements**. Successful detail drilldowns use their captured comparison. Returning from progress or exceptions rereads assignment source; these separate tasks do not carry the editor draft or accepted acknowledgement forward. Progress remains independent of combined sharing/allocation and graduation eligibility.

Assignment, page, review and receipt responses are bound to the same student, canonical person, pursuit and specialization; current version/revision and exact publication metadata prevent presenting a changed target as the reviewed one. Progress checks its student/pursuit/specialization and retained-review mode. Denied or mismatched work clears private details and directory privacy context. Closed, replaced or denied surfaces retire late replies and captured controls. Reasons and proofs remain in memory with no browser persistence. The existing framework CSRF, private/no-store responses, current independent duties, protected writers, events and sole journal remain in force.

The requirements chooser and specialization history verify the requested position, including a page with no results. Both reads recheck the selected pursuit and current authority at audit. A mismatched page clears private controls and any draft in that review.

### Find selections through Report Studio

[Selected student curriculum](curriculum-reporting.md#selected-student-curriculum) reports show each currently recorded component with its retained program/owner/required-major labels. They distinguish changed cohorts and current pursuit status. Save a live detail report containing student and pursuit references to open this exact selection workflow and return to refreshed results. Reporting does not assign components or requirements, and editing retains its independent authority and reviewed confirmation.

### Check a specialization decision

Keep the **Specialization decision reference** privately before confirming a selection or
requirements assignment. If the reply is interrupted, **Check saved specialization decision**
verifies the original selection or publication before reading current choices. The check
does not submit another change.

After closing the drawer, return to the same pursuit and choose **Specializations →
Specialization history → Find a specialization receipt**. Enter the original reference.
A selection receipt shows the earlier choices. A requirements receipt identifies the
specialization and its assigned publication. Each decision has a separate reference.
Replacing a publication or removing the specialization preserves the earlier receipt.

The original reviewer must still have student-read and degree-assignment permission.
A closed pursuit allows verification without reopening the pursuit or enabling edits.
The receipt omits the actor and protected reason. Refresh the pursuit to check what
applies now.

The original receipt verifies its protected operation and retained publication after audit. A new choice or requirements assignment rolls back if its protected receipt is damaged. A later empty selection remains current when staff verifies an earlier assignment.

## Recover a pursuit status and cohort

Use the internal pursuit ULID, not the student or program ULID.

```sh
php codex sis:projections:pursuit --pursuit=PURSUIT_ULID --json
```

The default inspection makes no changes. If it reports `needs_reconciliation`, preserve the source and drain writers before adding `--apply` in maintenance. Inspect again and expect `ready`. The repair verifies the selected pursuit history and referenced receipts. It restores the recorded entry term, status, and checkpoint and, when supported by retained evidence, the cohort binding. The binding uses the exact protected catalog publication, not the catalog currently offered to new students. A missing binding receives a new disposable row ID.

The same transaction restores missing or damaged encrypted cohort-change action receipts for the
selected pursuit. An application reference is unnecessary. The command verifies the retained
publications and their original receipts, restores the original operation and review details, and
preserves later closure or cohort decisions. This covers the first journaled change for a legacy
pursuit when its opening observation verifies. Changes made before journal capture require a
matching backup when their action receipt is missing.

If the pursuit row is missing, the command can recreate an independently opened pursuit under its
original ULID. It needs the protected opening assignment, the surviving student and reference rows,
and the original operation receipts. It restores an ordinary closure already in the journal, along
with the verifiable marker, cohort binding, and action receipts. For a pursuit opened through
matriculation, linked to a recorded program replacement, or associated with graduation, use the
[matriculation recovery procedure](admissions-workbench.md#restore-missing-matriculation-student-and-pursuit-rows)
when that route is available, or follow the [emergency runbook](emergency-history-recovery.md).
A legacy observation alone cannot establish a missing pursuit's original assignment.

For a surviving graduated pursuit, the command verifies the graduation history, including the link
between the conferral and pursuit closure, and checks the original receipts before restoring the
closure. It preserves subsequent credential corrections and revocations. An existing legacy cohort
binding with earlier unjournaled changes is preserved during this closure repair. If that binding
is missing, use the matching backup procedure.

The repair preserves the primary program, pursuit ownership, curriculum selections, and academic and financial decisions. It stops if the recorded term is unavailable or another pursuit claims the same student, program, and term. A closure already recorded in the journal stays closed. It refuses to restore an active view over a competing active pursuit or when the selected pursuit has a graduation stream. Unknown historical cohort choices, conflicting current evidence and missing original records are not inferred. If another source or receipt fails verification, preserve it and use the [emergency recovery runbook](emergency-history-recovery.md).

The replay is bounded by 500 events by default, at most 2,000 with `--events`, four MiB of decoded history, and five cooperative seconds. Set database statement and lock timeouts during deployment.

The isolated PostgreSQL pursuit case verified read-only inspection, exact restoration of the recorded entry term and cohort, refusal for a competing pursuit or unverified publication, and rollback when the pursuit write failed. The drill also restored missing and damaged action receipts, recovered the first journaled legacy change, and verified that original cohort and closure retries preserve the later closure.

## Recover a primary-program designation

Use the internal student ULID when the current primary-program pointer or designation marker disagrees with the verified selection.

```sh
php codex sis:projections:primary-program --student=STUDENT_ULID --json
```

Inspection writes nothing. If it reports `needs_reconciliation`, preserve the evidence, drain writers, enter maintenance, and repeat with `--apply`. Inspect again for `ready` and verify the selection through the authorized student record.

The command verifies the complete selected designation history and its referenced receipts. Before changing a view it also verifies the exact active pursuit, its marker and receipts, and that the pursuit belongs to the same student. It restores the pointer and marker together. It does not reopen a closed pursuit, choose between competing active pursuits, or infer a designation when none was recorded. If the target pursuit's own projections are damaged, use [pursuit recovery](#recover-a-pursuit-status-and-cohort) first. A healthy closed designation may still be read for historical work. This command does not change pursuit status, the original institutional entry term, the cohort, credits, or billing.

The isolated PostgreSQL drill verified rollback after an injected pointer-write failure, refusal of a closed target and a missing target receipt, and preservation of later selections and original retries. A normal later primary-program selection still worked after recovery.

## Find an assignment or cohort receipt

Save the decision reference at review. If confirmation is interrupted, check the saved decision before trying again. To return after closing the tab, open the same student and choose **Student programs** → **Find assignment or change receipt**. For a curriculum change, open **Matriculation cohort** on the same pursuit and choose **Find cohort decision receipt**.

The original staff member needs current access. A replacement receipt requires the original closure, the linked assignment and the primary designation to agree. A cohort receipt identifies the curriculum selected at that decision. Later changes remain in effect. Check the current pursuit before approving earlier coursework. Earlier cohort records without protected decision history remain available separately under **Earlier receipts**.
