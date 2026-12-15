# Assigning degree requirements to a student program

The [course group library and degree builder](degree-audit-builder.md) publish reusable requirements. A student program must then retain **one explicit published degree version**. A new catalog publication never changes that selection automatically. The selected degree also retains its course-sharing policy: one group by default for new compositions, or multiple groups when the institution publishes that choice. Later policy edits do not change an earlier selection.

Assigning requirements records the selected baseline. **Preview with approvals** displays that baseline with verified student exceptions without changing the selection; this structural preview does not evaluate completed courses or grant a credential. Use [Degree progress](student-degree-progress.md) for current coursework comparisons and **Combined curriculum progress** for joint degree/component review. [Student exceptions](student-degree-exceptions.md) retain their separately reviewed approvals. Neither assignment nor a progress review replaces the [graduation decision](graduation-and-credentials.md).

## Setup

Apply `20261108000007_CreateSisStudentRequirements` after the existing calendar, history, degree-template and course-group migrations. It creates `sis_student_requirements`, a reconstructible current-selection projection, and registers the protected `sis:degree-audit:assign` permission for upgraded installations. No student backfill or second event table is created. Development tooling has not applied this migration to a working database.

The permission is independent of the broad `sis` grant. Existing regular admin, staff, catalog and registration grants are not expanded. A protected `super` administrator already has authority; an access administrator can grant the new permission to a custom registrar role or directly to an authorized user. The assignee also needs `sis:student:read` and staff-workspace access. Default/system roles and permissions remain protected against editing/deletion. Runtime authorization continues to use the database, not `config/rbac.php`.

The migration is repeatable and preserves existing grants. A preexisting custom permission with the reserved name must be reviewed rather than silently made into a system permission. Rolling back the projection table does not delete authoritative decisions or revoke office grants.

## Registrar workflow

1. Configure the student's program assignment and its matriculation cohort. Publish a degree composition for that same program and academic year.
2. Open **Students → the student → Student programs → Degree requirements** on the relevant program row. Requirements are selected separately for each program pursuit; there is no guess based on which degree is primary or most advanced.
3. Choose **Assign published requirements**. Available versions come from the current cohort's program/year template. Choose an exact version using its radio card. No latest-version default is selected. Earlier inline schema-1/2 versions must be updated and published as reusable-group compositions before assignment.
4. Enter the **actual program pursuit start date** and a reason. The date is not inferred from entry-term dates, the person's institutional entry term or today's program settings. Future pursuit dates are rejected by this current-pursuit workflow.
5. Choose **Review requirement assignment**. Review shows the retained groups, courses, general minimums, policies and anticipated completion date. **Change selection** returns to the entered fields. Nothing is assigned until **Assign reviewed requirements** succeeds.
6. The selected version remains in place when catalog staff publish new degrees, groups or courses. Replacing it or correcting the pursuit date requires another reviewed decision and reason; the earlier decision remains in history.
7. **Academic work** opens a [paged review of current institutional and transfer work](student-academic-work.md). It verifies retained facts. **Check requirement matches** explains potential uses and history/grade gaps without applying work or calculating completion.
8. **Assignment history** lists curated decision/version references and effective/recorded dates. Protected reasons and actor details are not returned through ordinary student reads.

Missing cohorts and missing publications produce setup guidance, not invented requirements. Closing a program prevents new selections until it is reopened through the existing program workflow. A later cohort correction leaves the old selection intact and shows a review notice. Changing the requirement selection does not change the cohort, program assignment, courses, grades, finance or enrollment.

The anticipated completion date uses the **selected publication's** length in months and the explicitly recorded pursuit date. Month-end dates clamp to the last valid day, including leap years. An unknown length stays unknown. This estimate is not a credential decision or a promise of completion.

## Recover an assignment confirmation

Completed December 7, 2026 for the selected [degree-assignment recovery bundle](student-browser-qualification.md#degree-requirements-assignment-confirmation-recovery-completion-bundle). The chooser retains the exact publication, raw pursuit date and reason through page failures, revision and source refresh. **Retry degree publication page** repeats the failed cursor without replacing the accepted page; previous/next, refresh and deliberate first-page discovery remain bounded to fifty pages. A publication from a different catalog revision or an obsolete inline schema remains unassignable.

**Change selection** reads current assignment source before rebuilding the retained draft. A definite review/confirmation refusal or changed source requires **Refresh degree assignment source** before another review. An unavailable refresh keeps **Resume degree assignment draft** available, with review disabled until a successful refresh. Temporary review failure permits another review of the same draft. Edits retire an earlier pending review; returned source data never silently replaces the entered pursuit date or reason.

Confirmation reviews last twenty minutes. If the result is unknown, **Retry original request** sends exactly the original sealed proof. Change, return, close, Escape and navigation stay protected until the outcome is resolved. A matching receipt opens **Accepted degree requirement assignment** independently of **Current degree requirement assignment**. If that current read fails, the original acknowledgement remains and **Retry current degree assignment** repeats only the read. A later genuine assignment stays current under the original receipt. Returning to selected requirements or assignment history starts their own current read and leaves this acknowledgement; it does not restore the earlier selection.

Student, canonical person, pursuit, operation, expected position and exact publication/date bindings are checked before presenting acceptance. Denied or mismatched work clears private details and directory context. Closed/replaced surfaces retire pending replies and captured controls, while the shared task navigation keeps one working return. The draft and proofs remain in memory without browser persistence. Keyboard errors, phone-width reflow, 200% text and automated WCAG 2.2 A/AA checks qualify the selected chooser/review/accepted panes.

The server uses the existing shared review-proof policy for new confirmations, bound to actor, pursuit, operation, source, selected publication, pursuit date and reason. A new decision rechecks current source, independent read/assignment duties, actor and expiry through completion, including after required audit; any failure rolls back event, head, receipt, projection and audit together. Reads during review/confirmation share the existing bounded replay allowance. An unaccepted earlier proof without expiry must be reviewed again. Earlier accepted receipts remain valid original results, including after later decisions/expiry, under current authority. Event shape, academic journal and stored historical facts are preserved; no migration or new event table is introduced.

This increment completes the assignment chooser and confirmation recovery selection. Selected-requirement and assignment-history recovery is qualified below; connected academic readers and wider institutional/native/manual acceptance retain their own remaining work.

## Find a degree assignment receipt

Keep the **Degree assignment reference** from the review privately. If the confirmation reply
is lost, select **Check saved assignment**. This verifies the accepted decision without
submitting another assignment. An unavailable match leaves the original proof available
for retry. After closing the tab, reopen the student's **Degree requirements**, expand
**Find an assignment receipt** and enter the reference.

The original reviewer needs current student-read and degree-assignment permissions. Compare
the original publication and pursuit start with **Current degree requirement assignment**.
An intervening replacement may change either value. If the current selection cannot load,
retry that read without discarding the original receipt. A receipt never reassigns a
publication or changes registered courses, academic work or charges.

The lookup uses a private POST with CSRF protection. It checks the pursuit's history,
current projection, original operation and retained publication. The response excludes the
review proof, staff reason, actor and previous decision reference.

## Recover selected requirements and assignment history

Completed December 7, 2026 for the selected [degree-read/history bundle](student-browser-qualification.md#selected-degree-requirements-and-assignment-history-recovery-completion-bundle). **Retry selected requirements** repeats an unavailable initial or returned selection read locally. **Back to student** remains available. **Refresh selected requirements** deliberately reads current source and removes the earlier tree while loading; an unavailable or inconsistent read displays no earlier or partial requirement facts. An explicit empty selection stays empty. Closed pursuits, owners, authorized advisors and reduced assignment duties retain their existing private read boundaries.

**Assignment history** reads curated references in frozen pages of at most ten decisions. The current verified stream position is shown separately; it may advance while a continuation retains its original cutoff. **Retry assignment history page** repeats the exact failed requested cursor. The previously accepted page remains visible with an error notice. **Refresh assignment history page** rereads that accepted position; **First assignment history page** deliberately discovers a new cutoff, including genuinely later decisions. Previous/next navigation stops after fifty accepted pages. Unavailable/expired continuations retain their accepted page and offer first-page recovery. No page becomes a claim that all historical decisions have been inspected.

**Back to selected requirements** rereads current selection. A later approved publication or pursuit-date correction remains current; unavailable returned source has the same local retry. Reopening history starts from its first page. History launched from an acknowledged assignment also returns through the current reader, without restoring that old assignment or keeping its separate acknowledgement alive. Reads never resend an assignment confirmation or infer a new academic fact.

Student, canonical person, pursuit, program, publication/date and current-position checks reject mismatched or malformed results. History resolves no full course/degree definitions per row and excludes protected actors/reasons/raw event envelopes. Source/history final authorization runs after verification under the student lock and preserves the original reader identity. Current-state verification and curated paging share the existing 400-page/2,000-event allowance; its page helper accepts smaller bounded pages within that same allowance. An unverified projection or exceeded allowance returns no partial history. No event/projection repair, migration, new journal or academic writer is introduced.

Denied or mismatched work clears private content and named directory context. Expired authentication follows the existing sign-in redirect. Pending replies and captured controls remain retired after close, return or replacement, including controls reattached to another modal. The selected source, failed-read and history panes pass keyboard return/error focus, 320px/200% reflow and automated WCAG 2.2 A/AA checks. No private browser persistence is used. Broader academic readers, institutional policy/retention, native scale/contention/reconstruction and independent manual acceptance remain open.

## Access and storage

Assignment/review/choice endpoints require both `sis:degree-audit:assign` and `sis:student:read`. Catalog or registration authority alone is insufficient. Private reads require the signed-in student owner or student-read authority, then verify that the program assignment belongs to that student. Owner reads need no catalog-editing permission. Assigned advisors use the separate [relationship-scoped advising workflow](academic-advising.md#advisor-and-student-experience); it grants no institution-wide student-read or requirement-assignment permission to faculty.

Routes live under `/sis/students/{student}/programs/{assignment}/degree-requirements/`: a private GET reads the selection; protected POST endpoints provide `choices/`, `review/`, `assign/`, `history/` and the read-only `academic-work/` page. Browser mutations preserve framework CSRF protection, no-store/private responses and debug suppression. Tokens and entered student data stay out of browser storage.

`StudentRequirementsWereAssigned` schema 1 uses the existing authoritative `sis_history_events` table. Its stream is keyed by the student-program assignment ULID. Each event records references to the student, program, academic year, cohort binding/revision, degree template/version, explicit pursuit date and predecessor decision. Actor, protected reason, trusted effective time and operation identity are in the protected context. No student names, institutional IDs, transcript rows or duplicated group definitions are copied into the event.

The effective timestamp comes from the trusted review context; the journal supplies recorded time. This first command applies a current reviewed selection and does not offer arbitrary future scheduling. Historical pursuit-date corrections append another decision. Full lifecycle/grade/registration event conversion remains separate work.

The student row lock serializes selection decisions with current program/cohort changes. The encrypted review binds its actor, student, assignment, exact publication, program/cohort snapshot and expected stream version. Changed cohorts/statuses, conflicting decisions, tampered tokens and revoked authority fail closed. Event, stream head, operation receipt, current projection and audit commit together. An accepted exact retry returns its original receipt after later decisions without reverting the current selection.

The read model is checked against bounded, verified stream replay; missing or altered projection data fails closed. Root replay enforces predecessor continuity and stable student/program ownership. The internal immutable reader resolves exact degree/group/course publications independently of catalog-authoring permissions and today's catalog labels. History and choice pages are capped at ten entries with scoped authenticated cursors. It exposes curated requirements, not raw event envelopes or protected reasons.

## Shared course-history reads

A retained degree can contain several groups that refer to the same course, sometimes using different published versions. Resolving that degree now gathers those references first and verifies each unique course stream once per invocation. Each group still receives its own exact version's title and credits. For example, ten groups sharing five one-page course histories require five course-history page reads rather than fifty. Longer histories still use as many bounded pages as verification requires; this is not a claim about total database queries or elapsed response time.

Verification continues through each stream's frozen upper boundary, including later publications that were not selected. Missing references, repeated selected version identities and invalid predecessor chains are rejected. Only requested versions are retained while replaying; unrelated course definitions are discarded. Response fields, group ordering and course ordering remain unchanged.

The temporary lookup exists only inside one degree resolution. A later read, assignment review or confirmation verifies history again, even when the same reader service instance is reused. No shared/disposable cache, new projection, migration or event conversion is introduced. Owner/office authorization and command locks remain in the calling workflows. Directory searches continue using their existing bounded read models; they do not load full degree histories.

## Verification and remaining work

Fictional SQLite tests cover explicit selection, no publication backfill, owner/staff permissions, immutable version references, cohort/status conflicts, exact retries, protected payloads, atomic rollback, Codefy replay/reconstructed projections, projection corruption, scoped paging, permission migration and month-end dates. Actual provider/router checks cover DI, CSRF, private reads, retry receipts and write/read permission separation. Browser checks exercise the program-row entry point, explicit version selection, paging, preserved review fields, mobile accessibility, stale-review errors, cohort notices and read-only access. The schema compiles for all five framework dialects; live locking/LOB checks on other engines remain outstanding.

Current connected workflows include [verified academic inputs](academic-input-verification.md), [degree progress and joint allocation](student-degree-progress.md), [temporary what-if comparisons](degree-audit-builder.md), [assigned advising](academic-advising.md), and [student exceptions and course routing](student-degree-exceptions.md). Their decisions and read scopes remain separate from requirement assignment. Consult the current [development roadmap](development-roadmap.md) for unfinished degree-audit work; selecting requirements alone is not a completed evaluation or credential decision.

New schema-4 degree publications retain the resolved global/program grading scale alongside the schema-3 composition. Assignments can select schema-3 or schema-4 compositions; earlier unknown scale inputs remain unknown. [Student exceptions](student-degree-exceptions.md) include exact-publication substitutions, and [grading setup](grading-scale-setup.md) explains the remaining academic calculation integration.

## Check the retained degree selection

Authorized support staff can choose **Check degree selection history** in **Student degree requirements**. The shared history drawer compares this pursuit's recorded selection with its projection and resolves its exact retained degree/group/course publications and applicable program publication. It checks student/program and academic-year context, preserving an older valid baseline after later catalog edits or pursuit closure. Missing or corrupt retained evidence remains unverified; an interrupted/limited check never supplies partial completion evidence.

This action requires `sis:history:verify`, `sis:audit:read`, `sis:student:read` and `sis:degree-audit:assign` together, with existing super-owner protections. Student ownership and assigned-advisor access alone do not grant support authority. It does not assign or update requirements, grant access, verify every mutable catalog cache or determine graduation eligibility. A missing original selection remains unrecorded. The browser allowance is fixed at 200 events; the existing operator command offers the separately bounded selected mode.

The degree dialog closes before the shared support drawer opens. **Back to record** restores the same pursuit's requirements dialog. Checks preserve private/no-store responses, framework CSRF and minimized audited support receipts; neither academic history nor current student facts change. Drafts/results stay in page memory. See [selected checks and their limits](event-history-foundation.md#selected-advisor-and-degree-selection-checks).

## Restore a pursuit’s recorded requirement selection

Use the internal **pursuit** ULID, not the student, program, template, or publication ULID.

```sh
php codex sis:projections:requirement-selection --pursuit=PURSUIT_ULID --json
```

Inspection writes nothing. If it reports `needs_reconciliation`, preserve the database and drain web, worker, and administrative writers. Add `--apply` only during stable maintenance, then inspect again for `ready`. Have an authorized registrar reopen the pursuit’s requirements and confirm that the original publication and start date are displayed.

The command verifies the pursuit's assignment history and original operation receipts, the selected requirements publication and its receipt, and the recorded catalog binding. It restores only the selection row. It does not choose the latest publication, update the cohort, recalculate progress, or change grades or credits. If the cohort changed after the selection, the normal workflow still shows that the selection needs review. If no selection was recorded or the source does not verify, the command does not make a new selection. Use the [emergency recovery runbook](emergency-history-recovery.md) for unverified sources.

Isolated PostgreSQL passed 2 tests with 36 assertions for requirement selection and degree-progress recovery. The selection test covered read-only inspection, refusal when the selected publication’s receipt was missing, rollback after a maintenance-window change, preservation of the original selection beside a newer publication, and a subsequent ordinary reassignment.
