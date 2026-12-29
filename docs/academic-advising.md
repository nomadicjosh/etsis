# Academic advising

Advising belongs to a student's program pursuit. One primary advisor may be assigned for any date, with additional advisors where needed. Assignments use the advisor's existing canonical person and sign-in account; staff, faculty and student capabilities continue to coexist under that same person. Appointment scheduling, completed check-ins, academic standing, load classifications and degree-audit authoring use separate workflows. Scheduling is described below.

## Registrar setup

Grant the responsible staff **`sis:advising:manage`** and **`sis:student:read`** through Access management. The new system permission is protected. The upgrade preserves existing role and user grants; an administrator can use a custom office role or an extra user permission. The `super` role retains its existing full access. **Assignment history** additionally requires `sis:audit:read`.

Eligible advisors have an enabled linked sign-in account and either active employment or the faculty role. An ordinary student/prospect account alone is not an advisor candidate. Use the existing person record when adding employment or faculty capability. No advisor assignment grants broad student-read, editing, admissions, financial or registrar authority.

1. Open a student in **Students**, then the appropriate program under **Student programs → More → Academic advisors**.
2. Choose **Add advisor**, search the bounded faculty/staff list, and enter the advisor type and dates. Dates are inclusive: if the first primary ends August 9, the next may start August 10.
3. Keep at most one primary advisor at a time. Different additional advisors may overlap, but the same person cannot overlap themselves. Future assignments are supported.
4. Enter a reason, review the before/after list and confirm. Failed reviews keep the draft available for correction. A review expires after twenty minutes, and changed sources or authority require a fresh review.

Each pursuit supports up to fifty dated assignment rows. End a relationship with an end date. An advisor who has lost employment/faculty eligibility can still have an existing period shortened or ended; extending it or assigning a new period requires current eligibility. Removing a saved row is an explicit reasoned correction, preserving its earlier facts in protected history. New changes belong to the current primary, active program pursuit. Earlier pursuits remain available for authorized historical review.

## Advisor and student experience

In **My campus → Advising**, an active assigned advisor can search **My advisees** by student name, institutional ID or program. Results use twenty-row pages. **Program and degree progress** runs the existing canonical degree-progress reader on demand and presents the curated program, requirements and progress information. An unselected degree, incomplete history or bounded review outcome remains explicit; advising never confers a degree or fabricates a completed audit.

This read access follows the current dated assignment and current primary pursuit. Both primary and additional advisors receive it. Ending/removing an assignment, disabling the account, losing staff/faculty eligibility or changing/closing the pursuit removes this scoped access. Registrar editing remains independently authorized. Other permissions already granted to an account continue to follow their own rules.

Students select a pursuit in **My campus → Degree progress** to see their recorded advisors beside the academic review. The student endpoint is strictly owner-only. It does not return staff reasons, review tokens, receipt hashes or raw history. Current person names are labels; the retained relationships keep stable person identities and dates.

A program change leaves the old advisor assignments under the old pursuit and does not copy them into the new one. The registrar deliberately assigns advisors for the new pursuit. An advisor cannot use the old relationship to read the new program or another student's audit. Advising does not expand which earlier coursework may support a pursuit; existing approved-reuse rules still apply.

## Recover an advisee worklist and selected review

**My advisees** loads independently of **Manage my availability**. An unavailable or slow availability-access check does not delay the student worklist. Use **Retry availability access** to check it again. Faculty or staff who also study at the institution retain the separate **My program and advisors** link to their own student view.

Search by student name, institutional ID or program. **Previous advisees** and **More advisees** show one bounded page at a time. Failed reads offer **Retry advisee read**, which repeats the exact failed search and cursor. Paging commits only after a valid response; refresh starts from the entered search. Earlier rows cannot open another student while their replacement read needs recovery. Changing search text rejects delayed list replies and requires a new search. The page keeps at most fifty previous cursors before asking for a narrower search.

**Program and degree progress** opens the exact selected student and pursuit. Degree progress and standing load independently and each offers its own retry after a temporary failure. A slow or failed degree read leaves standing and separately authorized advising actions available. A read-only degree refresh preserves that student's unfinished check-in or appointment work. **Refresh advising review** reloads the complete selected context. **Back to advisees** reloads the current worklist page and restores keyboard focus to the selected row, or Search if it no longer appears; this focus target survives repeated failed return reads.

The degree progress and standing responses identify the verified student and pursuit. If either identity differs from the selected record, the worklist clears the private review before showing the response or offering further student actions.

The advisor's standing read verifies the accepted standing and its current projection after the access audit. If the projection changes during the audit, the read rolls back and the advisor can retry the same pursuit.

Searching, changing a worklist page, switching students and replacing the selected review honor the existing check-in and appointment leave guards. Unsaved follow-up requires deliberate discard. An uncertain action and its required current read must recover through the original request before the student context can be replaced. Changing search text alone never transfers or discards the selected student's private draft.

Lost current assignment access clears both the worklist and selected private review, including nested check-in or appointment details and dependent load views. Malformed bounded contexts fail closed. Replies from an earlier student, replaced view or exited page cannot restore details or start another dependent read. A denied dependent read is bound to its own selected context and cannot clear a newer student's view. Refresh checks current dated assignments again. Own availability retains its separate account scope.

All new guidance and recovery controls are translated. Keyboard retry, visible status and measured narrow-screen reflow with actual doubled text are qualified across the three campus themes. Searches, selected records and recovery state stay in page memory. The [connected worklist completion bundle](student-browser-qualification.md#assigned-advisee-worklist-and-private-review-completion-bundle) uses genuine assignment, charged registration and booking, including an ended relationship with a previously accepted degree response still in flight. Existing academic/financial facts and original booking receipts remain intact. The protected writers, journal, route contracts and role grants are unchanged; institutional acceptance and retention remain separate.

## Historical and privacy safeguards

Each pursuit has a `student_advisors` stream, identified by its existing pursuit ULID, in the same protected journal as other domain events. The current `AdvisorHistory` model retains attributed `StudentAdvisorsWereAssigned` decisions, the previous operation, before-state fingerprint and dated assignments. Context protects the reason, authenticated recorder, confirmation time and correlation identity. Earlier advising is unknown until real decisions are recorded; no historical assignments are inferred during migration.

`sis_student_advisors` is a reconstructible current projection containing only student/pursuit/person identities, primary/additional type and dates. It is not another journal. Commands use expected versions, actor-bound review proofs, original-result retries, student/person locks, current pursuit/source checks and one transaction for event, projection and required audit. Final failures roll back the whole decision. Repeating an accepted confirmation after later changes or pursuit closure returns the original receipt without replacing those later facts.

Candidate and advisee searches use bounded SQL projections. Advisor authorization verifies the protected self-contained current assignment against its projection, together with the current pursuit and current account eligibility; it does not replay every advisor decision for every list row. Selected maintenance commands replay under the existing shared history limits. Private degree reviews recheck scope before returning and record metadata-only access evidence. No financial, registration, academic-award or external notification side effect is caused by viewing a result.

Browser/API reads remain private/no-store, browser POSTs retain framework CSRF, and debug collectors remain suppressed. Drafts and review proofs stay in page memory. The editor and portal discard delayed responses after navigation. Migration `20261120000007_CreateSisAdvising` adds the indexed ULID projection and independent protected permission without converting old records or introducing a second event table. Compiler coverage spans the five framework database dialects; live multi-engine, load and institutional acceptance remain separate qualification work.

The migration was applied to the configured DDEV application database on November 20, 2026. All twenty recorded events remained intact, and before/after checksums matched for `sis_history_events`, `sis_history_streams` and `sis_history_operations`. The new advisor projection starts empty; the protected permission was added without changing role or user grants. Focused verification passed 119 PHP tests, seven browser scenarios, the framework HTTP/CSRF smoke checks and scoped coding-standard checks. Browser checks used one worker and fictional records.

## Recover an interrupted advising action

If an assignment confirmation has an uncertain result, use **Retry original academic decision**. The reviewed assignment list, reason, revision, operation and proof remain in page memory; **Keep editing** stays locked until the original result and required current assignment read are available. A definite refusal disables the old confirmation. **Keep editing** then reloads the current assignment record, preserves the proposed rows and reason, and requires another review before confirmation.

Appointments, individual availability offers/closures, student bookings and check-in recording/responses/outcomes use **Retry original request** after an uncertain reply. Their original IDs, versions, times and wording stay fixed in memory. Fields, refresh, alternate choices and other actions within that workflow stay locked during recovery. A definite validation or concurrency refusal retains the draft; follow the workflow's refresh or review step before a revised submission. Recurring offers retain their separate reviewed confirmation controls.

Denied access clears private drafts and reviewed details with a focused, curated notice. Replies arriving after closing or replacing the workflow cannot reopen it or replace another record. Recovery uses the existing server receipts and authorization checks; it stores no instructions, private notes or review proofs in browser storage.

The [connected advising journeys](student-browser-qualification.md#advising-check-in-and-student-follow-up-completion-bundle) exercise charged registration, assignment, offered booking, advisor rescheduling, actual attendance, private check-in, student response and advisor closure through real application routes. Ending the dated assignment removes advisor access, while independently authorized staff can cancel remaining follow-up and the owner can still cancel a future appointment. Original receipts preserve later attendance, responses, closure, cancellation and deleted personal notices. Working advising records leave protected academic and financial facts unchanged.

## Recover reviewed advisor assignments and scope

Advisor confirmations keep one exact reviewed row list, reason, revision, operation and proof until the original result and current assignments are both available. If an accepted save loses its reply or the required read fails, use **Retry original academic decision**. A current-read conflict stays inside recovery. Editing, other work, program returns and drawer closure remain guarded until recovery completes. An original receipt can recover after a later end-date correction without replacing that correction.

A definite refusal disables the old confirmation. **Keep editing** reads current assignments before restoring the proposed rows and full reason. A failed refresh retains the proposal and offers **Retry assignment read**. After a successful refresh, compare **Current recorded assignments** with **Your proposed assignments**, then deliberately review again against the new context. Advisor type, inclusive dates, identities and removed rows remain explicit. A historical or closed pursuit keeps an unsent proposal visible with review disabled. **Discard assignment draft** requires confirmation; a proposal already matching the current list needs no new decision.

Candidate searches and assignment-history pages commit their cursors only after a valid read. Failed reads offer a retry of the same selection, while returns retain the unsaved assignment proposal. Initial read failures have local recovery. **Back to record** from a support history check revalidates current assignment authority before restoring its in-memory proposal. Denied support access clears that handoff; closing, replacing or exiting the child view discards it. Ordinary **Assignment history** remains an independently authorized reader of actual retained decisions.

Reviewed results must match the proposed identities, dates, reason and source revision before confirmation is shown. Access loss or malformed context clears private fields and proof controls, including the named student privacy notice. Old, detached, closed and page-exit controls cannot revive or submit private work. Unsaved proposals require confirmation before leaving. Strings are translated, keyboard recovery restores usable controls, and enlarged text reflows at narrow drawer widths. No draft or proof enters browser storage.

The [connected assignment completion bundle](student-browser-qualification.md#advisor-assignment-decisions-and-scope-completion-bundle) qualifies genuine assignment, charged registration, owner booking, later relationship correction, independent duty loss and competing protected decisions. Original assignment and booking receipts preserve later facts. The protected writer, single journal, event/receipt contract and academic/financial rules are unchanged; broader institutional advising policy, retention/disposition and independent institutional acceptance remain separate.


### Find the original advisor assignment

Keep the **Advisor assignment reference** shown before confirmation. After an interrupted save or
current-record read, choose **Check saved advisor assignment** to retrieve the original accepted
relationships without resubmitting. A missing or temporarily unavailable result leaves the
original confirmation available for retry.

After closing the drawer or tab, open **Academic advisors** for the same pursuit and choose
**Find saved advisor assignment**. The submitting registrar needs current advising-management
and student-record read duties. The result shows the accepted version, roles and dates, including
an intentionally cleared list. Advisor names are current directory labels. Reasons and review
proofs are excluded. **Read current advisor assignments** loads current relationships separately.
The receipt read is audited. It does not reactivate an old relationship, grant advisor access,
or change an appointment, enrollment or charge.

## Verify appointment and check-in pages

The student, program, open or finished filter, page cursor and selected record must match the private request. Pages contain at most ten records in descending identifier order. A calendar or notification link may open a record that has since closed. If the response belongs to another page, private details and controls are cleared. Appointment history must begin with scheduling. Its ordered changes must account for the displayed time, status, version and last updated time before the interface shows meeting details.

The server rechecks the requested appointment page after its audit, including an empty page and the extra record used to detect a next page. If the appointment starts during the read, refresh before relying on owner cancellation availability.

## Recover check-in recording and follow-up

Recording, responding, closing and cancelling retain one exact original command while confirmation is uncertain. Choose **Check saved check-in action** to compare the original submission with the saved receipt without repeating the write. The verification checks the submitted wording, dates or version against the saved receipt without showing private content in the result. If verification succeeds but the current list fails to load, **Refresh check-ins** retries only the list. If the action cannot be verified, the original command stays guarded and **Retry original request** is still available.

Editing, page changes, competing pursuit actions, notice returns and drawer/dialog closure remain guarded during recovery. A current-read conflict stays within the check-in. The notification container does not replace it with the feed.

A definite validation or concurrency refusal retains the full draft and requires **Refresh check-ins** before another save. Failed refreshes keep that requirement and the original draft. Review the current saved facts and the proposed wording before submitting against the fresh version. A closed or unavailable original record retains **Unsent check-in wording** separately. A proposed closure cannot silently become cancellation after an account-link change. Use **Discard this draft** deliberately before starting a different action. If the pursuit no longer allows creation, the full recording draft remains visible with saving disabled.

Unsaved wording requires confirmation before leaving. Access loss clears private details and drafts; late, detached, replaced and exited controls cannot restore them or issue another action. Personal notices in the workspace still follow owner-only scope, even for staff accounts. Owner DTOs containing a private staff note or a selected-record identity mismatch fail closed. Nothing is saved in browser storage. Recovery changes neither the original protected facts nor their notifications.

The [December 5 completion qualification](student-browser-qualification.md#advising-check-in-and-student-follow-up-completion-bundle) covers connected registration and follow-up, exact personal notice recovery, retained drafts/pages, ended advisor scope, staff cancellation, private cleanup and enlarged narrow-screen keyboard access. Institutional retention/disposition and independent institutional acceptance remain separate.

## Find the original check-in action

Open **Find a saved check-in action** under the same student's program. Enter the **Check-in reference** shown when you submitted the action and select recording, student response, closure or cancellation as applicable. Only the person who submitted the action can read its receipt, and their current check-in access must still permit it. An advisor whose relationship has ended cannot reopen an earlier receipt.

The receipt shows the original action, result and recorded time without exposing the original note, next step, response or resolution. Choose **Check current follow-up** to compare the original with the latest status and time. A student can see whether an advisor has closed the follow-up since the response. Retry an interrupted read from the same receipt. If the returned reference, program, original action or sequence does not match, the private panel clears. Open the check-in separately for the message. Reading a receipt does not send another notification or change any academic or financial record.

## Check retained assignment history

In **Academic advisors**, authorized support staff can choose **Check advisor assignment history**. This compares the pursuit's protected assignment decisions and dated current projection without changing either. It remains available for a historical/closed pursuit; it does not certify that an advisor is currently eligible or grant access to an advisee.

The action requires `sis:history:verify`, `sis:audit:read`, `sis:student:read` and `sis:advising:manage` together, with the existing super-owner safeguards. A student or assigned advisor gains no support permission through ownership or the advising relationship. The shared drawer uses a fixed 200-event allowance, private responses, framework CSRF and minimized audited receipts. **Back to record** preserves unsaved advisor rows and correction reasons. Missing earlier history is explicitly unknown; a deliberately cleared recorded list can still verify with zero current assignments. See [selected checks and their limits](event-history-foundation.md#selected-advisor-and-degree-selection-checks).

## Working check-ins

Older check-ins may have been deleted under the institution's [advising record retention](advising-record-retention.md). The **Finished check-ins** page then says that older advising records were removed under the retention policy.

If an older, previous or finished check-in page fails to load, the current page
and any unsent response stay available. **Retry check-in page** repeats the same
page request. Sending a response is still a separate action.

A completed check-in can now carry student-visible next steps, an optional follow-up date and an optional private advising note. This operational record does not assign an advisor, book an appointment or change registration, standing, degree requirements, awarded work or any other authoritative academic fact. Newly recorded and resolved follow-up now creates a private disposable [advising update](#private-advising-updates). Do not use private notes to collect unrelated sensitive information.

Grant **`sis:advising:checkin`** independently through Access management. Staff also need `sis:student:read`; portal advisors need a current eligible, dated assignment to the student's current primary, active pursuit. Advisor-assignment management alone does not grant this duty, and the upgrade assigns no new role/user grants. Super administrators retain existing implicit authority. Both current primary and additional advisors with the duty can manage the team's pursuit-specific check-ins; private notes are available to those authorized staff and advisors only.

- Staff: open the selected student's program actions, then **Advising check-ins**.
- Advisor: **My campus → Advising → Program and degree progress → Advising check-ins**.
- Student: **My campus → Degree progress → Review progress → Advising check-ins**.

Students see when an open check-in is due today or its date has passed, based on the date returned by the office. They can still respond after that date. A response or resolution removes the reminder and keeps the recorded due date.

Check-ins load on demand, independently of degree-review availability. **Record a check-in** requires the actual held date (today or earlier), a next step of 1–1,000 characters and an explicit optional due-date choice. A due date cannot precede the held date. The optional private note is limited to 1,000 characters. Creation is limited to twenty active check-ins per pursuit; active and finished pages contain ten items, with cursor navigation. Earlier held dates represent when the actual check-in occurred, separately from its UTC recording timestamp.

## Student follow-up and closure

Students can respond once to an open check-in. Staff/advisors can close open or responded follow-up with a student-visible outcome, or cancel it with a reason. Closure is follow-up completion, never academic approval. Original next steps, dates, private notes, accepted responses and attributed action receipts remain retained. There is no overwrite/delete action: correct an original check-in by cancelling it with an explanation and recording a replacement when appropriate.

Student reads are strictly owner-only even for privileged accounts. Responses and outcomes remain available for historical pursuits through the existing student progress selection, and independently authorized staff can finish old follow-up; new check-ins require the current primary, active pursuit. Ending an advisor relationship, losing account/role eligibility or changing the primary pursuit revokes that advisor's scope. A changed canonical person/account link never transfers an earlier conversation to the replacement account: earlier owners lose access, replacement owners see only records pinned to them, and authorized staff/advisors can only cancel earlier-account records. There is no email or background messaging side effect.

The operational table `sis_advising_checkins` holds ULID routing/status/version fields and one authenticated encrypted envelope, bounded to 64 KiB including encryption encoding. Original facts and at most three actor-bound intent/result receipts are reconstructed and validated when opened; indexed fields must match the sealed facts. These receipts support idempotency within this working workflow, not a second authoritative event journal or an independently anchored archive. Writes serialize permission/person/student context and atomically save the expected version with metadata-only audit. Accepted retries return their original result without replacing later responses or closure; changed payloads, wrong actors, stale versions and damaged envelopes fail closed. Current authority and account links are rechecked before returning. Notes never enter ordinary reports or logs.

Private routes retain CSRF/no-store/debug protections. Drafts stay in page memory, stale errors preserve them for explicit refresh/review, and denied access clears displayed check-in details/forms. Detached responses cannot replace another selected program. Portal controls use the campus theme's accessible contrast; student, advisor and staff flows have narrow-screen and accessibility coverage.

Migration `20261121000002_CreateSisAdvisingCheckIns` adds this working table and the independent protected permission without changing recorded academic events or existing grants. Rollback refuses to destroy conversations. Check-ins, appointments and their notices are deleted only through [advising record retention](advising-record-retention.md): after the institution's period, a staff review and approval, never automatically and never under a legal hold. Automated reminders and cross-pursuit transfer policies remain separate work; do not infer them from follow-up dates.

Validation completed 2026-11-21: **45 focused PHP tests / 268 assertions**, separate real-provider advising and enrollment-load HTTP/CSRF/privacy checks, **nine browser scenarios** (five new check-in scenarios and four adjacent advising/student-progress regressions), five schema compilers and clean scoped new/changed PHP coding standards. Browser coverage includes private-note exclusion, 320-pixel reflow/accessibility, stale drafts, denied-access clearing, independent degree-review failure and delayed-save navigation. PHP coverage includes real program-change preservation, original receipts, role/owner/advisor boundaries, active caps/paging, Unicode bounds, ciphertext/index drift and atomic audit/final-authority failures. Existing unrelated formatting warnings in shared route/config files were preserved. All checks ran sequentially with low priority, bounded time/memory and one browser worker.

Applied **`20261121000002_CreateSisAdvisingCheckIns`** to the inspected `nomadicjosh_sis` MariaDB development database in **0.52 seconds**. All nine journal/support/student/advisor/audit/grant checksums matched before/after; twenty original journal events remain. The new working table is empty and the independent permission is protected, with existing grants unchanged. Compiler coverage is not live multi-engine/load/retention acceptance.

### Recover missing advising report dates

If a private export reports `projection=advising_follow_up`, identify the affected check-in through authorized records. The source for recovery is the authenticated original check-in envelope. It is not an event stream or the current reporting dates.

During a [stable maintenance window](maintenance-mode.md#a-stable-maintenance-window), inspect one check-in with the internal check-in reference:

```sh
php codex sis:projections:advising-dates --check-in=CHECKIN_ULID --json
```

If it returns `needs_reconciliation`, review the scope and run the exact command with `--apply`, then confirm `ready`. It replaces only the check-in's five derived reporting date columns. The original encrypted conversation, action receipts, version, ownership and status stay intact. An unavailable or damaged original is a stop condition. The tool does not create a check-in or infer dates from a term, the current clock or an old export.

After reopening, request a new export with normal report duties. The original failed job stays failed. The fresh report continues to exclude conversations pinned to a previous owner account and never exports conversation text.


## Follow-up reports and reviewed messaging

Report Studio now provides **Advising follow-up**, **Advising responses to review** and **Advising follow-up by due date** starters. Open **Reports → Open Report Studio → Start from a template**. Detail starters select active open/responded follow-up or responded items respectively; the due-date summary counts distinct check-ins and distinct students by date/status. Set date conditions explicitly. A blank due date means no deadline, and a student may appear in several groups; do not add grouped headcounts into an institutional total.

The source has one current working check-in per row, including historical program pursuits. Held/due dates retain their original meanings; recorded/response/resolution dates are calendar dates in UTC, distinct from the institution-local held date. Student names, institutional identifiers and program labels are explicitly current labels. Follow-up status never establishes academic standing, appointment attendance, enrollment eligibility or a financial decision.

The dataset requires `sis:student:read` and `sis:advising:checkin`, in addition to ordinary report run/manage duties. A dated advisor relationship alone grants no institution-wide reporting. Sharing a report or its static capture does not grant source permissions. Conversation text, private notes, next steps, responses, resolutions, actor/account identities, encrypted payloads and receipts are not selectable fields. Current reports and complete dynamic exports unconditionally exclude records pinned to an earlier canonical account link, including through OR filters, left joins or named relationship copies. Authorized static captures retain their captured metadata under existing report retention/access rules; they never become live action populations.

Save an unsummarized dynamic detail report, then choose **Use students → Choose students for messaging**. Select at most twenty-five distinct students and review them. The server rechecks saved report version, live filters, source permissions, current ownership links and messaging/person-management duties before opening the existing Communications composer. Multiple matching check-ins produce one student recipient. Closure/cancellation or an account-link change can invalidate an old shortlist; refresh and choose again. Message subject/body start empty and no check-in content is copied. Recipient review sends no message and queues no delivery. This dataset offers only messaging; direct registration/billing population requests are rejected independently of a caller's other permissions.

Migration **`20261121000003_AddSisAdvisingFollowUpReports`** adds five minimized date columns and the status/due-date index on the existing working table, with no new event table, permission or grant. Writes maintain date projections in the same optimistic update/audit transaction as the encrypted check-in; individual conversation readers verify all projected dates against authenticated original facts. Ordinary reports query indexed projections without decrypting conversations or replaying academic history; they are not archive-integrity certification.

For an existing installation, pause older application writers while upgrading. The migration validates original encrypted facts, routing/status/version and receipts before deriving dates. It preserves original ciphertext, action receipts, statuses and versions. Each invocation converts at most **200** original records in one atomic validated batch; if more remain it reports an incomplete migration, and rerunning advances the next batch. Reports return an actionable unavailable result until all required date projections are present. Damaged batches fail without partial batch writes; investigate the original evidence rather than inventing replacement conversations. Empty installations need no conversion. Migration retries preserve already verified dates, and destructive rollback is refused. Broader background conversion/load and institutional retention acceptance remain separate.

Validation completed 2026-11-21: **77 focused PHP tests / 536 assertions**, separate real-provider report/graph/population/permission/CSRF/private-response checks, and **six browser scenarios** (three new advising starters and three adjacent attendance report regressions). Coverage includes distinct counts, explicit date/status filters, UTC dates, excluded conversation fields, stale live selections, earlier account links, shared/static source grants, encrypted complete exports, paging, rollback of damaged conversions and 200-record migration continuation. Query and additive schema/index definitions compile for all five framework dialects. Scoped PHP standards, JS syntax and whitespace checks pass. Verification ran sequentially with 96 MiB PHP caps, low scheduling priority, timeouts and one 192 MiB browser worker.

Applied **`20261121000003_AddSisAdvisingFollowUpReports`** to the inspected configured `nomadicjosh_sis` MariaDB database in **0.94 seconds**. All nine before/after check-in/history/support/student/audit/grant checksums matched, the check-in table remained empty and twenty original journal events remained. Existing-data conversion was verified with populated fictional encrypted SQLite records; native populated/load, live multi-engine and institutional retention qualification remain separate.


## Private advising updates

The header bell in the staff workspace and every signed-in portal page now includes **Advising updates**. These are the signed-in account's **own student notices**. Staff privileges or an advisor relationship do not grant access to another student's notification drawer. Staff and advisors continue reviewing student responses in the existing pursuit-specific check-ins and authorized follow-up worklists.

A newly recorded check-in creates **New advising follow-up** for its original linked student account. A real staff/advisor closure or cancellation replaces that notice with **Advising follow-up closed** or **Advising follow-up cancelled**. There is at most one saved notice per check-in. A student's own response marks an existing notice read; it never recreates a notice they deleted. Actions performed by the recipient already count as read. No email, push message, due-date scheduler or background worker is started.

The [shared bell](account-notifications.md) loads available personal notices together. Use **Older notifications**, **Previous notifications** and **Refresh notifications**. Read and unread retained notices stay listed. Program names/codes are explicitly current labels. The list contains no next-step wording, responses, resolutions, private notes or recorder identities. A notice describes the action that produced it; open the check-in for its current state.

**View check-in** verifies and marks the displayed notice read, then opens that exact check-in under its original student/program pursuit. It works for active, responded, closed and cancelled follow-up without requiring a successful degree-progress review or searching through older pages. The normal owner response form is available only while that check-in is open. **Back to notifications** returns to the same page and restores focus to a remaining item or the status. The existing active/finished controls can explicitly switch to the pursuit's broader check-in list. Current owner and account links are checked again for every read and action; a changed link never transfers an earlier conversation or notice to a replacement account.

If acknowledgment is interrupted, choose **Retry opening this update**. The private conversation opens only when the acknowledgment matches the selected notice, check-in, student, pursuit, outcome, time and revision.

Opening **View check-in** acknowledges the displayed notice revision; retries preserve the original acknowledgement time. **Delete notification** physically deletes the personal notice and its read timestamp. It stays deleted across reloads and accepted command retries; there is no trash or notification archive. Deletion preserves the encrypted conversation, original staff/student wording, action receipts, required minimal audit and authoritative academic history. A genuinely later closure or cancellation may create a new notice. New notification rows are never backfilled from older check-ins or manufactured on list reads.

Notice creation/replacement, conversation storage and required audit share the existing transaction and permission/person/student locks. Final source, notice, actor and account checks roll back both records on failure. Original accepted retries perform no new notification write. Read/delete actions use current owner checks, CSRF, notice revision checks and required atomic audit. Source verification compares the bounded encrypted check-in and its genuine action receipt; unavailable or damaged evidence cannot be acknowledged. Notices contain only indexed routing/status/timestamp references in `sis_advising_updates`, with a unique check-in relationship and an owner/read/date cursor index. They are disposable working CRUD, not another event journal or replay projection.

Migration **20261124000007_CreateSisAdvisingUpdates** adds the ULID table without changing earlier conversations, person/student data, permissions/grants or protected events. It supports the five framework schema compilers and uses the existing PostgreSQL reference-column compiler to inherit each parent identifier's actual collation, including converted nondeterministic collations. Current source receipts, canonical account links and encrypted conversations remain authoritative for their existing working scope. Institution-selected retention/disposition, automatic due-date reminders and external delivery remain separate roadmap work. Appointment scheduling is described below.

The shared `student-updates.js` presentation replaces the former registration-only script and serves both waitlist and advising notices through their separate owner-verified services. Notification text and check-in drafts stay in page memory; person preferences are saved on the server, with nothing persisted in browser storage. Data loads when its section opens. Opening/reopening the section stays silent. Closing the drawer, leaving the page or losing access discards displayed private content and delayed results. Bootstrap icons/controls, keyboard return, 320px reflow and 200% text are covered by browser checks.

Validation completed November 24, 2026: **78 focused PHP cases / 655 assertions** in two bounded batches, **42 browser cases** including six new notice workflows and adjacent check-in, registration update, announcement, sound/preference and private cleanup regressions, eighteen complete PHP/mixed-template coding-standard and syntax checks, four JavaScript syntax checks, twenty-five new literal POT messages and gettext/whitespace checks. Actual provider/router tests cover source-revision zero, CSRF, private/no-store/debug suppression, physical deletion and exact finished-check-in navigation. Source/notification/audit/authority failures roll back; paging, owner replacement and original retries preserve their separate facts.

The configured PostgreSQL migration applied in **0.0611 seconds** after inheriting existing converted reference collations; the normal migration runner then safely repeated with no pending work. All **12** captured original table fingerprints remain unchanged, including all twenty journal events, protected heads/receipts and existing advising/person/student/academic/registration-notice records. The new notification table starts empty, and all five owner/reference collations match their actual parents. A server-enforced read-only command authenticated seventeen streams, twenty events, twenty event references and all twenty operation-event receipts. No native business fixture, notice, grant or historical event was added. These are additive-schema/preservation checks; broader native write contention, retention and institutional acceptance remain separate work.


## Schedule an advising appointment

Grant **`sis:advising:appointments:manage`** independently through Access management. Office staff also need `sis:student:read`. Existing advisor-assignment or check-in duties alone do not grant scheduling; the upgrade changes no role/user grants. Super administrators retain their existing implicit authority.

- Staff: **Students → a student → Student programs → More → Advising appointments**.
- Advisor: **My campus → Advising → Program and degree progress → Advising appointments**.
- Student: **My campus → Degree progress → Review progress → Advising appointments**.

Choose **Schedule an appointment**, select an advisor, enter start/end times and student-visible meeting instructions, then save. Only the current primary, active pursuit accepts new appointments. Office staff may select an eligible advisor assigned on the meeting date, including a future assignment. Portal advisors need a current dated assignment and the scheduling duty; they schedule and manage only appointments hosted by their own canonical person/account. Other assigned advisors' appointments may be read within the existing pursuit scope but do not become editable.

The form explicitly shows the institution timezone, taken from application configuration. Times are institution-local, even when the browser is elsewhere; the server stores their exact UTC instants and retains the original timezone/local wording. Clock-change minutes that do not exist or occur twice are rejected instead of silently shifted. Technical bounds are one future, same-day appointment lasting **5–240 minutes**, within **366 days**, and **twenty active appointments per pursuit**. These limits bound interactive work; they are not an institutional academic or attendance policy.

Both participants must be free of overlapping scheduled advising appointments across pursuits. Adjacent end/start times are allowed. The check follows canonical person identities when someone is both a student and an advisor. It returns a general conflict explanation without exposing another student's calendar. This checks advising appointments only: review teaching, registration and other commitments separately. Scheduling reserves no room, creates no meeting link, sends no invitation and creates no notification. The day before, the student gets an [email reminder with a calendar file](#appointment-reminder-email). Dated availability and owner self-booking are described below. Recurring office-hour patterns, external calendars and broader schedule integration remain separate work.

## Reschedule and record appointment outcomes

If **Finished appointments**, **More appointments** or **Previous appointments** fails to load, the last successful page stays visible. Choose **Retry appointment page** to retry that view and page position.

Use **Reschedule appointment** on the saved card to choose a fresh future time for the same host. The current primary pursuit, dated host assignment, account links, timezone and conflicts are checked again. Changing the host is an explicit cancellation followed by a new appointment. Original instructions, times and timezone stay visible under **Appointment changes**. After ten reschedules, cancel and create a replacement if necessary; cancellation remains available at the limit.

Use **Cancel appointment** with a student-visible reason, or record **Held** or **No-show** after the scheduled end. The original scheduling and every accepted change remain retained. Finished appointments cannot be rescheduled; held/no-show corrections use the separate office duty described below. Attendance is an operational observation, never a completed check-in, a grade, eligibility approval, advisor assignment or academic standing decision. Record an actual completed check-in separately using the existing workflow; attendance never manufactures one automatically. Reasoned held/no-show corrections are described below; institutional retention/disposition remains separate work.

## Recover appointment changes and attendance

Scheduling, rescheduling, cancellation, Held/No-show and both attendance corrections keep one exact command while confirmation is uncertain. Choose **Check saved appointment action** to compare the original submission with the saved action without repeating the write. The comparison sends the original fields privately to the receipt endpoint. It verifies the submitting account, references, action, previous version and wording, including the host for a new appointment and the proposed times and time zone for a schedule or reschedule. The receipt shows the original action, outcome, recorded time and, for scheduling or rescheduling, the original appointment time. The current appointment page loads separately. If that refresh fails after the receipt is verified, use **Refresh appointments** to retry only the read.

An unexpected appointment identifier, outcome or version in a successful response also leaves confirmation uncertain. If a receipt comparison fails, the current appointment list cannot establish that the original request was accepted. After leaving the screen, a separate reference lookup reads only the saved action. It cannot compare a discarded draft.

If no receipt can be verified, the original command remains guarded and **Retry original request** is still available. The appointment and operation IDs, expected version, advisor, proposed times and reason do not change on retry. Accepted scheduling returns to the first scheduled page. Other actions retain the original page or exact calendar/timetable selection.

A definite refusal retains the full proposal and requires **Refresh appointments** before another save. A failed refresh keeps that requirement. Current reads preserve proposed wording and times while obtaining the current operation/version. If the original action is no longer allowed, its form remains separately visible with saving disabled. A reschedule or attendance observation cannot silently become cancellation after an account-link change, and an obsolete attendance correction cannot switch direction. **Keep appointment unchanged** requires deliberate local discard before another action. Removed scheduling eligibility retains the proposed advisor and times for review without allowing another save.

Unsaved forms require confirmation before leaving, including returning from an exact calendar record through the outer staff drawer. Access loss or malformed/mismatched selected details clear the private appointment context. Replies after replacement, disconnection or page exit cannot restore it or start another read/write. The component accepts the domain's complete bounded seventeen-entry history and uses relative control text sizes, visible keyboard status/focus and narrow-screen wrapping. No draft, proof or private wording is saved in browser storage.

The [appointment and attendance completion qualification](student-browser-qualification.md#appointment-changes-and-attendance-completion-bundle) connects genuine charged registration to advisor rescheduling/attendance/follow-up, owner cancellation after an ended advisor relationship, and office scheduling with reasoned corrections in both directions. Revoked independent correction authority and a competing later correction refuse unfinished work. Original receipts preserve the later outcome and all academic/financial facts. Availability offers, self-booking and calendar exports retain their separate workflows; institutional retention and native/manual acceptance remain open.

Office staff can resolve older appointments after the pursuit changes or becomes inactive. New times require the current primary pursuit. Ending an advisor assignment or disabling advisor eligibility removes portal scope; office staff retain their independent duty. A changed student account link does not transfer earlier appointments to the replacement account: the earlier owner loses access, the new owner sees only appointments pinned to them, and staff can only cancel earlier-account records. Host account relinking similarly blocks new times/attendance on an earlier host account; the student may still cancel their own future appointment.

## Find the original appointment action

Open **Find a saved appointment action** in the same student program's appointments. Enter the **Appointment identifier** and **Appointment action reference** shown with the original submission. For office or advisor scheduling, both references are the same. For a later change, use its distinct action reference. Only the person who submitted the action can retrieve it, and their current access to that student, appointment and action must still permit it. Attendance corrections still require the independent office correction duty.

Choose **Check current appointment** to see the latest status, meeting time and version alongside the original action. For example, a correction to No-show leaves the earlier Held receipt intact. Retry a failed read from the same receipt. A mismatch clears the details.

Receipts omit meeting instructions, student wording, reasons and account identifiers. An earlier receipt does not replace later rescheduling, cancellation or attendance. Owner self-booking uses its own finder under [Find the original advising booking](#find-the-original-advising-booking).

## Student appointment view and cancellation

Students can read only their own account-pinned appointments, including finished records under historical pursuits. Office privileges do not bypass this owner-only endpoint. A student can cancel a scheduled appointment **before its start**, with a reason visible to the advising office. After the start, contact the office for a change. Students cannot use the office scheduling/attendance endpoints. Self-booking is available only through verified offered times below; changing a self-booked time uses cancellation and a new booking.

**Scheduled appointments** and **Finished appointments** have ten-row pages, ordered by newest record, with **More appointments**, **Previous appointments** and deliberate refresh. This is a pursuit worklist, not a chronological institution-wide calendar. Opening appointments does not depend on a successful degree audit. Staff **Back to programs** remains usable during a pending save; delayed responses cannot replace another drawer. Drafts remain in page memory through rejected saves/explicit refresh, and lost authority clears private cards and forms. Bootstrap icons/buttons, white cards, semantic labels, accessible errors and keyboard/narrow-screen controls follow the existing workspace and campus themes. No appointment content is stored in browser storage.

## Appointment integrity and deployment

The working CRUD table `sis_advising_appointments` stores ULID routing, status/version and indexed UTC times beside an authenticated encrypted envelope. The original schedule, at most ten reschedules, one outcome and up to five attendance corrections are reconstructed and verified, including actor-bound original intent/result receipts. Personal wording, account/actor identities and receipts are excluded from ordinary serialization and reports. The sealed envelope is limited to 64 KiB; long Unicode details across many changes may require shorter wording. Indexed values must match the authenticated facts. These bounded operational receipts are not a second authoritative event journal.

Writes serialize the access guard, selected student and sorted canonical participants, use expected versions and retain original-result retries. New scheduling/rescheduling rechecks conflicts, current assignment and canonical account context after required audit; source, authority, encrypted/index or audit failures roll back the entire change and coupled writes. Reads recheck ownership/authority and host context before returning. Private routes retain framework CSRF, no-store responses and debug suppression. Accepted retries never create check-ins, notifications, academic events or repeat audit writes. Retried commands still require current authority and account scope.

Migration **20261125000004_CreateSisAdvisingAppointments** adds the indexed working table and independent protected duty/self-implication, without importing appointments or fabricating prior attendance. Destructive rollback is refused pending institution-approved retention. Five database schema compilers are covered; native populated write contention and institutional acceptance remain separate qualification work.


Validation completed November 25, 2026: **100 distinct focused PHP cases / 591 assertions**, including appointment state/source/privacy/rollback tests, existing advisor/check-in/notice/report regressions, workspace rules and actual-provider private HTTP/CSRF checks. Final appointment/rule cases pass **42 / 178** (4.648s, 36 MiB); adjacent advising cases pass **58 / 413** (13.028s, 44.5 MiB). **Twenty browser cases** pass together (23.9s), including seven new appointment workflows, existing advising/check-in/notice behavior, keyboard, 320px/200% text, access-loss clearing, original wording and delayed-save navigation. Twenty-one PHP/mixed-template syntax and complete coding-standard checks, four JavaScript syntax checks, fifty-seven new literal gettext messages, catalog validation and documentation/whitespace checks pass. `/tmp/etsis-advising-appointments-phone.png` was visually inspected. Work ran sequentially at low priority with short deadlines, PHP96MiB and one capped browser worker; no full suite or native populated/concurrent appointment workflow was run.

Applied **20261125000004_CreateSisAdvisingAppointments** to the inspected configured PostgreSQL database in **0.2210 seconds**. All **nineteen** captured original business/journal/support/audit/grant table fingerprints match before/after, including the same twenty original events and original permissions/implications. The only permission addition is the protected, ungranted scheduling duty and its self-implication. The new appointment table starts empty. No original person, student, advisor, check-in, notice, academic or registration fact was changed, and no appointment fixture was added to the installed database. The normal migration runner records the upgrade. Final server-enforced read-only verification authenticates the same **17 streams / 20 events / 20 receipts / 20 associated references**. The environment, keys, database collation and conversion backups remain unchanged. Live multi-engine, institution-led attendance correction/retention and production contention qualification remain open.


## Correct recorded attendance

Grant **`sis:advising:appointments:correct`** separately from the scheduling duty. Office correction requires this duty together with `sis:advising:appointments:manage` and `sis:student:read`; it is never granted by ownership or an advisor relationship. The migration assigns no role or direct-user grants. Portal advisor and student endpoints reject corrections even for an account that holds office permissions elsewhere.

Open the appointment under **Finished appointments**, or use **Appointment calendar → View appointment**. A held record offers **Correct attendance to no-show**; a no-show offers **Correct attendance to held**. Enter a student-visible explanation and save the correction. The current outcome changes while **Appointment changes** retains the original outcome, original words, exact times, later corrections and their recording timestamps. Protected receipts retain the authenticated recorder. The appointment is not reopened, retimed or transferred to a different host.

Corrections are allowed only after the scheduled end, with the original student and host account links still intact. Office staff can correct a historical/inactive pursuit; a new advisor or replacement student account does not inherit the earlier private record. Scheduled and cancelled appointments cannot acquire attendance corrections. Each appointment permits up to **five** corrections, a technical bound for its encrypted working record. At that limit, further disposition requires institutional support review; do not create a replacement academic fact or silently discard earlier wording. This workflow does not change a check-in, course attendance, grade, eligibility or any authoritative academic decision.

Expected versions and actor-bound operation IDs reject stale or changed commands. An accepted retry returns the original result after a later correction without undoing that later fact. Final audit, authority, canonical-link, context and encrypted/index failures roll back the correction and coupled writes. Earlier twelve-action appointments retain their original encrypted facts and receipts; nothing is backfilled.

## Appointment week and month calendar

Choose **Appointment calendar** from the pursuit's appointment screen. Select an **Advising date** and **Week** or **Month**, then choose **Refresh appointment calendar**. **Previous period** and **Next period** navigate civil dates in the current institution timezone. The calendar sorts exact appointment instants chronologically and groups them into local days; this remains correct across clock changes and an institution timezone change. The selected record still shows its original local times/timezone.

Scheduled, held and no-show appointments appear by default. Select **Show cancelled appointments** to include cancellations. Summaries contain only time, status, advisor name and current program code/title, with no meeting instructions, correction reasons, recorder/account identities or raw receipts. A complete period is limited to **100** appointments; an overflow fails without a partial calendar. Choose a week or ask the advising office to review the population.

**View appointment** opens that exact authenticated record, including a finished record, without searching through newest-record pages. The existing owner cancellation, host management and independent office correction rules still apply. **Back to appointment calendar** reloads the same dates/view/filter and restores keyboard focus to the appointment, or Refresh if it no longer appears. **Back to appointment list** returns to the pursuit worklist and its preserved draft. **Back to programs** remains usable while a calendar read is pending. Late responses cannot replace a different record; lost authority clears displayed summaries and pending personal drafts.

Staff and current advisors keep their existing pursuit scope; an empty calendar still requires a real student/pursuit relationship. Owner calendars remain strictly account-pinned and owner-only, including on privileged accounts. Current program/advisor names are labels, never revisions of retained academic facts. A shared history allowance bounds verification across the selected sources; changed records, membership, account links, current labels or authority invalidate the read before private data returns. Viewing a calendar creates only the existing metadata access audit, with no message or academic write.

## Recover private appointment calendar reads and downloads

A refresh, period change or return from a selected appointment clears the earlier summaries and download control while current appointments load. If the read fails, **Retry calendar read** repeats that exact date, view and cancellation filter. Failed previous/next navigation leaves the selectors at their last confirmed period; retry still requests the failed destination. Changing a selector discards that retry and requires **Refresh appointment calendar** for the newly chosen values. Read failures show a general recovery message without upstream diagnostics.

**Back to appointment calendar** reloads the exact period and filter used to open the appointment. A failed return exposes the same read recovery; success restores keyboard focus to the selected appointment, or Refresh if it no longer appears. Appointment cancellation and other changes retain their existing original-request recovery and leave guard. **Back to appointment list** remains usable during a calendar read. Lost authority or a mismatched period, filter, record identity or bounded response clears private summaries and selected details.

Only the successfully displayed owner period is eligible for **Download advising calendar (.ics)**. Editing a selector, starting another read or opening appointment details invalidates the previous download source. Delayed reads or preparations cannot replace a newer period or start a download after leaving, closing or replacing the view. Closing a drawer or exiting the page clears private state and releases temporary download URLs. Reopening requires a fresh context. Date, filter, details and recovery state stay in page memory.

The owner, office and advisor views support keyboard read recovery, actual doubled text and narrow-screen reflow. The class timetable remains independent. Calendar reads and downloads retain current owner/duty checks, framework CSRF, private responses and the existing metadata audit; they do not change an appointment, charge or authoritative academic fact. A genuine later cancellation retains its appointment's opaque export identity and advances its revision while the original booking receipt remains unchanged. Calendar-client import/merge behavior, automatic synchronization and institutional retention acceptance remain separate work.

## Advising appointments on My timetable

**My timetable** now includes a separate **Appointment calendar** for the signed-in student's own appointments across their pursuits, including historical pursuits. It needs no course term or class enrollment. The owner identity always comes from the session, never from a submitted student/account ID. It does not expose another student's appointments to staff or to an advisor; advisors continue using their assigned student's pursuit calendar.

The class timetable and advising calendar load and render independently, so a slow class response does not delay the advising calendar. A student with no classes can still view and cancel a future advising appointment; a class timetable failure leaves advising available, and an advising failure leaves class times available. Selecting a class term does not redefine the advising period. These remain separate calendars: advising appointments do not enter the published-class overlap comparison or registration conflict policy, reserve a room or send an invitation. Dated availability and self-booking are described below. Finite recurring availability and institution booking limits are described below. Private calendar downloads are described below. [Reminder emails](#appointment-reminder-email) are described below. Broader cross-calendar/resource conflicts and automatic calendar synchronization remain unchecked work.

Migration **20261125000005_AddSisAppointmentCalendar** adds an owner/start-time index to the existing encrypted working table and the independent protected attendance-correction duty/self-implication. It changes no original appointment, journal, student, advisor or grant data and creates no report, event type, alternate journal, worker or dependency. The current model accepts genuine new correction actions without numbered wrappers or rewriting earlier facts. Index and permission setup is retry-safe; destructive rollback remains refused pending institutional disposition. Five schema compilers are covered; populated native scheduling contention and institution-led acceptance remain separate qualification.


Validation completed November 25, 2026: **149 distinct focused PHP cases / 912 assertions**, including the current appointment model/calendar, earlier scheduling/check-ins/notifications, academic timetables, shared civil-date rules, workspace duties, five schema compilers and actual-provider HTTP/CSRF/private-response checks. The final appointment/calendar/rule batch passes **75 / 423** (10.031s,38MiB); adjacent advising/timetable regressions pass **74 / 489** (15.334s,50.5MiB). **Twenty-three browser cases** pass together (19.6s): fourteen appointment cases including seven new correction/calendar flows, plus nine class-timetable cases across Harbor, Quad and Horizon. Coverage includes owner cancellation without classes, independent class failure, exact finished-record navigation, period/filter/focus returns, 320px/200% controls, access-loss clearing and delayed calendar navigation. `/tmp/etsis-appointment-calendar-phone.png` was visually inspected. Sixteen explicit PHP/mixed-template paths pass syntax and complete coding standards; three changed application JavaScript files pass syntax; twenty-seven new literal gettext messages, catalog validation, three documentation targets and whitespace checks pass. Checks ran sequentially with low priority, PHP96MiB, short deadlines and one capped browser worker. No full suite or populated native appointment workflow/contention test was run.

Applied **20261125000005_AddSisAppointmentCalendar** to the inspected configured PostgreSQL database in **0.0887 seconds**. All **twenty** captured original table fingerprints match, including every earlier appointment byte, existing permission/implication and role/user grant, original audit row and protected journal/support fact. The installed appointment table remains empty; no native appointment, attendance, academic fact or notification was created. Final server-enforced read-only history verification authenticates the same **17 streams /20 events /20 receipts /20 associated references**. The owner calendar index exists as `sis_advising_appointments_saa_owner_calendar`: PostgreSQL's framework compiler prefixes the short index name with its table. The migration retry guard now uses that actual name, and a direct retry succeeds under server-enforced read-only mode, proving it attempts no repeated DDL or data write. The environment, database collation, encryption keys and conversion backups remain unchanged.


## Download a private advising calendar

In **My timetable → Appointment calendar**, choose a week or month, set **Show cancelled appointments** if needed, and select **Refresh appointment calendar**. Then use **Download advising calendar (.ics)** in **Take your advising calendar with you**. This works without a class enrollment or term and remains available when the separate class timetable cannot load. Only this personal calendar offers the download; the staff and assigned-advisor pursuit calendars keep their separate viewing duties.

The file covers the displayed complete period across your own current and historical pursuits. Scheduled, held and no-show appointments are included; cancelled appointments are included only when the displayed filter requests them. There is one entry per appointment even if the institution-local display spans two dates. UTC instants preserve actual times across timezone changes. The existing limit of **100 appointments** applies: an overfull month fails completely, so choose a week rather than accepting a partial file.

All entries use the generic **Advising appointment** title. Names, program information, instructions, attendance outcomes, reasons, meeting links, student/account identities and protected receipts are omitted. Entries are marked private; active entries are busy and cancelled entries are transparent. Keep the downloaded times private. There are no attendees, invitation method or alarms in the file.

Import the file deliberately using your calendar application's calendar-file import. This is a snapshot, with no public subscription address, automatic synchronization or invitation. The [reminder email](#appointment-reminder-email) attaches the same calendar entry for one appointment. **My timetable** remains the current source. Later exports retain the appointment's opaque identity and advance its revision after a reschedule, cancellation or outcome change. A cancelled entry is marked cancelled when included. External clients control their import/merge behavior; do not assume an import will remove an older entry, especially if an appointment has moved outside the newly selected period. Review old imported times when plans change. Provider-specific synchronization and client qualification remain separate roadmap work.

Download preparation requires the current signed-in owner, both the recorded owner and current canonical person/account link, verified appointment data and current pursuit context. A supplied student/account ID cannot select someone else's appointments, including for a privileged user. The service rechecks the complete selected snapshot and owner after its required metadata preparation audit, rolling back that audit if preparation fails. Existing encrypted appointment receipts and academic history are unchanged. There is no saved server artifact, job, new schema or academic event.

The calendar checks that each date in the selected period is present, that the day boundaries are continuous in the institution timezone, and that each appointment appears on every date it spans. An inconsistent response clears the appointment cards and disables downloads until a valid period is loaded.

The button uses the existing private, CSRF-protected portal transport. The download must match the revision of the displayed calendar for that owner, date range, view and cancellation filter. Changing those controls invalidates the displayed source. If an appointment or its verified context changed, preparation clears the obsolete calendar and offers a retry of the same period before another download. Delayed responses cannot download another period or a closed screen. Preparation has a timeout, failures show safe retry guidance, lost authority clears private cards, and temporary browser object URLs are released. No appointment data is put in browser storage.

## Appointment reminder email

When a scheduled advising appointment starts within the next 24 hours, the student is emailed a reminder with a calendar file (`advising-appointment.ics`) attached. The file opens in any calendar program; no Google or Microsoft connection is needed. Room booking stays with the advisor's existing scheduling.

The email says when the appointment is, with the time zone named in full (for example "Tuesday, August 11, 2026, 3:00 pm to 3:30 pm Pacific Daylight Time"), and who it is with. To see the meeting details or cancel, the student signs in and opens **My timetable**; the email links there. It doesn't include the appointment wording, because that wording can be a reason or a correction rather than meeting details, and it never includes check-in or advising notes. The calendar file has the time, a generic title and the My timetable link, with no participant names. It is the same calendar entry the private calendar download gives (same identity, with its revision as the sequence number), so a calendar program that already has the appointment updates it.

Rules:

- **When:** a scheduled task (`sis:advising:reminders --apply --limit=20`, every minute, only while live mail is enabled) queues a reminder once the appointment's start is within 24 hours. An appointment booked or moved to less than 24 hours away is reminded on the next run, as long as it hasn't started.
- **Once per time:** each appointment revision gets at most one reminder. Rescheduling makes a new revision, so the student gets a fresh reminder for the new time, with a higher calendar sequence number. A cancelled, finished or already-started appointment gets none, and a reminder queued before a change is skipped.
- **Who:** the student only, at the sign-in email of the account that owns the appointment. If the student's person record has since moved to another account, the earlier account isn't emailed. Advisors aren't emailed; scheduling has never emailed them.
- **Delivery:** the task works in small batches and leases each reminder to one run, so overlapping runs never send twice. Mail delivery can't promise exactly-once handoff: a handoff that started but wasn't confirmed is marked uncertain and is never sent again automatically, rather than risking a duplicate.
- **Records:** `sis_advising_appointment_reminders` keeps only routing and delivery state (appointment, revision, start time, state and times), never the message or address. Rows are removed 30 days after they were queued, and with the appointments if [advising record retention](advising-record-retention.md) deletes them. Email bodies are never logged. The mailer needs the calendar as a file, so it is written to an anonymous temporary file that is removed as soon as the handoff ends.

```bash
php codex sis:advising:reminders            # shows usage; changes nothing
php codex sis:advising:reminders --apply --limit=20
```

Migration `20261228000006_CreateSisAdvisingAppointmentReminders` creates the table. It supports every PDO driver and refuses rollback.

## Offer dated advisor availability

Dated availability uses the existing **`sis:advising:appointments:manage`** duty. It grants no new student, academic, financial or person-editing access. Eligible faculty/active employees with a linked enabled account can manage their own windows under **My campus → Advising → Manage my availability**, even before an advisee is assigned. Office staff additionally need `sis:student:read`; use **Students → More tools → Advisor availability**, search the bounded advisor directory and choose **Manage availability**. This office directory includes eligible advisors and hosts with recorded availability, even after employment eligibility ends or their account becomes disabled or unlinked. Staff can find and close those earlier windows through their independent office scope; these historical directory entries do not make the host eligible for new offers, assignment or booking. No new permission or role/user grant is introduced.

Choose **Add availability**, enter a future same-day window and the minutes per appointment, provide student-visible meeting instructions, then save. Times explicitly use the institution timezone. A window lasts up to four hours; equal **5–120 minute** slots must divide its elapsed duration exactly. A window cannot cross a clock change or contain ambiguous/nonexistent civil minutes. Offers can start within the next 366 days. Technical interactive limits are **100 upcoming open windows per host**, **twenty open windows per host/date**, and at most **48 slots in one window**. These bounds do not define an academic attendance policy.

Availability windows for the same host cannot overlap; adjacent windows are allowed. Existing appointments do not prevent offering a broader window, but their occupied times are excluded when students choose slots. Add availability creates one explicitly dated window; **Recurring availability** creates a reviewed finite weekly pattern as described below. To change dates, duration or instructions, close the original offer and add a new one. The original instructions and accepted create/close receipts remain retained. Upcoming and finished pages contain ten records, with cursor navigation; expired open windows appear in Finished and cannot supply a future booking.

## Recover dated availability offers and closures

Dated offer creation and individual closure retain one exact command until both its accepted result and the required current availability page load. Use **Retry original request** after an uncertain reply or failed required read. The original window ID/version, institution-local times/timezone, slot length, instructions and closure reason remain fixed in page memory. Fields, alternate actions, pages, advisor returns and drawer closure stay guarded during recovery. Accepted creation returns to the first upcoming page; closure retains its original page/cursor.

A definite refusal preserves the full draft and requires **Refresh availability** before another save. Failed refreshes keep that requirement. Review the current window/version before submitting revised wording. If a window closed elsewhere or disappeared from the current page, its **Unsent availability closure reason** remains separately visible and is never applied to a replacement window. If host eligibility ends, the complete proposed offer remains visible with saving disabled. Use **Discard availability draft** deliberately before leaving obsolete work behind. An independent new-offer draft survives another window's successful closure.

If moving to another availability page fails, **Refresh availability** retries the requested position. The earlier page stays visible with editing paused until the requested page loads. A response for a different advisor, position or upcoming/finished filter clears the private view.

Unsaved drafts require confirmation before returning to advisor search, changing pages, opening recurring offers or closing the drawer. Access loss clears private instructions, reasons and recovery state while preserving the authorized return path. Denial inside the recurring-offer screen also clears the parent availability context and restores that return. Malformed records fail closed; detached, replaced and exited controls cannot restore private data or issue follow-up reads/writes. Sensitive state stays in page memory. Office and advisor views use relative text sizes, narrow-screen wrapping and keyboard status/focus.

The [dated availability completion qualification](student-browser-qualification.md#dated-advisor-availability-completion-bundle) connects actual charged registration, offer creation, owner self-booking and closure without cancelling the booked appointment. Revoked offer-management authority clears an unfinished draft; a genuine competing closure retains the obsolete reason for explicit discard. Original offer/closure/booking receipts preserve later outcomes and the complete protected academic/financial fingerprint. Reviewed recurring-offer recovery is described below; institutional retention and independent native/manual acceptance remain separate.

## Book an offered time as a student

Open the current primary program's **Advising appointments**, then **Book an available time**. Select an assigned advisor and **Availability date**, choose a window, select a free time and review the instructions before **Confirm booking**. Students need ownership of the current primary active pursuit, not an appointment-management duty. The server verifies the advisor's genuine dated assignment covers that meeting date, current advisor eligibility, both canonical account links and the institution timezone. A future assignment may supply a future offered date; it does not grant broader advisor access today.

Only complete grid-aligned slots from an actual open offer can be booked. The browser cannot choose an arbitrary start/end, host, account or appointment length. Both participants must be free of overlapping scheduled advising appointments, including when a person also has a student or advisor capability. A free-time response contains no other student's identity, record or reason for unavailability. Browsing does not reserve a slot. Confirmation serializes the existing access/student/canonical participant locks, rechecks source version and conflicts after required audit, and atomically stores the appointment and its audit. A filled, closed, changed or no-longer-authorized source cannot produce a partial booking. Existing twenty-active-appointments-per-pursuit limits still apply.

The accepted appointment retains the exact original window identity/version, host/account binding, time grid and original meeting instructions inside its encrypted working record. Earlier office-created appointments keep their original absent booking-source shape and receipt hashes. The typed source verifies the original slot again during restoration; later office rescheduling retains that original booking source separately from the changed appointment time. An accepted retry returns its original result even after an offer closes, a later appointment change or pursuit inactivity, subject to current owner/account scope. It never overwrites that later state or recreates an appointment.

The appointment appears in the existing student/office/advisor views and **My timetable**. Students may cancel before the start, then book a new time where needed; cancellation makes the time free while preserving the earlier appointment and receipt. No email, meeting link, room reservation, notification, charge, academic event or completed check-in is created by self-booking. Teaching/registration commitments remain outside the existing advising-only conflict check.

The booking screen checks the program, advisor, date and window before offering slots. Times must fit the window and follow its slot interval. A save reply must identify the original appointment at version zero with scheduled status. An unexpected reply keeps the original request locked for retry. Checking the current appointment separately allows a later cancellation or reschedule to remain visible.

## Recover student self-booking and offered choices

After **Confirm booking**, the browser keeps the exact original appointment ID, window ID/version and offered start until it has both the original result and the exact current appointment. Use **Retry original request** after an uncertain write or failed required appointment read. Advisor/date choices, alternative slots, pursuit navigation and returns remain guarded during recovery. The current appointment is displayed separately from the original booking acceptance: a later cancellation remains Cancelled, and a later time/status is never replaced by an original retry.

A definite refusal disables the old confirmation. Use **Refresh booking choices** or **Keep choosing**, then explicitly select a freshly loaded time before confirming again. A failed source refresh retains the earlier proposal with confirmation disabled. An occupied slot disappears from fresh choices; another free time receives a new appointment ID. Current capacity, missing advisors, denied access and mismatched source identities cannot reuse the old confirmation. An unconfirmed selected time requires confirmation before leaving; deliberate advisor/date changes clear the earlier choice.

Offered-time reads remain bounded and independent of degree-review availability. A date entered while initial advisor context loads remains usable. Later date changes invalidate outstanding window/slot replies. Source reads clear obsolete opening controls; denied access clears private instructions and the pending command while preserving the return to appointments. Detached confirmations, replaced workflows and page-exit replies cannot restore details or begin another read/write. Choices and recovery state stay in page memory, with actual doubled-text and 320-pixel keyboard accessibility checks.

The [student self-booking completion qualification](student-browser-qualification.md#student-self-booking-and-offered-time-completion-bundle) connects genuine charged registration to accepted-booking recovery after real offer closure/later cancellation and to a genuinely occupied slot requiring fresh explicit selection. Original booking receipts preserve later outcomes and the complete protected academic/financial fingerprint. Dated/recurring offer authoring, broader resources, institutional retention and native/manual acceptance retain their separate scopes.

### Find the original advising booking

Keep the **Advising booking reference** shown before confirmation. If the reply or the required
current appointment read fails, **Check saved advising booking** verifies the original booked
time without resubmitting, then reads the current appointment separately. An unavailable receipt
keeps the exact original request available for retry. The current appointment must start with the original booked time. Later actions must support the current time, status and version before the screen shows meeting details.

After leaving the appointments view, choose **Find your saved advising booking** in the same
pursuit, even if new bookings are currently unavailable. Only the original booking account that
still owns the student record can open this receipt. It shows the original time without appointment
instructions. Office- or advisor-scheduled appointments do not appear as self-booking receipts.
**Read current booked appointment** displays the present time or status separately. Closing the
original offer or cancelling the appointment does not rewrite the booking. The lookup is audited
and changes no registration, academic or financial facts.

## Close availability without changing appointments

Expand **Close availability**, enter a reason and choose **Confirm closure**. This stops new bookings from that window immediately; accepted appointments remain scheduled with their original instructions and source. Review or cancel those appointments separately through their existing authorized workflow when needed. Reoffering the same hours does not make an already occupied time free. Closure is final for that window; add a replacement offer instead of reopening or overwriting it.

Original-result create/close retries remain exact after expiry or closure, and changed actors/payloads or stale versions are rejected. A changed canonical host account does not transfer earlier availability to the replacement account. The replacement advisor sees only offers pinned to them; students cannot book an earlier host-account offer, while independently authorized staff can close it. A changed student account link likewise cannot inherit an earlier self-booked appointment. Current duty, actor, host eligibility/account context, stored encrypted/index facts and required audit are rechecked before completion; failures roll back the command and coupled changes.

The shared screen uses Bootstrap icons/controls, white cards, bounded candidate/window pages, preserved creation/closure drafts and explicit confirmation. Student selection, review and retry identities remain in page memory. Changing advisor/date invalidates pending selections; delayed responses cannot replace a changed filter or another drawer. Loss of access clears private instructions and drafts while preserving **Back to appointments**. Keyboard, phone-width and enlarged-text controls follow the current campus theme.

Migration **20261125000006_CreateSisAdvisingAvailability** adds one indexed ULID working table with an authenticated encrypted envelope bounded to **32 KiB**. Its immutable offer and single closure are reconstructed from at most two actor-bound operational receipts; indexed routing/status/version/time values must match those facts. The existing encrypted appointment optionally retains a compact verified original booking source. Both tables are operational CRUD, not parallel authoritative event journals. Original profile, advising-assignment, academic and financial histories remain unchanged; no older availability or booking is inferred. Destructive rollback is refused pending institutional retention/disposition. Finite weekly recurrence is now described below. Reviewed booking limits and participant class checks are described below. Institutional retention, additional resource/teaching models and external reminders/invitations remain separate work.

Availability/self-booking validation completed November 25, 2026: **184 distinct focused PHP cases / 1,063 assertions** pass. The appointment/availability/calendar/rule batch passes **109 / 566** (13.260s,38MiB); adjacent advising/check-in/update/report/timetable checks pass **74 / 489** (15.918s,50.5MiB). A subsequent directory regression batch passes **63 / 320** (13.314s,42.5MiB), overlapping earlier cases and adding only **one / eight** to those distinct totals. Cases cover competing students, aligned slots, daily/upcoming bounds, genuine original retries, inactive pursuits, disabled/replaced/unlinked host accounts, private owner and independent office/advisor scope, damaged envelopes/indexes, five schema compilers, and final audit/duty/source rollback. Actual-provider HTTP checks exercise the new routes with CSRF and private responses. No protected event, check-in, academic fact or notification is manufactured.

**Forty-two distinct browser cases** pass in separate single-worker batches: twenty appointment/availability cases (final15.8s), and twenty-two adjacent workspace/advising/check-in/update/timetable cases (20.1s). New flows cover office offer/closure and retained drafts, personal advisor availability, owner review/confirmation with a stable retry ID, access-loss clearing with usable return controls, and delayed slot responses after changing the date. Keyboard, 320px/200% controls and accessibility checks pass; `/tmp/etsis-self-booking-phone.png` was visually inspected. Twenty-four explicit PHP/template files pass syntax and complete coding standards; five application JavaScript files pass syntax; sixty-eight new literal gettext messages, catalog validation, three documentation targets and whitespace checks pass. Checks remain bounded and low priority; no full suite or populated native availability/booking contention run was performed.

Applied **20261125000006** to the inspected configured PostgreSQL database in **0.1317 seconds**. All **twenty original table fingerprints** match, including original permissions/implications, every role/user grant, earlier appointments, audit and protected journal/support bytes. The new availability table is empty and the earlier appointment count is unchanged; no native business fixture was created. Final server-enforced read-only history verification authenticates the same **17 streams /20 events /20 receipts /20 associated references**. A direct migration retry also completes under server-enforced read-only mode, proving it attempts no repeated DDL or data writes. Environment, collation, encryption keys and conversion backups remain unchanged.

## Review a recurring availability pattern

Open an advisor's availability using the existing office or personal advisor path, then choose **Recurring availability → Add recurring availability**. Recurring offers use the same independent management duty and canonical host/account scope as individual windows. Students continue using **Book an available time**; recurrence grants them no management access.

Enter inclusive **First pattern date** and **Last pattern date**, daily start/end times, and one or more **Availability weekdays**. **Repeat every number of weeks** accepts 1–12: for example, 2 offers alternate weeks. The week containing the first pattern date is the first week, anchored to its Monday. This matters when the first date falls midway through a week: only selected weekdays on or after that date are included, and the next included week follows the selected cadence.

**Skipped availability dates** is optional, with one ISO date per line. Every skipped date must otherwise be an occurrence within the pattern; an unrelated holiday does not silently alter the schedule. Choose minutes per appointment and meeting instructions for all generated windows. The form retains the displayed institution timezone even if a separate availability refresh occurs.

Choose **Review dated windows**. Review every generated date, its local hours/timezone, the slot size and instructions before confirming. A pattern is finite and contains **at most twenty windows**; shorten the range or use separate reviewed offers for longer schedules. All existing individual-window rules still apply: future starts within 366 days, same-day duration up to four hours, exact 5–120-minute slots, no ambiguous/nonexistent clock-change minute and no window crossing a clock change. Civil weekly dates preserve their local start time across seasonal UTC-offset changes. An invalid occurrence rejects the complete pattern; explicitly skip that occurrence or change the times.

**Keep editing** reloads current context and restores dates, selected weekdays, skipped dates, minutes and instructions. A changed draft invalidates a response that was still loading. An uncertain confirmation retains its original offer/window IDs and proof for exact recovery; a definite refusal disables it and requires a fresh review. Reviews expire after twenty minutes. Changed details, an expired unaccepted review, another actor, a changed account/timezone or a different channel require a new review. If the institution timezone changed, return to availability and reopen the pattern to review times in the new timezone. No windows or appointments are created by reviewing.

## Offer the reviewed windows together

Choose **Confirm recurring offer**. All listed windows are created in one transaction under the same access and canonical host locks used by individual offers and booking. A new overlapping offer, the **100 upcoming open windows per host** or **twenty open windows per host/date** limit, lost authority, source damage or required-audit failure rejects the complete offer. No partial series remains. The source, current eligibility/account/timezone, times and review expiry are checked again before completion.

The accepted series retains its original normalized pattern and every exact dated window ID/time. Each real member retains its original series reference and ordinary create/close receipts; earlier single-window records keep their absent-series shape and original intent hashes. All generated windows use the existing availability worklist and self-booking workflow. Creating an offer does not schedule an appointment or reserve a room; occupied advising times remain excluded from students' free slots.

**Recurring availability** lists ten original offers per page. **View recurring offer** shows the complete bounded member list, current individual closures and expired-window labels. **Back to recurring offers** retains the selected list page; **Back to availability** restores the individual-window screen and its page. Entering recurring offers requires deliberate discard of an unfinished individual-window draft. The shared controls use the current office/campus branding, white cards, labelled fields, keyboard focus and narrow-screen reflow. Personal drafts and review proofs stay in page memory, and lost access clears private content.

An accepted retry returns the original offer result after expiry or later individual/series closure without reopening anything. Genuine account links and current authority still apply: a replacement advisor account cannot inherit an earlier series; independently authorized office staff can find the recorded host and resolve it. Retries verify the genuine member set, with no inference from unrelated windows or current catalog facts.

## Close the remaining recurring windows

Open **View recurring offer**, enter a reason, then choose **Review remaining-window closure**. The preview includes the complete set of open windows whose end has not passed. A window already in progress is included if it could still supply a future slot. Earlier individual closures and fully expired windows are excluded and retain their exact original facts. If none remain, there is no series-closure action.

Choose **Close listed windows** to close the entire reviewed set together. A new individual closure, changed member, stale expected version, expired review or changed time boundary requires reviewing the remaining set again. The browser cannot silently close a subset, change the reason after review or add a window from another series. Final audit, permission, canonical-account context and source checks preserve atomic rollback.

Confirmed appointments remain scheduled with their original instructions and original booking source, including appointments in a window being closed. Use each appointment's existing authorized cancellation/rescheduling workflow when necessary. Series closure prevents new bookings; it does not cancel meetings, record attendance/check-ins, alter academic eligibility or send invitations. It is final: offer a new reviewed pattern to replace the remaining hours. Exact accepted closure retries return the original selected-window result without rewriting individual closures or earlier appointments.

Migration **20261125000007_CreateSisAdvisingAvailabilitySeries** adds one indexed ULID operational table. Its authenticated encrypted envelope is bounded to **32 KiB**, contains at most twenty original members and reconstructs at most two genuine coordination actions: creation and optional remaining-window closure. Member reads verify the complete original host/account/time/instruction/series relationship and any series closure, while indexed parent routing/version/status must agree with its envelope. It introduces no academic event type, alternate journal, permission/grant, report, worker or dependency and does not convert earlier windows into invented series. Institution booking limits are described below. Current participant class checks are described below. Institutional disposition/retention, additional resource/teaching models and external reminders remain separate work.

Recurring-availability qualification completed November 25, 2026: **218 distinct focused PHP cases /1,193 assertions** pass in bounded sequential batches: series/current-provider checks **56 /236** (13.921s,42.5MiB), existing appointment/availability/calendar rules **107 /566** (13.100s,38MiB), and adjacent check-in/update/report/timetable checks **55 /391** (11.931s,46.5MiB). Coverage includes genuine generated offers and student booking, original-result retries, independent closures/expired windows, host-account isolation, complete-set review/expiry, final audit/duty/account/member rollback, daily/upcoming limits, ten-row paging, the twenty-member/maximum-Unicode envelope bound, five schema compilers and actual-provider private/CSRF routes. **Thirty-five browser cases** pass: twenty-four appointment/availability cases (19.5s) and eleven adjacent workspace/timetable cases across campus themes (11.1s). Draft restoration, stable retry payloads, changed-draft/denied-response cleanup, keyboard controls, 320px/200% reflow and accessibility checks pass. `/tmp/etsis-recurring-availability-phone.png` was visually inspected. Sixteen explicit PHP/template files pass syntax and full coding standards, two application JS files plus the changed browser file pass syntax, and fifty-four new literal gettext entries/catalog validation, three documentation targets and whitespace checks pass. No full suite or populated native series/booking contention run was performed.

Applied **20261125000007** to the inspected configured PostgreSQL database in **0.0846 seconds**. All **twenty-one** captured original-table fingerprints match, including earlier availability, appointments, original permissions/implications, role/user grants, audit and protected journal/support bytes. The new series table is empty; no native business fixture was created. Final read-only verification authenticates unchanged **17 streams /20 events /20 receipts /20 associated references**, and a direct migration retry succeeds under server-enforced read-only mode. Environment, collation, encryption keys and conversion backups remain unchanged. Checks stayed low priority, PHP96MiB with short deadlines, and one capped browser worker with forty-second outer bounds.

## Recover reviewed recurring offers and remaining closure

If the first recurring availability page or a continuation fails to load, choose **Retry recurring availability page**. It retries the same advisor and position without submitting an offer or closure. A page for a different advisor or position clears the private view. Staff availability reads recheck the requested page after audit, including an empty page and the extra record that determines whether another page exists. The student booking view rechecks the end time before returning offers for the selected day.

After either reviewed confirmation, the browser retains the exact series ID, member IDs, pattern or reason, expected version, revision and review proof until the accepted result and the exact current series both load. Use **Retry original request** after an uncertain write or failed required read. Fields, Keep editing, alternative actions, advisor/drawer returns and navigation stay guarded during recovery. A later individual closure remains visible in the current member list; original retries never reopen it or change a confirmed appointment.

A definite refusal disables the old confirmation. **Keep editing** must load current context before restoring the complete pattern or closure reason. A failed reload keeps the refused confirmation disabled. Review again before submitting a new confirmation. If the remaining set changed, the fresh preview explicitly lists the current subset; it never silently changes a captured command. If no windows remain, the unsent closure reason stays separately visible for explicit discard. Losing creation eligibility preserves the proposed pattern with review disabled.

Unfinished patterns and reasons require confirmation before leaving, including drawer closure through the parent dated editor. Denied or mismatched detail/review identities clear the whole private availability context while preserving the advisor-search return. Changed drafts reject delayed reviews; inactive, detached, replaced and exited controls cannot restore details or issue follow-up actions. Submission captures current field values even when browser restoration did not emit input events. Review matching follows the server's permitted edge-whitespace trimming and preserves Unicode spacing and wording. Drafts and proofs stay in page memory. Accepted detail recovery retains the original list cursor for return, and failed paging commits no new cursor.

The [recurring offer completion qualification](student-browser-qualification.md#recurring-advising-offers-and-remaining-closure-completion-bundle) connects genuine charged registration, skipped-date pattern review, whole-offer creation, individual closure, owner booking and remaining-window closure. Lost accepted replies and conflicting required reads recover the original proofs. Revoked authority and a genuine competing individual closure require fresh authorized context and review. Original receipts preserve member-specific reasons, the booked appointment and the complete protected academic/financial fingerprint. Broader resource integrations, institutional retention and independent native/manual acceptance remain separate.

## Configure institution appointment booking limits

Open **Students → More tools → Appointment booking policy**. The tool requires the independent **`sis:advising:policy`** duty, alongside student-read access to reach the Students workspace. Appointment management alone does not grant policy setup or policy-history access. Protected super administrators retain their existing authority. The migration adds the duty and its self-implication without changing existing role or user grants.

Until the institution saves a policy, the existing defaults apply:

| Setting | Default | Allowed range and meaning |
| --- | --- | --- |
| Maximum active appointments per program pursuit | 20 | 1–20 scheduled appointments for the selected pursuit. Held, no-show and cancelled appointments do not count. |
| Minimum advance notice in minutes | 0 | 0–43,200 elapsed minutes between confirmation and the appointment start. The start must still be in the future. |
| Booking horizon in calendar days | 366 | 1–366 days ahead of confirmation, using the appointment/institution timezone. The boundary includes the corresponding local time on the final day. |

Notice must be shorter than the horizon. For example, a limit of three active appointments, sixty minutes' notice and a ninety-day horizon allows a new time at least one hour ahead and no more than ninety local calendar days ahead, while the pursuit has fewer than three scheduled appointments. These are booking limits, not required meetings per term or an academic eligibility rule.

Enter a reason and choose **Review booking policy**. Compare current and proposed rules, then **Confirm policy change**. **Keep editing** loads current context and preserves the draft. **Use default values** fills the form; it does not save anything. Refreshing or returning from **Booking policy history** preserves entered values and the reason. History has ten-row pages and retains each genuine accepted configuration and reason. Changed, expired or stale reviews require another review; a lost reply uses **Retry original request** without duplicating the revision. Access loss removes private controls and drafts. Drafts and review proofs remain in page memory.

## Recover booking-policy review and history

Policy confirmation keeps the exact original ID, expected revision, all five proposed rule values, reason and review proof while the result is uncertain. Use **Check saved booking policy change** to recover an accepted result without submitting again. **Retry original request** retains the exact proof when the check is inconclusive. Keep editing, other actions, drawer closure and navigation stay guarded during recovery.

Save the booking policy reference from review, confirmation or history. Use **Find a saved booking policy change** to read the original rules beside the current revision after leaving the workspace. The lookup verifies both encrypted records after its audit, requires the original publisher's current booking policy duty, and omits the private reason. Returning to the editor retains any unsent draft.

A definite confirmation refusal disables the old proof. **Keep editing** must load current rules before restoring the full proposal for a new review. A failed reload retains the disabled confirmation and draft. The editor displays the current saved rules alongside the retained proposal; a stale review also requires **Refresh current policy** before reviewing again. Ordinary validation failures preserve values and accessible field errors. Current DOM values are captured on submission, including browser-restored fields, and review matching preserves Unicode spacing under the server's trimming rules.

Private history preserves unsaved values, both overlap choices and the reason. Every response must match the requested cursor, including an empty page. Failed paging commits no new cursor. A failed return read retains the history page until an explicit retry succeeds. **Refresh booking policy history** reloads the same page. Denied or malformed context and mismatched reviewed sources clear private details. Changed drafts reject delayed reviews, and detached/replaced/exited controls cannot restore content or issue another action. Reopening creates a separate current editor whose controls cannot be changed by an old request's finalizer. Unfinished changes require deliberate confirmation before leaving. Drafts and proofs remain in page memory.

The [booking-policy completion qualification](student-browser-qualification.md#appointment-booking-policy-and-retained-rules-completion-bundle) connects genuine charged registration to independent policy review, owner booking, later restrictions and original receipts. Revoked policy duty and a genuine competing publication require fresh authorized context and a reason-preserving review. Later limits refuse fresh disallowed bookings while accepted appointments retain their original applied rules. Policy/history reads and writes remain independently authorized; they grant no student editing or financial authority. Wider institutional policy, retention and independent native/manual acceptance remain separate.

## Apply booking limits across appointment workflows

The same rules apply to office scheduling, assigned-advisor scheduling, student self-booking and fresh reschedules. Appointment lists and offered-time screens display the current limits. Self-booking filters offered slots by notice, horizon and the existing participant conflicts; the server checks again when confirming. Reaching the active limit prevents another booking and explains why the action is unavailable.

An availability window or recurring offer may extend beyond the current booking horizon. It remains an offer; only qualifying future slots can be booked. Changing a policy does not close offers, cancel accepted appointments, create academic holds or send notifications.

Rescheduling replaces an existing time and therefore does not add to the active count. It remains available when the pursuit is at or above a newly tightened active limit, provided the new time passes current notice, horizon, assignment, account and conflict checks. Cancellation and attendance recording/correction keep their existing rules. Students still change their own booking by cancelling and booking another offered time.

## Preserve original appointment booking rules

Each newly accepted schedule or reschedule retains its exact applied limits. Expand **Appointment changes** to see them beside the original time and wording. A later policy revision affects fresh times; it does not rewrite an accepted time or its original result. Earlier appointments with no retained policy stay unchanged and do not acquire an inferred historical policy. Accepted retries use the original action's rules and receipt even after later policy changes, while still requiring current authority and account scope.

Migration **20261125000008_CreateSisAdvisingBookingPolicies** adds one ULID operational configuration table with a unique revision index and an authenticated encrypted envelope bounded to 16 KiB. Policy saves and appointment writes share the existing access-lock/transaction boundary and repeat source, time and authority checks through required audit. A failing audit, expired confirmation or final source change rolls back coupled writes. These immutable configuration revisions and the bounded appointment receipts are operational CRUD; neither is another authoritative event journal. No academic/profile/financial fact is inferred or rewritten. Current participant checks and native booking-policy contention are qualified below. Institutional retention, additional resource/teaching models and external integrations remain separate work.

Booking-policy qualification completed November 25, 2026: **202 distinct focused PHP cases /1,001 assertions** pass in three sequential batches: policy/appointment/booking **83 /369** (10.675s,38MiB), adjacent availability/recurrence/calendar/workspace rules **80 /317** (9.094s,38MiB), and check-in/update/student-report plus actual-provider private/CSRF checks **39 /315** (10.006s,40.5MiB). Tests cover independent duties, default/exact local-calendar and notice boundaries, stale/changed/expired reviews, final audit/clock/source rollback, active limits, rescheduling at capacity, owner/advisor enforcement, unchanged earlier receipts, encrypted routing damage, history paging and a read-only migration retry. **Twenty-nine connected browser cases** pass together (29.9s), including five new policy flows: exact confirmation retries, default filling without saving, draft-preserving history/returns, changed-review/access-loss cleanup, original/current limits, capacity refresh and keyboard/320px/200% WCAG checks. `/tmp/etsis-booking-policy-phone.png` was visually inspected. Twenty-two explicit PHP/template files pass syntax/full coding standards, four application JavaScript files and the changed browser file pass syntax, and forty-six new literal gettext entries/catalog validation, documentation links and whitespace pass. No full suite or populated native policy-write/contention acceptance was run.

Applied **20261125000008** to the inspected configured PostgreSQL database in **0.2793 seconds**. All **231 original tables /1,079 original rows** retain identical bounded fingerprints, including original grants, audit, journal and support facts; only the new protected duty/self-implication and normal migration ledger entry are excluded as intended additions. The new policy table is empty, so documented defaults remain in effect. No installed booking policy or fictional appointment was created. Final server-enforced read-only verification authenticates unchanged **17 streams /20 events /20 receipts /20 associated references**. Environment, encryption keys, collation and conversion backups remain unchanged. Checks ran sequentially at low priority with PHP96MiB/short deadlines and one capped browser worker under a forty-second outer bound.

## Built-in advising booking workflow

The built-in workflow connects office/advisor scheduling, student self-booking, individual/recurring availability, current/finished appointments, calendars, cancellation, rescheduling, attendance/corrections and reviewed institution booking policy. Staff return to the selected pursuit; students return to appointments and may refresh an offered window after a rejected confirmation. Retried accepted commands keep their original results. No invitation, charge, academic credit or completed check-in is created by booking.

### Configure participant class checks

In **Students → More tools → Appointment booking policy**, choose **Allow overlaps** or **Block overlaps** independently for **Published student class overlaps** and **Published advisor teaching overlaps**, then enter a reason, review and confirm. Both checks default to Allow, preserving existing behavior until the institution deliberately enables them. Existing three-rule policies and accepted appointments retain their original facts and receipts; no earlier calendar rule is inserted into their history. New confirmations retain the selected modes alongside their other applied booking rules.

The student check considers active enrollment projections across pursuits and terms, then verifies current protected class meeting-plan publications. Earned or transfer credit alone does not establish a scheduled class. The advisor check uses the exact offering publication referenced by each meeting: a recorded canonical teacher remains that person after a working faculty-field edit or account relink. Earlier offerings without a canonical person match only their retained account; no earlier identity is inferred. A current draft assignment cannot rewrite who is responsible for a published meeting.

### Confirm an advising time against published classes

Enabled checks apply to new office/advisor schedules, student offered-slot choices and actual booking confirmations, and fresh reschedules. Physical and online class meetings use their retained UTC instants. A class ending exactly when the appointment starts, or starting exactly when it ends, is adjacent and allowed. Neither a class name, teacher account, roster nor another participant’s timetable is returned with a rejected time or an offered-slot response.

A conflicting time highlights **Starts at** and preserves the staff draft. Students can use **Keep choosing** to reload the window, choose a newly available time and confirm with its fresh identity. Changing a choice does not reuse a previous confirmation. **Back to appointments** stays available. Current and applied-rule summaries show the enabled checks; older history omits modes that were never recorded. Controls retain Bootstrap styling/icons, keyboard access, accessible errors, white cards, narrow-screen reflow and page-memory-only drafts.

### Preserve accepted bookings when calendars change

Rules are checked when a new appointment time is confirmed. A later registration or class publication does not cancel or move an accepted appointment. Cancellation and attendance recording/correction remain available under their existing authority rules; accepted schedule/reschedule/self-booking retries do not reassess today’s classes or replace their original receipt. A later fresh time must satisfy current rules. Current advisor-assignment dates, account scope, participant advising conflicts, active caps, notice and horizon checks continue to apply independently.

Appointment time writes take the existing meeting-publication coordination lock before snapshot reads, in addition to the established role/student/canonical-participant locks. Registration shares the student boundary; meeting publication shares its policy boundary. After required audit, fresh source fingerprints are checked again. A changed enrollment/plan or failing check rolls back the whole fresh action and any coupled writes. Unpublished classes do not acquire invented meeting times; a genuinely published empty plan has no scheduled meetings. Damaged protected publications fail closed.

Discovery filters the requested dates before the verification cap, using all retained offering-date ranges and legacy term dates where no offering exists. Old academic years cannot consume the current appointment check merely because an earlier roster stayed active. Each enabled calendar check is limited to fifty candidates, two thousand meetings, four MiB of inspected plan data and five seconds; offering-history replay has its shared event/page/byte/time budget. Exceeding a bound requires records-office review and returns no partial result. Migration **20261125000009_AddSisAdvisorCalendarIndex** adds only a canonical-person/date lookup index; it does not alter definitions, grants or business facts.

These checks complete the built-in booking flow. An advisor who is an [additional instructor](section-publication.md#team-teaching) of a published offering is busy during its classes too. Physical advising-room reservations, part-of-term teaching dates and external calendar/invitation providers remain separate extensions. The built-in [reminder email](#appointment-reminder-email) needs no provider. Booking does not silently turn them on.

Completion qualification on November 25, 2026: **298 distinct focused PHP cases /1,411 assertions** pass in four sequential batches: calendar/policy **54 /208** (5.670s,40.5MiB), appointments/availability/recurrence **95 /415** (12.505s,38MiB), calendars/check-ins/updates/student-report/actual-provider HTTP **84 /489** (14.023s,42.5MiB), and registration/faculty/timetable/recovery **65 /299** (19.812s,46.5MiB). These include earlier absent-mode facts, exact original receipts, real academic registration/drop/publication sources, long-history date filtering, canonical teacher account relinks, malformed modes, missing/damaged projections, source drift and coupled-write rollback. **Eight PostgreSQL scenarios /27 assertions** additionally qualify native policy, quota and publication/booking contention, with observed lock waits and controlled process loss. Those same definitions also pass in the SQLite batch; they are not eight additional distinct PHP cases.

**Thirty-two browser cases** pass in bounded batches: the existing twenty-nine (35.2s) and three participant-calendar flows (7.4s). They cover reviewed dual-mode setup, preserved drafts, accessible field errors, fresh explicit choices after a class conflict, exact original/current summaries, calendars, recurrence, lost access, keyboard/320px/200% reflow and WCAG checks. `/tmp/etsis-booking-calendar-policy-phone.png` was visually inspected. Twenty-three explicit PHP files pass syntax/full coding standards; two application JavaScript files and the browser file pass syntax; fourteen new literal gettext entries/catalog validation, native XML, documentation anchors and whitespace pass. No full suite or production/institution-led acceptance is claimed.

The configured PostgreSQL database received only the additive canonical-person/date index through migration **20261125000009** (**0.0470s**). Server-enforced read-only fingerprints preserve all **232 original tables /1,087 original rows** and original role flags, excluding only the normal new migration ledger row. No institution policy, appointment, academic fact or grant was changed. All owned qualification databases and temporary operator credentials were removed. Final read-only verification authenticates unchanged **17 streams /20 events /20 receipts /20 associated references**. Original environment, collation, keys and backups remain intact. Verification stayed sequential/low priority: ordinary PHP96MiB/short deadlines, native parent 128MiB and at most two 96MiB workers, and one capped browser worker under forty-second outer bounds.

## Native recovery and contention qualification

The selected appointment, self-booking and recurring-offer workflows now have [isolated PostgreSQL recovery checks](native-workflow-qualification.md#advising-appointment-booking-and-recurring-offer-recovery), using genuine fictional advisor assignments and canonical owner accounts. They interrupt staged writes before commit, lose committed replies and exercise competing requests on real row locks. Original receipts survive later cancellation, closure, attendance corrections and review expiry without restoring an older state.

The checks cover two students competing for one offered slot, duplicate booking confirmations, booking versus closure in both orders, current appointment versions, individual versus remaining-series closure and complete twenty-window transactions with exact original Unicode instructions. Closing an offer continues to preserve accepted appointments. Student academic/financial/check-in histories and disposable notices remain separate; these working commands create none of them.

Self-booking and appointment changes now lock the current student before reading their stored appointment/offer or participant routing. The existing role lock and sorted canonical-participant order remain in place. This fixes a SQLite read-before-write race while preserving PostgreSQL's shared transaction boundary, original stored facts and all existing ownership/authority rules. Native checks use a disposable ownership-marked database; installed application records are never fixtures. Institutional retention, deployed role/sign-in acceptance, broader class/teaching/resource conflicts, external reminders and other native engines remain separate unchecked work.

Validation completed November 25, 2026: **21 selected PostgreSQL scenarios /126 assertions** pass in five sequential bounded batches; the final broader SQLite checks pass **245 distinct focused cases /1,451 assertions**, including those same scenarios, earlier recovery workflows and actual-provider private/CSRF regression checks. The twenty-window case preserves all generated members and maximum Unicode instructions exactly. Seven PHP files pass syntax/full coding standards, and native PHPUnit XML/documentation/whitespace checks pass. All **231 installed tables /1,079 rows**, original role flags and protected history are preserved; no migration or installed business fixture was created, and no qualification database remains. No new browser run, full suite or institution-wide authentication/retention acceptance is claimed by this recovery bundle.

## Restore a pursuit's recorded advisor assignments

Use the internal **pursuit** ULID, not a student, program, advisor, or appointment ULID.

```sh
php codex sis:projections:advisor-assignments --pursuit=PURSUIT_ULID --json
```

Inspection is read-only. If it reports `needs_reconciliation`, preserve the database and drain web, worker, and administrative writers. Add `--apply` only during stable maintenance, then inspect again for `ready`. Have an authorized registrar reopen the advisor list and history after service resumes.

The repair verifies the selected pursuit's protected assignment decisions and original operation receipts. It restores the exact dated list from the latest decision, including an intentionally cleared list. It can remove a stale row that belongs to an earlier recorded decision, but stops if it finds an unrecorded row or conflicting student or pursuit ownership. A pursuit with no assignment history and no saved rows returns `unrecorded`, not confirmation that no advisor ever served. Use the [emergency runbook](emergency-history-recovery.md) if the protected source or route cannot be verified.

Recovery does not change employment, sign-in status, role grants, pursuit status, appointments, or private notes. Normal advisor access still requires current eligibility and a current assignment.

Isolated PostgreSQL passed 2 tests with 24 assertions for advisor assignment and appointment recovery. The assignment test covered read-only inspection, refusal for an unknown row and a missing receipt, rollback after an injected insert failure, restoration of the later list, unchanged appointment evidence, denial for an inactive advisor, and an ordinary removal after repair.


## Restore advising appointments and check-in routing

Use the original appointment or check-in ULID. The command authenticates the encrypted operational state and restores the row, including the routing, status, version, and date fields used by advising lists and calendars.

An [encrypted backup restore](emergency-history-recovery.md#qualification-scope) also recovered a fictional self-booked appointment after cancellation. Both original receipts and the selected appointment’s ordered changes remained readable with the restored keys.

~~~sh
php codex sis:projections:advising-operations --appointment=APPOINTMENT_ULID --json
php codex sis:projections:advising-operations --check-in=CHECKIN_ULID --json
~~~

For `needs_reconciliation`, preserve a matched backup, drain writers, and repeat the command with `--apply` during maintenance. Reinspect for `ready` and verify the authorized calendar or check-in list. A closed or cancelled record retains that status, along with its original replies and operation receipts. The repair preserves encrypted notes and messages and does not send notices.

A `schedule_conflict` result means a currently scheduled appointment overlaps the restored time. Review both records through the ordinary advising workflow before retrying. A valid live record and a different valid copy require reconciliation before retrying.

Migration `20261211000001_CreateSisAdvisingRecoveryCopies` adds the copy table. After migration, successful
appointment and check-in writes retain the latest encrypted state in the same transaction as the operational
row. The command can restore a missing row or unreadable live ciphertext when that copy authenticates.
Older records gain a copy on their next successful change. If both sources are missing or unreadable, use the
[matching backup procedure](emergency-history-recovery.md). Include the copy table and the matching application
key in backup and retention procedures.

Isolated PostgreSQL passed four related recovery tests with 40 assertions. The drill restored missing rows and
unreadable live ciphertext, preserved the original check-in closure retry, refused overlapping appointments
and conflicting evidence, and exercised process loss during ordinary appointment writes.


## Restore individual and recurring advising availability

Use the original availability window or series ULID.

~~~sh
php codex sis:projections:advising-operations --window=WINDOW_ULID --json
php codex sis:projections:advising-operations --series=SERIES_ULID --json
~~~

The command authenticates the saved records and restores missing or damaged rows used by availability lists and booking. Selecting a recurring window also checks its parent series and every original member. The series and affected windows are repaired together. An individually closed window stays closed, and a recorded series closure retains its exact member list. Existing appointments, messages, and receipts are preserved.

For `needs_reconciliation`, preserve a matching backup, drain writers, and rerun with `--apply` during maintenance. Reinspect for `ready` and verify the authorized availability view. For `schedule_conflict`, review the competing offer before retrying. Successful availability writes save the latest encrypted state in the same transaction as the operational
row, using the existing advising recovery copy table. The command can restore a missing series, an individual
window, a recurring member, or unreadable live ciphertext when matching copies authenticate. A recurring repair
stops if any required member has no readable source or if two authenticated states disagree. Older records gain
a copy on their next successful change. For an unavailable source, follow the [matching backup procedure](emergency-history-recovery.md).

The recovery drill restores the series and windows together, verifies original closures and bookings, and
checks rollback after an injected member-insert failure. It also rejects a mismatched member artifact
and an overlapping offer.


## Restore booking policy and published class meeting views

Inspect the advising booking-policy history or select the original section ULID for a published meeting plan.

~~~sh
php codex sis:projections:booking-inputs --policy --json
php codex sis:projections:booking-inputs --section=SECTION_ULID --json
~~~

Policy recovery verifies the authenticated revisions and restores their routing order in one transaction,
including when revision numbers have been swapped. It restores deleted rows or unreadable live ciphertext
when matching copies authenticate. Original accepted receipts are preserved. Booking fails closed if the
latest saved copy disagrees with the latest live revision.

Migration `20261211000002_CreateSisBookingPolicyRecoveryCopies` adds the copy table. New policy revisions
save their copy in the same transaction as the live row. Earlier revisions depend on their live encrypted
record or a matching backup. A gap without evidence or conflicting authenticated states require isolated
reconciliation. The loss of both the newest row and its copy can require an independent checkpoint or
matched backup to detect.

Meeting-plan recovery verifies the publication history, retained offering versions, and original receipts. It restores the pointer used by the student timetable and advising conflict checks. The original dates, room bindings, and published cancellations or empty plans retain their recorded meaning.

For `needs_reconciliation`, preserve a matching backup, drain writers, and repeat the same command with `--apply` during maintenance. Reinspect for `ready` and check the authorized policy history or student timetable. Use `--limit=1..2000` to bound policy records or historical events. For `not_verified`, follow the [matching backup procedure](emergency-history-recovery.md).

Isolated PostgreSQL passed four related recovery tests with 40 assertions. The booking-input cases verified swapped policy revisions and original confirmations, refusal for a missing policy predecessor or offering receipt, and restoration of the original student timetable.
