# Transcript queue assignments

Use **Transcript requests** in the staff workspace. The existing queue now supports current work assignment; it does not create a separate queue for each processing step.

Students submit and recover their own official requests through [Transcripts and its fee gate](service-fees.md#recover-an-owner-request-or-cancellation). An uncertain owner cancellation reads current status before retrying, so independent office preparation or delivery survives recovery. Office assignment remains separate from that owner decision.

## Find the office work

**Assigned work** offers **All**, **My work** and **Unassigned**. **Request status** starts with **Active requests** (pending or prepared); choose **Pending**, **Prepared**, **Finished requests** or **All** when needed. Finished includes delivered and cancelled requests. **Transcript holds** offers **All requests** and **On hold only**; open requests held by an [official transcript hold rule](workflow-review.md#official-transcript-holds) show **On hold: student hold** or **On hold: balance due**. Finished requests are never shown as held. The queue finds held requests from current hold and balance records; preparation and delivery decide from the student's hold history and replayed accounts. The ordinary search matches request references, delivery methods (**Pickup**, **Mail**, or **Electronic** for earlier requests) and status. A mail request shows the whole mailing address on the request and on **Record transcript delivery**, which asks for the date and time mailed and a mailing reference; see [official transcript delivery](service-fees.md#official-transcript-delivery). Filters apply before the twenty-row page limit; the page controls keep the accepted filters.

**Assigned to** displays the current colleague name. A missing row means unassigned. Names are current labels, not the identity printed on an earlier issued transcript. If the account is disabled, loses a required duty or changes its person link, it displays **Assigned account unavailable**. The recorded assignment remains; it does not become Unassigned or transfer to a replacement person. Office staff can inspect it under All and explicitly clear or reroute active work.

## Recover request discovery and returns

The office list displays one twenty-request page, its submitted filters and its page number. **Next transcript page** and **Previous transcript page** use those submitted filters even when the search box contains a newer unsent draft. Browsing stops after fifty pages. **Find current transcript requests** deliberately rereads the first page under the accepted filters; submitting a search or changing a filter starts new discovery.

An unavailable read offers **Retry transcript page** locally. A failed continuation keeps the accepted page visible and retries the exact failed cursor and filters. **Refresh transcript page** rereads the accepted position. These actions only read; they never repeat assignment, preparation, delivery or fee instructions.

Closing a request rereads its accepted page and restores focus to its row. If separate assignment, preparation, delivery or cancellation moves the request outside that page or filter, the list explains its absence. It does not jump to the first page or substitute the newer search draft. A genuine access refusal or malformed private result clears the list, filters, search text and open request. Superseded reads, closed tasks, exited workspaces and retired controls cannot restore that private context.

The worklist checks the submitted assignment scope, status, search and page position before displaying a response. A mismatch clears the private view even when the response contains no requests.

Keyboard retry, associated search errors, literal labels, narrow-screen reflow and doubled text are covered by the [connected qualification](student-browser-qualification.md#transcript-request-discovery-and-return-recovery). Institutional retention, broader native histories and independent assistive-technology acceptance remain separate.

## Claim, delegate or clear

Colleague searches verify the current staff account and Person, search text and requested page before showing any choices. A response for another search or page clears the private assignment editor, including when that response contains no matches.

Open a request. Its **Work assignment** card sits beside the existing preparation and delivery tasks:

1. **Assign to me** selects your current canonical account/person. Alternatively, enter at least two characters in **Search eligible colleagues**, page the matching results and choose a colleague. The chooser searches names and institutional IDs, without displaying email addresses.
2. **Assignment to save** shows the proposed selection. **Clear assignment** explicitly selects Unassigned.
3. Choose **Save assignment**. Selecting a colleague or using Assign to me/Clear does not save by itself. A successful save refreshes the existing queue while keeping its filters.

A colleague must have an enabled linked account and both **`sis:transcript:manage`** and **`sis:student:read`**. These are also required of the operator. Assignment grants no permissions, does not create employment/student capabilities and is not an exclusive processing lock. Other authorized office staff can still help with fulfillment. Replacing an account's person link does not inherit earlier My work assignments; selected identities are checked again when saving.

Only pending or prepared requests can change assignment. Delivered/cancelled requests retain their assignment for inspection, with no reassignment controls. Completing a request removes it from the default active view without erasing its documents or working routing.

## Resolve a changed request

Another colleague's edit, a newly prepared document or a finished request can make an open assignment editor stale. The server refuses that save and keeps the selected colleague in the drawer. Use **Reload assignment**, review the current assignment/status and deliberately save again if the request remains active. An old revision cannot overwrite a newer assignment. Reloading keeps the proposed selection; closing the drawer discards its draft.

A no-op save against the current revision does not increment the assignment counter or add a duplicate audit. If the reply to a save is lost, the screen identifies the result as uncertain and freezes the exact proposed selection, chooser and save. Use **Reload assignment** before another save. This reads the actual current assignment; it does not replay the interrupted write or claim that the original save completed. The selected colleague remains for comparison with **Current assignment**. Saving again is a separate deliberate action against the freshly read request/assignment revisions. A stale original command cannot overwrite newer routing. This working CRUD keeps its existing server contract without an original-result receipt table.

Definite refusal also requires a fresh read. Failed reloads retain the selected canonical account/person and keep saving disabled. A newly delivered or cancelled request replaces the obsolete editor with its retained assignment and no save controls. Unavailable colleagues remain recorded until an eligible operator explicitly reroutes or clears active work; reload never silently substitutes an account or person. A selected colleague that has lost eligibility must be searched/selected again or deliberately replaced.

Reads and saves verify the selected request and current actor/person context. Access loss or a mismatched context clears the request/editor and its named privacy notice, with a focused local error after the content becomes visible. Initial reads wait for drawer opening; closed/replaced views cannot restore choices or refresh a queue from a delayed save. Edits, a fresh lookup or a context reload suppress earlier colleague success and error replies. Pending reads/saves pause new lookups, saves and selection changes. Bootstrap controls/icons, labelled fields, keyboard access, visible status/errors and narrow/enlarged-text reflow are supported. Closing discards the local draft; routing does not become an exclusive processing lock. Nothing is saved in local/session storage.

## Records and authorization

Assignments are current operational routing, separate from protected transcript artifacts, release checks, delivery evidence, personal notifications and academic/financial facts. Saving/clearing does not change request status/version, prepare or deliver a document, send a message, recreate a notification or grant access. Existing fulfillment and owner workflows keep their own authorization and review rules.

The portable ULID table retains one current request-keyed assignment counter, optional account/canonical-person pin and update time; clearing retains the counter and removes both assignee references. An assignee/person/request index and a request status/ID index support bounded queue discovery. Eligible-account lookup now requires all supplied duties in SQL before pagination; the existing Admissions chooser uses that same contract with its original one duty.

Mutations serialize with current access changes and then use fulfillment's student/person/request lock order. Initial routing reads acquire no request lock, including inside an enclosing transaction. Expected request/assignment revisions, current account/person/duties and mandatory metadata audit are rechecked before completion. Failed audit, source, authority, account-link or assignment validation rolls back the transaction. No source history or earlier assignment is invented during migration; older requests start unassigned. Destructive downgrade is refused. Institution-selected retention/disposition and further shared-queue delegation remain separate roadmap work.

## Current directory-privacy notice

Choose **Check directory privacy** beside a request to check the selected student without claiming the request. Closing the notice returns focus to its row. Changing pages, refreshing or opening a request clears the selected notice.

Each independently opened request and its preparation, document and delivery tasks display [Student directory privacy](student-directory-privacy.md#privacy-during-transcript-processing) above task navigation. Current request metadata selects the actual student before a name or status appears. The notice uses current privacy/identity facts; an earlier document retains its original names and academic values.

A restricted or unavailable directory notice does not replace transcript release authorization or the existing recipient/release confirmations. Request-only staff see an unavailable notice without receiving student-read authority. Missing, changed, denied or mismatched context clears the named notice and task controls; resolve the problem and reopen the actual request. Delayed replies cannot restore a closed or replaced task, and delivery evidence cannot move to a different student through a changed context. Ordinary privacy-status refresh remains read-only.

If transcript preparation is interrupted, **Check saved preparation** looks up
the prepared document using the reference on the review. **Retry original request**
resends the same preparation with its reviewed layout, calculation policy, pursuit
scope and release confirmations. While the result is uncertain, the review keeps
those choices in place. Once the original is found, staff can open it and review
delivery separately.

You can also keep the **Preparation reference** and reopen the request later. Choose
**Find saved transcript preparation** and enter that reference. The lookup checks the
selected request before opening the protected document. An earlier revision displays
its original contents and download links. **Record delivery** is available only on
the current prepared revision when the request and release checks allow it.

If the delivery time, evidence or release checks change while a review is loading,
review the edited details again before confirming. If the confirmation reply is
interrupted, **Check saved delivery** reads the original receipt for the exact
request, document and submitting staff account without submitting confirmation again.
If the receipt is unavailable, the drawer keeps the reviewed details and offers
**Retry original request** for the same operation. A verified receipt or accepted
retry opens the prepared document with its recorded evidence.

Keep the **Delivery reference** shown on the review if you need to return later.
In the transcript worklist, select **Finished**, reopen the request, choose
**Review transcript**, then use **Find saved delivery** on the prepared document.
The submitting staff account can reopen the receipt to see the document reference
and actual delivery time. The lookup rechecks the request, prepared revision and
delivery evidence after the required audit. If they change, it withholds the receipt.
Preparation and delivery confirmation also verify the exact saved encrypted record
after their required audit. Changes roll back the new record, request status and
notification together. An original prepared document stays available after a refused
delivery.
