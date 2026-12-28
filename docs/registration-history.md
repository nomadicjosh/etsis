# Registration decisions and section order

[Course auditing](course-auditing.md) records an explicit enrollment basis with the accepted offering
policy. Auditors use ordinary seats and eligibility checks, receive the configured audit fee and zero
registered-credit tuition, and never gain academic credit, GPA points or CEUs. Reviewed drops and
tracked restoration preserve that basis and the original financial facts.

Accepted registrations, early/late drops and reviewed tracked late-withdrawal reinstatements have their own replayable enrollment history in **`sis_history_events`**. Each enrollment ULID identifies one `EnrollmentHistory` stream. [Academic-credit decisions](academic-credit-history.md) and finance remain separate domain facts, saved in the same transaction. There is one authoritative event table.

## Review a saved hiatus and its courses

Open **Student hiatus history** and select the student. **Review hiatus** opens the case and its private amendment history. On a recorded course change, choose **View enrollment history** for that course and term. The link uses the original enrollment reference even if the student registered again. A case without that reference shows the course code alone.

**Back to saved hiatus** rereads the case and returns focus to the course. **Back to hiatus history** rereads the selected page and focuses the case when it is still there. A mismatched student, case or page clears the private review.

The case list and amendment history recheck the exact page after audit, including the record that determines whether another page exists. The detail rechecks the original case and any recorded return against retained evidence. A new guided withdrawal verifies the saved case, affected course receipts and any activity decision before committing them together.

## Interrupted confirmations and process-loss checks

The [bounded recovery qualification](workflow-recovery-qualification.md) now covers terminated final-seat and 25-student confirmations, retained course/offering bindings, lost replies, competing early drops, waitlist notices and payment-linked refunds. Accepted retries preserve original receipts after later removals and registrations. Fictional SQLite checks and [selected native PostgreSQL/MariaDB checks](native-workflow-qualification.md) supplement ordinary concurrency coverage; the broader engine matrix, large-population and restore acceptance remain separate work. See [the operator recovery guidance](workflow-recovery-qualification.md#recover-an-interrupted-confirmation) before creating a new command to replace an uncertain confirmation.

## Student-selected academic credits

A section may explicitly allow [individual credit choices under a published course range](course-credit-policies.md#select-credits-during-registration). Staff/owner individual reviews, per-student groups, per-section schedules and replacement sections bind the exact quantity to confirmation and per-credit fees. A waitlist request retains its requested quantity for later reviewed allocation or priority bypass; it is never replaced by a current offering default. The enrollment and academic-credit establishment events retain the original choice and original course/section policy references in the same protected journal. Current load starts from the accepted quantity; later registered-credit corrections, awards and original charges remain separate facts. Earlier absent choices stay absent.

A single registration, group or schedule review must return the quantity chosen for each new seat. A different quantity invalidates the review. Individual registration also checks the selected enrollment basis. Students and registrars can find **Credits at registration** beside a new enrollment on the saved receipt. The value comes from the accepted registration quote, including zero for an audit. Later corrections, changed offerings and re-registration leave that receipt unchanged. An existing seat kept by a group and earlier receipts without a recorded quantity show no new quantity.

## Find sections for a selected term

The catalog, application and registration pickers include a linked term even when it falls outside the newest 100. A missing term in a course search requires an explicit replacement or **All terms**. Changing an input leaves the current results in place until the next search. **Show more courses** and **Retry course search** keep the submitted filters and page position. A newer search supersedes outstanding requests. If the response repeats a section or belongs to another selected term, the page clears the results and asks for a fresh search.

## Publish registration windows and course limits

In **Academic catalog → Terms**, open a term and choose **Registration policy**. Set when student registration opens/closes and the maximum number of registered courses. Enter a reason, choose **Review policy**, then **Publish policy**. **Revise** and **Policy history** preserve the unsaved form. Dates in this editor use the browser's stated timezone; the server receives explicit offsets and retains exact UTC instants. The institution timezone is retained with the publication. The closing instant remains inclusive.

Catalog maintenance permission is required for setup, publication and its private history. Registration duty alone does not grant it. Reviews belong to the reviewing account, expire after twenty minutes and become invalid when the term, earlier configuration or policy changes. Confirmation locks the term and atomically appends the protected publication, updates `sis_reg_windows` and writes the required audit. Repeating an accepted confirmation returns its original receipt without replacing a later policy.

**Policy history** verifies the selected term, exact page and retained publications before showing revisions. If a page fails to load, choose **Retry policy history page** to repeat that read. Continuations preserve the history captured when it opened. **Back to policy** restores the unfinished form.

Student registration uses the published window and the section's self-registration setting. Authorized staff retain their existing window/self-registration override; the course-count limit applies to both. This is a course-count limit, not a credit-load limit. Individual registration, grouped entry, schedule plans and section replacement share verification. A policy change requires a fresh pending registration review even when its dates and limit happen to be identical. Final checks roll back seats, credit, charges and audit if their reviewed policy changes before completion.

New enrollments retain the actual window dates and limit with their eligibility evidence. If a publication exists, they also retain its exact term/publication/version/hash reference in the same protected journal. Later policy changes leave earlier decisions and charges unchanged. Shared student/staff readiness shows the applicable dates, limit and whether a publication is recorded; restricted registration history shows the originally accepted values. These summaries omit raw event envelopes and protected reasons.

The connected student journey publishes a closure while an earlier billed enrollment
is active. After an early drop, a replacement review shows the window is closed.
Reopening permits a fresh review, and publishing the same dates again makes that review
stale. After a new registration, staff can verify each enrollment’s original window
version and course limit in registration history.

When the published limit blocks an addition, student and staff reviews show the number of registrations counted and the applicable limit. A pending review becomes stale if another accepted registration uses the remaining place under that limit. Replacing a section excludes the enrollment being replaced. Registration history shows the retained count before each acceptance with its original published limit.

In **Review schedule**, each term shows current registrations, selected sections
and the projected total against its limit. A term over its limit disables
confirmation, and **Revise selection** returns to the current draft. Confirmation
checks the reviewed counts again and rolls back the entire plan if the resulting
term count differs from the reviewed projection.

Existing window rows are not converted into invented approvals. The first genuine publication may record the earlier setup as an observation, with its original author/date explicitly unknown. Older enrollment eligibility remains intact. A missing or changed projection for a known publication blocks new registration until repaired; it is never silently treated as unpublished setup.

Migration `20261120000002_AddSisRegistrationPolicyReferences` adds nullable reference columns and the nullable section self-registration fact. It does not rewrite earlier events, settings or publications. The migration has SQLite integration and five supported SQL-dialect compiler coverage; this does not certify every PDO driver or live database engine. Bounded verification on the configured MariaDB database preserved all twenty existing events and the event/stream/operation checksums.

## Find a saved registration or drop policy

Open **Academic catalog → Terms** and select **Registration policy** or **Drop / withdrawal policy**. For an override or return to inheritance, open **Sections → Drop policy** on the original section.

1. At review, keep the **Policy publication reference** in the institution’s protected case record. A reviewed draft alone has no receipt.
2. If confirmation is interrupted, choose **Check saved publication**. A verified receipt shows the original revision and reviewed policy. A failed check leaves the outcome uncertain. Retry the check or the same confirmation before starting another review.
3. After closing the tab, return to the same editor and enter the reference under **Find saved publication**. For a term window, the receipt shows the original dates and limit alongside **Current registration window publication** for that term. A window can open and close at the same recorded instant. This read leaves unsaved edits in place. **Clear publication receipt** removes the result. **Open current policy** after confirmation loads the latest setup.
4. Compare the dates, course limit or grade and credit periods with the current editor. An earlier return to inheritance records the term policy at that decision. Later term changes govern subsequent inherited drops. Reading the receipt cannot restore an override, alter a student’s attempt or reverse a charge.

Only the original publisher with current catalog maintenance permission can recover the receipt. A drop publication that added, replaced or removed account credits also requires current finance posting authority. Older section decisions that could have displaced inherited credits require that duty when the earlier parent credit schedule cannot be established. The protected audit records successful checks. No sealed review, private reason or staff identity appears in the receipt.

## Review and publish term drop policies

In **Academic catalog → Terms**, open a term and choose **Drop / withdrawal policy**. Add any dated grade periods and a reason, choose **Review policy**, then **Publish policy**. The review shows the exact deadline, timezone and grade periods being approved. **Revise** keeps entered values. **Policy history** shows retained publications in twenty-entry pages without exposing protected command reasons or raw event envelopes. Catalog-management authority is required; registration authority alone does not permit policy changes or this history.

Term and section policy histories verify the exact term, optional section and page before showing revisions. **Retry policy history page** repeats a failed read at its original position. The page retains its original cutoff even after a later publication. A revision can start after an earlier imported policy version, and history preserves that revision while paging by its recorded position.

Publication retains the term code, term dates, inclusive drop/add deadline, institution timezone and ordered grade-code periods. These are immutable definitions in the existing protected `sis_history_events` journal, under one `term_drop_policy` stream per term. `sis_term_drop_policies` is the verified current projection, with a publication ULID and calendar snapshot. There is no second event store and no parallel editable copy of the grade periods.

Periods can also carry an optional [registration-charge account-credit percentage](withdrawal-credit-schedules.md). Publishing or replacing a financial schedule requires finance posting permission as well as catalog management. The drop review shows the additional credit after earlier active reductions; confirmation posts linked credits alongside the retained original charges. Flat term fees and cash refunds remain separate decisions.

New staff, student and guided-hiatus drop decisions use the latest applicable published policy at confirmation—an active section override, otherwise the term policy— and their academic events retain its publication/version/hash reference alongside the actual grade and financial outcome. Grade codes resolve through the student's retained grading definition. Publication is not retroactive: completed drops, prior receipts, earned records and charges are unchanged. Early drop/add still removes current enrollment/academic projections and reverses the original course charge; later drops retain the attempt and charge. A pending drop must be reviewed again if its policy changes, even when its visible grade periods look identical.

Editing live term dates does not overwrite a published drop deadline. The policy editor flags the difference; review and publish the updated setup when it should govern future drops. A changed institutional timezone requires a new publication before another drop can proceed, avoiding ambiguous calendar-date interpretation. Sections inherit this term policy unless catalog staff publish an explicit [section override](#section-drop-policy-overrides).

Unpublished terms retain the existing default W marker, excluded from GPA, and their live term deadline. Earlier saved custom periods remain usable but explicitly lack a retained publication. Reads and migration do not manufacture policy events. Their first actual publication records the previous current revision/periods as an observation at that time, without inventing the earlier approving actor, approval date or missing calendar definitions. Earlier drop events remain unchanged and unlinked where their source is unknown.

Reviews are actor-bound and expire after twenty minutes. Confirmation rechecks authority, calendar, grade choices, displayed revision and stream position under the term lock. An accepted retry returns its original publication even after expiry or later changes. Event append, projection and required audit commit together. Ordinary policy resolution verifies one authenticated self-contained head against the current projection; publication commands verify the predecessor chain, bounded to 1,000 publications. Further publication at that boundary requires operator review. Discrepancies stop decisions without repairing rows on a web request. These checks do not complete other historical eligibility policies or projection-rebuild tooling.

Migration `20261117000011` adds nullable publication references/calendar snapshots only. Existing policies, receipts and events are preserved; no historical cutover is inferred.

## Review eligibility and registration charges together

Students use the portal's **Review & register** action. Staff use **Students → Student record → Register student**, or the existing **Register a group** screen for up to 25 selected students. These entry points now share one registration review and confirmation service, the existing acceptance command and one price calculator. Registration, AcademicRecord, Finance and Portal retain their separate responsibilities; their accepted registration, credit and monetary facts commit in the same transaction.

The review shows the current course/section, academic-term dates, credits, seats, pursuit-scoped prerequisite readiness, timetable assessment and proposed new charges. Activity, applicable holds, course limits and self-service availability use the same eligibility policy as acceptance. A confirmed meeting overlap follows the institution's existing block/warn setting; unpublished schedules remain explicitly not checked. A review does not reserve a seat, create an account, append a domain event, or promise that later timetable publications cannot create conflicts.

**New registration charges** includes the section fee, applicable one-time term fees and credit-based prices using the actual course credits. Credit prices share the existing integer half-up calculation used for posting. Previously assessed flat fees are labeled **Not added with this registration** without revealing whether a previous entry was reversed. An existing active enrollment shows no new charges. Mixed currencies and unsupported amounts block confirmation with an explanation; currencies are never silently converted or summed together.

For example, a **10.00 section fee**, a **5.00 new term fee** and **3 credits at 1.25 per credit** produce **18.75** in proposed charges. Another registration in that term adds **13.75** when the same term fee has already been assessed. The display describes new charges, not an account balance, a payment request or a financial-aid award. Registration authority does not grant finance-history or balance access; those fields and account identities are omitted from this response.

Choose **Confirm registration** after reviewing. **Refresh review** keeps the selected section or student group and obtains a fresh assessment and price. Group reviews show each student's proposed amount; fee details load into the page only when their native disclosure is opened. Prices and protected academic inputs are calculated on the server. Changing visible browser fields cannot supply charge instructions or replace the reviewed student selection.

Reviews expire after 20 minutes and are bound to the signed-in actor, student/group, section, operation, displayed revision and staff/self-service context. Confirmation rechecks the current selected context under ordered student/person/section/course locks. Changed pricing, account state, prerequisite support, timetable evidence or displayed academic facts require another review. Accepted retries return their original result after expiry, later changes or a subsequent drop, while current actor/owner/permission checks still apply. They never recreate the dropped enrollment or charge it again. Existing active enrollment keeps its identity and accepted facts; closed-enrollment replacement remains a separate registrar workflow.

The final command uses the verified pricing view from that confirmation rather than looking up another set of rules midway through posting. Applicable rules are loaded once for a selected group and shared under the bounded pricing/prerequisite replay allowance; each student retains a separate account and quote. A rule committed after the transaction's verified definition view applies to later work, rather than establishing a global lock on all billing configuration. Existing account expected-version checks and acceptance-time eligibility/timetable checks still apply. Failure of a selected registration, required audit, final authority or review-expiry check rolls back the entire affected group, including seats, academic credits, charges and the operation receipt.

Student self-service is restricted to one owned student record and cannot turn a student proof into a staff override or a multi-student batch. Staff entry requires `sis:registration:manage`; the portal always uses self-service policy even if the account also has staff privileges. CSRF, private/no-store responses and debug suppression protect both entry points. Tokens remain in the active private form, without URL parameters, browser storage, logs or jobs.

This alpha API change requires clients to review before browser/API confirmation. `/sis/registrations/review/` accepts `student_id`, `section_id` and `by_staff`; `/portal/api/registration/review/` accepts the owned student and section. Confirmation sends the returned `operation_id`, `revision` and `review_token` with the same selection. Group confirmation now also requires its returned review token. The internal acceptance command remains available to authorized domain orchestration. Existing completed receipts remain readable, and no earlier events, fees or receipt rows are converted. Pending earlier review screens need a refresh.

No migration or new event store is needed. Completed results reuse `sis_registration_batches` as operation support containing registration identifiers, statuses and original credits for new seats. Authoritative academic, registration and financial decisions remain in the same protected journal. Fictional tests cover prices, one-time fees, zero-credit work, account/definition drift, expiry, role/owner separation, scope tampering, accepted retries after drops, late responses and atomic rollback. Real framework HTTP checks exercise private CSRF-protected staff/group and student entry. Browser accessibility, competing live-server transactions and large-institution acceptance remain open. The configured application database was inspected read-only at migration `20261118000003` (20 journal events, no enrollments, registration receipts or student accounts); no live rows or schema were changed.

### Reopen a saved course registration

A confirmable course registration review shows a **Registration reference** before submission. If the tab closes before you see the result, use **Find your saved course registration** in Course registration and enter that reference. The reference does not prove acceptance or grant access. The lookup is limited to the current student owner and the account that submitted that one-student registration, and it does not expose group receipts.

If the tab is still open after an interrupted confirmation, choose **Check saved registration** to read the original receipt without sending the confirmation again. A missing or temporarily unavailable receipt keeps the result unresolved and leaves **Retry original request** available. A mismatched receipt or revoked access clears the private review. If the confirmation is definitively refused or the review inputs change, the old reference is removed and a fresh review shows its own reference.

A recovered receipt distinguishes a new enrollment from an existing registration kept by the original confirmation. **View saved enrollment status** checks only the exact attempt from the receipt. If the course was later dropped, the receipt still describes the original registration and the current status shows the drop. Failed lookups can retry the same reference without another confirmation, enrollment, or charge.

### Recover a saved registrar course registration

A confirmable registrar review shows a **Registration reference**. If the confirmation is interrupted, **Check saved registration** reads the exact original receipt without submitting again. A missing receipt keeps the original retry available. To recover after leaving the drawer, choose **Find saved course registration** from the selected student’s Registration panel. The lookup is limited to the submitting registrar, the selected student and current registration-management permission, and does not return a multi-student receipt.

The receipt distinguishes a new registration from an existing enrollment the confirmation kept. **View saved enrollment history** opens only that enrollment, including any later drop. **Back to saved course registration** restores focus to the history button. These reads do not register the student again or change charges.

## Select a pursuit in student self-service

The portal registration form now requires **Program pursuit for this registration**, chosen from the signed-in owner's active pursuits. Choices use the existing private twenty-record degree-program pages. A sole choice is selected automatically only after the final page; multiple choices require a deliberate selection. Loading or changing the context clears confirmation and its earlier proof. Denied reads clear private choices and focus an accessible error; detached or older replies cannot replace the current selection.

`POST /portal/api/registration/review/` and `POST /portal/api/register/` accept `assignment_id` alongside the owned student and section. The selection is bound into the existing operation hash and review proof. The canonical command verifies ownership and active status, evaluates pursuit-scoped eligibility and attributes the new academic work to that exact pursuit. A foreign or newly closed choice cannot be confirmed. Omitting the optional API selection retains the domain's primary-pursuit default; completed earlier operations keep their original receipt meaning.

Academic attribution and [term-account billing](tuition-invoicing.md) remain separate: the student's primary program still determines applicable program fee rules. A secondary-pursuit registration retains those primary-program fees, the normal section charge and the original primary selection. Accepted retries cannot duplicate charges or change attribution. An existing enrollment cannot be reassigned by submitting a fresh registration; use the independently authorized attribution-correction workflow.

Public course discovery also accepts exact `course` and `section` filters, combined with the existing active-publication, term, search and cursor restrictions. Unknown, mismatched or inactive targets return no sections. The portal visibly retains or explicitly clears the selected course/section, connecting [missing named-course guidance](student-degree-progress.md#find-sections-for-a-missing-named-course) to review without exposing private academic identities in public links. This increment changes no schema, historical events, primary-program decision or billing policy.

## Review several course sections together

Staff use **Students → Student record → Registration → Plan registration**. Students open **Course registration**, select their student record and use **Add to schedule** on course-search results. Both editors keep up to ten distinct section choices in page memory, allow removal and search without loading a full course directory, and send the same bounded selection to the existing registration review service. The student identity remains visible in the review. No seat is reserved and no account, enrollment, credit or historical event is created while selecting or reviewing.

Students can choose **Inspect in catalog** on a planned section to read its current public details by section and term. If the read fails, retry that exact section. If the section is no longer listed, the planner leaves it selected so the student can decide whether to remove it. **Back to planned schedule** restores focus to the originating row and reloads the first page of the last submitted search. Unsubmitted filter text, selected sections and the chosen pursuit remain in place. Inspecting a section does not register for it or join its waitlist.

Students explicitly choose **Program pursuit for this schedule** from their owned active pursuits. Choices load after the screen is mounted, twenty at a time, with deliberate **Load more program pursuits** paging. A sole choice is selected automatically only when all pages are loaded; multiple active choices require selection. Closed pursuits are excluded. Changing the student clears the earlier choices, and stale or detached responses cannot restore them. The review names the selected pursuit; refresh and exact confirmation retain it for every section. This planner supports one pursuit per schedule, with individual registrations available for different pursuit choices.

Eligibility, prerequisite evidence and new academic attribution use that selected pursuit throughout review, acceptance and final completion checks. Final verification resolves the genuine accepted prerequisite pursuit even when the section has no campus restriction; today's primary selection cannot replace it. It also verifies each new credit's protected current ownership and source under the same finite history allowance. An intervening genuine attribution correction during final audit rolls back the new schedule rather than returning false completion. Term-account pricing continues to use the existing primary-program billing rules, with term fees counted once. Foreign or newly closed pursuits cannot accept a new schedule. Completed original retries remain exact after later closure or a drop, while a changed pursuit cannot reuse the same operation.

**Review schedule** shows every selected section with expandable eligibility, prerequisites, timetable and charge details, plus the combined new charges. The review checks overlaps between proposed sections as well as conflicts with existing enrollments, using the institution's existing block/warn policy. Unpublished meeting schedules remain explicitly unchecked. Course limits include all proposed sections in the same term. Selecting a prerequisite course does not count it as completed work. Existing active or closed enrollments must be reviewed separately rather than silently moved or reopened by a schedule plan.

Term-wide fees are counted once within each billing term; each section fee and registered-credit price is counted separately using the existing integer pricing calculation. For example, section fees of 10.00 and 20.00, one new term fee of 5.00 and six credits at 1.00 per credit produce 41.00. Already assessed or reversed term fees retain the existing billing behavior. Totals stay separate by currency, and sections within one billing term must use the same currency. Unsupported amounts produce an explicit pricing-review result rather than an approximate or partial total. The response does not disclose account balances or account identities.

**Revise selection** preserves the chosen sections. **Confirm schedule** rechecks the reviewed context, then uses the same per-section registration, academic-credit and financial acceptance path as individual registration. All selected student/person/section/course locks are acquired in a consistent order. Every accepted section is checked again after the final required audit; changed prices, selected definitions, meetings/policy, owner/actor/authority, eligibility or expiry roll back every registration, credit, charge, receipt and audit in this confirmation. The selection is bounded and shares the existing history-read budget; it cannot bypass prerequisite, seat, hold or financial rules.

Reviews expire after twenty minutes and bind the actor, student, distinct section set, staff/self-service channel, operation and displayed revision. The browser sends only this reviewed confirmation; it cannot supply alternative charge amounts. If a confirmation response is interrupted, **Confirm schedule** retries the same operation and proof. A previously accepted retry returns its original receipt even after expiry or a later drop, without restoring removed enrollment/credit projections or charging again. Refreshing an unaccepted changed selection requires another review. Staff completion shows the saved schedule reference, with actions to return to the student or plan another schedule. The existing staff registration-receipt lookup can also display that coordinated result. Staff cannot use another actor's receipt, and portal actions verify the signed-in owner rather than accepting staff flags from the browser.

Confirmation pauses credit editing, revision and fresh reviews while its outcome is pending or uncertain. A focused notice keeps **Confirm schedule** available to recover the original operation after a network or server interruption. A definite stale/invalid result removes that confirmation and requires a fresh review. Access denial clears the private review and the portal pursuit choices, with a focused explanation. Older replies cannot replace a revised selection or trigger another write from a detached review. These controls are shared with staff schedule confirmation.

While a student or registrar schedule confirmation is in flight or unresolved, the review keeps the exact original command in memory. Ordinary closure, navigation, changes to credits or selection, and fresh reviews stay locked. A missing receipt leaves the review unresolved. A verified receipt releases the review, a definitive refusal permits a fresh review, and access denial clears the private details.

### Recover a saved student schedule

A confirmable schedule review shows its **Schedule reference**. After an interrupted reply, **Check saved schedule** reads that receipt without resubmitting the plan. A missing or temporarily unavailable receipt leaves the original confirmation available for exact retry. If the student leaves the page, **Find your saved schedule** reopens the original receipt by reference. The lookup requires current ownership and the submitting account.

The saved schedule lists one status action per original enrollment. A recovered receipt numbers the sections in saved order when the reviewed labels are no longer in memory. Each status action reads only that enrollment and returns focus to its own button. If one course was later dropped, its status shows that drop without changing the original schedule result or the other enrollments.

### Recover a saved registrar schedule

Registrars can keep the **Schedule reference** before confirming and use **Check saved schedule** after an interrupted reply. To reopen it later, choose **Find saved schedule** from the selected student’s Registration panel. Only the submitting registrar with current registration-management permission can reopen it. Each saved section opens its exact restricted enrollment history, including a later drop, and **Back to saved schedule** restores focus to that section. No registration or charge is submitted again.

The coordinator extends the existing `RegistrationBatchService`, quote calculator and timetable reader. Each accepted section retains its normal independent enrollment/academic/financial history; the existing `sis_registration_batches` support table holds the coordinated result and accepted section identities. Its first canonical section is a routing reference, not a new academic authority. The working schedule is not another event-sourced aggregate. No schema migration, new journal, historical backfill or compatibility model is introduced.

Staff endpoints are `POST /sis/registration-plans/review/` and `/commit/`; owner endpoints are `POST /portal/api/registration-plan/review/` and `/commit/`. Review takes `student_id` and `section_ids`, with `credit_choices` mapping variable section IDs to exact integer thousandths and optional `assignment_id` selecting one active owned pursuit; confirmation also takes `operation_id`, `revision` and `review_token`. The portal always supplies its explicit pursuit choice. Omitted API choices retain the domain primary default and earlier accepted receipts retain their original meaning. Staff routes enforce registration-management authority; owner routes enforce self-service. Both retain framework CSRF, private/no-store responses and debug suppression. Browser selections and proofs use no local/session storage. Closed-attempt reinstatement, larger/background populations and formal live multi-engine concurrency acceptance remain separate roadmap work.

## Registration and staff workflow

Self-service, staff registration and reviewed batch registration use the same acceptance service. It acquires student/person/section locks before consistent eligibility reads, checks active status, prerequisites, applicable restrictions, registration window, web-registration policy, term course limit and actual remaining capacity, then records the accepted decision. Existing active registrations are verified and returned without another seat or charge. A closed late-drop enrollment requires a separate replacement/re-enrollment decision; an early retake receives a new enrollment and academic-credit identity.

The registration review shows the term's registration window in the institution's time zone, named. The review payload carries that zone with the window summary (`registration_window.timezone`, from the application clock); it is part of the reviewed context, so review and confirmation compare the same value. A close at exactly midnight there reads **through the end of Aug 30, 2026 (midnight Pacific Daylight Time)**, and when the device is set to another time zone each time adds the student's own time, for example **(Aug 31, 2026, 4:00 PM Japan Standard Time your time)**.

Staff enrollment history and reinstatement reviews show decision, effective and recorded times, the accepted registration window and the withdrawal being restored in the institution's time zone, named, with the viewer's own time added when their device is set to another zone. These previously appeared as raw timestamps or in the device's zone without a name.

On **Course registration**, use **View enrollment status for …** on a registered or withdrawn row to read that exact enrollment’s current recorded status and effective time. A failed read can be retried in the dialog. Closing it returns to the same row without changing the schedule draft. A later registration is a separate enrollment. The action does not restore removed rows or expose staff registration history.

The accepted event retains the enrollment timestamps/status, selected course publication when known, section/term codes, delivery mode, assigned faculty reference, capacity and fee/currency in use. It also retains the evaluated prerequisite identities, accepted result, registration window, course limit and staff/self-service context. This is a snapshot of the admission basis, not a claim that complete immutable section definitions, every supporting prerequisite-grade identity or all historical eligibility policy versions are already implemented.

### Refresh registered sections

Use **Refresh registered sections** after an office decision or a registration change in another tab.
This updates the list for the selected student and keeps the planned schedule, selected pursuit and
saved confirmation on screen. A previous withdrawal receipt still describes the original decision
after reinstatement. Check the refreshed row for available actions. Review the schedule again before
submitting it. A temporary error leaves the previous list in place for retry. If the signed-in person
or student records cannot be verified, the page clears private data and the draft.

Open **Find a registered section by enrollment reference** and enter the 26-character enrollment
reference to check one attempt. A saved status link also works in an open registration tab.
A missing reference leaves the existing list in place. A new search replaces an interrupted
lookup without discarding the planned schedule. Choose **Return to latest registered sections**
to leave an exact result.

Use **Older registered sections** to go beyond the latest 100 registrations. **Newer registered sections**
moves back one page and **Return to latest registered sections** starts over. If a boundary enrollment
disappears, refresh the list before continuing. Reopening an enrollment status link checks the exact
attempt even when it falls outside the first page. An early removal stays private and a later registration
in that section cannot stand in for it.

### Registrar history

In **Students → Student record → Registration history**, authorized registrars can review recorded enrollment decisions, including restricted early drops. The screen groups decisions by enrollment and shows effective/recorded times and section order. It has bounded pages, keyboard controls and narrow-screen reflow. Ordinary student ownership, teaching access and `sis:student:read` do not grant this restricted history: `sis:registration:manage` is required and rechecked after acquiring the student lock. Responses remain private/no-store and browser reads retain CSRF protection. Raw events, reasons, eligibility payloads, other students' identifiers and cross-enrollment predecessor references are withheld.

The registrar list verifies the protected cursor, displayed attempts and first candidate for the next page. A routing change during the required audit stops the read and rolls back its audit row.

### Find an exact attempt in registration history

Enter the **Enrollment reference** from an authorized confirmation or history card and choose **Find enrollment in history**. The restricted read verifies that one recorded attempt for the selected student. It does not scan pages or match by course code. After early add/drop and a new enrollment in the same section, the result still shows the original removed attempt, with no reinstatement action on that row. Unknown references and references outside the selected student produce the same empty result.

**Retry registration history page** repeats the exact failed reference read. **Back to history page** reloads the originating page. The existing registration-management duty, CSRF, student lock, bounded replay, required audit and final authority check still apply. No enrollment, credit, charge or refund is created or changed.

On a registrar's **Saved course drop**, choose **View this enrollment in registration history** to verify the exact attempt without copying a reference. The history read is independently authorized, including when the receipt was recovered after a lost reply.

To reopen a single drop or withdrawal after leaving the registrar drawer, keep the **Drop or withdrawal reference** shown before confirmation. In that student’s Registration panel, choose **Find saved course drop or withdrawal**. The selected student, submitting account and current registration duty must match before a receipt is returned. A temporary read failure keeps the reference ready for retry. The recovered receipt shows the original charge decision and opens only the affected enrollment history. **Back to saved course drop** restores focus to the history button. No new drop is submitted.

From a saved grouped drop, the same action appears inside each section's verified charge outcome. This is a read-only view of that attempt. **Back to grouped drop confirmation** restores the selected section without rereading or resubmitting the saved group.

On a saved reinstatement, choose **View reinstated attempt history** to read that exact enrollment, including a later withdrawal if one occurred. **Back to saved reinstatement** restores the original receipt. **View registration history** still returns to the originating list page. The exact view is read-only and does not open another reinstatement.

On a registrar’s saved **Section changed** confirmation, **View removed enrollment history** and **View replacement enrollment history** open the two separate attempts from that receipt. Each button makes an independently authorized exact read and retries only that attempt if the read fails. **Back to saved section change** restores focus to the selected button, with the original charge breakdown and receipt reference still displayed. The original course-charge credit, replacement charges, and net account change come from the saved decision, not from the current student balance. The receipt also shows that the decision did not issue a cash refund. These amounts stay the same when a later drop changes the replacement’s status or the account balance. These are read-only views and do not repeat the section change.

To reopen a receipt after leaving the drawer, use **Find saved section change** in that student’s Registration panel. Enter the **Section change reference** and choose **Check saved section change**. This reads the original receipt for that student and the account that submitted the change, while that account still has registration-management authority. Unknown references and references for another student or account do not return a receipt. A temporary failure leaves the same reference ready for retry. No review or confirmation is sent, and the two exact history links work the same way on the recovered receipt.

### Read a long enrollment history

An attempt with more than 20 decisions opens on its last page. **Earlier registration decisions**
and **Later registration decisions** move through the verified timeline for that enrollment.
The range counts decisions in this attempt. Section order counts decisions across the section.
The timeline shows each page in recorded order and keeps the related offering and withdrawal
charge controls with the selected decisions. Refresh the history to check for newer decisions.

### Review the selected enrollment before a drop or section change

Student and staff **Drop / withdraw** reviews require the selected row’s `enrollment_id`, including on refresh. **Change section** sends `from_enrollment_id` on every search, page, review and confirmation. When the same person registers for the same section again, a link from the earlier registration cannot select that replacement. A missing reference returns HTTP 422. A removed or replaced registration returns HTTP 409 during review. Close the old review and reopen the registration list before continuing.

For **Drop selected courses**, the review pairs each section with the selected enrollment in `enrollment_ids`. This includes linked courses selected after a co-requisite warning. A stale pair blocks the entire review. Choose **Refresh drop choices** to check the current page. If a section now has a different enrollment, it is unchecked and must be selected again. Other choices stay selected. The review proof covers all original enrollment references without repeating them in the preview.

If confirmation was interrupted, retry the unchanged command or check its saved reference. The original section-change receipt remains available after a later drop. Changing the source enrollment on a retry cannot retrieve that confirmation.

### Start a separate registration after an early drop

In the registrar’s **Registration history**, open a tracked early-dropped enrollment and choose
**Start a new registration for this section**. The original attempt stays visible by reference.
The section is fixed for this continuation. Review current eligibility, seats and charges before
confirming. If there is already an enrollment for that section, this review does not offer another
confirmation. **Back to the dropped attempt** reloads the original history and restores focus.

The owner’s exact **Enrollment status** can offer **Find this section for a new registration** after
a tracked early drop. The link opens ordinary registration discovery for that section, if it is still
active and allows online registration and there is no current enrollment in it. It does not reserve
a seat or pre-confirm anything. The student must review current availability and charges and
confirm a new registration. The old status still says **Course dropped** after a new registration.

This continuation does not reinstate the original attempt, reattach its old charges, or infer a
historical source. A successful new registration has a distinct enrollment and academic credit,
and uses current pricing. The original drop and any charge reversal remain intact. Changes to
removed academic facts, unknown earlier history and historical financial adjustments remain
separate workflows.

For an older enrollment first observed during a reviewed closure, the history shows that
earlier evidence is unknown. A later registration can carry a verified offering publication
for the same section. The older attempt keeps its unknown publication and does not qualify
as a verified source for an archived correction on that basis.

### Verify the original charge decision after an early drop

In the exact **Registration history** for a tracked removed attempt, staff with registration
management and Finance read duties can choose **View original course charge decision**. The read
matches the retained enrollment closure to that drop's saved receipt. It shows the recorded
course-charge reversal or that there was no original course charge to reverse, the effective drop
date, and that the drop did not issue a cash refund. The result is not a current balance, a review
of later tuition refunds, or access to the full receipt or its submitting account.

**Retry original course charge read** reads the same attempt again. A missing receipt does not
mean there was no charge. Lost authority clears private results. The original decision remains
unchanged after a separate re-registration or later account activity. Nothing is posted, refunded
or reapplied by this read.

### Compare charge decisions for two early drops

Open the original course charge decision on the earlier enrollment. Enter the **Later removed
enrollment reference** and select **Compare early drop charges**. Each decision shows the effective
date and whether the original course charge was reversed or there was no charge to reverse.
The section seat history must show the later registration after the first drop and before the
second drop. Both records must belong to the same student and section. The read checks both
protected receipts together. It leaves any third registration and its balance alone.

A missing match leaves the first decision available. Check the order and references before retrying.
**Clear charge comparison** returns focus to the empty reference field. Losing either required
permission clears the private drawer.

Staff with closed-gradebook access and the other required permissions can [review retained scores and attendance](academic-credit-history.md#review-retained-marks-after-an-early-drop) for the exact removed enrollment. A later registration has its own working marks.

### Review a correction to an early-removed attempt

Use this evidence review when a registrar receives a claim that the archived attempt contains an
error. Start with the student's exact enrollment reference. Record the disputed field, the proposed
value and effective date, and the institutional evidence that supports it. Identify the academic
attempt and removal decision from verified history. Compare any earlier correction and any later
academic decision by their own references. A later enrollment in the same section has its own
record and supplies no evidence about the removed attempt.

The review can reach three outcomes.

- **Evidence supports an archive correction.** A proposed archive-only decision should retain the
  original and corrected values, their effective dates, the reviewer and reason, and the exact
  evidence and prior decision references. Its effect is limited to the restricted archive. The
  registered-credit and numeric CEU award workflows recheck the original sources and archive version
  at confirmation. Each confirmed correction has its own receipt reference. Use it to reopen
  [archived registered credits](registered-credit-corrections.md#find-a-correction-made-to-the-archive)
  or an [archived CEU correction](earned-ceu-records.md#find-a-saved-archived-ceu-correction-by-reference)
  from the selected student's record.
- **The requested outcome requires a separate decision.** Restoring a seat, active load, transcript
  entry, grade or CEU award changes the student's current academic record. Refer the case for
  independent academic review with both the original and later decisions available. An ordinary
  re-registration remains available under current rules and creates a separate attempt.
- **Earlier evidence is missing or conflicts.** Keep the disputed fact unresolved and identify the
  missing or conflicting source. Imported or unknown course, offering or pursuit references need
  independently verified institutional evidence. Today's catalog, a matching code or a later
  registration cannot establish the earlier binding.

For imported records, identify which source establishes each disputed binding. A dated roster may
establish attendance in a section while leaving the applicable course publication or pursuit unknown.
Keep the source, date and verified fact together. If the institution accepts new evidence, record
its acceptance on the actual review date and retain the source's effective date where known. Any
decision that depends on a still-unknown binding stays pending.

When the correction could affect billing, have Finance verify the [original charge decision](#verify-the-original-charge-decision-after-an-early-drop).
Record the original charge, reversal or verified no-charge outcome as it stood at removal. A
missing receipt leaves the outcome unresolved. Finance reviews any adjustment under its own
authority and with separately retained reasons and amounts. An archive correction preserves
existing charges, reversals and refunds.

For a tracked, early-removed attempt with a verified registered quantity, choose **Correct archived
registered credits** from the exact attempt view. This action requires student read,
registration management, registered-credit amendment and closed-record access. Enter the
corrected quantity and the reason, review the two values, and keep the correction reference before
confirming. The correction is effective at the recorded removal. The journal also retains the actual
time and actor of the correction. Keep supporting evidence in the institution's restricted records process.

If a competing correction makes the review stale, choose **Revise correction** to read the latest
archive quantity. Your draft quantity and reason stay in the open workflow. Verify the updated
comparison, acknowledge the evidence again, and prepare a new review.

The protected archive stream is keyed by enrollment and stored in the existing journal. It binds
each correction to the verified enrollment closure and academic drop, the quantity at removal, and
the previous archive decision where one exists. The account ledger continues to show any original
reversal and the separate charge for a later registration.

If confirmation is interrupted, use **Check saved registered-credit correction** to recover the original result. To
look it up later, reopen **Correct archived registered credits** for the same attempt and choose
**Find saved registered-credit correction**. The saved receipt belongs to the submitting staff
account and requires current access. **Archived registered-credit correction history** shows the
successive quantities and their effective and recorded dates on verified pages. A page sequence
covers the corrections already recorded when its first page opened. Reopen the history to see
corrections accepted since then. Earlier
active-attempt receipts are available from the separate history action. Other archived fields,
including CEU awards, require separate review.

Qualification cases for archive corrections include:

- A stale review fails when a relevant academic decision changes. An accepted correction remains
  recoverable by reference after expiry and after a subsequent decision.
- A failed required audit rolls back the correction and its receipt together.
- A wrong-student reference, unverifiable removal evidence or loss of review authority yields no
  private correction details and records no correction.
- The original and corrected archive facts remain available to authorized reviewers. Current seats,
  load, transcript, CEU awards and account entries match their state before the correction, including
  when the student has since registered in the same section.

### Verify a historical withdrawal charge decision

In **Registration history**, staff with registration management and Finance read duties can open
**View charge decision for withdrawal** for a specific late-withdrawal row. The read matches that
row’s recorded section order to the exact retained closure and its saved receipt. It distinguishes
a course charge that was not reversed, a policy credit posted to the account, and a tuition credit
proposed for separate review. The proposal is not an issued refund. A temporary failure retries
only the chosen withdrawal.

An earlier result remains readable after reinstatement, later withdrawals, or Finance activity.
A later decision is never substituted for the selected one. The view excludes submitting accounts,
staff reasons, refund references and current account balances. It does not determine whether an
earlier proposal was later approved, or whether a credit still stands.

### Review the policy recorded at closure

An **Early drop** or **Late drop / withdrawal** decision displays the add/drop deadline and revision recorded on that decision, not today's policy. A known deadline can appear without a recorded published revision. If the evidence is absent, the history says so instead of filling it from the current term. The recorded revision is not a policy-document link or a claim about a refund, credit, or charge balance.

The exact same attempt can be inspected after re-registration or policy republication. The existing restricted history read and audit are unchanged. No new decision or historical fact is created.

Early add/drop still deletes current enrollment/academic-credit projections and reverses the original course charge. Restricted enrollment and academic events remain. Late drop retains attempted credit, the institution's selected grade/GPA rules and the charge while releasing the seat. Hiatus closures delegate to the same drop service. Previously saved drop/hiatus receipts remain unchanged; their earlier contents are evidence, not a second canonical registration stream. Previously issued transcript documents remain independent retained evidence.

### Counted prerequisite requirements

Prerequisite authoring also supports “at least two of these three courses” and the same course in several requirements. The shared student/staff/group/schedule review shows the minimum and verified distinct-course count for each requirement. Repeated attempts do not count as different courses. Only verified passing work allowed for the current pursuit can qualify. See [Prerequisite choices](course-publication.md#prerequisite-choices) for setup and limits.

The safe response adds `required_count` and `completed_count` alongside each group's existing course positions and status; it does not return supporting academic identities. New accepted evidence retains explicit count lists inside the same protected enrollment event. Older choice evidence without those counts retains its original one-course meaning. Count changes stale pending confirmations; accepted retries preserve their original result. At acceptance, the selected course facts are checked against the protected publication under the existing bounded command allowance. Modified projection counts cannot authorize a weaker registration.

### Alternative prerequisite routes

[Course prerequisite authoring](course-publication.md#alternative-prerequisite-requirements) now supports meeting one or a chosen number of course requirements instead of every requirement. Shared student/staff/group/schedule readiness states the overall required/met count, retains each course count and grade floor, and distinguishes an unmet alternative from a mandatory gap. Co-requisites stay independent. Accepted evidence and restricted history preserve the actual rule; later edits do not change earlier enrollments. Cloning and source verification keep the same semantics without additional event streams or academic effects during setup.

### Minimum grades within prerequisite requirements

Staff may set an optional per-course grade-point minimum for each prerequisite requirement. The registration review shows that minimum and how many distinct courses qualify. Only verified passing institutional/transfer work allowed for the current pursuit is considered; GPA inclusion and credit quantity do not substitute for per-course grade points. A shared course can meet one requirement but fall below another's minimum. Blank thresholds preserve passing-only behavior; an explicit zero still requires a recorded passing grade.

Rules with grade minima select one strongest passing attempt per course and retain its exact point value with the protected supporting reference. Later grade corrections invalidate pending reviews but cannot rewrite accepted evidence or repeat earlier registration/charges. Earlier evidence without grade minima keeps its exact format and meaning. Public readiness responses contain requirement minima and counts, not supporting grade records or their identities. Course publication, clone, removal and projection checks use the same current rule model; no separate event stream or reporting exposure is introduced. See [setup and grading limits](course-publication.md#prerequisite-choices).

### Shared course verification during confirmation

A registration confirmation verifies each selected immutable course publication once and reuses that verified definition for the affected students and final checks. Every current course projection is still compared with the protected facts. Different publications of one course remain independent, and each section retains its own assessed policy. A 25-student fictional group with 21 publications reads that course history in two pages total; a new command starts a fresh verification. Ordinary listings and browser previews retain their existing bounded read-model queries.

New registrations take the target course lock after the student/person/section locks, sharing the boundary used by catalog and prerequisite editing. Final checks compare the assessed and current course identity, publication, credits, activity and prerequisite rule after the required audit. Reviewed groups also check after their coordinator audit; a changed source rolls back all affected enrollment, academic, financial, audit and receipt changes. Multi-section plans share the same verification through their existing completion checks. Successful earlier retries keep their original result without checking a newer course policy.

Only verified immutable course definitions and small per-section fingerprints are reused within that confirmation. Student academic inputs, holds, access and balances retain their separate checks. The map is capped at 100 publications/section selections, shares the existing history budget and is discarded after the invocation. A partial or failed stream scan never becomes a verified entry. This adds no persistent cache, schema, journal or recovery workflow. Production concurrency/load acceptance across database engines remains separate.

## Registration completion checks

The same command handles student self-service, individual staff entries and each new registration in a reviewed group. It now checks the trusted actor and required authority again after its academic, financial and audit writes, before returning success. Staff authority is required throughout a staff registration, including when staff register their own student record or enter another student without an explicit browser mode flag. A changed student/person link while waiting for locks stops the request instead of continuing with the former person's hold lock. A changed linked login account during completion also stops the original authorization.

Prerequisite verification may take time, so eligibility uses the clock after that verification. Before completion, the command checks the registration window and dated holds again through the existing `RegistrationPolicy`. A self-service request is rejected when that final check falls after its deadline or within a blocking hold's active dates. The existing inclusive end instant, staff window exception and institution-selected staff-blocking hold behavior remain in effect. These final checks use indexed current reads and the already verified prerequisite result; they do not replay academic inputs again.

A failed final permission, actor, identity, deadline or hold check rolls back the seat decision, academic credit and pursuit attribution, charge, receipts and required audit together. If a later student in a reviewed group fails, the outer group transaction rolls back earlier new registrations too. No partial group is accepted.

Before a new registration returns, the command now verifies the actual accepted enrollment and open academic record after all registration and queue audits. It rechecks active course/section sources, course/term scope, reviewed section fee and actual seat count against current capacity, then compares the original enrollment facts with protected history and its current projection. Academic input verification rejects a missing, altered or already graded open record. A genuine nested drop, reduced capacity, deactivated source, changed fee or damaged projection rolls back registration, billing, queue completion and owner updates together; the original waiting place remains. The final self-service check uses the current section's web-registration setting. These checks share the existing academic replay budget and apply to ordinary, queued and reviewed-bypass registrations through the same command. They do not create events or rewrite accepted earlier receipts.

An already accepted active-registration retry still returns its original enrollment without another seat or charge, even after a deadline or new hold. Its history and current access are verified before that private result is returned; a retry does not bypass current authorization or change its original admission basis. This extension adds no event format, table or migration.

## Holds and restriction history

In **Holds & restrictions**, authorized office staff can find a person, place a hold, review private notes and set or shorten its end date. Staff with student-record read access can use the same tools under **Students → Student record → Restrictions & holds**. End-date changes now require a reason. The reason also appears as an encrypted, append-only staff note. **Review hold history**, available under **More** when there are several secondary actions, shows the original placement and later end-date decisions without displaying raw events or protected reasons. Notes remain available in the existing notes panel.

Dates are institutional calendar dates, including the entire end day. Severity 99 or higher blocks student registration while the hold is active. The separate staff-registration switch determines whether staff may register the student. Shortening an end date does not delete the hold, earlier decisions or notes. An already-ended hold cannot be rewritten through this screen. Creation and ending use actor-bound operation IDs: retrying an accepted form preserves its original decision and never restores an earlier end date after a later change. Changed retry inputs and stale new decisions are refused.

The parent is the **person**, including someone who later changes programs, graduates or becomes an employee. A single `person_restrictions` stream under that person's ULID retains placements and end-date changes in **`sis_history_events`**. It is not a second event table. The events retain the hold identity, code, severity, start/end dates and staff-blocking rule, with protected actor/reason, effective time, recorded time, predecessor and expected version. Conversations remain encrypted operational notes; appending a note does not append another hold decision.

For older untracked holds, reads create no events. The first real accepted change observes the current inventory and then records the actual new decision in the same transaction. An observation identifies the current observer/time, not an original placement date or author; earlier provenance remains unknown. A newly tracked person's inventory can be empty. No migration fabricates past hold decisions.

Registration, group registration and return-from-leave checks verify the current hold inventory against its recorded history. Verification detects a changed, missing or extra projection row after tracking begins. A discrepancy stops the request without accepting enrollment or billing changes; a web request never repairs the discrepancy automatically. Hold writes share registration's person lock, and journal append, projection, reason note and required audit either commit together or roll back together. Permission and actor are checked again before completion, including accepted retries.

Verification concerns one selected person, not an institution-wide list. Replay reads 50 events per page, with an allowance of 5,000 events and 500 retained holds per person. Oversized history uses the existing private records-office review response rather than continuing indefinitely. Staff lists and notes retain their 50-entry pages; curated history examines 20 decisions per page using protected, stream-bound cursors with a frozen committed head. Because multiple holds share a stream, a history page can contain no changes for the selected hold while another page remains available. Ordinary person/student directory searches do not replay hold histories.

Apply `20261115000020_AddSisRestrictionPersonIndex` for the person/hold lookup index. It changes no rows, adds no journal and uses the framework's schema compilers. SQLite rollback/reapply preserves recorded facts; index creation compiles for MySQL, PostgreSQL, SQLite, SQL Server and Oracle. Development validation applied this additive index to the configured MariaDB installation and verified that existing journal events, hold rows and notes were unchanged. Other PDO backends remain subject to framework schema support.

Fictional checks cover original facts, observations of earlier rows, encrypted storage, actor-bound retries after later changes, stale inputs, side-effect-free replay through Codefy's event-store port, projection tampering/deletion, atomic audit and permission failures, paged/cross-person cursor protection, early replay limits, real provider/CSRF/privacy wiring and browser accessibility. **Institution-specific hold codes/policies, retention and controlled production reconstruction remain open.** Hold management now uses the separate `sis:restrictions:manage` capability and dated office scope, described below; registration retains its own permission.

### Recover hold placement and person lookup

Open **Place a restriction** from a student record, or **Holds & restrictions → Place a hold** to find a person without general student-record access. The dedicated lookup returns at most twenty-five minimal name/identifier matches. Full-name words can span given and family names; all words must match the same person. Search text is parameterized and wildcard characters remain literal. Enabled-account filtering for office delegation remains separate. Refine the search rather than loading an institution-wide directory.

A failed lookup offers **Retry person search** with the exact raw search retained. Changing the query clears earlier matches and retires their pending reply. Access loss clears the query, results and selection controls; delayed or closed-task replies cannot restore them. Selecting a result pins its canonical person identity. Placement and lookup create no new person, account or student capability.

The placement editor reads current office choices and prepares a request identity before enabling **Place restriction**. **Refresh placement offices** retains the exact office, code, severity, start/end dates, staff-blocking choice and private note through failed reads and definite refusals. A selected office that is retired or no longer available stays identified; explicitly select another eligible office. No active office leaves the draft inspectable with placement disabled. An administrator can open office setup. Blank optional end dates are submitted as `null`; severity zero and an unchecked staff block remain distinct explicit choices.

**Place restriction** captures one immutable request. Pending and uncertain requests lock all fields, competing actions and ordinary exits. Choose **Check recorded placement** after a lost reply. This checks the original person, operation, office, hold facts and note against the protected placement and the signed-in author. Staff must still have access to the current owning office. **Retry original request** resends the same placement. A definite refusal requires a fresh office read and request identity while retaining the draft. Field-associated validation rejects invalid codes, severities, dates, office choices and notes before sending a request.

**Hold placed.** acknowledges the original submitted placement. Its office, dates, effects, note and request reference remain separate from **Current hold facts**. Later handoffs, follow-up, notes and end decisions are not reapplied or undone by the original placement retry. A failed current read offers **Retry current hold read**, which retains the acknowledgement and submits no placement. **Review current hold** deliberately opens current details and private notes after an authorized read. Returning to the student or hold worklist closes this draft; a new placement is an explicit new task.

All private drafts, query results and acknowledgements are cleared on close or denial and stay outside browser storage. The [connected placement recovery bundle](student-browser-qualification.md#hold-placement-and-person-lookup-recovery-completion-bundle) verifies both entry paths, actual duty/delegation loss, later clearance and billed registration, and preservation of original receipts and later facts. Institution-led policy/retention, native database contention/replay and independent manual acceptance remain open.

### Recover staff notes and hold-end decisions

**Add staff note** and **Set or shorten end date** now read the selected hold again before editing. The source must match the selected hold and canonical person. Note text and the optional end-date proposal remain in memory through failed source/request-identity reads and refused saves. **Refresh hold source** performs a fresh read without submitting a decision. An end-date draft keeps its exact date and reason when a newer scheduled end is read; explicitly correct the proposal if it no longer shortens that period. An already-ended source remains inspectable with the draft retained, while its new end-date action is disabled.

**Save staff note** or **Save restriction end date** captures the current fields and operation identity once. Fields, competing actions and ordinary exits are locked while the request is pending. After an unknown result, choose **Check recorded note** or **Check recorded end date**. The check verifies the original author, hold, action, request and text. An end-date check also verifies the date and original revision against protected history. A missing match can mean the save is still pending. **Retry original request** sends the same immutable command. Do not change the note, date or reason to recover that original request. A definite refusal disables the old save; refresh the source, compare the retained draft and submit under a new operation identity. Invalid dates, blank text and control characters have field-associated errors and send no command.

**Staff note saved.** or **Hold end date saved.** acknowledges the submitted request. Its request reference and original text/date remain separate from **Current hold facts**. A known end-date result can differ from a later, earlier clearance. The original retry does not restore the old date, append another reason, change a later office handoff or clear later follow-up. A note retry does not duplicate the original note or replace later notes. Appending notes remains encrypted operational work; it creates no academic hold decision.

If the current read fails after acceptance, **Retry current hold read** reads only current facts and retains the acknowledgement. **Back to restriction** deliberately returns to the current details and notes. Closing the task clears its private draft and acknowledgement; there is no persistent browser draft or recovery inbox. Denied or malformed responses clear private content. Older responses and detached controls cannot restore or submit a closed, superseded or denied request.

The [connected note/end recovery bundle](student-browser-qualification.md#hold-note-and-end-decision-recovery-completion-bundle) verifies genuine lost responses, later notes/routing/clearance, real duty loss, unchanged student facts and later billed registration. Institution-led hold policy/retention, native contention/replay and independent manual qualification remain open.

### Set up offices and delegate hold work

Offices are responsible work units such as Registrar, Student Accounts or Library. They are independent of academic departments and physical rooms. No fictional offices or automatic staff memberships are added to an institution's database.

1. An administrator with `admin:access:manage` opens **Roles & access → Offices & delegation**, or the same setup button in **Holds & restrictions**. Add an office code and readable name.
2. In **Roles & access**, grant appropriate staff the protected `sis:restrictions:manage` permission through a custom role or an extra user grant. The former combined registration permission no longer authorizes private hold management. Existing system roles remain protected; the system SIS group includes the new capability, and super authority remains unchanged.
3. Select **Manage delegates → Add delegate**, search for an enabled account, and set the start date and optional end date. Both days are included and use the institution calendar. Disable the delegation to revoke it immediately. Delegation does not add roles or permissions, registration rights, grades, account access or general student-record access.
4. Staff open **Holds & restrictions**. The worklist contains only their offices' holds, with name/ID search and fifty-entry pages. **Place a hold** first finds a person by name or institutional ID, then selects the owning office. A single eligible active office is selected automatically; multiple offices require an explicit choice. The private person search returns up to twenty-five minimal identities after at least two characters, without contact details or academic records.
5. **Review hold** connects the office, inclusive dates, effects, notes, retained decisions and ending action in one drawer. Administrative account-access authority plus hold-management permission permits cross-office review. Ordinary office staff cannot read or change another office's hold through direct URLs, notes, history or mutation endpoints.

Office setup shows each office's name, code and Active/Retired state in a wrapping row. **Manage delegates** opens its dated assignments; **Office actions → Edit office** changes its definition. **Back to offices** returns from office editing. Setup itself returns to **Roles & access** or **Holds & restrictions**, according to where it was opened.

The delegate list identifies its office and shows each staff member's Enabled/Disabled setting and inclusive dates. Enabled describes the saved setting; current access still depends on the date range, office status, account and separate hold permission. **Back to office delegates** returns from account search or editing to the last successfully viewed page with a fresh read. Saving a delegation uses the same return. Previous/Next/Refresh controls appear above the list and retain the accepted page after a failed refresh. A denied delegation read clears names and editing controls; a denied account search clears earlier matches. Closing during a read or accepted save prevents its delayed response from reopening the task; it does not undo an accepted server decision.

Office setup and delegations use revision-checked, audited CRUD. They are current access relationships, not independent academic event streams. `sis_offices`, `sis_office_delegations` and `sis_restriction_offices` hold the small reference, delegation and routing projections. New hold placements/endings retain the accepted office identity/code/name and administrative or delegated authority, including the delegation identity/revision when used, inside the same protected hold event. Later office or delegation edits do not rewrite that evidence. Recorded office routing is checked against that history; a changed or missing routing projection cannot silently move a recorded hold to another office.

Administrative routing of an earlier unassigned hold requires an explicit **Set owning office** action and reason, stored as a private note and required audit. It does not claim an original office, create a past placement event, lift the hold or rewrite its rules. Staff outside administrative scope cannot access unassigned holds. Already assigned holds use the separate reviewed handoff below; this initial-routing action cannot transfer them.

Hold writes serialize on the person and owning office. Delegation changes use that same office lock, and transaction-time reads obtain current office/delegation rows after a lock wait. Completion rechecks the actor, role capability, enabled account, office and institution-calendar delegation date. Concurrent expiry or revocation rolls back events, routing, notes and required audit with the decision. Office retirement prevents new holds and ordinary delegated work; existing hold effects remain in force, and authorized administrators can still review/end them. Revocation and retirement never delete or automatically resolve a hold.

The worklist filters office scope in SQL before applying its page limit; other offices cannot fill a delegate's page or appear in totals. Opening a private hold verifies the relevant person's bounded history. Ordinary worklist/person searches do not replay every person's stream. Scope lookup is bounded to one hundred offices; oversized configurations require a separate administrative review rather than partial access results. Registration, group registration and return checks deliberately evaluate every applicable hold across offices, independently of whether the acting staff member can read those offices' private notes.

Apply `20261115000021_CreateSisOffices`. The prior database inspection found no holds or hold streams, so the current alpha event contract could retain office evidence directly without rewriting recorded events or introducing a numbered wrapper. The migration refuses to silently reinterpret an earlier installation that has recorded hold streams but no office schema: that situation needs an explicit preservation/conversion review. Earlier untracked current rows remain unassigned until administrative routing. The permission is seeded as a protected system definition with explicit SIS-group implication; no individual staff role/grant is fabricated. Definitions compile for the framework's five supported databases, and unsupported PDO schema dialects remain subject to framework support. Development validation applied migration 21 to the configured MariaDB database, verified the empty office setup and protected permission, and confirmed unchanged preservation hashes for its 20 existing events, stream heads, holds and notes.

Fictional verification covers cross-office denial on every private path, SQL filtering before page bounds, inclusive/future/expired/revoked delegations, independent role grants, disabled accounts, transaction-time current reads, stale-delegation protection, office retirement, unknown earlier routing, retained office evidence, routing tampering and rollback on audit/authority failure. Native routes check private/no-store responses and minimal directories; browser checks cover both student and standalone worklists, office/delegate setup, literal rendering, keyboard accessibility and narrow-screen layout. Reviewed handoffs are described below; broader shared-case delegation remains open.

### Recover office and delegate configuration

**Offices & delegation** retries failed office reads locally and validates its bounded library before showing actions. Office creation and editing retain code, name and Active choices through refused saves and current-read failures. **Compare current configuration** shows current facts beside the unfinished proposal and submits no save. A matching office or delegation cannot identify the original request or become an original-save acknowledgement. Explicitly choose **Use current source and keep my draft** or **Use current configuration** before a new ordinary save after a refusal or unknown outcome. A matching adopted choice needs no duplicate save.

A received **Office saved.** or **Office delegation saved.** acknowledgement belongs to the submitted configuration. If its following read is unavailable, **Retry configuration read** preserves that acknowledgement and performs only reads. A successful matching read returns to the library or accepted delegate page; later different configuration stays separate for explicit review. Pending saves disable fields and ordinary exits until their reply arrives. Closing a read discards its private context; denial or malformed/mismatched data clears the pane. Older replies and retired inputs cannot repopulate it or submit a new change. Comparison/adoption keeps keyboard focus within the editor.

Delegate pages contain up to fifty entries in ascending relationship-identity order. Failed continuations retain the accepted page, and **Retry delegate page** repeats the requested cursor. Returns from search/edit/save reread the accepted position. **First delegate page** starts current discovery, and a browse stops at fifty pages with an explanation. The minimal private, CSRF-protected `POST /sis/offices/{id}/delegates/{user}/` reads the exact office/account relationship, current account availability and institution date without scanning delegate pages or creating a missing relationship. Independent access-administration authority is checked before and after that bounded read; general hold duty alone does not authorize setup.

**Add delegate** searches enabled canonical person/account pairs, with up to twenty-five minimal matches. Failed searches retain the raw query and retry the same submitted search. Editing a query retires its earlier reply; denied or malformed matches clear the private task. Choosing an already delegated account loads its current dates and revision rather than resetting them. Dates include the whole end day, and a blank end remains open-ended. Enabled describes the saved setting; effective access also needs an active office, enabled account and separate hold permission. An unavailable account's existing configuration remains inspectable while changes are disabled. Neither lookup nor delegation grants a role, creates another person, lifts a hold or changes academic/financial facts.

The [connected configuration bundle](student-browser-qualification.md#office-and-delegate-configuration-recovery-completion-bundle) qualifies a discarded successful office-creation reply followed by real retirement, separate delegation and restored/revoked staff scope. Another continuation preserves a later genuine delegation revocation under an uncertain earlier save and clears a new comparison after real administrative-duty loss. Both retain blocking holds until separately authorized clearance permits billed registration. Original office evidence and final student facts survive old requests. Institution-led policies/retention, broader native database contention/replay and independent manual acceptance remain open.

### Recover the office worklist and student hold list

**Your office holds** and the student's **Restrictions & holds** use private fifty-row keyset pages. **Retry hold page** or **Retry restriction page** repeats the exact failed page request, including a failed continuation while the previously accepted page remains visible. **First hold page** and **First restriction page** explicitly restart current discovery when a cursor is unavailable. A browse stops at fifty accepted pages with a visible explanation. These lists are current projections; their pages do not claim a frozen historical inventory.

Office results use the last submitted search, assignment and due filters. Editing fields does not silently change the displayed result's criteria. **Find holds** starts a new first-page request and retires the earlier search, even if that earlier reply arrives later. A failed read retries its captured submitted filters rather than newer unsubmitted text. Raw search drafts, assignment and due choices survive a return from a hold; searches allow up to eighty Unicode characters and reject control characters with associated errors. Assignment remains distinct from the availability of a colleague's name.

Returning from a hold rereads the accepted office or student-list page. The selected hold regains keyboard focus after the drawer finishes closing. If current filters or scope exclude it, a focused explanation identifies its absence without silently jumping to the first page. Explicit first-page discovery is available for newer holds. An office list can be used without general student-directory access. Only accepted cursor trails, filters and the selected identity stay in page memory; no list payload or private data is saved in browser storage.

Unauthorized or malformed office results clear rows, filters and actions. A denied or mismatched student list clears the whole student pane, identifying header and return navigation, rather than leaving unrelated student actions accessible in the denied context. Reopen the appropriate workspace or record to check current access. Closing the student pane clears its remembered position; leaving the workspace clears list/filter context. Delayed replies and retired or reattached row/placement controls cannot repopulate a denied, closed or superseded list.

The [connected list-recovery bundle](student-browser-qualification.md#office-and-student-hold-list-recovery-completion-bundle) creates 51 actual holds, verifies both exact continuations and return positions, changes assignment/due filtering through ordinary authorized work, and refuses actual hold-duty loss while successful replies are in flight. Separate clearance permits later billed registration; list recovery changes no canonical identity, hold decision, note, protected history, academic or financial fact. The selected lists pass automated accessibility, keyboard, phone/zoom and phone visual checks. Institution-led policy/retention, native database contention/replay and independent manual acceptance remain open.

### Recover private hold details, notes and history

Opening a selected hold rereads and verifies its hold/person identity and current metadata before exposing notes or actions. **Refresh hold details** clears earlier metadata, notes and actions while that read is pending. A temporary failure offers **Retry hold details**, which submits no decision. Office worklist entries retain their person context without requiring general student-directory access.

Notes use descending keyset pages of up to fifty entries. Curated history uses twenty-decision stream windows, which can be empty for this hold while still offering continuation because the person has other holds. Previous/Next/Refresh controls retain the last accepted page when another page fails. **Retry note page** or **Retry history page** repeats the exact requested cursor, including a failed continuation rather than the currently displayed page. An unavailable cursor also offers explicit first-page discovery. Each browse stops at fifty accepted pages with a visible explanation.

Returning between details, history and a hold task rereads the accepted note/history position. Only accepted cursors and their bounded navigation trail stay in page memory; payloads and raw event streams are not stored in browser storage. Accepted history continuation retains its original committed cutoff even after a later decision. **First history page** deliberately starts current discovery; refreshing an accepted continuation does not silently include later events. **First note page** restarts the current note list.

A current authorization refusal or malformed/mismatched source or page clears the entire private hold pane, title and actions. Closing clears remembered cursors. Late replies and retired or reattached controls cannot repopulate a closed, replaced or denied context. Temporary note/history failures leave independently read hold facts available, while explicit status distinguishes retained content from the failed request. Read recovery creates no note, hold decision, event, receipt or academic/financial change.

The [connected read-recovery bundle](student-browser-qualification.md#private-hold-detail-note-and-history-read-recovery-completion-bundle) exercises actual 51-note paging, real sparse shared-person history, exact continuation retry, later end decisions, genuine duty loss and separate clearance before billed registration. Automated accessibility, keyboard, phone/zoom reflow and phone visual checks qualify the selected panes. Institution-led policy/retention, native database contention/replay and independent manual acceptance remain open.

### Recover initial office routing

An administrator with both hold-management and access-administration authority can open **Set owning office** on a genuinely earlier unassigned hold. Choose its current responsible active office and enter a reason. This assigns current operational responsibility and stores an attributed private note and required audit. It does not identify the original office or create a past placement event. Original code, severity, dates, registration effects and protected history remain intact, including earlier observed records.

The editor rereads the selected hold/person, current administrative scope, bounded office choices and request identity. Office/reason drafts survive failed reads and refused or unknown saves. **Compare current routing** submits no assignment and does not replace the proposal. A failed comparison offers **Retry routing read** or **Resume routing draft**. If the hold is still unassigned, explicitly choose **Use current unassigned source and keep my draft** before a fresh save. An unavailable proposed office remains identified until replaced. No active office leaves the draft inspectable with assignment disabled.

After a lost assignment reply, choose **Check recorded assignment**. This verifies the exact submitted office, revision, operation, reason and signed-in author with current administrative and hold access. The original assignment remains separate from later handoffs. A successful lookup writes only an access audit. The check remains available during comparison until you adopt a new source or leave the task.

New standalone notes and initial routing reasons keep their request type and identifiers bound to the encrypted text. Earlier untyped notes remain readable. They cannot prove which operation produced them. Review those cases with the owning office before recording anything else.

If an office is already assigned, initial routing is unavailable. Use current details and the separate reviewed handoff for a later move. A matching current office does not prove which request assigned it or whether this draft's reason was recorded. No original-request receipt or automatic resend is inferred. This initialization endpoint now refuses already assigned offices, including matching-office calls; it cannot acknowledge an unrecorded replacement reason or act as a handoff/recovery receipt.

**Assign owning office** locks fields, competing actions and ordinary exits until its response arrives. A received **Office assigned.** acknowledgement applies to that accepted save. Its submitted office/reason remain separate from current routing. If the following read fails, retrying it retains the acknowledgement and creates no extra assignment. Closing clears private drafts and acknowledgements. Denial, malformed sources or lost administrative scope clears private content; an older successful reply or detached input cannot restore it.

The writer serializes the person/hold/target office, requires current administrative authority and an active target, and checks the hold revision while its office is still unset. Routing, reason note and required audit commit together. Completion rechecks current authority, active office, original hold facts, exact routing and reason, and bounded protected-history integrity. A changed reason, office, hold, retirement or final duty rolls back the whole new routing operation. No new schema, receipt table, event type or historical backfill is introduced.

The [connected initial-routing bundle](student-browser-qualification.md#earlier-hold-initial-routing-recovery-completion-bundle) qualifies an explicitly earlier untracked fixture row, real routing/scope loss, later handoff and follow-up, independent clearance and billed registration. Initial assignment itself creates no academic event; the first genuine subsequent handoff/end decision observes earlier facts without inventing their placement provenance. Institution-led policies/retention, native database contention/replay and independent manual acceptance remain open.

### Hand off a hold to another office

An office handoff changes who handles a hold, including access to its private notes and retained history. It does not end the hold, change its dates or change registration eligibility. Scheduled, active and ended holds can be handed off without rewriting their original decisions.

1. Grant designated coordinators **both** `sis:restrictions:manage` and the separate protected `sis:restrictions:handoff` permission. They also need current delegation to both the owning and receiving offices, unless they have explicit `admin:access:manage` authority. Merely assigning an office never grants either permission.
2. Open **Holds & restrictions → Review hold → More → Hand off**. Choose a different active receiving office and enter a reason.
3. Select **Review office handoff**. Check the person, offices, hold details and number of notes. Review creates no decision, note or audit entry. **Change handoff** returns to the draft without losing its reason.
4. Acknowledge the receiving office's access to the hold, its notes and its history, then select **Confirm office handoff**. The reason becomes a protected staff note. Confirmation also clears the previous individual assignment and follow-up date, as shown in the review. Source-only delegates lose case access; eligible receiving-office delegates gain it. General student, academic and financial permissions remain separate.

A review is bound to its signed-in author and hold and expires after twenty minutes. A changed hold inventory, added note, individual follow-up, person identity label, office setup or delegation requires a fresh review. The protected review stays only in the open form, outside browser storage. A failed response can be retried with the same confirmation: an already accepted confirmation returns its original result without adding events or moving the hold back after a later handoff. Every retry still requires current permission and access to the hold's current office.

Confirmation shares the person/hold locks and acquires all involved office locks in a consistent order. It rechecks current authority, delegation dates, the active receiving office and review expiry before completion. One transaction appends `RestrictionOfficeWasChanged` to the existing person hold stream, moves its routing, saves the encrypted reason note and records the required audit. Failure rolls back the whole decision. The new fact retains both office identities and labels, the authority used and the actual delegation identity, revision and dates when applicable. Earlier placement/end events and original hold facts stay intact. Office and delegation setup remain audited CRUD; there is no additional queue or event table.

Apply `20261115000022_AddSisHoldHandoffPermission`. It seeds only the protected capability and its explicit SIS-group implication, without granting it to individual staff or converting recorded business facts. Development validation applied it to the configured MariaDB database and verified unchanged preservation hashes for all 20 existing events, stream heads, holds, notes and routing rows. Fictional checks cover both office scopes, current access after a move, review expiry, note changes, retained authority after delegation edits, accepted retries after later moves, replay and atomic rollback. Native route checks retain CSRF/private responses; browser checks cover confirmation, safe retry, literal text, keyboard access and narrow-screen reflow.

### Recover an office handoff

The handoff draft retains the exact receiving-office choice and reason through source/review failures and refused confirmations. **Refresh handoff source** checks current routing and available offices without submitting a decision. A failed read offers **Retry handoff source read** and, when there is an earlier draft, **Resume handoff draft**. An earlier receiving office that became the current owner or is no longer active/available remains identified; explicitly choose another eligible office before reviewing. Source checks cannot redirect a draft to another person.

**Review office handoff** displays the person, original and receiving offices, unchanged hold effects, private-note count and current individual follow-up. Every new review requires a new access acknowledgement. **Change handoff** preserves the draft. A refused or stale confirmation requires **Refresh handoff review**, a current-source check and a new review; the old proof cannot be submitted again as a new decision. These reads and draft actions create no note, routing change or academic decision.

Keep the decision reference shown during review. If the confirmation result is unknown, choose **Check recorded handoff** to verify that exact review without submitting it again. **Retry original request** sends the same protected proof and access acknowledgement. A missing receipt alone cannot establish that a pending request failed. Consent, competing actions and ordinary exits are locked while confirmation is pending. An accepted original handoff returns its own office comparison and decision reference even after another authorized handoff. It cannot move the hold back, append another reason or clear the later office's follow-up.

**Office handoff recorded.** identifies the original acknowledgement. **Current owning office** comes from a separate current read. Later routing is explicitly distinguished from that accepted result. If the current read fails, retrying it retains the acknowledgement and creates no additional confirmation. **Start another handoff** begins a blank draft from current routing. Closing the task clears its private state; this is not a saved draft or persistent recovery inbox. Denied/malformed replies clear private details, and delayed replies cannot restore a closed, revised or denied task.

After closing the drawer or tab, reopen the same hold and choose **Review hold history**. Enter the decision reference and choose **Find recorded handoff**. Only the original coordinator with current hold and handoff duties and access to the current owning office can recover this receipt. It shows the original offices and recording time, followed by the current owning office for the same hold. The lookup rechecks the protected receipt after its audit. A missing match can also mean the selected hold or account differs. Check those details before considering another handoff.

The [connected handoff recovery bundle](student-browser-qualification.md#hold-office-handoff-recovery-completion-bundle) qualifies genuine handoffs, changed work/notes, current duty and receiving-delegation loss, later routing, separately reasoned clearance and billed student registration. Moving or assigning work leaves the hold's registration effect intact. Institution-led retention, native database contention/replay and independent manual accessibility acceptance remain open.

### Individual follow-up

Office staff can use **Review hold → Follow-up & assignment** to choose a responsible colleague and an optional follow-up date in one drawer. Search by name, choose a colleague, then **Save follow-up**. **Assign to me** is available when the signed-in staff member is eligible. **Leave unassigned** removes only the colleague from the draft; **Clear follow-up** clears both fields. Changes take effect when saved. No extra permission, case queue or student-facing notification is created.

An assignee must have an enabled account, the independent hold-management permission and a current dated delegation to the owning active office. Assignments never grant access. If that delegation or permission is later revoked, the assignment stays visible to authorized office staff with an access-review warning, while the former assignee loses access through the existing scope checks. Administrative cross-office authority alone does not make someone an eligible assignee: add an actual office delegation if they need individual work assigned there.

The existing worklist adds **All office work**, **Assigned to me**, **Unassigned** and **Due today or earlier** filters. Assignment, due date, search and office scope are applied in SQL before the fifty-entry page bound. Dates use the institution calendar. Undated work is excluded by the due filter. Ended holds can still have unfinished follow-up; ending a hold does not erase operational work. Clear the date when the follow-up is finished. Colleague search scans twenty-five dated, enabled delegates per page, checks their permissions with bounded reads and returns only account IDs and names. A page can have no eligible results while a next page is available; full-name searches narrow the choices.

Saving shares the person/hold/office locks, verifies the existing hold history, checks current scope and assignee eligibility, and commits the operational fields and required metadata audit together. The office identity and revision prevent stale edits and saves after a handoff. An immediate repeat of the same accepted save makes no duplicate change; an older retry cannot overwrite later work. Browser interruptions retain the colleague/date draft for current-source comparison before another deliberate save. A handoff review now includes the current colleague/date, requires a fresh review if either changes, and clears both fields atomically with the accepted office change. Earlier hold decisions, notes and registration effects remain intact.

Apply `20261116000001_AddSisHoldFollowUp`. It adds nullable `assigned_user_id` and `follow_up_on`, a revision and two lookup indexes to **`sis_restriction_offices`**. Existing holds keep their office routing, with no invented individual assignment or follow-up date. This is audited operational CRUD, with no new event type, table, queue or replay requirement. SQLite preserves earlier routing and foreign keys without a table rebuild; definitions compile for the framework's five supported databases. Development validation applied the migration to the configured MariaDB database and verified unchanged preservation hashes for all 20 events, stream heads, holds, notes, original routing and the institution's office setup. Live acceptance on other database servers remains outstanding.

### Recover office follow-up and assignment

The editor retains the chosen colleague and optional date through failed reads, failed colleague searches and refused or unknown saves. **Compare current follow-up** reads current work without replacing the draft. If it changed, compare both choices, then choose **Use current source and keep my follow-up draft** or deliberately **Use current follow-up choice**. Neither action writes work. A changed owning office or actor clears the editor instead of redirecting the old draft; reopen it from the current hold.

Follow-up uses ordinary audited CRUD. The screen does not invent an original request receipt or automatically resend an uncertain save. If the current choice already matches the draft, adopting it leaves nothing to save. A genuinely received **Office follow-up saved.** acknowledgement applies to the submitted colleague/date. If its subsequent current read fails, **Retry follow-up read** reads only current work and retains that acknowledgement. A later different current choice is compared separately. Inputs, competing actions and ordinary exits remain locked while the save is in flight.

Colleague pages retain the exact accepted search, page and retry cursor. Their cursor identifies a delegation row, while displayed choice IDs identify user accounts; these are different identities. User IDs need not be sorted. Sparse or empty permission-filtered pages can still have a next page. Failed continuations keep the previous page and retry the same candidate; changing the search retires earlier replies. Reads are bounded to twenty-five delegates per page and fifty pages per search. Refine the search for larger offices. The selected colleague and date survive lookup recovery.

An ineligible assignee remains identified for explicit replacement or clearing; saving rechecks current office delegation, sign-in and hold-management duty. Lost authority clears private fields and retires older replies and detached input events. Local errors omit upstream diagnostics. Drafts stay in page memory, outside browser storage.

The [follow-up recovery completion bundle](student-browser-qualification.md#hold-follow-up-and-assignment-recovery-completion-bundle) connects actual office work with an existing billed enrollment and a real registration-blocking hold. Changing or clearing follow-up neither ends that hold nor changes notes, protected decisions, registration effects or student billing. A separate reasoned hold end date permits another billed registration, while the first registration's original receipt remains valid. Broader hold-task recovery, institutional retention, native-engine contention and manual acceptance remain separate gates.

## Retained prerequisite evidence

New registrations retain the current pursuit and exact supporting academic-record, award/enrollment and pursuit-applicability versions as protected `prerequisite_evidence` metadata on the existing acceptance event. The evidence contains only the required course identities and one verified passing record per course. It does not duplicate grade bodies, student profiles, reasons or raw historical events. Institutional and transfer work keep their different stream identities; an earlier untracked enrollment version remains explicitly zero. A recorded passing zero-credit course can satisfy a course prerequisite.

The command evaluates available verified work under its student lock, filters it to the current pursuit or explicitly approved reuse, then accepts the seat, credit, charge, evidence and required audit atomically. If several eligible records satisfy one prerequisite, it consistently selects the lowest credit ULID; source iteration order does not change the witness. This is a deterministic evidence choice, not a repeat-credit/GPA policy. Courses without prerequisites skip academic collection while retaining the actual empty requirement set and pursuit.

**Registration history** shows **Prerequisites at acceptance**, with required-course and supporting-record counts. It reads the retained acceptance decision, so a later grade correction, reuse revocation or program change does not rewrite why the student was registered. An accepted retry keeps its original result. Older acceptance events and observed earlier enrollments show **Supporting prerequisite references were not recorded**; the system never manufactures earlier evidence. These references are protected historical facts; ordinary browser/report responses expose only the curated status/counts.

For a requirement with a recorded grade minimum or credit-origin rule, staff see the original minimum, eligible origin, required course count and qualifying count. A registrar exception can permit registration with a shortfall. A zero grade-point minimum still requires passing coursework. Later rule changes do not alter these figures. Earlier decisions without these settings keep the evidence they recorded.

### Group registration review

**Register a group → Review selected group** now shows a **Prerequisites** column: verified for this pursuit, missing prerequisites, no course prerequisites, or an existing registration whose earlier eligibility is kept. Missing prerequisites disable confirmation in the browser and are also refused by the backend. **Change selection** preserves the selected students.

The reviewed context includes a fingerprint of each new registration's selected evidence. Grade or reuse decisions that change that support require a fresh review before confirming; a still-passing grade amendment changes its academic version and therefore also invalidates that pending review. Already-completed batch retries return their original receipt before checking current prerequisites. Review creates no academic decisions, charges or audit-result records.

All new students' preview checks share the existing 400-page/2,000-event academic replay allowance. Confirmation uses one allowance across its context verification and registration rechecks; it does not cache earlier request results or reset the allowance for each student. An oversized or inconsistent history stops the operation with a private records-office notice, without a partial batch. Current actor/permission are checked after the history reads and before returning or committing. Restricted registration-history pages also share a bounded replay allowance across their twenty entries.

This extends the existing acceptance event with explicitly optional historical evidence: earlier events remain valid with unknown references. It adds no event type, schema migration, parallel journal, permission or inferred attribution. The shared journal's operator verifier now resolves both directions of the `work_pursuit` stream mapping, including its protected receipts; the isolated debugger run confirmed the missing `WorkPursuit` aggregate mapping before the repair.

#### Inspect a saved batch registration

Staff can recover a confirmed batch with **Check batch receipt** or reopen it later with **Find a completed batch**. Both show a separate enrollment-history action for each saved student. When the original review is no longer open, the receipt numbers students in saved order rather than guessing their names from another roster. Opening one action reads only that student’s exact enrollment, and a failed read retries only that history. **Back to saved registration batch** restores focus to the same student’s button.

The same finder opens verified schedules and grouped drops. Choose the numbered section to open its enrollment history or original charge outcome. Returning to the receipt restores focus to the selected section. **Back to registration** returns to the previous group selection. Group receipts also support [directory privacy checks by numbered entry](student-directory-privacy.md#group-registration-and-graduation).

A completed batch lookup checks the submitting registrar and current registration duty again after reading the saved result. The reference must identify exactly one registration batch, schedule or grouped drop. If a lookup is interrupted, the reference remains available for retry. Losing access or receiving an inconsistent result clears the private lookup and return to the previous selection.

If the confirmation reply is interrupted, selection, credit editing and a fresh review stay locked while the outcome is unknown. **Check batch receipt** reads without submitting, and **Retry original batch** resends the same reviewed command. A missing receipt does not unlock the batch. A definitive refusal requires a new review, and revoked access clears the private group details.

A later drop appears in the affected enrollment’s history without changing the batch’s original created and kept counts. Neither checking a receipt nor opening a history registers anyone again or changes charges.

### Registration checks and next steps

Student self-service, individual staff entry and group registration now share **Registration checks** details. The current registration policy produces both enforcement errors and these explanations: student activity, prerequisite support, blocking restrictions, self-service dates, section self-service availability and the term course limit. A blocked check includes a practical next step. Missing prerequisite support no longer misleadingly suggests that an otherwise active student is inactive.

If the office clears a hold while a student’s review is open, choose **Refresh review** in the same dialog. Open registration checks stay open and show the refreshed result. The student still reviews the updated details and explicitly confirms before any charge or enrollment is recorded.

If the refresh is interrupted, the dialog keeps the selected credits and disables confirmation. Choose **Refresh review** again to load current eligibility, timetable and fees for the same selection. The checks reopen if they were open before the interruption.

For a schedule with several sections, **Refresh schedule review** retries an interrupted read using the same student, pursuit, sections and credit choices. **Revise selection** returns to the schedule draft. A fresh review must succeed before the dialog can offer confirmation.

Authorized staff registration marks the two self-service availability checks **Not applicable**, following the existing policy. Activity, prerequisite, applicable hold and course-limit checks still apply; this display grants no override permission. Section activity, seat availability, timetable and charge checks remain separate parts of the same review. Passing the six policy checks alone does not establish that registration can be confirmed.

The captured response excludes restriction codes, severity, reasons and source identities. **Registration checks** opens on demand without another database read or replay. Existing enrollment reviews return no invented current readiness checks; their original acceptance evidence and accepted retries remain intact. Policy explanations participate in the existing reviewed-context fingerprint and confirmation remains authoritative. No new policy setting, event type, journal, migration or live-data change is introduced. Validation includes 33 PHP tests, 11 JavaScript tests and a focused single-worker browser check with narrow-screen and automated accessibility checks. Broader manual accessibility review remains separate.

### See which prerequisite courses need attention

Individual staff registration, group registration and student self-service now share **Required courses** details. Each course shows **Verified completed coursework** or **Passing coursework not verified for this pursuit**. A missing result does not claim the student never took the course: earlier-pursuit work, unverified grades or other unavailable support may require registrar review. The existing course-prerequisite contract still requires every listed course.

The shared labels are identified as current catalog labels, not historical course titles. A bounded query loads at most 100 prerequisite identities once for the section; per-student responses contain only compact statuses in that same order. Grade values, supporting credit/source identities and protected evidence remain absent. Details render only when opened, using the already captured response, with no further academic replay or request. Existing registrations are not rechecked or given an invented current checklist.

Receiving-course corrections on transfer awards change current eligibility checks and invalidate pending registration reviews. They do not rewrite prerequisite evidence retained by an earlier accepted registration, and original accepted retries remain unchanged. Changed displayed catalog labels also require a fresh pending review. Preview and checklist inspection append no events, create no charges and change no academic facts. This extension requires no migration or new permission. Fictional validation passed 48 PHP tests and 10 JavaScript tests. A focused single-worker browser check also verified lazy checklist rendering, escaped labels, blocked partial-group submission, narrow-screen behavior and automated accessibility checks. Broader manual accessibility and institution-led acceptance remain separate work.

Full versioned prerequisite/co-requisite expressions, minimum-grade prerequisite policies and complete eligibility-policy publication remain separate roadmap work. The current prerequisite contract requires all listed courses.

## Accepted server decision order

A section's locked allocation boundary assigns a monotonically increasing **section decision sequence** to each accepted allocation/release. The event retains that sequence, previous accepted decision reference and used-seat count before/after the decision. The unique section/sequence projection index guards duplicate ordinals. A failed registration, interrupted rolled-back batch, repeated active registration or exact completed-drop retry does not consume another committed sequence.

This order records accepted committed server decisions under the section lock. It is not browser-click order, request arrival order, a denied-request log or a waitlist/fairness policy. A batch commits its section decisions together in its deterministic processing order. Its partial decisions never become visible after rollback.

The first sequence begins when instrumentation accepts its first real action for that section. Its used-seat count can include older untracked enrollments; their earlier order is unknown. No migration manufactures their registrations. A current-state enrollment is observed only when a real reviewed closure needs its baseline; the observation has the current actor/time and no invented original admission basis. Merely reading history or retrying an existing older active registration creates no baseline event.

The next decision checks the retained index head against its protected enrollment stream, verifies routing/index consistency and compares the last committed used-seat count with current active enrollments. Altered counts, missing routing or inconsistent decision indexes stop the operation. A reduced capacity can prevent another allocation while still permitting a release. Current capacity/fee/code edits do not rewrite values retained by an earlier accepted decision.

This design replays a short stream for the relevant enrollment and latest section decision, rather than replaying every student's enrollment history for each seat. Capacity/course-load reads use indexed SQL counts rather than materializing a section's rows in PHP. Full reconciliation still needs controlled replay: as with the shared journal itself, database-wide rollback or coordinated corruption requires the documented external anchors and operational controls, not an unsupported claim of complete tamper proofing.

## Storage, deployment and replay

Apply `20261109000005_CreateSisRegistrationHistory` before deploying this write path. It creates two reconstructible support projections:

- `sis_registration_streams`: enrollment/student/section/term routing and latest section sequence. Routing survives deletion of the current early-drop row.
- `sis_registration_decisions`: operation/enrollment/section/playhead pointers and unique section sequence, with no event bodies or academic/eligibility payloads.

All primary identities are ULIDs; the sequence is an ordering value. Neither table is another event store. The migration also adds retry-safe section/status and student/term/status indexes for capacity and course-load counts. There are no synthetic-event backfills or live-data conversions. Down migration refuses to discard retained routing/order. Older recorded event schemas, bytes and operation receipts are preserved.

The new version-1 contracts are `enrollment-was-established` and `enrollment-was-closed`. Establishment distinguishes genuine acceptance from an observation of earlier current-state facts. Closure retains the actual early/late outcome and reviewed grace/policy reference. Expected-version append, protected context, projection/index changes, academic events, charges/reversals, receipts and audit share the unit of work. New accepted academic-credit events use the enrollment as their correlation/causation reference; earlier event context remains unchanged. Existing framework financial events retain their earlier attribution limitations and their enrollment operation references.

Replay reconstructs enrollment routing, order indexes and current enrollment rows without evaluating today's rules, assigning another seat, charging again, sending messages or recreating removed early-drop rows. A staging check reconstructs a removed enrollment's routing/order while leaving its current row absent. Production rebuild/swap tooling is still outstanding; web requests never repair corrupt projections automatically. Enrollment-row timestamps retain their existing UTC second precision, while event context retains its supplied effective instant/timezone and the journal's recorded time. Sequence provides ordering without relying on timestamp precision.

## Verification and remaining boundaries

Fictional SQLite checks cover deterministic replay, registration/release/retake order, known versus observed history, retained capacity/fees, late-drop charge preservation, independent registrar history access, bounded paging, projection/index/count tamper rejection, atomic financial/audit failure and side-effect-free staged reconstruction. Two isolated PHP workers, each limited to 96 MB and a short timeout, verify competing final-seat requests and same-student retries against separate connections to one disposable database. Keys pass only through private process input; database artifacts are removed afterwards. This is runtime SQLite evidence, not live locking verification for every engine. All 97 SIS table definitions compile through the five installed schema compilers.

Provider/router checks exercise real dependency wiring, CSRF and private responses; browser checks cover restricted-history visibility, literal text escaping, paging, mobile reflow and automated accessibility scans. Live migrations require prior database inspection and bounded preservation checks; isolated compiler tests do not prove runtime locking on every engine.

[Refused registration confirmations](#refused-registration-history) are now retained; broader request-arrival logging, full immutable section/eligibility definitions, closed-enrollment replacement and student program/lifecycle/admissions conversions remain staged work. New [scores and attendance](academic-credit-history.md#scores-and-attendance-after-re-registration) follow the enrollment ID through an early drop and re-registration. Earlier marks without an enrollment reference require separate reconciliation. Operational rebuild coordination, retention/key lifecycle and external integrity anchors remain production acceptance work.

## Timetable checks before registration

Implemented 2026-11-17. Institution policy now chooses **Block confirmed overlaps** (the default) or **Warn and allow registration**. Open **Registration → Timetable policy** to configure it. Reading setup requires `sis:registration:manage`; changing it also requires the independent `sis:registration:policy` permission. The migration registers a protected system permission without automatically granting it to existing roles or users. An access administrator can grant that duty to the appropriate office. The setting uses revision-checked, audited CRUD; each accepted registration retains the mode and revision actually assessed.

The same **Timetable policy** editor also configures [faculty conflicts during meeting-plan publication](section-publication.md#faculty-conflicts-before-meeting-plan-publication), independently of student registration conflicts. It defaults to blocking faculty double-booking and uses the same revision-checked configuration and policy permission. Changing either setting requires a fresh unaccepted meeting-plan review; completed publications retain their original evidence.

Student self-registration, staff single registration and reviewed groups use the same command-side assessment. Staff select a section and choose **Review registration**; the student portal checks the selected student's timetable before enabling confirmation. Group review includes a **Timetable** column and the affected student's overlap details. Confirmed overlaps disable confirmation in blocking mode and are also rejected by the server. Warning mode shows them and permits confirmation. There is no staff-only bypass. Confirmation still checks the existing activity, holds, prerequisites, capacity, window, course limits and financial rules. A failure in a group leaves no partial registrations or charges.

The assessment uses the current published meeting plans, including synchronous online or hybrid meetings with no room. It compares exact UTC intervals across the student's other active enrollments, including different terms. A meeting ending exactly when another starts is allowed. Closed or removed enrollments do not participate. It reports the first overlapping interval per conflicting section, using the section code retained in that plan. The overlap is displayed with an explicit UTC offset; no private booking purposes, rosters or another student's schedule are included.

An unpublished plan is **not checked**, rather than proof of a clear timetable. It does not itself block registration. A deliberately published empty plan means no synchronous meetings were recorded and can be assessed as clear. Draft bookings and pending/cancelled working reservations do not silently change an existing academic publication; publish the revised plan to update the checked timetable. Existing owner timetable screens continue to show later published conflicts. A schedule published after registration can introduce an overlap; it does not automatically cancel enrollment, change academic history or reverse charges.

New `EnrollmentWasEstablished` events retain protected `schedule_evidence`: student/target identity, assessed policy, exact meeting-plan publication/version/fingerprint references, other active enrollment references and confirmed overlap intervals. The existing event payload schema stays intact and the evidence uses the one authoritative journal. Selected registrar history shows a curated acceptance-time summary. Later schedule or policy changes do not rewrite that summary. Earlier events remain **Timetable check not recorded**; existing accepted registration retries preserve their original result and never add another charge or perform a new acceptance decision.

The command owns the existing student/person/target-section locks and verifies the timetable again before completing its transaction. A changed reviewed group is rejected; changes made during confirmation roll back its enrollment, credit, charge, evidence and audit together. Other sections' publications are retained as the assessed source versions; these checks do not establish global ordering across every independent publication transaction or promise that an institution's schedule will never change afterward.

Reads are bounded to the selected student and target. One assessment accepts at most 999 other active enrollments, 256 distinct verified plan heads and 20,000 meeting occurrences; it reports at most 100 conflicting sections. An oversized assessment stops with an office-review message instead of reporting partial clearance. Empty/unpublished targets avoid unrelated plan reads, and one group invocation shares its verified heads. Final checks use a fresh invocation cache. This reads self-contained current head events without replaying every earlier publication; no institution-wide roster load, background synchronization or persistent browser cache is introduced. Broader inventory reconciliation and large-institution load acceptance remain separate work.

Apply `20261117000014_CreateSisRegistrationSchedulePolicy` before using this stage. It creates the single institutional setting row/table and independent permission; it converts no academic records, meeting plans or event history. Five supported SQL dialect compilers verify its table definition, with runtime integration checks in fictional SQLite. Fictional tests cover blocking/warnings, unchanged retries, cross-term and room-free meetings, touching boundaries, unpublished/empty plans, closed enrollments, mismatched known projections, private owner/staff reads, stale policy/group reviews, limits and coupled rollback. Actual-provider checks cover CSRF and policy authority; lightweight interface checks cover both staff/student confirmation and delayed responses. Browser visual/accessibility scenarios were not run in this resource-limited stage.


## Change sections during add/drop

Staff use **Students → Student record → Registration → Change section** on an active registration. Students use **Course registration → Your registered sections → Change section**. Both use the same searchable, twenty-row section picker and review. Choices are limited to other active sections of the same stable course and academic term. The picker shows current setup; review checks the exact selected publications, seats, eligibility, timetable and prices. It does not reserve a seat or save a change.

The original registration must be active, ungraded and still within the term's add/drop period on the current institutional date. A closed or already-registered target cannot be silently reopened or merged. Later changes need registrar review through the appropriate academic workflow; this action cannot remove a late-drop grade or erase its charges. The original section is excluded from the proposed timetable and term course count, while all other current registrations continue to count. Normal holds, activity, prerequisites, web-registration restrictions, course limits and seat checks still apply.

**Review section change** shows the original and replacement sections, registration checks, the original course-charge credit, replacement charges and their net account change. Reversal uses the actual retained section/registered-credit charges, including linked charge credits, rather than today's prices for the old section. Term-wide charges remain assessed once. The replacement uses its reviewed current prices and exact offering/course references. Balances, account identities and protected event payloads are not returned. A resulting account credit is not a cash refund.

The review compares the original enrollment’s verified registered academic credits with the proposed replacement quantity. An explicit selection must match the reviewed quantity. For example, changing from 1.5 to 4.5 credits can reverse a $150 course charge and add $450 under a $100 per-credit rate. Check any other fees in the separate charge breakdown.

New receipts retain both quantities at confirmation. A student or authorized registrar can recover them after a later drop. Missing original registration evidence stays unavailable. An older receipt without credit quantities still shows its saved charge outcome. Neither current award amounts nor current catalog defaults supply missing history.

**Confirm section change** executes the existing early-drop and registration commands in one transaction. It removes the original current enrollment and academic-credit projections, reverses the original course charges, and creates a separate replacement enrollment and credit. The original restricted history remains in the single protected journal, with the shared operation connecting the drop receipt and section-change receipt. New academic work retains its own publication and current pursuit references. The action uses the ordinary enrollment/release paths and makes no synchronous Moodle calls.

Student/person/section/course/term locks, expected versions, a shared history budget and actor/owner/channel-bound twenty-minute proof protect confirmation. Changed records or prices require another review. Final access, eligibility, publication, original-removal, replacement-credit, account, calendar and expiry checks run before completion; failures roll back the drop, replacement, money, history, receipts and required audit together. No schema change, new event table, separate seat-reservation mechanism or live-data conversion is introduced.

An interrupted confirmation can be retried with the same button and proof. If it was already accepted, the original receipt is returned even after expiry or a later drop of the replacement. A retry does not restore either registration or repeat charges. Refreshing a review creates a new pending operation; it is not a substitute for retrying a confirmation whose response is uncertain.

Fictional integration tests cover staff/owner entry, unchanged previews, stale/full/foreign/expired confirmations, late or graded sources, course/term boundaries, existing targets, source-versus-other timetable conflicts, course limits, original-price and linked-credit reversals, unchanged term fees, supported amount boundaries, later-drop retries and final-failure rollback. Actual-provider HTTP checks cover both entry points, CSRF, private/no-store output and original retries. Single-worker browser tests cover responsive layouts, automated accessibility checks, revision, blocked confirmation, interrupted-response retries and dismissed late responses. Competing live-database transactions, broad deployment/load testing and a registrar reinstatement workflow remain separate acceptance work.

### Prerequisite alternatives

The [course prerequisite editor](course-publication.md#prerequisite-choices) now defines required groups with alternatives. Registration reviews display each requirement’s **distinct-course count and optional grade-point minimum**, mark each group as met or needing attention, and count unsatisfied groups instead of treating every alternative as mandatory. The same response and presentation serve students, individual staff entry, grouped entry, schedule plans and section changes. Accepted evidence retains the selected grouping and verified pursuit-scoped coursework; original retries preserve it after later changes. Earlier all-required decisions keep their original representation. Grade floors now use retained per-course definitions. Co-requisites are implemented below; [nested counted prerequisite routes](course-publication.md#nested-prerequisite-routes) now share this same evaluator, readiness renderer and retained evidence. Other eligibility-policy inputs remain open.


## Drop several courses together

In **Students → Student record → Registration**, staff can choose **Drop selected courses**. Students use the same action in their portal registration screen. Search the selected student's active, ungraded registrations, with twenty-entry pages, and choose up to ten courses across pages. Posted academic grades require the registrar's grade/replacement workflow. Completed coursework is not selected or registered again by this action.

**Review selected drops** shows the student identity once and each course's effective date, term drop/add deadline, transcript effect, GPA treatment and charge treatment. Courses from different terms can have different outcomes: an early drop removes the current enrollment/credit and reverses its original course charge; a late drop retains the attempted course with the institution's selected grade and keeps its charge. No cash refund is issued, and separate institutional fees are unchanged.

**Confirm selected drops** applies the entire selection in one database transaction. Each course uses the existing authoritative drop, enrollment, academic-credit and original-charge reversal commands. Failure of any child or required audit rolls back every selected course's effects and the coordination receipt. Current owner/staff authority, canonical student/person links, section/course/term routing, the institutional date and review expiry are checked through completion. Individual drop writes now also recheck their trusted actor and current authority after their required audit.

The review is bound to the actor, selected student, section set, staff/owner channel, operation and displayed revision and expires after twenty minutes. Changed source records or policy require a new review. **Change selection** preserves choices; a late review response cannot replace a later selection. If confirmation is interrupted, retry the same confirmation or choose **Check saved drops**. An accepted retry returns the original counts and child references, even after expiry or later re-registration; it cannot drop a replacement enrollment or reverse its charge.

Choices and proofs remain in page memory, with no browser storage. Owner routes require the signed-in student owner, including when a staff account has general registration authority. Staff routes require registration-management permission. CSRF, private/no-store responses and debug suppression remain in the existing browser boundary. Reviews return the necessary identity and outcomes without raw credit rows, internal child revisions or historical narratives.

Selection and receipts reuse the bounded section-selection value object, shared review-proof helper and existing `sis_registration_batches` coordination storage. That support row holds minimal counts and child-operation references; each individual encrypted drop receipt and genuine academic/financial event remains in its existing storage. There is no new event-sourced aggregate, authoritative journal, table, migration or historical conversion. One shared academic history allowance covers selected enrollment verification, retained grading inputs and academic/enrollment writers; existing financial replay limits remain separate.

Fictional integration, actual-provider HTTP and single-worker browser checks cover owner/staff access, CSRF/privacy, mixed outcomes, original-price reversals, failed audits/authority/expiry, unchanged previews, accepted retries after replacement registrations, bounded search/paging, preserved selections, pending-response races and mobile accessibility. These checks do not replace multi-engine deployment/load acceptance.

This coordinated action now handles the linked drops described below. No dependent course is dropped without explicit selection and review.


## Co-requisites and linked drops

Course creators add required companion courses in the existing [entry-requirements editor](course-publication.md#co-requisites). Registration uses the definition selected for the section. Institutions configure both co-requisite settings alongside timetable settings in **Registration policy**, using the existing registration-policy permission:

- **Allow qualifying prior completion** is enabled by default. Known passing institutional or transfer work must belong to the current program pursuit or have explicit registrar-approved reuse. A completed lab satisfies the requirement without creating another lab registration or charge. Turn this setting off to require the companion in the same academic term.
- **Unsupported drops** are blocked by default. An institution may instead allow them with a warning. Accepted registrations retain their original required courses and prior-completion policy; the current drop setting determines whether a newly reviewed unsupported drop is blocked or warned.

Staff and students can register a lecture and lab together with **Plan registration**. Each new registration must have qualifying completed work, a verified current same-term registration, or a companion explicitly selected in that same atomic schedule. Mutual lecture/lab requirements are supported. Selecting a course as a companion does not satisfy a completed-course prerequisite. The review explains each course's basis and missing requirements without exposing restricted supporting record identifiers.

Planned support is only intent during review. Confirmation allocates the linked enrollment identities within the existing transaction, records coordinated references, and verifies that all promised registrations, academic records and pursuit assignments actually exist before completion. A failed section, changed policy, missing projection or final audit failure rolls back the entire schedule, including seats, credit, charges and receipts. Accepted retries return their original result without reassessing today's catalog or charging again.

A single-course drop explains when a companion would be left unsupported and blocks confirmation under the default policy. **Review linked drops** opens the shared selection. A blocked multi-course review offers **Include linked courses**; this adds them to the pending selection for another review, not to an automatic drop. Each course retains its own drop/add, transcript, grade and charge outcome. A warning-policy review clearly states that the institution permits proceeding without the companion.

Dependency checks use each dependent enrollment's accepted course relationships, not today's draft or publication. They verify the selected student's bounded active-registration inventory against protected history, including routing references that reveal a missing current enrollment. Verified alternatives can continue to support a requirement after another section is dropped. A same-term section replacement supplies explicit replacement intent and verifies the actual replacement before completion, so switching lab sections does not require dropping the lecture. Related hiatus closures pass their entire selected course set to the same drop writer; unsupported partial closures remain blocked. Once a final grade is recorded for a dependent course, that academic decision is preserved rather than treated as a continuing timetable obligation.

Acceptance retains the pursuit, term, exact required course identities, institutional policy revision and supporting academic/registration/pursuit versions or genuine coordinated enrollment references in encrypted enrollment-event metadata. Drop decisions retain bounded assessment evidence when there are dependencies to assess. Earlier decisions are not backfilled. Ordinary responses contain only readiness, necessary course labels, warnings, pending linked-section choices and opaque review revisions. No raw evidence is stored in browser storage or exposed through normal reporting.

Reads are shared only within one locked assessment phase. A fresh verification runs after the final coordinated write/audit; neither an earlier browser review nor a cached preview substitutes for it. The ten-section selection limit, hundred-active-registration dependency limit, shared replay allowance and retained-evidence size limit keep work bounded. Large cases require a focused registrar review instead of partial verification. Directory listings continue to use indexed current records without replaying every student's history.

Fictional integration and actual-provider HTTP checks cover staff/owner commands, mutual registrations, qualifying completion without duplicate charges, stricter same-term rules, explicit earlier-pursuit reuse, retained relationships after catalog edits, blocking/warning drops, atomic linked drops, lab replacements, stale policy reviews, final failure rollback, missing projections, ten-section plans, publication/cloning and private CSRF-protected routes. Single-worker browser checks cover authoring, retained selections, blocked linked-drop review, narrow-screen reflow and automated accessibility. These checks are not multi-engine load or competing-transaction acceptance.


## Section drop-policy overrides

In **Academic catalog → Sections**, open an offering and choose **Drop policy**. The same editor used for terms has two section choices:

- **Use term policy** is the default. It follows the term's current policy, including later publications; opening a section creates no policy event or copied definition.
- **Override for this section** requires an explicit section drop/add deadline, ordered late-drop grade periods and a reason. Use this for an intensive, summer session or other offering whose drop calendar differs. The override affects future drops for this section only. Teaching dates and registration-open dates remain separate settings.

Choose **Review policy**, check the deadline and grade periods, then **Publish policy**. Reviews expire after twenty minutes and belong to the reviewing staff account and exact section/term. **Revise** preserves entered dates, periods, source selection and reason. A delayed response cannot replace fields changed while the request was pending. The editor hides custom periods while following the term and supports keyboard operation and narrow-screen reflow.

To stop using an override, select **Use term policy**, supply a reason, and review/publish that decision. This preserves the old override rather than deleting its history. Following the term is an ongoing choice, so later term publications apply automatically. If the parent policy changes while an inheritance confirmation is pending, another review is required—even when its visible periods are identical.

Student, staff, multi-course and hiatus drop commands resolve the same applicable policy. Early drops remove current academic/enrollment projections and reverse the original course charge; late drops retain the attempt, institutional policy grade and charge. Sections in one drop plan may have different outcomes. Section changes check the source section's actual grace period, so a valid override can permit a change after the ordinary term deadline. Qualifying grades still resolve through the student's retained grading definition.

Changing or clearing an override never changes an already accepted drop, grade or charge. A pending drop must be reviewed again if its applicable publication changes. Genuine section publications use `SectionDropPolicyWasPublished` in a `section_drop_policy` stream identified by the section ULID; term publications keep their existing event/stream representation. Both use the current shared `DropPolicyPublication` model and the one protected event table. The framework and domain event-store ports resolve both scopes. No numbered policy model or historical event conversion is introduced.

The reconstructible `sis_section_drop_policies` projection retains the current publication, revision, calendar snapshot and periods. A known missing or changed projection blocks the command instead of silently falling back to the term. New academic drop events retain the selected section publication/version/hash; earlier four-field term references keep their exact meaning. Publication and projection writes, required audit, fresh source/authority checks and expiry validation commit atomically. Successful retries retain their original result after later publications, including after a return to inheritance.

Migration `20261120000001_CreateSisSectionDropPolicies` creates only this section-owned projection with ULID keys and a unique section reference. The inspected MariaDB database was upgraded without backfill or new events. Isolated SQLite tests cover the domain and HTTP paths; schema definitions compile for the five framework database dialects. The shared term-policy tests remain applicable. Browser checks cover the inherited/custom editor, preserved drafts, private CSRF requests, mobile reflow and automated accessibility. Competing live transactions and multi-engine deployment/load qualification remain separate acceptance work.

## Refused registration history

A reviewed individual or group registration confirmation that reaches final checks and is refused is recorded as a `RegistrationRequestWasDenied` event in a `registration_request` stream for that student and section, in the existing protected `sis_history_events` journal. The refusal records only a fixed reason code: an earlier waitlist request had priority, a timetable conflict, missing prerequisites, unconfirmed charges, or a refusal by the final activity, hold, course-limit, seat or billing checks. It stores no free text, other students' details or charges. Attributed context comes from the authorized command: the signed-in actor, the server clock and the original operation as correlation. Retrying the same refused operation records it once.

The refused registration's own transaction still rolls back completely; the denial is written afterwards in its own transaction and never consumes a section decision sequence, so the accepted seat order described below is unchanged. A stale or expired review, a changed revision, an authorization failure or an unverifiable request is not a denial and records nothing. Schedule plans (`commitPlan`) do not yet record refusals.

Students can read the reasons for their own refused requests at `/portal/api/students/{student}/sections/{section}/registration-denials/`; the portal course registration dialog shows the recorded reason beneath the form after a refusal, without moving focus. Staff with `sis:registration:manage` use `/sis/students/{student}/sections/{section}/registration-denials/`. Responses list the operation, reason code, translated explanation, whether staff confirmed it and the recorded time, newest first, and never include the recording actor. At most 200 refusals are retained per student and section; later refusals for that pair are not recorded. No earlier refusals are inferred from current rows.

## Registrar prerequisite exceptions

Use **Students → Student record → Programs → More → Prerequisite exceptions** to search for a section and review an approval, renewal or revocation. Staff need both `sis:registration:prerequisite-exception` and `sis:student:read`; general staff, faculty or registration permission does not grant this duty. Assign it explicitly through Roles & access. The migration creates the protected permission without granting it to roles or users.

An exception permits registration despite a prerequisite gap for **one student-program pursuit and one section**, bound to the section's term and exact published course definition. Enter a reason and choose an expiry date/time, then review and confirm. The picker labels your browser's time zone and sends an explicit UTC instant; confirmation shows the local time with its zone. The expiry must be in the future and no later than the term's end. Approval requires an active section/course, published course prerequisites and the student's current primary active pursuit. A program change preserves the old decision but does not carry permission into the new pursuit. Closed-pursuit history remains readable.

Students, staff, grouped registration and schedule plans consume the same approval. Readiness says **Prerequisite exception approved** and keeps missing academic requirements distinguishable from verified completed coursework. An exception awards no prerequisite grade, completion, GPA or earned credit. Holds, student activity, seats, timetable policy, co-requisites, registration availability, course limits and billing retain their normal checks. Students cannot author exceptions or read the registrar's private reasons.

Revoking or expiring an exception blocks its use for a new registration; it does not cancel an already accepted enrollment. Accepted registration history keeps the original approval reference and its exact scope. Retrying a completed confirmation returns its original result even after revocation, expiry or a program change. Pending reviews must be repeated after a changed approval. Fresh checks through final audit/confirmation roll back all coupled registration, credit, financial and receipt writes if the approval no longer applies.

At the recorded expiry instant, an unfinished registration confirmation is refused.
**Current exception** identifies an approval that no longer applies and shows its
recorded expiry. The original receipt still shows the accepted approval. After a
renewal, the student can open a fresh registration review.

A new section bound to a later course publication requires its own approval. The
original approval still applies to a pending registration on its original section
and course publication while the approval is current.

Approvals and revocations are genuine `PrerequisitePermissionWasRecorded` decisions in a `prerequisite_permission` stream in the existing protected `sis_history_events` journal. `sis_prerequisite_permissions` is a reconstructible scope/current-state projection with ULID identities and a unique pursuit/section key; it is not another event store. Selected maintenance uses bounded replay, expected versions, actor/instruction-bound twenty-minute proofs, original receipts and ordered student/section/course locks. Runtime eligibility compares the projection to its authenticated current head. Missing approvals grant nothing; inconsistent known history blocks the operation. The history screen returns paged decisions, effective time and protected reason, without exposing raw streams through ordinary reporting.

Migration `20261120000013_CreateSisPrerequisitePermissions` adds this projection and independent permission only. It infers no earlier decisions and rewrites no events. The configured `nomadicjosh_sis` MariaDB database was upgraded from migration 12 to 13 with all 20 existing events and event/stream/operation checksums unchanged; the new projection is empty and role/user grants remain 16/0. Fictional SQLite integration, actual-provider HTTP/CSRF checks and a single-worker mobile accessibility/browser check cover the connected flow. Schema definitions compile for the five framework dialects; live multi-engine transaction/load qualification remains open. Course equivalence and broader institutional override policy remain separate roadmap work.


## Registration guide

The shared [captured-review guides](workspace-guides.md) explain next steps from the current response and focus existing details without fetching records or changing decisions. Refresh the review after records change.

## Per-section waitlists

Every section has its own **Allow waitlisting for this section** setting, disabled by default. Under **Academic catalog → Sections → selected section → Waitlist policy**, authorized staff review a reasoned change and confirm it within twenty minutes. The institution selects that section's active-request limit (one through one hundred; initial suggested limit fifty) and explicitly accepts **first accepted, first served** ordering with **oldest request may register** allocation. This policy is a retained operational registration decision; it does not edit the course or rewrite an earlier section publication. Enabling one section never enables another. Disabling new requests or reducing the limit preserves existing places and their priority.

Students use **Course registration → full section → Waitlist options**, select their student record and review/confirm joining. **Your waitlist requests** shows their own waiting places and completed outcomes, with ten-request pages. A waiting student may review and confirm withdrawal; joining again creates a new request at the back. Joining records interest only: no enrollment, credit, charge, reserved seat, prerequisite waiver or eligibility guarantee results. An active student, active section/course and no current or closed enrollment are required. Owner requests also require student self-registration and an open registration window. Joining is available when the section is full or has an existing queue, within its limit. Staff retain the existing registration-window override; no browser flag supplies staff authority.

**Waitlist options** checks student activity and enrollment for the selected section. It explains when the student is inactive, already enrolled, or has an earlier enrollment that requires registrar review. Refresh after the record changes. An accepted request keeps its place and can still be withdrawn. A new registration after reactivation uses the ordinary eligibility and fee review.

When a standard registration review finds a full section or an earlier waiting request, **Waitlist options** can open the queue for the same student and section. It checks availability again and carries the reviewed credit choice if the section allows variable credits. Joining still requires the separate waitlist review and confirmation.

**Back to registration review** returns to the same section and checks eligibility, timetable, fees and priority again using the retained student, pursuit and credit selection. The accepted waitlist request remains in place.

A blocked schedule review also offers **Waitlist options** beside the affected section. **Back to schedule review** refreshes the original student, pursuit, selected sections and credit choices. The waitlist confirmation leaves the section in the draft. To register the remaining classes separately, choose **Revise selection**, remove the blocked section, then review and confirm the remaining schedule. The accepted waitlist place stays available in **Your waitlist requests**.

If another request takes the last waitlist place during confirmation, choose
**Review waitlist change again** to read current capacity. The full queue hides
the join and credit controls. **Refresh waitlist** restores the unfinished
credit choice when a place becomes available so the student can review again.

A section queue displays twenty active requests per page in accepted order, with explicitly current names and institutional IDs. **Review removal** requires a reason and binds the selected request identity, so an old row cannot remove a replacement request. The removal reason remains restricted; students receive their own outcome without private reasons, other students' identities or raw journal data. Queue access and staff interest changes require both `sis:registration:waitlist` and `sis:registration:manage`. Policy setup requires `sis:registration:policy` and registration management. The new protected duty receives no automatic role or user grants. Assigned teaching access alone does not grant queue or policy access.

When a seat is available, the oldest waiting student or authorized registrar opens the **existing eligibility-and-fee registration review**. Holds, prerequisite/co-requisite rules, meeting conflicts, current publications, window rules, capacity and charges are all checked normally. A blocked oldest request keeps its place until withdrawn or removed through reasoned review. Under the default allocation the system never skips it; under [timed seat offers](#expiring-waitlist-seat-offers) an ineligible request is passed over for the current offer but keeps its place. Individual, grouped, schedule-plan and section-change registration all use the same seat guard. Later requests and nonqueued students cannot take an available seat ahead of the queue, including after new joining is disabled. Individual registration remains sequential. Staff can also [review consecutive oldest requests together](#register-several-oldest-requests-together) through the shared group workflow; it processes actual seat decisions in accepted FIFO order. The enrollment, authoritative academic credit, financial charge, completed waitlist request, accepted histories, receipt and required audit commit or roll back together. Retrying an accepted registration cannot register or charge again, including after a later drop.

**Waitlist options** explains whether all seats are taken, an earlier request
has priority, or the course, section or registration window prevents
self-service. **Refresh waitlist** updates that guidance. An existing request
keeps its place and remains withdrawable when the window closes or its
publication cannot be verified. An available seat still requires the normal
registration and fee review.

Queue priority follows the protected section stream's accepted sequence under the existing section lock. Browser timestamps, preview ULIDs and preview order establish no priority. Two join reviews can coexist; whichever confirmation is durably accepted first receives the earlier place. Every confirmation rechecks capacity, current policy and source eligibility. Withdrawals/removals pin the exact request; policy changes pin the reviewed section stream version. Actor-bound protected proofs expire after twenty minutes. An original accepted retry returns its original receipt after expiry or subsequent resolution under current authorization; it never reopens a request. Unaccepted stale or expired reviews require another review. Browser drafts/proofs use no local or session storage.

`section_waitlist` uses typed `WaitlistPolicyWasSet` and `WaitlistPlaceWasChanged` events in the **existing `sis_history_events` journal**. Attributed command context retains effective/recorded dates, reasons and operation identities. The registered outcome references the genuine enrollment even if an early drop later removes its current projection. `sis_waitlist_state` is an encrypted, reconstructible current-policy/active-place projection; `sis_waitlist_entries` is a minimized indexed discovery projection. Both are checked against protected history for selected decisions. They are not additional event journals. Missing/damaged/current-read disagreement fails closed. No earlier requests or priorities are inferred from enrollment rows.

Execution is deliberately bounded: one hundred active places per section, two thousand accepted stream events, no new join once the stream reaches 1,800 events and no policy change once it reaches 1,900. Reserved space permits resolution of existing places: each waiting request keeps room for two more events (an offer and its expiry, registration or withdrawal), plus one for a lottery not yet drawn. A new request is accepted only if that room still fits after it, and a policy change is refused with **The rest of this waitlist's history is reserved for resolving its waiting requests** when it would cut into the room the waiting requests need. Change the policy again after some requests are registered, withdrawn or expired. Selected queue commands share a 6,000-event, four-MiB, five-second cooperative replay allowance; grouped/schedule context uses the existing stricter shared academic-history budget and verifies a section once per group. Owner discovery shares its allowance across the page. Exhausted verification saves no partial decision. Larger/long-lived queues need separately qualified checkpoint/archive/rebuild support. [Reviewed individual bypasses](#review-a-waitlist-priority-bypass) and [private outcome updates](#private-waitlist-outcome-updates) are implemented below. [Expiring seat offers and held seats](#expiring-waitlist-seat-offers) are implemented below as an opt-in section policy. [Ranked priority groups and lotteries](#ranked-waitlist-priority-groups-and-lotteries) are implemented below as an opt-in section ordering. Live multi-engine contention, large-institution load and institutional retention/disposition acceptance remain separate deployment gates.

At the new-request history limit, **Waitlist options** explains that the queue
is closed to new requests even when its active count is below the configured
maximum. Students with accepted places can still withdraw or proceed through
the normal registration review when their place reaches the front and a seat
is available.

Staff API roots are `/sis/sections/{id}/waitlist/` and its `policy/` resource; mutations use `review/` and `confirm/`, and student-specific staff context uses `context/`. Owner reads use `/portal/api/waitlists/{student}/` and `sections/{id}/`, with reviewed mutations beneath the latter. Selected-request review requires explicit `entry_id` (null for joining, the exact active request for withdrawal/removal). Every owner route checks the canonical person/account link, even for privileged users. Browser mutations retain framework CSRF; responses are private/no-store with debug collection suppressed.

Owner request recovery is described under [Recover owned waitlist requests and decisions](#recover-owned-waitlist-requests-and-decisions). Staff queue, policy and removal recovery uses the bounded private workflow below. Both distinguish an uncertain original confirmation from a definite refusal and preserve current authority, framework CSRF and existing protected history.

### View a specific waitlist request

In **Your waitlist requests**, use the acceptance date to distinguish requests for the same section. Choose **View request details** beside a waiting, withdrawn, removed, or completed request. The view shows when that exact request was accepted, its current place while waiting, and when an outcome was recorded. Course and section labels reflect current names. A request marked **Completed by registration** records the earlier allocation, not proof that the student is still enrolled. Choose **View resulting enrollment** for its current status.

The original acceptance time and outcome come from verified protected events, not from browser time or the current enrollment. The owner sees no staff reasons, bypass evidence, other students' details, or raw events. Joining again creates a distinct request. If an active request has been withdrawn, removed, or completed by the time you open its options, the old request cannot redirect you to the replacement or withdraw it.

**Review registration and fees** from an active waitlist keeps the selected student and request. If a fresh review finds that the active request changed or ended, this action offers no registration confirmation. Reopen the request to see its current status and options. A queue change after review still requires fresh confirmation against the current queue. Staff opening **Review registration for oldest request** keep the same student, section and request through their normal review. If the request changes, refresh or return to the waitlist before proceeding.

**Retry waitlist request read** requests the same record. **Back to your waitlist requests** rereads the originating page and focuses the selected request if present. **Start from newest waitlist requests** starts a fresh first page. Denied or mismatched responses clear private content, and a late response cannot reopen the detail. The read-only owner endpoint is `GET /portal/api/waitlists/{student}/requests/{id}/`. These reads do not change priority, notices, enrollment, charges, or historical facts.

### Recover a waitlist change from a student record

Staff can open **Register for a section** or **Plan registration** and choose
**Waitlist options** for a blocked section. A waitlist join or withdrawal shows
a reference before confirmation. If the reply is lost, choose **Check saved
waitlist change** to read the original result without sending another decision.

After closing the tab, open the student and choose **Find a saved waitlist change**.
Only the original actor with current student read, registration management and
waitlist duties can retrieve the confirmation for this student. **View current
waitlist** reads the latest state separately. Look up a staff removal on the
section queue. A student can still view their own requests, while an office
confirmation remains with the actor who recorded it.

**Back to schedule review** rechecks both the waitlisted section and the rest of
the plan. Choose **Revise selection** to remove the waitlisted section. Other
sections retain their individual credit choices for a fresh review. Unfinished
quantities outside the allowed increments stay editable and cannot be confirmed
until corrected and reviewed. Removing a section clears its draft quantity.
For a section with selectable credits and an existing request, **Use waitlist credits** restores the quantity recorded on that request when it fits the section’s credit range and increment. It returns focus to the credit field. Refresh the review to check fees before confirming. The button changes only this draft field. It leaves the queue position, other section choices and account unchanged.

Changing the student or pursuit clears the student's draft credit choices.
No draft is stored in browser storage.

### Recover staff waitlist decisions and reads

**Check directory privacy** opens the [selected student’s current notice](student-directory-privacy.md#waitlists) for authorized staff. **Back to queue** checks the current entries again. **Back to bypass history** returns to the original page of recorded decisions.

**Section waitlist** now retries a failed initial or later accepted-position page with **Retry waitlist page**. The failed page clears its old rows and actions; **Previous waitlist page** restores the prior cursor. **Refresh waitlist** starts a current first page. Returns from removal, registration, allocation, bypass and restricted support checks reread the originating queue page and focus the selected request when it is still present. Source section, unique request/student identities, ordered positions/ranks, counts, policy and next cursor are validated before controls appear. **Bypass decision history** has its own **Retry bypass history page**; older/newer pages retain the original upper position, and **Refresh bypass history** starts a new boundary. Both readers stop at fifty manual pages and offer an explicit fresh read. They never fetch an entire live queue automatically.

A queue page identifies the requested acceptance position and the number of still-active requests up to that position. If earlier students leave, the next page keeps the accepted order and shows the new ranks. The same cursor works even when the request at that position was withdrawn. The bypass history must match the selected section, requested position and original upper boundary. A mismatched response clears private details.

Staff queue and bypass history reads check the protected source after the access audit, including the extra record that determines whether another page is available. Saved bypass and policy receipts also verify the source again after audit. If verification fails, the read rolls back and leaves the original waitlist order and registration decisions intact.

**Waitlist policy** uses **Retry section policy** after a failed context read. **Reload section policy** retains the enabled choice, raw limit draft (including an unfinished empty value) and reason. **Review waitlist policy** and **Refresh policy review** recheck current context before requesting the reasoned proposal; an obsolete dependent read cannot start another proposal. The comparison shows the actual current and proposed policies, existing request count, reason and expiry. **Revise policy** preserves the draft. Reaching the existing bounded policy-history allowance offers registrar guidance while preserving resolution of earlier requests; it does not manufacture a new stream or discard history.

**Review removal** binds the selected student and exact accepted request, with the normalized institutional reason and any genuinely recorded credit choice. **Revise reason** restores that evidence, and **Refresh removal review** retries the same selected request. **Confirm waitlist change** closes only that request. An original accepted removal cannot close a later rejoin or replace its new priority. Completion explains the original result separately from **View current waitlist**. Policy completion likewise separates the original decision from the current settings obtained by **View policy**.

An uncertain policy/removal confirmation offers **Retry original request** with the exact original command and proof. Ordinary dismissal, navigation, promoted returns, refresh and revision cannot replace it while unresolved. Definite refusals disable that confirmation and require deliberate fresh comparison. Accepted replies must match the original operation/action/request and supported queue position; policy results must advance the reviewed position exactly once. Temporary errors use translated local guidance. Current 403/404 refusals or malformed/mismatched private sources/results clear the task, while 401 follows the existing sign-in redirect. Review refresh/return controls also retain their original generation; reattaching an older action cannot replace a newer comparison. Hidden, detached, replaced and exited work suppresses late replies and retained actions. Forced exit does not reverse an accepted server decision. Drafts, positions and proofs stay out of browser storage.

The [connected staff waitlist evidence](student-browser-qualification.md#staff-waitlist-queue-policy-and-removal-recovery-completion-bundle) qualifies a lost accepted policy reply followed by a genuine later policy and owner request, and a lost accepted removal followed by a competing request's retained priority and an owner's genuine rejoin. Exact original recovery preserves the complete later protected fingerprint. A held accepted queue read cannot refill a newer view cleared after real queue-duty revocation, and a subsequently revoked removal is genuinely refused without changing the request. Existing FIFO/bypass registration and later-withdrawal journeys remain qualified. Existing protected writers, APIs, receipts, publications, grants, schema and journal are unchanged. Wider priority/offer rules, long-lived/native queue scale, institution-approved retention and independent institutional/manual acceptance remain open; Pell remains separate.

For a reviewed removal, keep the **Waitlist removal reference** shown before confirmation. If the reply is interrupted, **Check saved waitlist removal** reads the original result without sending another removal. If the receipt is missing, the exact retry stays available. After leaving the drawer, use **Find saved waitlist removal** in that section’s queue. The receipt is limited to the submitting registrar with current waitlist and registration-management duties. It identifies the original removed request without revealing the reason or acting on a later rejoin. **View current waitlist** separately reloads the live queue.

### Find the original section waitlist policy decision

Keep the **Waitlist policy decision reference** shown in the review. After an interrupted confirmation, choose **Check saved waitlist policy**. The read returns only the original policy settings, accepted position and recorded time. A missing receipt leaves the exact confirmation guarded. **Retry original request** still resends only that original reviewed command.

To reopen an earlier decision, go to the same section's **Waitlist policy** and choose **Find a saved waitlist policy decision**. This lookup remains available if the current settings fail to load. Only the registrar who submitted the decision and still has both policy and registration-management duties can retrieve it. The receipt omits the reason and review proof. **View policy** reads current settings separately and restores any unfinished draft. Neither lookup nor return changes policy, priority, enrollment or charges. See the [connected qualification](student-browser-qualification.md#saved-section-waitlist-policy-recovery).

### Check a waitlist request's history

Authorized support staff can choose **Check waitlist request history** beside a request in **Section waitlist**, then deliberately choose **Run history check**. The shared drawer compares the retained request with protected queue history and its current projection. It displays a minimized result and restricted previous check receipts. It changes no request, seat, enrollment, charge or personal notification. A prior receipt describes that observation, not a guarantee about the current queue.

This action requires all of `sis:history:verify`, `sis:audit:read`, `sis:student:read`, `sis:registration:waitlist` and `sis:registration:manage`; queue access alone grants no support authority. Browser work uses a fixed 200-event allowance. A changed, limited or unverified result needs a separate authorized review. **Back to record** rereads the originating queue page; losing access clears private results and pending responses cannot reopen the check. Nothing is saved in browser storage.

The [operator's selected request check](event-history-foundation.md#selected-waitlist-request-checks) also handles retained cancelled, removed and registered requests through the same protected reader. The check does not certify academic/financial consequences, registration eligibility, notification delivery, complete archives or restore readiness. No new report, grant, business journal or schema is added.

### Register several oldest requests together

Open **Academic catalog → Sections → a section → Section waitlist**. On the first queue page, staff with both queue/student-read access and registration authority see **Register oldest waiting requests** when seats are available. Enter **Number of oldest requests**, then choose **Review oldest requests together**. This launcher selects consecutive requests from the start of that displayed queue, up to twenty requests and the available seats. It does not select an entire queue automatically, reserve seats or skip a blocked student.

The existing **Register a group** screen opens with the section and students selected. Review the selection, then each student's eligibility, prerequisite/co-requisite results, timetable and fees. **Change selection** retains the draft; **Back to waitlist** returns from selection, review or the completed receipt to a fresh queue read. The shared group API supports at most twenty-five explicit students, including selections handed off through other authorized workflows. The queue launcher uses its existing twenty-row page; it makes no unbounded request for all student identities. New requests may be disabled while older accepted places are allocated.

Every earlier active request must be included before a later request can register in the same group. For example, selecting places 1 and 2 is valid; selecting 1 and 3 while place 2 remains unselected is blocked. A hold or another eligibility failure on place 1 blocks the whole group. Resolve that student's eligibility or use the existing separately authorized, reasoned removal/bypass workflow. This action creates no bypass approval. A group can contain an unqueued student only after every remaining queued student is selected and registered first, and only if enough seats remain. The self-service channel still permits one owner student, whose individual request must be oldest.

Current selected students remain in canonical identity order for proof hashing and locks. The coordinator executes actual registrations in **accepted queue order**, followed by unqueued students; it calls the same individual seat guard each time. Each preceding registration completes its queue request before the next claim. The current queue version and selected predecessor explanations participate in the reviewed source fingerprint. Changed queue decisions invalidate an unaccepted review, even when a policy is changed and restored to identical values. The claimed waiting request must still reference the student's canonical person.

Queue claims and completion checks share a single write-phase allowance of 550 pages, 9,000 events, eight MiB and five seconds for the entire group. Each accepted place still receives its own claim and completion checks. Individual queue commands keep their existing allowance. The shared academic review and confirmation limits remain separate. If a long queue history reaches the allowance, review a smaller consecutive group. A refused group leaves no partial allocation.

At completion the coordinator verifies the expected queue advancement, current source/eligibility checks and authority. A shortage, stale review, new hold, source change, lost permission or required-audit failure rolls back all selected enrollments, authoritative academic credits, charges, queue transitions, private outcome notifications and the coordinator receipt. No partial group survives. **Refresh review** keeps the explicit student selection; after lost authority, private group details and confirmation controls are cleared. Responses from an abandoned group cannot replace a subsequently reopened queue.

Successful results use the existing actor-bound group receipt and ordinary FIFO registration/waitlist events in the same journal. Each genuinely completed waiting request produces its normal private owner update. Original accepted retries after expiry, later drops or personal notification deletion return their original result; they do not enroll, charge or recreate notices again. New group requests/decisions remain subject to current policy. No schema migration, new permission/grant, event type, additional journal, report, external delivery or background worker is introduced.

This bounded workflow is qualified with fictional SQLite transactions, a twenty-five-student case, actual provider/CSRF/private HTTP routes and browser accessibility/return/privacy checks. The [selected PostgreSQL recovery checks](native-workflow-qualification.md#coordinated-waitlist-recovery) also qualify a five-student interrupted/lost-reply group, duplicate/overlapping two/three-student groups and individual/reviewed-bypass competition with observed SQL lock waits. Original receipts preserve later drops, personal notice deletion and replacement registration. The native 25-student registration case is separate from this FIFO queue workflow; larger/long-lived native queues, native qualification of seat offers/holds and lotteries, and institutional retention remain open. Adjacent browser review also corrects drawer feedback placement: notifications reserve a bounded footer instead of covering the next action, while normal toast reading/dismissal and keyboard focus remain available.

### Private waitlist outcome updates

Implemented November 23, 2026. New accepted **registration from a waitlist** and **staff removal of a waitlist request** create a private operational update for the student's linked account. The notice commits in the same transaction as the queue outcome, enrollment/credit/charge when applicable, receipt and required audit. Failed commands create none. Joining, owner withdrawal, policy changes, previews and old accepted retries create none, except that declining or losing a [timed seat offer](#expiring-waitlist-seat-offers) replaces that request's offer notice with its outcome. Earlier requests are not backfilled. An older unlinked person has no recipient until the identity/account workflow is resolved.

Open the header bell in the student portal or staff workspace and find the waitlist outcome in [the combined account list](account-notifications.md). Staff see only their own person-linked notices, independently of queue-management duties. Use **Older notifications**, **Previous notifications** and **Refresh notifications**. Read notices stay listed until deleted. Items identify the outcome with explicitly current course/section/term labels; **View waitlist outcome** opens the exact accepted request. It does not load the full registration workspace or select a later request for the same section. The saved link remains usable after the notice is deleted, subject to current ownership. A removed request offers no actions on a replacement. For current registration or to act on an active request, use **Back to registration**. No removal/bypass reason, other student's identity, charge detail or protected journal payload is exposed. An outcome notice is not a promise that a later-dropped registration is still active.

**Delete notification** physically removes its database row, including read metadata. It stays deleted after reopening, reloading and retrying the original accepted registration/removal. There is no notification archive, tombstone, second event journal or retained notification body. Deletion preserves the actual waitlist, enrollment, academic and financial histories. Required administrative audit stores only the actor, action and notice reference; repeated deletion does not duplicate that audit. Notifications pinned to an earlier account are not transferred to a new account when a person is relinked.

From a completed request in **Your waitlist requests** or from a saved waitlist outcome, **View resulting enrollment** opens the current status of the exact enrollment created by that request. It still works after an early drop removes the current registration row. The private request detail returns the enrollment reference only for a verified registration decision, not in the request list or for a request that did not result in registration. The enrollment status is separately checked for current ownership. Returning from the status in the dialog rereads the same request and focuses **View resulting enrollment**. From there, return to the selected row on its original page. On the standalone saved outcome page, the same link opens the status in place, with **Back to waitlist request** restoring the exact outcome and link focus. Opening the link in a new tab still opens the standalone enrollment status. A late status reply cannot replace the waitlist request after returning.

From the resulting enrollment’s status page, **View original waitlist request** returns to the
verified request that supplied the seat. From the registration dialog, the same action opens
that request in a new tab. The link follows the original enrollment even after an early drop
or a staff-authorized priority bypass. The shortcut appears only when the saved queue decision
matches the selected enrollment.


From a verified saved outcome, **Back to your waitlist requests** opens the owner's history and focuses the exact request when it is listed. If it is older than the first page, **Open the saved waitlist request** reads that exact outcome without paging. **Next request page** remains available for manual browsing. A failed direct read retries only that request, and returning to the list restores focus to the shortcut. A failed or denied outcome read offers a plain return to registration, and a later request for the same section is never selected in place of the original.

The owner API is `GET /portal/api/registration-updates/`, with `include_read=1` and the returned `after_at`/`after` cursor when needed. Read/delete use `POST /portal/api/registration-updates/{id}/read/` and `.../delete/`, the displayed `revision`, framework CSRF and the existing typed form envelope. Ownership comes from the authenticated canonical person/account. Writes lock the person and notice, audit atomically and recheck ownership. Read confirmation verifies bounded protected waitlist evidence and returns the selected request reference only for that owner and revision; ordinary listing/deletion never expose or create history. New notices use `sis_registration_updates` (migration `20261123000009`), not the authoritative event store. Saving a notification preference creates no business event.

Opening, paging, marking read and deleting are silent. An explicit refresh can announce a newly observed update through the existing optional sound; there is no polling, email, push or new delivery worker. Closing rejects delayed responses, denial clears private contents and no notification data enters browser storage. Large/long-lived queue recovery and further automatic domain triggers remain separate work.

### Expiring waitlist seat offers

Implemented December 23, 2026. A section's waitlist policy chooses one of two seat allocations:

- **Oldest request may register** (default, and the meaning of every policy recorded earlier). The oldest active request registers when a seat is available, as described above.
- **Offer open seats with a deadline** (`timed_offer`). Each open seat is offered to the next eligible request and held for that student until the offer deadline. The offer window is part of the reviewed, versioned section policy: either **Use term offer windows** (`"offer_window": "term"`, the term's [published seat offer windows](#term-waitlist-seat-offer-windows) at offer time) or **Set hours for this section** (1–336 hours, suggested 48). Changing it is an ordinary policy decision that keeps the earlier policy in history and does not change offers already issued. Policies recorded before term windows existed keep their explicit hours and exact stored form.

To turn offers on, open **Section waitlist → Waitlist policy**, choose **Offer open seats with a deadline**, choose **Use term offer windows** or **Set hours for this section** (with the **Seat offer window (hours)**), add a reason, then review and confirm. The editor shows the window an offer issued now would receive and its source. Existing queues keep their order and begin using offers from then on; nothing is backfilled or reinterpreted.

**Deadlines never outlive registration.** Whatever the window, an offer's deadline is the earlier of its window's end and the close of the term's registration window (the self-service window students accept offers through). When less than an hour of registration would remain, or the term has no registration window, no offer is issued; the seat follows the normal waitlist rules and the run counts it as **skipped as registration closes**. A section that uses term windows while its term has none published issues no offers, and its policy editor says so.

**When offers are issued.** The scheduled job `sis:waitlists:offers --apply --limit=100` runs every minute (see below). A student's withdrawal or a registrar's removal passes the seat on in the same decision. Staff with both the waitlist and registration duties can choose **Send due seat offers now** on the queue. Drops are picked up by the next scheduled run.

**Who is offered a seat.** Active requests are considered in accepted order. Free seats are capacity minus current enrollment minus seats already held by open offers. Before offering, the system previews eligibility without recording anything: the student is active, their activity and program histories verify, they are not already enrolled in the section and no registration-blocking hold applies. Checks continue down the whole queue (up to its hundred-request maximum) until every open seat is offered, so ineligible requests at the front never keep a seat from an eligible request further back. Checks run only while a seat is open. An ineligible request is passed over for this offer and keeps its place; it is considered again on the next run. The full registration checks (prerequisites, conflicts, window, load, charges) still happen when the student accepts.

**Holding the seat.** Each open offer holds exactly one seat. Only the offered student can register into it; other waiting requests, including the oldest, and students who are not waiting cannot take it. Open seats beyond those held stay available: the earliest active request without an offer may register into one through the normal review, and once no request without an offer is waiting, any student may. For example, with three open seats and two open offers, one seat remains available. Seat counts are checked under the section lock at confirmation, so a held seat is never taken twice. When every open seat is held, others see **Every open seat is held for a student with an active seat offer**. A staff priority bypass remains a separate, reviewed override and is recorded as before. No event format changes: replay accepts a registration by the earliest request without an offer, which includes every earlier accepted history.

**Accept.** The student opens **Waitlist options**. The offer shows **Register by** with the deadline in the institution's time zone, named; a deadline at exactly midnight there reads **Register by the end of Aug 30, 2026 (midnight Pacific Daylight Time)**. When the student's device is set to another time zone, the same moment is added in their own time, for example **(Aug 31, 2026, 4:00 PM Japan Standard Time your time)**. The offer then shows **Accept seat offer: review registration and fees**. This is the normal registration review and confirmation. It consumes the held seat and closes the request as registered.

**Decline.** **Decline seat offer** is the owner's reviewed withdrawal. It closes the request, keeps its history and offers the seat to the next eligible request in the same transaction.

**Expiry.** Once the deadline passes, the offer no longer holds the seat and registration through it is refused immediately; reads never write. The next scheduled run (or the next withdrawal, removal or **Send due seat offers now**) records the expiry, closes the request with the status **Seat offer expired**, and offers the seat to the next eligible request. Rerunning never records an expiry or an offer twice.

**Notifications.** The student receives a private registration update when a seat is offered, and that same notice is replaced by the outcome when the offer is accepted (registered), declined (**Waitlist seat offer declined**) or expires. Each request has one notice, which becomes unread again when its outcome changes. A queued email job references only the notice id and revision, never the course, deadline or any other content. A notice stays pinned to its original account.

**Staff queue.** Each offered request shows **Seat offered until** its deadline in the institution's time zone, or that the deadline has passed. **Review registration for offered seat** opens the normal registration review for that student. The summary shows how many open seats are held.

**History.** Offers and expiries are `WaitlistOfferWasChanged` events (schema version 1) in the section's existing `section_waitlist` stream in the single history journal. Each carries the request, student, person, policy position, deadline and window, with a trusted actor, reason, effective time and correlation. A new offer also records `window`: `{"source": "section"}` or `{"source": "term", "publication_id", "step"}`, plus `closes_at` when registration closing capped the deadline. This is an optional addition; offers recorded earlier have no `window` and replay as section hours, uncapped. Automatic decisions use the fixed system actor `0000000000000000WA1T0FFERS`. Offer operations are derived from the request and stream position, so a retry with the same position is idempotent. Replay checks that an offer matches the policy window and the recorded decision time (a capped deadline must equal the recorded close, be earlier than the window's end and leave at least an hour), that no request holds two offers, and that an expiry happened only after its deadline. Replay uses only recorded data; it never rereads today's term publication. Each section is locked and appended with an expected stream version, so concurrent runs cannot double-offer. No migration is needed: open offers live in the existing protected queue projection, and older projections keep their verification hashes.

**Scheduled job.** `php codex sis:waitlists:offers --apply [--limit=1..500] [--every-section]` checks sections that have waiting requests, `--limit` sections per page (default 100) in identity order, continuing after the last section of each page, one transaction per section. By default it checks only sections that may have work now: a lottery draw time or offer deadline that has arrived, a timed-offer policy on a section whose capacity exceeds its counted enrollments plus recorded offers, or a section whose scheduling facts are not yet recorded. Each waitlist change stores those facts (the earliest draw time or offer deadline, whether the policy offers seats and how many offers hold seats) beside its sealed state, in the same transaction. Other sections would record nothing, so they are not replayed. `--every-section` verifies every section with waiting requests and corrects any stored facts that differ from the verified history; the kernel runs it hourly. Measured timings are in [native workflow qualification](native-workflow-qualification.md#scheduled-offer-run-at-term-scale). A run walks at most 100 pages (50,000 sections at the largest page size); if sections still remain it says **more sections remain** and the next run starts from the beginning again. Without `--apply` it only prints usage and records nothing. Its output is aggregate counts only, including **skipped as registration closes**. A section that is damaged, contended or over its replay allowance is counted as unavailable and the command exits non-zero, without blocking other sections. The kernel schedules the narrow run every minute and the every-section run hourly, each with one instance at a time. Both are refused during a maintenance pause.

**Large and long-running queues.** Fictional integration checks cover a full 100-request queue offered seat by seat through registrations, drops and expiries (offers always go to the earliest waiting requests in policy order, never exceed open seats, and an immediate rerun records nothing); a 100-request lottery drawn once with offers following the draw; ninety requests in three priority groups keeping group order through offers and expiries; one scheduled run reaching every section across several pages; an eligible request behind thirty ineligible ones receiving the seat; a section that fails during a run being retried by the next run without repeating other sections; and fifty-one waiting requests resolving completely inside the reserved history after the last permitted policy change. Each request keeps exactly one private notice carrying its latest outcome. The same checks also pass on PostgreSQL and MariaDB, together with competing scheduled runs, a registration racing a staged offer and a run interrupted between sections; see [waitlist scale and scheduled-offer contention](native-workflow-qualification.md#waitlist-scale-and-scheduled-offer-contention). A measured run against an institution-sized term on the deployed engine and scheduler remains open.

The staff endpoint is `POST /sis/sections/{id}/waitlist/offers/` (framework CSRF, private no-store); it returns the first queue page.

Limits and open work: offers are delivered as in-app notices plus the existing email worker; SMS delivery is not implemented. Offers are not deferred until a registration window opens: an offer issued before self-service opens can still be accepted through staff registration. [Priority groups and lotteries](#ranked-waitlist-priority-groups-and-lotteries) decide the order offers follow. The eligibility preview is a subset of registration checks, so an offered student can still be refused at acceptance; the offer then lapses and passes on.

### Term waitlist seat offer windows

Implemented December 24, 2026. The registrar sets the seat offer window once per term, with shorter windows as the term approaches. Open **Academic catalog → Terms**, select the term, then **Registration window → Waitlist seat offers** (requires the catalog management duty, like the term's registration window).

1. Enter one to five **Offer window steps**. The first applies from the start; each later step applies from its **Starts** time, which must be later than the step before it. Each step lasts 1–336 hours. Example: 48 hours until term start, 24 hours during the first week, 4 hours after that. Use **Move step up**, **Move step down** and **Remove step** to arrange them; all controls work by keyboard.
2. Times are entered in your browser's time zone and kept as exact UTC instants; students see deadlines in the institution's time zone.
3. Add a reason, choose **Review seat offer windows**, check the steps, then **Publish seat offer windows**. Reviews expire after twenty minutes and belong to the reviewing staff account and term. **Revise** keeps the entered steps.
4. Keep the **Policy publication reference**. **Check saved publication** confirms an interrupted publish without repeating it; **Find saved publication** reopens an earlier publication beside the current one. **Seat offer window history** pages through every publication with its reason.

Each publication is a `WaitlistOfferWindowsWerePublished` event (schema version 1) in the term's `term_waitlist_offer_windows` stream in the single history journal, with the trusted actor, reason, effective time and correlation, an expected stream version and an idempotent operation. Offer decisions read only the verified latest publication, which is self-contained. A later publication governs only offers issued afterwards; issued offers keep their recorded deadline and hours. No table or migration was added.

Sections choose **Use term offer windows** in their waitlist policy to follow these steps; sections with their own hours keep them. The [deadline cap](#expiring-waitlist-seat-offers) applies to both.

Routes (framework CSRF on posts, private no-store replies, debug collectors suppressed): `GET /sis/terms/{id}/waitlist-offer-windows/` and `POST …/review/`, `…/publish/` (a command followed by its read-back), `…/receipt/`, `…/page/`.

### Ranked waitlist priority groups and lotteries

Implemented December 24, 2026. A section's waitlist policy can replace first-accepted order with **ranked** order: up to five staff-ranked priority groups, then everyone else. Within each group, requests are first-accepted or ordered by one lottery drawn at a set time. The choice is part of the reviewed, versioned section policy and works with either seat allocation (oldest request may register, or timed seat offers).

**Setting it up.** Open the section waitlist and choose **Waitlist policy**. Under **Waitlist order** choose **Priority groups, then first-come or a lottery within each group**. For each group give a name and at least one student fact; a student joins the first group whose every chosen fact matches:

- **Programs**: the student's current primary program is one of up to twenty chosen programs (search by code or title).
- **Earned credits**: at least the chosen number of earned credits in the verified academic record of the primary pursuit, under its retained calculation policy.
- **Needed for degree**: the course is still required, not waived, not in progress and not completed, in the primary pursuit's current degree audit.

Use **Move priority group up/down** to rank groups and **Remove priority group** to delete one. Under **Order within each group** choose first-accepted, or **Lottery at a set time** with a future draw time. The order, groups and lottery can change only while no requests are waiting; other choices (availability, limit, allocation, offer window) still change as before. A lottery-only policy (no groups) is allowed.

**Placement is decided once.** When a request is accepted, the facts above are read once under the caller's own access (the student, or authorized staff with student-record access) and recorded with the request: the group number and the facts that decided it (program, earned credits, whether the course was needed and the audited requirements version). Later record changes never move an accepted request. A fact that cannot be read (no selected requirements, a limited or inconsistent record) is recorded as unavailable and matches no group, so the request falls to a later group rather than failing. Previews read but record nothing. First-accepted sections read no facts and record no placement.

**Lottery.** Requests accepted before the draw time form the lottery pool. Until the draw is recorded, nobody registers from the waitlist, no seat offers are made and students not waiting cannot take a seat while requests wait; students and staff see **Lottery draws at** with the time in the institution's time zone, plus the student's own time when their device is set to another zone. At or after the draw time the scheduled job (or **Draw lottery now** on the staff queue) records one draw with a 256-bit seed from a cryptographically secure generator. The order is a keyed hash of each request under that seed, so the recorded seed reproduces the recorded order. After the draw each group lists its drawn requests in drawn order, then requests accepted later in accepted order. The draw happens once per ordering decision; rerunning never draws again.

**Who sees what.** Staff see each request's group name in the queue and the lottery state; ranked queues page by place. Students see their own place, their own group name (or **Everyone else**) and the lottery state, never other students' facts or other groups' criteria.

**History.** Placement travels in the existing `WaitlistPlaceWasChanged` request event as an optional `priority` field; older events have none and stay valid. The draw is a `WaitlistLotteryWasDrawn` event (schema version 1) in the same `section_waitlist` stream with the fixed system actor `0000000000000000WA1T0FFERS` (or the staff actor), reason, effective time and correlation. Replay checks that each recorded group matches its recorded facts under the policy, that a draw orders exactly the requests accepted before the draw time under its seed, that it happened at or after the draw time, that no registration or offer happened before the draw, and that ordering never changed while requests waited. Bypass and coordinated registration use the ranked order. No migration is needed: placements and the draw live in the existing protected queue projection, and first-accepted projections keep their verification hashes.

**Scheduled job.** `sis:waitlists:offers --apply` now also records due lottery draws; its output adds a **lotteries drawn** count.

Limits and open work: groups use the primary program and pursuit only; facts from other concurrent pursuits, class standing categories and weighted lotteries are not implemented. Native multi-engine qualification of ranked queues remains open.

### Review a waitlist priority bypass

Implemented November 23, 2026. An institution can authorize a registrar to register one later waiting request for a documented institutional reason while preserving earlier students' places. This is a deliberate exception to the accepted queue order, rather than an automatic priority category or an eligibility waiver.

1. Grant **`sis:registration:waitlist:bypass`** only to the staff who may make this decision. They also need **`sis:registration:waitlist`** and **`sis:registration:manage`**. Apply migration **`20261123000001_AddSisWaitlistBypassPermission`** first. It creates a protected duty and its self-implication; it gives no role or user an automatic grant and changes no earlier decision.
2. Open **Sections → a section → Section waitlist**. When a seat is available, a later request offers **Review priority bypass**. The oldest request continues using ordinary registration review. A nonqueued student, withdrawn request or replacement request cannot use an old selection.
3. Enter the **Institutional reason for this bypass**, then choose **Review bypass and registration**. Review the selected student, section/course, academic credits, earlier-request count, available seats, actual new charges and reason. Previously assessed term fees are distinguished from new charges. This uses the same readiness and pricing assessment as ordinary registration; resolve any blocking issue before continuing.
4. **Revise reason** preserves the draft. **Refresh bypass review** obtains a fresh queue, eligibility, price assessment and proof. The review expires after twenty minutes and reserves no seat. Any changed queue, source, price or selected identity requires a fresh review.
5. **Confirm bypass and register** accepts the exception and genuine staff registration together. Earlier requests remain active in their original accepted order. Enrollment, authoritative academic credit, billing, queue completion and required audit commit in the same transaction. Capacity, activity, holds, prerequisites/co-requisites, timetable and retained-offering rules still use the normal staff-registration rules.

This workflow applies to one active later request. It does not enable outsider registration, multiple-place allocation or a bypass during reinstatement. Disabling new waitlist joins still preserves existing places and their resolution paths. Ordinary individual, grouped, schedule and section-change commands continue enforcing accepted priority; they do not accept a browser override flag.

An uncertain confirmation can retry the exact captured command. An accepted retry returns the original registration reference after expiry, later queue changes or a drop. It does not enroll, charge, reopen a request or restore a removed transcript projection again. Unaccepted stale/expired reviews are refused. Newer reason edits during a pending review remain unsent until deliberately reviewed; closing or leaving the screen prevents late results from reopening it. **Back to queue** restores the prior queue page. Private drafts and proofs stay in page memory.

### Recover a waitlist bypass confirmation

**Review priority bypass** now uses the shared private registration recovery session. A failed initial comparison stays in the task with **Refresh bypass review**, which retries the selected request and original submitted reason. **Revise reason** restores that draft and retires the pending comparison before another reason is reviewed. Older successful or refused replies cannot replace a newer comparison. Current section, student and entry identities, queue position, review proof, eligibility and bounded charge details must agree before confirmation is offered. Unknown credits or charge totals show **Unavailable**; known zero remains zero, and an unresolved assessment cannot be confirmed.

Before confirming, keep the **Waitlist bypass reference** shown on the review. After **Confirm bypass and register**, an uncertain reply offers **Check saved waitlist bypass** to read the original result without sending another registration. If no receipt is found, the command stays guarded and **Retry original request** still uses the exact operation, request, reason and proof. A definite refusal instead requires a fresh review. A denied or mismatched read clears the private task.

Completion verifies the original operation, selected request, accepted queue position and enrollment reference. It explains that this is the earlier accepted registration result. A later withdrawal or queue change remains a separate fact; **Back to queue** reads current requests on the originating page without resending registration. Hidden, detached, replaced and exited views suppress late replies and retained actions. Shared confirmation controls check their current workflow before entering the workspace busy state, including after page-exit cleanup. Forced browser exit does not reverse an already accepted server decision. Drafts/proofs use no browser storage.

The [connected bypass recovery evidence](student-browser-qualification.md#staff-waitlist-bypass-confirmation-and-recovery-completion-bundle) starts with genuine accepted earlier/owner requests and an actual available seat. A failed review recovers, genuine bypass registration posts one $100 charge, its accepted reply is discarded, and the owner later genuinely withdraws. Exact original retry preserves the later academic/financial fingerprint, retained restricted reason, original enrollment reference and the earlier request's priority. Another continuation revokes the independent staff duty before a new confirmation and again before an accepted-result retry; both actual refusals clear private details and leave protected facts unchanged. Restoring authority permits the original accepted receipt to be recovered. Normal FIFO and owner cancellation/rejoin journeys remain qualified alongside this exception. Protected writers, API/receipt/event contracts, production grants, schema and configured institutional data are unchanged. Wider institutional priority/offer rules, long-lived/native queue scale, retention and independent institutional/manual acceptance remain open.

### Find the original waitlist bypass

In the same section's **Section waitlist**, choose **Find a saved waitlist bypass** and enter the reference. Only the registrar who submitted the bypass can retrieve it, and all three original bypass duties must still be active. The receipt verifies the original request and enrollment without exposing the reason, proof or other students' identities. **Back to queue** separately reads the current page and returns focus to the finder.

Choose **Review this bypass in enrollment history** on a confirmation, saved receipt or bypass history entry. The review opens the original enrollment, even after a later withdrawal. Returning rereads the exact receipt or the same page of bypass decisions before restoring focus. If a receipt read is interrupted, **Check saved waitlist bypass** retries the same reference. The enrollment review omits the confidential reason.

The earlier reference remains distinct from a later withdrawal. Reading it cannot restore a removed enrollment, charge again or change a waiting student's place. See the [connected qualification](student-browser-qualification.md#saved-waitlist-bypass-recovery).

### Bypass decision history

Authorized staff use **Section waitlist → Bypass decision history** to inspect the actual decision time, reason, earlier-request count, recorder account and genuine registration reference. Student names and institutional IDs are explicitly current labels. The twenty-row newest-first pages freeze their original upper boundary; **Refresh bypass history** starts a fresh review. Returning to the queue restores its page. The history requires the same three independent duties, clears details on access loss and ignores detached responses. Owners see only their own ordinary **Completed by registration** outcome, without staff reasons, earlier students' identities or bypass evidence.

The existing `WaitlistPlaceWasChanged` registered outcome retains a protected `priority_bypass` fact with the reviewed source fingerprint, actual queue position and exact earlier request references. Trusted command context retains the reason and actor and points to the genuine enrollment as causation. Replay verifies the earlier-request list against the actual accepted queue. Earlier ordinary registered outcomes retain their original shape and meaning. No bypass is inferred, no event is converted and no additional journal or reporting dataset is created. The existing encrypted active-state and minimized entry projections keep their shapes; historical bypass reasons are read only through this restricted workflow.

Fictional checks cover atomic registration/credit/charge/queue rollback, original retries after early drop, permission conjunctions, literal reason rendering, stale/tampered/expired proofs, actual provider/CSRF/private responses, framework replay and frozen pages across genuine later bypasses. Browser checks cover keyboard confirmation, preserved drafts, exact retry bodies, current-page returns, denial/late results and WCAG narrow/enlarged-text reflow. Long-lived/large-queue, live multi-engine contention and institutional retention/recovery qualification remain open.


## Reinstate a tracked late withdrawal

In **Students → Student record → Registration history**, staff with `sis:registration:manage`, `sis:registration:reinstate` and `sis:gradebook:closed` can choose **Reinstate this withdrawal** on a tracked current W attempt. Enter a reason, choose **Review reinstatement**, inspect the restored registration origin, academic attempted credits, any retained registered-credit correction and current registration checks, then **Confirm reinstatement**. Review/confirmation never assigns a replacement enrollment or academic-credit ID. A formerly self-registered N attempt keeps that origin even though the reinstatement is a registrar decision. The original registration date stays fixed; the new status takes effect at acceptance and retains its actual actor, reason and effective/recorded times.

This workflow requires a verified original course publication, the original academic pursuit still active, and the unamended ungraded academic award immediately before the withdrawal. A verified registered-credit correction accepted before that withdrawal remains effective through the review described below. Current seat capacity, instructor assignment, section fee and student self-registration can be reviewed separately from the original registration facts. For published offerings, both exact publications are verified against protected history and must retain the same academic definition and classifications. The student keeps the original offering reference; the new eligibility evidence records the current publication. An earlier unknown offering publication remains unknown and cannot be inferred from a newly selected version. Removed early drops, observed/imported attempts, changed academic offerings/pursuits, pending grade requests and later academic corrections require separate registrar resolution. The entry action starts a review and does not guarantee the attempt qualifies.

The existing shared registration assessment checks current student/program activity, holds, course limits, prerequisite evidence/exceptions, co-requisites, published meetings, offering readiness, capacity and oldest accepted waitlist priority. Staff retain their ordinary registration-window exception; reinstatement has no waitlist bypass. **Revise reason** preserves the entered reason. **Refresh reinstatement review** obtains fresh eligibility and proof. Reviews expire after twenty minutes, are bound to the exact actor/attempt/operation/reason, and never reserve a seat. All final source/authority/eligibility/expiry checks run after the required audit inside the same transaction; failure rolls back the enrollment, academic credit, seat/queue and audit changes together.

**Financial effect:** existing tuition, fees, payments, credits and refunds remain unchanged. This restores the same ungraded attempt and creates no new posting, reversal, repricing or duplicate charge. An active [withdrawal-policy credit](withdrawal-credit-schedules.md#resolve-a-withdrawal-credit-before-reinstatement) requires deliberate Finance resolution before a new reinstatement review. Other financial adjustments, including any already-recorded refund, remain separate finance decisions. The review displays this effect before confirmation. Historical withdrawal decisions and previously issued documents stay retained.

If an active credit blocks review, the workspace directs staff to Finance, keeps the entered reason, and leaves confirmation unavailable. After Finance resolves the credit, refresh the review for the same enrollment and confirm separately.

An interrupted accepted confirmation can be retried with the same proof and returns its original result, even after expiry or a later withdrawal. It cannot reopen that later withdrawal, repeat the seat allocation or change money. A later reinstatement requires a new reviewed operation. Enrollment and academic history display **Withdrawal reinstated** alongside the retained withdrawal; ordinary views receive curated decisions, not private reasons or raw event payloads. Existing current student/teaching/academic readers use the restored projection; issued transcript snapshots keep their original facts.

The existing protected journal stores both domain events. Stream heads and the existing decision indices support expected-version concurrency; authenticated accepted-event linkage supplies retries without another receipt table. Confirmation shares a 2,000-event/4 MiB/five cooperative-second replay allowance; the enrollment index reader verifies fewer than 1,000 decisions and larger histories fail closed. Existing enrollment summary pages retain their bounded first twenty decisions; full archive navigation/recovery remains separate qualification work.

Apply `20261121000010_AddSisEnrollmentReinstatementPermission`. It creates only the protected duty and its self-implication, refuses a conflicting custom duty, and grants no role or user new authority. No earlier withdrawal or reinstatement event is invented. See [academic restoration facts](academic-credit-history.md#reinstate-a-tracked-late-withdrawal).


### Recover reinstatement and registration history

**Registration history** now has **Retry registration history page** for initial or later read failures. Retry uses the same attempt cursor; **Previous history page** returns to the prior page, and **Refresh registration history** starts current discovery. Returns from reinstatement reread the originating page and focus the selected attempt when present. A failed page clears its old rows and actions. The response must match the selected student and the exact page cursor or enrollment reference, including when it contains no attempts. Enrollment identities, cursor order and decision details are checked before controls appear. Twenty-attempt pages stop at fifty manual pages. Existing per-attempt summary/replay limits remain; this does not qualify complete long-history navigation or archive recovery. Unknown earlier history and removed current records keep their separate explanations and cannot gain a reinstatement action.

**Review reinstatement** retains its submitted reason through a failed comparison; **Refresh reinstatement review** retries the same attempt and reason, while **Revise reason** restores the draft. A successful comparison keeps the service's normalized reason. Replaced comparisons, current sources and restored origins must agree with the selected student, section and explicit withdrawn-attempt reference. The shared seat-readiness assessment intentionally has no active enrollment; it is not the authoritative withdrawn-attempt identity. Registered-quantity preservation, zero/revoked earned CEUs, retained offering changes and unchanged financial effects remain explicit and distinct.

After an interrupted confirmation, **Check saved reinstatement** reads the original receipt without
submitting another confirmation. The read requires all three current duties and the original registrar,
and checks the exact student, section, enrollment and linked academic-credit decision in protected history.
A missing result leaves **Retry original request** available with the original proof. A refusal for lost
authority clears the private drawer. The receipt includes neither the reviewed reason nor the proof.
Later withdrawals or restorations remain separate, and the read cannot change enrollment, credits or money.

Before confirming, keep the enrollment and reinstatement references shown in the review. After closing
the tab, open the same student’s **Registration history**, locate the exact enrollment (use its reference
if it is not on the current page), then choose **Find saved reinstatement** and enter the reinstatement
reference. The lookup does not require or store the reason or confirmation proof. Retry a failed read
without changing the reference. **View reinstated attempt history** reads the original attempt’s current
history, and returning from it rechecks the receipt. **View registration history** returns focus to the
lookup on that attempt. The lookup does not reinstate anything or alter later decisions.

An uncertain **Confirm reinstatement** offers **Retry original request** with its original operation, revision, reason and proof. Refresh, revision, promoted returns, ordinary dismissal and navigation cannot replace an unresolved confirmation. A definite refusal disables that command and requires deliberate fresh comparison. Completion verifies the original operation/enrollment/status and supported academic-credit/version references, then explains that this is the earlier accepted result. **View registration history** reads current history separately. A later withdrawal or another reviewed restoration is not undone by retrying an older accepted command. A failed return read cannot send reinstatement again.

Private 403/404 refusals and malformed/mismatched sources/results clear task details and proofs; an ended session follows the existing 401 sign-in redirect. Temporary failures use translated local guidance instead of raw source errors. Hidden, detached, replaced and exited work suppresses late replies and retained controls. Forced browser exit does not reverse an accepted server decision. Drafts/proofs use no browser storage. The history service also rechecks current registrar authority and the same actor after its required audit, inside the existing transaction. A changed/denied final read returns no private history and rolls its audit back while preserving all protected facts.

The [connected reinstatement recovery evidence](student-browser-qualification.md#reinstatement-and-curated-registration-history-recovery-completion-bundle) uses genuine billed registration, a late withdrawal, accepted reinstatement with a discarded reply, a later genuine withdrawal and a newer restoration. Original recovery preserves the complete later protected fingerprint, original attempt/academic-credit identities and all financial postings. Further continuations qualify exact failed review/history recovery, real independent reinstatement-duty loss before an accepted retry, and an old accepted history reply followed by a real forbidden current read. The existing real registrar recovery journey remains qualified. Protected business writers, API/receipt/event contracts, schema and the sole journal remain unchanged. Removed/unknown attempts, amended academic sources, broader re-enrollment policy, long/native histories, institutional retention and independent institutional/manual acceptance stay open; Pell remains separate.

### Review operational offering changes

**Reviewed section changes** compares the original and current seat capacity, self-registration setting and section fee, and identifies a changed instructor assignment. A published amendment also shows the original and current offering publication numbers. A changed fee is context for review; reinstatement preserves the original charge and all payments, credits and refunds. Instructor account identities stay inside protected evidence rather than the curated comparison. The comparison is retained beside the reinstatement in **Registration history**.

Only these operational changes qualify. Original course/section/term identity, delivery mode, currency, instructional dates, academic/CEU quantities, classifications and eligibility/auditing definitions must retain their supported original meaning. New academic definitions require separate registrar resolution. Changing the reviewed operational settings or selected publication invalidates an unfinished review. A change during required audit rolls back the whole reinstatement; a completed retry retains its original result after later section changes or grading.

Original registration/publication facts remain separate from the current settings and eligibility evidence. New reinstatement metadata records both positions in the existing protected enrollment stream. Bounded replay verifies retained publication copies against the actual protected publications; it does not fabricate missing earlier references, create another journal or change earlier events.

## Registered-credit corrections

[Registered-credit correction](registered-credit-corrections.md) now records an explicitly evidenced change to the load quantity of a verified active attempt. It preserves the original registration quantity and all enrollment/seat, awarded-credit/grade/GPA and billing facts. Current load reads use the latest accepted registered quantity; earlier retained determinations do not change. The independent correction duty grants no grade or financial authority. Tracked ungraded late withdrawals with registered-credit corrections can use the reviewed preservation path below. Changed academic award/course/term sources still need separate institutional resolution. No variable-credit course registration policy is inferred.


## Reinstate with a corrected registered quantity

The same **Reinstate this withdrawal** workflow now supports a verified registered-credit correction accepted before a tracked late withdrawal. The review shows **Keep X registered credits**, the originally registered quantity and the number of accepted corrections. Check these alongside the separately displayed academic attempted credits, zero earned credit and restored registration origin before confirming. A registered quantity that was corrected to zero stays zero; a correction later returned to the original amount still retains its correction history.

For example, an attempt originally registered for 3 credits may have a documented correction to 4.5 registered credits while its academic attempted amount remains 3. Withdrawal removes it from current active load. Reinstatement restores that same attempt with **4.5 registered credits for current load**, **3 academic attempted credits**, no final grade and zero earned credit. It does not undo the correction or replace the academic award quantity. Existing load determinations keep their original amounts; refresh current load or deliberately record a new current-term determination when appropriate.

The review does not offer a replacement quantity. To correct the restored active attempt again, use the separately authorized **Registered credits** workflow with new institutional evidence. Removed early drops, unknown registration sources, changed offerings/pursuits, pending grade requests and consequential academic corrections after withdrawal remain outside this path. Reinstatement still enforces current seats, waitlist priority and eligibility, with an expiring exact-source review and required final audit.

The protected academic reinstatement event retains the original/current registered quantities and correction count. Replay compares them with the actual earlier corrections; missing, invented or transplanted evidence fails. Academic history exposes only those quantities/count and dates. Original correction receipts and reinstatement receipts remain valid after expiry and later decisions, without changing the current attempt. Tuition, fees, payments, refunds and earlier issued documents remain intact; any financial adjustment requires its own authorized workflow. No migration, report or historical backfill is added.

## Preserve independently completed CEUs during reinstatement

The same reviewed reinstatement can preserve a continuous sequence of genuine independent CEU decisions recorded after an otherwise eligible tracked late withdrawal. Staff still need registration-management, reinstatement and closed-record duties. Reinstatement preserves CEUs; it grants no CEU-amendment authority and does not create another award, completion date or account posting.

The review displays **Preserve …**, the independently verified CEU completion date and the number of CEU decisions during this withdrawal. A recorded zero remains zero. A revoked award remains **No earned CEUs**; reinstatement cannot restore the earlier quantity. CEUs already recorded before withdrawal remain intact under the ordinary path. Academic attempted credits, zero earned academic credit, registered-credit corrections and CEUs remain separate quantities, including an offering with zero academic credits.

A later CEU decision invalidates an unconfirmed review. A CEU decision following an intervening academic grade/source correction cannot make that attempt eligible again. Current course/offering, pursuit, seat/waitlist, eligibility, finance, pending-request, expiry and independent-authority checks still apply. A final source change or failed audit rolls back the entire reinstatement and its projections. Use **Revise reason** or **Refresh reinstatement review** as usual.

The existing academic reinstatement event retains the actual withdrawal and last CEU decision references, count and current award. Replay verifies the contiguous earlier decisions; missing, invented or transplanted preservation fails. Ordinary review/history readers receive only count, quantities, completion date and retained offering reference, without protected decision identities or reasons. Academic history displays CEU preservation alongside registered-credit preservation. Original receipts and earlier documents remain intact after expiry, later corrections or another withdrawal. A later withdrawal starts its own preservation sequence. No schema, event type, journal, historical backfill or financial reassessment is added. Removed/unknown attempts, changed offerings/pursuits and other academic corrections still require separate registrar resolution.

## Prerequisite coursework origin

The [course's prerequisite-source policy](course-publication.md#qualifying-prerequisite-coursework) can require institutional work, transfer work or either source. Individual staff/student, group and multi-section reviews share the same verified pursuit-scoped evaluator. A course's ordinary academic credit, degree-audit treatment and separate co-requisite policy are unchanged.

Source filtering happens before choosing the supporting passing attempt. An institutional attempt cannot displace an eligible transfer attempt under a transfer-only rule, or conversely. Grade-point floors and counted/nested requirements then use only qualifying work. The readiness panel names the source rule and explains that degree-credit policy is separate; it exposes no protected supporting credit IDs or journal payloads.

New accepted evidence retains the source choice with the original requirement grammar and verified academic/registration/pursuit references. Earlier evidence without that choice stays byte-for-byte interpretable under its original default. Later changes do not reinterpret an accepted enrollment. A protected registrar exception keeps the source rule and honestly unmet coursework alongside its approval, without fabricating a completion.

A changed source choice invalidates an unconfirmed review even when the student's work satisfies both choices. Shared confirmation-local course checks compare the source policy against protected publications and capture it in their selection fingerprint. Source changes through the final audit roll back seats, academic credit, charges and coordinator receipts together. No new event type, journal, report or background job is introduced.


## Equivalent prerequisite coursework

A selected course publication can explicitly accept another institutional course for a named prerequisite. The [catalog setup and counting rules](course-publication.md#explicit-prerequisite-equivalents) apply equally to private student registration, staff/group entry and multi-section schedules. Expand **Required courses**, **Prerequisite options** or **Prerequisite rule** to review the current course labels and retained permitted alternatives. One actual completed course fills at most one named slot within a counted requirement; separate requirements retain their existing sharing policy.

Under **Verified course matches**, **Completed as listed** means that the named
course itself qualified. **Satisfied by** identifies the actual equivalent selected
by the registration check. If two names share one equivalent, the match appears
once within that requirement. The check can reassign a match when a second course
allows both slots to be filled. A registrar exception can permit registration
even when a requirement has no verified match.

The review pairs positions in its own course list after applying the source, date
and grade rules for each requirement. It returns no underlying credit or enrollment
identifiers in these pairs. The recorded registration evidence is unchanged.

Equivalent work still requires genuine passing academic evidence, receiving-pursuit eligibility and the applicable source, grade and completion-date rules. A formal transfer award remains necessary before external work is represented by its receiving course. This setting does not create academic credit, approve graduated-program reuse or confer a degree. The original accepted registration retains its actual support and selected equivalence rules; later corrections affect fresh reviews and leave the earlier decision intact.

The published-section integration test removes an equivalent after a billed enrollment
has already used it. The accepted enrollment retains its course publication and the
actual supporting course and enrollment. A section bound to the later publication
refuses that evidence without adding an enrollment or charge.

## Program and graduate-course eligibility

A section can now publish an explicit [eligible-program list](section-publication.md#eligible-programs-for-a-section). Readiness and acceptance compare the verified current receiving pursuit with that retained offering policy. A working draft does not silently replace published rules or previously accepted decisions.

Institutions can separately publish [undergraduate access to graduate-course rules](graduate-course-registration.md), including the default 2.000 current-pursuit GPA minimum, assigned-advisor approval, a distinct registrar override, and an optional minimum in every completed graduate course for continued enrollment. GPA is checked at registration, not again when final credit is awarded. Both rules share individual, owner, group, schedule, section-change and reviewed reinstatement enforcement and preserve original accepted evidence.


## Retained program campus eligibility

The optional [section program campus rule](section-publication.md#require-the-assigned-program-cohort-to-include-the-section-campus) is checked against the active receiving pursuit's verified assigned published cohort. New accepted registrations retain exact pursuit, program, academic-year, cohort-publication, section-publication and campus references in the existing protected enrollment event. These private references are authenticated against their original publications on retained-history reads; ordinary readiness responses expose only a concise result. Shared replay limits remain enforced.

Pending confirmations bind the campus assessment and must be refreshed after a cohort or selected offering changes. Final source or required-audit failures roll back registration, academic credit, charges, queue allocation and operation receipts in the common transaction. Original accepted retries keep the original decision after later cohort or draft edits. Supported late-withdrawal reinstatement checks current eligibility and records a new cohort assessment on the existing enrollment stream, preserving the original attempt/offering and financial facts. Earlier events without this optional evidence remain unchanged. Broader closed-record reconciliation remains separate unfinished work.


## Current registration-opening notices

Publishing a [term registration window](account-notifications.md#registration-is-open) also makes its current opening available in qualifying active students’ existing notification bell while the window is open. The card links to the term’s registration search and explains that normal eligibility and charges still apply. Reading/deleting the notice changes only personal working state; it does not alter the retained publication or any registration decision. Unapproved legacy windows, future/closed windows and nonstudent staff accounts receive no opening notice. This is an in-application availability notice, with no automatic email or seat reservation.

## Course discovery and program-choice recovery

Every program page must match the requested student and cursor. A continuation must identify the last returned pursuit. A mismatch clears private registration details and the schedule draft. A stale schedule review keeps the draft available for **Revise selection** or **Refresh schedule review**. Refresh rechecks the same pursuit, sections and credit choices. Confirmation is unavailable until the new review succeeds.

**Student portal → Course registration** now mounts its current owned overview with an accessible loading state. **Retry registration overview** recovers a temporary first-load failure before dependent controls appear. Malformed student/enrollment context is refused without starting course or pursuit reads. The [registration context](campus-portal.md#private-student-workspace-reads) supplies the original attempt references without loading the full profile, fee history or academic record.

Registered sections, the schedule planner and course discovery mount before either the course search or pursuit choices finish. A failed course search therefore leaves the verified registrations and planner available. **Retry course search** repeats the exact submitted term, query, selected-section constraint and failed cursor. Unsubmitted field edits do not change that source; **Find sections** explicitly starts a new search. A successful append retains earlier results and the schedule draft. Invalid, duplicate, mismatched-term/section or cycling results are refused without adding partial new rows; a new search can recover. Reads follow the existing 24-result pages and stop at 1,000 displayed sections, with a request to narrow the search. Driver integer strings are accepted only when their values are exact bounded integers. No balance, fee quote or eligibility decision is calculated from the search cards.

One shared owned-pursuit reader now serves the planner and individual registration. **Retry program choices** repeats the failed student/cursor while preserving the selected course sections and a deliberate earlier pursuit choice. A temporary read failure disables review until the source is verified again. Student replacement invalidates the previous source, and an earlier reply/finalizer cannot restore it or unlock a later selection. Pages contain at most 20 rows; repeated cursors, malformed/duplicate rows and more than 1,000 observed choices are refused. Selecting an empty or unknown option cannot reuse an earlier review. Multiple active pursuits continue to require deliberate choice. These are working choices; the existing authoritative eligibility review still checks the selected pursuit, quantities, meetings, current policies and charges.

Authorization refusal or malformed private pursuit context clears the registered-section view, personal schedule draft, course actions and pursuit selectors together. An owned open dialog receives a neutral title and accessible notice. Expired sessions follow the existing sign-in redirect. Hidden, detached, replaced and exited readers clear/suppress their private work and retained callbacks; a late public search cannot restore a refused parent. Private data and choices stay in page memory. Keyboard retries focus recovered choices/results, and tables scroll locally at narrow widths with doubled text.

The [connected discovery completion evidence](student-browser-qualification.md#student-registration-discovery-and-pursuit-recovery-completion-bundle) joins real requirements/course discovery, explicit secondary-pursuit individual and schedule registration, temporary read failures, an uncertain accepted schedule reply, a later early drop and original receipt replay. The original accepted plan cannot recreate the removed attempt or charge. Read-only failures/refusals preserve the complete protected academic/financial fingerprint. Broader eligibility rules, waitlist priorities/offers, larger histories, native-engine concurrency, retention and independent institutional acceptance remain open; Pell remains separate.

The schedule confirmation offers **View enrollment status** for each accepted section. These actions refer to the original enrollments even if a section is absent from the current registration table. An incomplete or mismatched confirmation does not publish status actions and can be retried with the original proof.

Single-course registration also opens the exact accepted enrollment from its confirmation. If the original answer is lost or does not match the selected student, section and operation, **Retry original request** sends the same reviewed command. Student, pursuit, academic credit and registration basis remain fixed until the outcome is known. A definite stale result requires a fresh review. The status reader reports what happened to that same enrollment since acceptance, including a later drop.

## Confirm course choices across pages

In **Drop selected courses**, search by course or section and use **More courses** to continue. Student and registrar views verify the student, search and enrollment order before retaining a page. If a different selection or an invalid continuation arrives, the picker clears the private choices. Reopen it and select the current enrollments again. No drop is submitted by paging or searching.

## Recover grouped course drop confirmations

The shared **Drop selected courses** view now keeps one current student, selection and page through choice, review, confirmation and receipt recovery. Students and staff use the same component with their existing separate owner/staff endpoints. Course search and **Retry course choices** use the exact submitted search and failed cursor; unsubmitted search edits do not change a retry. **Change selection** and **Refresh drop choices** return to the retained search/page and keep selected course identities, including choices from other pages. Fresh rows update working labels; they do not create or rewrite an academic fact. Review stays unavailable until current choices have been verified. Twenty-row pages are limited to fifty manual pages; narrowing the search can continue without discarding the draft.

A successful browser review must match the selected student, complete section set and each submitted enrollment reference, with bounded outcomes, identity, dates, grades, proof and dependency fields. Unsupported/changed reviews require fresh courses and another explicit review. Source failures preserve selections. A late review cannot replace a changed selection, and an earlier page/refusal cannot overwrite a newer search. Blocked companion-course drops remain blocked; dependencies exceeding ten selected courses require registrar review rather than a partial confirmation.

Confirmation retains the exact original student, section set, operation, revision and proof. While its outcome or required receipt read is unresolved, **Retry original request** preserves that command; change/refresh controls, ordinary close, parent task changes and navigation cannot replace it. The protected saved receipt must verify the original operation, student, complete child section set and counts before completion appears. A failed/conflicting required read therefore keeps the accepted command locked for exact retry. **Check saved drops** can recover the same immutable result without another write. If no receipt exists yet, it first rechecks current course-read authorization and keeps the original command unresolved; it does not infer acceptance or mint a new operation.

A definite refusal removes the old confirmation and requires current choices and another explicit review. Authorization loss or malformed/mismatched private context clears identities, selected/reviewed rows and proofs; owner denial also clears the registration parent. Hidden, detached, replaced and exited work suppresses late results and retained actions. Forced exit clears private client state; it does not cancel or reverse a server decision already accepted. No choices/proofs enter browser storage. Successful recovery focuses the result, and **Return to registrations** closes the owner dialog and refreshes the current registration view. Its earlier receipt counts remain separate from later registrations or other decisions.

The [connected grouped-drop recovery evidence](student-browser-qualification.md#grouped-course-drop-confirmation-and-recovery-completion-bundle) includes genuine paired registration/charges, a lost accepted grouped-drop reply, a later replacement registration, exact original replay, a conflicting required receipt read and an actual refused outsider read. Original retries cannot remove the replacement enrollment or reverse its charge. The existing atomic drop/academic/financial writers, twenty-minute proofs, receipt formats and historical events are unchanged. Individual-drop and section-change recovery is covered below. Removed/closed-record policy, larger institutional populations, native-engine concurrency, retention and independent acceptance remain separate gates; Pell remains separate.

From the grouped-drop confirmation, students can open the current status of each original attempt. Selecting a section reads only its exact child confirmation and then the corresponding owner-only enrollment status. A temporary failure retries that child, and returning restores focus to the chosen section. A later registration in the same section is not substituted for the dropped attempt.

### Read the original charge outcome

From the status page for a tracked early drop or withdrawal, the student can open **Original drop or withdrawal charge outcome**. The page checks the selected enrollment against the retained closure and the saved financial result. It shows any posted account credit and labels any proposed tuition credit separately. A later registration leaves the original attempt’s charge outcome available. For a reinstated enrollment that is withdrawn again, the status page shows the closure currently in effect.

The single-course confirmation and each selected grouped-drop result explain what the accepted decision did to the course charge. An early drop distinguishes a recorded reversal from no charge to reverse. A withdrawal explains that the decision did not reverse a course charge. A separately recorded registration-charge credit is shown when present. None of these decisions issues a cash refund, and the display does not state today's balance or rule out later refunds.

A confirmable student review shows a **Grouped drop reference** before submission. If the student leaves Course registration, **Find your saved grouped drop** reopens the original receipt by reference without submitting a drop. The reference alone does not establish acceptance. The recovered receipt numbers its sections in saved order without guessing historical labels. Opening one section checks that child receipt and shows the exact enrollment, current status and original charge outcome. A failed group lookup keeps the reference ready for retry.

For a grouped result, the historical charge explanation is displayed only after the exact child receipt and owner enrollment read both succeed. A denied current read removes it. Re-registration does not replace the recorded outcome with the new charge.

The registrar's single-course confirmation uses the same wording from the registrar's own verified receipt. After a lost response, **Check saved drop** reads the original receipt without submitting another drop. This does not grant access to another actor's receipt or to the student's broader account activity.

After an accepted registrar group, use **View original charge outcome for …** on a section. The drawer reads only that original child receipt and shows the charge outcome, including when there was no charge to reverse. **Retry selected drop confirmation** repeats that read after a temporary failure. **Back to grouped drop confirmation** restores focus to the selected section. The registrar does not gain access to later account activity, other actors' receipts, or the student-only enrollment reader.

Registrars can keep the **Grouped drop reference** shown before confirmation and later choose **Find saved grouped drop** in the selected student’s Registration panel. The group reopens only for the submitting registrar while that account still has registration-management permission. The receipt preserves saved section order. Each section opens its separately checked charge outcome and exact history, and returning focuses the selected section. Lookup and retry do not submit another drop.

## Recover individual drops and section changes

Students and staff now share the individual **Drop / withdraw** review and the same private confirmation recovery used by **Change section**. Review failures stay in the current task with **Refresh review**; failed replacement choices have their own **Retry replacement sections**. Errors use curated translated guidance. Replacement searches retry the exact submitted search/cursor while retaining unsubmitted search text. **Choose another section** returns to the same search/page; **Previous sections** restores earlier pages and explicit credit choices. Twenty-row choice pages stop at fifty manual pages; a narrower search can continue. Repeated/cyclic cursors and malformed sources are refused before partial choices appear. The section-change HTTP reader now accepts the initial empty search through the bounded search parser, rather than treating it as a missing required field.

Replacement pages verify the selected student, original enrollment and section, and the requested search and cursor. The next candidate must still match the original course and term and the current offering details before another page is offered.

An individual review must match its student, section and enrollment, with a valid version, operation, revision, effective date and bounded academic effects. Section changes verify the original section/enrollment, selected replacement, one exact student, pricing and proof. Blocked co-requisite drops remain blocked and can explicitly hand off to the existing grouped-drop workflow; dependencies beyond ten courses require registrar review. CEU, tuition and registration-charge credit notices retain their separate meanings. These screens create no new academic or financial rule.

Confirmation freezes the original command. While acceptance is uncertain, **Retry original request** preserves the original operation, revision, proof, enrollment or selected credits. Refresh/revision, ordinary closure, promoted staff returns, parent task changes and navigation cannot replace that command. A definite refusal disables the old confirmation and requires an explicit fresh review and comparison. Individual drops also require a protected receipt read after an accepted command. A failed/conflicting required read leaves the accepted command locked for exact recovery. **Check saved drop** can recover its original receipt without another write. An unresolved missing receipt first rechecks current student-read authority; it never implies acceptance or permits a replacement command.

A confirmable section-change review shows its **Section change reference** before you submit. Keep it if you may need to recover the receipt after closing or losing the tab. The reference does not prove acceptance and cannot submit the change. If the tab closes, use the same reference in the student or registrar receipt lookup. A new review gets its own reference.

If a section-change confirmation is interrupted, students and registrars can choose **Check saved section change** without submitting the change again. The check reads only the original operation’s receipt and verifies the student, the reviewed sections and the original enrollment against the pending confirmation. If the receipt is unavailable or not found, the result remains uncertain and the original confirmation stays locked against revision or replacement. Check again or choose **Retry original request** to resend that same confirmation.

Accepted results must match the original operation, student, sections and enrollment lineage before completion. Section-change results additionally bind the removed enrollment to the reviewed original and require a distinct replacement enrollment. Denied/mismatched sources and results clear private details/proofs; student denial also clears the parent registration view. Closed, hidden, detached, replaced and exited work suppresses late responses and reattached controls. No proof, credit draft or private choice enters browser storage. Returning refreshes current registration separately from the original accepted result. A failed return cannot send the accepted change again.

After an accepted section change, **View original enrollment status** and **View replacement enrollment status** open the two exact attempts from the receipt. Each is a separate, current owner read. An interrupted status read retries only that attempt, and closing the dialog returns focus to its button. The replacement can show a later drop even if it is no longer in the registration table. Neither action exposes restricted registrar history.

The confirmation shows the original course-charge credit, replacement charges, net account change and absence of a cash refund from the accepted receipt. These are the amounts from the section change, not today’s balance. They stay the same when a lost confirmation is recovered after a later drop.

The confirmation also shows a **Section change reference**. After leaving Course registration, open **Find your saved section change** and enter that reference. Only the current student owner who submitted the change can reopen its original receipt. A failed lookup keeps the reference ready for retry. The recovered receipt shows the same accepted amounts and both status links without repeating the change or exposing staff receipts.

After a confirmed single-course drop or withdrawal, **View dropped or withdrawn enrollment status** opens the exact attempt from the accepted receipt. The confirmation records the original decision, while the status reflects any later decision on that same attempt. Re-registering for the same section does not redirect the status to the new enrollment.

The student’s single-course drop or withdrawal review shows a **Drop or withdrawal reference** before confirmation. After leaving Course registration or losing the original tab, use **Find your saved course drop or withdrawal** with that reference. The private lookup reads the submitting owner’s original result and leaves the reference ready if the read has to be retried. It shows the recorded charge outcome and links to the exact old attempt, even if the student has since registered again. The reference does not prove acceptance or authorize another submission.

The [connected individual-change evidence](student-browser-qualification.md#individual-drop-and-section-change-recovery-completion-bundle) includes genuine charged registration, lost accepted replies, a later re-registration and a later drop of the replacement. Exact original retries preserve those later enrollments, academic facts and charges rather than restoring an earlier current state. Existing protected writers, receipt formats, expected-version rules and the sole historical journal remain unchanged. Removed/closed-record policies, larger histories, native database contention, retention and independent institutional/manual acceptance remain separate gates. Pell remains separate.

## Recover owned waitlist requests and decisions

**Your waitlist requests** and **Waitlist options** now share private read and decision recovery. Request pages load ten rows at a time, retry the exact failed cursor and stop at fifty manual pages. Returning from section options reloads the retained page and focuses its selected request. Current waiting places, withdrawn requests, registrar removals and completed registrations retain their different meanings; closed entries offer no new mutation. A recorded zero-credit choice is displayed as zero, while an absent earlier choice remains undisclosed rather than inferred. The page verifies descending request references, excludes rows at or above the continuation cursor, and checks that the next cursor names the last row of a full page. A mismatched page clears the list before offering actions.

Section options retry locally and retain an unsubmitted credit draft through failed refreshes. Drafts stay bound to the current section. Join/withdraw reviews first recheck the current owned section context, then bind the exact selected request, action and credit choice to the protected operation/revision/proof. An obsolete context response cannot start another review after returning to options. Neither joining nor this preview reserves a seat, enrolls the student or posts a charge; registration still uses its own eligibility-and-fee confirmation.

An uncertain confirmation keeps its exact original command available through **Retry original request**. Refresh, revision, ordinary closure, parent task changes and navigation cannot replace it. A definite refusal disables the old confirmation and **Review waitlist change again** returns to current options with the retained credit choice. Selecting another current request requires a fresh explicit review; an old withdrawal proof cannot become a withdrawal of a later request. Saved results must match the original operation, entry and action before completion is shown. **View current waitlist** reads current rank/options separately from that original result. In particular, retrying an earlier accepted join cannot restore an entry that was later cancelled or replace its newer rejoin.

While an owner’s join or withdrawal is unresolved, **Check saved waitlist change** reads its original confirmation without resubmitting. A missing receipt does not unlock the review or change priority. The lookup verifies the current owner, submitting account, exact section and original recorded operation. From the saved confirmation, **View the request from this confirmation** reads that exact request, even if it was later cancelled and replaced by a rejoin. **Back to saved waitlist change** returns to the original result and restores focus. **View current waitlist** remains a separate read of current rank and options.

A confirmable owner review shows its **Waitlist change reference** before submission. If the tab closes, use **Find your saved waitlist change** under Course registration. Only the submitting account that still owns the student record can retrieve the original receipt. The reference is checked against the protected operation and exact section history. It does not prove acceptance or authorize another submission. A failed lookup can retry the same reference, and the recovered receipt keeps its original request separate from current waitlist options. Choose **Check current status of this request** to see that exact request’s outcome beside the original receipt. A request that was withdrawn stays distinct from a subsequent rejoin. A failed read keeps the receipt available for retry, while a mismatched request clears the private details.

Current private refusals clear the request/option view and the student registration parent. Hidden, detached, replaced, closed and exited views suppress late responses and reattached confirmation controls. Private proofs, cursors and credit drafts are not stored in browser storage. The shared private decision session accepts waitlist-specific guidance and a guarded dependent-read callback; existing drop and section-change defaults retain their behavior. Staff policy, removal, queue allocation and bypass workflows remain separate from this owner-facing completion bundle.

The [connected waitlist recovery evidence](student-browser-qualification.md#owned-waitlist-request-and-decision-recovery-completion-bundle) includes a lost accepted join reply followed by genuine cancellation, an earlier competing request and rejoin at place two. Exact original replay preserves the newer queue and all academic/financial facts. Another continuation holds an accepted owner request page while a later actual outsider context read receives 403; releasing the older response cannot refill the cleared view. This injects request authentication and does not change institutional ownership. Existing protected waitlist/registration writers, receipt formats, FIFO policy and the single journal remain unchanged. Broader priorities/offers, held-seat policy, larger/long-lived queues, staff lifecycle recovery, native contention, retention and institutional/manual acceptance remain open; Pell remains separate.


## Recover registrar prerequisite exceptions

**Students → Prerequisite exceptions** keeps section searches and page cursors in the open drawer. Retry an unavailable search locally or submit a different query; an earlier reply cannot replace the newer results. Section pages contain at most 20 rows. Narrow the search after 50 successive pages. Choosing another section deliberately starts a separate draft.

An unavailable current-source read, review or curated-history read keeps the unfinished reason and local expiry, including an explicitly blank expiry. **Back to edit** and **Back to exception** preserve those inputs. **Refresh exception source** reads current applicability and revision while keeping the proposal. A definite review/confirmation refusal requires that source refresh before another review. An inactive or non-primary pursuit keeps readable decisions/history but cannot author a new approval. Expired or otherwise inapplicable approvals remain distinct from an absent exception.

Approval/renewal requires a valid expiry; a blank expiry never silently becomes revocation. **Review revocation** deliberately submits null and still requires a reason. Local expiry is converted to an explicit whole-second UTC timestamp accepted by the existing server contract; fractional seconds previously prevented actual browser approvals. Nonexistent local times are refused instead of silently shifting the requested time. Unicode reason boundaries follow the server's trimming contract and the raw edit remains available on return.

Review binds the original pursuit and section, the current stream and revision, the before-and-after approval, the expiry and the reason. The review shows a **Prerequisite decision reference**. **Confirm exception** freezes the exact command. If the reply is lost, **Check saved prerequisite decision** reads the original decision without resubmitting. A missing receipt leaves confirmation unresolved. Check again or use **Retry original request** to resend the same reviewed command. Drawer exits and proof-changing actions stay locked while confirmation is uncertain. A definite refusal instead requires a fresh source and review. Drafts and proofs stay in page memory, outside browser storage.

After acknowledgement, the screen shows the original approval/revocation receipt and separately reads **Current exception**. If this read is unavailable, retry only the read; do not submit an acknowledged decision again. A recovered original approval can correctly appear beside a later current revocation. Its original receipt does not reactivate the approval. Likewise, retrying an original revocation must not revoke a later approval. Receipt operation, status and version must match the reviewed decision before acknowledgement is displayed.

**History** uses curated 20-decision pages, fixed cursors and bounded continuation. A failed page retries its exact cursor; returning to the editor preserves the draft. Decision order, approval shapes, times, reasons and continuation cursors are checked. Malformed or mismatched source, review, receipt or history data clears the private screen. Keyboard focus remains within the drawer after source/history navigation, including Escape-to-close when no confirmation is pending. The existing independent exception/student duties, CSRF, privacy/no-store responses and sole protected journal remain authoritative.

The [connected qualification](student-browser-qualification.md#registrar-prerequisite-exception-recovery-completion-bundle) exercises genuine approval, registration/billing, revocation, early removal, renewal and original retries, plus stale renewal, unavailable acknowledged-save reads and actual independent-duty loss. An exception continues to waive only the prerequisite requirement: holds, seats, timetable rules, co-requisites and every other eligibility decision remain enforced. It creates no earned prerequisite coursework. Broader institutional override rules, native contention/replay, retention and independent accessibility/privacy acceptance remain open; Pell stays separate.


### Find the original prerequisite decision

In the same student program and section, choose **Find a saved prerequisite decision** and enter the reference shown during review. The finder verifies the original operation and returns its approval or revocation, version, recorded time and original expiry when applicable. It omits reasons and review proofs. Only the registrar who confirmed the decision can retrieve it, and that registrar must still have both prerequisite-exception and student-read duties.

Use **Compare current prerequisite exception** on the saved receipt to see whether the exact section and pursuit still have an exception. If the current read fails, retry the comparison while keeping the original receipt in view. A mismatched response clears the private details. **Read current prerequisite exception** also opens the current eligibility view. Reopening an earlier approval does not reactivate it after revocation or change an enrollment or charge. The saved-decision reader does not submit another registrar command. See the [connected qualification](student-browser-qualification.md#saved-prerequisite-decision-recovery).

## Recover a billed enrollment and its academic and billing views

Use this procedure when one tracked, billed enrollment cannot be read because its current enrollment, academic-credit, balance, or posting views are missing or damaged. Use the original **enrollment ULID**, not the student, section, credit, or account ULID.

```sh
php codex sis:projections:registration --enrollment=ENROLLMENT_ULID --json
```

1. Preserve the incident evidence and verify the journal before planning recovery. Inspection writes nothing. `needs_reconciliation` means the selected views disagree with the retained evidence. A failed check is not a reason to submit another registration or create another charge.
2. Drain writers and enter stable maintenance. Run the same command with `--apply`. One transaction authenticates the enrollment, credit, and account streams and the receipts referenced by their events. It verifies the student, section, original course and publication, account, original fixed or per-credit price, and reversal evidence. It repairs only the selected current enrollment and credit rows and their credit bindings, plus the selected term account’s disposable balance, posting rows, and posting checkpoint. It does not append events, reissue notices, charge, refund, or touch payment providers.
3. Repeat inspection and expect `ready`. Verify the authorized registration and academic reads and the term balance. An original accepted retry should return the original result without modifying records. An actual correction or withdrawal must use its normal authorized workflow. An early-dropped enrollment stays removed, including its academic-credit view. Its verified reversal still contributes to the reconstructed balance.

Do not apply if routing or support evidence is missing, the selected projection version disagrees, the journal or an operation receipt fails verification, or an unexpected live row remains for a removed enrollment. A missing or damaged receipt can report `failure_stage: operation_receipt`. For those cases, preserve the source and follow the [emergency recovery runbook](emergency-history-recovery.md). This is not a rebuild for untracked or audit attempts, section-wide routing or decision indexes, cross-term corrections, unsupported financial settlement adjustments, or a substitute for a verified backup. It uses a shared replay allowance of 500 events by default, at most 2,000 with `--events`, four MiB of decoded replay, five cooperative seconds, and no more than 2,000 posting rows. Set deployment statement and lock timeouts for database waits.

The isolated PostgreSQL run passed two cases with 26 assertions. It covered fixed-fee and fractional per-credit registrations, a missing receipt, atomic rollback, exact original retries, and no resurrection after a genuine early drop. See the [native qualification](native-workflow-qualification.md#coupled-registration-credit-and-billing-projection-recovery) for the test setup.

## Recover registration and academic-credit routing indexes

Use this when the protected enrollment and institutional academic-credit streams are intact but the routing that locates them is missing or wrong. Supply both original ULIDs from retained evidence such as an earlier verified case export or the independent journal. A damaged lookup row can suggest where to look, but it is not proof that the attempts belong together. If either reference is unknown, keep the record isolated for verified discovery rather than trying unrelated references.

```sh
php codex sis:projections:registration-routing \
  --enrollment=ENROLLMENT_ULID --credit=CREDIT_ULID --json
```

Inspection writes nothing. If the command reports `needs_reconciliation`, preserve the original evidence, drain writers, enter maintenance, and rerun with `--apply`. Repeat inspection and expect `ready`. The repair verifies the two recorded histories and all receipts referenced by their events. It uses the original academic event’s enrollment linkage, the retained offering publication and credit selection, and the recorded section decision order. It restores only the selected registration route, ordered decision rows, retained offering binding, and academic-credit route, including a retained earned-CEU value if recorded.

An unrelated claim on the same enrollment or decision slot, an unexpected decision row, a mismatched pair, and a damaged journal or receipt stop recovery. The tool does not copy a competing attempt, reconstruct the whole section, or guess earlier unrecorded history. It does not alter enrollment, academic or billing facts, recreate a notice, or bring back an early-dropped enrollment. If the current views are also damaged, recover routing first, then inspect with [billed-enrollment recovery](#recover-a-billed-enrollment-and-its-academic-and-billing-views) while still in maintenance.

This procedure uses a shared replay limit of 500 events by default, at most 2,000 with `--events`, up to four MiB of decoded replay, and five cooperative seconds. A selected enrollment must have fewer than 1,000 indexed decisions. Set database statement and lock timeouts. The operator must verify the affected authorized readers before reopening.

The isolated PostgreSQL run passed four routing and coupled-projection cases with 58 assertions. It restored missing and misrouted rows, refused a mismatched pair, an occupied decision slot and a missing original receipt, and rolled back an injected decision-insert failure. It also verified that routing repair can run before a separate current-view repair, that an early drop remains removed, and that a recorded CEU award remains available after rebuilding its lookup row.

For an early-removed enrollment with a saved archived correction, reopen the original
[registered-credit receipt](#review-a-correction-to-an-early-removed-attempt) or
[CEU correction receipt](earned-ceu-records.md#find-retained-ceu-decisions-after-early-removal)
by reference after repair. The SQLite and PostgreSQL recovery checks verify that the original
receipt and correction history reopen after a later registration. They also verify that the
replacement enrollment, the current academic record and the original charge outcome remain intact.

## Recover a section waitlist view

Use the original internal section ULID to inspect a broken waitlist without writing.

```sh
php codex sis:projections:waitlist --section=SECTION_ULID --json
```

If inspection reports `needs_reconciliation`, preserve the source and drain writers. During maintenance rerun with `--apply`, then reinspect for `ready`. The command authenticates the section waitlist journal and the original receipts referenced by its events. It rebuilds the encrypted queue state and affected entry views, including original order, recorded statuses, accepted enrollment links and retained credit selections. It leaves healthy rows alone, never allocates a seat or charges an account, and never recreates a dismissed update.

A damaged receipt, conflicting entry ownership or position, unexpected row, incomplete replay or changed recovery boundary stops apply. Preserve the source for review. A section with no tracked waitlist cannot be reconstructed from current rows. This repair does not restore enrollment, billing, external messages or the journal itself. It uses at most 2,000 replayed events, four MiB of decoded data and five cooperative seconds. Set database statement and lock timeouts for deployment use.

The isolated PostgreSQL case verified read-only inspection, refusal without an original receipt, rollback when an archived entry could not be written, and successful recovery without resurrecting an early-dropped enrollment or reissuing a dismissed update. An original accepted registration retry was harmless, and the next waiting student could register through the normal workflow.

## Restore a Person’s registration-hold views

Use the internal Person ULID to compare current hold rows with their recorded facts.

```sh
php codex sis:projections:restrictions --person=PERSON_ULID --json
```

Inspection writes nothing. Preserve the source, drain writers, and use `--apply` during maintenance when the selected core hold rows need repair. Reinspect for `ready`, then confirm the ordinary authorized hold reader and registration behavior. Recovery verifies the protected hold chain and original receipts and restores the recorded codes, dates and blocking flags. A later release stays released. It does not change offices, follow-up assignments or dates, notes, enrollment, academic credit, or billing.

If a recorded owning office is missing or disagrees with the protected decision, the tool refuses rather than guessing working ownership or resetting the office row. An unexpected or differently owned hold also stops the repair. Do not infer earlier holds from an unrecorded stream. For damaged protected history or missing office or note originals, follow the [emergency recovery runbook](emergency-history-recovery.md). Those originals are not rebuilt by this command.

## Restore published term and section drop policies

Use this procedure when a term’s drop policy or a section’s drop-policy override or return to inheritance is missing or damaged. Select the internal term or section ULID.

```sh
php codex sis:projections:drop-policy --term=TERM_ULID --json
php codex sis:projections:drop-policy --section=SECTION_ULID --json
```

Run the command for each affected scope. Inspect first. If the result is `needs_reconciliation`, preserve a matched backup, drain writers and repeat the selected command with `--apply` during maintenance. Reinspect for `ready` and verify the effective policy in the authorized term or section view. When a section inherits its term policy, inspect the term separately if its view also reports damage.

The repair verifies the publication sequence and original operation receipts. It restores the latest accepted version, dates, windows, and section inheritance choice. Earlier drops and withdrawal credits retain their original decisions. `unrecorded` means the command found no publication for the selected scope. For an earlier settings row, use the institution’s backup and change records to establish the pre-publication policy.

Isolated PostgreSQL passed **3 tests with 48 assertions** across policy repair and related enrollment recovery. The policy case covered repairs to a malformed term row and a missing section row, read-only inspection, refusal on a missing earlier receipt, rollback when maintenance ended, and effective inheritance after recovery. The focused local suite passed **28 tests with 255 assertions**.

## Restore prerequisite permission and revocation views

Use this procedure for a missing prerequisite approval or a current view that still shows an approval after a recorded revocation. Select the original permission **stream ULID**, available as `stream_id` in the authorized review or saved decision.

```sh
php codex sis:projections:prerequisite-permission --permission=PERMISSION_STREAM_ULID --json
```

Inspect first. For `needs_reconciliation`, preserve a matched backup, drain writers and rerun with `--apply` during maintenance. Reinspect for `ready`, then verify the authorized permission timeline and the current eligibility result.

The repair checks the original student, pursuit, and section, verifies every operation receipt and restores the latest accepted view. An approval retains its original expiry and course publication. A revocation restores the revoked state, including when an older approval remains in the damaged view. An already accepted registration retains its original enrollment and receipt. For a conflicting route or unverifiable journal, follow the [emergency recovery runbook](emergency-history-recovery.md).

Isolated PostgreSQL passed **4 tests with 69 assertions**, covering prerequisite approval and revocation recovery, drop-policy recovery, and billed registration recovery. The new cases verified read-only inspection, refusal on a conflicting route or missing original receipt, maintenance rollback, and original registration retry after revocation. The focused local suite passed **20 tests with 226 assertions**.
