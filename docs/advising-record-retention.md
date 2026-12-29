# Advising record retention

Advising working records are kept for the institution's retention period, then listed for staff review. They are
deleted only when a staff member approves it, and never while a legal hold is in place or the student is enrolled. The
default period is **five years** after the later of the student's last enrollment and their newest advising record.
Each institution can change it.

Open **Tools → Advising record retention** in the staff workspace.

## What is kept, what can be deleted

| Record | Kind | Under this retention |
| --- | --- | --- |
| Check-in conversations: next steps, private notes, responses, outcomes and their receipts (`sis_advising_checkins`) | Working CRUD record, encrypted | Deleted on approval |
| Advising appointments, including reschedules, attendance and corrections (`sis_advising_appointments`) | Working CRUD record, encrypted | Deleted on approval |
| Personal advising notices about check-ins (`sis_advising_updates`) | Disposable notice | Deleted on approval |
| Encrypted recovery copies of those check-ins and appointments (`sis_advising_recovery_copies`) | Recovery copy | Deleted on approval, so they cannot restore the records |
| Advisor assignment decisions (`student_advisors` stream and the `sis_student_advisors` projection) | Event-backed history | Never deleted here |
| Registrations, grades, standing, degree reviews and other academic or financial facts | Event-backed history | Never deleted here |
| Advisor availability windows, recurring patterns and booking limits | Office configuration, not about one student | Not covered |
| Audit entries (`advising.checkins_read`, recorded actions and similar) | Metadata only, no content | Kept under the audit retention |
| Saved static report captures | Captured metadata under report retention | Kept under report retention; conversation text, notes and responses are never report fields |
| Encrypted database backups | Backup | Kept until the backup rotation removes them |

Deleting removes content for good. The system keeps a **disposition record**: which kinds of record, how many, the
oldest and newest dates, the last enrollment, the retention period at the time, who approved it, when, and the reason
(encrypted). It holds no conversation, note, appointment detail or notice text.

## How the date is worked out

- **Last enrollment** is the latest end date of a term in which the student was registered (staff or self
  registered) or withdrew after attending. Dropped and cancelled registrations do not count. The dates come from the
  enrollment projection and the term calendar; nothing is recalculated from history.
- **Newest advising record** is the latest of a check-in's held, recorded, responded or resolved date, an
  appointment's end, or a notice's date.
- **Past retention** means the later of those two dates, plus the retention period, is today or earlier (UTC). A
  student with no enrollment is measured from the newest advising record.
- A student who is **enrolled now**, in a term that has not ended, is never listed.

Measuring from the newest record as well as the last enrollment keeps a conversation held after a student stopped
attending for the full period.

## The review list

A scheduled task (`sis:advising:retention --apply --limit=200`, hourly) examines a batch of students with advising
records and continues where it stopped, so every student is checked in turn. It lists students who are past retention,
not enrolled and not on a legal hold, and removes listings that no longer apply. It never deletes an advising record
and writes no history. Operators can run it by hand:

~~~sh
php codex sis:advising:retention --apply --limit=200
~~~

Each listed student shows their name, institutional ID, last enrollment, newest and oldest advising record, the date
they became past retention, and how many check-ins, appointments and notices there are. The list never shows record
content. Reading it records nothing.

## Approve deletion or keep longer

Choose **Delete records** or **Keep longer**, give a reason of up to 500 characters (and, to keep, how many more years:
1 to 10), then **Review**. The review checks the records as they are now. **Confirm** applies the decision once.

At confirmation the system checks everything again. It refuses the decision when:

- the student enrolled again, a newer advising record was added, or the retention period was lengthened;
- the number of records changed since the review;
- a legal hold was placed;
- the listing changed or is no longer waiting.

If the reply is lost, **Retry original request** sends the identical decision; it is applied at most once. A decision's
reference cannot be reused for a different decision.

**Keep longer** removes the student from the list until the extra years have passed. The next scan after that lists
them again if they are still past retention.

After deletion, the student's and staff's **Finished check-ins** page says "Older advising records were removed under
the institution's retention policy." Reports, calendar downloads and exports read the live records only, so deleted
records do not reappear.

## Legal holds

A legal hold keeps all of a student's advising records until it is released. Place one under **Legal holds** with the
student's institutional ID and a reason. A student on hold leaves the review list at once and is not listed again until
the hold is released. Release a hold with a reason. Both actions are audited, and reasons are stored encrypted. Only one
active hold per student is allowed. Placing or releasing again with the same reference returns the original result.

**Separation of duties:** the staff member who released a student's most recent legal hold cannot approve deleting that
student's records. Another person must approve it. They can still choose to keep the records longer.

## Permissions

| Duty | Allows |
| --- | --- |
| `sis:advising:retention` | Change the retention period, see the review list, approve deletion or keep longer |
| `sis:advising:legal-hold` | Place and release legal holds |

Both also need workspace entry (`admin:dashboard`) and `sis:student:read`, because the screen names students. Both are
protected permissions granted to no role on installation; grant them deliberately through **Roles & access**. Super
administrators hold them through their universal authority. Advising check-in, appointment and assignment duties do
not grant them.

## Settings

The retention period is a whole number of years from 1 to 50. Changing it is audited
(`advising.retention_policy_changed`) and checked against the version you opened. It applies to the next scan and to
every later approval.

## Audit entries

| Action | When |
| --- | --- |
| `advising.retention_reviewed` | A deletion or keep was reviewed |
| `advising.records_disposed` | Deletion was approved and carried out |
| `advising.records_kept` | Keeping longer was approved |
| `advising.legal_hold_placed` / `advising.legal_hold_released` | A legal hold was placed or released |
| `advising.retention_policy_changed` | The retention period changed |

## Migration

Migration `20261227000003_CreateSisAdvisingRetention` adds the policy row (five years), the review list, legal holds,
the decision records and the two protected permissions, granted to no role. It supports every PDO driver, is safe to
run twice, takes the access-state lock while adding permissions and refuses rollback. It deletes and converts nothing.

## Not covered yet

Appointment resources such as rooms, and external calendar invitations, are separate work an institution selects.
Approved deletion also removes the appointments' [reminder delivery records](academic-advising.md#appointment-reminder-email),
which hold no message and otherwise expire after 30 days. Retention of audit entries, report captures and backups follows their own schedules.
