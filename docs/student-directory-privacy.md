# Student directory privacy and FERPA notices

Students can record and rescind an online directory-information request. Authorized staff can record requests and rescissions received outside the portal or void an erroneous received record with a reason. Staff notices combine these protected sources with existing FERPA-coded restrictions. Staff can reconcile a legacy restriction against verified institutional evidence. Individual cases awaiting that evidence stay pending.

Independent transcript, grade-correction and posted-transfer processing use the student on the selected record. Initial transfer entry follows the selected recipient. The current roster, simple report and Report Studio CSV paths have been verified. Every staff worklist that lists students, applicants or people with a student record now offers the notice, as listed in [worklist coverage](#worklist-coverage). Disclosure paths that depend on an institutional decision are described under [disclosure outside the office](#disclosure-outside-the-office).

## Meaning and scope

FERPA permits an institution to designate certain information as directory information after the required public notice and opt-out process. A valid opt-out made during attendance continues after the student leaves unless rescinded. See the Department of Education's [directory-information guidance](https://studentprivacy.ed.gov/content/directory-information), [regulations, especially §99.37](https://studentprivacy.ed.gov/ferpa), and [former-student opt-out guidance](https://studentprivacy.ed.gov/faq/eligible-student-opted-out-directory-information-has-left-school-now-student-no-longer).

A directory-information opt-out is separate from ordinary authorization to access education records. This notice grants no disclosure permission and changes no legitimate staff access, registration decision, account, academic record, LMS synchronization or federal exchange. Institutional notice, designated information categories and lawful disclosures still require the institution's approved procedures.

## Read the staff notice

Open a student from **Students**. **Student directory privacy** appears at the start of the drawer and follows its known student context through connected tasks. Direct generic records carrying a student ID also select that student's notice. Independently opened transcript-processing screens resolve the actual request before selecting current privacy, as described below. The identity printed in the notice identifies its scope.

| Notice | Actual source |
| --- | --- |
| FERPA directory restriction recorded | An online or externally received request is current, or an active FERPA-coded restriction matches its protected restriction history. |
| FERPA-coded restriction needs history review | A FERPA-coded row has no verified placement. A later observation during another hold decision does not establish its origin. This includes rows with end dates, and an unverified end date does not prove rescission. |
| FERPA-coded restriction is not active today | The protected legacy record's dates are scheduled or ended. This describes that record; it does not independently establish a valid student rescission or release authority. |
| No current FERPA directory restriction is recorded | No current online/external request or current FERPA-coded source is recorded. Earlier decisions remain in history. This does not authorize disclosure. |
| Privacy status is unavailable | Authority, source integrity, audit, replay budget or transport did not permit a verified result. Check with the registrar before directory disclosure. |

The separate **person-directory privacy setting** is displayed when restricted. Its default value is not evidence that a student requested a FERPA opt-out. An inactive student record does not remove a recorded restriction. The application clock's date/timezone controls the displayed status date; legacy end dates are inclusive.

Choose **Refresh privacy status** before relying on an earlier notice. Opening another known student task obtains a fresh read. The notice clears its own private identity on denial/failure, ignores detached or superseded responses, and uses no browser storage. It does not display private office notes, reasons, holding-office details, restriction identifiers or raw events.

## Record your online choice

With your own student account, open **Personal information** → **Your directory-information choice**. Prospects without a student record do not receive this control. An inactive student record retains both the choice and this owner-only access while the account can sign in.

1. Read your current online choice and any separate FERPA-coded record notice. The default person-directory setting does not count as an online request.
2. Choose **Request directory restriction**, read the explanation, check **I have read the explanation and confirm this choice**, then choose **Confirm directory restriction**.
3. The current status refreshes after acceptance. This request has no automatic expiration and creates no registration or financial hold.
4. To change your mind about that online request, choose **Rescind my online request**, read and explicitly confirm its separate explanation. The earlier request remains in protected history. You can make a new request later.

An online rescission removes only the online election. It does not release or rewrite a separately recorded registrar restriction, including a legacy row requiring review. The separate-record notice remains; contact the registrar about its evidence and any remaining restriction. Neither a rescission nor absence of a current flag grants disclosure permission. The institution still needs its own directory-information designation, notice, lawful disclosure procedures and acceptance of the full workflow.

The portal also shows whether a request received outside the portal is current or rescinded. Your online choice does not remove that separate received record. It shows no private evidence reference, policy reference or staff reason; contact the registrar about that request.

An interrupted submission or required current-status read keeps **Retry original request**, with the original command unchanged. Refresh and cancellation remain unavailable while acceptance is uncertain. Changed/stale records require a new read and explicit confirmation. See [confirmation recovery](#recover-a-privacy-choice-or-received-record).

## Record an externally received request

Staff need current `sis:student:read` and `sis:person:manage` duties. Existing canonical-person safeguards also protect a super-administrator's person record. This is a person-privacy receipt task; it grants no office-hold, registration or financial authority.

1. Open the actual student and, after its privacy status loads, choose **Received directory requests** in the privacy notice. Read the named identity, separate online/legacy statuses and the current received record.
2. Select **Record received request**, or **Record received rescission** when a received request is current. Choose the actual **Date received** and **Evidence source**.
3. Enter a **Private evidence reference**, **Institutional policy reference** and **Reason for recording or correcting this receipt**. Retain the original actual evidence in approved private institutional custody; this task records references and a staff attestation, not uploaded document contents or automatic verification of a policy/document.
4. Check **I verified the student’s actual request or correction evidence and the applicable policy**, then choose **Review received record**. Read the normalized action, date, references and reason. Editing a draft field invalidates the review.
5. Choose **Confirm received record**. Read the refreshed current context; the staff student notice follows the combined current sources.

**Date received** cannot be in the future or precede the surviving received record being changed. It records actual receipt evidence. The event's effective time is the server's recording time; a past received date does not manufacture earlier system enforcement or an earlier historical event. Inactive student status does not remove the record.

For an erroneous current received record, choose **Void the current received record**, provide correction evidence/policy references and a reason, and review/confirm explicitly. Void targets the current surviving external decision, preserves it in protected history and restores its previous external state. Voiding a rescission can restore the preceding restriction. Void is not a claim that the student rescinded a request. It changes no online choice or legacy hold; older/superseded received decisions cannot be targeted out of order.

An uncertain confirmation locks the reviewed draft and offers **Retry original request** with the exact original proof/input, including when acceptance succeeded but its required current-context read failed. A definite refusal retains working fields and requires **Refresh received-record context** before another review. See [confirmation recovery](#recover-a-privacy-choice-or-received-record).

## Recover a privacy choice or received record

Owner requests/rescissions and staff received requests/rescissions/voids retain one original command until both its accepted receipt and a verified current read are available. **Retry original request** repeats that operation, complete input and, for a received record, original review proof. A later independent request, rescission or void remains current; recovering an earlier receipt never reapplies its outcome. A current read may show a newer decision, but cannot establish completion using a version older than the accepted receipt.

During an unknown submission or accepted-command/current-read failure, fields, review, refresh and cancellation stay locked. Staff drawer close/Escape and task exits remain guarded. Owner page links stay on the profile and return focus to the recovery message; opening another modal cannot replace the pending work. Retrying is a deliberate keyboard-accessible action. These controls do not persist commands or private evidence in browser storage.

After a definite owner refusal, **Refresh privacy status** obtains fresh context before another explicit choice. For staff, **Refresh received-record context** is distinct from the header's read-only **Refresh privacy status** notice. It rereads the received record while retaining the exact raw evidence/policy/reason fields, date, method and attestation. An unavailable refresh retains the draft and keeps a fresh review disabled. A successful refresh against the same surviving external record permits a new review with current identity/version/operation references.

If the surviving external record changed, a correction draft cannot silently target the newer record. The screen retains the draft, explains the changed source and offers **Discard draft and read current received record**. That explicit action starts from current evidence; choose and review the intended receipt action again. It does not transfer a reviewed void or reason to a different request automatically.

Denied owner/staff reads clear private choices, references and confirmation controls. Received-task denial also clears the named parent privacy notice. An unavailable initial read offers a local retry; detached or closed responses and controls cannot restore earlier context. Staff and owner authority, framework CSRF, private/no-store responses, mandatory audit and the existing protected source checks still govern every server request.

The [connected recovery qualification](student-browser-qualification.md#privacy-choice-and-received-record-recovery) includes later online rescission, a separate received restriction, a received rescission followed by a reasoned void, a separately accepted correction and revocation of person-management authority. Original receipts preserve later privacy, grade, enrollment, credit and account facts. Staff can also use the [legacy restriction review](#reconcile-a-legacy-directory-restriction). Individual legacy records stay pending until staff verify the institutional evidence. Broader disclosure coverage, institutional policy and retention, and independent acceptance remain open.

### Find the original online privacy choice

Keep the **Online privacy choice reference** shown before confirmation. After an interrupted reply
or current-status read, choose **Check saved online privacy choice**. The result shows the original
request or rescission and its effective time without resubmitting the choice. An unavailable
receipt does not establish that nothing was saved. The original command remains available for retry.

To reopen a receipt after closing the profile or tab, choose **Find your saved online privacy
choice** under **Your directory-information choice**. Only the submitting account that still owns
the student record can read it. This lookup does not disclose records received by the registrar.
**Refresh privacy status** loads the current online choice and any separate restrictions. Reading
an original request does not reinstate it after a rescission. Reading a rescission does not remove
a separate registrar restriction. The lookup is audited and records no new choice.

### Find the original received privacy decision

Keep the **Received privacy decision reference** shown in the registrar review. After an
interrupted confirmation or required current read, **Check saved received privacy decision**
reads the original request, rescission or void without resubmitting it. An unavailable result
keeps the original confirmation and retry available.

After reopening **Received directory requests** for the same student, choose **Find saved received
privacy decision**. The lookup keeps unfinished review fields in place. It requires the original
submitting registrar and current student-record read and person-management duties. The receipt shows
the accepted action, recording time, method and the receipt date when applicable. Reasons, policy
and evidence references, and online choices are excluded. **Read current received privacy record**
reads the current status separately after recovery. The lookup is audited and does not reapply a
request, rescission or void.

## Privacy in student degree workspaces

Opening **Degree requirements** now gives the full-width student workspace its own **Student directory privacy** notice. The notice follows that explicit student through requirement assignment/history, current or combined progress, academic work/calculations/placement, attribution/reuse, substitutions and other exceptions, specialization reviews and recorded-progress readers. The loading notice contains no inherited name. A successful student-scoped academic response verifies the context before the independently protected privacy reader supplies the name/status; a response naming a different student is refused.

Local drilldowns retain the same notice and its displayed status date without another privacy or academic read. **Refresh privacy status** deliberately reads current choices. Starting another student/pursuit entry, closing the workspace or opening a reference/catalog tool clears the earlier scope. Catalog authoring and reusable definitions acquire no student notice. Late privacy or academic replies cannot restore a closed student workspace over a reference view or populate another student context.

Denied academic context clears private fields/comparisons and named privacy content, invalidates pending requests and uses the translated generic denial. An available explicit academic-read retry must verify its source again before restoring the notice; old pending replies cannot perform that recovery. New decisions still need their own fresh review and independent duties. Denied/unavailable privacy-status reads remain distinct from academic authorization, grant no disclosure permission and create no academic hold. Session expiry retains the normal sign-in redirect. A scoped role without `sis:student:read` sees an unavailable notice and makes no privacy-status request; no broader permission is inferred.

The [connected substitution/privacy bundle](student-browser-qualification.md#substitutions-retained-evaluations-and-degree-privacy-bundle) verifies a fictional owner's restriction during substitution approval, retained progress and eligibility, and later revocation.

### Temporary catalog degree audits

In the degree or specialization builder, **Test with a student** shows a current directory privacy notice after you select a verified student pursuit. Search results carry no privacy notices. The selected student remains attached through the temporary result, combined components and course-group placement. The trial verifies the selected student, pursuit and audit source before displaying academic details. A substituted result or denied privacy refresh clears the private comparison and returns to test setup. Returning to the builder retires the notice and keeps the unsent curriculum draft. The trial saves no result, publication or student decision.

## Privacy during service-fee and payment review

In **Application and transcript fees**, choose **Check directory privacy** for a transcript fee or for an application fee when the applicant already has a student record. Only the selected notice loads. **Close privacy notice** returns focus to that fee. An application quote keeps its original program and term. The current student link is checked separately for staff with student read access, including when matriculation happened after assessment.

After [finding a recorded fee decision](service-fees.md#find-a-recorded-fee-decision-after-closing-the-tab) on a person record, staff with student read access can choose **Check directory privacy** on the receipt. This checks the current student linked to that person. Changing the reference or clearing the receipt closes the notice. The student's current privacy choice is separate from the original financial decision.

When [opening a fee from a journal](service-fees.md#open-the-original-fee-from-reconciliation), staff with student read access see the notice for the student and person on the verified fee. Returning to the journal removes the notice. The journal link carries no student or person identity.

Opening a fee, entering a payment, waiver or completed refund, and reviewing the decision each load the current notice for the associated student when authorized. Staff payment activity must match its source account or fee and the original student. Refreshing or changing the activity page clears the old notice and checks current privacy after the requested page is verified. The notice stays cleared if that read fails. Receipt resend review keeps the verified student in view. A conflicting payment target or revoked access clears the private results and return controls. A directory restriction does not authorize or prevent a financial decision.

## Privacy during transcript processing

On **Transcript requests**, choose **Check directory privacy** beside the request reference. Only that student’s notice loads. **Close privacy notice** returns keyboard focus to the selected row. A page change clears the notice. Opening the request checks that its student still matches the row before showing request details or processing controls.

Choose the actual request. **Student directory privacy** appears above its task navigation, even when the request was opened directly from the office worklist. Request details, preparation review, prepared-document review, delivery entry, refreshed delivery checks and delivery confirmation each resolve the request's current student metadata before selecting the notice. The loading notice has no student name. A previously opened student's header is never used as evidence of a transcript's identity.

The privacy notice describes the current canonical student and directory choices. An earlier prepared document keeps its historical name, institutional ID and academic facts. Those labels may differ from the current notice. Privacy is an operational staff notice and is not printed into or used to regenerate a retained PDF/HTML original. A directory-information restriction, lack of one or a failed status read does not replace the institution's separate transcript release authorization, recipient checks or explicit preparation/delivery confirmations. Refreshing status creates no hold and records no delivery.

The connected transcript workflow verifies that an owner restriction recorded after
preparation changes the current staff notice while the private HTML and PDF retain
the exact prepared bytes.

Staff who can read only request metadata receive an unavailable privacy notice and the existing explanation that academic document work needs student-read authority. The screen makes no student-status or academic read for that account. It grants no permission to obtain the flag. An authorized reader can use **Refresh privacy status** to check again after an ordinary status-read failure.

Missing, malformed or mismatched request/student/document context removes the named notice and processing controls. A change in the student associated with a delivery draft or review cannot relabel that evidence for another student. Context denial clears private details and invalidates pending work; a delayed preview or reply cannot restore the old screen. Close and reopen the actual request after resolving context access or source problems. Closing begins invalidation immediately, including during the drawer's closing animation. Transcript setup is institution-wide and does not inherit a student's notice.

The additional metadata/status requests use the existing authenticated private endpoints and their current permissions. They do not write a privacy election, change a restriction severity, alter a transcript artifact, grant disclosure authority or add browser persistence. Other independent worklists and export/disclosure paths remain under the open FERPA roadmap parent.

## Earlier restrictions that need review

A recorded observation of a pre-existing hold confirms what the system saw on that date. It cannot establish who placed that earlier restriction or why. An unrelated hold, office change or online rescission cannot supply missing evidence. A separately recorded active restriction still appears as restricted. The student profile and **Received directory requests** also flag unresolved earlier evidence alongside that active restriction.

Check the institutional evidence before relying on an earlier date. Use the received-request process for a verified request, rescission or hold decision. The original hold and its effects stay recorded. If a scheduled restriction takes effect while a student is reviewing an online choice, refresh the current status before submitting again.

When the retained institutional record verifies an actual student request, open
**Received directory requests**, choose **Record received request**, and use
**Retained institutional record** with the original receipt date and private evidence reference.
Use the corresponding rescission action for verified rescission evidence. The saved
receipt governs the separately recorded request. An unresolved historical placement
still needs review. Route any correction to the hold itself through the authorized
restriction workflow.

## Application review

In the follow-up and withdrawal queues, choose **Check directory privacy** on a single application. The queue reads the notice only on request, with both admissions management and student read access. The check follows the application to its applicant and current student record. If no student record is linked, the notice says so. Close the notice to return focus to the selected button. Changing the filter, page or selection clears the earlier notice. Opening the application reads its current context again.

The notice and its access audit are checked together. A changed application-to-Person link or a lost admissions duty during the read stops the notice and rolls back the read audit.

During assisted intake, select a person to check their current notice. This read requires admissions management, person management and student read access together. A person without a linked student has no student notice. Changing applicants clears the earlier notice, receipt lookup and unfinished answers. Changing the program or term also clears unfinished answers. Returning to setup with the same selections keeps the draft while that form and fee reference remain current.

Open **Admissions → Applications** and select the application. Staff with both admissions management and student read access see the current student directory notice when the applicant already has a student record. A person can have a student record before the selected application reaches matriculation. Staff without student read access receive no student reference in the review response.

The notice checks the linked student and applicant together. It follows that application into its review tasks. Opening an unrelated application removes the earlier notice, even while the next review is loading. If the selected review or its answer read loses access, close the cleared drawer and reopen the application after access returns. A missing or unavailable notice gives no permission to disclose information.

The documents panel keeps that application context. Downloads follow the separate
document access and safety checks and return the original scanned file bytes.

## Person workspace and contact details

The staff contact editor checks the person identified by the current contact response before displaying contact fields or opening the directory notice. The same check applies when reloading contact information after a save.

When you open a person with one linked student record and have student read access, the workspace checks the current directory notice. Opening contact information, educational background, profile corrections, history, photo, notifications, sign-in or institutional ID tasks from that person checks again. Refresh the notice after a change. Refreshing preserves your contact draft. A separate general directory setting can still restrict sharing after an online rescission.

The person and linked student must match on the server and in the response. A mismatched person or student link closes the affected view. With multiple student records, open the specific record under **Academics** to verify the notice. The person view leaves the status unavailable. Staff without student read access receive no student notice through this path.

## Student records and program pages

Search **Students** or **Student accounts** and choose **Check directory privacy** on one row. This reads only that student’s notice. A different search or opening a record clears the comparison. If access is denied while loading additional results, the search and earlier rows are cleared. **Check account history** uses the verified term account’s student for a fresh notice.

Opening a student first verifies the requested record and its person reference. A failed read offers **Retry student record**. A response for another student closes access to the record without requesting linked details. If a program page fails to load, the last successful page stays visible. **Retry program page** repeats the requested page and updates navigation only on success. **Retry registration list** reads the same continuation without registering, moving or dropping a student.

If the student record, program page or registration list denies access, the drawer clears the named record and its actions. Open the student again from the directory after access returns.

## Registration records

If access is denied in registration history, reinstatement, enrollment load or registered-credit corrections, the drawer removes student navigation and clears the private controls. After access returns, reopen the student and check the original attempt using its reference.

In **Plan registration**, staff and student reviews verify the selected student and the complete set of sections before showing charges. Each row must belong to the selected student. The staff drawer keeps that student’s privacy notice through schedule selection, section changes, course drops and saved receipts.

For saved course registration, schedule, section change and drop lookups, an unknown reference leaves the field available for correction. If the server returns a different student, a different decision, or a denial of current access, the drawer clears the reference, student notice and return controls. Reopen the student record after access is restored.

### Archived marks and registration history

The staff registration history drawer verifies the requested student and enrollment before loading the student’s current notice. The drawer clears the prior notice as it loads another page or exact enrollment. The verified notice stays visible when comparing an archived score or attendance mark, recording a decision or looking up a saved receipt. Loss of access or a response naming another student clears the private history and its controls. The related browser drill used a fictional student’s own restriction and verified that the archive and working marks remained intact.

## Academic standing and advisor assignments

A standing review shows privacy for the selected student after the current record loads. A fresh read after access returns starts with the recorded periods and an empty reason. Staff can refresh the privacy notice during an advisor assignment edit without discarding dates or the draft reason.

A staff history check opened from a waitlist row, a grade, a posted transfer award or a program decision checks the selected student’s current directory notice again. Returning to a section queue clears the individual notice. A support result does not include the student’s name or directory status.

When access to standing, advisor assignments or a history check is denied, the drawer clears the student name, current privacy details and named navigation. Reopening a record requires a new authorized read.

## Advising follow-up

In **My advisees**, open **Check directory privacy** on the student’s row
or in **Program and degree progress**. The notice loads only when opened
and requires a current advisor assignment for that pursuit and separate
student-read permission. A worklist refresh closes the row notice even if the
refresh fails. Refreshing the notice after the assignment ends clears its
identifying details.

Staff can refresh the privacy notice on a student’s appointments or check-ins without losing an unsent draft. Loss of advising access clears the private task, the notice and the return to the program. After access returns, reopen the student and select the program again.

Appointment and check-in pages identify the student and program pursuit selected for the request. The browser checks both before showing any records, including when opening one appointment from a calendar or one check-in from a notification. Check-in list reads verify the bounded page again after the access audit. A concurrent change requires a refresh.

## Hiatus and prerequisite decisions

In **Registration → Hiatus history**, choose the student and open the history. No individual notice is attached to the chooser. The selected student supplies the privacy context for recording a hiatus, reviewing its course effects, reopening the case, correcting an end date, voiding a record and reviewing readmission. Compare the notice with the student on the history or review before disclosure. A registration-only user without student-read authority gets the unavailable warning.

A history page for another student, a different case or a mismatched review clears the private task and return controls. The readmission receipt must match the selected hiatus and operation. A missing receipt after an interrupted confirmation can still be checked again.

In **Students → Prerequisite exceptions**, the notice follows the student while the exception is scoped to the selected pursuit and section. Losing access during a history read clears the notice, private draft and return navigation. Restored authority requires a fresh lookup.

## Waitlists

Staff with `sis:student:read` can select **Check directory privacy** for one student in **Section waitlist** or **Bypass decision history**. The queue and history do not request directory notices for the whole list. Returning reloads the same page and focuses the entry if it is still present. Bypass history retains its original upper position.

A removal, priority bypass or single registration opens the selected student’s current notice. Finding a saved bypass by reference checks privacy for the student on the verified receipt. A denied decision clears the student context. The privacy notice neither changes queue priority nor authorizes a registration.

## Group registration and graduation

Staff with student read access can choose **Check directory privacy** on one selected student or reviewed registration, or on one graduation candidate before or after group review. The notice makes a fresh request for that student. Switching students clears the previous notice. **Close privacy notice** returns keyboard focus to the originating button. A failed read gives no assurance that disclosure is permitted.

Checking privacy preserves the group selection, credit choices, charges and graduation reason. Neither the notice nor its result goes into a confirmation. When a registration receipt retains the reviewed names in the open task, the same control checks current privacy beside each saved registration. A batch reopened by reference numbers its history links and privacy controls in saved order. With student read access, check one numbered entry to see the current verified identity and notice. Closing the notice restores focus to that entry.

If the selected students or section change while a registration review loads, review the new selection. If credits change during a review refresh or an unsuccessful receipt lookup, the latest input stays in the draft and confirmation requires a fresh review.

## Privacy during individual roster grading

Staff with `sis:student:read` can open **Check directory privacy** directly from any roster row. The notice checks only the selected student and opens on the current page. **Close privacy notice** returns keyboard focus to that row. Changing the page or filters clears the notice and retires downloads from the old view. Teaching access alone does not grant access to directory restrictions. The private roster CSV contains the authorized columns. Use the institution’s release procedure before sharing it.

If a roster page fails to load, **Retry page** repeats the same cursor and filters. The last reviewed rows stay visible with actions paused. **Keep current page** restores its actions, and exports still verify the reviewed roster revision.

Before rendering rows, the roster verifies that the response identifies the selected section, cursor and filters. A mismatch clears the roster and its export action.

Open **Grade & attendance** for a roster student. Check the name and institutional ID in **Student directory privacy**. Individual score entry, attendance and mark corrections, final-grade review, program selection, confirmation, grade history and related academic corrections use the selected student's ID. **Earned CEUs** opens the enrollment identified by the grading review. **Back to record** reloads grading choices and the privacy notice.

If access is denied while reading the individual gradebook or saving a score or attendance mark, the drawer clears private details, including the student’s name in the navigation.

Assignment, attendance and initial final-grade worksheets and class certification rosters include **Check directory privacy** for staff with student-read access. The read-only notice follows one selected row at a time. **Close privacy notice** returns focus to that row without changing marks, reasons or acknowledgements. A retained certification shows the current privacy notice independently of its original academic facts.

A denied class worksheet read, review or save clears the entire roster, including filters and working marks. A batch stops at the refused request. If posting had started, the alert shows the number of confirmed saves. Reopen the worksheet with authorized access and check the current records before resuming.

In **Review ungraded**, each new student gets a fresh notice. The queue clears the previous notice while selecting the next student and when the pass ends.

## Privacy during Moodle grade intake

The [Moodle grade intake worklist](moodle-grade-intake.md#collect-and-review-course-totals) offers a current privacy check for one result at a time. The selected notice clears on paging and navigation. Imported result and confirmation views verify the selected candidate and student before displaying grade details and current directory privacy.

## Privacy during Moodle account review

From the person record, **Create a Moodle account** shows a current directory notice for the linked student when staff also have student-read access. The account details must match the selected person before the notice loads. **Refresh request status** clears the old notice while checking the same person, and a failed read leaves it cleared. A mismatched or denied response removes the private account details and actions.

**Moodle account link** checks the person before showing the linked student’s notice. The review and approval must match both the selected person and the Moodle user ID. A mismatch or loss of authority clears the identity, current notice and controls, leaving a generic privacy warning. If confirmation is interrupted, **Refresh saved link** reads the saved decision and refreshes privacy without repeating approval.

## Privacy during independent grade correction

Open **Students → Grade corrections → Review request**. The selected request's verified current student identity selects **Student directory privacy** above the review. The queue itself and institutional grade policy have no individual student's notice. An unrelated student previously opened in the drawer cannot supply this case's privacy context.

The notice refreshes for the decision confirmation and **Change review**, while the decision draft stays in memory. Review responses identify their actual request and student; mismatched or malformed context clears the named notice and protected decision controls. Denial of the case, review or confirmation removes private request/decision details. An expired sign-in follows the existing login redirect. Closing or replacing the drawer invalidates pending responses immediately, including during its closing animation. Editing a decision while its review is pending requires a new review of the current draft.

An unavailable privacy read remains explicit and grants no disclosure permission. It does not manufacture an academic hold or replace independent grade-correction authority, second-person approval, source checks or confirmation. An uncertain confirmation retains the exact original proof for retry. No privacy choice, grade or enrollment is written by reading or refreshing the notice; the existing owner privacy and registrar academic commands retain their own protected histories.

The [connected browser journey](student-browser-qualification.md#privacy-through-independent-grade-approval) follows a real owner request through a different registrar's grade approval, discarded successful reply/retry and owner rescission. Separate fictional-response browser checks cover denied/mismatched context, changed drafts, delayed case/review/confirmation/privacy responses, close animation, 320-pixel reflow and enlarged text. Other worklists and disclosure paths remain open.

## Privacy during initial transfer entry

From a reviewed transfer equivalency, choose **Award transfer credit**, then select the actual **Student**. The current directory-privacy notice follows that selected recipient. Catalog and unselected entry screens show no inherited student notice. Searching recipient choices does not itself change the selected student. Selecting another student replaces the notice and clears the earlier academic review and receiving-program choices; selecting the empty choice removes the notice. Late privacy replies cannot restore the previous recipient.

**Review student academics** checks the selected student's actual private record before requesting the transcript. A mismatched profile or denied profile, transcript, receiving-program or publication-continuation read clears the private task and named notice. Closing invalidates pending work immediately; a late setup or academic reply cannot reopen the drawer, continue an earlier student's transcript read or populate another recipient's review.

**Refresh award setup** retains the supported draft and explicit receiving pursuit while refreshing the selected student's notice. During an uncertain award result, the recipient and other instruction fields remain locked and **Retry original confirmation** sends the same original operation and instruction. Privacy status does not change the academic command or establish acceptance. A denied or unavailable privacy-status read remains explicit and independently refreshable while authorized academic review stays available; it grants no disclosure permission and imposes no academic hold.

The connected external-transfer journey exercises a genuine owner-requested restriction during initial recipient selection, actual academic review and interrupted acceptance/retry before continuing through posted credit, corrections and private owner copies. Separate fictional-response checks cover keyboard recipient changes, empty selections, delayed privacy/academic/setup replies, denied or mismatched private context, setup refresh and narrow-screen/enlarged-text accessibility. These use existing private routes and independent duties, with no new permission, schema, journal or configured institutional data change. Other private worklists, exports and legacy reconciliation remain open.

## Privacy during posted transfer work

From **Transfer credit**, open a sending institution, external course and equivalency. On **Awarded credit**, choose **Check directory privacy** for one row. The notice loads only for that student. Closing the notice returns focus to the row. Moving to another award page or opening an award or student record clears the list notice. The check requires separate student-read permission.

Choose **Review award** to open the posted record. The drawer resolves the actual posted award through its authorized private reader before selecting **Student directory privacy**. The returned award and student must match the selected route. An unrelated student previously opened in the workspace cannot supply this award's notice; the loading state contains no student name.

Each posted-award task obtains current award context and refreshes the notice: credit/grade correction, void/reinstatement, accepted receiving-course review, source-period/posting-term review, their confirmations, saved correction receipts and all three history readers. Revising a correction keeps its supported draft while resolving current context. A correction comparison must identify the same award/student; a saved academic receipt must identify that award. Historical receipt values stay historical while the notice describes current privacy.

Denied or mismatched context removes the named notice and private task controls. Denial of a review, course search/publication read or history also clears that context. Closing invalidates pending work immediately, including during the closing animation; delayed source, review, confirmation and privacy replies cannot reopen the task or replace another student's notice. Uncertain academic confirmations retain their exact original proof for deliberate retry, and a missing saved receipt does not establish an accepted result.

A privacy-status read can remain explicitly unavailable while academic access is valid. **Refresh privacy status** checks again. The notice grants no disclosure permission, imposes no academic hold and changes no transfer decision, grade, credit, charge or prepared document. Context and status use existing private endpoints, current independent duties and existing read/replay limits, with no browser storage, new permission, schema or journal.

The [connected external-transfer journey](student-browser-qualification.md#external-transfer-through-owner-progress-and-copies) records a genuine owner restriction, then verifies the current notice through the SQL-authorized registrar's posted award, correction, saved receipt and history screens. Fictional-response tests cover mismatched awards/students/receipts, denied context/history, original uncertain retries, delayed close/cross-student replies and 320-pixel/enlarged-text accessibility. Further independent worklists/exports and legacy reconciliation remain separate coverage work.

## Term billing

In **Review student bills**, use **Check directory privacy** beside a selected student before disclosure. The notice applies to that student alone. Closing it preserves the billing selection and reason. Starting confirmation clears the notice. When looking up a saved batch after closing the drawer, staff see numbered account links. Each statement must match the student, term and account on the original receipt.

## Tuition, withdrawal credits and payment plans

In **Tuition and invoices**, **Tuition refund credits** and **Payment plan requests**, use **Check directory privacy** on the relevant row. Staff with student-read authority can check one student at a time. Closing the notice restores keyboard focus. A fresh list clears the old notice.

The individual bill, invoice and account use the student and term from the verified bill. Invoice print content keeps its original issued facts. A current directory restriction is a separate staff notice. Staff-only invoice routing fields stay out of the owner invoice response. Repricing and invoice review carry the same student context.

Withdrawal credit approval and decline use the student on the original charge. The source invoice and return to the credit keep that context. Payment plan requests, arrangement review, cancellation, decline and source invoices use the selected bill. A reply for a different student or term cannot restore a private draft, show the other record or leave a usable print link. The notice itself authorizes no release and changes no charge or payment.

## Satisfactory academic progress

Check the selected student's notice when opening **Satisfactory academic progress**, recording or correcting an assessment, reviewing an appeal or plan, and recording a decision or a completed notice delivery. The policy library is separate from a student record.

Pursuit choices must belong to the selected student. The load and policy match must also identify the selected pursuit and review period. Calculated coursework must identify the selected policy publication. If the selected context changes, return to the student's record and reopen the review. An earlier disclosure decision or a pending appeal does not establish current authority.

## Institutional grants and cost estimates

Open the student's account before opening **Institutional financial aid** or **Cost of attendance**. Staff see the current directory notice for that student on the list, the selected record and the decision form. The standard publication library has no student context. A directory restriction does not itself determine aid eligibility.

The account, student and currency must agree. Budget choices, revisions and supporting records also require the account term. If a response refers to a different student or account, reopen the original account and verify the selection. Staff need separate permission for financial-need sources. The owner view omits private review evidence.

## Finance review queue

With student read access, use **Check directory privacy** on the relevant queue row. No individual notice loads until requested. A successful page or filter change clears the old notice. Opening the task identifies the student again for the outcome form, the account list, the statement and its entry history. Losing finance access removes the private notes, the named notice and the task controls. The registrar can still see the permitted handoff progress without the finance evidence.

In [opening-position conversion](student-ledger-opening-positions.md#inspect-accepted-positions-and-later-corrections), staff with separate student-read access can check one account in the review or recorded positions list. The notice must match the protected opening position's student and the selected account. A changed account assignment prevents the recorded position from using another student's current labels.

## Profile requests to review

In **People → Profile requests to review**, staff with both person management and student read access can choose **Check directory privacy** on one listed person. The list itself loads no notices. The check reads the person's linked student record, applies the same super administrator boundary as the list and checks both duties again after the read. A person without a student record shows that no student record is linked. **Close privacy notice** returns focus to the same row, and moving to another page clears the notice. **Open profile requests** opens the person, where the workspace checks the notice again as described under [person workspace and contact details](#person-workspace-and-contact-details). Staff with person management alone see no check.

## Photo import matches

Staff with photo import authority and student-read access can open **Check directory privacy** for one matched person before queuing an [institution photo import](profile-photos.md#import-institution-photos). Only a verified student link shows a named notice. Duplicate or unmatched rows have no check. Changing pages, revising the review or queuing the job clears the notice. The check is independent of the photo decision and stays out of the job.

## Hold placement

From **Holds & restrictions → Place a hold**, search for a person. The search returns the person reference, names and institutional ID. It omits sign-in and student identifiers. Selecting a person opens a separate notice for their linked student only when the officer has current hold placement scope and student read access. A person without a student record has no student notice. A refused placement clears the named notice and draft when office access is lost. Losing student read access alone clears the notice on refresh and leaves separately authorized office work available.

## Private 1098-T requests

The [office list](student-tax-form-requests.md#office-review) shows request details without names. Selecting an open request verifies the institutional ID and checks the student and person together. Returning to the queue, a competing cancellation or closing the request clears the selected notice. Use the separate authorized office process to verify an address or release a document.

## Institutional identity links

From **People**, [review provider links](institutional-sign-in.md#review-an-existing-persons-provider-identity) for one person. The notice loads after the provider context matches the person and requires separate student read access. Refresh clears the earlier notice and checks the link again. Losing account management access clears the provider details and named notice. The separate two-person ownership review does not inherit a single student’s notice.

## Office hold worklist

Staff with both hold access and student read permission can request a directory notice for the selected student. The list itself loads no privacy notices. The hold detail must match the selected person and student before the notice is attached. Review history, staff notes, office follow-up, end dates and handoff keep the selected context. Returning restores the selected worklist row. Denial clears the private context. Hold delegates without student read permission can still work their authorized cases without receiving the student key or a directory notice.

## Student report pages

In a simple student list, staff with student read access can choose **Check directory privacy**
for one institutional ID. Confirm the identity on the notice. Close it to return focus to the same
row. Refreshing, changing pages or losing report access removes the notice. A report share alone
does not grant access to a student record or notice.

Before any disclosure, follow the institution’s release procedure. A page download checks that
the reviewed results are still current. It excludes the notice and does not authorize release.
Directory choices can change independently of report values. Check again before disclosure.

## Live Report Studio rows

Include a direct **Student reference** column in a saved live detail report to check directory privacy on an individual row. Only the selected student’s notice loads. Close the notice to return to that row. A refresh, page change or rejected download of changed results clears the notice. Privacy details stay out of the report and its CSV.

In a saved live admissions report, a direct **Application reference** column offers the same check to staff with both admissions management and student read authority. The check looks up the selected application and its current student link. If the person has no linked student record, the notice shows that status. The privacy check is available beside the row before opening the application. The CSV contains only the report’s selected columns.

In a saved live finance detail report, a direct **Account reference** supports the row check with both finance read and student read authority. The server resolves the student from the verified term account, including in a report with an earlier financial cutoff. If the report also contains a direct **Student reference**, both references must identify the same student. The notice uses the current directory privacy status and contains no balance or financial entries.

**Complete export** downloads the saved report results as a private CSV. Check current
privacy separately and use the institution’s release procedure before sharing.
Closing the report or choosing **Cancel export** retires any pending browser download
immediately. If cancellation cannot be confirmed and the export is still ready, start
a fresh download.

Grouped results, frozen snapshots and custom labels do not establish the current student. A label formatted like a record reference cannot open a student, pursuit, application or account. When both account and student references are present, the current account must still belong to the selected student.

## Report shortlists

In **Use students**, check a matching row or a student already on the shortlist. Only one
notice opens at a time. Page and selection changes clear it. Registration, billing and messaging
review require the same report, version, action and exact set of student references. Recheck
a changed selection before continuing. Privacy details stay out of the handoff.

## Enrollment agreement copies

Staff see the selected student's current directory privacy notice when reviewing an
enrollment agreement. Institution-wide agreement publications and their receipts
clear the student notice. Authorized staff and the signed-in owner can download
private HTML and PDF copies. The signed originals retain their exact bytes after a
directory restriction and contain no operational privacy notice.

## Staff CSV export coverage

Section rosters, simple student reports, Report Studio pages and complete Report Studio
exports use their existing staff authorization. Roster and simple student report
downloads recheck access and the reviewed page after the required export audit.
Report Studio page downloads verify the current query and report rows, or the
authorized retained capture, after the required export audit.
Complete exports recheck current report access and the
exact private export job after the download audit, before returning any CSV bytes.
The CSV contains the authorized roster or report columns. Privacy notices, reasons and
receipt references stay in their protected workflows. A verified restriction can coexist
with internal access to the roster or report. Check the current notice and follow the
institution’s release procedure before sharing.

The browser tests cover a recorded student election, a roster replaced by re-registration,
a changed report page and a late download after paging or cancellation. The background
worker test covers 513 fictional students on SQLite, PostgreSQL and MariaDB. It records an owner
election and verifies a legacy restriction after queueing, leaves another restriction
pending, and checks every exported student and column. The CSV keeps the private
evidence and restriction references out. Student timetable and advising calendar
downloads use their separate owner-only read boundaries.

## Verification boundary

`GET /sis/students/{id}/directory-privacy/` requires the current `sis:student:read` duty. It locks the actual student and canonical person, verifies the profile, restriction and online-choice sources, requires an access audit, and rechecks actor, ownership/binding, date and all sources before returning curated status. Reads create no person/profile/restriction event and perform no historical backfill. Unprotected current rows remain explicitly unverified.

`GET/POST /portal/api/directory-privacy/` resolves the signed-in canonical owner and actual student. Staff permissions cannot choose for a different owner. POST requires explicit confirmation plus the original person/student/identity, stream version, legacy-source revision and operation reference. Its effective time and actor come from the server. Fresh choices require current versions; an already accepted exact retry returns its original receipt after current authorization and source verification, even after a later rescission. It never reapplies the old choice.

Actual requests/rescissions are `directory_privacy` streams keyed by the canonical person in the sole protected journal. Their typed events retain actor, identity/student context, previous operation, explicit action, source reference and effective time. No current profile or hold row is interpreted as an earlier student choice. There is no new table, parallel journal or mutable election projection: bounded replay reconstructs the current online choice. A required audit and final source/authority checks complete inside the same transaction as the event and receipt; changed sources or nested decisions roll back a false completion. Existing browser CSRF, private/no-store and debug suppression apply.

Staff `GET /sis/students/{id}/directory-privacy/received/`, `POST .../received/review/` and `POST .../received/confirm/` retain genuine `DirectoryPrivacyRequestWasRecorded` events in that same stream. Online and external states are reconstructed independently across the shared operation/version chain; earlier owner events keep their original bytes and meaning. A twenty-minute actor/input/source-bound review is required for a new receipt. Exact accepted retries preserve their original receipt after later rescission/void/expiry while current authority and protected sources remain verified. Private reference/reason fields appear only in the authorized staff receipt task, never the ordinary notice, owner summary or raw reporting stream.

One shared verification budget covers all profile/restriction/online-choice replay passes: 2,000 events, 400 pages, four MiB of replay payload/metadata and five seconds of checked replay work. A new write also verifies the newly accepted stream before its final pass. Exceeding a limit refuses the operation; it never returns a partial all-clear. These checks are private operational reads, not a reporting dataset or proof of legal compliance.

## Native interruption and contention acceptance

The [selected PostgreSQL qualification](native-workflow-qualification.md#enrollment-agreement-and-directory-privacy-recovery) now covers actual online requests/rescissions and externally received requests/rescissions/voids through killed uncommitted transactions and lost accepted replies. Later opposite choices and reasoned corrections survive original expired retries, while independent online/received sources remain separate. Competing owner and staff decisions serialize on one protected version chain, with a committed or interrupted first writer. Canonical identity, published charged enrollment, academic credit and account facts remain unchanged. The same definitions exercise SQLite's explicit unchanged-command retry after a refused upgrade; broader engines, disclosure coverage, institutional policy/retention and full restore remain separate.

## Pending grade corrections

In **Grade corrections**, staff with student-read access can choose **Check directory privacy**
on a pending request. The queue reads the notice only when requested and uses the student
attached to that request. Closing the notice returns focus to the same row. Paging and refreshing
clear the notice. Opening the correction reads the student context again from the selected request
and keeps the grade decision under its existing independent approval rules.

## Final-grade worksheet confirmations

After **Review selected**, choose **Check directory privacy** for a student in the
reviewed grade table. The notice is tied to that student’s reviewed row. Revising or
posting the grades closes the notice. Opening it does not post a grade or change a
reviewed selection.

## Group conferral shortlist and saved receipts

The selected-candidates list can check a student from an earlier queue page. The
queue and shortlist share one current notice. Changing the page or selection closes it.
In **Saved group conferral**, use the credential title and decision reference to choose
the award. The privacy check reads the current student attached to that receipt.
The original conferral and wording remain visible on the receipt after later decisions.

## Reconcile a legacy directory restriction

Open **Received directory requests** for the student. For evidence of an actual request or rescission, use its original receipt date and select the **Legacy restriction reference** identified by that evidence. The selector shows each restriction’s recorded date range and reference. Use **Verify legacy hold decision** when the evidence instead confirms a hold decision. Enter its actual decision date, the private evidence and policy references, and a reason for recording the verification.

Check the exact reference before confirming. The receipt retains the source reference and remains available for private lookup. Staff see which exact versions have been verified and which still need evidence. A material change to the source requires a new verification. If evidence no longer supports an earlier verification, choose **Void legacy hold verification** for that source. It returns to staff review and the original verification remains available by receipt reference. Hold verification remains separate from the student's directory choice and preserves the original hold dates, severity and effects. Where the evidence is incomplete, keep the case pending for institutional review.

A source change during confirmation rolls back the verification and requires a fresh review of that restriction.

The confirmation, its retry and the private receipt lookup verify the protected decision after the required audit. A damaged receipt prevents the read or confirmation from reporting success.

The connected fictional hold verification and retraction exercise keyboard confirmation in the staff drawer. The review screen passed the automated accessibility check for the selected WCAG 2.2 AA rules.

## Worklist coverage

A December 2026 review checked every staff list that names students, applicants or people with a student record. Each offers the notice for one selected row, or follows the selected record's student, as described in the sections above: student and account search, applications and the admissions follow-up and withdrawal queues, assisted intake, transcript requests, grade corrections, class worksheets and certification rosters, Moodle grade intake, section waitlists and bypass history, group registration, graduation candidates and group conferral, standing and advisor assignments, **My advisees**, hiatus and prerequisite exceptions, posted transfer awards, the finance review queue, term billing, tuition, refund credits and payment plans, opening positions, 1098-T requests, hold placement and the office hold worklist, photo import matches, institutional identity links, student reports, Report Studio and report shortlists, and profile requests.

Some lists do not show student context and need no notice. Website form submissions and colleague assignment show inquiries and staff. Employment, HR setup and the report request queue concern staff work. Import previews show rows that are not yet records. Federal aid exchanges and ISIR matching belong to the optional aid module, and directory privacy does not change a federal exchange.

## Disclosure outside the office

No public student directory, honors list, commencement program or other release of student information to the public is built into the system. If an institution adds one, it must check the current notice and follow its approved directory-information procedure.

Moodle synchronization sends enrolled students to their course sections. FERPA does not let an opt-out keep a student anonymous in their own class, so a restricted student stays in their participant lists by name. By default, their Moodle email is hidden from other participants, and their phone numbers and profile picture are removed. An administrator can turn this off in [Institution settings](campus-portal.md#moodle-privacy). It uses the same sources as the staff notice above, counts a restriction that needs history review, and treats an unreadable status as restricted. The default person-directory setting does not count. See [contact privacy](optional-moodle-integration.md#contact-privacy-for-directory-restricted-people) for what Moodle changes and what it cannot control. Parents and payers see only what the student's separate consent and payer links allow. Campus updates and notices go to the student and never list other students.

## Remaining work

- Apply the institution's decisions on any public directory or other public release, and connect any new worklist to the current notice when it is added.
- Review remaining real legacy records against institutional evidence. Refer any needed correction of a blocking setting to the restriction workflow and preserve its historical effects.
- Qualify the institution's notice, scope, retention, accessibility and actual disclosure practices. No public student-directory release is enabled here.
