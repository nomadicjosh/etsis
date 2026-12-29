# Online class meetings

Zoom, Google Meet and BigBlueButton are optional. Configure them in the workspace under **Spaces & scheduling → Online meeting connections**, or use the same connection button from **Catalog → Sections**. Provider settings are editable here; no provider values belong in `.env`. See [BigBlueButton class meetings](bigbluebutton-class-meetings.md) for its institutional server, automatic SIS instructor identity, temporary-room preparation and private role-aware launch.

## Access and credentials

Connection/section configuration and reconciliation require both `sis:scheduling:manage` and `sis:scheduling:online`. The migration defines the new permission without granting it to ordinary roles. Current system super administrators retain their existing access. Assign the two duties deliberately through Roles & access.

Add up to eight named connections, choosing a provider, name, credentials, enabled state and join window. Connections start disabled. The default join window opens fifteen minutes before a session; institutions can select zero through 120 minutes. Record a reason when saving.

Credentials are encrypted with the application's existing encryption key. Saved account/client IDs, secrets and service-account keys are not returned to the browser. Blank credential fields preserve saved values; enter replacement values or choose a replacement JSON file to rotate them. Google Workspace domain, BigBlueButton server URL/public address and ordinary connection settings remain visible and editable. Back up the encryption key through the established recovery process.

Once a connection has a meeting request, its provider account identity cannot be replaced. Create another named connection for another account. Secret/key rotation for the same account remains available. Disabling a connection prevents new creation and preserves access to cancel meetings already accepted by that provider. Keep its credentials working until cleanup completes.

## Zoom setup

Create and activate an institutional [Server-to-Server OAuth application](https://developers.zoom.us/docs/internal-apps/s2s-oauth/). Enter its account ID, client ID and client secret in a Zoom connection.

The integration calls Get a user, Create a meeting, Get a meeting and Delete a meeting. Their account-level granular scopes are `user:read:user:admin`, `meeting:write:meeting:admin`, `meeting:read:meeting:admin` and `meeting:delete:meeting:admin`. Verify these against Zoom's current [granular scope reference](https://developers.zoom.us/docs/internal-apps/oauth-scopes-granular/) when activating the app.

Create or license each instructor's Zoom user in that institutional Zoom account, or reuse their existing licensed user. etSIS does not provision Zoom accounts. On the instructor's person record, link that existing Zoom user to the shared connection. Sections reuse their assigned instructor's link. Meetings use waiting rooms, disable join before host, mute participants on entry and request no automatic recording. The instructor signs into Zoom normally to host. etSIS does not store or distribute Zoom's privileged start URL.

## Google Meet setup

Use a Google Workspace account that permits Google Meet conferences. Enable the Calendar API for a service account and authorize domain-wide delegation in the institution's Workspace administration. The integration uses these exact scopes:

- `https://www.googleapis.com/auth/calendar.events`
- `https://www.googleapis.com/auth/calendar.calendarlist.readonly`

Google documents the required administrator delegation and explicit user impersonation in its [service-account authorization guide](https://developers.google.com/identity/protocols/oauth2/service-account). etSIS uses Google's maintained PHP authentication library. The uploaded service-account JSON key is limited to 16 KiB, validated, reduced to the required fields and encrypted. Credential-controlled token endpoints and alternate credential types are rejected.

Enter the institution's Workspace domain and upload the JSON key. Link the instructor's primary Calendar email in that domain on their person record. Their sections reuse that link. Host-link review verifies primary-calendar ownership and Meet support. Consumer Gmail accounts and arbitrary external calendars are outside this workflow.

The server creates a private primary-calendar event with a deterministic ID and requests a Google Meet conference. Conference generation can remain pending briefly. No students are added as attendees and no invitations are sent. This follows Google's [event creation and conference guidance](https://developers.google.com/workspace/calendar/api/guides/create-events) and [events.insert contract](https://developers.google.com/workspace/calendar/api/v3/reference/events/insert).

## Link an instructor once

Open **People → person record → Online meeting host links**. Authorized staff need `sis:person:manage` in addition to the two scheduling duties. The same person record retains its student, employment and faculty capabilities; no separate instructor identity or sign-in account is created.

Select the shared institutional connection, enter the instructor's existing Zoom user ID/email or Google Workspace primary Calendar email, enable the link and give a reason. Review the provider-verified host, confirm that it is this person's account, then confirm the change. No shared application secret is entered here. One active provider host link is permitted at a time; reuse its existing connection or explicitly disable the earlier link before reassignment. Host links remain encrypted and versioned, with current-person/account and staff-authority checks.

Changing a host link changes the binding captured by future bookings across that instructor's sections. Disabling/changing a link blocks pending creation for an earlier host; existing remote meeting receipts retain their original identity for reconciliation and cancellation. Cancel the actual booking to remove an accepted remote meeting. Person sign-in account relinking requires a fresh host-link review. Credential rotation belongs in the institution's connection settings.

## Set up a section and plan classes

1. Publish an online or hybrid section offering with its assigned instructor.
2. Open the section record and choose **Online class meetings**.
3. Select an enabled institutional connection. The drawer displays the assigned instructor's linked host; no host account is entered on the section. **Manage instructor host links** opens that person's mapping when the operator has the person-management duty. Configure a missing link before enabling the section policy.
4. Supply a reason, review the inherited host and confirm the section policy. Reviews expire after twenty minutes. A changed instructor mapping invalidates a captured section review.
5. Use **Plan class meetings** to create new bookings. Each occurrence captures the assigned instructor's current person/provider binding and receives local background work in the same database transaction. Booking approval permits creation; an unapproved request stays waiting. Provider sessions require whole-minute starts and durations of one minute through 24 hours. An enabled automatic policy with no valid instructor link requires correction before planning.
6. Refresh **Meeting processing** to see the outcome. Publish the section's reviewed meeting plan through the existing workflow so eligible students and faculty can see the session in **My timetable**.

Enabling or editing a connection, person link or section policy does not backfill existing bookings or migrate existing provider meetings. Set up the instructor's Zoom/Google link when applicable and the section policy before planning new classes. Replacing a booked occurrence stages a separate replacement request and schedules cleanup of the original meeting. Disabling a section policy stops pending/new creation; cancel the actual booking to remove an existing provider meeting.

## Team teaching

Implemented 2026-12-28. Every assigned instructor of a section can join its online meetings from **My timetable**, as an instructor. The primary instructor stays the meeting owner and host account.

| Provider | Primary instructor | Additional instructor |
| --- | --- | --- |
| BigBlueButton | Moderator | Moderator, when retained on the offering publication the meeting was planned from |
| Zoom | Host | Alternative host, when they have an enabled Zoom host link on the same connection; otherwise they join with the class link |
| Google Meet | Host | Joins with the class link; the integration sets no Meet co-hosts |

- Joining always rechecks the signed-in person's current timetable. An instructor removed from the section loses the join action at once, for every provider.
- Zoom alternative hosts are captured when class meetings are planned, the same way the primary's host link is. At creation, an alternative host whose Zoom user no longer qualifies is left out rather than blocking the class meeting. Zoom sends them no notification email.
- As with every other setting here, etSIS never edits an existing provider meeting. After an instructor change, publish and amend the offering, then cancel and re-plan existing bookings so new provider meetings carry the current instructors. Until then, a removed instructor's Zoom account may still hold alternative-host rights on meetings that were already created, even though etSIS no longer shows them the class.

Only a generic `Class session` title and opaque meeting reference, scheduled times and host identity reach the provider. Creation excludes student names, rosters, grades and private booking purposes. An explicit BigBlueButton join shares only the joining person's display name and a session-specific identifier, as explained in its guide. Connecting an instructor's personal provider account through individual OAuth is separate future scope; shared institutional credentials remain centrally managed.

## Background processing

The normal application scheduler invokes `sis:meetings:sync --apply` once per minute. The command processes at most one meeting operation; it checks at most three due candidates and skips busy operations. Without `--apply`, it starts no work. Operators can invoke the same command from the configured server CLI.

Provider HTTP calls run outside database transactions, use fixed Zoom/Google HTTPS endpoints or the explicitly configured public BBB endpoint, bounded responses and finite timeouts. Job routing, state, source facts and receipts are authenticated and encrypted. Authority, connection, policy and original booking are rechecked before a create request. A private per-meeting filesystem lock serializes the worker and staff reconciliation; concurrent workers must share that lock directory on the same installation.

Canceling a booking or occurrence schedules exact-reference provider deletion. Cancellation during creation preserves an accepted provider receipt and immediately schedules cleanup. Known Zoom/Google meetings also become due for removal one day after their scheduled end; BigBlueButton rooms become due at their scheduled end. A failed cleanup remains pending and can be retried by the server. Provider outages do not mean that a remote meeting has been deleted.

## Recover an uncertain outcome

An interrupted create can have reached the provider even when etSIS has no receipt. The worker marks it **Creation outcome uncertain** and never automatically sends it again.

Open **Reconcile meeting** and inspect the displayed generic topic, original time and available provider reference:

- **Adopt the verified existing meeting:** supply the actual Zoom meeting ID, Google's `host-email|event-id` reference, or BigBlueButton's displayed `etsis-…` reference. The server fetches that exact meeting and verifies its host, topic and schedule before review and again before confirmation. Existing accepted identity/instance references cannot be replaced. A canceled original request schedules deletion after adoption.
- **Confirm no provider meeting was created:** inspect the provider's account inventory and explicitly attest to absence with a reason. Google and BigBlueButton also require an exact lookup of their deterministic reference. Zoom absence remains a staff verification because a lost create response supplies no reliable meeting ID. An active request then becomes available for a separate reviewed retry; a canceled request closes without creating anything.
- **Retry creation after review:** use this for a failed or blocked request after fixing access/setup. It retains the original source and host binding and rechecks them before sending. At most eight create attempts can be retained for one request. A different host or account needs a reviewed replacement booking.

Captured reviews pin the original actor/version and expire after twenty minutes. Accepted confirmation retries return the saved outcome. Attempt receipts and absence attestations remain protected; staff reasons and provider credentials never enter ordinary timetable results or reports.

## Private joining

In **My timetable**, choose **Online meeting** for the published occurrence. This explicit CSRF-protected request checks the signed-in person's current enrollment or protected teaching assignment, the exact published booking/offering reference and times, the original approved booking and its current cancellation state. Broad staff permissions do not disclose another person's link.

For Zoom/Google, the join URL is returned only while the meeting is ready and within its configured opening window, ending at the session's scheduled end. It is absent from timetable listings, public events, reports and `.ics` exports. Provider sign-in and host admission still apply. Treat a disclosed link as private: a copied provider URL is governed by that provider's controls and cannot be recalled from a recipient's browser by etSIS.

## Qualification

Automated tests use fictional accounts, injected HTTP responses and isolated databases. No live Zoom, Google or BigBlueButton connection is enabled by installing this feature. Before enabling an institutional connection, qualify scopes/delegation, licensed hosts, a complete create/join/cancel cycle, credential rotation, scheduler operation and outage recovery against that institution's actual provider account. Attendance, recordings, webinars, Google consumer OAuth and provider-driven schedule edits are separate future scope.
