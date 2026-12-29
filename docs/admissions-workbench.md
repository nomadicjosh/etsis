# Admissions workbench

Admissions staff keep application responses, educational background, the working checklist, office routing and follow-up together in the existing application review. Formal decisions and matriculation continue through their own reviewed, retained workflows. Working casework does not accept/reject an application, create a student, award credit or change registration eligibility.

## Start an application

Choose **Admissions → Start an application**, select the existing person, academic program and entry term, then choose **Open program application**. Starting from a person record keeps that person selected. Complete the program’s published form and use its existing answer review before submitting.

**Back to application setup** retains the selections and unfinished answers for the same person, program, term and published form. Reopen that same selection to resume. A different selection or published form starts with fresh answers; one applicant’s answers are never copied to another. After submission, **Start another application** obtains a fresh submission request. **Back to Admissions** or **Back to person record** returns to the originating workspace.

If an application fee is due, resolve the quote under the appropriate office duties, then choose **Return to application setup**. The original person, program and term remain selected. If the balance reopens during submission, [recheck the original fee](service-fees.md#staff-assisted-intake-after-a-fee-changes) before reviewing the answers again.

## Identity correction follow-up

Staff with person-management access open **an application → Identity correction requests** to load the person’s bounded identity-only follow-up list. Request specific owner-visible information, then review the reply and current recorded names/ID. **Edit person names** opens the canonical staff editor inline with a required protected correction reason; applying a correction does not close the request or decide admission. A separate owner-visible resolution closes or cancels the follow-up. Identifier/credential changes retain their existing authorized paths.

Applicants open **Start your application → Identity correction requests**, review their verified current identity and reply without replacing unfinished application answers. Personal information offers the same requests. Ownership, encrypted working messages, current-profile verification, private responses/CSRF, stale-source checks and access-loss cleanup remain in force. The correction reason stays in restricted history; the resolution note is the message shown to the owner. No reply or closure changes an identity, creates a student, imposes an admission requirement or sends mail. See the [complete identity workflow](person-identity-and-accounts.md#identity-correction-follow-up). Applicants who spot a mistake can also [ask the office to correct their recorded identity or an institution-managed photo](person-identity-and-accounts.md#ask-the-office-to-correct-a-record) themselves; staff find these in **People → Profile requests to review**.

## Institutional policies

Choose **Admissions → Policies**. Acceptance checklist, Application revisions, Offer acceptance and Applicant withdrawal have separate labeled groups, explanations and save actions. Each save sends that policy’s current revision. Saving one policy preserves unsaved choices in the others. While a save is pending, save actions are unavailable; a newer input remains marked as unsaved after the accepted response. Refused or unknown saves require current-source comparison before another write; denied access removes the controls. Earlier decisions and issued offers retain their recorded policies.

## Recover institutional policy setup

Checklist completion, answer revisions, offer acceptance and applicant withdrawal keep separate drafts and source revisions. Saving one policy preserves all other unsaved choices. While a save is in flight, save/comparison actions and ordinary drawer exits are blocked; inputs can still capture newer choices. An accepted response applies only to its submitted value. A newer edit remains unsaved.

If a save is refused or its outcome is unknown, the choice stays visible and that policy cannot be saved again until its source is checked. Select **Compare current policy** within its group. The comparison shows the institution's current value and your unfinished choice. **Use current source and keep my choice** adopts only that policy's revision; **Use current policy choice** deliberately replaces only its draft. Neither action writes a policy. A failed read can be retried, and returning to the choice retires the earlier comparison response.

These settings use ordinary audited configuration saves. A source read cannot establish which request changed a setting. If the current value already matches your choice, adopting it leaves the draft clean without another write or an invented original receipt. A later different value requires a deliberate fresh save after adoption. Changes in the other three policies are never silently adopted.

Lost read/write authority clears every policy form and retires older successful reads and detached controls. Generic errors omit upstream details. Drafts remain in private page memory, outside browser storage; the existing discard prompt protects unsaved drawer exits after pending work resolves.

The [policy setup recovery bundle](student-browser-qualification.md#admissions-policy-setup-recovery-completion-bundle) verifies real policy saves alongside issued offers, applicant requests, retained original answers, matriculation and charged registration. An issued offer keeps its original acceptance requirement after the current setting changes. An existing withdrawal request keeps its identity and can still be cancelled under a later staff-only policy. Broader institution-led policy, retention, native-engine and manual acceptance remain separate gates.

## Start or continue a case

Open **Admissions**, find an applicant and open the application. Choose **Checklist & follow-up**. This loads only that application's current working case; opening an ordinary listing does not load its notes or replay history.

Add checklist items or use a reusable checklist. Each item has a label, instructions, **Needed to finish casework**, **Show item and instructions to applicant**, progress and an optional due date. A staff-only item can serve as an internal follow-up task. Both types use the same editor and thirty-item bound, with collapsible named cards, keyboard move controls and explicit save.

Progress can be **Pending**, **Received**, **Complete** or **Not needed**. Use **Received** when an item has arrived through the institution's existing delivery process and still needs review. A case cannot be marked **Done** while a needed item remains pending or received. These are working checklist statuses; **Not needed** is not an academic waiver or a formal exception to an admissions policy.

Under **Routing & next steps**, enter the office, a next step for the applicant, private staff notes, the work status and an optional follow-up date. Office and next-step fields are explicitly applicant-visible. Keep confidential working commentary in **Private staff notes**, or in a staff-only checklist item.

Choose **Assign to me** to claim responsibility, **Keep current assignment** to retain it, **Assign a colleague** to hand it over, or **Leave unassigned** to release it. For a colleague, search with at least two characters of their name or institutional ID and select a result. Results include only linked, enabled accounts with current `sis:admissions:manage` authority, including direct grants and role permissions. Search returns twenty eligible records at a time, without email addresses or full permission sets. A colleague needs admissions access before they can be assigned; assignment never grants it.

Save casework to commit the checklist, routing, next step and assignment together. A selected assignment verifies the colleague's account, canonical Person and current admissions access before saving and again after the required audit. If the colleague changes or loses access, search again and choose an eligible colleague. The screen preserves the draft. Any authorized admissions manager can continue the working case. Assignment does not establish an exclusive lock.

Work status is **Open**, **Waiting** or **Done**. It is separate from the application's submitted/accepted/rejected/matriculated status. Completing, waiting or reopening casework does not change an admissions outcome. An unchanged save appends no audit or revision. A current exact retry is a no-op; an older retry after another edit receives a conflict and cannot overwrite the newer case.

## Reuse and maintain checklists

Colleague and preset results must match the signed-in officer, search and requested page. Presets also verify the selected application and program. Responses from a superseded search cannot restore private choices or clear the current draft.

Expand **Reusable checklists** and use **Find presets**. The library shows enabled presets for this program or all programs, with twenty metadata records per page. Search uses literal text; application notes and answers are not searched or returned.

**Use checklist** adds its definitions to the current draft. New copied items begin pending with no due date. Existing manual work is preserved. Applying the same preset again does not duplicate or reset its already copied items; later preset edits do not replace application-specific wording or progress. Different presets have separate item references. If a copy would exceed thirty items, the whole copy is rejected and the draft stays intact. Save casework when the combined list is ready.

Staff with `sis:forms:manage` can also **Create preset from draft** or **Edit preset**. Review the generic labels and instructions before saving. The preset includes labels, instructions, visibility and whether items are needed; it excludes application progress, dates, assignment and private case notes. Uncheck **Available to all programs** to scope it to this application's program. Disable a preset to stop new use without removing existing application copies. Preset edits use their own version checks and save action; they do not discard the unsaved casework draft or update other cases.

The workbench itself requires `sis:admissions:manage`; authoring presets additionally requires the form-management permission in this screen. The preset configuration API permits a form manager to maintain a known preset without granting access to private applications.

## Recover checklist and applicant-guidance handoffs

**Save casework** and **Save preset** capture one exact path, version and set of instructions in page memory. If the reply is uncertain, use **Retry original casework save**. The original capture also remains locked when the save was accepted but its required current-case or preset read fails, including a conflicting read. Other edits, refresh/discard actions, closure and competing navigation cannot abandon that unresolved save. Required current reads finish before the capture is released; an optional preset-library refresh failure reports the accepted save separately.

A definite refusal unlocks **Refresh saved casework** while retaining the draft. Refresh loads the current version and offers **Current saved values** for comparison beside the unsaved fields. Review all fields before deliberately saving a new change. A rejected colleague selection must be found and chosen again. Preset refusal refreshes its own definition/version while preserving the independent casework draft. Ordinary casework refresh/save also preserves an unfinished preset; closing that preset requires explicit local discard. **Discard casework draft** deliberately discards both local drafts and reloads saved casework. It never reverses an accepted save.

Working casework and presets retain the existing bounded current-request hash. Retrying the current accepted instruction does not advance the revision or repeat an applicant update. A newer working save supersedes that hash; replaying the older command is refused and cannot overwrite the newer values. This operational rule remains separate from the retained original receipts on protected admissions and academic decisions. Checklist/preset saves do not themselves admit or matriculate an applicant, create academic facts or charge tuition.

Applicants open **Next steps** for one application and use **Reload next steps** for current private guidance. Temporary failures clear the old guidance and offer a local retry. Denied, invalid or mismatched scope clears its private panel. Closed, replaced, detached or exited views ignore delayed replies; old controls cannot write or open another application. Staff queue denial removes applicant names/actions. Colleague search exposes only the account reference and display fields needed to choose an eligible linked account, with current authority and canonical-person checks still enforced server-side. Applicant guidance excludes staff notes, routing identities and hidden checklist items.

For a submitted application with no pending withdrawal, **Review pending item** moves focus to the required applicant-visible item with the earliest listed due date. Ties follow the office's checklist order. Undated items follow dated items. The pending count excludes received, completed, optional and hidden tasks. Due dates use the office's current calendar day. An elapsed date prompts a check with admissions and makes no eligibility decision. **Received** means the office has recorded receipt and has yet to mark the item complete.

The [connected checklist handoff qualification](student-browser-qualification.md#checklist-casework-and-applicant-guidance-completion-bundle) covers required saved readiness, separate owner-visible guidance, independent admission/offer/matriculation and actual charged registration. Institution-approved document policy, retention, production scanning and broader approvals remain separate.

## Applicant program and entry-term correction requests

Staff can open the application’s correction requests while the initial retained-answer view is loading. Navigation from a request into a separate record still uses the existing draft and confirmation checks. Returning from matriculation history restores the unsent reply.

For a submitted application, open **Next steps** and choose **Review program questions**, **Review entry term questions** or **Review application document questions**. Applications with recorded form answers also offer **Review submitted answer questions**. After acceptance, use the entry term option to ask about a deferral. Pending withdrawals take priority.

Each shortcut refreshes the requests for that application. It opens the current request or selects the topic for a new question. An unsent message stays on its original topic. Finish or clear the draft before switching. Sending a question leaves the recorded application unchanged.

From **Next steps**, choose **Review admission offer questions** for a verified offer or **Review application fee questions** for a linked assessment. A pending withdrawal takes precedence over the offer shortcut. The shortcut refreshes open requests for this application and focuses a matching question or selects the topic. An unsent draft keeps its existing topic and text. If the topic disappeared, reload guidance before choosing a different action. Opening a question does not answer the offer or alter a charge.

Applicants open **Start your application → Your applications → Application correction requests** for the relevant application. Choose **Planned program**, **Entry term**, **Application checklist**, **Application documents** or **Submitted answers**, explain the requested correction, then choose **Send request**. Submitted answers is available only when protected history verifies a genuine form submission; direct applications and earlier unrecorded submissions do not offer it. New requests are available while the application awaits an admissions decision. Each application can have one open request for each area. An unavailable topic displays a message and disables sending while keeping unsent wording in the form. If a refused request’s topic disappears, the unsent text remains available to copy. Choose **Discard unsent message** and confirm to start a different topic. Use **Refresh requests** to check whether the topic has reopened after staff reply or the request is cancelled. A request asks the office to review a change; it does not replace the current target, approve admission, create a student or satisfy a formal checklist requirement.

Use **Open requests** to review pending work and **Closed requests** to read earlier replies/cancellations. **Cancel request** withdraws the follow-up, leaving the application itself unchanged. After acceptance and before matriculation, choose **Entry term** to ask admissions to review a later intake or **Admission offer** to ask about your letter or its response instructions. Contact admissions for other changes after a decision.

After verified matriculation, open **Next steps → Review matriculation questions** or choose **Starting as a student**. Ask admissions about the program, entry term or transition to registration. A reply leaves the student, program history, registrations and charges unchanged. An earlier status without a verified matriculation decision does not enable this topic. A verified application-fee question can remain open separately.

After a recorded withdrawal, open **Next steps → Review withdrawal questions** to ask about applying again. This is separate from requesting withdrawal, cancelling a pending request or returning the application to review. An existing question and its reply remain available after a return to review. New withdrawal questions close at that point.

After a verified rejection, open **Next steps → Review decision questions** or choose **Admission decision** in **Application correction requests**. Ask admissions about the outcome or next steps. The shortcut keeps an unsent question on its existing topic. Check **Admissions replies** for the answer. The internal decision reason stays private. A request or reply does not file an appeal, change the outcome, extend a deadline or reopen the application. A corrected decision controls whether a new question is available. Staff can still answer earlier requests.

### Staff review and correction returns

On a pending decision or withdrawal question, choose **Review application history**. For a matriculated application, use **Review matriculation history** from the corresponding question. Choose **Back to application** to reload the request page and focus the matching reply. Drafts stay in the current workspace. A replaced request or changed applicant warning prevents draft restoration. Reviewing history never submits a reply.

Staff open **Admissions → an application → Application correction requests**, or open the application from **Follow-up queue**. The queue includes pending applicant requests even when no staff checklist exists, staff casework is done, or the application was subsequently withdrawn. It shows a request count without loading messages. Opening/requesting follow-up never creates or completes a staff checklist. Assignment and due-date filters continue to describe staff casework; an unstarted checklist has no inferred deadline.

Staff with admissions-management access can read requests and enter a **Reply visible to the applicant**. Where a change is appropriate, staff who also have the existing correction duty can choose **Review program correction** or **Review entry-term correction**. These open the ordinary reviewed correction editors. Their program/form/calendar eligibility rules and permissions still apply. Return with **Back to application**; the same request panel reopens and keeps the unsent reply. A successful correction refreshes the application revision before follow-up closure. Request text is never interpreted as a program identifier, term selection or approval.

For an accepted application’s entry-term request, staff with the independent
deferment duty can choose **Review intake deferment**. The usual intake
approval and fresh offer requirements apply. The same follow-up reopens after
approval with the reply draft preserved. Send the reply and close it separately.

For an offer question, **Check my admission offer** opens the current letter
and keeps the question draft. Staff can open **Review admission offer** beside
the pending question, then reply separately. An offer question can stay open
alongside an entry-term request. The letter, its deadline and any response
continue through the existing offer workflow.

Choose **Reply and close follow-up** to save the explanation. The reply may explain a completed correction, a declined change, or the additional institutional steps required. Closing the follow-up does not itself correct the program/intake or decide admission. A concurrent application change requires refresh before a new closure. Staff can resolve an existing follow-up after a later decision/withdrawal, but cannot use this panel to bypass the existing actual-change restrictions.

Closure creates/coalesces the existing private admissions update reference only while the request's original account still owns the person/application. **Admissions updates → Read update → Application correction requests → Closed requests** opens the reply without loading student academic or financial context. Account relinking does not transfer earlier private request messages to a new owner or send the new account an update for the original owner's request. Separately authorized staff retain the request with an account-change explanation and the existing super-account safeguards.

### When the target program requires a different form

Use **Find programs** in **Correct application program**. A target using a different published form is listed with instructions to ask the applicant to complete a new application. Targets without a verified published form show that status. Eligible targets using the same shared form can be selected for correction. A program-specific source also offers this search so staff can explain the available path in their reply.

The editor checks the selected application, search and page before displaying program choices. It verifies the original and proposed programs on review and checks the exact decision before returning to the application. If a newer version is recorded during review, choose **Reload application program** and select the program again. Your reason stays in the editor. A response for a different application or decision clears the private details.

The applicant can start a new application from **Start your application** under the same sign-in account, choose the intended program and entry term, and complete the current form. The new application has its own answers and admissions review. The earlier submission, answers and status remain on the original record. A staff reply can explain the new application requirement without changing either record.

### Checklist and document follow-up

Choose **Application checklist** to ask admissions about a missing item, its instructions or recorded progress. Choose **Application documents** for an upload or file status question. Describe the issue briefly and keep document contents out of the message. Use **Documents** for an upload when the institution offers it.

In **Your applications**, choose **Check my application checklist** or **Check my application documents** while writing the question. The corresponding panel opens on the same page and the draft stays in place. The same controls are available on an earlier question or reply.

**Application fee** remains available after submission, acceptance, rejection, withdrawal or matriculation when the original assessment is verified against the signed-in account, person, submission, program and entry term. **Check my application fee** returns to the assessment link in Next steps without sending your draft. Leave payment details out of the message. Admissions can reply to the question without receiving a payment reference, amount or payment history from the follow-up. Replies leave the assessment, admissions outcome and student record unchanged.

Each topic can have one open request on the application. A checklist question and a document question can remain open together. Keep the follow-up reference to check the request after leaving the page. **Closed requests** shows earlier replies and cancellations.

From a submitted application, staff can choose **Review application checklist** or **Review application documents** beside the question. The relevant panel opens in the same drawer. An open panel keeps its unsaved work. Return to **Application correction requests** to finish the reply draft. Choose **Reply and close follow-up** to send the explanation.

A follow-up leaves item progress, file visibility, scanning, retention, evidence selection and admissions decisions unchanged. Each of those actions has its own controls. Follow-up pages verify the application, reader, open or closed view and page boundary. The document list verifies the application and reader before showing filenames or download links.

### Submitted-answer follow-up

On **Apply**, choose **Submitted answers** in a correction request and select **Check my submitted answers**. This opens the retained answers for the selected application. **Close answers** returns to the question and keeps the unsent message. A previous answer question also offers the same check. If the viewer is already open for this form, the shortcut returns focus to it and keeps any work in progress. A temporary failure allows another read. A different submission or lost access clears the private application page.

An applicant's answer follow-up asks staff for help; it does not reopen the original form, enable editing or pause decisions. Staff choose **Review application answers** to focus the existing retained-answer viewer in the same application. The unsent follow-up reply remains in place while reviewing answers and using their separate controls. Staff with `sis:admissions:amend` may choose **Request corrections** under the existing revision policy, enter owner-visible instructions, review and confirm. That separate request pauses decisions until resubmission or staff closure. General admissions access or an applicant's follow-up alone grants no amendment authority. If policy already permits owner revisions before a decision, the ordinary **Revise answers** action remains available independently.

An actual resubmission retains the original answers/form and advances the application once through the existing protected writer. It does not close the applicant's follow-up. Refresh its requests, review the current application revision and reply separately; an older closure cannot overwrite the newer context. A follow-up may instead close with an explanation when no answer change is appropriate. Cancellation/closure appends no answer, target or outcome event, and original request retries remain exact after later resubmission or acceptance.

Denied/unavailable answer reads and review/confirmation actions clear retained answer content, instructions and confirmation controls; a lost session follows the workspace's existing sign-in recovery. Ordinary transient failures retain drafts and the same confirmation token. The answer editor and follow-up keep private data in page memory only. This extension uses the existing encrypted working-request table, bounded verified application history and original area-scoped limits. No migration, new journal, historical backfill, automatic message or conversion between application forms is added.

### Ask to correct one submitted answer

An applicant can ask admissions to correct any single answer on a submitted application, including the questions an institution adds to its own form. In **Application answers**, choose **Answer correction requests**, pick the question and enter the corrected answer, then give a reason and choose **Send correction request**. The answer uses the same input and rules as the submitted form version, such as its choices, date limits, number range and length. Leaving an optional answer blank asks to remove it. A change that would hide another answered question or require a new one is refused; ask admissions through **Submitted answers** instead. Each question can have one open request at a time, and an application can have at most one hundred requests. The applicant can cancel an open request with a reason. Sending a request leaves the recorded answers unchanged.

New requests are available before and after a decision, while the application has a verified form submission, has no pending withdrawal request and has fewer than twenty answer versions. While staff have asked the applicant to revise answers (**Request corrections**), the applicant uses **Revise answers** instead. File uploads are not form answers; ask about them under **Application documents**.

Staff open the same **Application answers** panel on the application and choose **Answer correction requests**. Open requests also count in the follow-up queue, and so does an open decision review (below). Each request shows the question, the recorded answer when it was sent, the current answer, the requested answer and the applicant's reason. Staff with `sis:admissions:amend` choose **Approve correction**, may edit the final answer, and write a reply to the applicant, which is also kept as the correction reason. Approving records the final answer as a new answer version from admissions staff, in the application's protected answer history. The original submission and every earlier version stay in history and can still be selected under **Answer version**. Staff can instead **Decline** with a reply. Either reply appears to the applicant under **Closed requests** and creates an admissions update. A request or application that changed since it was opened is refused with a request to refresh, and resending the same action after a lost reply returns its original result.

The requests, reasons and replies are encrypted working casework in ULID-keyed `sis_application_answer_corrections` (migration `20261229000002`). Answer values and wording never appear in table columns, logs or audit entries.

When admissions replies, the applicant's admissions update offers **Review the answer correction reply**, which opens **Answer correction requests** at the closed requests and moves focus to the newest replied request.

#### Corrections after a decision

Staff can also approve a correction after the application was admitted, not admitted, withdrawn or matriculated. Approving never changes the recorded decision: the corrected answer is recorded as a new staff answer version in the protected answer history, the application's status and version stay the same, and any offer issued under the decision stays valid. Before a decision, an approved correction is simply part of what the decision will review, so no review opens.

After a decision, an approved correction opens a **Decision review needed** flag on the application instead, shown at the top of the staff **Answer correction requests** panel and counted in the follow-up queue. An application has at most one open flag; later approved corrections are added to it. The flag shows the recorded outcome, when it was recorded, and for each corrected question the answer at the decision and the corrected answer. The answer at the decision is the answer before the first correction of that question since the decision was recorded, so a question corrected twice keeps its original answer. Applicants never see the flag.

Staff with `sis:admissions:correct` answer the flag in one of two ways:

- **Keep the decision**, with a required reason. The reason is encrypted with the flag, the choice is audited, a stale flag is refused with a request to refresh, and resending the same choice after a lost reply returns its original result.
- Correct the admissions decision through the existing correction review. Recording any later admissions decision, including a correction, a return to review or an intake change, closes the open flag automatically. The flag is never closed by changing the decision itself.

Correcting an application answer after matriculation never changes the student record, the person profile or the program and term the student was matriculated into. Facts copied into the student or person record at matriculation have their own correction paths. Flags are encrypted working casework in ULID-keyed `sis_application_decision_reviews` (migration `20261229000003`); the decision and the corrected answers themselves stay in the protected admissions history.

### Confirm a correction follow-up by reference

A successful response must match the application, reviewed application revision, topic, follow-up reference, action and resulting version. A retry returns the revision at the time of the accepted action, including after later application changes. If these disagree, the draft stays available for a receipt check. A receipt must also match the selected topic. If the application fee can no longer be verified, its shortcut disappears and any unsent fee question stays on its original topic with sending disabled.

Save the **Follow-up reference** shown on the form and request card. After an interrupted send, cancellation or reply, **Check saved follow-up** compares the captured action, message and revision with the protected receipt. The read cannot send another message or close a request. If the receipt matches, the panel refreshes the request list. A failed check keeps the captured draft locked for another check or an exact retry.

After leaving the page, open the same application's **Application correction requests → Find follow-up receipts**. Applicants see their original send and any cancellation they made. Staff see only their own recorded closure. The lookup shows the original action, area, time and reference alongside the current status. Choose **Read this follow-up** to check the question and reply or cancellation. This read verifies the signed-in account, reference and current status again. Editing the reference, closing the finder or refreshing the list clears the private thread. If a read is interrupted, choose the same button to retry it. The private POST to `change-requests/receipts/` returns no message, reply, actor or intent hash. It checks application access and recorded ownership and audits matched reads.

### Request limits, privacy and recovery

Messages and replies allow 1–1,000 characters. Lists return ten records per page, filter owner/state before paging, and permit at most one hundred retained requests per application. Blank/invalid messages, duplicate open areas, stale revisions and excess requests fail without changing the application. Only current canonical owners may create/cancel their requests; staff privileges do not override the owner portal. Actual corrections keep their own independent authorization.

An uncertain write keeps one captured action in memory. **Retry captured action** resends exactly that reference, revision and message; an accepted original retry returns its original result even after later corrections, admission decisions or matriculation. It never reopens a closed request or repeats a notification. The capture also stays locked when saving succeeds but the required current-request read fails, including a conflicting read. Recover the same action and accepted request page before changing views, using a correction editor or leaving. Refresh, editing, local discard, drawer closure and competing navigation cannot abandon that unresolved action.

A definite refused action releases its old capture and requires **Refresh requests** before another write. Its original area and unsent message/reply remain in memory through failed refreshes. The fresh list supplies the current application revision; a new submission is deliberate. A reply whose original request is no longer open remains separately visible as **Unsent follow-up message** and never becomes a reply to a newer request. Completed requests and applications no longer accepting requests offer no obsolete action. Applying an independently authorized correction still returns with the working reply intact, requiring a separate reply/closure.

Unsent drafts survive ordinary temporary read failures. Access denial or an invalid current packet clears private details and focuses the local alert. Detached, hidden, replaced or exited surfaces cannot accept late replies, issue a new command or start another private read. Page exit clears retained controls and captures. Private text is rendered as text and is never placed in browser storage, logs, email or background jobs. See the [connected follow-up completion checks](student-browser-qualification.md#application-correction-follow-up-completion-bundle).

The request envelope, messages, replies and two bounded action receipts are encrypted operational CRUD casework in ULID-keyed `sis_admission_change_requests`, with indexed routing/state and compare-and-swap revisions. Required audits, account/application locks, source-history verification and final authority/source rechecks commit with the working change and update reference. Formal program/intake writers continue to preserve actual changes in the one existing protected journal. The additive migration inherits referenced PostgreSQL ID collations on converted installations, compiles for all five supported schema dialects, preserves existing facts on repeat, and refuses destructive rollback. Institution-approved retention/disposition remains separate; the follow-up list is not an academic-history or general reporting source.

## Work the follow-up queue

The assignment filter and due-date checkbox share a bounded field group. **Refresh queue** applies those choices; paging sits above the results. Changing filters leaves the accepted results visible with their submitted criteria and a reminder to apply the draft. Editing filters during a pending read leaves that response unapplied. **Back to Admissions** closes the queue.

From **Admissions**, choose **Follow-up queue**. Filter **All open**, **Assigned to me** or **Unassigned**, optionally check **Due today or earlier**, then refresh. Open/waiting cases and applications with pending applicant correction requests appear in pages of twenty, ordered by application identity with exclusive cursors. Private notes, instructions and encrypted case/request payloads are not loaded into this queue.

The follow-up date is the earliest of the case's explicit follow-up date and its unfinished checklist item dates. Completed or not-needed items contribute no deadline. Done cases leave the queue unless an applicant correction request is still open; their completed casework remains unchanged. Dates use the institution's configured clock; the queue displays the institution date used for the comparison. This queue tracks work; it does not send automatic messages or make admissions decisions.

## Recover admissions queue pages and selected returns

Both **Follow-up queue** and **Withdrawal requests** retain the accepted page when another page cannot be read. **Retry queue page** repeats the exact failed cursor and submitted filters, including when a newer filter draft is present. An initial failure has the same local retry without private upstream diagnostics. Refreshing the accepted page rereads its current position; **Find current follow-up work** or **First requests** deliberately starts again. Both queues stop after fifty pages. Withdrawal requests also have **Previous requests**.

Open an application and use **Back to follow-up queue** or **Back to withdrawal queue** to reread the accepted position and restore focus to the selected row. An unsent follow-up filter draft remains separate. If completed casework, approval, reassignment or another change removes the selected work from that page, the queue explains the missing membership and keeps its position. It does not jump to a different application. These are current operational pages, not a frozen historical snapshot.

After withdrawal, the formal **Return to review** command stays in **Application tasks** and does not replace the queue return in navigation.

An unavailable selected-application read offers **Retry selected application read** and the queue return. Reading or retrying makes no admissions decision. Existing editors still guard unfinished drafts, unresolved writes and pending private reads before leaving. Access denial or invalid private page data clears queue details and filters; closed, replaced and retired controls cannot restore earlier responses. Reopen after authority is restored.

Both queues verify the requested page position even when a response contains no rows. Follow-up results also have to match the submitted assignment and due filters.

The [connected queue qualification](student-browser-qualification.md#admissions-office-queue-and-selected-return-recovery) follows real checklist completion and a separate approved withdrawal through fresh admission, offer acceptance, matriculation and billed registration. Original protected receipts and later facts remain intact; older superseded working-case saves remain conflicts.

## Report on casework and return to the application

In **Reports → Report Studio**, the **Applications & admissions** source now includes **Casework office**, **Casework status**, **Next casework due date** and **Casework updated UTC**. These are current operational routing facts, separate from the application’s admissions decision. The due date is the existing earliest unfinished-item/follow-up deadline used by the work queue; a done case has no next deadline. Missing casework remains blank rather than appearing open or unassigned by inference.

Three starting points reuse the visual builder:

These report starters describe staff casework. Applicant correction requests are handled in the follow-up queue and are not added as reportable message data.

- **Admissions follow-up** lists open/waiting casework for applications that are not withdrawn, with program/intake and both application and work statuses. Add a due-date condition for the institution-calendar cutoff you want; the starter does not silently choose today.
- **Admissions workload by office** counts distinct applications by office and work status under those same filters. Distinct counts avoid inflation when authorized related student records are joined. Add the desired named relationships and conditions using the ordinary builder.
- **Applications without casework** finds applications with no case row. It includes all application statuses until you deliberately narrow them; it does not certify that guidance is required or automatically create a case.

Staff who also have `sis:person:manage` can add **Assigned colleague** and **Assigned account reference**, or use them in filters. The name follows the canonical person/account link and reflects current labels. An assignment with a missing person link has no inferred name. A recorded assignee is not a claim that the account remains eligible for new assignments, and reporting never grants admissions access through assignment. Names, emails and private staff records are not made generally reportable by adding casework fields.

Saved reports use existing dynamic/static, sharing, expiry and CSV controls. Readers require current report-run and admissions permissions; assignee fields retain the additional person duty, even when hidden in filters. A dynamic report follows routing changes; an earlier static capture retains its original answer. Private notes, checklist labels/instructions, next-step prose, application answers and encrypted payloads remain excluded from the report registry and SQL selection. Reporting reads the indexed operational projection and does not decrypt or replay every case.

A saved **dynamic**, ungrouped application report that includes **Application reference** offers **Open an application from these results**. Choose the displayed row to open the existing current application review, which independently checks access. **Back to report** reopens and refreshes the saved report. Unfinished casework, documents, offers and other guarded forms keep their existing protections; an unsuccessful application read restores the saved report with an error. Static captures, summary rows and draft previews offer no action. Opening a case does not assign it, send a message or make an admissions decision.

This slice adds no migration, new event, case store, report engine or automatic follow-up job. The same authorized casework editor remains responsible for changes. Institutional retention, broader admissions facts and other reporting datasets remain on the roadmap.

## Applicant next steps

When the program or entry term changes while the application list is open, guidance withholds its instructions and shortcuts. **Refresh this application** retrieves only the selected application through the existing owner and submission checks. The new application draft remains in place. Reopen **Next steps** on the updated row to check the current instructions.

Applicants open **Start your application → Your applications → Next steps** for the relevant program/term. The read happens on demand and preserves a new application being edited on the same page. It shows the office, applicant next step and only the checklist items staff marked visible, including instructions, progress and due dates. It excludes private notes, internal tasks, assignee identities, work status and revision metadata. Staff privileges do not override ownership on this portal endpoint.

Use **Review pending item**, then **Next pending requirement** or **Previous pending requirement** to follow every required pending item without reloading. The review follows the listed dates, keeps the office order for ties and places undated work last. The checklist itself stays in the office order. Each focused heading announces its position. **Return to pending requirements** moves focus back to the summary. Use **Review checklist questions** to reopen an existing question or prepare a follow-up for this application.

**Reload next steps** returns focus to the same visible item if you were reviewing it, even if admissions marked it received or moved it in the checklist. If the item is no longer visible, focus returns to the next-steps heading.

From that guidance, **Open this application’s documents** and **Check this application’s admission offer** open the existing panels for the same application. Each reads independently when opened and offers an in-place retry if the read fails. Returning to an already open panel preserves any file selection or response draft. These actions do not upload a file, change the checklist, or respond to an offer.

If staff have not added guidance, the portal directs the applicant to contact admissions. Checklist progress alone is not an admission approval or registration confirmation. Reading next steps neither changes the application nor writes an event/audit. Closing it or refreshing the application list prevents detached viewers from restoring late results.

**Current application status** distinguishes acceptance, a recorded offer
response, and completed matriculation. After verified matriculation,
**Check registration options** opens registration with the entry term from that application selected, including a corrected or deferred intake. If the application row and current guidance disagree about the term, reload your applications before registering. An unavailable term requires a new search. Registration still requires a separate review and confirmation.

A closed or unverifiable application directs the applicant to
admissions, with any applicant-visible office instructions still available.

When you have an open correction request, **Review open correction requests** opens the active list for that application and moves focus to **Open requests**. The request text stays in the correction panel. If you switch from closed requests, any unsent draft stays available. Sending or cancelling a request refreshes the open guidance when the first request opens or the last one closes. The application decision remains separate.

When an admissions reply is available, choose **Review admissions replies** in Next steps or in an open admissions update. **Admissions replies** lists replies for this application and account, ten at a time. **Closed requests** also includes your cancellations. Return to **Open requests** to continue an unsent question. Guidance shows only whether a reply exists.

**Next steps** shows when a withdrawal request is awaiting admissions review.
**Open withdrawal request** takes you to the selected application’s withdrawal panel
for its current status and available actions. Submitting or cancelling the request
refreshes the open guidance while the application retains its own status.

When admissions requests answer changes from the current applicant, **Open
requested answer changes** opens the submitted answers for that application.
The instructions remain in the answer reader. A saved resubmission refreshes
the open guidance and removes the action once the request is resolved.

Withdrawn applications are paused in the follow-up queue without changing their working case, unless an applicant correction request still needs a response. Returning one to review restores its unfinished tasks; this is separate from changing a student record or closing a person account. See [application withdrawal](admissions-decisions.md#withdraw-an-application-or-return-it-to-review).

## In-portal admissions updates

Before displaying guidance and acknowledging an update, the reader verifies its application, program and entry term against current guidance. A change of program or term leaves the notice unread. Choose **Refresh updates** to get the current heading and reopen the notice. The notice query uses the current application and keeps guidance text outside the notification record.

Applicants can choose **Admissions updates** from their application toolbar or campus-services navigation. This page is available to a signed-in person before they have a student record. It loads only update metadata, without requesting the full student overview. Updates show the application program and entry term, the update time and whether they are unread. Use **Read update** to open the current next steps. **Include read updates** and explicit refresh let applicants revisit earlier guidance; lists contain twenty records per page.

The list checks the requested read filter and the timestamp and reference used to continue. A reply for a different page clears the prior private updates even if the reply is empty.

In an open notice, **View application** takes you to the matching application, including older records outside the first page. The browser clears the temporary link fragment and requests only that application for the signed-in owner. If the reference cannot be verified, choose **Return to latest applications**. Opening the link does not load answers, change the application or acknowledge a second notice.

The shared workspace and signed-in portal bell includes admissions notices in [one account list](account-notifications.md). Choose **View admissions update** to open that exact notice's current guidance, application history and correction-request controls, or choose **Delete notification**. The bell has no preference editor or read filter. Its visible-page count includes unread admissions notices, including those beyond the first page. Sound and display preferences remain under the person's workspace record or portal **Personal information**. Following a notice link still requires its current original owner; a copied, deleted or inaccessible link reveals no application content.

If the update list temporarily fails, a link to a specific notice can still open its current guidance after the notice and application are verified. An access refusal on the list stops the link and clears private details.

Saving a change to applicant-visible office, next step or checklist guidance automatically creates an unread update for the application's current owner. Staff-only notes, internal tasks, assignments and working status stay silent unless an enforced checklist changes the applicant's generic readiness message. That message never identifies hidden tasks or their counts. The update and case save commit together. Existing cases receive no fabricated backfill; their next visible change creates the first update.

Each application/owner pair has one reference with a public-update counter. Repeated changes coalesce into that reference, so it is an inbox of current guidance, not a timeline of earlier wording or an extra event journal. It contains no copied checklist, note or message body. Private case revisions do not advance its public counter. Changing the person account owner makes earlier-owner references inaccessible; staff authority cannot override current ownership.

Loading the list does not mark updates read. After successfully opening guidance, the page submits an explicit, CSRF-protected read confirmation for the update it displayed. A delayed confirmation cannot hide a newer update, and repeating an older confirmation cannot undo a later read. Closing the viewer before guidance arrives prevents that detached request from confirming the update. Read-state changes require audit and commit atomically.

If the read confirmation is interrupted, choose **Try again** inside the notice. It repeats the confirmation for the same notice, application and revision while keeping the open guidance and any unsent question. If only the list refresh failed, retry reloads the list. A newer update remains unread until you open it.

If the delete response is interrupted, **Retry deleting this update** sends the same notice, application and revision. A later notice stays in the list. A changed revision requires a refresh. If deletion succeeded but the list failed to reload, choose **Refresh updates**. The list and notification bell check all three values before showing success. A repeated deletion confirms absence from this account and reveals nothing about another account’s notices.

**Delete update** physically removes the selected personal notice and its read counter from the database. It does not delete or change the application, working case, correction requests, earlier decisions, protected event history or required minimal administrative audit. There is no notification archive, trash or undo. On the separate updates page, use **Include read updates** to find a previously read notice for deletion. A stale delete cannot remove a newer public revision; refresh before trying again. Repeating an accepted delete is harmless. Retrying the original case save or changing private staff notes does not recreate it; a genuinely later applicant-visible update creates a fresh notice identifier. Account relinking does not transfer the earlier account's notice.

Read and delete operations recheck the signed-in account, canonical person and current application under the same transaction as required audit. A failed audit or changed source rolls the operation back. Access loss clears private details; late responses cannot restore a closed viewer. Failed refreshes preserve drafts, and a successful deletion is still reported as saved if reloading the remaining list fails. No new schema or historical backfill is needed for these controls.

These are in-portal updates. This workflow sends no email or push messages and does not start a background delivery job. Institutions should continue using their established delivery channels for time-sensitive communication.

## Applicant application history

Applicants open **Start your application → Your applications → Application record → Application history** for an application. A direct staff application has the same history action even when it has no form answers. **Admissions updates → Read update → Application history** opens the same owner-only view without loading the student overview or changing the update's existing read receipt.

The view separates **Original submission** from the **Current planned program and intake**, and labels the current status and when those details were checked. Original labels and submission timing come from genuine recorded submission evidence. Program/intake corrections retain their before/after labels; calendar approvals show their actual retained dates and academic-year label. Earlier missing submissions remain **not recorded**. A current observation shows when the status was seen, with its earlier effective timing explicitly unknown.

The recorded list includes submissions, admissions decisions/corrections, actual program/intake changes, answer resubmissions and withdrawal/return-to-review decisions. Current matriculated status points to **My campus**; it does not invent a matriculation entry or date in the separate admissions stream. Existing **Admission offer** controls continue to handle addressed letters and responses. The history view excludes letter contents/activity, staff reasons, actors, document/checklist evidence, application answers, event/operation identities and raw protected envelopes.

**Open next steps** returns to the existing application-specific guidance controls. Opening history respects an unfinished answer revision; declining the leave prompt keeps that draft and performs no history read. History and answer details share the existing application workspace without replacing a new application being edited. Closing history returns focus to its opening action. Each button uses the portal's Bootstrap branding and icons, with scoped heading sizes, wrapping cards and keyboard-visible focus.

### History pages and access

History loads only when requested. The backend verifies the protected application and its current projection, reads up to ten journal entries per page and returns only the approved applicant fields. Some pages can contain no applicant-visible entries after private letter activity is omitted; **Next history** continues to the next committed page. The first request freezes the history head. Current details shown by the browser remain the snapshot checked when the view was opened; later appends do not silently enter those pages. **Refresh history** deliberately starts a new snapshot. A failed refresh or next-page read preserves the already loaded details and retry position.

Previous pages reuse accepted page data in memory, with a limit of two hundred pages and only the selected page rendered. Closing, switching applications, leaving the page or access denial clears the private view; no history is stored in local/session storage. Unseen pages recheck the signed-in owner. A denied response or a reply for another application or cursor clears earlier cached details and paging actions. Detached, closed and superseded requests cannot reopen a view or replace another application's history.

This route requires the current person/account to own the application, even for an account with staff or super privileges. Staff use their separately authorized application review. The read locks the person/application, verifies the existing journal, records a minimal access audit and rechecks the actor, owner, current labels/application and both admissions/matriculation heads before returning. An audit/source/ownership change or damaged history returns no partial private result. Existing bounded replay limits remain in force; an oversized or unsupported history needs office review. Opening the view never creates an observation, repairs a projection, changes status or marks an update read.

Browser responses stay private/no-store with debug suppression. Focused validation covers 87 distinct PHP/HTTP/adjacent cases, twenty application/update browser cases and eleven adjacent JavaScript cases. Browser checks exercise delayed/denied reads, cached and failed paging, original/current labels, answer-draft preservation, keyboard/focus, axe and 320 px / enlarged-text layouts. No migration, new report, permission grant, event type or journal is added. The native PostgreSQL application history is checked separately read-only; this view's fictional SQLite/HTTP/browser coverage does not complete every native-engine or institutional acceptance gate.

## Message an applicant

Choose **Message applicant** in application review when you have Communications and person-directory duties as well as admissions access. This opens the [shared Communications workflow](communications.md#message-from-a-person-student-or-application) with the applicant's enabled linked account selected. Save or clear any unsaved casework or educational-background/review feedback first; the shortcut preserves unfinished work rather than discarding it.

Write and save the message, review the recipient, then queue it. Sending still requires the existing separate background-delivery confirmation and configured server worker. Use **Back to application** to continue admissions work. Private notes and application responses are never prefilled into the message. These are deliberate staff messages; saving visible checklist guidance continues to create only the in-portal update described above.

## Private working documents

The upload form is available only when uploads are enabled and there is room for another retained file. The service checks the application and person limits again when saving. If uploads are unavailable, contact admissions for delivery instructions. You can still look up a previous upload by reference. The applicant view omits staff-only files and inventory counts. Staff can still retry pending scans when scanning is enabled.

Open **Documents** in staff application review or **Your applications → Documents** in the portal. Portal editing opens at full width below the application list. Files and filenames load only when the panel is opened. Owners see only files shared with them on their own applications; admissions staff use a separate authorized route. Applicant uploads are visible to their owner. Staff uploads default to staff-only; records staff with the independent document permission can share a file with its applicant or restrict it later. Hidden files and their names do not appear in the owner inventory. Staff privileges cannot override ownership on the portal route.

When deployment setup is complete, choose one PDF, JPEG or PNG of up to **5 MiB**, then **Upload document**. The server checks the bytes instead of trusting the browser's media type or filename extension. Each application can retain twenty documents, and each person can retain fifty across applications. Originals are immutable: upload a replacement as a new file. An interrupted request can retry the same selected file without creating another document or duplicate audit. Changing the file or its initial audience starts another upload reference. A retry preserves the accepted upload without reversing later access changes.

### Check an upload after leaving the page

Before sending the file, keep the **Upload reference** alongside the application reference in a private place. If the upload response is lost, choose **Check original upload** to verify the saved record without sending any bytes again. When confirmed, the panel refreshes the current document list.

After closing the drawer or tab, sign in with the account that uploaded the file and open **Documents** on the same application. Use the same portal or staff workspace as before. Enter the number in **Saved upload reference** and choose **Find my upload**. The receipt shows the original upload time and the current scan status. **Clear upload receipt** clears the reference and result.

Only the original uploader can check this receipt. Applicants can check only files still visible to them. An unconfirmed reference can mean the file is unavailable, hidden or removed. It does not prove that the original upload failed. A receipt does not grant permission to download a file.

**Retry original document upload** sends the same file, reference and audience. You cannot replace the selection while its outcome is unresolved. If the upload was accepted but the document list could not be read, **Retry document list** reads the list without sending the file again. If the accepted file is no longer visible under current access, the panel says so without restoring the file or its earlier permissions.

If access is denied while reading or updating the document list, the panel clears the selected file, download links and editing controls. Close and reopen **Documents** to check current access. Reopening reads the list without repeating the upload.

An upload starts in **Waiting for safety scan**. The background worker changes it to **Available** only after a successful scan; unavailable scanners and inconclusive results keep it quarantined. A rejected file cannot be downloaded. You can leave the page while scanning and choose **Refresh documents** later. Uploading or scanning does not mark a checklist item received, verify a credential, accept an application or award credit. Staff review the actual material and update working checklist progress separately.

For a rejected file, **Choose a replacement file** takes you to the document selector and preserves any file you already selected. The replacement has its own upload reference and safety scan. If online uploads are unavailable, the document panel directs you to admissions for replacement instructions.

Available files download as private attachments with a neutral filename. They are never published as media, rendered inline or sent to an AI provider. The application encrypts durable file contents and metadata, keeps storage outside the public directory and verifies the protected scan/routing state and file digest before download. Filenames, file contents, scanner output and disposal reasons stay out of logs and jobs. Downloads are audited by actor and document reference. Expiry prevents owner downloads; authorized admissions staff can still review retained material.

Before a download returns bytes, the service rechecks current authority, the exact protected document revision, scan/visibility state and owner-access deadline after its required audit. A file restricted or quarantined during completion is not returned; damaged metadata or changed routing also stops the read. Advancing past an owner's deadline blocks that download, while authorized staff retain their separate expired-file review access. Failed completion returns no file and rolls back the read audit and nested changes.

Unfinished file selections and retention forms block switching into applicant messaging or refreshing the document panel. Clear a selection explicitly with **Clear selection** when needed. Application actions—including decisions, histories and opening the person—also respect unfinished casework, documents and education edits. Portal status refresh also preserves pending document work. Late requests cannot restore a detached panel. The shared owner/staff editor uses ordinary labeled controls and an explicit removal review. **File controls** opens one **Access & retention** panel at a time; save or discard changes before opening another file’s controls. Refreshing temporarily disables editing while the request finishes.

### Retention and disposal

Each upload captures its UTC retention deadline from the deployment policy; changing the default later does not silently shorten earlier records. **File controls → Access & retention** requires both `sis:admissions:manage` and the independent protected permission **`sis:admissions:documents:retain`**. Grant the latter deliberately through Roles & access; the regular admin/SIS role does not receive it automatically. Super remains unrestricted.

Authorized staff can **Show file to applicant**, **Keep under hold**, release a hold, or extend retention with **Extend through**. An extension runs through the end of the chosen day in the institution’s time zone (`app.timezone`), for example 11:59 PM Pacific Standard Time, and is saved as the matching UTC moment. Extensions saved before this change keep their recorded end of day in UTC. **Save controls** applies access, hold and deadline changes together; changing applicant access has its own audit entry. Holds prevent disposal and survive rescanning. Changes require the current document revision and required audit. Admissions staff can **Quarantine for recheck** to block an available file immediately, or **Retry scan** after a scanner problem is resolved. Both reuse the same bounded worker; files remain unavailable until another successful scan.

Files selected for a recorded admissions decision show **Used in an admissions decision** and cannot enter ordinary disposal, even after a manual hold is released or the original retention date expires. The disposal review verifies the protected decision history as well as the file marker. There is no ordinary button to release formal evidence; a future institution-approved disposition workflow must handle that separately.

Expiry alone never deletes a file. For an expired file without a hold, enter a reason and choose **Review file removal**, then **Permanently remove file**. Confirmation is bound to the actor, file and reviewed revision and expires after twenty minutes. A newly placed hold, changed audience, extended deadline or changed scan state invalidates it. Editing the reason or unsaved retention fields invalidates the on-screen confirmation too.

New removal reviews also bind the current application/person hold reference. A hold placed and later released after review still requires a new review, even when no hold remains active. Confirmation rechecks the protected approved row, current holds, formal decision-evidence protection, authority and expiry after required audit. A failed final check restores the original metadata and prevents cleanup approval; file bytes remain unchanged.

The removal preview shows **Reviewed removal reason**, using the normalized reason returned with the protected review. A changed/expired 409/422 response removes **Permanently remove file**, keeps the reason and returns keyboard focus to it; choose **Review file removal** for a fresh proof. A temporary transport/server failure keeps the exact original confirmation for deliberate retry. Starting another preview removes the obsolete confirmation even when the new preview cannot load. Denied 403/404 responses clear private filenames, selected files, reasons and controls and focus a local status; an ended session uses the existing sign-in boundary. Detached or superseded replies do not restore earlier private controls.

Approval makes the file inaccessible immediately and replaces identifying metadata with an encrypted disposition receipt. The worker then deletes the encrypted artifact and marks the reference disposed. Cleanup can resume after interruption and still runs when new uploads are disabled. A late scanner result cannot restore a disposed file. A repeated accepted confirmation does not duplicate the approval or reverse later state. It remains an original receipt after later hold decisions or review expiry. A hold accepted after completed approval protects remaining bytes until released; it does not undo that earlier metadata disposition. There is no automatic deletion of rejected files or mass purge.

Uploads remain working attachments until staff deliberately select them in a [decision review](admissions-decisions.md#select-document-evidence). Case/person-wide holds and working document-retention categories are available below. Person-level periods (three years after the decision for applicants who never enrolled, five years after the last enrollment for students) list people for a reviewed removal of all their eligible files at once; see [Uploaded document retention](document-retention.md). Formal evidence disposition, backup disposition and deployment acceptance remain separate work. Before approving disposal, the institution must determine whether an original is required by its own retention, verification or hold procedures. This feature does not establish legal compliance.

### Case and person document holds

In **Admissions → application review → Documents**, staff with both `sis:admissions:manage` and `sis:admissions:documents:retain` see **Document preservation**. These controls remain available when new uploads are disabled and before the first file is uploaded.

- **Place application hold** protects admissions files for this application, including later uploads.
- **Place person hold** protects admissions files across every application belonging to this canonical person, including later applications and uploads. It does not place a hold on unrelated transcripts, financial records or other artifact stores.
- Enter a reason, choose **Review hold change**, then **Confirm hold**. **Revise hold change** retains the reason; **Cancel hold change** returns to the document panel. Reasons and confirmation proofs remain only in browser memory. Unfinished hold changes prevent refresh, file-control changes and other application tasks from discarding the review.
- Release each scope separately, with a reason and reviewed confirmation. Releasing a case hold leaves a person hold intact; releasing either scope does not clear per-file holds, shorten retention or release recorded decision evidence. Holds have no automatic expiry.

One active hold is allowed per scope. Each placement has its own ULID record and keeps its placement reason, recorder and UTC time after release; release retains a separate reason, recorder and time. **Hold history** shows twenty records per page with **Earlier holds** and **Newer holds**. It includes this application's holds and the person's shared holds; it excludes other applications' case-only holds. Displayed account names are current labels for the retained recorder identities; unavailable accounts remain identified in protected records.

Holds prevent disposal, not safety scanning. They neither make a file public nor change applicant download expiry. Applicants receive no hold history, reasons or retention controls. Ordinary admissions staff can see that a file is protected without receiving the custodial reasons. Staff who lose custodial authority cannot read or change the hold records.

Both disposal review and confirmation recheck current holds. A hold accepted after disposal approval also stops pending physical cleanup of an artifact still on disk. The prior approval has already removed the filename/access metadata and made that file unavailable; a subsequent hold preserves the remaining encrypted artifact without restoring that metadata or applicant access. Files physically removed before a hold was accepted cannot be restored by this control. Releasing the last applicable scope hold allows previously approved cleanup to continue.

Placement, release and physical deletion share the canonical-person lock. The worker authenticates current hold metadata before deletion and performs the local unlink while that lock is held. Scanning remains outside database locks. Preserved cleanup rows are skipped when choosing work so they cannot block unrelated cleanup or scans; a hold appearing after candidate selection is checked again under the lock. The existing one-to-three-document worker limit remains unchanged.

These holds are operational CRUD with required atomic audit, not a second domain event journal. Metadata and routing are encrypted and authenticated. Twenty-minute reviews bind the actor, application, scope, action, reason and current scope revisions. Confirmation rechecks permissions, parent identity, sources and expiry under shared locks and after audit. A place/release cycle invalidates an earlier unconfirmed review even if no hold is currently active. Matching accepted retries return the original placement/release outcome after later releases, new cycles or proof expiry; they do not reapply the action.

Migration **20261122000001** adds the empty protected hold table and portable indexes/foreign references. It grants no permissions and invents no earlier holds or academic events. Its schema compiles for MySQL, PostgreSQL, SQLite, SQL Server and Oracle; this is not live qualification of all five engines. For a focused real-router check, run the configured PHP interpreter with `tests/Support/ConsoleStatusSmoke.php check-document-holds`. It uses fictional SQLite records and checks CSRF, private/no-store responses, debug suppression, dual authority, applicant privacy, confirmation/release and exact retries.

### Recover a hold decision or history read

Keep the **Hold decision reference** shown during review. To verify an earlier placement or release, open **Documents** on the application where you recorded that action. Under **Document preservation**, enter the reference and choose **Find my hold decision**. You need the original staff account and both admissions and document retention permissions. A review alone has no receipt.

The receipt shows the original action, scope, time and hold reference. Choose **Check current hold status** to see whether that hold is still active, was released, or was followed by another hold in the same scope. Retry the check from the receipt after an interrupted read. A release has its own decision reference. For a person hold placed through one application and released through another, check each decision on its original application. **Clear hold receipt** dismisses the result. Use **Refresh documents** for current preservation status. Reading a receipt cannot reinstate or release a hold.

If a placement or release may have been recorded, use **Retry original hold confirmation**. The browser sends the same operation and reviewed proof. The reason, revise and cancel controls, and workspace exits stay protected during recovery. Once a receipt is verified, **Retry reading current documents** only reloads the document list. It does not submit another hold decision. The list reflects later independent holds, and loss of access clears the private draft.

After a definite conflict, use **Refresh hold context**. An unavailable read keeps your exact reason. If the selected hold or scope changed, cancel the draft and refresh documents to inspect the new facts. The old release will not be redirected to a different hold.

**Hold history** opens a current first page. If a history page is temporarily unavailable, **Retry hold history read** requests the same page while retaining the last successfully loaded page. Reopen history to start a fresh discovery after the fifty-page limit. History reads do not change protection, applicant visibility, or file deadlines.

In the connected fictional admissions journey, a lost person-release reply and an unavailable document read recover around a later case hold. The applicant’s scanned download, original application answers and the subsequent single billed registration stay intact. Recovery does not change existing storage or preservation rules.

### Retention categories and file classification

Use **Admissions → Document retention** to configure working admissions-document categories before uploading or reviewing files. This setup requires both `sis:admissions:manage` and `sis:admissions:documents:retain`, independently of the offer/checklist policy permission. Those same two capabilities protect classification and custodial history.

The library supports up to **25 categories**, including retired identities. Each has a stable ULID, an immutable institution-defined code, a name, **1–3,650 days from upload**, and an availability switch. Codes use uppercase letters, digits, periods, underscores or hyphens and start with a letter. Retire an existing category rather than deleting it or repurposing its code. Names and periods can change in a later policy; previously selected definitions retain their original meaning.

Choose an active **Default for new uploads**, or keep **Deployment fallback (uncategorized)**. Enter a reason and choose **Review retention change**, then **Confirm retention change**. The review identifies the proposed default and category definitions. **Revise retention change** preserves the draft; **Discard retention changes** restores the loaded policy. Back/refresh controls preserve unfinished changes. **Earlier policies** shows retained definitions, reasons, UTC recording times and current labels for the actual recorder accounts, twenty publications per page.

A confirmed policy affects subsequent uploads only. Every new owner/staff upload captures its selected policy identity/revision, category definition and days, or the actual deployment fallback used at upload. The initial basis is retained with the upload's actual actor/time in protected operational storage. Upload retries keep the original basis even if today's default changes. Upload availability, scanner review and a valid deployment fallback remain deployment controls; publishing categories does not enable uploads or approve a scanner.

For a retained file, open **Documents → File controls → Document category → Classify document**. Choose a currently available category and give a reason. Review the recorded earlier basis, proposed basis and current/proposed deadline before confirming. Category days run from the **original upload time**, not the classification date. The accepted deadline is the later of the file's existing deadline and the selected category's deadline. A shorter category never shortens an existing deadline or reverses an explicit extension. Classification preserves the applicant download cutoff as well as sharing, scan state, file/scope holds and formal decision-evidence protection. New uploads capture a separate applicant cutoff; for older files that used one expiry for both purposes, classification explicitly preserves that actual earlier cutoff. It never reopens an expired applicant download merely by extending retention. Staff see **Applicant access ends** beside a shared file’s **Retention ends** deadline. Both, like upload, hold, retention-decision, update, withdrawal and change-request times across admissions, show in the institution’s named time zone, followed by the viewer’s own time when their device is set to another zone. Explicit sharing and manual **Extend through** controls retain their earlier ability to extend applicant access, with a separate audit entry when that cutoff changes.

**Classification history** retains initial upload capture and later explicit classifications separately, including earlier/proposed basis, deadline, reason and recorder. Pages contain twenty decisions for that file; no filename or file contents are copied into classification records. Earlier files without recorded policy evidence remain **Earlier retention basis unknown**. The first explicit classification records that unknown earlier basis; it does not invent an earlier category or configuration. Protected history and original receipts survive approved disposal without recreating the file or its access metadata. Ordinary inventory still omits removed files; broader institutional retention/disposition of reference records remains separate.

Both policy publication and file classification use twenty-minute actor/source-bound reviews and exact original-result retries. Configuration writes and uploads share the permission lock; file changes additionally share the canonical-person/document locks with other document controls. Confirmation rechecks the policy, file version, parent, authority and proof expiry through mandatory audit. Document metadata, classification and audit commit together; failed checks roll back all database changes. Successful upload metadata/basis capture and its existing upload audit are also atomic. Replayed receipts do not publish another policy, extend retention again or resurrect a disposed file.

The staff editor preserves classification reviews while other file-control drafts are unfinished. Permission loss clears affected private controls/history, and closed drawers ignore late setup responses. Policy/category reviews support keyboard focus, Bootstrap controls/icons, narrow reflow and enlarged text; confirmation focus waits for layout and remains visible below the drawer navigation. Labels use `trans_html` because translated HTML is not allowed, and browser insertion remains text-only. Applicant document responses contain no custodial classification history, policy basis or private reasons. Ordinary admissions staff can see a file's current recorded basis without gaining custodial history/editing authority.

Migration **20261122000002** creates empty protected policy-definition and file-classification tables. It changes no earlier file metadata, role grants or domain events. These are versioned operational definitions and records, not a second domain event journal. SQLite behavior and five-dialect schema compilation are tested; native MariaDB policy/receipt/history queries have also been checked. Use the configured PHP interpreter with `tests/Support/ConsoleStatusSmoke.php check-document-retention` for the focused fictional real-router/CSRF/private-response check.

Institutional categories describe this working document-retention workflow. They do not certify credentials, establish a legal retention minimum, release formal admission evidence, or replace backup/orphan disposition and scanner deployment acceptance.

### Operator setup

1. Apply migrations **20261117000004**, **20261122000001** and **20261122000002**. The former adds `sis_admission_documents`, ULID references, queue/quota indexes and the protected retention permission; the second adds scoped document holds; the third adds protected retention definitions/classification records. They change no academic/profile events or role grants.
2. Provide PHP `fileinfo`, set `upload_max_filesize` to at least `5M` and `post_max_size` to at least `6M`, and allow the multipart request through your web server’s body limit (at least 6 MiB). Provide private writable `storage/app/admissions/documents` storage, and a supported, updated ClamAV daemon with its `clamdscan` client. Use a restricted local socket. See the [official scanning guide](https://docs.clamav.net/manual/Usage/Scanning.html).
3. Review the daemon's limits and privacy settings before accepting files. Stream/file limits must accept 5 MiB; limit-exceeding and encrypted-document cases must alert rather than pass. Keep signatures current and disable debug/metadata retention and content-logging hooks. Relevant [official configuration options](https://github.com/Cisco-Talos/clamav/blob/main/etc/clamd.conf.sample) include `AlertExceedsMax`, `AlertEncryptedDoc`, `LeaveTemporaryFiles` and `GenerateMetadataJson`. Protect PHP upload temporary storage and ClamAV temporary storage too; HTTP uploads necessarily pass through PHP's temporary upload handling before durable encryption.
4. Set an institution-approved retention period and scanner executable in `config/admission_documents.php` / environment. Defaults keep new uploads off:

   ```dotenv
   SIS_ADMISSION_DOCUMENTS_ENABLED=false
   SIS_ADMISSION_DOCUMENT_RETENTION_DAYS=0
   SIS_ADMISSION_DOCUMENT_SCANNER=/usr/bin/clamdscan
   SIS_ADMISSION_DOCUMENT_SCANNER_REVIEWED=false
   ```

   Choose the retention days deliberately, verify the scanner configuration and real clean/rejected/failed-scan behavior, then set both boolean flags to `true`. `SCANNER_REVIEWED` records operator acknowledgement; it does not inspect the daemon's settings. The `clamdscan` client cannot override daemon engine policy.
5. Run Codefy's existing server scheduler once a minute. It registers **`sis:admissions:documents --apply --limit=1`**, with one instance at a time. For a manual bounded pass, use `php codex sis:admissions:documents --apply --limit=1`. Without `--apply`, the command only shows usage. A client attempt times out after twenty seconds; unavailable scans wait fifteen minutes unless staff request a retry, and abandoned claims can be reclaimed after five minutes. The browser never scans or deletes file contents.

Back up the database, encrypted artifact directory and the institution's application encryption key together. The database alone does not contain the uploaded bytes. Filesystem writes and database commits cannot form one transaction: failed in-transaction uploads attempt cleanup, and unindexed encrypted artifacts left by interrupted commits are never served. Administrators must include orphan-artifact reconciliation and backup disposal in their storage procedures. Broad automated storage cleanup is not enabled by this feature.

Runtime tests use fictional files and injected scanner outcomes. No real scanner is installed or launched by the tests. Schema compilation is checked for the framework's five supported database dialects; deployment scanning acceptance still requires the institution's actual daemon configuration.

## Storage, privacy and setup

Migration **20261117000002** adds `sis_admission_cases` and `sis_admission_checklists` with ULID primary keys, parent references and indexes for assignment, work status, due work and preset scope. Case contents, preset definitions and request fingerprints are encrypted. Only the routing fields needed by the staff queue remain separate indexed columns. Detailed reads verify protected content against its parent and routing metadata; unreadable data is rejected. Applying this additive migration converts or deletes no existing application, profile or event facts.

This is audited CRUD for working case data and mutable setup, consistent with the selective event-sourcing boundary. It does not introduce another event table or manufacture historical events. Case saves lock the canonical person and application, use expected revisions, and recheck the actor and admissions permission after waiting and before completion. Preset saves serialize the author/configuration rows and recheck form-management authority. Audits and changes commit atomically. The existing authoritative admission decision/reason and matriculation histories remain separate; this checklist is not a retained decision-evidence snapshot.

Migration **20261117000003** adds `sis_admission_updates`, with a ULID primary key, an application reference, a unique application/owner pair and an index for owner/date pagination. It stores only identifiers, public-update/read counters and a UTC timestamp. This operational CRUD table is separate from authoritative admissions history. It neither copies private text nor adds an event store. Owner lookups check both the reference owner and the person account currently owning the application. Retention and account-disposition rules still need institutional configuration; there is no automatic purge.

All endpoints retain framework CSRF for browser mutations, private/no-store responses, and suppression of debug collectors. No notes, answers or definitions enter browser storage, logs or queued jobs. Current actor labels are resolved only for authorized staff views. Both case and preset values are redacted from debugging. There is no delete API or destructive rollback; decide institutional retention, legal holds and disposition before production rather than enabling a speculative automatic purge.

Endpoints are:

- Staff `GET`/`POST /sis/applications/{application}/casework/`.
- Staff `GET /sis/admissions/assignees/` with literal `search` and exclusive `after` cursor.
- Staff `GET /sis/admissions/follow-ups/` with `scope`, `due` and exclusive `after` cursor.
- Staff `GET /sis/admissions/checklists/` with `application_id`, `search` and `after`.
- Authorized preset `GET`/`POST /sis/admissions/checklists/{preset}/`.
- Owner-only `GET /portal/api/applications/{application}/next-steps/`.
- Signed-in page `GET /portal/admissions-updates/`.
- Owner-only `GET /portal/api/admissions-updates/` with `include_read`, `after_at` and `after`.
- Owner-only `GET /portal/api/admissions-updates/{id}/` returns notice metadata for an exact link; guidance remains a separate owner-authorized application read.
- Owner-only `POST /portal/api/admissions-updates/{id}/read/` with `application_id` and the displayed `revision`.
- Owner-only `POST /portal/api/admissions-updates/{id}/delete/` with `application_id` and the exact displayed `revision`. Missing and foreign references return the same response with only the submitted scope and deletion flag.

The additive schema compiles for the framework's five database dialects. Runtime checks cover fictional SQLite data and the configured MariaDB installation. Broader driver deployment acceptance remains separate.

Explicit file bindings for acceptance, rejection and outcome correction now use the existing decision journal. Institution-wide retention/disposition policy, optional automatic email/push delivery and any policy that gates an admissions decision remain later work. New uploads remain disabled until the operator completes scanner and retention setup; use established delivery channels until then.

## Applicant withdrawal requests

[Applicant withdrawal](admissions-decisions.md#applicant-withdrawal) has a dedicated **Admissions → Withdrawal requests** worklist beside the ordinary follow-up queue. Opening a request expands its shared owner/staff panel on the application. Staff can approve withdrawal or close the working request under independent withdrawal authority. Institutional **Policies** default to staff approval. Pending requests pause matriculation and offers, while actual withdrawals preserve person/student capabilities and use the existing protected application history.

Both worklists share [page retry and selected-return controls](#recover-admissions-queue-pages-and-selected-returns). Approving a selected request removes its pending queue membership; returning keeps the accepted cursor and explains the change.

The withdrawal queue verifies each pending request against its application, including the request that determines whether another page is available. It returns routing details without the applicant's private wording. A confirmed withdrawal or request resolution is checked again after audit so that damage to the saved evidence rolls back the action.

[Institutional checklist policy](admissions-decisions.md#checklist-policy-before-acceptance) can now require resolution of saved needed items before acceptance. Checklists remain advisory by default. Current working edits do not rewrite earlier outcomes; the actual decision retains the reviewed checklist evidence.


## Education corrections and owner follow-up

With person-management access, the selected application includes the shared educational-background editor and an on-demand **Education update requests** panel. Admissions review authority still controls **Mark reviewed** and **Request changes**. A saved review retains its own feedback and person-history event. Use **Request an education update** to deliberately compose and send a separate owner-visible follow-up; unsaved background/review feedback stays in place until saved or cleared. Instructions and request resolution use existing profile-request authorization, expected versions, encrypted storage and required audit.

The applicant can open the same education-only follow-up on **Portal → Applications**, edit the existing background and reply without discarding an unfinished application. The personal-information page also retains access to the request. A correction, a response, a background review and a request closure are separate actions. None changes the admissions outcome, satisfies a formal checklist, verifies a credential or awards academic credit automatically. See [the complete education follow-up workflow](person-identity-and-accounts.md#education-follow-up-beside-an-application). No notification, report, migration or parallel person record is added.

## Optional encrypted cloud placement

Deployment operators can select [private S3 document storage](private-s3-documents.md) while keeping the same upload, quarantine, clean scan, owner/staff visibility, evidence and reviewed disposition workflow. Local storage remains the default. New uploads stay encrypted locally through quarantine; the scan worker transfers only clean files after committing the result. A pending transfer keeps the clean local original available. Students never receive bucket URLs or credentials; new placement does not change an earlier file's retention deadline or historical decisions. Operators must cache verified encrypted copies before a complete backup and retain the original placement receipts for recovery and exact-version removal.

## Recover an application intake view

Use the internal application ULID to inspect an intake view that is missing or disagrees with the original submission.

```sh
php codex sis:projections:application-intake --application=APPLICATION_ULID --json
```

Inspection writes nothing. If it reports `needs_reconciliation`, preserve the original evidence, drain writers, enter maintenance, and rerun with `--apply`. Reinspect for `ready`, then confirm the original submission dates and intake in the authorized reader or report. The repair verifies the selected admission history, the recorded matriculation history when present, and the receipts referenced by those events. It restores only the intake index from the original submission, including its channel, original term, and recorded dates. It does not use the current planned term or a later program decision as the submission date or context.

An application without an original retained submission returns `unrecorded` when no intake view exists. The tool will not infer a submission for it. A damaged journal, missing receipt, competing claim on the original submission, or changed source stops repair. It does not restore submitted answers or other retained originals, change the application or matriculation outcome, create a student, or send an update. Use the [emergency recovery runbook](emergency-history-recovery.md) for those failures. Replay is bounded by 500 events by default, at most 2,000, four MiB of decoded history and five cooperative seconds. Set deployment statement and lock timeouts for database waits.

The isolated PostgreSQL case verified read-only inspection, refusal on missing or conflicting evidence, rollback after an injected write failure, and exact intake restoration after later program correction, acceptance and matriculation. Original retries returned the same outcomes without duplicating the canonical student or pursuit. See the [native qualification](native-workflow-qualification.md#application-intake-view-recovery) for the test selection.

## Restore current application routing

Use the internal **application** ULID.

```sh
php codex sis:projections:application-routing --application=APPLICATION_ULID --json
```

Inspection is read-only. If the command returns `needs_reconciliation`, preserve the database and drain web, worker, and administrative writers. Add `--apply` in stable maintenance, then inspect again for `ready`. Have an authorized admissions officer reopen the application and verify its current status and original matriculation receipt, if one exists.

The repair verifies the admissions and matriculation histories, original operation receipts, and retained
submission evidence. It restores the recorded application status, version, program, and entry term. Where a
revision checkpoint exists, it also restores the answer and withdrawal ordering counters.

Migration `20261211000007_CreateSisApplicationRevisionCheckpoints` records both counters in the same
transaction as application creation and subsequent counter changes. A missing application can be restored
under its original ULID when the protected history and checkpoint verify. The repair also restores its intake
index and any original or revised answer artifacts backed by verified evidence.

For a recorded matriculation, the existing student and original pursuit must verify. Recover working
requests, documents, or other operational records through their own procedures. Earlier applications without
a checkpoint, mismatched identities, and unverified receipts require the [matched backup procedure](emergency-history-recovery.md).
The `--events` allowance covers both source replay and independent verification.


### Restore application routing and submitted answers together

Use this option when the application row survives and intake or submitted-answer rows also need
repair. It verifies protected admission decisions and original receipts before restoring the
application route, intake index, and backed original and revised answer artifacts in one transaction.

~~~sh
php codex sis:projections:application-routing --application=APPLICATION_ULID --with-answers --json
~~~

You can also supply `--original-pursuit=PURSUIT_ULID` for an eligible matriculated application.
Inspect first, preserve a matched backup, and repeat with `--apply` during maintenance when the
result is `needs_reconciliation`. Reinspect for `ready` and confirm the recorded offer outcome
and answers in the authorized view. If a required encrypted artifact or receipt cannot be verified,
the whole repair stops. Working requests and original document files use their own recovery procedures.

### Rebuild submitted-answer recovery copies

If the live original and revised submissions are readable but their encrypted recovery copies
are missing or damaged, inspect the application with this option.

~~~sh
php codex sis:projections:application-routing --application=APPLICATION_ULID --repair-answer-copies --json
~~~

The command authenticates the live submissions and checks their recorded identities and content
against the admission history and original receipts. For `needs_reconciliation`, preserve a
matched backup, drain writers, repeat with `--apply` during maintenance, and reinspect for `ready`.
The repair restores the copies and can reconcile the application route from its own evidence.
It leaves the live answer rows and intake index intact.

Use `--with-answers` when verified recovery copies are available and the live
answer rows are damaged. If neither source can verify, use the
[matching backup procedure](emergency-history-recovery.md#qualify-an-isolated-restore-and-reopen-deliberately).

### Recover submitted answers with mixed damage

Use both options when the live rows and encrypted recovery copies have damage on different
submissions within one application.

~~~sh
php codex sis:projections:application-routing --application=APPLICATION_ULID --with-answers --repair-answer-copies --json
~~~

For each recorded original or revised submission, the command tries the live row and verifies
its contents against protected history. If the live row fails verification, it checks the retained
copy. It uses the verified source to restore both records in the same transaction as any route or
intake repair. A submission with no verifiable source blocks the entire transaction.

Inspect first, preserve a matched backup, and repeat with `--apply` during maintenance when
needed. Reinspect for `ready` and confirm the original and revised answers in the authorized view.

## Restore applicant correction follow-ups and receipts

Use the original application and follow-up ULIDs. For an answer follow-up, verify the submitted answer
artifacts before restoring the follow-up.

~~~sh
php codex sis:projections:application-artifacts --application=APPLICATION_ULID --follow-up=FOLLOWUP_ULID --json
~~~

For `needs_reconciliation`, [preserve a matched backup and drain writers](emergency-history-recovery.md#qualify-an-isolated-restore-and-reopen-deliberately).
Repeat with `--apply` in maintenance. Reinspect for `ready` and check the authorized applicant or staff view.

Migration `20261211000006_CreateSisAdmissionFollowUpRecoveryCopies` adds encrypted copies for new and updated
program, entry-term, and submitted-answer follow-ups. The repair restores pending, staff-closed, and
applicant-cancelled follow-ups and their original confirmation receipts. It preserves the recorded
application target, submitted answers, and notification state. A missing captured pending follow-up blocks
opening a second one in the same area until the first is recovered. Before restoring a pending
follow-up, ordinary recovery checks its request-specific audits. An older copy from before a
cancellation or staff closure cannot reopen the request.

A follow-up recorded before copy capture still needs its readable original artifact or a matched backup.
Use isolated reconciliation for conflicting pending records, mismatched identities, or failed evidence checks.

### Rebuild admissions follow-up recovery copies

Use this option when the encrypted follow-up survives and its recovery copy is missing or fails
authentication. It supports pending, applicant-cancelled, and staff-closed follow-ups.

~~~sh
php codex sis:projections:application-artifacts --application=APPLICATION_ULID --follow-up=FOLLOWUP_ULID --rebuild-follow-up-copy --json
~~~

The command authenticates the request and verifies the application history and the opening and
resolution audits recorded for that follow-up. A pending row with a later resolution audit
cannot be revived. The repair restores the live routing and encrypted copy in one transaction.
An authenticated conflicting copy or missing required audit evidence blocks repair.

Inspect first, preserve a matching backup, repeat with `--apply` during maintenance, and
reinspect for `ready`.

### Recover several admissions follow-ups together

Ordinary recovery verifies the request-specific opening and resolution audits for cancelled and staff-closed follow-ups, including single-request recovery. If a required audit is unavailable, recovery stops before changing the live row.

Pass up to 16 distinct follow-up ULIDs for the same application in any order. Recovery checks resolved requests before pending claims. When rebuilding copies, inspection accounts for planned fixes to resolved requests incorrectly marked pending. The command verifies each
selected request and its save audits. All requests share one replay allowance and one transaction.

~~~sh
php codex sis:projections:application-artifacts --application=APPLICATION_ULID --follow-up=FIRST_ULID,SECOND_ULID --json
~~~

Add `--rebuild-follow-up-copy` to rebuild the selected copies from authenticated live requests.
Any missing evidence, failed write, or exhausted replay allowance stops the full repair.
Inspect first, preserve a matching backup, repeat with `--apply` during maintenance, and
reinspect for `ready`.

## Restore casework and checklist routing

Use these commands when application casework or a checklist preset is missing or damaged.

~~~sh
php codex sis:projections:application-artifacts --application=APPLICATION_ULID --casework --json
php codex sis:projections:application-artifacts --checklist-preset=PRESET_ULID --json
~~~

Migration `20261211000008_CreateSisAdmissionCaseworkRecoveryCopies` adds encrypted copies for
successful saves after deployment. A verified copy restores the full row under its original ID,
including the saved revision, encrypted details, and update metadata. When a copy exists, inspection and repair check that the save-audit count and latest actor
corroborate the source. An authenticated live row and copy can agree and still predate a later
save. In that case, the command reports `not_verified` and preserves both rows. The database summarizes the selected save audits in one result, including for records with more than 999 saves. A retained copy also blocks
creation of new casework or a new preset under the same reference until recovery.

For an older surviving row without a copy, the command restores routing fields from its readable,
matching-version envelope after the save audits corroborate its revision and latest editor. A
row predating a later audited save returns `not_verified` even when no copy exists. The casework fields are assignee, office, working status, and next due
date. The preset fields are name, program scope, and enabled flag.

Inspect first. For `needs_reconciliation`, preserve a matched backup, drain writers, apply in
maintenance, and reinspect for `ready`. Use a matching backup when the row is missing and no
verified copy exists, or when a required identity cannot be verified. For a damaged live revision, use the revision repair below.

### Rebuild missing casework and checklist copies

Use the rebuild option when the live row is intact and its recovery copy is missing or fails authentication.

~~~sh
php codex sis:projections:application-artifacts --application=APPLICATION_ULID --casework --rebuild-casework-copy --json
php codex sis:projections:application-artifacts --checklist-preset=PRESET_ULID --rebuild-casework-copy --json
~~~

The command authenticates the live envelope and checks the routing fields and revision. It
also checks that the number of saved update audits matches the revision and that the latest
audit actor can be verified against the row. The same database summary verifies long save histories without loading individual audit rows.
Incomplete audit evidence, ambiguous latest actors, or damage to the live row stop this procedure. An authenticated copy that disagrees with the live row remains in place for reconciliation.

Inspect first, preserve a matched backup, and repeat with `--apply` during maintenance for
`needs_reconciliation`. Reinspect for `ready`. The rebuild writes only the encrypted recovery copy.

### Recover damaged casework and checklist revisions

Use revision repair when the live version field is damaged. A surviving readable envelope can
supply the revision even when there is no recovery copy, provided the save audits corroborate it.
The command can also recover an unreadable live payload when a retained copy and the save audits
verify the latest recorded revision.

~~~sh
php codex sis:projections:application-artifacts --application=APPLICATION_ULID --casework --repair-casework-version --json
php codex sis:projections:application-artifacts --checklist-preset=PRESET_ULID --repair-casework-version --json
~~~

The command verifies the original row identity, the available authenticated source, and the save audits
before restoring the saved revision and routing. If the live ciphertext differs, the repair can
replace it when it fails authentication. An authenticated live payload that disagrees with
the copy, an older copy, or incomplete save audits blocks the repair. Inspect first, preserve a
matched backup, repeat with `--apply` during maintenance, and reinspect for `ready`.

### Repair casework revisions and copies together

Use both options when a live revision or its routing fields need repair and its recovery copy is
missing or fails authentication. The live encrypted payload and save audits must verify.

~~~sh
php codex sis:projections:application-artifacts --application=APPLICATION_ULID --casework --repair-casework-version --rebuild-casework-copy --json
php codex sis:projections:application-artifacts --checklist-preset=PRESET_ULID --repair-casework-version --rebuild-casework-copy --json
~~~

The command uses the authenticated live envelope to restore the recorded revision and routing.
It rebuilds the recovery copy from the repaired row in the same transaction. An authenticated
copy that disagrees with the repaired row blocks recovery. A failed write rolls back both changes.
Inspect first, preserve a matched backup, repeat with `--apply` during maintenance, and reinspect
for `ready`.

## Restore application and matriculation together

If damage affects the application and its student or original pursuit, use the coupled repair.

~~~sh
php codex sis:projections:application-routing --application=APPLICATION_ULID --coupled --json
~~~

You can supply `--original-pursuit=PURSUIT_ULID` in place of the application ULID. The command
verifies the application checkpoint when the application is missing, checks the admission and
matriculation receipts, and restores the application route, verified answers and intake, and
recoverable student and pursuit records in one transaction. The protected history supplies the original identities and recorded decisions. One failed component rolls back the
entire apply. Inspect first, preserve a matching backup and drain writers, repeat with `--apply`
during maintenance, and reinspect for `ready`.

Add `--independent-pursuit=FIRST_ULID,SECOND_ULID` to restore up to 16 known, independently
assigned pursuits in the same transaction. This works with either application or original-pursuit
selection. The repair checks every selected opening assignment against the matriculated student
and preserves the verified primary designation. An unavailable receipt blocks the entire batch.

## Restore missing matriculation student and pursuit rows

Use the original matriculated application ULID. If the application row is also missing, use the [coupled repair](#restore-application-and-matriculation-together).

~~~sh
php codex sis:projections:application-routing --application=APPLICATION_ULID --matriculation-identities --json
~~~

For `needs_reconciliation`, preserve a matched backup, drain writers, and repeat with `--apply` during
maintenance. Reinspect for `ready` and verify the original matriculation confirmation and the student's
original pursuit.

The repair verifies the original student and pursuit ULIDs and the opening decisions and receipts for the
missing rows. When the original pursuit had a recorded catalog release, recovery restores its initial
binding to that exact release. The binding receives a new internal row ID. The repair preserves the original identities and their recorded references. Disposable notifications are outside this repair.

Recovery replays later activity decisions to restore the current active flag and its matching activity marker. Every original activity receipt must verify. Recovery also replays later primary-program decisions and restores the designation marker when the current selection is the original pursuit. Recovery can also restore the student and primary marker when the current designation points to an active pursuit in the verified replacement chain. A separately assigned primary pursuit can also be restored when its independent opening assignment, current active status, and designation verify. Use the independent pursuit selector below for another missing separate assignment. Recovery also replays later pursuit status decisions, such as closure, and rebuilds the status marker. For a later cohort change, recovery verifies the selected catalog publication and its original receipt, then restores the recorded binding version. After a recorded replacement, recovery verifies the surviving receiving pursuit and the linked assignment and primary designation receipts before restoring the original row. For a graduated pursuit, the repair verifies the graduation history and matches each conferral to its recorded closure. Restore the pursuit first, then use graduation case and credential reporting recovery to restore any missing graduation views. Later corrections and revocations keep their recorded effect. The repair can also recreate a missing receiving pursuit from its verified opening assignment and linked designation. It restores the receiving status marker and any recorded opening catalog binding. The repair replays later cohort and status decisions on a missing receiving pursuit, verifies the selected catalog and receipts, and preserves the current primary designation. The repair follows successive replacements and restores missing pursuits together after checking each linked assignment and designation receipt. It supports up to 16 linked replacements within the configured event allowance. A longer chain returns `limited`. A competing identity or unverified source also requires the
[isolated restore procedure](emergency-history-recovery.md#qualify-an-isolated-restore-and-reopen-deliberately).


When the student and original pursuit rows survive, the same command restores the student's active
flag, primary-program pointer, and original pursuit status together with their three markers. Use
the original application ULID for inspection, then repeat with `--apply` during the maintenance
window. The primary-program pointer follows the verified current designation, including a designation
that moved to another verified pursuit. A missing original receipt, conflicting identity, or competing
active pursuit in the program being restored blocks the batch. Run the inspection again after applying
and confirm that it reports `ready`. The same transaction repairs live status and status markers
on surviving replacement pursuits and on a verified independent pursuit selected as primary. For
other independent pursuits, pass their original IDs as shown below.

The same command repairs damaged entry-term fields on the original student and pursuit rows using
the verified matriculation decision. It repairs each replacement pursuit's entry term from its
recorded opening assignment and linked primary designation. An independent pursuit's own verified
opening assignment supplies its entry term. Include the original ULIDs for additional independent
pursuits as shown below. The repair preserves person, student, and program references. A competing
pursuit at any recorded program and term being restored blocks the whole repair. Use the same
inspection, maintenance apply, and `ready` check described above.

The same transaction restores missing or damaged catalog bindings on those pursuits to the recorded
release and binding version. A surviving binding keeps its internal row ID. A recreated binding receives
a new internal row ID. For a later recorded cohort change, the command verifies the catalog publication
and its receipt. If only the opening binding is recorded and a surviving version or change record
indicates later history, the command stops for reconciliation.

The command also restores missing or damaged action receipts for journaled cohort changes in the
same batch. It recovers the original operation ID, actor, catalog transition, decision time, and
encrypted note and review details from verified evidence. This lets an authorized retry of the
original confirmation return the recorded result. An unverified publication or receipt, or an
operation row claimed by another pursuit, blocks the batch. Changes that predate journal capture
still need a matching backup if their original receipt is missing.


## Recover matriculation by original pursuit ULID

When the original matriculated pursuit ULID is known, use it to locate the originating
matriculation, even if the pursuit row is missing.

~~~sh
php codex sis:projections:application-routing --matriculation-identities --original-pursuit=PURSUIT_ULID --json
~~~

The command follows the recorded opening assignment to the matriculation receipt, then verifies
that the matriculation names that exact pursuit. It runs the same coupled identity and lifecycle
repair described above. For `needs_reconciliation`, preserve a matching backup, drain writers,
repeat with `--apply` during maintenance, and inspect again for `ready`.

This selector requires the original matriculated pursuit. Use the application selector when the
application ULID is available. For additional independent pursuits, use the application selector or the coupled repair.

When the application row is missing and the original student and pursuit survive, use the same
original pursuit ULID with the application routing command.

~~~sh
php codex sis:projections:application-routing --original-pursuit=PURSUIT_ULID --json
~~~

That command verifies the retained application checkpoint, linked history, original receipts, and
surviving identity rows before restoring the application and its supported request counters.
Inspect, apply during maintenance if needed, and reinspect for `ready`. When the application and its original pursuit are both missing, use the [coupled repair](#restore-application-and-matriculation-together).

## Restore a missing independently assigned pursuit

Use the original matriculated application ULID and the original pursuit ULID. To repair several known missing or damaged pursuits together, pass up to 16 comma-separated ULIDs. The command verifies the entire batch before writing and restores it in one transaction.

~~~sh
php codex sis:projections:application-routing --application=APPLICATION_ULID --matriculation-identities --independent-pursuit=PURSUIT_ULID --json
~~~

For `needs_reconciliation`, preserve a matched backup and drain writers. Repeat with `--apply` during
maintenance, then inspect again for `ready`. The command verifies that the original assignment belongs to
the matriculated student. It recovers the recorded entry term, status, and status marker for a surviving or missing row.
It also restores the verified catalog binding when the binding is missing or damaged.
It preserves the primary designation. It repairs the explicitly named independent pursuit alongside any
supported matriculation repairs. Obtain the original pursuit ULID from retained evidence before using this
procedure.
