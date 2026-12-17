# Closing and reopening student programs

Implemented 2026-11-09. This stage preserves active/closed status decisions for an individual student-program assignment. Initial matriculation and its first assignment, graduation, standing and broader program changes have their own workflows and acceptance boundaries. [Additional assignment creation](student-program-assignments.md) now records its own creation event. [Primary-program selection](student-primary-program-history.md) now has its own reviewed history. It does not introduce another event store.

## Staff workflow

Open **Students → a student → Student programs**. For a program that is not primary, choose **Close assignment** or **Reopen assignment**. Enter a reason, choose **Review program status**, then check the program, entry term and before/after status before confirming. Reviewing alone changes nothing.

The change takes effect when confirmed. The screen shows the institution's current date; a review must be repeated if it crosses into another day. Reviews also expire after 20 minutes and become invalid if the assignment history or relevant student context changes. Backdated and future program-status corrections are not part of this stage. This is deliberately different from the separately implemented effective-date student activity editor.

Closing an assignment preserves its identity and entry term, its curriculum and degree-requirement selections, earned credits and financial history. It does not graduate the student, withdraw them from courses or deactivate their overall student record. **Select another primary program before closing the current primary assignment.** Reopening is blocked if the student already has another active assignment to that program, including one created after the reopening review.

Each program row has **Program status history**, including the primary program. The timeline shows observations and decisions, their statuses, and their effective and recording times. It excludes protected reasons, actor identifiers and raw event details. Managing these decisions and reading their timeline requires `sis:registration:manage`; student ownership and `sis:student:read` alone do not grant those permissions. Students retain their existing authorized access to their program list.

## Recover a program decision and its history

Completed December 7, 2026 for the selected [connected recovery bundle](student-browser-qualification.md#program-status-and-primary-selection-recovery-completion-bundle). Status and [primary selection](student-primary-program-history.md#recover-a-primary-selection-and-its-history) share a private editor and the existing protected confirmation controls.

The editor reads the exact current pursuit, entry term, status, primary relationship, institutional date and recorded version. **Refresh program source** retries that read locally. The selected pursuit, original close/reopen intention and exact reason survive unavailable reads, revision and history visits. **Revise decision** retires the reviewed proof; refresh the source before another review. Refused reviews or confirmations also require fresh source context. A pursuit that has already reached the requested status, or has become primary before a proposed closure, stays read-only for that requested action. Refresh never silently switches a closure to a reopening.

If confirmation's result is unknown, the original protected token stays in memory. **Retry original request** sends that exact command; editing, revision and leaving remain locked until the result is resolved. Permission loss or a mismatched response clears the private pane and parent details. Closed tasks and obsolete replies cannot restore them. No private draft, reason or token is written to browser storage.

After acceptance, **Accepted program decision** shows the original result separately from **Current program decisions**. A lost current-source read preserves that acknowledgement and supplies **Retry program source**, without another confirmation. Returning from history to the accepted result reads current source again. Thus an earlier accepted closure can remain visible beside a genuinely reopened pursuit, including after a later billed enrollment, without closing it again.

Confirmation and saved lookup verify the protected decision after audit. A new decision also verifies the resulting pursuit version and current primary designation. A damaged receipt rolls back a new closure. An exact retry verifies the original receipt without recording another audit entry.

History pages contain at most ten curated events. **Retry program history page** repeats the failed cursor while keeping the last accepted page. Previous/next navigation and draft returns retain the accepted cursor. Continuation events keep their original cutoff; the current source metadata is independently fresh. **First program history page** explicitly starts current discovery. Browsing stops at fifty pages. Observations, recorded assignments, replacements, status decisions and catalog-cohort decisions remain distinct; retained assignment labels and cohort year/revision are shown without protected reasons. The primary-selection timeline retains its own original labels and selections.

Private source/review/receipt envelopes now include student/person/assignment/operation bindings and current versions for presentation checks. The existing actor, CSRF, no-store and debug-suppression protections remain. This recovery increment adds no migration, token format, event schema, parallel store, production grant or automatic correction. Backdated program intervals, institutional policy/retention, larger native histories/contention, operational rebuilds and independent manual acceptance remain open; Pell and peripheral extensions stay separate.

## What is retained

The first accepted status change on an assignment without a stream records **StudentProgramWasObserved**. This captures its current student, program, entry term and status at the observation time. Earlier status decisions remain explicitly unknown. Neither opening a record nor reviewing a change manufactures earlier history. Additional assignments created through the reviewed assignment workflow instead begin with StudentProgramWasAssigned. Initial matriculation now also records genuine assignment creation in that same stream. Earlier untracked assignments still use the observation rule.

**StudentProgramStatusWasChanged** then records the chosen active/closed status and preceding recorded decision. The protected context retains the trusted staff actor, entered reason, operation identity and actual confirmation time. Earlier events and existing curriculum/requirement histories remain intact. Reasons are encrypted in the shared journal and are not copied into general audit metadata or the ordinary timeline.

A repeat confirmation returns its original accepted outcome. For example, retrying an earlier closure after the program was reopened returns the earlier closure receipt and leaves the program active. A different review made before that close/reopen cycle is rejected even if the current status has returned to its original value.

The same pursuit stream/checkpoint now also retains [reviewed cohort changes](student-program-assignments.md#review-a-cohort-change). A cohort decision advances the shared expected version without changing assignment status, so it invalidates an older pending status review. The status timeline identifies **Catalog cohort decision** and its retained year/revision; the cohort screen provides before/after details. A recorded cohort projection is verified alongside the assignment, including closed-pursuit reads.

## Record checks and migration

Apply `20261109000007_CreateSisProgramStatusStreams.php` through the normal migration process. It creates `sis_program_status_streams`, a small checkpoint table keyed by assignment ULID. All authoritative facts remain in the existing protected `sis_history_events` with the shared stream heads and operation receipts. The migration does not alter working student rows, invent events or rewrite earlier evidence. It compiles with the framework's MySQL, PostgreSQL, SQLite, SQL Server and Oracle compilers; runtime tests use isolated SQLite fixtures.

Before displaying a program list, selecting a primary assignment, or reviewing/confirming a status change, etsis checks tracked assignments against their recorded history. Duplicate-program checks also verify the other assignments to that program. If the current status, assignment identity or checkpoint disagrees with recorded decisions, etsis stops the request and reports an error. The records need investigation; opening a screen does not automatically change either copy. Ordinary reporting and other still-unconverted workflows retain their documented scope.

The student lock serializes assignment changes. Current registrar permission is checked again after acquiring it. Reviewed history versions prevent stale decisions, and the event append, checkpoint, status update and required audit either commit together or all roll back. Replay reads bounded pages into constant-size state and performs no academic, billing or notification side effects. Browser review tokens are authenticated, encrypted, bound to the actor/student/assignment/purpose and held only in memory.

Fictional tests cover deterministic replay, stale reviews and close/reopen cycles, exact retries, ownership and current permission checks, token binding, missing reasons, expiry, primary/duplicate rules, conflicting saved records, bounded frozen history pages, encrypted reasons, and complete rollback on audit failure. The workspace browser check covers the review, confirmation and timeline with keyboard/focus, accessibility and narrow-screen checks. Full program reconstruction, backdated primary-program intervals and other backdated corrections and operational rebuild/swap tooling remain later stages.

## Find a status decision

The saved lookup verifies the protected receipt after the required audit. A history read also checks that the selected pursuit still belongs to the same student and linked person after audit.

Keep the reference at review. If confirmation is interrupted, choose **Check saved program decision**. To check later, open that pursuit’s **Program status history** and use **Find program decision receipt**. The original registrar needs current student read and registration management access. A receipt confirms the earlier closure or reopening without changing the pursuit’s current status.

Use **Compare current program decision** from the receipt to check the same pursuit. If the current read fails, retry the comparison while the original outcome remains visible.
