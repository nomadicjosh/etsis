# Institutional credits and grade history

[Course auditing](course-auditing.md) retains zero-credit institutional records with an explicit audit
basis. Academic grading, registered-credit corrections and CEU awards cannot turn them into credit.
Transcripts display AU or AU/W from that basis; no final grade or completion is invented.

Institutional credits have a replayable history from accepted registration through final-grade decisions and reviewed early/late drops. These events use the existing **`sis_history_events`** journal. There is no additional event store. [Transfer awards and corrections](transfer-credit-history.md) also use the shared journal. [Accepted enrollment/seat decisions](registration-history.md) retain their own replayable history and committed section order. [Section publication](section-publication.md) and [student-program decisions](student-program-assignments.md) use their separate reviewed workflows; grading does not replace those decisions.

## Scores and attendance after re-registration

Each score belongs to one assignment and enrollment. Each attendance mark belongs to one enrollment and class date. Individual forms and class worksheets send the selected enrollment ID with every save. Score entry also requires the assignment revision shown when the form opened. If the title, points, bonus or due date changes, reopen the assignment and review the new details before saving. If the student drops and registers again, reopen the roster before entering marks. Reopening the new attempt starts with ungraded coursework and unmarked attendance, including on dates that already have marks on the earlier attempt.

The student’s assignment scores, coursework suggestions, attendance totals, class worksheets and live attendance reports use the selected attempt. A saved static report retains the rows captured when staff created it. Original marks remain stored when an early drop removes the current enrollment. They do not appear on the new registration. A reinstatement of the same enrollment retains its own marks.

Staff request final-grade choices, attendance, the running average and each score page by CSRF-protected POST with the roster’s `enrollment_id`. A missing ID returns HTTP 422. If the registration is gone or has changed, HTTP 409 closes the gradebook and focuses an alert. Choose **Back to roster** to select the current registration.

Students opening assignment scores from **Grades** or **Registration** send the selected enrollment in a private, CSRF-protected POST. A retry uses the same enrollment. If the student has registered again, close the dialog and refresh the page to select the new registration. A direct timetable coursework link opens the current active registration for that section. The server verifies ownership and the same enrollment before returning the scores.

### Review retained marks after an early drop

In the student’s registration history, enter the original **Enrollment reference** and choose **Find enrollment in history**. Open **View retained assignment scores** or **View retained attendance**. Each request checks the student, section and original enrollment against the recorded registration and academic removal decisions. Staff need all four permissions on every page — `sis:student:read`, `sis:registration:manage`, `sis:gradebook:manage` and `sis:gradebook:closed`. The system audits each read.

Scores identify the assignment by reference and show the recorded points, excusal and mark version. A zero is distinct from missing points. Current titles, point limits and percentages could misrepresent the earlier work, so this view omits them. Attendance shows the date, status and version. These working records do not change the transcript, restore an enrollment or affect a later attempt.

Pages hold up to 25 records. **Retry this page** keeps the same enrollment and position. **Close retained marks** removes the displayed values and returns focus to the control that opened them. Switching views clears the previous values. Loss of access closes the private history. Marks without an enrollment reference remain outside this review.

### Review marks on a current withdrawal

Find the exact enrollment in **Registration history** and open **View retained assignment scores**
or **View retained attendance**. The same four permissions apply. Search by mark reference or
page through the marks for this enrollment. A recorded zero remains visible. This view excludes
unassigned rows. To compare with an earlier removal, [start from the removed enrollment](#compare-a-retained-mark-across-attempts).

Every read checks the latest withdrawal in the section seat history against the corresponding
academic withdrawal and verifies both operation receipts. These are the current working marks
on the withdrawn enrollment. They do not describe the marks at a previous withdrawal. Reinstatement
keeps the marks with that enrollment. If a student later withdraws again, reopen registration history
to select the current withdrawal. Retrying the earlier read cannot reveal marks from the new one.

### Upgrading earlier gradebooks

Migration `20261214000001_AddSisGradebookEnrollmentScope` preserves earlier tables without an enrollment reference under `sis_scores_unassigned` and `sis_attendance_unassigned`. Keep these tables private and include them in institutional backup and retention controls. An earlier student and section pair cannot identify the original enrollment reliably. No existing mark is assigned from today's roster. Fresh installations create the scoped tables directly.

PostgreSQL retains named primary key indexes on renamed tables. The current tables use `sis_score_attempt_pk` and `sis_mark_attempt_pk` so the original `sis_scores_pk_id` and `sis_attendance_pk_id` can stay on the archives. If the upgrade stopped with SQLSTATE `42P07` on one of those original names, verify the backup and rerun the migration with the updated definitions. A table already scoped by enrollment stays in place. An archive with no corresponding current table allows creation to resume. If both the unscoped original and its archive exist, inspect the two sources before proceeding.

Before upgrading an installation with working marks, plan for academic review of the unassigned rows. They are excluded from current gradebook calculations, attendance reports and student views. The migration does not supply a reconciliation interface or change posted grades, registration events or charges.

### Compare earlier marks without an enrollment reference

From an exact tracked current enrollment, withdrawal or early removal in registration history, choose **Review unassigned scores** or **Review unassigned attendance**. This requires student read, registration management, gradebook management and closed-gradebook access. Only the selected student and section are searched. Scores require a matching assignment in that section. A missing assignment or missing archive can leave the result empty.

The enrollment reference opens the review. It does not establish which attempt owns an earlier mark. Compare the mark reference, version, assignment or attendance date, and recorded value with independent evidence. A matching student, date, section or score alone is insufficient. **Close unassigned marks** clears the values and returns focus. A retry reads the same page. A different view replaces the previous values.

This read verifies the selected attempt and page position after recording access. A response for a different position clears the private view. Grades, registration, billing and archive rows remain unchanged. Keep unresolved records private and excluded from calculations.

### Find one working mark by reference

In **Registration history**, find the removed enrollment. Under **Which records should be checked?**, choose retained scores, retained attendance, unassigned scores or unassigned attendance. Enter the **Mark reference** from the earlier review and select **Find a mark by reference**. The mark reference differs from the assignment and enrollment references.

The lookup checks only the chosen records. For example, an unassigned score reference returns no match in retained scores. A missing result says nothing about other students, sections or attempts. **Retry mark lookup** repeats the same read. Check the returned version before comparing independent evidence. Editing the reference or changing the source clears the result. Closing it clears the reference and returns keyboard focus.

This read neither assigns a mark nor restores the enrollment. Unassigned entries stay outside grade and attendance calculations.

### Compare a retained mark across attempts

Find a **retained** assignment score or attendance record by reference on the removed enrollment.
Enter another removed enrollment reference, the current enrollment reference, or both. Choose
**Compare working marks**. The review uses the same assignment or class date and checks the selected
mark's reference, version and recorded value. It shows each enrollment separately, including
a missing mark, a recorded zero or an excusal. No earlier unassigned mark is required or shown.

If the current enrollment is withdrawn, enter both its reference and the **Section order** from
its latest withdrawal. Leave the order empty for an active enrollment. The comparison verifies
the selected withdrawal against registration and academic history. A stale order after reinstatement
or a second withdrawal cannot retrieve marks. The displayed marks belong to the enrollment and may
have changed during a reinstatement. They are not a snapshot as of the withdrawal date.

### Attribute an archived mark with verified evidence

Open the verified enrollment and compare the exact unassigned score or attendance record. If independent institutional evidence names that enrollment, enter the private evidence reference and reason, confirm the verification, and choose **Record verified attribution**. If the confirmation reply is interrupted, choose **Check saved archived attribution** to verify the same decision without submitting it again. You can still retry the original submission if the lookup cannot confirm it. Reopen the comparison to check the recorded enrollment reference.

The attribution records the staff actor, decision time, exact archive version and enrollment in protected history. The original score or attendance row remains available for review. If evidence later disproves the attribution, reopen its exact enrollment and choose **Void archived mark attribution**. Record why the evidence no longer supports the link. The original attribution and the void each remain in history. Compare again before recording a new attribution. Keep the decision reference. Use **Find an archived attribution decision** on the same enrollment and mark to verify the original action and check whether a later decision exists. Posted grades and current coursework calculations are unchanged. Cases with missing or conflicting evidence stay pending.

If newly verified evidence identifies a different attempt after the void, open that attempt and compare the same mark before recording the new attribution. The earlier attempt shows the new attribution and can still verify its original receipt. A source change during confirmation rolls back the attribution and requires a fresh comparison.

Receipt lookup checks the protected attribution or void and the selected enrollment after the required audit. Inconsistent evidence stops the lookup before the original decision is displayed.

The staff drawer loads the current [directory privacy notice](student-directory-privacy.md#archived-marks-and-registration-history) for the student verified by registration history. The notice stays with the comparison and saved decision. A denied notice or an identity mismatch clears the open review.

### Compare one unassigned mark across attempts

Find an **unassigned** score or attendance mark by reference in the exact removed attempt.
Choose **Compare working marks**. The comparison checks the same assignment or class date
on that removed enrollment. If the student left and rejoined the same section more than once,
enter **Another removed enrollment reference (optional)** to check a second early removal.
You may also enter the **Current enrollment reference (optional)**. Use distinct references.
For a currently withdrawn enrollment, also enter the latest withdrawal’s section order.
Leave all three fields empty to review only the original removal.

Staff need access to the closed gradebook and both student and registration records.
The comparison verifies both requested removals against protected academic and enrollment history
for the same student and section. It checks any current enrollment separately and confirms
that the earlier mark still has its reviewed version. Each selected attempt is audited.
Changing either reference or the section order clears the earlier result.

Read each enrollment reference, mark reference, version and recorded value separately. A blank
score, zero, excusal and missing record have different meanings. The comparison does not infer
ownership from a date, matching values or a missing record. Use the verified attribution workflow only when independent evidence identifies the exact enrollment.
If the earlier mark or enrollment changed, look it up again. Close the panel to clear the comparison.

## Staff workflow

Opening a section loads its bounded roster with no search required. Empty search values are accepted for roster viewing and CSV export, including the first drawer load and clearing filters; malformed or oversized searches remain rejected. Private authorization and CSRF checks apply to both requests.

Faculty use **My teaching → Section → Grade & attendance → Record final grade**. Select a retained institutional grade, effective date and optional note, then review and explicitly confirm. A dual-degree student with different captured policies requires an explicit program-pursuit choice. Assignments, attendance and assignment scores remain separate from authoritative final-grade decisions.

Authorized records officers use **Students → Student record → View transcript → Review final grade**. A posted grade requires both `sis:gradebook:amend` and `sis:student:read`, with a mandatory correction reason. The correction permission is a separate protected system definition; broad teaching, registration and student-read permissions do not imply it. Assign it deliberately to the appropriate registrar staff. Initial grades require the assigned faculty or `sis:gradebook:manage`; correction permission alone cannot submit an initial grade. Super administrators retain their universal authority.

The review shows the before/after grade, grade-point units, effective date and reason. New reviews expire after **20 minutes**. **Change review** preserves the selected grade, effective date and reason, including after a rejected confirmation; review again to obtain a fresh confirmation. Confirmation rechecks actor, authority, enrollment scope, protected history, current projection, retained policy and expected stream version inside the transaction, and rechecks actor/authority before returning success. A competing decision requires a new review. Exact completed retries return the original receipt, including after expiry or a later correction, without overwriting the newer grade. Earlier accepted tokens without an expiry keep their original event/receipt contract; unaccepted earlier tokens require a fresh review. An expired new confirmation rolls back its grade event, any observation, projection, audit and receipt together. The [optional second-person approval workflow](#second-person-grade-correction-approval) can require a different registrar to approve a posted-grade correction. Corrections cover active institutional enrollments and the narrowly scoped [withdrawn-grade correction](#correct-a-withdrawn-grade) below. Posted institutional credit units now share the explicit correction below. Reopening an enrollment or changing its awarded course or posting term requires a separate reasoned replacement workflow.

Grade review follows the registration selected on the roster or institutional transcript. If the student drops and registers again while staff review CEUs, return to the roster or transcript and select the new registration. The earlier grade draft cannot follow the student to the new attempt.

Every **Grade history** page request includes the selected `enrollment_id`, including requests with a cursor. A missing reference returns HTTP 422. If another enrollment has replaced it, the server returns HTTP 409 before reading the replacement credit history. Reopen the record to select the current attempt.

**Grade history** provides bounded pages of curated decisions with effective/recorded timestamps. Student owners, assigned faculty and staff with academic-read authority can read the authorized record. Reasons and actor identifiers are withheld from this ordinary history view; raw protected streams have no browser/reporting endpoint. An early-dropped current record is not resurrected through this view.

### Check a selected record's integrity

In **Grade history**, authorized support staff can choose **Check selected academic history** to compare this credit and its registration/source projections with available protected history. This requires `sis:history:verify`, `sis:audit:read` and `sis:student:read`, independently of ordinary history access. The shared drawer runs only on request, records a minimal restricted support receipt and returns to the captured record. Earlier gaps, changes, damaged sources and exhausted limits remain distinct. See [selected academic integrity checks](event-history-foundation.md#selected-institutional-and-transfer-academic-checks) for scope, retained early-drop references and the read-only operator command. This does not correct a grade or certify degree completion.

### Review saved coursework inputs

In **Grade & attendance**, select the student and open **Grade history**. You can also open the course’s **Grade history** from the student’s transcript. Assigned instructors and staff with gradebook management access can choose **View saved scores for decision {n}** on a coursework-based decision. Check the decision number before comparing records.

Each page shows up to 25 saved assignments. Compare the assignment reference, recorded points, possible points, bonus allowance, excusal and score version. Zero and no recorded points are different. An assignment can appear in the saved inputs even when an excusal or a drop rule excluded it from the average. The list omits current titles because those can change. **Close saved scores** returns keyboard focus to the decision. A change of registration requires reopening the record.

To check one assignment without paging through the calculation, enter its **Saved assignment
reference** and choose **Find saved assignment**. A retry keeps the same decision and assignment.
Return to the saved scores page to continue browsing. An empty result means this decision has
no saved input for that assignment. The lookup does not query the current gradebook or establish
which enrollment owns a working mark without an enrollment reference.

### Check your posted grade

In **Grades and coursework**, find the course and term in **Your unofficial academic record**. **Current label** means the term name comes from today’s listing because the original label was unavailable. Choose the linked course code for the posted institutional grade. An audit code or a withdrawal without a posted grade has no grade link. You can also open the academic record from a grade notification. If the current grade used a coursework suggestion, compare **Coursework average at posting** with **Percentage used for grade comparison**. The record shows the rounding rule, any decimal places and any 100% cap applied before rounding. For example, a saved average of 89.995% rounds to 90% when the rule uses two decimal places and rounds ties up. The assignment count covers the saved inputs, including work excluded by grading rules.

Later score edits can change your working average. **Refresh academic record** checks the posted result again. A pending correction leaves the posted calculation visible. Once an approved correction replaces that grade, the earlier calculation disappears from this view. Choose **Open Grades & academic status** to return to the course.

### Use a coursework suggestion

Faculty can now connect the working gradebook to an **initial** final-grade decision in the same **Record final grade** editor. The **Coursework suggestion** card compares the selected student's included work with the academic record's retained global/program grading ranges. Choose **Use suggested grade**, review the institutional grade, effective date and note, then explicitly confirm. Opening the editor or calculating a suggestion changes no academic or financial records.

The suggestion uses the same total-points, assignment-weight or category-weight rules as coursework feedback, including excusals, dropped scores, regular bonuses and bonus-only work. All included regular work must have scores and every applicable positive-weight category must have graded regular work. Optional ungraded bonus tasks do not count as incomplete required work. Recorded bonus points that cannot yet apply require review first. Excluded work remains excluded according to the selected setup.

Grade boundaries use exact rational arithmetic through the existing open-source `brick/math` library. The default compares the original percentage without rounding or a 100% cap. For example, **92.9994%** may display as **93.00%** in ordinary feedback but misses both a band beginning at **93%** and one ending at **92.999%**. Institutions can explicitly configure [rounding and a 100% cap](#coursework-rounding-and-the-final-grade-cap) in the section's Gradebook setup. The suggestion shows the raw result and the percentage used for grade comparison. Approximate displays are shortened to six decimals and carry an ≈ prefix; comparisons never use that shortened display. Suggestions still require one unambiguous numerical band and never select an administrative grade or fill a gap. Grade points and GPA/earned-credit choices come from the selected retained institutional definition.

**Choose manually** remains available. Changing the institutional grade clears the coursework selection; the server rejects a claim that pairs a suggestion with a different grade. An incomplete book, unconfigured numerical ranges, ambiguous context or a comparison percentage above 100% leaves manual grading available under the existing permissions. **Refresh suggestion** reloads current coursework while preserving the entered grade, date and note; staff must explicitly choose the new suggestion again.

Review and confirmation bind the selected student/section, exact calculated inputs, configuration revision, score versions, published grade/range, academic revision and staff actor. Changed marks, excusals, assignment points, category/drop/weight settings, final-grade comparison policy or selected grading context require a fresh review. Confirmation holds the existing student/section locks used by score and setup writers. The existing 20-minute expiry, required audit, current authority and academic/enrollment checks apply through completion. A failed confirmation rolls back its grade event, projection and receipt together.

An accepted suggestion retains a compact protected snapshot of the calculation mode, weights/categories, assignment identities, base/bonus/earned points, excusals, score revisions, exact raw result, explicit comparison policy, policy-adjusted exact result and selected grade range. It is metadata on the existing `FinalGradeWasDecided` event in the same journal, with the grade's retained publication reference and actor/effective/recorded context. Working drafts remain audited CRUD. No assignment names, due dates or other students' marks are copied into that evidence. Raw inputs do not appear in browser responses, ordinary grade history or reporting.

Later coursework or grading-library edits cannot change the posted grade or its saved evidence. Original confirmation retries return their saved receipt, including after expiry or later grade corrections. Corrections continue through the reasoned registrar workflow and optional independent approval; suggestions cannot silently amend an already posted or withdrawn grade. **Grade history** identifies the accepted coursework percentage and calculation mode without disclosing the snapshot or protected reason. Ordinary academic replay applies the accepted grade; it does not rerun today's gradebook or automatically post a recalculated grade. Retained inputs support explicit verification/recovery when needed.

Performance remains bounded to one selected student's book. Ordinary averages retain their fast display calculation and the existing 500-assignment limit. Exact individual-weight comparisons allow at most 64 distinct reduced denominators; unusually varied books explain that manual review is needed instead of starting expensive unlimited arithmetic. Accepted snapshots have a 48 KiB limit within the existing event budget. A 500-assignment book with ordinary point values is supported; paged scoring remains available independently. There is no whole-roster replay, new background worker, table or migration.

The configured application database was inspected read-only (migration `20261118000003`, 20 events, no academic credits/assignments/scores); live facts and schema were unchanged. Fictional checks cover all calculation modes, exact boundaries and gaps, retained program overrides, stale input rejection, immutable evidence, original retries, audit/actor/expiry rollback, failing-grade flags, private history, 500-input snapshots and bounded calculations using the library's native PHP fallback. Actual private endpoints exercise provider wiring, CSRF, safe suggestions, changed-score rejection, posting/retry behavior and denied student mutation. JavaScript checks cover explicit selection, manual grading, refresh, preserved drafts and confirmation. Full browser/screen-reader and production-load acceptance remain open.

### Resolve an unknown course publication

Authorized registrars use **Students → Student record → View transcript → Course publication**. This opens one record on demand rather than replaying a directory. The same review is available from the grade record's **Review course publication** action. It requires both `sis:gradebook:amend` and `sis:student:read`; initial-grade authority is not required. Course choices are paged and contain only publications of that record's same stable course identity.

This workflow is for an active institutional record whose opening history did not record a course publication or a published offering, or a verified withdrawn attempt under the safeguards below. It does not replace known registration-time definitions. Select the publication supported by institutional evidence, enter the acceptance effective date and a reason, then review the before/after labels and confirm. **Change course publication review** preserves entered values, student identity and source guidance, including through repeated revisions. Confirmation checks the original actor/current permissions, locked enrollment/student/section scope, protected history, exact publication and expected credit/stream versions. Reviews expire after 20 minutes. A competing grade/completion/acceptance decision requires a fresh review.

The append records a **later acceptance**, not proof that this publication applied at registration. Original course labels and the original unknown reference remain in opening history. Subsequent corrections to this acceptance append another decision. Exact retries return the original receipt after later selections or an early drop, without changing the newer reference or restoring removed projections. A new review cannot reopen a dropped/closed record. Grade history includes the acceptance's curated course label and timestamps, withholding protected reasons and actors.

An untracked older row receives an explicit observation at the actual review time, followed by the real acceptance decision. Earlier actors, action times and course references remain unknown. Both appends, immutable course projection, accepted reference, current credit version and audit commit or roll back together. Grades, earned/attempted credits, quality points, completion dates, original offering references, enrollment and charges remain as recorded; future registrations in the section are unaffected. The new reference can resolve a degree-audit course match, but it supplies no missing grading or instructional chronology evidence. Issued transcript artifacts retain their existing immutable snapshots.

The change adds the registered `institutional-course-was-accepted` event to the existing academic-credit stream/journal and reuses `sis_credit_course_versions`. It adds no table, migration, permission grant or automatic backfill. The configured `nomadicjosh_sis` database was inspected read-only before implementation; no institutional credit rows were present, and no live rows were changed. Tests use fictional registered and older untracked records.

### Review a withdrawn attempt's academic sources

Authorized registrars can use the same **Course publication** review from the transcript, or **Correct withdrawn grade → Review course publication**. **Review academic dates** in that grade record also permits a source academic-period correction when the attempt lacks a retained published offering. Both actions require `sis:gradebook:amend`, `sis:student:read` and the separate `sis:gradebook:closed` duty. Ordinary faculty access does not grant these actions.

The attempt must have verified grade history, zero earned credit and grade-point quantities consistent with its retained definition. A missing/unverified grade must first use the established withdrawn-grade evidence review. An inconsistent record first needs the [reviewed quantity reconciliation](#reconcile-recorded-withdrawn-credit-quantities) rather than an invented correction. Resolve a pending grade-correction request before changing these sources; a request arriving after review invalidates that prepared confirmation.

The course review can select only a publication of the same stable course whose inception reference was unknown. Known registration-time course and offering publications remain protected. The date editor exposes **Source academic-period start**, with no completion-date control. It cannot mark a withdrawn attempt completed. A blank source date explicitly records an unknown; it does not substitute registration, withdrawal, current-term or grade-posting dates.

Both reviews preserve the withdrawal, attempted and earned credits, grade, GPA quantities, pursuit, seat and charges. A policy-assigned passing grade on a withdrawal still earns zero credit. Source changes do not confer prerequisite or degree credit. The existing academic-credit events, version, transaction, required audit and original-result receipts govern confirmation; loss of closed-record permission rolls back a new decision and prevents an accepted-result retry while access is absent. Earlier dates, course labels and unknown provenance remain recoverable. Removed early drops remain unavailable to new reviews; an accepted course-review retry retains its established behavior without recreating a projection.

These source corrections add no event type, journal, table or migration. Verification uses fictional records and leaves live institutional data unchanged. Reopening and broader historical reconciliation remain separate work. Awarded-course corrections are described below. Posted credit-unit corrections and academic posting-term corrections are available through the connected reviews described below. Issued transcript artifacts remain unchanged; prepare a fresh current transcript when corrected sources change its content.

## Historical facts and policies

A credit stream is keyed by its academic-credit ULID. Its opening event records the accepted enrollment, student, section and term references, credit units, course code/transcript title, available published course reference and explicit applicable grading-publication references. A later scale publication or program-pursuit closure does not change a known captured policy, even before the credit receives its first grade. Unknown inception policy remains explicitly unknown; the first reviewed grade chooses an actual available policy. Already graded records retain their exact grade publication.

Grade decisions retain the selected definition's code, per-course points, GPA/credit flags and scale/publication references. Replay calculates earned credit and credit-weighted quality points from these retained facts. It does not ask today's catalog or policy to reinterpret an old decision. Effective business dates may be earlier than the recording date, from the enrollment date through today. Effective dates do not imply that the institution knew the decision before it was recorded.

[Actual completion-date decisions](academic-completion-dates.md) now use this same academic-credit stream. Authorized registrars can record, correct or explicitly clear a completion date after a verified posted grade. Each decision preserves the previous date and decision lineage, increments the academic projection version and retains a protected reason. Grade amendments preserve the completion date. A completion date may predate administrative entry; it is validated independently from a grade decision's effective-date range and is never inferred from a posting timestamp or offering end date. Curated history shows the date change without exposing protected reasons or actors.

Existing untracked credits are **not** backfilled by a migration or read. Their first reviewed grade/drop records an explicit observation of existing facts, attributed to the current action, followed by the actual decision in the same transaction. Earlier author/action dates and policy provenance remain unknown. Existing earned units, grade references, quality points and row revision are preserved in that observation. A missing or altered tracked projection fails closed; it is never silently reclassified as a legacy baseline.

Early drop removes current enrollment/credit/course-version projections and reverses the original charge using the existing billing workflow, while retaining restricted academic events. Late drop retains attempted credit, its resolved drop grade/GPA rule and the charge. A retake/new registration receives a different credit identity. Hiatus decisions use the same drop service and ledger. Existing encrypted drop/hiatus receipts remain evidence and are not rewritten into invented earlier events.

[Source academic-period dates](academic-completion-dates.md#source-academic-period-start) now share the completion-date coordinator and editor. For verified graded records without an offering publication, a registrar can record/correct/clear a missing source start through `institutional-academic-period-was-recorded`. Both dates remain independent and cannot contradict one another. Known offering starts, grade/course facts and charges remain protected; the existing row version and stream provide shared concurrency and replay.

## Storage and deployment

Apply `20261109000003_CreateSisAcademicCreditStreams` through the normal migration process before deploying this write path. It creates **`sis_academic_credit_streams`**, a reconstructible credit/enrollment/student/section routing projection, plus the protected correction permission. It does not convert current academic rows, copy event bodies or grant a role additional authority. Routing survives early deletion and deliberately has no foreign key to the deleted current credit/enrollment. The migration is retryable and refuses to overwrite an existing custom permission of the same name. Down migration refuses to discard retained stream routing.

The registered version-1 event contracts include `institutional-credit-was-established`, `final-grade-was-decided`, `institutional-credit-was-dropped`, `academic-completion-was-recorded` and `institutional-course-was-accepted`. Each append uses expected version, operation identity and protected command context. Observation plus grade/drop, projection changes, audits and any related registration billing share the unit of work. Old event contracts and recorded bytes/receipts remain unchanged. All institutional-credit replays, including teaching choices, final-grade reviews/confirmations and curated history verification, now use `HistoryReadBudget`: at most 400 pages and 2,000 events by default. Degree reviews keep their existing shared request budget. Reaching the limit stops the operation without partial results or changes; the private response asks staff to contact the records office for a separate history review. The cap does not truncate events or grant the browser a larger limit. Reads compare typed projected facts with protected history; curated paging freezes its committed head.

Fictional SQLite checks cover root/Codefy replay, byte/receipt preservation, policy pinning, permission/reason/date checks, cross-record/actor tokens, concurrent reviews, exact retries, atomic failures, early-drop retention and rebuilding credit projections without billing/event side effects. Browser checks use fictional data, CSRF, explicit confirmation, field preservation, narrow-screen reflow and automated accessibility scans. Schema compilation covers the five installed framework dialects; live cross-engine locking, isolated rebuild/swap tooling, external integrity anchors and retention operations remain acceptance work. Development tooling has not migrated the working database or run a live projection rebuild.

The grade-review expiry and teaching replay-cap extension needs no migration or stored-event conversion. A bounded read-only check of the configured `nomadicjosh_sis` database found no institutional credit rows. No live rows were changed. Fictional tests verify expiry at the exact boundary, refreshing without lost entries, original earlier-format receipts, post-write authority loss with complete rollback, and successful 2,000-event verification followed by refusal at 2,001 events.

## Coursework averages

Use **My teaching → Section → Gradebook setup** to choose a calculation for that section. Assigned faculty and staff with `sis:gradebook:manage` can edit setup. This uses the existing teaching authority; student-read or grade-correction permission alone does not grant setup access.

- **Total points** is the default, including existing sections. Divide the sum of earned points by the sum of possible points for graded assignments.
- **Assignment weights** gives each assignment a percentage, to two decimal places. The weights must total 100%; **Equal weights** can distribute them evenly before you adjust or save. Calculate each graded assignment's earned/possible ratio, multiply by its weight, then divide the sum by the combined weight of those graded assignments.
- **Category weights** organizes assignments under named categories such as Quizzes, Coursework and Exams. Category percentages must total 100%; within each category, graded assignments contribute by their possible points. An assignment belongs to at most one category.
- A blank score is ungraded and excluded from the running average. A recorded zero counts. Coverage shows the share of possible points or assigned weights with a recorded score; it is not attendance or degree progress.
- A 0% assignment or category is excluded in weighted modes. New assignments start excluded until faculty adjust the weights or place them in a category. Each score row shows its weight, and the summary shows the excluded count. Switching back to total points includes all assignments again.

For example, a quiz worth 40% with 5/10 points and an exam worth 60% with 80/100 points produce **68%**. Before the exam is graded, the running average is **50%**, with **40% graded**. The screens explain this distinction so an incomplete average is not mistaken for a final result.

Faculty see feedback under **Grade & attendance → Assignment scores**. Students see the same calculation in their portal's assignment-score view. The portal obtains scores, weights and the rounded average from one shared, bounded result. Private responses remain no-store, and another account cannot read the student's results. A late response cannot populate a closed setup drawer or reopen an outdated portal dialog.

This is current coursework feedback, rounded to two decimal places. It does not automatically select, approve or post a grade, award credit or calculate institutional GPA. Final grades still require the existing retained institutional definition and explicit review/confirmation. Changes to weights, possible points or assignment scores leave already posted academic facts and their protected events unchanged. The reviewed initial-grade suggestion above now captures its accepted inputs explicitly.

Working calculation setup is audited CRUD in `sis_gradebook_calculations`, keyed by the section ULID. It does not add an event table. Section locking and a revision covering setup plus the assignment list prevent stale edits; an audit failure rolls back the save. Migration `20261117000015` adds an empty table, leaving existing grades, scores and history untouched.

Calculation and setup reads are limited to 500 assignments per selected section, plus one row to detect overflow; oversized books return an explicit validation error rather than a partial average. Faculty's existing paged score editing and official-grade controls remain available when a running average cannot be calculated. No whole-roster calculation, stream replay or write lock occurs merely to display these averages. Category-weight books now support the optional dropped-lowest rule below. Regular assignments support the optional bonus limit below, and bonus-only work now shares the same editor and calculations. Dropped-lowest rules for total-points/individual-weight modes and automatic final-grade selection remain outside these calculation modes.

### Grade one assignment across the class

Use **My teaching → Section → Assignments → Grade assignment**. The worksheet keeps student names, current institutional IDs, earned points and excusals together, so faculty can grade an assignment without opening each student record. **Find student** accepts a name or institutional ID; score filters distinguish **Awaiting score**, **Scored** and **Excused**. A recorded zero is scored, and an excused mark is shown only under the excused filter. Search matches name/ID tokens and treats SQL wildcard characters as ordinary text.

Only active registrations appear. Results are paged at 50 students using enrollment identities, with one additional row to detect another page. Reads use the existing section/enrollment and assignment/enrollment indexes; they neither load the full class into the browser nor calculate every student's average or replay academic history. Another section's assignment scores cannot enter this worksheet. Assigned faculty need no general student-directory grant; an explicit gradebook manager can also use it. Student ownership alone never grants access to classmates' scores.

1. Enter points, leave a recorded zero as **0**, or clear the input to explicitly clear a mark. The displayed base, bonus limit, combined maximum and due date describe the assignment being graded. **Excused** retains the entered mark while omitting that work from the student's average.
2. Choose **Save changes**. Only changed rows are submitted, sequentially, with a progress bar and per-student results. Each row uses the existing atomic score save and required audit. This is an interactive foreground save, not a queued background operation; wait for its result before leaving.
3. If a row fails, saving stops and later rows are not sent. Earlier confirmed saves remain saved. A rejected value can be corrected without resending successful rows. For a conflict, lost access or an uncertain connection result, discard remaining local changes and refresh before retrying; the server may already have saved an unconfirmed request.

Each submitted row carries its displayed score version, assignment revision and enrollment identity. A changed score, assignment title/points/bonus/due date or replaced registration requires a refresh rather than silently grading under different assumptions. Active enrollment and current teaching authority are independently checked under the existing student/section locks. Required audit or authority failure rolls back that row. The page is deliberately not one whole-roster transaction; its result identifies confirmed saves instead of claiming all-or-nothing success.

Unsaved changes guard filtering, paging, opening another task, workspace navigation and closing the drawer. **Discard changes** restores the last confirmed values in this worksheet; it never undoes a server save. Refresh reads current server values. Browser navigation also prompts while work is unsaved. Saved rows remain visible until refresh, even if a saved change no longer matches the current status filter, avoiding unexpected row movement during entry. Paging uses the last applied filters, not unsubmitted search text.

Labels, native inputs, keyboard-accessible paging, an announced status, text error explanations and a labeled progress element support accessible use. Private responses keep CSRF, no-store and debug suppression protections. Marks stay in the current page's memory, without browser storage, exports, jobs or logs. Student portal feedback continues through the shared calculator; excusals, bonus limits and zero/pending distinctions retain their existing meaning.

This bundles assignment selection, class search, scoring, excusal, progress, partial-failure handling and stale-edit protection in the existing teaching workflow. It adds no schema, permission or event table. Working scores remain audited CRUD; final grades, academic credits, GPA, registration decisions, transcripts and financial history remain separate. Bonus-only tasks now share this worksheet; reviewed initial-grade suggestions now retain their accepted calculation inputs.

Fictional integration and HTTP checks cover multi-page uniqueness, active-only rows, section isolation, name/current-ID and literal-wildcard searches, zero/pending/excused marks, invalid filters, assigned-faculty authority, denied student reads, CSRF/private responses and stale assignment/score/registration protection. JavaScript checks cover the actual teaching entry point, changed-row payloads, progress, partial saves, uncertain outcomes, guarded navigation, committed filters and closing during a request. Full browser layout/screen-reader and production-load acceptance remain open. The configured application database was inspected read-only at migration `20261118000002` (20 journal events, no enrollments); no live rows or schema were changed.

### Take attendance for a class date

Use **My teaching → Section → Take attendance**. Choose the **Class date**, optionally find a student by name/current institutional ID or select an attendance filter, then choose **Load register**. The register starts without a selected date or invented marks. It shows at most 50 currently active registrations per page, using the same bounded identity search and cursor paging as assignment grading. It does not reconstruct which students attended or were enrolled on a past date. Dates must fall within the section's academic term; this workflow does not certify attendance against a published meeting plan.

Choose **Present**, **Absent**, **Late** or **Excused** for each student. **Not marked** means no mark has been recorded, rather than an inferred absence. **Fill unmarked as present** prepares changes only for unmarked students on the displayed page; it does not overwrite recorded marks, manual choices or other pages. Review the choices and use **Save changes**. An existing mark can be corrected, but cannot be cleared through this register. Attendance excusals and assignment excusals are separate decisions.

Attendance and assignment grading share one worksheet implementation for search, paging, labels, progress, changed-row saves, unsaved-change guards and explicit partial/uncertain outcomes. Saves remain sequential foreground requests: wait for confirmation before closing. Only confirmed saves become the local baseline. A failed row stops later requests; discard unresolved local edits and refresh after a conflict or an uncertain connection. A new date must be loaded before editing its rows, and unsaved attendance cannot be moved to another date by changing the date field.

Each mark carries its current revision and enrollment identity. The existing single-student editor and class register share the same atomic write, student/section locks, term/date validation, required audit and current teaching-authority checks. Only assigned faculty or explicit gradebook managers can use the class register. Student owners can read their own attendance through the existing private history feed, but cannot read the register or write marks. No general student-directory permission is required for assigned faculty.

Migration `20261118000003_AddSisAttendanceVersions` adds an integer correction counter, starting at one for existing marks. The revision now includes that counter, preventing an old correction from becoming valid again when a mark changes and is later changed back. Existing identities, dates and statuses remain as recorded; the counter does not invent earlier revisions or correction history. Open attendance editors from before the migration need a refresh. Migration reruns preserve current counters and marks; its DDL compiles for the five framework database dialects, with live multi-engine acceptance still open.

Attendance remains audited working CRUD. It does not automatically change final grades, GPA, credits, student standing, registration, financial aid or billing, and is not a formal attendance certification or replayable attendance history. No domain event, event table, background queue or medical-detail field is added. Any future consequential attendance determination will need its own retained evidence and institutional policy.

Fictional tests cover date/status/name filters, literal wildcard searches, page bounds, cross-date/section isolation, unmarked distinctions, changed-back corrections, active/replaced registrations, required audit/actor rollback, current owner/faculty boundaries and protected academic/financial facts. Actual HTTP checks retain CSRF, private/no-store responses and debug suppression. JavaScript checks cover date loading, page-only fill, returned correction revisions, partial saves and late responses. Browser layout/screen-reader and production-load acceptance remain open. The configured `nomadicjosh_sis` database was inspected and migrated; private comparisons preserved all 20 original journal events, original attendance fields, scores, academic records, settings and access grants.

### Attendance reporting and follow-up

Institution-wide Report Studio attendance reads require **both `sis:student:read` and `sis:gradebook:manage`**, plus the usual reporting permissions. Assignment to a section or ownership of a student record does not grant global reporting access. Faculty continue to use the existing section register and students their private attendance history.

Open **Reports → Report Studio → Start from a template**:

- **Recorded attendance** shows current working marks with student ID/name, section/term, class date and status.
- **Attendance by class date** groups section/date/status and counts distinct marks and students. Add typed date filters or calendar grouping as needed.
- **Attendance follow-up** starts with recorded Absent/Late marks. Choose date/section conditions explicitly before using the results for your institution's follow-up work.

The source has one row per currently recorded student/section/class-date mark. It is restricted to an existing active (`A`/`N`) registration for that same student and section. Closed registrations, deleted early-drop rows and registrations only in another section are excluded by the source's non-removable SQL condition, including when filters use OR, joins are optional, named copies are added or a population/export replaces output fields. Existing registration indexes serve the correlated check; no table, worker, per-row history replay or extra projection is added.

**Not marked is not absent.** Missing marks/dates produce no source row. Counts do not establish scheduled sessions, enrollment on an earlier date, attendance percentages, excuse reasons or formal attendance certification. Names, course/section/term labels and marks are current; corrections change dynamic reports. Attendance remains working CRUD and creates no official academic, financial or lifecycle decision.

Save an unsummarized dynamic follow-up report, choose **Use students → Choose students for messaging**, and select a shortlist. The existing population workflow deduplicates students across marks/dates, retains at most 25 choices, and verifies current report membership and source authority again at selection. Correcting all matching marks or closing registration can invalidate an earlier selection. Communications and person-directory permissions remain independently required. The next screen resolves current canonical accounts and opens the ordinary composer with **blank message content**; no absence details are automatically copied. Write the message, review recipients, confirm the queue and authorize background delivery separately. Selection and recipient lookup create no draft or delivery and send nothing. Later communications retain their own existing authorization/recipient checks; report membership is checked at the handoff, not continuously after a draft is composed.

Sharing does not grant access to the source. Static captures remain fixed private artifacts of the authorized capture, including if a registration later drops or a working mark changes. They require current source duties on later reads and keep existing expiry/retention controls; they cannot feed a live student shortlist. Ordinary CSV and complete encrypted background exports reuse the same report definitions, source restriction, private transport and bounded lifecycle. Protected reasons, actors, medical details, profile contacts, account addresses and raw events are not report fields.

Attendance reporting verification passed **92 focused PHP tests / 454 assertions**, a separate real-provider HTTP/CSRF/private-response flow, and **four distinct browser workflows** for the three starters and existing reviewed background messaging. Checks include recorded mark counts, date buckets, active-registration exclusion with OR/optional/named joins, source permissions on live/shared/static reads, stale selected populations after real corrections, early-drop behavior, fixed captures, fifty-row paging and complete encrypted export scoping. All five framework SQL dialects compile; 320-pixel browser reflow and automated WCAG checks pass. Commands used low priority, focused time bounds, a 96 MiB PHP cap and a single browser worker with bounded Node/renderer memory.

The configured development MariaDB count-only query succeeded with zero attendance rows and the existing twenty journal events. This required no migration, history conversion, source-data write or new access grant. Native populated/load acceptance and formal institutional attendance policies remain separate work.

### Category-weight setup and coverage

In **Gradebook setup**, choose **Category weights**, add named categories and enter percentages totaling 100%. Names are unique within the section; up to 20 categories are supported. Use **Find assignments** to place each included assignment in one category. Assignment choices are searchable and paged 50 at a time, with selections preserved across pages and filters. Removing a category explicitly excludes its former assignments until reassigned. Switching calculation modes preserves unsaved editor choices until saving; a saved mode switch clears irrelevant category/individual-weight settings.

For example, use **Quizzes 40%** and **Exams 60%**. Quiz scores of 5/10 and 45/90 give the quiz category a 50% average. An exam score of 80/100 gives the exam category an 80% average. The running average is `50% × 40% + 80% × 60% = 68%`.

Until a category has a recorded score, that category stays outside the running-average denominator. Once it has scores, its current average uses only its graded assignments. This is a running estimate, not a prediction that remaining work will earn the same marks. Coverage separately multiplies each positive category's weight by the fraction of its possible points with recorded scores. If only the 5/10 quiz has a score, quiz coverage is 10% and contributes 4 percentage points of overall grading coverage. Together with the graded exam, overall coverage is **64%**, while the running average is still **68%**. Recording a zero for the remaining quiz changes the category average and coverage; leaving it blank does not count it as zero.

An empty positive-weight category is permitted while faculty finish setup, but its weight contributes no coverage. Staff see an empty-category warning before saving; faculty and students see category names, weights, current averages, graded assignment counts and explicit empty/excluded labels. Thus a future final exam category cannot make a partially built gradebook look fully graded. Assignments without a category and work in 0% categories do not affect the overall result.

Category setup reuses the existing section revision, lock, audit, endpoints and calculator. Each membership is checked against that section's current bounded assignment list; duplicate membership, foreign assignments and stale edits are rejected. No student score or academic event is copied into setup. Migration `20261117000016` adds one nullable text column to `sis_gradebook_calculations`; existing total-points/individual-weight settings, revisions, scores, access grants and academic history retain their meaning without conversion or another event table. Category configuration has no automatic effect on final-grade review, Moodle intake, credit awards, GPA or transcript facts.

### Drop lowest scores within a category

Use **My teaching → Section → Gradebook setup → Category weights**. Each category has an optional **Drop lowest** count. **0** keeps every score and is the default for existing categories. Enter a whole number from 0 to 499, keep category weights totaling 100%, assign the coursework and save. Empty categories can have a planned drop count while faculty finish setup. Invalid counts have a labeled error and block saving; the server independently validates their type and range.

For each student, a positive-weight category omits up to that many lowest **graded percentages**, always retaining at least one graded assignment. A recorded zero is eligible; an ungraded assignment is never dropped or treated as zero. The omitted assignment contributes neither earned nor possible points to that category's current average or coverage. The category's weight does not change, and the underlying score stays recorded. Zero-weight categories and unassigned work remain exclusions, rather than being counted as drops.

For example, scores of **10/10, 5/10 and 8/10**, with **Drop lowest = 1**, produce `(10 + 8) / (10 + 10) = 90%` for the category. With another ungraded 20-point task, that category has **50% of its counted points graded**: the dropped 10-point task contributes no denominator, while the pending 20 points remain. The display still reports three of four assignments graded and separately identifies the one dropped score. The overall `graded` count describes included graded work; the separate `dropped`, `pending` and `excluded` counts explain the rest.

Ranking compares unrounded earned/possible ratios. Equal percentages omit the larger possible-point assignment first, then use stable assignment-ULID order when both percentage and possible points are equal. This makes the result deterministic across input ordering, renames and query pages. The final working percentage remains rounded to two decimal places. A category with too few graded assignments drops fewer than requested; it never becomes empty solely because of this rule. Score corrections and clearing a score recalculate the selection without changing the saved rule.

Faculty and students share the category/running-average explanation. **View dropped scores** expands a keyboard-accessible list showing assignment titles, recorded points and percentages from that calculation. Student score rows identify **Dropped from average**. Faculty's paged score rows show the category's configured rule; the average panel contains the actual omitted-score list for its calculated result. Pending/unassigned work and official course withdrawal remain separate concepts. Feedback is a current working calculation, rather than an issued academic snapshot.

This extends the existing category JSON in `sis_gradebook_calculations` with optional `drop_lowest`; existing three-field categories retain their original meaning without conversion. The same audited setup save, section lock, optimistic revision, assigned-faculty/gradebook-management authority and 500-assignment/20-category bounds apply. Saving also rechecks the current staff actor/authority after the required audit. An audit or authority failure rolls the settings save back. No migration, new table, event type, permission or roster-wide calculation is introduced.

Changing the rule does not post a final grade, award or remove academic credits, calculate institutional GPA, delete a score, change an enrollment or move money. Posted grades and their protected history remain as recorded. Reviewed initial-grade suggestions retain their own accepted calculation inputs; changing this working setting does not retroactively supply earlier evidence.

Verification uses fictional percentage/point mixes, zero and pending scores, exact-ratio/tie ordering, large requested counts, excluded/empty categories, category weights, malformed counts and changing scores. Integration checks preserve scores, posted academic facts, journal bytes and finance; owner feedback matches faculty feedback, other owners cannot read it, and an actor change during audit rolls setup back. Actual HTTP checks exercise framework CSRF, private/no-store responses, server validation and the student portal. JavaScript checks exercise editor defaults, persistence, accessible errors, membership/mode changes and text-only omitted-score details. Full browser layout/accessibility audits and production-scale load tests remain open. The configured application database was inspected read-only before implementation (20 events, no enrollments, migration `20261117000018`); no live data or schema was changed.

### Protect assignments and cap category averages

In **My teaching → Section → Gradebook setup → Category weights**, each category can enable **Cap category average at 100%**. In the assignment list, first choose a category, then enable **Protect from automatic drops** for regular tasks that must stay included, such as a final exam. These optional coursework rules use the existing assigned-faculty/gradebook-management authority. They do not grant or require the separate institutional final-grade comparison-policy duty; changing the final-grade comparison policy still requires that duty.

Protection narrows the category's automatic drop candidates. The configured count still means **up to** that many scores, using the existing exact percentage and tie rules. At least one graded regular task remains. A protected low exam can stay while a higher unprotected quiz is dropped; this is an explicit rule, not a search for the highest possible average. Pending work and excusals do not substitute for the last graded regular task. If every graded task is protected, none is automatically dropped. Protected work can still be explicitly excused under the existing score workflow.

Bonus-only tasks are already excluded from automatic dropping and cannot receive this protection. Unassigned work cannot be protected. Changing an assignment's category or excluding it clears its previous protection with an announcement; reassignment does not silently restore it. Search, paging and temporary calculation-mode changes preserve the current in-memory draft. A rejected save preserves entered rules. Remove protection in setup before converting a regular assignment into bonus-only work; both initial and final save checks prevent invalid protection after that conversion.

The category cap applies **after** excusals, drops and regular/bonus-only earned points, but **before** the category's weight. For example, a 50%-weighted category averaging 120%, capped at 100%, contributes 50 percentage points. An uncapped category averaging 80% with the other 50% contributes 40 points, giving 90% coursework feedback. Other categories can remain uncapped, so a category cap does not impose a ceiling on the whole gradebook. Empty categories, ungraded regular work and unapplied bonus points still require their ordinary review; enabling a cap does not manufacture an average or a complete gradebook.

Faculty and students see the same protected-assignment labels, protected counts and uncapped/applied category percentages. Recorded marks and bonus points remain visible. The institutional or section **final-grade comparison** policy is applied separately afterward when selecting a suggested official grade. It never changes the category's recorded points. Coursework feedback does not automatically post a grade, award credit or change GPA, enrollment or charges.

The current category JSON supports optional `protected_assignments` and `cap_at_hundred`. Their absence retains earlier behavior. No schema migration, permission, report, event type or parallel journal is needed. Setup remains audited CRUD with its existing section lock, revision and final authority/source checks. Accepted coursework-based grades retain the exact category rules and scores in existing protected evidence. Reviews reject later rule changes even when the suggested letter stays the same; final-audit changes roll the complete decision back. Original accepted retries and explicit evidence recalculation continue to use the original rules after later working edits. Curated review/history shows rule counts without assignment references. Existing 500-assignment/20-category and retained-evidence byte limits remain; oversized evidence requires ordinary manual grade review.

Qualification covers fictional exact calculations, pending/excused/bonus boundaries, invalid and cross-category protection, shared owner/faculty feedback, owner denial, type-conversion guards, stale reviews, final-audit rollback, retained evidence and retries. Browser checks cover saved/rejected drafts, search/paging, reassignment clearing, keyboard, 320px enlarged-text reflow, student feedback and accessibility scans. Configured PostgreSQL checks are read-only; populated new-rule workflows are qualified in isolated SQLite, not native production load.

### Bonus points on regular assignments

Use **My teaching → Section → Add assignment** or **Edit assignment**. **Possible points** sets the base denominator. **Bonus limit** is optional and defaults to zero; it permits earned points up to possible points plus the bonus. For example, **100 possible points + 20 bonus points** permits a score from 0 through 120. A recorded 115 gives **115%**, rather than changing the denominator to 120. A blank earned score stays ungraded; a recorded zero remains zero.

The assignment list shows the bonus limit. The score editor shows the base, bonus and combined maximum and enforces the displayed maximum. Server validation independently checks the limit and returns field-specific errors. The combined base/bonus maximum is **10,000 points**, represented as integer hundredths. Regular assignments have positive base points; optional [bonus-only assignments](#bonus-only-assignments) use zero base points and a positive bonus limit.

Bonus scores work with **Total points**, **Assignment weights** and **Category weights**. Total points retain the sum of graded base possible points in the running-average denominator. Individual weights retain the configured percentage weights. Categories retain their ordinary base-point denominator and configured weights. A working average can exceed 100%; it is displayed without an implicit cap or automatic conversion to an institutional grade. The faculty/student feedback explains that outcome and shows bonus points in counted work. Summing bonus points across differently weighted categories is a point count, rather than a percentage-point increase.

Drop-lowest rules rank the actual earned/base ratio, including any bonus. A dropped bonus score retains its original mark, but contributes neither base points nor bonus points to the current calculation. Unassigned and zero-weight work also contribute no bonus to the overall average. Private student score rows identify the assignment's bonus limit and any recorded bonus; the summary includes only counted work.

Editing possible points changes the percentages represented by existing marks. Editing the bonus alone changes what faculty may enter; it does not rescale a saved mark. Staff cannot reduce the combined limit below any existing score, and concurrent edits must use the current assignment revision. Bonus changes also invalidate a stale gradebook-setup revision, because that revision includes the assignment list. Staff can correct or explicitly clear a score under existing scoring authority before reducing a limit. Creation, editing and scoring recheck the current teaching actor/authority after the required audit and roll back on failure.

Assignments, scores and calculation configuration remain audited working CRUD. This feature does not post a final grade, change earned academic credit or institutional GPA, move money, change enrollments or rewrite protected history. Existing academic decisions remain separate. Reviewed initial-grade suggestions retain the calculation inputs explicitly accepted for that decision.

Migration `20261118000001_AddSisAssignmentBonusLimits` adds a non-null integer `bonus_hundredths` column with default zero to `sis_assignments`. Existing assignments keep their original score ceiling. It creates no event store, new permission or copied score/history table. The migration is retryable and retains existing nonzero limits on rerun. Its definition compiles for MySQL, PostgreSQL, SQLite, SQL Server and Oracle; compilation is not live locking/DDL certification for all engines.

The configured `nomadicjosh_sis` database was inspected before migration and the migration applied. Private before/after comparisons confirmed preservation of all 20 existing events, original assignment fields, scores, academic records, settings and role/user grants. Existing assignments received the default zero bonus. Fictional tests cover all calculation modes, null/zero/over-limit scores, drop/exclusion interactions, combined-limit edits, stale revisions, actor/audit rollback and owner-only feedback. Actual HTTP checks cover CSRF, private responses, paged assignment fields, score limits and the portal. JavaScript checks cover assignment defaults/editing, visible combined score limits, over-100 feedback and closed-drawer responses. Full browser layout/accessibility and production-scale load checks remain open.

### Bonus-only assignments

Use **My teaching → Section → Add assignment**, choose **Bonus-only assignment**, enter the maximum **Bonus limit** and a due date. The same editor maintains regular assignments, which may still have their own optional bonus allowance. Switching types preserves the entered regular base while the form stays open. Bonus-only work has zero base possible points and a positive score limit; it does not create a separate assignment table or duplicate score model.

Grade the work through the existing **Grade assignment** class worksheet or a student's **Grade & attendance** panel. The same score limit, enrollment/assignment/score revisions, explicit excusal, changed-row saves and real save progress apply. A blank mark stays ungraded, zero is a recorded mark and excused work retains its mark. Faculty and private student views identify **Bonus only** and display earned bonus points without inventing a standalone percentage or dividing by zero.

| Calculation | How bonus-only work applies |
| --- | --- |
| Total points | Add its recorded earned points to the numerator, with no new possible points. For example, 92/100 regular points plus 5 bonus points gives 97%. |
| Category weights | Place it with regular work in the same category. Its earned points increase that category's numerator without adding possible points. The existing category weight then applies. A bonus-only category cannot borrow another category's denominator; feedback identifies its unapplied bonus points. |
| Assignment weights | Regular weights must still total 100%. Give bonus-only work a separate maximum **Bonus percentage points** value. A 10-point bonus assignment set to 10 percentage points and scored 5 adds 5 percentage points to the normalized regular average. These increments do not grow when regular work is ungraded or excused. Combined bonus-only limits cannot exceed 100 percentage points. **Equal weights** distributes only regular weights and preserves bonus limits. |

Optional bonus work adds no required grading coverage or pending-required count. Feedback shows optional unentered scores separately. Zero or missing bonus marks cannot lower the running average; a calculation with no graded regular work has no average. Recorded bonus points without an applicable graded regular denominator remain visibly unapplied. Fully excused regular categories remain excluded from normalization even when a bonus mark is recorded. Zero-weight/unassigned work remains excluded under weighted/category setup.

Category **Drop lowest** compares regular work only, retaining at least one graded regular score. Bonus-only work is never dropped or used as the required remaining regular score. Existing regular bonus scores still participate in drop ranking by their earned/base ratio. Nothing deletes or rescales saved marks.

Editing between regular and bonus-only types in an individually weighted book requires first setting that assignment's weight to zero and rebalancing regular weights in **Gradebook setup**. This prevents silently interpreting a regular percentage weight as a bonus increment, or the reverse. Assignment revisions and score ceilings continue protecting concurrent edits and recorded marks. Changed assignment facts invalidate earlier setup revisions.

These are audited working-gradebook changes, with current teaching authority and required audit checked inside the same transaction. They append no academic or financial events and do not change final grades, attempted/earned credits, GPA, enrollment, charges or previously issued transcripts. Reviewed initial-grade suggestions now retain their accepted inputs; ordinary feedback does not post an official grade.

No migration is required: existing assignment/score/calculation fields already represent this policy. The configured application database was inspected read-only (migration `20261118000003`, 20 events, no assignments/scores); no live data was changed. Whole-book calculations retain the 500-assignment ceiling. Score pages and class worksheets remain bounded independently; individually weighted score pages classify only the configured assignment IDs rather than loading a whole book or replaying academic streams.

Fictional checks cover all three calculation modes, independent bonus weights, pending/zero/excused work, absent regular denominators, category drops, type conversion and saved-score limits, owner/staff separation, stale revisions, audit/actor rollback, unchanged official facts and oversized-book paging. Actual private routes exercise framework CSRF, provider wiring, assignment creation, score limits, worksheets and owner feedback. JavaScript checks exercise the type selector, separate weight totals, keyboard labels and shared presentation. Full browser/screen-reader and production-load acceptance remain open.

### Limit bonus-only contributions within a category

Implemented November 25, 2026. In **Teaching → a section → Gradebook setup → Category weights**, each category has an optional **Maximum bonus-only percentage points** field. It limits how much bonus-only assignments can add to that category's average. It does not change saved marks or their assignment score ceilings.

- **Blank** keeps the existing behavior: all eligible bonus-only earned points contribute when the category has graded regular work.
- **0** explicitly counts no bonus-only contribution in that category.
- **0.01–100.00** sets the maximum additional percentage points, with at most two decimal places. Limits in other categories remain independent.

For example, **90/100** regular points and **20** bonus-only points ordinarily produce **110%**. A **5.00** limit produces **95%**, retaining all 20 recorded bonus points. If that category supplies 40% of the grade, regular work at 80% plus a five-point bonus contribution gives an 85% category result; an independent 60% category at 100% produces a 94% overall average.

The calculation first applies regular-work drops/protection and excusals. It divides included bonus-only earned points by the remaining **graded regular possible points**, limits that additional percentage, then adds it to the regular result. The optional **Cap category average at 100%** runs next, followed by category weighting/normalization and the separate final-grade comparison policy. Fractional point allowances stay exact for grade comparison; display rounding does not determine the grade. With 50 graded regular possible points, a five-percentage-point limit permits 2.5 bonus points, rather than five raw points.

Bonus marks above the base maximum on a regular assignment are outside this bonus-only rule; the [regular-assignment contribution limit](#limit-bonus-from-regular-assignments-within-a-category) can be configured independently. For example, a regular assignment's 110/100 result stays 110% when the bonus-only limit is zero; the independent category or final-grade cap can still apply. Ungraded optional work creates no missing-required-work penalty. A category with no graded regular denominator still has no calculated average and visibly unapplied bonus work; a limit, including zero, never hides that missing evidence. Fully excused and zero-weight categories retain their existing treatment.

Staff and private student feedback show the configured limit, recorded bonus-only percentage-point contribution and the amount counted **before** the independent whole-category cap. Raw marks remain visible. Setup preserves the limit through assignment search, paging, rejected saves and reopening. Invalid/out-of-range values block saving with an accessible error; blank clearing and explicit zero remain distinct.

New suggested final-grade decisions retain the exact optional limit and original scores in their existing protected coursework evidence. Later working-policy changes can update the working average, while posted grades and original accepted retries retain their original values. A changed limit invalidates an unaccepted review even if it suggests the same letter grade. Final source/authority/audit checks remain atomic. Curated grade review/history counts identify categories with limits without exposing full historical score arrays. Earlier evidence without the optional key remains unchanged and is verified under its original unrestricted rule. No migration, new event type, report, grant or automatic grade decision is introduced.

### Limit bonus from regular assignments within a category

In **Teaching → a section → Gradebook setup → Category weights**, **Maximum regular-assignment bonus percentage points (optional)** limits the combined contribution of points earned above the base maximum on included regular assignments. It does not change the marks faculty can enter: each assignment keeps its own existing base and bonus score ceiling.

Blank keeps unrestricted regular bonus contributions. **0** counts none of those excess points; **0.01–100.00** permits that many additional percentage points, with at most two decimals. Limits are independent for each category and independent of **Maximum bonus-only percentage points**. Saving a category rule alone never posts a final grade, awards credit, changes GPA or recalculates an earlier accepted grade.

For example, regular scores of **110/100** and **80/100** contain 180 base-earned points plus 10 regular bonus points. With 200 graded possible points, the raw bonus adds five percentage points. A **2.50** limit counts five of those ten bonus points, giving **92.50%** instead of 95%. The original 110 and 80 marks stay visible. A zero limit gives 90%; blank gives the original 95%.

The calculation first applies excusals and automatic drops/protection using the actual recorded scores. It then splits included regular earned points into base-earned points (up to each task's base maximum) and excess bonus, divides that excess by the remaining **graded regular possible points**, and applies this optional limit. The independent bonus-only contribution is added under its own rule. The optional whole-category cap runs afterward, followed by category weighting/normalization and the separate final-grade comparison policy. A low base score is never reduced by a bonus limit. A dropped or excused score supplies neither denominator nor bonus; the limit does not change which actual scores are dropped.

Fractional permitted points remain exact through grade comparison. A five-percentage-point limit on fifty graded possible points permits 2.5 bonus points. Pending work does not enlarge the graded denominator. No graded regular denominator means no category average: a zero limit cannot manufacture an average or hide unapplied optional work. Fully excused and zero-weight categories retain their existing treatment. Other categories remain independent.

Faculty and private student feedback show the configured limit and recorded/counted regular bonus contribution before the whole-category cap. These percentage-point contributions may display rounded values; exact fractions govern grade decisions. Search, assignment paging, temporary calculation-mode switches and rejected saves preserve the private setup draft. Blank clearing and explicit zero remain distinct. Invalid/out-of-range values block saving with an accessible field error; the server independently validates integer hundredths. Controls use existing white category cards and keyboard/narrow/enlarged-text behavior, without browser storage.

Working setup remains audited CRUD under the existing teaching/gradebook authority, section lock, revision and final actor/source checks. New coursework-based final-grade decisions retain the exact optional `regular_bonus_cap_hundredths` rule and original scores in the existing protected evidence. A changed rule invalidates an unaccepted review even if the suggested letter stays the same; a change during the required final audit rolls the decision back. Original accepted retries and explicit evidence recalculation preserve the original rule after later setup changes. Curated review/history identifies the count of limited categories without exposing historical score arrays. Earlier absent rules stay absent and unrestricted. Existing assignment/category/evidence limits remain; no schema, event type, permission, report, notification or automatic academic change is added.

### Excuse assignment work for one student

Use **My teaching → Section → Grade & attendance → Assignment scores → Enter score**. Check **Excuse this assignment** and save. The currently entered mark remains recorded, including zero or a bonus mark, but the work is omitted from the student's running average and grading coverage. To include it again, uncheck the option and save. A blank mark remains distinct from a recorded zero; checking the option does not turn either into a zero or erase it. Clearing the mark field explicitly still clears the mark, while the excusal flag remains a separate choice.

This uses the same assigned-faculty/gradebook-management authority, active-enrollment check, student/section locks, score revision and required audit as ordinary mark entry. Students can read their own excusal and saved mark but cannot change it. Mark entry, excusal and re-inclusion commit atomically; stale versions, lost authority or audit failures leave the mark, flag and revision unchanged. The operational audit distinguishes excusing, including and ordinary mark updates, without collecting an excusal narrative or medical details.

The scoring API accepts an optional `excused` boolean. Omission or null preserves the current inclusion state; a new score defaults to included. Explicit `true` excuses the assignment and explicit `false` includes it again. An ordinary mark update therefore cannot silently clear an existing excusal. Earned points remain subject to the current assignment/bonus limit even when excused, and assignment edits still protect saved excused marks from an inconsistent lower limit.

**Total points** removes excused earned/base points from the running-average calculation. **Assignment weights** keeps the saved rubric weights but normalizes the remaining included work. **Category weights** removes excused work from its category's point totals. If a nonempty category's assignments are all excused for that student, the category is labeled **Excused for this student**, contributes no pending-category warning, and is removed from the grading-coverage weight denominator. An empty category remains unfinished setup, rather than being inferred as an excusal. An entirely excused book has no average, no pending work and zero grading coverage; it does not receive an invented passing result.

For example, a 60% category that is wholly excused and a 40% category with a recorded 80% result produce an **80% running average and 100% coverage of remaining work**. The saved 60/40 rubric is unchanged for every student. An excused assignment is never a drop-lowest candidate and contributes no bonus to counted work. Excusals remain visible even when the rubric also has zero weight or no category for that assignment; summary counts identify each such assignment once as excused, rather than counting it again as excluded.

Faculty and students share an **Excused** label, summary count and expandable list of excused assignments, with the saved mark or **No mark recorded**. These are private, current working-gradebook reads. This decision does not waive a required academic course or degree requirement, change registration, replace an official grade, award academic credit, change institutional GPA or alter billing. Existing final-grade decisions and their protected journal remain unchanged.

Migration `20261118000002_AddSisScoreExcusals` adds one non-null integer `excused` column, default zero, to `sis_scores`. Existing marks and revisions remain as recorded and included by default; no earlier excusals or historical events are invented. The migration retains existing flags on rerun. Its definition compiles for the five framework database dialects; live multi-engine DDL/locking acceptance remains separate work. The configured `nomadicjosh_sis` database was inspected and migrated, with private comparisons confirming that all 20 existing events, original score fields, assignment data, academic records, settings and access grants remained unchanged.

Verification uses fictional zero/pending/bonus marks, all calculation modes, wholly excused categories, excluded rubric membership, drop-lowest interactions, explicit re-inclusion, omission-preserving updates, stale versions and audit/actor rollback. Actual HTTP checks cover CSRF, private/no-store owner reads, invalid booleans and denied student mutation. JavaScript checks cover the saved checkbox/mark, explicit inclusion payload and text-only summaries/details. The existing 500-assignment bound remains; no whole-roster replay, new event store, automatic final-grade change or background process is added. Full browser layout/accessibility and production-scale load checks remain open.

## Second-person grade correction approval

Institutions choose the rule under **Students → Grade policy**. **Direct correction** is the default and keeps the existing reviewed correction workflow. **Require a different registrar’s approval** changes a posted-grade correction into a pending request. Initial grades retain their existing teaching authority. This implements one independent approval; it does not introduce an arbitrary approval-chain designer.

1. An authorized records officer opens the existing final-grade review, selects a retained institutional grade, enters the effective date and explains the correction. **Submit request** records the proposal while the original grade, earned credits, GPA inputs and transcript facts remain in effect.
2. A different authorized registrar opens **Students → Grade corrections**, selects the pending request and reviews its before/proposed grade, effective date and protected request reason. Assignment to a case does not grant access. The worklist is paged at 50 requests and reads indexed projections without replaying every student's history; selecting a case verifies that credit's bounded protected stream.
3. The reviewer chooses **Approve correction** or **Reject request**, supplies a decision reason, reviews the decision and explicitly confirms. Approval posts the requested grade through the same academic-credit calculation used by direct corrections. Rejection preserves the posted grade. The requesting officer can instead **Cancel my request**. Even a super administrator cannot approve or reject their own request.

The selected case, confirmation and revised decision show the actual student's [current directory-privacy notice](student-directory-privacy.md#privacy-during-independent-grade-correction), independently of previously opened records. Missing/mismatched case context or denied access clears private details and decision controls; detached replies cannot reopen a closed case. Edits made while a review is pending require a fresh review. A failed privacy-status read grants no disclosure permission and creates no academic hold. Existing grade authority and protected correction/receipt rules still govern acceptance.

The authority requirements are deliberately separate:

| Task | Required permission |
| --- | --- |
| Request a correction, read a case or view the pending worklist | `sis:gradebook:amend` and `sis:student:read` |
| Approve/reject another officer's request | Both permissions above and `sis:gradebook:approve` |
| Cancel a pending request | The requesting officer, still holding amendment and student-read authority |
| Correct or approve a recorded withdrawn grade | The corresponding correction/approval duties above, plus `sis:gradebook:closed` |
| Configure the institutional rule | `sis:gradebook:policy` |

The two new permissions are protected system definitions. Migration `20261117000017` adds them without granting them to any existing role or person. Assign the independent approval duty to the appropriate registrar staff. Super administrators retain their general access, subject to the explicit self-review prohibition.

A policy change invalidates an unconfirmed correction review, preventing an older direct-correction screen from bypassing newly required approval. Turning approval off does not approve, cancel or bypass existing requests; those requests must still be approved by a different authorized registrar, rejected or cancelled. Only one request may remain pending for a credit. A changed grade, completion date or other accepted academic fact prevents approval of an outdated proposal; staff can still reject or cancel it and prepare a fresh correction.

Decision reviews expire after 20 minutes and are bound to their actor, request, outcome and retained proposal. **Change review** retains the entered decision and reason. Exact successful retries return their original receipt, including after expiry or later academic decisions, without reopening the request or overwriting a newer grade. Missing or altered request projections stop selected-record verification; they cannot silently create a new baseline. Audit failure, authority loss, policy drift or concurrent academic changes roll back the entire affected transaction, including events, projections and receipts.

`GradeChangeWasRequested` and `GradeChangeWasResolved` append to the existing academic-credit stream in the single `sis_history_events` journal. They preserve the requester, requested grade and original grade, effective date, policy reference, resolution actor, outcome and protected reasons. Request/cancellation/rejection events do not change the academic-credit projection version or posted grade. Approval changes that version once, retaining the previous academic facts and the original completion date. For an older untracked graded record, the actual submission observes its existing facts and establishes stream routing without rewriting the grade or its revision. Earlier decision authors and times remain unknown. Earlier events remain unchanged; there is no automatic conversion or invented request history.

The migration adds the small CRUD policy table `sis_grade_change_policy` and the reconstructible routing/worklist projection `sis_grade_change_requests`, whose proposal detail is encrypted. These are not parallel event stores. The worklist withholds request reasons; the selected registrar case discloses them only under current staff authority. Ordinary student/faculty grade history can identify request activity but does not expose a proposed grade, staff identity or protected request/decision narrative. Public reporting is not given a raw request or event source. Existing issued transcript artifacts remain immutable; preparing a later transcript uses the currently accepted academic facts.

Closed-enrollment replacements, transfer-award identity changes, additional approval stages and external approval notifications are not implemented by this workflow. Once submitted, the pending request remains durable after the browser is closed and can be reviewed later.


### Recover an individual grade confirmation

Initial posting, direct corrections, combined grade/credit-unit corrections and independent request decisions use the shared private confirmation controls. **Submit request** leaves the posted grade and quantities in effect until a different authorized registrar approves; rejection and requester cancellation preserve that record. The student's private final-grade notice opens the current accepted record and excludes staff reasons and proposal evidence.

**Change review** is locked while a confirmation is pending or its result is uncertain. Escape, close and workspace navigation cannot discard that unresolved confirmation. **Retry original request** sends the exact original proof; it never creates a replacement review or silently adopts another version. The confirmation remains recoverable until a real current grading-context/request read also succeeds. Even a conflict from that follow-up read leaves the accepted command uncertain to the browser and retains its original retry. Access denial clears the private task and named privacy context.

A definite command refusal disables that obsolete confirmation. **Change review** explicitly reloads the actual current record and retains the chosen grade, effective date, reason, optional credit quantity/selection or independent decision. A failed explicit refresh keeps the existing comparison and draft available for another refresh; access denial still clears private details. A coursework suggestion is retained only when its revision and selected grade still match the freshly read suggestion; changed inputs require a deliberate new choice. Resolved requests show their current status without reviving decision controls. Edits during a pending review invalidate the earlier reply; inactive/replaced tasks ignore delayed results and start no follow-up private read.

These controls reuse the existing academic writers, expiring proofs, independent duties and original receipts. They create no new event, schema, permission grant or automatic student-account adjustment. See the [connected grading qualification](student-browser-qualification.md#final-grading-correction-and-independent-approval-bundle) for the actual owner/officer continuations and remaining acceptance limits.

### Verify a final grade submission

Keep the **Grade submission reference** from review. If confirmation is interrupted, choose
**Check saved grade submission**. When the receipt opens, use **Continue grading**. If the
check cannot find a receipt, keep the review open. A missing receipt does not prove failure.

After closing the tab, open the same student's **Grade history**, choose **Find saved final grade
or request** and enter the reference. The original submitter needs current grading access for
that action, including any additional permission for a credit change or withdrawn enrollment.
The check records an audit entry and leaves grades, charges and notifications unchanged.

A saved request shows the proposed grade and any submitted credit change, even after approval,
rejection or cancellation. **Current academic record** shows the posted grade, attempted credits,
and the status of that specific request at the time of the check. Use the separate decision
lookup below to verify the original approval, rejection or cancellation by its reference.

### Find the original grade correction decision

Keep the **Grade correction request reference** and **Grade correction decision reference** shown
during the resolution review. After an interrupted confirmation or required current-record read,
**Check saved grade correction decision** opens the accepted approval, rejection or cancellation
without resubmitting. A missing or temporarily unavailable result leaves the original command
available for retry.

The queue, review and saved receipt keep the selected student and request in scope. The confirmation must match the reviewed outcome, grade and decision reason. If the reply identifies a different operation, use the original decision reference to check what was saved.

After reopening **Grade corrections**, choose **Find saved grade correction decision** and enter
both references. Only the original resolving account with current duties can retrieve it.
Approvals retain the independent approval, withdrawn-grade and credit-unit duties where applicable.
Only the requester can retrieve a cancellation they recorded. The receipt shows its original
outcome, recording and effective times, and the recorded grade for an approval. It excludes
the review reason and proof. The original approval stays readable after a separate later grade
correction. A receipt lookup is audited but posts no grade or notice and changes no credits,
registration or charges. Removed attempts remain outside this lookup.

## Correct a withdrawn grade

Authorized registrar staff use **Students → Student record → View transcript → Correct withdrawn grade**. This action is available for a withdrawn institutional enrollment. Inconsistent quantities require the explicit reconciliation review below. When its grading definition is missing, the action is **Resolve withdrawn grade**, with the evidence review described below. It reuses the final-grade editor, review and confirmation, and the institution's direct-correction or independent-approval policy. The editor and confirmation explain the withdrawal boundary before staff commit a change.

Select the corrected grade from the record's retained institutional grading publication, provide an effective date and a reason, then review and confirm. The selected definition determines GPA treatment. For example, changing W to a GPA-counting D can change quality points, while the enrollment remains withdrawn and earned credit remains zero, even if D ordinarily earns credit. A withdrawn attempt cannot satisfy registration prerequisites as a completed course. The original grade, drop decision and their effective/recording dates remain in protected history.

This workflow requires both `sis:gradebook:amend` and `sis:student:read`, plus the independent `sis:gradebook:closed` duty. Under the approval policy, the different approving officer also needs `sis:gradebook:approve` and `sis:gradebook:closed`. Existing rejection/cancellation duties still allow an authorized officer to clear a pending request after withdrawn-grade authority is removed; they do not post the proposed grade. Super administrators retain universal authority and remain subject to the self-approval prohibition.

An ordinary grade correction keeps the same credit identity, enrollment status, attempted units, pursuit attribution, completion dates, seat outcome and charges. Attempted units change only through the separate credit-unit duty and explicit review below. It does not restore an early drop removed during add/drop, reopen an enrollment, move a record to another term or award credit. Missing definitions require the explicit evidence review below; the editor never assumes that a displayed W identifies a known grading definition. Inconsistent earned credit or quality points require the explicit reconciliation confirmation below; an ordinary grade review cannot silently normalize them. Wider closed-record replacements remain unfinished.

A direct correction uses the existing final-grade event; an approval request uses the existing grade-request event. Their protected `withdrawal_grade_correction` metadata marks this explicit scope, and replay validates that the credit was withdrawn with zero earned credit and either a known grade or zero quality points for an unknown definition. Approval derives its scope from the original request. These facts append to the same academic-credit stream in `sis_history_events`; no event or worklist table is added. An older untracked row first receives an observation of the actual known facts, followed by the real decision/request. Earlier authors, action times and missing policy provenance stay unknown.

Reviews retain the existing 20-minute expiry, actor binding, expected-version checks, locked student/section scope and atomic event/projection/audit/receipt transaction. A stale confirmation cannot overwrite a later grade. An exact completed retry returns the original result without changing the newer grade. Effective dates use the existing enrollment-date-through-today boundary; they do not establish an unknown original withdrawal date. Issued transcript artifacts remain unchanged.

Migration `20261117000018_AddSisWithdrawnGradePermission` adds only the protected permission and its reflexive implication. It grants no role or user access and converts no history or academic data. Assign this duty deliberately to the appropriate registrar staff. Verification uses fictional direct and independently approved withdrawals, older unknown history, removed early drops, stale reviews, audit/authority rollback, actual CSRF-protected private routes and JavaScript controller checks. Browser layout and a complete institutional closed-record replacement workflow are not covered by these checks.

The configured `nomadicjosh_sis` database was inspected and migration `20261117000018` applied. Comparison confirmed that all 20 existing journal events, recorded grades, approval settings, requests and role/user grants remained unchanged. No live student grades were changed during verification.


### Resolve a missing withdrawn-grade definition

An earlier W display can identify withdrawal status without identifying a grade definition. **Resolve withdrawn grade** uses the same registrar editor and permissions. It requires a correction reason explaining institutional evidence and the explicit confirmation **I verified the grade against institutional records**. The checkbox is required in the browser and independently enforced by the server. This is a decision recorded now, rather than a claim that the selected definition was used at the original withdrawal.

The editor shows **Unknown definition** as the earlier grade and explains the gap. Where registration retained a grading policy, choices remain bound to that policy even after today's scale changes. Where no policy or grade was retained, staff explicitly choose from the available current global/program policy, with the normal pursuit choice when necessary. A suitable published grading scale must exist. This choice does not backfill missing earlier grading provenance or reattribute the work to a new pursuit.

The institution's second-person approval rule also applies here. Missing a grade ID does not turn a withdrawn record into an ordinary initial faculty grade or supply a default reason. A request retains `before_grade: null`, and the worklist and selected case show the unknown definition. Until approval, the academic projection keeps its null grade and original revision. Rejection or cancellation leaves it that way. Approval records the selected definition, increments the credit revision once and keeps withdrawn status, zero earned credit, enrollment, pursuit, dates, seat outcome and charges. The definition controls GPA treatment.

The existing event contract now permits an explicitly null prior grade; the aggregate permits it only in the protected withdrawn-correction scope. Existing events, grade snapshots and receipts retain their original values. For an older row without a stream, the first accepted command observes its actual null grade and known quantities before recording the real decision/request; it does not invent a prior definition, author or action time. Both facts and the required audit commit atomically. No new journal, table, permission, migration, automatic conversion or live academic-data update is needed.

Verification covers tracked and older records in direct/approval modes, required evidence and reason, retained policy after re-publication, permission denial, rollback of older observations after audit failure, inconsistent evidence and unflagged replay rejection. The shared HTTP check exercises CSRF protection, evidence validation, private responses and independent approval using fictional records. JavaScript checks cover the unknown-definition display, required labeled checkbox, preserved evidence notice/entries and the approval case; a full browser layout review remains open. The configured application database was inspected read-only before implementation (20 events, no enrollments, migration `20261117000018`).


### Correct institutional credit units with a grade

Open the existing **Review final grade** or **Correct withdrawn grade** editor from the student's transcript or an authorized section roster. Staff with `sis:academic:credits:amend`, `sis:gradebook:amend` and `sis:student:read` can choose **Correct credit units** and enter **Corrected attempted credits**. A withdrawn record additionally requires `sis:gradebook:closed`. Ordinary faculty grading and ordinary grade-correction/approval duties do not grant credit-unit correction.

The option starts unchecked, and its amount field stays hidden and disabled until selected. Leaving it unchecked sends no amount and preserves existing units. Enter a different value from **0 through 999.999**, select the evidence-supported retained grade and explain the correction. A known posted grade is required; ungraded records and withdrawals with a missing grade definition must resolve their grade evidence first. This is a correction to this student's institutional academic record, not an edit to the course definition or an implementation of variable-credit registration.

One review shows the grade and before/after **attempted credits, earned credits and GPA quality points**. The selected retained grade determines earned credit and GPA: a passing active attempt earns the corrected units, a non-passing attempt earns zero, and a withdrawn attempt always earns zero. GPA quality points use the corrected attempted units and the selected grade's retained point value/GPA flag. For example, correcting an active passing A from three to four credits at 4.0 points gives four earned credits and sixteen quality points. The same A on a withdrawal still earns zero credits. An explicit zero-unit correction produces zero earned credit and quality points.

**Change review** preserves the selected grade, credit-unit checkbox, entered amount and reason. Confirmation records the grade and units together in one academic decision and one transaction. Under the institution's independent-approval policy, submission leaves both original values in effect. The existing worklist identifies the proposed unit change without replaying a student stream for every queue row; the selected case retains its original/proposed quantities after later resolution. A different approving registrar needs the credit-unit duty as well as the existing approval/correction permissions. Rejection or cancellation preserves the original grade and units and does not require the duty to approve units.

The correction preserves the academic-credit identity, course/publication references, source dates, program pursuit, enrollment/seat and original charge. It does **not** recalculate or reverse billing automatically; review any financial adjustment through Student accounts. A catalog publication remains evidence of the definition used; this attributed student-specific correction retains the reason for the different actual units without rewriting that publication. Transcript preparation and current academic calculations read the corrected credit version. A previously prepared transcript becomes stale for current release, while its protected original remains readable and unchanged.

A withdrawn record with inconsistent quantities additionally requires the existing explicit reconciliation confirmation below; both changes share the same review/approval. Ordinary reconciliation still cannot change attempted units without the extra duty. Missing/unknown earlier evidence stays unknown. A first accepted correction on an older untracked posted row observes its actual grade and quantities before the new decision; tracked projection disagreement is never treated as an untracked baseline.

New reviews use the existing twenty-minute expiry, actor/enrollment binding, expected stream/credit versions, student/section locks and required audit. Confirmation and approval recheck credit-unit authority, including at transaction completion. A stale review, expired proof or failed audit rolls back the whole grade/unit change. An exact accepted retry returns its original receipt after later grade/unit corrections or expiry without replacing the later facts; it still requires current authority. Accepted unit corrections appear in the curated academic history; proposed pending units and protected reasons remain outside ordinary history.

The existing grade-decision/request/resolution events carry a strict `credit_unit_correction` metadata value with earlier/new attempted thousandths. Earned-credit/GPA arithmetic is shared by ordinary grade decisions, unit previews and withdrawn reconciliation. Immutable event payloads and accepted receipts keep their formats; no new event type, event table or academic column is added. The encrypted worklist projection retains the small derived unit reference so its bounded queue does not replay each record. Selected history verification checks that reference against the journal.

Migration `20261119000001_AddSisCreditUnitCorrectionPermission` adds the protected system permission and its self-implication, with no automatic role or user grant. It refuses a conflicting custom permission and can be retried. Assign the new duty deliberately to the appropriate registrar officers; super administrators retain their existing universal authority. The migration was applied to the configured `nomadicjosh_sis` database after bounded inspection. Before/after fingerprints matched all twenty existing journal events and existing role/user grants; no academic rows were changed. Fictional checks cover combined grade/unit decisions, separate authority, independent approval/rejection/cancellation, zero units, withdrawn work, older observations, audit/authority/expiry rollback, stale reviews, original retries, transcript invalidation, actual private/CSRF-protected endpoints, mobile reflow and automated accessibility. Variable-credit policies, enrollment reopening and operational recovery remain separate work; course and posting-term corrections are described below.

### Reconcile recorded withdrawn-credit quantities

Use **Students → Student record → View transcript → Correct withdrawn grade**, or **Resolve withdrawn grade** when the definition is unknown. The same editor is available from the section's all-registration roster. This workflow requires `sis:gradebook:amend`, `sis:student:read` and `sis:gradebook:closed`; ordinary faculty access is insufficient.

If the record has earned credit despite withdrawal, or its GPA quality points disagree with the retained grade, the editor shows **Recorded credit quantities**. Select the evidence-supported institutional grade and explain the correction. Check **I verified the withdrawn credit quantities against institutional records** before reviewing. If the earlier grading definition is missing, the separate grade-evidence checkbox is also required. Neither checkbox implies the other. Merely opening the editor or reviewing changes no quantities and records no academic decision.

The review shows attempted credit, earned credit before/after, and GPA quality points before/after. Earned credit is set to **zero**. Quality points use attempted credit multiplied by the selected definition's grade points when that definition counts in GPA; otherwise they are zero. For example, three attempted credits with a retained 1.0-point GPA grade produce 3.0 quality points and zero earned credit. Selecting a grade that normally passes never awards credit to the withdrawn attempt. Attempted units, enrollment/withdrawal, seat outcome, pursuit, dates, course reference and charges remain unchanged.

**Change review** preserves the selected grade, reason, evidence confirmations and recorded-quantity notice. Under the institution's independent-approval policy, submission keeps the existing grade and quantities unchanged. The existing registrar worklist retains the original quantities and proposed result, including after later resolution. A different authorized approver with closed-record duty reviews those values and the evidence before approval. Rejection or cancellation leaves the original inconsistent values in place for further records-office review.

Confirmation retains the same grade-decision/request/resolution events and transaction as other corrections. A protected scope flag records the explicit quantity reconciliation; it cannot authorize an active enrollment or weaken normal initial grading. New confirmations require current authority, actor-bound unexpired review, unchanged academic facts and versions, and the required audit. Events, observation, projection, request and receipt roll back together when those checks fail. Exact accepted retries return their original result after expiry or a later grade correction, preserving the later quantities. The curated academic history identifies accepted reconciliation without exposing protected reasons, actor identities or proposed pending values.

An older untracked record receives an explicit observation of its actual values, including the incorrect quantities, before the real correction or request. The original is not rewritten as though it had always been correct. A tracked projection that disagrees with its protected history is **not** an eligible older observation: staff must investigate that disagreement through the existing integrity process. Negative/out-of-range quantities, unrelated identity/status problems and removed early drops remain outside this narrowly scoped correction. Course-publication and source-date reviews remain unavailable until the grade and quantities are consistent and pending corrections are resolved.

This feature adds no table, migration, event type, parallel journal or background repair. Existing recorded events and accepted receipts retain their formats and original facts; an unaccepted older review lacking the required reconciliation must be refreshed. Previously issued transcript artifacts remain immutable, while current transcript preparation uses the updated academic source versions. Verification uses fictional older records and actual private/CSRF-protected routes, with independent approval, stale/expired/foreign reviews, permission/audit failures, exact retries, preserved originals, mobile reflow and automated accessibility checks. No live institutional rows are changed. Wider enrollment reopening, variable-credit registration and operational history reconstruction remain separate work; course and posting-term corrections are described below.

## Find roster students and unfinished grading

Section rosters now share **Student name or institutional ID** search and **Roster view** filters across My teaching and staff section screens. Use **Apply filters** to search or switch between all and active registrations. Assigned instructors and staff with grading authority can additionally choose **Not yet graded** or **Graded**; those grade views include active registrations only. Missing grades on closed/withdrawn records remain available through the all-registration view and the existing authorized correction workflow.

Search matches name words or the institutional ID, with literal wildcard characters and parameterized queries. Filtering happens before the existing 50-record limit and continuation cursor. The applied scope is shown above the results; editing the search box does not change results or an export until filters are applied. **Export roster page** uses the exact applied scope and page, including existing formula escaping and private/no-store transport.

Returning from a selected student's grade/attendance screen restores the section's applied search and roster view, restarting on its first matching page so completed work can leave the ungraded queue. Up to 20 recent section filters stay in memory only, without browser storage or saved personal lists. Responses to a detached roster do not repopulate its old screen.

Registration-only roster authority does not grant grade visibility or grade-status filtering, including through exports. Signed-in actor and section/grading authority are checked again after the query. Current roster filters read academic projections; they do not certify historical integrity or decide whether a grade can be posted. Selecting an academic record still uses the existing private, history-verified review and confirmation. Search/export appends no event, changes no grade and needs no schema migration. This bundle leaves live institutional data unchanged.

### Work through ungraded students

In **My teaching** or an authorized section roster, choose **Review ungraded** to work through active registrations without a final grade. The queue uses the roster's applied name/ID search; it always looks for ungraded students, regardless of the selected roster view. It fetches one bounded roster page at a time and opens only the next student's existing grading review. It does not replay a whole class or post grades in bulk.

The student's name, institutional ID and section remain visible in the editor and confirmation, including after **Change review**. Staff explicitly choose a grade, optionally select an available coursework suggestion, review and confirm. Only a successful confirmation opens the next student. Grade selections, decision notes, coursework evidence choices and program-pursuit choices do not carry forward. The registrar's transcript correction entry uses the same identity display and existing correction permissions.

Use **Skip student** when a record needs investigation, a grading scale is missing, or the applicable program cannot yet be selected. Skipping does not change the student's grade or add an academic decision. A grade posted by another authorized user before the selected context loads is displayed without opening a correction. If it changes after review, the existing expected-version check governs confirmation. Separate program selection, retained grading definitions, academic history verification, faculty/registrar authority and institutional correction approval continue to use the existing services.

At **End of this pass**, **Restart queue** checks again from the beginning. Skipped records and new registrations before the continuation cursor can remain ungraded; reaching the end does not certify that the whole class is graded. **Back to roster** restores the applied filters. Closing or leaving the drawer prevents a late successful response from reopening it; an already accepted grade remains recorded. If a confirmation response is interrupted, retry that same confirmation to obtain its original result without posting the grade again.

The queue stays in browser memory without persistent browser storage. This implementation adds no job, event type or migration; validation leaves live institutional data unchanged. Each confirmed grade continues through the existing protected academic event, projection and operation receipt in one transaction. Normal queue reads use current roster projections; they do not certify historical integrity.

Validation uses fictional fixtures: focused PHP tests cover roster access, grading policies, coursework evidence, history, concurrency and original-result retries; single-worker browser checks cover search persistence/export, individual queue confirmations, interrupted-response retries, skipped/missing-scale records, program selection, late replies, existing correction flows, mobile reflow and automated accessibility. Broader manual accessibility review and production-scale database/load verification remain separate work.

### Review final grades across a class

Open **My teaching → a section → Final-grade worksheet**. Authorized staff can also open it from a section roster. It starts with the roster's applied name/ID search and active ungraded registrations. Pages show at most twenty students. Initial page reads use the roster projection; they do not replay every student's academic history. **Load grade choices** prepares this page sequentially, or **Load choices** prepares one student on demand.

The worksheet and **Review ungraded** queue verify the returned section, search, grade filter and cursor before showing students or loading grade choices. A mismatched roster clears the private grading view.

If a worksheet page read fails, **Retry page** uses the original search and cursor. The earlier page stays visible with editing and posting paused. **Keep current page** resumes that page. Unposted grade selections must be resolved before paging, and the selected page changes only after a successful read.

Choose each student's grade from that record's applicable retained scale. Nothing is selected automatically. When the grading context needs a program pursuit, choose it for that student and load its choices; the selection is not carried to another student. A missing scale, already posted grade or changed enrollment is identified without turning the row into a correction. **Use coursework suggestion** is optional and explicit; a later manual grade selection removes the coursework evidence claim. The existing server calculation and its protected evidence remain authoritative.

**Review selected** prepares only selected rows and posts nothing. The combined review shows student names/IDs, grades, grade points and effective dates, explicitly identifying unknown earlier history. Recording an older untracked record's first grade observes its current facts rather than inventing earlier decisions. **Revise grades** preserves selections and returns keyboard focus to the first unposted grade. Reviews still have their individual twenty-minute expiry and current-source checks. Initial-only reviews reject posted records even when the operator has correction permission. Browser grade reviews now require the displayed `enrollment_id`; a drop/re-registration cannot redirect that review to another attempt with the same student/section or numeric revision. The individual editor and queue share that enrollment check.

**Post reviewed grades** confirms students sequentially using the existing grade command. Each successful row has its own protected academic event, projection, required audit and durable retry receipt. This is not one transaction covering an entire class. A rejected or interrupted confirmation stops later requests, keeps confirmed successes visible and reports the exact number confirmed posted. The progress bar counts acknowledged results. For an unknown outcome, **Retry confirmation** resends the same student's original proof; it does not create another review, repeat earlier successful rows or infer that a missing response means failure. Uncertain rows cannot be discarded as though they were unposted.

Keep the worksheet open until posting finishes. It does not enqueue the remaining class. Navigation is guarded while selections or unconfirmed results remain; **Discard selections** clears unposted choices while keeping confirmed grades. Refreshing finds remaining ungraded work; an empty page does not certify that the whole class is graded. A dismissed screen cannot send later confirmations or reopen itself when a response arrives. Tokens and student drafts stay in memory, with no persistent browser storage.

Assignment scores and dated attendance retain their existing worksheet behavior and share the navigation guard. Posted-grade corrections, independent registrar approval, institutional academic dates and transcript preparation retain their separate established reviews. No grading/finance policy, schema, event format, journal or live institutional data is converted by this bundle. Fictional checks cover independent outcomes, enrollment identity, initial-only grading, stale/expired/unauthorized confirmations, partial and unknown responses, source choices, coursework claims, literal text, narrow-screen reflow and automated accessibility. Production-scale load and manual assistive-technology acceptance remain open.


## Correct academic placement without moving registration

[Academic details](academic-completion-dates.md#correct-an-academic-posting-term-with-the-source-dates) combines the academic posting term and editable source dates in one registrar review. The original enrollment/billing term remains the registration reference, including after later grade, credit-unit, course-publication and date reviews. Current academic work and transcript preparation use the corrected posting reference and retained code. A separate protected placement duty controls this action; withdrawn work also requires closed-record duty. Pending grade requests block posting changes. All changed facts, projection updates and required audits commit or roll back together in the same academic-credit stream. Original confirmations and issued documents retain their earlier results.


## Correct the awarded course

Use **Students → Student record → View transcript → Course publication**, or **Correct final grade → Correct awarded course**. Authorized staff can correct the academic course and its exact published version together. The same `AcademicCourseService` coordinates this review and the earlier unknown-reference acceptance; this does not add another correction screen, journal or current domain model.

This action requires `sis:academic:course:amend`, `sis:gradebook:amend` and `sis:student:read`. Withdrawn attempts also require `sis:gradebook:closed`. A verified posted grade and consistent academic history are required. Resolve missing grade evidence, inconsistent withdrawn quantities and pending grade requests first. Unknown-reference acceptance remains available under its earlier authority, but cannot replace a known inception reference or bypass the new duty after an awarded-course correction.

Choose another publication of the current course, or use **Find another course** to search current identity labels by code/title. Search requires text, returns at most twenty choices per page and does not replay the course catalog. After **Use course**, choose its exact immutable publication. An inactive course can still supply a valid historical publication. Course identity labels are search aids; the published definition supplies the accepted code and transcript title. Changing the candidate preserves the reason and effective date but requires a new publication choice.

Enter the effective date and source evidence, select **Review course change**, check the before/after labels, then **Confirm course change**. **Revise course change** preserves the draft. Reviews expire after twenty minutes, and a changed academic record needs a fresh review. Wrong-course publications, unchanged references, stale/foreign reviews, permission loss and failed required auditing cannot alter the award. An accepted retry returns its original receipt after later corrections or expiry without undoing newer facts.

The correction changes the current awarded course/reference on the same academic-credit identity. It does not create a second award or enrollment. It preserves the original section, course and course publication, offering dates, registration/billing term, academic posting term, pursuit attribution, final-grade definition, attempted/earned credits, GPA quantities, completion and charges. A withdrawn attempt stays withdrawn with zero earned credit. This is a correction supported by institutional evidence, not a reusable course equivalency or a substitute for a pursuit-specific degree exception.

`InstitutionalCourseWasCorrected` records the previous/new course identities and exact publication references, accepted labels and decision lineage in the existing academic-credit stream. Trusted actor, reason and effective time remain protected context. Its event, current credit/publication projections, receipt and required audit share one transaction. Projection disagreement is rejected rather than adopted as a new historical baseline. Earlier events and accepted confirmations keep their recorded facts and formats.

Current transcript preparation, academic work, prerequisite checks and degree matching consume the corrected academic course. Already issued documents keep their immutable bytes; changed current sources require fresh preparation. Repeat-GPA comparisons still use the original offering's instructional period, even after course or academic posting-term corrections. The verified internal work view carries the original registration references separately, so a corrected course does not pretend it was taught in a different section or term. Ordinary reports keep reading indexed current projections without event replay.

Apply `20261119000003_AddSisAwardedCourseCorrectionPermission`. It creates only the protected permission and its self-implication, refuses a conflicting custom permission and grants no role or user additional access. The existing projections and single journal are reused. The migration was applied to the configured `nomadicjosh_sis` database after bounded inspection: all twenty existing journal events and existing role/user grants retained matching fingerprints, and the academic-credit count remained unchanged. Enrollment reopening, withdrawn/removed-credit reinstatement, variable-credit registration policies and wider reconciliation remain roadmap work.

The existing course-publication review accepts optional `course_id` to explicitly request this correction; `/choices/` uses the same explicit target, and `/courses/` adds authorized bounded search. Omitting `course_id` retains the unknown-reference acceptance contract. `/commit/` accepts only the protected review token. All browser operations retain CSRF, actor/student/section binding, private/no-store responses and debug suppression. Reasons and tokens remain in form memory, with no browser storage.

### Recover a course or source confirmation

Course-publication acceptance, awarded-course correction and the [academic date/posting-term editor](academic-completion-dates.md#recover-an-interrupted-date-or-posting-term-confirmation) share private confirmation recovery. If a confirmation reply or its required current-record read fails, use **Retry original request**. The exact original proof stays in page memory; revision, Escape, close and workspace navigation remain paused until its result can be verified. A successful retry cannot repeat the academic decision or overwrite later facts.

A definite refusal disables the obsolete confirmation. **Revise course change**, **Change course publication review**, **Revise details** or **Revise dates** reads the actual current record before opening the retained draft for fresh review. Course revision also refreshes the target's publications and retains an explicitly selected publication from a later page. Loading that page again adds no duplicate choice. Dates, posting-term selection, effective date and reason remain entered. A failed refresh leaves the existing comparison and draft available; it does not silently choose another source or proof.

Denied record, publication, search, review or confirmation reads clear private values and the inherited privacy context. Changed fields invalidate a pending review; replies to closed or replaced tasks cannot restore controls or start a follow-up private read. The ordinary current owner transcript shows corrected awarded-course and posting-term facts without staff evidence. Original official artifacts retain their accepted bytes; changed sources require fresh preparation and release review. Completion dates remain explicit academic source facts rather than inferred values in a compact transcript response.

The registrar chooser checks the selected attempt, course and cursor on publication pages. Course search also checks the entered query and the requested continuation. A reply for a different selection clears the private draft, and a changed academic record requires a fresh publication read.

See the [connected academic-source qualification](student-browser-qualification.md#academic-source-corrections-and-retained-transcripts-bundle). These controls reuse existing translated messages, duties and protected writers. They add no schema, event shape, permission grant or automatic registration/financial adjustment. Removed/unknown-attempt resolution, broader closed-record replacements and independent institutional recovery remain open.


### Find the original course-publication decision

Keep the **Course publication decision reference** shown before you confirm. After an interrupted
confirmation or current-record read, **Check saved course publication decision** retrieves the exact
accepted result without resubmitting. An unavailable lookup leaves the original command available
for retry.

After reopening the grade record for the same enrollment, select **Find saved course publication
decision**. The lookup requires the original submitting account and current academic-amendment and
student-record duties. An awarded-course correction also requires the independent course-correction
duty, and a withdrawn attempt requires the closed-record duty, including a correction made during
a withdrawal.

The receipt shows the course labels and publication references before and after the decision.
An unknown earlier publication remains unknown. The receipt shows the current awarded course and
publication separately after checking the same credit and enrollment against protected history.
No reason, proof or raw event is exposed. Lookup is audited and does
not change the enrollment, award, charges or original transcript. Removed attempts are outside this
lookup workflow.

## Certify final grades for a class

Open **Teaching → section → Class grade certification** after final grades have been posted. This adds three connected tasks: whole-class readiness, a reviewed certification decision, and retained certification history. Certification observes posted academic facts; grade entry, independent correction approval, transcript preparation and graduation decisions retain their existing workflows.

The current scope is every staff/self-registered or withdrawn attempt (`A`, `N`, `W`) in that section. Early drops (`D`) and cancelled registrations (`C`) are excluded. Readiness refuses classes above fifty covered students instead of certifying a partial page, and an empty class cannot be certified. Every covered enrollment and institutional credit must have verifiable recorded history, a retained final-grade definition and consistent quantities. Missing grades, unrecorded source history, damaged projections or pending grade corrections block confirmation. Coursework scores are working evidence and do not substitute for a posted final grade.

A reason is required. The review shows current student identities alongside retained course/grade facts. Earlier observed history, missing original course/offering publications or missing retained grading publications remain explicit gaps; the certifier must acknowledge them. This records a present review of known facts, never an earlier approval or proof that an unknown policy was followed. Current section/course/term headings are captured as observed labels; each row separately preserves its actual academic-credit and grading snapshots and original offering reference where known. Person IDs stay canonical; names and institutional IDs are resolved for authorized display and are not copied into the certification event.

**Review certification → Confirm certification** uses an encrypted twenty-minute actor/section/operation/intent/version/date proof. Student locks are sorted before section/course/term locks. Candidate membership is obtained before the transaction; fresh membership is checked after locks, before reading the source histories, so a changed roster cannot silently shrink the reviewed class. Confirmation rechecks grade/enrollment versions, reason, gap acknowledgement, current faculty assignment or management scope, certification duty, review expiry and date after the required audit. Writes share the existing atomic transaction. A competing certification requires a fresh review. The [recovery controls below](#recover-class-certification-and-archived-rosters) distinguish an uncertain original confirmation from a definite refusal and a separate current-read failure; no draft or proof is saved in browser storage.

Each accepted decision appends `ClassGradesWereCertified` to the section's `class_grade_certifications` stream in **the existing `sis_history_events` table**. The stream's expected version supplies accepted server order; preview ULID creation time does not. There is no second event table or editable certification record. The disposable [certification summary index](#restore-class-grade-certification-summaries) is not authoritative. An accepted operation can return its original receipt after expiry or subsequent source changes, while still requiring current authorization. It does not repost grades, freeze corrections, close enrollment, alter scores, issue awards, change charges or trigger an external effect.

The readiness view compares the latest certification against the verified current roster and posted-grade source versions. Later final-grade/unit/source/enrollment changes require a new review; the original certification remains historical evidence. A later date or a working-score edit alone does not stale the recorded grades. Incomplete readiness makes the current comparison unavailable, rather than silently treating an earlier certificate as current.

**Certification history** shows ten metadata entries per page in accepted-version order. Opening a retained roster additionally requires both `sis:student:read` and `sis:audit:read`, including for a current instructor; this avoids a second ordinary reader for later removed academic attempts. Current names/identifiers remain explicitly labeled. All reads are private/no-store, audited and reauthorized; ordinary student/reporting APIs do not expose the archived roster or raw event payloads.

The new protected `sis:gradebook:certify` duty is separate from posting/correction approval. It also requires current assignment to the section or `sis:gradebook:manage`. Migration `20261121000005_AddSisGradeCertificationPermission` adds the definition and self-implication only, without automatic grants or changes to existing academic facts. Its SQL uses the portable persistence layer; live five-engine acceptance remains a release gate.

Execution is deliberately bounded: at most fifty covered students, 55,000 JSON bytes per frozen snapshot, a shared confirmation replay allowance of 2,000 events/4 MiB/five cooperative seconds, and bounded stream pages. Large/long-lived histories fail closed rather than claiming partial verification. These limits are part of the alpha scope; larger class/archival paging, institution-selected certification timing or approval/freeze policies, mass corrections, reopening and reinstatement remain open.

### Recover class certification and archived rosters

Readiness refresh, **Revise certification** and returns from history retain the entered reason, including deliberately cleared text, and the explicit checked or unchecked history-gap acknowledgement. Revising reads the actual current class before another review; it never supplies agreement automatically. **Retry certification read** repeats the failed readiness, history-page or retained-roster read. **Retry certification review** repeats the same instruction. A definite stale-source refusal requires fresh readiness and review; pending grade corrections must be resolved in their existing independent workflow first.

If confirmation has an uncertain result, use **Retry original request**. The exact reviewed proof remains in page memory, and revision, Escape, native close and workspace navigation stay paused until its outcome can be verified. An accepted retry reports the original certification, even after an approved grade/credit correction or later certification. **Refresh readiness** reads the present class separately. If that optional read fails, retry it or **Show original certification receipt**; the already verified decision does not require another confirmation. Successful confirmation consumes the unfinished reason and acknowledgement.

Readiness, review and retained rosters show attempted and earned credits beside grades. Unknown quantities display **Not recorded**; explicit zero displays **0.000**. Archived grades, quantities and course labels retain their reviewed values, while names and institutional IDs are explicitly current. History retains the selected ten-entry page when opening and returning from a roster, restores focus to its original action and retries the same cursor. Manual history navigation is limited to fifty pages per opening.

Current certification scope and duty are rechecked by the existing server routes. Retained rosters additionally require student-record and audit duties. A denied or mismatched source, review or receipt clears private drafts and proofs. Replies to closed, replaced or denied work and reattached obsolete controls cannot restore them. Transient failures offer curated recovery without exposing upstream details; forms and receipts use no browser storage. Keyboard recovery, visible status, doubled text and narrow-screen reflow are qualified in the [connected certification bundle](student-browser-qualification.md#class-grade-certification-and-retained-roster-recovery-completion-bundle).

This recovery bundle changes no protected writer, server API/receipt/event contract, schema, configured institutional data or production grant. The limits and remaining institutional policies above still apply. Native-database scale/contention, retention and independent institutional/manual accessibility acceptance remain open.



### Find the original class certification

Keep the **Class certification reference** shown during review. After an uncertain confirmation,
**Check saved certification** verifies the accepted version without repeating the confirmation.
An unavailable receipt leaves the original command available for retry.

After reopening **Class grade certification** for the same section, choose **Find saved
certification**. The original submitting account must still have certification duty and current
section access. The receipt shows the recorded version, time and student count. It does not
disclose grades, names, the archived roster or the reason. **Refresh readiness** reads the
current grade evidence separately. The lookup is audited and does not repost, recertify or
replace a more recent certification. Archived rosters continue to require their separate duties.

An accepted retry and a receipt lookup both verify the protected operation receipt. A receipt
damaged during the lookup audit causes the read to fail and the transaction to roll back. The
50-student case passed in SQLite and isolated PostgreSQL, including all original roster grades,
an exact confirmation retry, and the separate receipt and archive reads.

## Reinstate a tracked late withdrawal

The [reviewed registrar reinstatement](registration-history.md#reinstate-a-tracked-late-withdrawal) restores the actual ungraded academic-credit snapshot retained immediately before a tracked late withdrawal with unchanged academic award facts. The same credit and enrollment ULIDs, original course/publication/grading references, attempted quantity, dates and pursuit remain in place; the version advances and the W grade is cleared. Earned credit and GPA values return to their original ungraded values. The original withdrawal event and grade remain in protected history alongside the new attributed reinstatement decision. No historical fact is overwritten or inferred from today's catalog.

Pending grade requests or a consequential academic correction after the withdrawal block restoration, as do unknown original registration/course sources, removed attempts, amended offerings or changed pursuit ownership. This decision cannot silently discard a later grade/source correction, move work to another pursuit, or reverse a posting-term/quantity correction. Review those cases separately. A rejected/cancelled grade request that left the original academic facts unchanged does not itself replace the withdrawal decision.

An active [withdrawal-policy account credit](withdrawal-credit-schedules.md#resolve-a-withdrawal-credit-before-reinstatement) also blocks a fresh reinstatement. Finance must deliberately resolve it before the registrar reviews restoration; academic reinstatement does not mutate money or reassess an earlier withdrawal receipt.

Academic and enrollment events, projections, current seat/queue effects and the required audit commit together in the existing journal transaction. Both roots replay through the framework's same protected store. Accepted retries verify their linked original academic decision and return the original versions even after a later withdrawal; new real withdrawal/reinstatement cycles advance those versions while preserving all earlier decisions. Student/teaching/history readers see the restored current ungraded record; frozen issued documents retain the earlier result. Tuition, charges, credits, payments and refunds are unchanged and require their separate finance workflows if an adjustment is needed.


A [prior registered-credit correction](registration-history.md#reinstate-with-a-corrected-registered-quantity) can now be retained during this same reviewed restoration. Registered and academic attempted quantities stay separate. The event explicitly retains the original/current registered amounts and accepted-correction count, checked against the earlier real correction events during incremental and framework replay. Ordinary academic history shows these minimized facts. A quantity returned to its original value still retains its corrections; uncorrected earlier reinstatements keep their earlier event shape. Later consequential academic changes remain blocked.

Independent CEU decisions accepted during an otherwise eligible tracked withdrawal can now be [explicitly preserved](registration-history.md#preserve-independently-completed-ceus-during-reinstatement). Only a continuous verified CEU-only sequence qualifies; an intervening grade/source correction remains blocked. The existing academic event binds withdrawal/latest-CEU references, count and current award, including explicit zero or revocation. Replay verifies actual prior decisions. Reinstatement does not re-award CEUs or alter their independent completion date. Curated history displays the minimized preservation summary beside registered-credit corrections. Earlier event shapes/bytes and accepted CEU/reinstatement retries remain intact; repeat any unaccepted review after a later CEU decision. No schema or second journal is introduced.

## Registered credits versus awarded credits

Use [registered-credit correction](registered-credit-corrections.md) from the student's **Enrollment load** screen to correct a genuinely recorded registration quantity. It is a separate evidenced decision from this guide's awarded attempted/completed credit and grade corrections. It retains the original quantity, updates current load and academic source version, and changes no award, GPA, seat or original charge. Academic history labels the registered-credit change separately and shows only its old/new quantities and dates. Unknown earlier quantities and fresh closed-attempt changes are blocked, and pending grade proposals require resolution first.

## Coursework rounding and the final-grade cap

Open **Teaching → section → Gradebook setup → Final-grade comparison policy**. Institution-authorized staff can choose the rule for that section. The protected **`sis:gradebook:calculation-policy`** duty is separate from assignment/score management, grade certification and the grade-correction approval policy. It also requires access to the section as assigned faculty or gradebook management. Administrators must grant this duty explicitly; the migration grants it to no role or user. Faculty without it can read the current rules and save assignment/category weights while preserving those rules.

The built-in institutional fallback is **Exact percentage (no rounding)**, with the cap unchecked. Sections without an explicit override inherit the institution’s current reviewed policy. Existing explicitly saved section rules stay fixed until an authorized user restores inheritance. See [institutional publication and inheritance](#institutional-comparison-policy-and-section-inheritance) below. A rounding rule requires **zero to three decimal places**:

| Rule | What happens |
| --- | --- |
| Exact percentage | Compare the original rational percentage; no rounding. |
| Nearest, ties up | Choose the nearest value; an exact halfway value rounds upward. At zero places, 92.5 becomes 93. |
| Nearest, ties to even | Choose the nearest value; a halfway value chooses the even final digit. At zero places, 92.5 becomes 92 and 93.5 becomes 94. |
| Round down | Discard the remaining fractional part at the selected precision. At three places, 92.9994 becomes 92.999. |
| Round up | Any nonzero remaining fractional part increases the last retained digit. At three places, 92.9994 becomes 93. |

**Cap the final-grade percentage at 100% before rounding** changes a raw bonus result such as 110% to a 100% comparison percentage. The cap is applied first, followed by the selected rounding rule. It does not change recorded points or assignment bonus limits. Without the cap, a comparison result above 100% needs manual grading. Institutions should choose these settings deliberately to match their published teaching policy; the system does not infer a rule from grade bands.

Save setup before requesting a fresh suggestion. Faculty and student coursework feedback explain the saved policy and keep the original running average, including bonus results above 100%. Coverage, missing-work/excusal/drop rules, category normalization and the requirement to complete included work stay the same. Changing setup never posts or revises an official grade automatically.

Choosing **Use suggested grade**, reviewing and confirming retains the exact raw result, exact comparison result and applicable policy with the original protected grade evidence. Later setup changes invalidate pending reviews but preserve accepted decisions and their original retry receipts. Curated grade history displays the retained comparison and policy without exposing individual score inputs. Earlier evidence lacking these fields remains exactly as recorded and uses its original exact comparison; history identifies its policy as not recorded rather than applying today's configuration. Manually selected grades have no claimed coursework calculation.

Working section setup is audited CRUD. Accepted grade evidence uses the existing academic-credit stream and `sis_history_events`; no parallel section-policy journal or historical backfill is introduced. Existing calculation, evidence-size and replay limits still apply. Additional bonus-allocation rules and automatic posting are outside these controls. [Institution-wide policy publication and section inheritance](#institutional-comparison-policy-and-section-inheritance) use the separate reviewed workflow below.


## Institutional comparison policy and section inheritance

Open **Students → Comparison policy** to publish institution-wide coursework rounding and the final-grade percentage cap. The independent **`sis:gradebook:calculation-policy:publish`** duty and **`sis:gradebook:manage`** are both required. Apply **`20261122000000_AddSisGradeComparisonPolicy`** before enabling this workflow. Migration grants no role or user access and changes no existing section setup, score, grade or financial fact.

Choose the proposed rounding rule, precision and cap, enter a reason and select **Review institutional policy**. Compare the current and proposed rules, then **Publish comparison policy**. **Revise policy** keeps the draft. If another publication makes the source stale, **Refresh policy source** preserves the desired rules and reason while loading the current publication. Reviews expire after twenty minutes. An interrupted accepted confirmation can be retried with its original proof, including after expiry or a later publication; it returns its original result. Publication itself posts no grade and does not change running averages.

In **Teaching → section → Gradebook setup**, **Comparison policy source** offers:

- **Use institutional policy**: inherit the current published rules, or the exact/no-cap fallback when none has been published. The rule controls are read-only and identify the applied institutional version. Ordinary faculty can save assignment/category weights without creating a section override.
- **Use a section override**: authorized users select explicit section rules. This requires the existing **`sis:gradebook:calculation-policy`** duty, including when the chosen values happen to equal the inherited rules. Later institutional publications do not change this override. Switching back to inheritance also requires that duty.

For example, an institution may publish nearest/ties-up rounding at zero decimal places. A section that inherits it compares 92.5% as 93%; another section can retain an explicitly authorized exact-percentage override. Saving weights in the first section does not pin those institutional rules. A new publication changes later inherited suggestions and invalidates unaccepted setup/suggested-grade reviews. It never silently changes an accepted official grade.

A final-grade decision based on a coursework suggestion retains the applied point-comparison rules, raw and adjusted percentages, and the exact institutional publication reference or explicit section-override context with its existing calculation inputs. Staff history and private student feedback explain the source/version; ordinary summaries omit the internal publication identity. Earlier decisions without source evidence remain explicitly unlabelled rather than being assigned today’s policy. Retained evidence reproduces without consulting the latest institutional rules.

The existing protected journal is authoritative. The singleton `sis_grade_comparison_policy_state` row is a reconstructible concurrency/projection counter, not another event store. Current reads compare its version with bounded protected history; inconsistencies or replay limits stop the calculation without inventing an observed policy. Publication, counter, required audit and operation receipt commit together, with final authority/source/expiry checks. Existing section-policy JSON values remain unchanged; null continues to mean no explicit section override. No historical backfill, automatic grade posting, report, notification or score conversion is added. Live multi-engine, long-history and institutional release qualification remain separate acceptance work.

### Return a section to institutional comparison rules

In the section’s **Gradebook setup**, choose **Use institutional policy** and save.
Future coursework comparisons use the current institutional rounding and cap rules.
An already posted grade keeps the rules and coursework recorded in its original
decision. Open **Grade history** to review those saved inputs after changing the
section’s setting. The connected journey checks this after an institutional
publication, a section override and a return to institutional inheritance.

### Recover an institutional comparison policy publication

The publication editor keeps unfinished rounding, precision, cap and raw reason values in the active private drawer. Zero decimal places, an unchecked cap and an empty reason remain distinct values. Switching temporarily to no rounding retains the inactive precision. **Refresh policy source** reads the current publication while retaining those desired values; **Replace draft with current policy** explicitly replaces them and clears the reason. An unavailable read offers **Retry policy read**. An unavailable review offers **Retry policy review** for the same instruction. A stale or refused instruction requires a fresh source and review; it cannot silently acquire a new proof.

Keep the **Comparison publication reference** from the review. If the publish reply is interrupted, **Check saved comparison policy** verifies the original decision without repeating the publication. The receipt shows the original and current version, rounding, decimal places and cap. Both protected operations are verified after the required audit. An unsuccessful lookup alone cannot establish whether the publication succeeded.

After closing the drawer, reopen **Students → Comparison policy**. Choose **Find a saved comparison policy**, enter the reference and select **Check saved comparison policy**. Only the original publisher with both current duties can see the receipt. The receipt omits staff reasons and review proofs. **Return to policy draft** restores the unfinished draft. A lookup does not change the current policy, section overrides or posted grades.

While publication is pending or its reply is uncertain, native close, workspace navigation and revision remain locked. **Retry original request** repeats the exact reviewed command. The original publication receipt identifies its own version even when a later publication exists. **Open current policy** reads today's source separately; failure offers a read retry and **Show original publication receipt**, without repeating the known accepted write. A successful publication consumes the unfinished draft. Opening a new policy starts with an empty reason.

Denied access or malformed source, review or receipt bindings clear private controls and proof. Expired/inactive drawers, reattached controls and retired replies cannot restore an earlier draft. Sign-in expiry follows the workspace's existing login redirect. The browser stores no policy draft or proof in local/session storage and displays curated recovery guidance without upstream error details. The [connected qualification](student-browser-qualification.md#institutional-grade-comparison-policy-recovery-completion-bundle) covers actual lost publication replies, later genuine publications, retained coursework grades, explicit section overrides and revoked publication duty. Wider institutional policy, long/native histories, contention, retention and independent manual acceptance remain open.

## Earned continuing education units

[Earned CEUs](earned-ceu-records.md) are explicit, reasoned continuing education decisions under an independent duty, with accepted offering and independently verified CEU completion evidence. An academic grade or academic completion date is not required. Reviewed corrections/revocation preserve earlier facts. These decisions use the existing protected stream without changing academic quantities, grades/GPA, registration load or charges. CEUs are excluded from undergraduate/graduate academic transcripts and academic transfer-credit workflows. They appear only in deliberately selected CEU transcript formats. Removed-attempt and unknown-history resolution remains open.


## Personal final-grade notices

Newly accepted final-grade posting, direct correction and independent correction approval also create a [private academic notification](workspace-notifications.md#private-final-grade-updates) in the same transaction. Pending/rejected/cancelled correction requests stay silent. Only one latest disposable notice is retained per credit. It links to the owner's current verified record without copying the grade or correction reason. Accepted retries and projection replay never recreate notices, and deleting a notice leaves all academic facts intact.

## Recover student grades and coursework

**Student portal → Grades** loads each owned unofficial academic record independently from the current enrollment choices. A temporary academic-record failure leaves coursework available and provides **Retry academic record** for that exact student. Unknown credit quantities display **Not recorded**; a recorded zero remains zero. The degree-progress link remains the route to the retained program/policy calculation; this screen does not calculate a GPA from transcript rows.

An assignment-score selection opens **Assignment scores** before requesting the selected student's course. Loading starts after the dialog opens, so a fast failure cannot lose error focus to its opening transition. **Retry assignment scores** repeats that exact student/section read. It preserves the shared explanation of pending versus zero scores, bonus-only work, caps, protected assignments, exclusions and drops. Coursework averages remain working feedback; authoritative final grades and credit corrections require their separate reviewed decisions.

**Refresh grades and coursework** clears the earlier results and obtains the current owned enrollment/restriction context before creating new course choices. If that overview fails temporarily, **Retry grade overview** retries it. Closed, replaced, hidden, detached and exited readers cannot restore older results or issue reads from retained controls. Repeated clicks cannot start another score reader behind the current dialog. All choices and results stay in page memory.

Access refusal or malformed private source data clears the academic records, enrollment choices, score contents and course-specific dialog title together. The dialog keeps an accessible generic notice and a usable close control. An expired session follows the existing sign-in redirect. Earlier successful replies cannot refill a cleared view. Refresh explicitly checks current access again; it does not infer that a refused read changed the underlying academic facts.

Both portal score service methods use the same transaction and recheck the signed-in account and canonical student owner after calculation before returning. This adds a private read boundary; assignment calculations, authoritative writers, event/receipt formats and schema are unchanged. The focused ownership tests simulate an owner or actor change at the final check, refuse both reader results and verify rollback of the coupled projection change with the original persons, credits and protected journal retained.

The [connected Grades completion evidence](student-browser-qualification.md#student-grades-and-coursework-read-recovery-completion-bundle) covers genuine assignment scoring, final posting, independent combined grade/credit correction, current owner reads, original accepted retries and a refused non-owner read. Broader institutional grading policy, retention and independent acceptance remain open.


### Open coursework from My timetable

Grades, registration and the timetable check working scores against the assignment limits and the counts in the calculation. If the figures conflict, the reader clears the results. Excused work shows its saved mark or **No mark recorded**. Pending optional work does not count toward required grading coverage. Bonus points can raise the average above 100%, while coverage cannot exceed 100%.

On **Course registration**, select the assignment-scores button on a currently registered section to open the same private coursework reader without leaving your schedule. A failed read can be retried for that section. Closing the dialog returns keyboard focus to the registration row and leaves the schedule draft and catalog filters in place. Coursework scores are not the final grade, and looking at them does not change registration or charges.

Choose **Assignment scores for …** from a class you are taking. The saved route identifies the section, not the student or enrollment. Each visit and refresh verifies the signed-in owner’s active enrollment before and after reading just that section’s working scores. A drop or withdrawal removes access. Teaching duties alone do not grant this owner view. A failed read offers **Retry assignment scores** for the same section; a denied or mismatched read clears earlier results rather than showing another class. The page uses the same coursework calculation explanations as Grades and coursework. It does not calculate, modify or certify an official final grade or expose a student identifier, gradebook revision or staff evidence.

A timetable shortcut keeps the enrollment from the reviewed timetable in its URL fragment and checks it on the first read. A section-only link selects the current enrollment on its first successful read. Refreshes and retries check the same enrollment afterward. If a drop and re-registration replaced it, return to current courses and open the coursework again. The new enrollment does not inherit the earlier scores.

After a verified read or a registration-change response, **Back to My timetable** restores the selected day and week or month view when the original term remains available. It focuses the coursework link only if the original enrollment still appears. If that enrollment or the term is unavailable, it explains that the class could not be selected. The return hint stays in the browser and grants no access.

## Restore institutional grade-change request views

Use the internal **academic credit** ULID, not a request, student, enrollment, or section ULID. The command checks the request views for that one credit together so an older resolved request cannot replace a later pending request.

```sh
php codex sis:projections:grade-change-requests --credit=CREDIT_ULID --json
```

Inspection writes nothing. If it reports `needs_reconciliation`, preserve the database and drain web, worker, and administrative writers. Rerun with `--apply` during stable maintenance, then inspect again for `ready`. Have authorized academic records staff reopen the correction worklist and the original request history.

The repair verifies the institutional enrollment and credit histories, including each request, its resolution, and original operation receipts. It restores the request rows and their encrypted details, preserving the original status, version, requester, and any reviewed academic-unit correction. A later pending request stays pending. An approved, rejected, or cancelled request is not put back into the queue.

Recovery does not approve a request, post or reverse a grade, reopen a withdrawn course, change billing, or reissue notices. It refuses unexplained request rows, conflicting routing, or unverified sources. If no requests were recorded, it does not invent one. Use the [emergency recovery runbook](emergency-history-recovery.md) when protected history or a receipt does not verify.

Isolated PostgreSQL passed 3 tests with 40 assertions for grade-change request and companion attribution recovery. The grade-change case covered read-only inspection, missing receipt and unexplained row refusal, rollback after a later request write failed, preservation of an already approved grade and a separate pending request, safe retry of the original approval, and a normal rejection after recovery.

## Restore class grade-certification summaries

Migration `20261210000000_CreateSisGradeCertificationViews` adds a disposable summary index for certification listings. It does not backfill, alter, or replace the existing certification events. Each new certification records its summary in the same transaction. The archive still reads and verifies protected history. If a summary is missing or disagrees with the journal, the archive displays only the verified journal result. The index contains no student names, individual grades, reasons, or actor IDs.

Use the internal **section** ULID.

```sh
php codex sis:projections:grade-certifications --section=SECTION_ULID --json
```

Inspection writes nothing. If it reports `needs_reconciliation`, preserve the database, drain ordinary writers, and rerun with `--apply` during stable maintenance. Inspect again for `ready`, then reopen the certification history through the normal authorized workflow. For earlier installations, the same procedure explicitly builds the section's summaries from retained certifications after the migration.

The command verifies the section’s protected certification sequence and original operation receipts. It restores all missing or damaged summaries for that section together, preserving earlier certifications and their order even when grades have since changed. A conflicting section route, an unexplained summary, or an unverified receipt stops the repair. It does not recertify the class, recalculate the historical roster, post grades, or send notices. If the protected source does not verify, use the [emergency recovery runbook](emergency-history-recovery.md).

The summary index migration and recovery passed isolated PostgreSQL qualification. The certification and companion grade-change cases passed 2 tests with 35 assertions. The certification case checked read-only inspection, missing receipt and conflicting section refusal, rollback after a failed summary update, original receipt retry, both retained grade snapshots, and a subsequent authorized certification.

## Restore the institutional grade-comparison policy checkpoint

Use this procedure if the institutional comparison policy cannot open because its version checkpoint is stale or missing. The same checkpoint is used when a section inherits institutional rounding and cap rules. The checkpoint is just a counter. The protected journal holds the published rules and their order.

```sh
php codex sis:projections:grade-comparison-policy --json
```

Inspection writes nothing. If it reports `needs_reconciliation`, preserve a matched backup, drain ordinary writers, and rerun with `--apply` during stable maintenance. Reinspect for `ready`, then verify that the authorized institutional policy and a section that inherits it show the expected publication before reopening. The default allowance is 500 events. Use `--events` to raise it to at most 2,000 if inspection reports `limited`.

The command verifies the institutional stream, its publication chain, and all original operation receipts before updating or recreating the checkpoint. It does not publish rules, reset them to defaults, change section overrides, recalculate coursework, or change existing grade decisions. `unrecorded` means the zero checkpoint is present but the command found no policy journal. It makes no change and is not independent proof that no publication ever existed. If the stream is misrouted, a receipt does not verify, or an absent or nonzero checkpoint has no journal, follow the [emergency recovery runbook](emergency-history-recovery.md). Do not republish rules as a substitute for recovering the original history.

The policy checkpoint and companion certification recovery passed **2 tests with 40 assertions on isolated PostgreSQL**. Qualification covered inspection under enforced read-only access, stale and missing checkpoints, refusal on a missing receipt or displaced journal, replay limits, rollback when the maintenance window changed, retry of the original publication, and a new authorized publication after recovery.

## Restore published grading scales and grade definitions

Use this procedure when a published grading scale points to the wrong version, or when grade definitions from a verified publication are missing or damaged. The grading scale holds grade codes, score bands, grade points and passing or GPA rules. This is separate from the comparison policy that sets rounding and caps.

Select exactly one scale. Use the internal program ULID when recovering a program scale.

```sh
php codex sis:projections:grading-scale --institution --json
php codex sis:projections:grading-scale --program=PROGRAM_ULID --json
```

Inspection writes nothing. If it reports `needs_reconciliation`, preserve a matched backup, drain ordinary writers, and rerun that same command with `--apply` during stable maintenance. Reinspect for `ready`. Verify the authorized current scale and a representative older grade definition before reopening. For a program that returned to institutional grading, verify both that inheritance still applies and that its earlier publication remains available. Repair the institutional scale separately if necessary.

Recovery verifies the selected protected stream and every original operation receipt. It can restore the scale's current publication pointer and recreate or repair the exact retained definitions, including older definitions referenced by already posted grades. It uses the original grade IDs. It does not publish a scale, recalculate grades, move an award, or write a student record. It leaves unversioned legacy grades untouched.

`unrecorded` means no journal or projection was found for the selected scale. The command creates nothing in that case. It refuses unexplained rows or competing identities and does not guess where a misrouted grade belongs. Follow the [emergency recovery runbook](emergency-history-recovery.md) if the evidence does not verify. The default replay allowance is 500 events and can be raised to 1,000 with `--events`. The procedure also caps the repair at 999 grade definitions and never applies a partial plan if it reaches a limit.

The scale recovery and its comparison-policy and certification companion checks passed **3 tests with 65 assertions on isolated PostgreSQL**. The grading-scale test used genuine institutional and program publications, a posted grade tied to an older definition, and a later return to institutional rules. It exercised read-only inspection, refusal on missing receipts and competing routes, rollback on maintenance-window change, and normal publication after repair.

## Restore a recorded institutional grade view

Use this procedure when an existing institutional academic-credit row shows the wrong or missing posted grade, completed credits, or grade points. Select the internal **academic credit** ULID, not the enrollment, section, or grade-change request reference.

```sh
php codex sis:projections:institutional-grade --credit=CREDIT_ULID --json
```

Inspection writes nothing. If it reports `needs_reconciliation`, preserve a matched backup, drain ordinary writers, and repeat the command with `--apply` during stable maintenance. Inspect again for `ready` and check the grade through the normal authorized academic-record workflow before reopening.

The repair verifies the selected enrollment and credit histories and their receipts, the original versioned grade definition and its publication receipt, and the non-grade fields and bindings of the existing credit. It restores the grade reference, completed credits and grade points exactly as retained. It does not reapprove a correction, recalculate against today's scale, change attempted credits, adjust charges, reopen an enrollment, or send notices. No new event or receipt is created.

The default repair does not recreate a missing credit row or repair attempted-credit, routing, or posting-term damage. Use the [missing-credit option](#restore-a-missing-posted-institutional-credit) only when the entire posted credit row is absent. Use the [separate credit-unit option](#restore-attempted-credits-after-a-recorded-grade-correction) only for an accepted unit correction. The default repair covers posted institutional credits, including [recorded grades with an unversioned definition](#restore-a-recorded-grade-with-an-unversioned-definition). If a published grade definition is damaged, use [grading scale recovery](#restore-published-grading-scales-and-grade-definitions) first. If the protected evidence does not verify, start with the [emergency recovery runbook](emergency-history-recovery.md).

Isolated PostgreSQL passed **3 tests with 56 assertions** across institutional grade, grade-change request and grading-scale recovery. The institutional grade case used an independently approved correction and verified read-only inspection, refusal on unrelated damage and a missing publication receipt, maintenance rollback, and a safe retry of the original approval after repair.

## Restore attempted credits after a recorded grade correction

Use this option when an existing institutional credit’s attempted units disagree with a recorded, accepted grade-and-credit-unit correction. Select the internal **academic credit** ULID.

```sh
php codex sis:projections:institutional-grade --credit=CREDIT_ULID --credit-units --json
```

Inspect first. If it reports `needs_reconciliation`, preserve a matched backup, drain ordinary writers, and rerun with `--apply` during stable maintenance. Reinspect for `ready` and verify the posted grade and all three credit quantities through the authorized academic record.

The option restores the current recorded grade, attempted and completed credits, and GPA quality points together. Zero attempted credits is a valid accepted correction. A pending, rejected, or cancelled proposal does not qualify. With no accepted unit correction the option reports `unsupported_scope` and writes nothing. The command verifies the protected enrollment, academic credit, versioned grade definition and original receipts. It does not derive attempted units from the catalog, registration, or billing, and it does not resubmit the grade correction or change charges, notices, or historical records.

Isolated PostgreSQL passed **3 tests with 52 assertions** across grade-unit, grade-view and grade-change request recovery. The grade-unit case covered read-only inspection, a rejected proposal, separately approved zero units, a later direct correction, refusal on a missing request receipt, and rollback when maintenance ended.

## Restore a missing posted institutional credit

Use this option when a whole posted academic-credit row is missing but its institutional journal route and original enrollment still verify. Select the original internal **academic credit** ULID, not the enrollment, course, or section ULID.

```sh
php codex sis:projections:institutional-grade --credit=CREDIT_ULID --missing-credit --json
```

Inspection writes nothing. For `needs_reconciliation`, preserve a matched backup, drain ordinary writers, and repeat the command with `--apply` during stable maintenance. Reinspect for `ready`, then verify the posted grade, awarded units and original enrollment through authorized academic records.

The repair verifies the enrollment and credit histories, the retained grade publication, any recorded course publication, and their original receipts. It recreates the missing credit using its original identity and restores the recorded course-version and posting-term bindings in the same transaction. It leaves any unrecorded binding absent. It does not reopen an enrollment, restore an early-removed attempt, take over a competing credit, or repair a missing journal route. It also does not reissue a grade notice, prepare a transcript, or update billing. It works even when there was no course charge.

Do not combine this option with `--credit-units`. If the credit row still exists but is damaged, use the narrower repair for that field. If source evidence does not verify, use the [emergency recovery runbook](emergency-history-recovery.md).

Isolated PostgreSQL passed **3 tests with 60 assertions** across missing-credit, attempted-unit, and grade-view recovery. The missing-credit case used a no-charge enrollment and checked read-only inspection, competing credit and missing receipt refusal, rollback after a binding insert failed, and early-removal preservation.

## Restore a missing ungraded institutional credit

Use the same missing-credit option when a verified active credit disappears before its first grade. Select the original internal academic credit ULID.

```sh
php codex sis:projections:institutional-grade --credit=CREDIT_ULID --missing-credit --json
```

Inspection checks the registration and credit histories, their original receipts and any retained course publication. If it reports `needs_reconciliation`, preserve a matched backup, drain writers and repeat the command with `--apply` during maintenance. Reinspect for `ready`. The restored credit appears at its original revision with an empty grade and the recorded attempted credits. Staff can then use the ordinary first-grade workflow. The ungraded scope covers active institutional credits opened by recorded registration.

Isolated PostgreSQL passed **3 tests with 51 assertions**. The ungraded case verified read-only inspection, refusal when the opening receipt was missing, and successful first-grade posting after recovery.

## Restore a recorded grade with an unversioned definition

Use the ordinary institutional-grade repair when a protected grade decision retained the facts of an older grade whose original definition has no scale publication. Select the internal academic credit ULID.

```sh
php codex sis:projections:institutional-grade --credit=CREDIT_ULID --json
```

For a wholly missing credit opened by recorded registration, add `--missing-credit`. Inspect first. If it reports `needs_reconciliation`, preserve a matched backup, drain writers and repeat with `--apply` during maintenance.

The existing grade definition must match the protected decision’s grade ID, code, point value, passing flag, and GPA flag. The repair preserves the original grade identity and its unknown publication provenance. A missing or changed grade definition requires source recovery through the [emergency recovery runbook](emergency-history-recovery.md).

Isolated PostgreSQL passed **3 tests with 51 assertions**. The selected legacy-grade case verified refusal when the retained definition was changed or missing and successful restoration of both a damaged grade view and a missing credit.

## Restore a missing withdrawn credit with an unknown grade

Use this option when a retained late-withdrawal credit is missing and the original withdrawal recorded an unknown grade. Select the original academic credit ULID.

```sh
php codex sis:projections:institutional-grade --credit=CREDIT_ULID --missing-credit --json
```

Inspection verifies the paired enrollment closure and academic withdrawal, their receipts, and the retained course publication when present. For `needs_reconciliation`, preserve a matched backup, drain writers and repeat with `--apply` during maintenance. Reinspect for `ready`. The restored record shows withdrawn status, an unknown grade, and zero earned credits. The registrar can use the existing evidence review to establish a grade when institutional evidence is available.

Isolated PostgreSQL passed **3 tests with 49 assertions** across withdrawn, ungraded and posted missing-credit recovery. The withdrawn case verified successful evidence-reviewed grade posting after recovery, with withdrawn status and zero earned credits.

## Restore an existing ungraded institutional credit view

Use this option when an existing institutional credit shows a grade, completed credits, or GPA points that disagree with its recorded ungraded state. It covers an active credit and a recorded late withdrawal whose grade is unknown.

```sh
php codex sis:projections:institutional-grade --credit=CREDIT_ULID --ungraded --json
```

Use the original academic credit ULID. Inspect first. For `needs_reconciliation`, preserve a matched backup, drain writers and repeat the command with `--apply` during maintenance. Reinspect for `ready`.

The repair verifies the original registration and credit histories and their receipts. For a late withdrawal, it verifies the paired closure decisions. It restores an empty grade and zero completed credits and GPA points on the same academic credit. The mode reports `unsupported_scope` for a posted grade. Use this option on its own, with the existing grade or missing-credit modes available for their respective cases.

Isolated PostgreSQL passed **4 tests with 50 assertions**. The grade-view cases verified read-only inspection, refusal on a missing receipt and unrelated attempted-unit damage, and a subsequent authorized grade on the recovered credit.

## Restore an institutional awarded-course view

Use this repair when an existing institutional credit shows the wrong awarded course, course code, or transcript title, or when the link to its retained course publication is missing or wrong. Select the internal academic **credit** ULID, not the course, section, or enrollment ULID.

```sh
php codex sis:projections:institutional-course --credit=CREDIT_ULID --json
```

Inspection writes nothing. If it reports `needs_reconciliation`, preserve a matched backup, drain ordinary writers, and rerun the same command with `--apply` during stable maintenance. Inspect again for `ready`, then verify the awarded course and original enrollment separately through authorized academic records.

The repair checks the credit and enrollment histories and their receipts, then verifies the exact course publication, its receipt, and its retained catalog definition. It restores the awarded course fields and publication link together without substituting a newer catalog version. It does not change the original registration offering, grade, earned or attempted credits, dates, academic posting term, billing, or previously issued transcripts. It does not publish a course or record another academic correction.

`unrecorded` means the histories do not establish a course publication for the selected credit and the remaining course fields agree. The repair does not infer that publication or recreate missing and early-removed credits. If a source, publication, receipt, or unrelated part of the credit does not verify, use the [emergency recovery runbook](emergency-history-recovery.md).

Isolated PostgreSQL passed **3 recovery tests with 58 assertions** across awarded-course, posting-term and grade recovery. The awarded-course case covered read-only inspection, missing publication receipt and unrelated grade damage refusal, rollback of both writes when maintenance ended, exact recovery after a later catalog publication, and safe retry of the original correction.

## Restore the recorded grade-change approval policy

Use this repair when the institutional setting for direct grade corrections or independent approval is missing or disagrees with the latest recorded policy change.

```sh
php codex sis:projections:grade-change-policy --json
```

Inspection verifies the policy journal and its operation receipts. For `needs_reconciliation`, preserve a matched backup, drain writers and rerun with `--apply` during maintenance. Reinspect for `ready` and open the authorized grade-change policy view to confirm the restored mode and revision. Pending proposals still follow their recorded approval workflow.

Policy changes now record the setting and revision in the protected journal. The first recorded change captures the existing setting as its starting state. `unrecorded` means the command found a settings row and the journal contains no policy change. With the settings row also missing, it reports `unsupported_scope`. Use the institution’s matched backup and change records to recover the pre-journal setting in either case when its accuracy is in doubt.
