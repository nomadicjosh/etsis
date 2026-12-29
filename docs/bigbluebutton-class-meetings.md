# BigBlueButton class meetings

BigBlueButton is an optional provider in [Online class meetings](online-class-meetings.md). Open **Spaces & scheduling → Online meeting connections**, or the same connection button from **Catalog → Sections**. Settings are editable in the workspace; no credentials belong in `.env`. Connections start disabled. The existing scheduling-manage and online-meeting duties protect setup and recovery.

## Institutional setup

Choose **BigBlueButton** in a new connection. Ask the institution's BBB administrator for the HTTPS server URL (for example, `https://classes.example.edu/bigbluebutton/`), its verified public IPv4/IPv6 address and its API shared secret. The secret is encrypted and never redisplayed; leaving it blank on an existing connection preserves it. Rotate it here when necessary.

Only HTTPS on port 443 and a DNS hostname with a path ending in `bigbluebutton/` are accepted. API calls use the configured public address while verifying the hostname's TLS certificate. Private/loopback/link-local addresses, arbitrary API paths, alternate ports, proxies and redirects are refused. Update the verified address when the server's address changes. Internal-only servers require a separately designed transport; this connection cannot use a private address. Once referenced by a section or request, a connection retains its original server identity. Create another named connection to move to a different server.

BigBlueButton uses the **assigned instructor's canonical SIS person and sign-in account**. There is no separate BBB instructor account to create or link. On the section, select the central connection and review the inherited SIS instructor. Zoom and Google Meet continue to require their reusable person host links. Individual faculty do not enter the institution's shared secret on sections.

## Temporary rooms and scheduling

Set **Prepare rooms before class (minutes)**. The default is 60; the range is 15–1,440 and must be at least as early as the join window. New bookings capture this preparation lead. Creation requires approval and waits until that preparation time. Changing settings does not backfill existing bookings.

Every occurrence receives a distinct room, even when one instructor teaches several sections. The integration requests disabled recording, muted entry, a moderator-controlled guest lobby and no automatic guest-to-moderator promotion. It requests an empty-room lifetime covering the preparation lead plus class duration and five minutes, with a finite overall duration. The bounded worker ends the original accepted room at scheduled class end or after cancellation. Cleanup is asynchronous; an outage can delay it.

Rooms can expire while empty. A ready room that disappears is never silently recreated when someone joins. Staff review the original outcome and booking instead. An interrupted creation is uncertain: the worker does not resend it. Use **Reconcile meeting** to adopt the displayed deterministic `etsis-…` reference after verifying the exact original session, or explicitly confirm absence before a separately reviewed retry. The server repeats the point lookup and verifies the original create attempt and provider instance. Original accepted receipts remain protected for cleanup.

The integration uses the [official PHP client](https://bigbluebutton.github.io/bigbluebutton-api-php/) for typed parameters and SHA-256 signing, with bounded, address-pinned HTTP. The [BBB API reference](https://docs.bigbluebutton.org/development/api/) documents expiry, guest policies and creation-time pinning. Use a maintained server supporting these controls and verify the actual release/settings before activation. This connection does not configure or synchronize Moodle's separate BigBlueButton plugin.

## Private joining

In **My timetable**, choose **Online meeting**, read the display-name disclosure, then **Open meeting**. A second CSRF-protected native form request rechecks current ownership, class membership, the protected published booking and times, the original room instance and the join window. It redirects privately to BBB. The signed provider URL never appears in timetable JSON, listings, reports or calendar exports, and the application does not place it in browser storage.

The instructor retained on the section receives the moderator role, and so does every additional instructor retained on the offering publication the meeting was planned from (see [team teaching](online-class-meetings.md#team-teaching)). Enrolled students enter as viewers/guests and may wait for admission. Staff permissions alone grant neither class access nor moderator access. Someone who is both an enrolled student and the section's actual assigned instructor receives the instructor role.

Only the joining person's display name (up to 64 characters) and a session-specific identifier reach BBB. No email, raw SIS identity key, grade or student roster is sent. Joining pins the original provider creation time. After the redirect, the browser necessarily receives a signed provider URL governed by BBB's own controls. Do not log full signed API/join query strings or redirect locations in the application, reverse proxy, monitoring or BBB server. Apply institutional access and retention controls to provider class data.

## Qualification and capacity

Before enabling a live connection, qualify actual credentials, public address/TLS pinning, requested room controls, distinct occurrence rooms, instructor/student roles, lobby admission, opening/end boundaries, cancellation, secret/address rotation and outage/reconciliation behavior. Confirm that the chosen BBB release and institutional server settings honor the requested controls. Fictional provider tests do not establish live readiness.

The default scheduler handles at most one meeting operation per minute. A 60-minute lead allows at most 60 creation operations in that window before accounting for cleanup, failures and other providers. Stagger starts or choose a larger lead and qualify realistic schedules. More frequent invocations require the same installation-wide locks, bounded processes and operator qualification. All work runs on the server. Attendance, recording management, provider callbacks and provider-driven schedule updates remain separate roadmap scope.
