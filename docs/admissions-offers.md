# Admission offers and applicant responses

An **admissions acceptance** is the institution’s decision. An **offer acceptance** is the applicant’s response to the institution’s letter. Matriculation creates the student and initial program pursuit. These are separate steps; accepting a letter does not create a second person or automatically create a student.

## Staff workflow

1. Open the application in the workspace and record the admissions decision using its existing review and confirmation.
2. Once accepted, open **Admission offer** and choose **Issue offer**. Enter a title, the letter and an optional response deadline, followed by the private reason. Review the complete letter and confirm it.
3. The applicant opens **Admission offer** on their portal application page, chooses **Accept offer** or **Decline offer**, reviews the response and confirms it. Admissions can then review matriculation under the applicable policy.

Issuing an offer adds a private admissions inbox update. The notice contains a reference to the application, not a copy of the letter. The inbox links to the application and offer. This workflow does not send email or call an external provider.

A deadline includes the entire selected date in the institution’s timezone. A response must still be available when confirmed. An accepted response remains valid after that deadline. Pending expired offers, declined offers and cancelled offers require staff review and a replacement offer before matriculation. Declining an offer does not itself withdraw the application or close any person, account or existing student record.

Staff with offer authority can record an acceptance or decline received outside the portal. They must supply a documented response and reason. History distinguishes this staff-recorded action from an applicant’s own portal response. An applicant cannot replace a letter, change institutional policy or perform a staff action through an owner endpoint.

## Check what to do after an offer changes

While the application is accepted and awaiting matriculation, use
**Application correction requests → Admission offer** to ask about the letter
or response instructions. **Check my admission offer** opens the current
letter and keeps the unsent question. The existing response deadline still
applies. [Applicant follow-up](admissions-workbench.md#applicant-program-and-entry-term-correction-requests)

Open **Admission offer** from the application’s progress guidance. The offer panel verifies the application and the owner or staff view before displaying the letter. It clears the letter and any draft if the response identifies a different application or view. The current letter shows whether an acceptance or decline was recorded and where to ask about a cancelled letter. A pending withdrawal or intake review takes precedence over response guidance. Use **Check this application’s admission offer** in Next steps to reload an open letter after its deadline or a replacement. An unfinished review stays in place. If **Revise** or **Refresh admission offer** finds a different letter, read it and choose a new response. A response or cancellation reason for the earlier letter cannot carry over. A staff draft for issuing a letter remains editable. After matriculation, open **My campus** from the linked student application.

## Find a saved offer confirmation

Keep the **Offer confirmation reference** shown at review. After a lost response, **Check saved offer confirmation** verifies the decision and reloads the current offer without resubmitting. If the check fails, the original retry remains available. After closing the tab, reopen **Admission offer** on that application and expand **Find a saved offer confirmation**. Enter the reference and check it.

Only the actor who confirmed the action can read it through the original applicant or staff view with current authority. The receipt identifies the original offer, action and effective time. **Current application offer** shows the current offer reference and status for the same application, including a replacement or later cancellation. The lookup omits private reasons and earlier letter content. A response for a different application clears the private view.

## Recover an interrupted offer confirmation

Issuing, replacing, cancelling and accepting/declining an offer retain the original reviewed proof through confirmation and the required current-offer read. If either response is unavailable, **Retry original request** recovers that exact action. This includes a conflict from the read after an already accepted command. The reviewed fields remain locked; **Revise**, refresh, the panel toggle and competing offer actions stay unavailable until recovery. Staff drawer closure, ordinary navigation links and unload are guarded while the original result is uncertain. Successful recovery loads current offer state rather than applying an earlier response over a later letter or matriculation.

A definite stale, expired or validation refusal disables the earlier confirmation. Choose **Revise** to read the current offer before reviewing again. An access refusal clears the private letter and draft. Reopen after authority is restored. Initial reads, review failures and failed revision reads show local generic errors, without server diagnostics. A delayed result cannot restore a closed/replaced task or begin a current-offer read there. Proofs, letter drafts and reasons remain in page memory, without browser storage.

Use [Review admission offer questions](admissions-workbench.md#applicant-program-and-entry-term-correction-requests) to ask about conditions or a replacement after a decline, cancellation or deadline. An existing open question takes priority over composing another.

**Next steps** for the same application reflects the verified offer status. For a pending or expired offer, the applicant sees the recorded response deadline when one was set. A deadline is chosen as a date and saved as the last second of that day in the institution's time zone, so it reads as the end of that day with the zone named, for example **Offer response deadline · end of Aug 12, 2026 (11:59 PM Pacific Daylight Time)**; the offer letter reads **Respond by the end of Aug 12, 2026 (11:59 PM Pacific Daylight Time)**. When the applicant's device is set to another zone, the same moment is added in their own time. The guidance and the current letter carry the institution's zone (`timezone`) so the deadline is shown in the zone it was chosen in. A pending withdrawal takes priority. Opening the current letter checks which actions remain available. A replacement without a cutoff clears the earlier deadline. After the response deadline, the guidance directs the applicant to admissions. A newly issued replacement restores the pending-offer guidance. A recorded acceptance explains the wait for matriculation. A decline or cancellation directs the applicant to admissions. An open **Next steps** section refreshes after a saved offer response, including a recovered confirmation. If the initial letter read or an independent refresh fails, **Retry admission offer read** checks the current letter without presenting the previous letter as actionable. Responding still requires a separate review and confirmation.

The [connected withdrawal/return bundle](student-browser-qualification.md#applicant-withdrawal-return-and-fresh-offer-bundle) verifies actual lost issue/acceptance replies, paused matriculation during applicant withdrawal, a fresh letter after a new admissions decision, revoked offer authority and original receipts preserving a later charged registration. Returning an application to review, admissions acceptance, the applicant's offer acceptance and matriculation remain separately authorized actions. Institution-specific approval, delivery, retention and independent acceptance remain open.

### Refresh the offer before revising

**Revise** and **Refresh admission offer** read current state while retaining the proposed action, letter title, full wording, response deadline and private reason. Fields and controls pause during that read. If refresh fails, the comparison/draft remains available, its old confirmation stays disabled and another refresh is required. A successful refresh restores an available action with the captured values for a deliberate fresh review; it does not reuse the earlier proof.

If the offer is now accepted, declined, cancelled, expired or otherwise unavailable for that response, refresh shows current state and removes the obsolete editor. A replacement letter is reviewed against that new letter and current policy. A pending withdrawal or intake reapproval pauses issuance/responses while keeping authorized cancellation separate. An unfinished institutional policy editor retains its own leave guard when refreshing the offer. Offer acceptance still creates no Student or enrollment; current matriculation and registration remain separate decisions.

The [connected offer and student-entry qualification](student-browser-qualification.md#admission-offers-replacement-and-student-entry-bundle) covers accepted-command/current-read recovery, retained replacement drafts after competing letters, independently revoked offer authority, cancellation, actual matriculation and charged registration. Original accepted receipts preserve those later facts and the complete protected history digest. This increment changes the shared private interface and translated labels; protected offer writers, receipt contracts, event shapes and storage stay unchanged.

## Institutional policy

Applicant acceptance is **required by default**. Authorized staff open **Admissions → Policies**, or **Admission offer → Admissions policy** on an application, to change whether new offers require acceptance before matriculation. The setting shares institutional Admissions policy setup with applicant withdrawal, with independent revisions. It is database controlled, revision checked and audited. It applies institution-wide; a letter retains the policy under which it was issued. Changing the default does not change an already issued letter or a completed matriculation.

After an approved [deferment or intake reapproval](admissions-decisions.md#defer-an-accepted-application), staff must issue a fresh offer for that intake even when acceptance is optional. The fresh letter follows the existing institutional acceptance policy; earlier letters remain historical.

Where acceptance is optional, staff may otherwise matriculate an accepted application without issuing an offer or waiting for a pending, unexpired offer response. An explicit decline, cancellation, expired pending letter or changed recipient still requires offer review. To change the acceptance requirement for an existing letter, issue a replacement under the new policy and obtain any newly required response.

Staff need `sis:admissions:manage` to read letters and review matriculation. Issuing, replacing, cancelling and recording responses also require the independent `sis:admissions:offers` permission. Changing policy also requires `sis:admissions:policy`. The protected system permission definitions do not automatically grant these duties to ordinary admissions users or the regular admin role. Super administrators retain their existing all-access authority; other assignments are deliberate.

Run the current database migrations before using this feature. Migration `20261117000006_CreateSisAdmissionOfferPolicy` introduces offer settings and permissions; `20261117000007_CreateSisAdmissionWithdrawalRequests` consolidates settings into `sis_admission_policy` while preserving the original offer value and revision. Neither migration converts application facts or creates another event journal.

## History and concurrent work

Letters and responses append to the application’s existing `admission_decision` stream in the single protected journal. Their event retains the recipient account, exact title and wording, deadline, policy requirement/revision, action, channel and admissions decision reference. Each operation advances the application revision even though the application remains accepted. Protected context retains the acting account, reason and accepted time. Matriculation retains the offer/policy proof used for its decision.

**Replace offer** keeps the earlier letter and response in history and starts a fresh pending offer. Correcting an admissions decision or returning an application to review does not carry an earlier offer acceptance into a later decision. That decision needs a new offer when acceptance is required. A person/account relink does not transfer an earlier addressed letter to the new account.

Staff application history includes earlier letters and responses. Applicant reads expose their current addressed offer, not private reasons or raw event streams. Earlier accepted applications can receive an explicitly recorded present-day offer, but the system does not invent their original acceptance date. Recorded matriculation receipts remain valid under their original facts.

Review makes no writes. Confirmation checks the selected application, current permissions or exact owner, revision, policy, deadline and protected history under locks. It commits the event, current application revision, required audit and any inbox update atomically. Expired or changed unconfirmed reviews require a fresh review. Retrying a successful confirmation returns its original result, even after a replacement or matriculation, without applying that action again. Current authority is still required to retrieve a receipt.

Offers load only when staff or an applicant opens the offer panel. Ordinary application lists continue using bounded read-model queries. Selected histories use the existing bounded replay; no per-row replay, browser storage, background email or antivirus process is added.

[Applicant withdrawal and staff resolution](admissions-decisions.md#applicant-withdrawal) now pause offers and matriculation while a request is pending. Deferment, editing/resubmission, deposits, financial awards and additional institutional approval stages remain separate workflows. A post-matriculation rescission must coordinate student/program and financial consequences and cannot be performed by cancelling an admissions offer.


For protected offer and receipt verification after an incident, use [application artifact recovery](application-submission-history.md#verify-offers-and-restore-submitted-answer-revision-headers).
