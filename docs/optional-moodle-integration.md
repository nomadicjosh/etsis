# Optional Moodle integration

Moodle integration is optional and disabled by default. An institution must explicitly enable and configure it. Normal SIS workflows do not require Moodle. The current implementation combines installation approval, reviewed account setup, direct launch and mapped-course student/instructor access. Opt-in course creation and first-use account eligibility are implemented through the shared background workflow. [Reviewed background course-total intake](moodle-grade-intake.md) is now implemented; native institutional acceptance remains open.

## Direct Moodle launch and coordinated sessions

**Requested direction:** provide **Open Moodle** from a signed-in etSIS session without a second password prompt. Keep institutional OpenID Connect as an additional option. LDAP and `saml2` are examples of external Moodle authentication plugins, not required SSO choices. The delivered provisioning settings choose an account's authentication method. Direct launch has its own opt-in and deployment configuration.

The applications should keep their own host-scoped cookies and native session formats. etSIS currently uses a framework-encrypted authentication envelope with a server-checked expiry; Moodle uses its own server-side session manager. Giving these cookies the same name, lifetime or parent domain would not make their authentication state equivalent. Sharing an application encryption key or PHP session store is not the integration contract.

The launch uses the signed-in person's approved Moodle link and installation, never a browser-supplied target user or an email/name match. A short-lived, single-use launch credential establishes a Moodle session linked to the originating etSIS browser sign-in. The launch credential's expiry and the authenticated session's expiry are separate controls. The existing [User key authentication plugin](https://github.com/catalyst/moodle-auth_userkey) supports a one-way launch, but its key lifetime alone does not synchronize the resulting session's expiry. The connector now uses native Moodle session APIs directly, with a POST-only handoff and authenticated session validation; no user-key plugin is required.

Session coordination needs an explicit server-side authority and acceptance tests:

- Retain a revocable reference for each browser sign-in, with its actual authentication deadline. The user's reusable account token is not a browser-session identifier. Preserve concurrent browser/device sessions according to institutional policy.
- Link each launched Moodle session to that reference. Enforce its deadline and revocation before Moodle serves a protected read or mutation, including AJAX/file requests; a homepage redirect or JavaScript timer is insufficient.
- Revoke linked access when that etSIS sign-in is logged out or invalidated. Deleting a browser cookie alone is insufficient server-side revocation. A browser may retain a Moodle cookie, but that cookie must no longer authorize a request after the originating session ends.
- Coordinate idle renewal separately from the absolute maximum lifetime. Whether Moodle activity renews the shared deadline is a policy choice still being clarified. Matching independent timeout settings does not provide this behavior. Moodle's own earlier session timeout must also be accounted for.
- Define and test revocation-check latency and unavailable-authority behavior before claiming simultaneous logout. Strict checks must refuse protected access when validity cannot be established; any cached validation window must be explicit. Already displayed pages cannot be remotely erased, and expiry enforcement happens when another protected request is made.
- Keep launch credentials, session IDs and authentication envelopes out of logs, browser storage, ordinary reporting and background job payloads. Use protected server-to-server validation, bounded requests and private responses. Preserve browser CSRF protection, fixed approved destinations and login-CSRF defenses.

The reference foundation, one-use exchange and Moodle-side validation hook are implemented. See [Direct Moodle launch](moodle-direct-launch.md) for setup, exact expiry/logout behavior, request costs and outstanding native acceptance. Both launch flags default off; no institution secret or live Moodle setting is changed automatically.

### etSIS sign-in authority foundation (implemented)

`20261112000002_CreateSisLoginSessions.php` adds the private `sis_login_sessions` table. `Domain\User\Service\LoginSessionAuthority` can register the current authenticated browser sign-in and later validate a reference for its specified owner. It accepts a proof produced only by the framework-cookie adapter, verifies the current account and retains the original authentication envelope's exact expiry. Reading or registering the reference again never extends it. This first stage uses the existing etSIS authentication deadline; activity-based renewal across applications remains a later policy decision.

The adapter reads Codefy's encrypted `USERSESSID` authentication envelope, including the selected remember-me lifetime. The separate `CODEFYSESSID` PHP session/CSRF cookie is not the authentication deadline. Only private digests, a ULID reference, owning user ID, expiry, observation time and first revocation time are persisted. Tokens, password hashes, raw cookie values, browser fingerprints and IP addresses are not copied to the registry. The account revision is a digest of the current credential state, allowing tracked references to become invalid after password/token changes or account deletion. An observation time records when the reference was established; it is not an invented original login time.

The private-request middleware runs after framework cookie decryption and before request binding. It uses an indexed cookie-digest lookup, with one bounded current-account lookup for active tracked references. It performs no network call, event replay or directory scan. Ordinary valid framework cookies remain usable before a reference is registered; requests do not eagerly create registry records. Missing or corrupt authority storage blocks protected processing rather than treating it as valid. The registry is excluded from ordinary reporting sources.

POST logout retains framework CSRF protection and records a revocation even for a valid sign-in not previously registered for an integration. The old cookie cannot subsequently authenticate protected requests. Successful password re-authentication ends the prior browser reference and makes the framework issue a fresh encrypted cookie, including when the account token is unchanged. Failed password authentication does not revoke the current sign-in. Switching accounts ends the originating reference; sign-ins on other browsers/devices remain independent. Anonymous or already expired-cookie logout still clears the browser cookie without creating a reference.

References are immutable apart from their first revocation. Competing registration/logout inserts use a unique cookie digest and a bounded retry after transaction rollback; registration cannot overwrite a revocation. Revocation tombstones must remain until the original envelope expires. The [operator retention command](sign-in-session-retention.md) now provides a default preview and explicit bounded cleanup, with a grace period and checks for retained Moodle launch references. Future integration references must be included before their parent sign-ins can be cleaned up. No new event store is introduced and no academic facts are rewritten.

Tests use fictional cookies, accounts and SQLite databases. They exercise the real framework envelope and login/logout routes, Gate ownership, CSRF/no-store handling, account switching, password rehash/re-authentication, expiry, invalid storage and races through two independent SQLite connections. The migration compiles for the five framework-supported database dialects. These checks establish the etSIS foundation, not an operational Moodle sign-in or shared logout flow.

The [launch flow](moodle-direct-launch.md) now binds its one-use credential to this reference and supplies authenticated server validation plus a Moodle request hook. Source logout is enforced on the next validation; Moodle-only logout does not revoke etSIS. The reference is not exposed through a browser session-inspection API and is not sufficient by itself to authorize a Moodle user.

## Automatic account provisioning and section access

**Adopted workflow:** eligible student and faculty accounts should be created automatically in Moodle through background synchronization once the institution enables provisioning. For all other people, authorized staff must have a choice in the etSIS person workspace: **Link an existing Moodle account** by its ID, or **Create a Moodle account** and save its returned ID automatically. Staff must not have to create the account separately in Moodle and then come back to link it. The current manual-link tool's statement that it does not create accounts describes that tool's delivered scope, not a permanent restriction on Moodle integration.

| Person or change | Intended background behavior |
| --- | --- |
| Eligible student | Create one Moodle account when needed under the institution's enabled provisioning policy, retain its person link and synchronize committed section registrations as course-level student access. No individual manual-link approval is required for routine provisioning. |
| Eligible faculty member | Create one Moodle account automatically under the enabled policy. An accepted teaching assignment must request provisioning/reconciliation of that instructor and the instructor role for the assigned section's Moodle course. |
| Person with both student and faculty roles | Reuse the same Moodle account. Apply the appropriate course-level role for each authoritative registration or teaching assignment. |
| Other person, including ordinary staff, parents and administrators without a qualifying faculty/student context | Do not create an account merely because the person exists or receives one of these roles. Authorized staff can explicitly choose **Create a Moodle account** in etSIS when needed, or **Link an existing Moodle account** when it already exists. Creation automatically retains the resulting person link. |
| Existing reviewed person link | Reuse that reference after verifying the installation and account. Never create a second account merely because provisioning is automatic. |

Provisioning eligibility must use **current database-managed role assignments and authoritative student/faculty context**. The `faculty` and `student` entries in `config/rbac.php` are initial role seeds; editing that file does not change current runtime assignments or enable provisioning. A broad administrator permission does not make someone a student or instructor. An accepted teaching assignment must enter the synchronization workflow even if its faculty setup is incomplete: show an actionable eligibility/setup issue instead of silently skipping the instructor or granting unrelated SIS roles.

Role assignments, student activation, accepted teaching assignments and committed section registrations should request background reconciliation. The worker rereads current eligibility and the institution's provisioning policy before an external effect, so a queued earlier assignment cannot override a later revocation. Initial enablement should offer a bounded reconciliation of already eligible students/faculty, rather than requiring staff to reopen every person record. Institution-defined access dates control when planned section activity becomes effective.

Account creation, course creation and course-role assignment are separate operations. Resolve the approved Moodle course for the particular SIS section, provision or reuse its instructor, then assign the institution's configured **course-level instructor role**. Student registrations similarly establish course-level student access. Resolve Moodle role identifiers from reviewed configuration rather than assuming numeric IDs. Never translate SIS `super`, `admin`, registrar or finance privileges into Moodle site-administrator authority. With [team teaching](section-publication.md#team-teaching), every instructor of the selected offering, primary and additional, receives the course-level instructor role; an instructor removed in a later selected offering loses it on the next synchronization. The connector itself is unchanged.

Automatic creation must be retry-safe and record the resulting Moodle ID against the canonical person ULID and approved installation. Use a protected integration-owned correlation/operation reference; the editable institutional ID and email address are not identity keys. When an outcome is uncertain, reconcile that reference before retrying creation. An existing but unverified Moodle account, conflicting username/email or ambiguous identity goes to an exception queue for review rather than being silently adopted, merged or duplicated. A manual exception can resolve such a case without making routine eligible provisioning manual.

Staff-requested creation must use the same retry-safe provisioning service as automatic student/faculty creation. The difference is the source of authorization: an explicit, attributed request for this person instead of automatic role/context eligibility. That request must not require granting a student or faculty role. Account creation needs its own controlled authority, distinct from approval of an existing-account link, and must preserve the existing protections around local sign-in and super accounts. Both routes must verify the approved Moodle installation and reuse an existing reviewed link when one is already present.

The person workspace should present the two choices clearly. **Link an existing Moodle account** asks for the known Moodle ID and reviews that reference. **Create a Moodle account** reuses the person's existing details, asks only for missing required account information, reviews the intended account and queues creation plus link retention as one staff workflow. Show queued, working, completed or actionable exception status in the same person workspace. Creation returning an ID must not require a second manual-link form. Repeated clicks and interrupted responses must reconcile the same operation without creating another account.

The institution must configure its supported Moodle authentication arrangements before provisioning is enabled. Offer both **institutional SSO** and **Moodle password-setup email**, subject to institution-approved setup. Do not copy SIS passwords or password hashes, send credentials in jobs or logs, or grant administrative Moodle roles to make synchronization work. Send only the minimum account attributes needed through the approved transport. Use bounded workers and a durable outbox containing protected references and operation IDs, not student profiles, credentials or upstream response bodies. Remote requests run outside academic write transactions; provisioning failures must not undo an accepted registration or teaching assignment, and staff need visible retry/reconciliation status.

Removing a teaching assignment or registration should reconcile that section's access according to institutional policy. Losing one role must not disable a person who remains eligible through another student/faculty context. Preserve existing learning and academic history; do not hard-delete accounts or historical academic facts as an automatic cleanup action. Gradebook synchronization remains separately staged for authorized academic review.

**Current implementation status:** installation approval, bounded reads and manual links to existing Moodle accounts are implemented. [Reviewed creation-request intake](moodle-person-links.md#review-a-creation-request-implemented) now provides **Create a Moodle account**, both sign-in intents, independent authorization, encrypted approval storage and an atomic reference-only SQL outbox. Intake and remote processing are separately disabled by default. A bounded [provisioning worker](moodle-person-links.md#process-a-reviewed-account-request-implemented-opt-in) creates staff-requested accounts through the current connector, reconciles the original operation after uncertain responses, retains the returned Moodle ID and reports password-setup delivery issues. Mapped-course roster reconciliation, first-use student/faculty eligibility and publication-triggered course creation are implemented in connector 0.6.0-alpha. Gradebook import, institutional OIDC and native acceptance remain open. Upgrading the connector or enabling the diagnostic/intake does not enable workers; institutions must configure the restricted provisioning service, supported authentication modes, processing flag and scheduler explicitly.

## Enable the connection diagnostic

Provision a dedicated Moodle integration account and a restricted external service containing `core_webservice_get_site_info`. Enable Moodle web services and its REST protocol, authorize that account for the service, and issue a service token. Avoid using a personal administrator token or the broad mobile-app service. Moodle's official [web-service setup guide](https://supportus.moodle.com/support/solutions/articles/80001016973-using-the-web-services-application-programming-interface-api-in-moodle) describes service functions, authorized users and tokens; its [REST client documentation](https://docs.moodle.org/dev/Creating_a_web_service_client) describes request parameters.

Set deployment secrets through the institution's protected environment or secret manager. The token must never be committed, passed as a CLI argument, put in a URL or exposed to browser code. No Moodle credentials are persisted in new application tables or caches in this stage.

```dotenv
SIS_MOODLE_ENABLED=true
SIS_MOODLE_ACCOUNT_REQUESTS_ENABLED=false
SIS_MOODLE_PROVISIONING_ENABLED=false
SIS_MOODLE_URL=https://moodle.example.edu
SIS_MOODLE_TOKEN=
SIS_MOODLE_CA_FILE=
```

Supply the restricted token securely. The URL is the Moodle site base, including an installation subdirectory when applicable, without a query, fragment, embedded credentials or REST endpoint suffix. HTTPS is required. TLS verification stays enabled; an optional CA bundle path must be readable inside the PHP runtime. For local DDEV work the supplied installation is `https://moodle.ddev.site`; any required CA path must exist inside the etSIS web container rather than only on the host.

Run:

```sh
php codex sis:moodle:check
```

Without DDEV, invoke `codex sis:moodle:check` using the project's configured PHP interpreter. No token or endpoint options are accepted on the command line.

With the feature disabled, the command succeeds with a disabled notice and makes no network request. To disable it again, set `SIS_MOODLE_ENABLED=false`; no SIS academic facts are changed. Enabling the current diagnostic does not enable SSO, publish courses, change enrollments or import grades.

## Administrator status screen

The connection check should advertise the connector functions authorized for the institution’s enabled workflows. A token for **etSIS section synchronization** supports its configured course/access functions; reviewed grade intake additionally requires `local_etsis_get_course_grade`. The screen groups five generic Moodle functions under **Additional Moodle functions — not required by this connector**: `core_course_create_courses`, `core_course_update_courses`, `enrol_manual_enrol_users`, `enrol_manual_unenrol_users` and `gradereport_user_get_grade_items`. **Not advertised** is expected for those five. Managed student/instructor access uses `local_etsis_sync_roster_member` instead. Course creation uses `local_etsis_provision_course`; [reviewed course-total intake](moodle-grade-intake.md) uses its separate read-only export and SIS decision workflow. Keep missing connector functions visible for setup review; do not add unrelated functions just to clear every indicator. Discovery reads metadata only and does not verify contextual enrollment/role permissions.

Authorized staff can open **Moodle integration** in the backend sidebar. The screen reads the institution's enabled/disabled status without contacting Moodle. **Check Moodle connection** explicitly requests the same sanitized site-info diagnostic as the console command; **Refresh status** rereads etSIS configuration and the saved installation approval without contacting Moodle. An advertised function is not proof that SSO, identity links or synchronization are enabled. Missing functions can be expected for a restricted service.

The independent protected permission **sis:moodle:manage** is added by `20261111000005_CreateSisMoodleAdministrationPermission.php`. The migration adds no role/user grants or broad SIS implications. Super administrators already have access; authorized access administrators can assign the permission through an institution-created role or direct user grant. Existing protected system roles remain unchanged. Ordinary catalog, student-read and access-management permissions alone do not grant Moodle administration.

The status GET and explicit check POST enforce current permission, private/no-store responses, suppressed debug collectors and framework CSRF protection for the POST. A check records only requesting-actor/action metadata before the external read; it does not save credentials, responses, profiles or capability results. The call runs outside database transactions and results are discarded if the administrator or permission changes. No per-user or course record lookup is exposed through this screen.

Configuration remains deployment controlled. The screen does not display/edit the URL, token or TLS settings and cannot turn on SSO or synchronization. Use the institutional setup above to enable or disable the optional connection.

## What the check establishes

The probe calls only `core_webservice_get_site_info`, with the token in the POST body. It reports a fixed allowlist of function-availability flags for site information, the optional instance-verification plugin, targeted user/course lookups, course creation/update, manual enrollment/unenrollment and user grade items. The lookup functions (`core_user_get_users_by_field` and `core_course_get_courses_by_field`) are discovered but never invoked by this check. They support the separately reviewed person/section mappings and are not invoked by this diagnostic. Add them to a restricted service only when the corresponding mapping workflow is being enabled. See Moodle's [function reference](https://docs.moodle.org/dev/Web_service_API_functions) for their API names. A function missing from the restricted diagnostic service is expected to show **not advertised**. Do not broaden the token merely to turn every flag on.

The response must include a canonical `siteurl` matching the configured HTTPS installation. Authority case, the default HTTPS port and trailing slashes are normalized; installation path case and nondefault ports remain significant. Embedded credentials, query strings, fragments, control characters and relative dot segments are rejected. A missing or mismatched site URL fails with a fixed error, without echoing the remote value. Configure the canonical Moodle base URL rather than a proxy alias with a different reported address.

This verifies the installation address, not a permanent instance identity. Replacing a Moodle database behind the same URL cannot be detected by this handshake. Identity and section links require their own reviewed instance binding and stable external IDs; the URL check does not establish those mappings.

Function discovery does not prove contextual permissions, mapping correctness, SSO readiness, grade compatibility or synchronization readiness. Returned account identities, profile URLs, site labels, arbitrary function names and upstream errors are discarded. The console reports fixed messages and known function names only, including in verbose mode. No student records or gradebooks are requested.

An isolated Guzzle client bypasses framework HTTP debug/observer hooks. Requests use TLS verification, no redirects, cookies or automatic retries, a 3-second connect timeout, a 15-second request/deadline budget and 5-second individual read timeouts. The final read can extend that deadline by up to its read timeout. Responses are capped at 512 KiB, JSON depth 16 and 2,000 function descriptors. Errors retain no upstream exception chain. The console command requires deployment-operator access. The separate administrator status/check routes expose only sanitized metadata under **sis:moodle:manage**.

Automated tests use fictional responses and injected clients. Disabled console commands and private administrator routes are tested through real application providers. The configured local Moodle service was checked through DDEV using the authenticated, read-only site-info request. No Moodle accounts, service tokens, plugins or settings were created or changed. Institutional OIDC and native deployment acceptance remain separate work. Section mappings, access synchronization and reviewed course-total intake have their own enabled workflows. Direct launch is separately implemented and requires the acceptance checks in its setup guide; function discovery alone does not establish readiness.

## Remaining integration work

Course creation, first-use account provisioning and mapped-course roster access now share the bounded synchronization command described below. Remaining work includes native installation/load/SSO/mail acceptance, further gradebook mapping/detail extensions, institutional OIDC and coordinated logout policy. Corrections must preserve original decisions and operation receipts; additional recovery interfaces should be added only for a demonstrated need.

Institutional Moodle configuration does not authorize sending student data to an AI service; student progress guidance remains inside etSIS.

## Read-only mapping preflight

Deployment operators can inspect one explicit Moodle-owned user or course ID before designing an identity or section link:

```sh
# Fictional examples; use an explicitly authorized Moodle record ID.
php codex sis:moodle:inspect user 123
php codex sis:moodle:inspect course 456
```

The command extends Codefy's `ConsoleCommand` and has no browser route. It accepts only `user` or `course` and a canonical positive Moodle numeric ID. These are external references; etSIS people and sections retain their ULID primary keys. It never searches by email, username, course name or institution-assigned ID, and it cannot list all records.

Before a lookup, etSIS verifies the canonical site handshake and confirms that the token advertises the corresponding `core_user_get_users_by_field` or `core_course_get_courses_by_field` function. Requests fix the lookup field to `id` and supply exactly one value. The configured URL, token, TLS trust and enabled state must remain unchanged through the operation. Missing advertised functions cause refusal before any record lookup. Do not broaden the service merely to make discovery flags appear available; authorize these functions only when this preflight is required.

A successful lookup must return at most one record with the exact requested ID. etSIS discards names, email addresses, profile fields, course descriptions and other upstream data. Output is limited to whether a matching record was returned, user suspended/deleted flags, or course visibility. Missing flags remain **unknown** rather than becoming false. An empty response means **no matching record returned**: the record may be missing or hidden from the service account. A record match or visible course does not establish identity ownership, login eligibility, enrollment authority or academic standing.

This preflight creates no persistent links and makes no course, account, enrollment or grade changes. Reviewed section mappings and bounded access synchronization are available below; person-link corrections remain open. Reviewed person links and direct launch have separate enablement. The separate installation approval below now saves the reviewed site/instance fingerprints. No live student or course records were used as test fixtures; automated lookup tests use fictional responses. Live checks are restricted to site-info metadata and disabled-mode command wiring.

The shared read-only gateway uses the same bounded, no-redirect, TLS-verified transport as the connection diagnostic. Preflight makes up to two requests: handshake and single-ID lookup. Each has the existing 15-second deadline/request budget and 5-second read timeout, so the complete operation can take approximately 40 seconds at those limits. It does not retry automatically or store profiles, raw responses, tokens or lookup results in application tables, caches or jobs. Protect terminal access and shell history as operator access; IDs are arguments, while tokens remain only in protected deployment settings. Verbose mode still returns fixed errors without upstream exception details.


## Installable Moodle connector and instance verification

The optional [connector ZIP](../dist/moodle/local_etsis-0.8.0-alpha.zip) is ready to distribute with its [checksum](../dist/moodle/local_etsis-0.8.0-alpha.zip.sha256). Its [installation guide](../integrations/moodle/local/etsis/README.md) covers Moodle's ZIP upload, explicit settings/service enablement, dedicated account permissions and token configuration. It adds no institutional academic tables and defaults to disabled, with a disabled restricted service and no automatic account, token or role grants. Native Moodle REST checks remain usable without it.

After an administrator installs and explicitly enables the plugin and restricted service, an etSIS deployment operator can run:

```sh
php codex sis:moodle:instance
```

The command extends Codefy's `ConsoleCommand`. Disabled etSIS configuration causes no network call. Otherwise it verifies the canonical site handshake, requires the advertised `local_etsis_get_instance_info` function and requests only protocol/installation identity. It accepts only protocol 1 and a lowercase 128-bit hexadecimal ID, rejects unexpected fields and discards results if configuration changes during the operation. It uses the same bounded TLS transport as single-ID preflight, with up to two requests and no automatic retry. It prints a SHA-256 fingerprint and fixed messages, never the raw identifier or upstream response. No database binding, identity matching, student lookup or synchronization occurs.

The Moodle function also requires the explicit system capability `local/etsis:viewinstance` and enabled plugin setting. Installation generates the opaque ID once in Moodle configuration. Reads refuse missing/malformed IDs rather than silently generating replacements. The ID survives ordinary plugin upgrades and same-installation restores. A cloned database inherits it: keep clones disconnected and review their identity before future mapping enablement. This stage does not detect every clone, prove ownership or implement rotation. The reviewed installation approval below now persists the fingerprints. Clone/restore reconciliation and controlled replacement remain subsequent work.

Build a new distribution from the etSIS repository root using `python3 tools/package-moodle.py`. The script uses a fixed public file manifest and reproducible ZIP metadata; it never boots etSIS or Moodle or reads their credentials. Publish the resulting ZIP and checksum together through the institution's chosen download host. Moodle's own local package validator accepts this alpha's layout and metadata; native Moodle PHPUnit tests are supplied but were not run against the application database. Cross-version installation and end-to-end service acceptance remain open. No plugin was installed or enabled as part of package validation.


## Review and approve the institutional installation

After installing and enabling the connector, open **Moodle integration → Approved Moodle installation** with **sis:moodle:manage**. The same administrative permission controls status, review, confirmation and explicit verification; unrelated catalog, student-record or access-management grants do not grant it. Initial setup requires no student or course lookup.

1. Enter an administrative approval reason without student information or credentials and select **Review installation**. etSIS reads the canonical site and installation identity, then presents their SHA-256 fingerprints. This creates no binding.
2. Compare the installation fingerprint with your deployment operator's `sis:moodle:instance` result for the intended institutional installation. Check the acknowledgement only after making that comparison. This is institutional review, not independent proof of site ownership.
3. Select **Approve reviewed installation** within 20 minutes. etSIS checks Moodle again and requires the same address and installation identity. It saves a single initial approval, including the approving user, UTC decision time and encrypted reason. Canceling, leaving the screen or refreshing clears a pending browser review without saving it.
4. Use **Verify approved installation** for a fresh comparison. Reading saved approval or refreshing status makes no Moodle request. The screen does not treat a saved approval as a current live verification.

Reviews are encrypted, purpose-specific, actor-bound and held only in browser memory. Confirmation rechecks current permission and enabled state, refuses expired/unconfirmed or changed-installation reviews and uses a unique institutional database scope to prevent two initial bindings. Network requests finish before the short write transaction. Approval and its metadata audit commit together; failed auditing or revoked permission rolls them back. A retry of the same completed review returns its original approval without another network request, audit entry or binding, even if the review later expires or the integration is disabled. It still requires the same authorized administrator.

The schema addition is `20261111000006_CreateSisMoodleBindings.php`. It adds only `sis_moodle_bindings`, with a ULID primary key, indexed unique institutional scope, site/instance fingerprints, approving actor/time and encrypted reason. It uses portable schema types and does not create or alter an event store. This administrative configuration is audited CRUD; it is not an academic or financial fact. No token, raw installation ID, URL, user profile, Moodle response or student payload is saved in this table. Reasons are excluded from ordinary status responses and audit metadata.

The private routes are GET `/sis/moodle/installation/` and POST `/sis/moodle/installation/review/`, `/confirm/`, `/verify/`. All require current Moodle-management permission and private/no-store responses; POST routes keep framework CSRF protection. Debug collectors remain suppressed. The gateway returns canonical address and instance identity from the same verified configuration snapshot; fingerprints cannot accidentally combine independently read configurations.

A site or identity mismatch blocks verification and leaves the approval untouched. There is intentionally no replace/delete button. Keep clones disconnected: a cloned Moodle database inherits the same identifier and cannot be distinguished solely by this check. Planned recovery/replacement workflows must explicitly assess existing links and preserve their provenance. Restoring the same installation should retain its original identity. Disabling integration stops new remote checks/approvals and does not erase the recorded approval.

Installation approval alone creates no person/section links and performs no SSO, enrollment or grade synchronization. The separate [reviewed person-link workflow](moodle-person-links.md) now creates explicit person references using an installation-bound single-ID reader. Existing connection/single-ID console diagnostics remain setup tools and are not bound synchronization operations. Direct launch and the account/course/access workers use the saved binding and fresh installation checks before external effects. Mapped-course access is described below, and reviewed background grade intake has its [own workflow](moodle-grade-intake.md). Tests use fictional gateway responses and never use real Moodle student records as fixtures.


## Troubleshooting installation review

A successful **Check Moodle connection** establishes the canonical HTTPS connection and token authentication. Installation review additionally calls the connector and checks its own enablement and capability requirements. Enabling an external service or adding authorized users does not enable the connector's separate setting.

If Moodle returns `integrationdisabled`, open **Site administration → Plugins → Local plugins → etSIS connector**, check **Enable instance verification** and save changes. Then retry **Review installation** in etSIS. A token that already authenticates and reaches this function does not need replacement to resolve that disabled-setting error. Do not disable TLS verification.

A new token is needed when moving to a different restricted service: authorize the integration account for **etSIS instance verification**, create a token for that service and update `SIS_MOODLE_TOKEN` securely. Merely installing the plugin does not move an existing token to the new service. Keep the token out of screenshots, URLs, logs and command arguments.

Known installation setup failures now display fixed local guidance for disabled verification, missing advertised function, denied permission or unavailable identity. etSIS never forwards Moodle's raw message, exception details or debugging information. Unexpected errors retain the generic connection failure. Console and administrator review paths preserve the same safe guidance; permission checks still run before any detail is returned.


## Section course mapping and background access

Connector **0.6.0-alpha** adds one optional section workflow. First publish and select the SIS section offering, including instructional dates and the canonical faculty person. In **Moodle integration → Course sections & access**, search by section code, check the term, enter the independently verified Moodle course ID and a short administrative reason, acknowledge the pairing and confirm. This requires both `sis:moodle:manage` and `sis:catalog:manage`. Search loads at most 20 matches and performs no Moodle request; confirmation checks the exact course against the approved installation. Each section and Moodle course has one retained pairing. Cross-listed courses and replacement mappings are not implemented. New sections may instead request course creation during publication, routed through the retained course subject or department as described below.

Before enabling the worker:

1. Upgrade the connector in place. Enable **etSIS section access synchronization** in Moodle and choose existing student and instructor course-role IDs with the appropriate archetypes. Enable manual enrollment in the mapped courses. The integration account needs `local/etsis:syncsections` at system context and `enrol/manual:enrol`, `enrol/manual:manage`, `moodle/role:assign` and permission to assign the selected roles in each mapped course. It receives no administrator authority.
2. Enable the restricted **etSIS section synchronization** service, authorize the integration account and issue its token. Store it securely as `SIS_MOODLE_TOKEN`. The service combines installation/lookup, account and roster functions so one token can support the complete workflow; provisioning still has its own opt-ins and capabilities. A custom service must include `local_etsis_get_roster_policy` and `local_etsis_sync_roster_member` in addition to the existing site, instance and exact-course lookup functions. An older service token cannot call new functions merely because the plugin was upgraded.
3. Retain approved Moodle person links for the students and instructors. Staff may use existing-account linking or the existing reviewed account-creation worker. Missing links are reported as `account_setup_required`; opt-in automatic first-use creation is described below.
4. Set `SIS_MOODLE_SYNC_ACTOR` to an existing SIS user ULID with current database grants for `sis:moodle:manage`, `sis:catalog:manage`, `sis:student:read` and `sis:person:manage`. Use a dedicated institutional service principal. Enable `SIS_MOODLE_SECTION_SYNC_ENABLED=true` only after fictional-account acceptance. `SIS_MOODLE_ENABLED` must also be true.
5. Run `php codex sis:moodle:sync --limit=10` or schedule that command through the institution's scheduler. The limit is 1–20 membership steps; a run checks a 30-second budget between steps and completes its current bounded request before stopping. It never runs continuously. Each section pauses at least 60 seconds between complete scans. Size the schedule against the actual roster and measured upstream latency; a single ten-step run does not process thousands of members immediately.

Access defaults to the published instructional start/end dates, inclusive, in the institution's configured timezone. `SIS_MOODLE_ACCESS_BEFORE_DAYS` (0–365) and `SIS_MOODLE_ACCESS_AFTER_DAYS` (0–3650) extend that institutional window. Student course access uses that date window. An eligible published instructor can prepare the linked course before student access opens, through the configured end/grace date. Current database `student`/`faculty` role assignments are required; an administrator role alone does not grant teaching or student access. The selected publication determines the instructor. Current student activity and journal-backed registration determine student access. The worker verifies bounded history for one member, releases local database locks before HTTP, then checks source authority again before recording completion.

The worker retains membership references before external effects, including early drop/add removal of current enrollment rows. Later scans can suspend prior students or instructors when eligibility ends. Moodle stores a monotonic request version so an older delayed request cannot restore access after a newer suspension. Retry uses the same native enrollment; accounts, courses, grades and learning history are never deleted. A pre-existing manual enrollment without a connector ownership receipt returns `externally_managed` and is left for institutional review. Other enrollment components and role assignments are preserved. A Moodle course needs an enabled manual-enrollment instance; the connector does not silently create or take over one.

Section search shows plain-language status and the number of retained members still needing setup, including after a scan completes. Missing setup, externally managed access, changed sources and refused/uncertain operations remain visible without exposing person details to catalog-only administrators. The retained cursor, short lease and next bounded run handle ordinary retries. Do not clear receipts or reset versions. No separate retry-approval screen or recovery subsystem is added. Stop new effects by disabling the section flag, connector setting or service/token; existing links and learning records remain. Stopping synchronization also stops future access reconciliation, so apply the institution's access-control procedure when disabling it.

The worker checks the exact approved person link after reading Moodle's roster policy and again before recording local completion. A changed link keeps the cursor on that member for the next run. A change during the roster request can leave an upstream effect that requires reconciliation.

Migration `20261112000006_CreateSisMoodleSectionSync.php` adds ULID-keyed section mappings and member-reference support tables. Reasons are encrypted; jobs carry references and desired role booleans, never names, email, credentials or grades. Existing authoritative academic events remain unchanged in the single event store. Moodle's privacy provider discovers and exports membership receipts and erases their user reference while retaining a denial tombstone. These are integration receipts rather than another academic event stream.

Automated checks use fictional gateways, registrations, connector adapters and browser fixtures. They cover add/drop, faculty-role loss, source changes during HTTP, uncertain replies, stale requests, protected native enrollment ownership, private routes/CSRF, accessible confirmation and all five framework migration dialects. A dedicated native Moodle PHPUnit database and institution-specific upgrade, capability, enrollment, SSO/mail and load acceptance are still required. No real Moodle accounts or courses were changed by these checks. [Reviewed course-total intake](moodle-grade-intake.md) uses explicit SIS grade decisions and the normal correction-approval rules; Moodle changes do not silently replace authoritative SIS grades.


### Create the Moodle course during section publication

Manual course linking remains available for Moodle courses that already exist. For new learning spaces, upgrade the connector to **0.6.0-alpha**, enable its **section course creation** setting, choose **Subjects** or **Departments** in the etSIS Moodle panel and grant the integration user the category-management/course-creation capabilities described below. The section-sync service includes `local_etsis_provision_course` and `local_etsis_sync_category`; custom services must add them explicitly. Generic `core_course_create_courses` is still unnecessary. Set `SIS_MOODLE_COURSE_CREATION_ENABLED=true` in etSIS.

In **Published section details**, choose **Create this section’s course in Moodle**, then review and confirm. The review explicitly retains this choice. Manual linking cannot compete with an original creation request; review that request’s outcome before selecting a different Moodle course. The SIS publication and reference-only creation request commit together; an interrupted confirmation cannot enqueue a second course. No Moodle call occurs during the publication transaction or browser confirmation. Select the reviewed publication for registration using the existing offering-selection workflow. The worker waits for that selection before creating the course; selecting a different publication requires review of the original request rather than silently changing its meaning.

The same `sis:moodle:sync --limit=10` command now rotates course creation, queued account processing and roster steps. It retains the created course link automatically and retries uncertain creation with the original operation ID. A native Moodle receipt prevents duplicate courses and retains later instructor edits. Earlier academic publications, grades, registrations and event history remain unchanged. Course-creation status appears in the existing publication workspace; there is no separate recovery screen. Replacing a course or resetting a failed original operation remains an explicit institutional review, not a blind retry.

### Automatic accounts at first use

The default workflow is demand-driven: after a student is registered in a linked section through the student portal, a staff/admin action or an accepted batch workflow, or an eligible faculty member is the retained published instructor of that section, the worker can create a missing Moodle account and retain the person link before applying course access. Being converted to a student alone does not create an unused LMS account. Staff can always prepare an account earlier through the existing person-screen create/link options. Other roles remain an explicit staff create-or-link decision.

Enable `SIS_MOODLE_AUTOMATIC_ACCOUNTS_ENABLED=true`, the existing account-request and processing flags, and choose `SIS_MOODLE_AUTOMATIC_SIGN_IN=password_email` or `sso`. The chosen mode must also be enabled in the connector. Password email uses Moodle's native setup link; SSO creates the Moodle-side account and requires an independently configured external identity provider. Automatic setup uses the lowercase existing SIS sign-in username and account email, plus the current person name. It requires an existing SIS sign-in owner, valid name/email/username and current direct student/faculty role and section eligibility. It never invents an email address, copies a password, matches by email or creates accounts for every person in the directory.

The configured `SIS_MOODLE_SYNC_ACTOR` additionally needs `sis:moodle:create-person` and the applicable `admin:edit:user`/`admin:profile` authority. Existing person-management and protected-super-account checks still apply. Institution configuration authorizes automatic intake; the original request records that principal and source section, retains its encrypted attributes/policy and uses the same unique person/installation request, outbox, account receipt and retry budget as staff-requested creation.

Eligibility and current profile/authority are checked before and after external creation. A drop, faculty-role loss, changed profile, changed institutional sign-in mode or disabled automation before processing stops the original request for existing review. Existing manually queued requests are respected rather than replaced. Already linked accounts are reused. If Moodle reports an existing username/email conflict, staff independently verify and link that existing account; no account is adopted automatically. Missing profiles or disabled provisioning remain visible as setup issues. Account creation can occur before student course access opens; instructor preparation access begins once the published section is linked. Sync remains eventual and bounded, and SIS registration does not depend on Moodle uptime.

Migration `20261112000007_CreateSisMoodleCourseRequests.php` adds only the ULID-keyed course-request support table. It has been applied to the configured MariaDB test installation, with before/after verification that existing history, approvals, sessions, account links and roster receipts were unchanged. No authoritative academic event table or conversion of recorded facts is introduced. New automation flags default off; existing deployment settings are not changed automatically. Test upgrade, creation, mail/SSO, roles, registration/drop and outages using fictional accounts in the institution's native Moodle acceptance environment before enabling the new effects.


### Choose subject or department categories in etSIS

Upgrade the Moodle connector in place to **0.6.0-alpha**. Its former single category-ID field is replaced by **Moodle integration → Organize Moodle courses** in etSIS. Choose **Subjects** or **Departments** and select **Save category organization**. This requires current `sis:moodle:manage` and `sis:catalog:manage` authority and an approved installation. The setting is stored in the SIS database with optimistic concurrency and an attributed audit; saving makes no Moodle request. No source is guessed for an existing institution.

With synchronization enabled and the existing `sis:moodle:sync` command scheduled, active references of the selected type are discovered in bounded steps. A newly created subject or department therefore needs no separate manual queue action. Connector-created Moodle categories use **CODE · Name** at the top level, with stable opaque ID numbers. Reference renames update only connector-owned category names. Inactive references are not provisioned, and retiring a reference does not delete Moodle categories, courses or learning records. Unchanged source metadata avoids network calls; periodic bounded local checks detect changes under database collations that ignore letter case.

For categories that already exist in Moodle, save the organization choice, then use **Find a subject or department to link**. Enter the exact Moodle category ID, an administrative reason and the independent-verification acknowledgement. Linking retains encrypted evidence and a native ownership receipt. It does not rename the existing category. Existing retained mappings cannot be silently replaced; competing or uncertain effects retain their original operation/version and existing review status. No automatic matching by category name occurs.

The Moodle integration user needs `local/etsis:syncsections` at system context and **Manage categories** (`moodle/category:manage`) at system context for automatic top-level creation. For explicitly linked categories, category management can be scoped to those category contexts. **Create courses** (`moodle/course:create`) is needed in destination categories. Existing enrollment/role capabilities still apply. The section-sync service now includes `local_etsis_sync_category`; a custom service must include it. After upgrade, check the connector functions needed by the enabled workflows, including `local_etsis_sync_category` for category work. A fixed function count is not a readiness test. Native permission, installation and source checks remain required beyond function advertisement.

A publication review routes from the **retained course publication’s** subject or department ID. That publication must contain an active reference of the selected type. Assigning a different subject/department to today's course draft does not recategorize an older retained publication. Publish/select the appropriate course version for a new section when needed. The review displays its category choice; confirmation rejects changed settings or source labels. Accepted course requests keep their original source identity even if the institution later switches category policy. Existing Moodle courses are never moved by a policy switch. Manual links to pre-existing Moodle courses likewise retain their current native category.

Migration `20261112000008_CreateSisMoodleCategories.php` adds ULID-keyed organization settings and category-mapping/checkpoint support tables. It has been applied to the configured MariaDB test installation, with before/after verification that recorded history, approvals, references and existing mappings were unchanged. Academic publications, existing links and native course receipts are preserved. The configured test database had no pending course-creation requests at preflight. An older unrouted request is not silently assigned today's policy: its protected decision remains intact and processing stops for category review. The retired Moodle global category setting is ignored, rather than treated as a historical routing fact. No additional authoritative event table or fabricated history is introduced.


### Contact privacy for directory-restricted people

Connector **0.8.0-alpha** adds `local_etsis_hide_contact` to the **etSIS section synchronization** service. A person with a current directory restriction stays enrolled and keeps appearing by name in their own course participant lists: FERPA does not let an opt-out make a student anonymous in their own class. Their contact details are kept out of view instead. This is on by default; an administrator can turn it off in [Institution settings](campus-portal.md#moodle-privacy).

For each linked person with a restriction, the worker asks Moodle to:

- hide the account's email from other participants (Moodle's **Email visibility** set to hidden). The email stays on the account for sign-in and Moodle's own messages, and teachers and administrators with Moodle's identity-field permissions can still see it, as for any student;
- remove the account's phone numbers;
- remove the account's profile picture.

The account, its course access, enrollments, other files and learning records are not changed.

"Restricted" uses the same sources as the [staff directory privacy notice](student-directory-privacy.md#read-the-staff-notice):

- the person's own online or externally received directory request;
- a FERPA-coded restriction that is active today;
- a FERPA-coded restriction that still needs history review.

A restriction that has not started or has ended does not count. The person-directory setting on the person record does not count either, because it is on by default for everyone. If the status cannot be read within its time and size budget, the person is treated as restricted. The rule applies to any linked person, so a restricted instructor is treated the same way.

The same `sis:moodle:sync` command runs this as a fifth step in its rotation:

- **Checks:** each step checks up to 25 linked people, people never checked first and then those whose last check is oldest. Each person is checked again about once an hour, so a restriction that starts on a later date is noticed without any new record being written.
- **Moodle calls:** each step makes at most 3 Moodle calls, outside database transactions, and only for a person whose decision changed to hidden.
- **Retries:** a refused or uncertain call is retried after one minute, doubling up to an hour. The version stays the same, so applying it again changes nothing more.

Large institutions take longer to complete a full pass; schedule the command accordingly.

Nothing is sent when a restriction ends or the setting is turned off, and nothing removed is restored: the person can add their details again in Moodle. If the person adds a photo or phone number in Moodle while still restricted, it stays until the restriction is applied again, for example after it lapses and starts again or after the setting is turned off and on. etSIS cannot stop a person from sharing their own details in Moodle, and it does not change Moodle's site-wide settings such as **Show user identity** or **Hidden user fields**.

Requests carry only the person's ULID, the linked Moodle user ID and a version number. They never include the restriction, its reason or office, or any contact detail. Each applied decision is audited as `moodle.contact_privacy_applied` on the person.

To enable it:

1. Upgrade the connector in place to 0.8.0-alpha and keep **etSIS section access synchronization** on.
2. Grant the integration account `moodle/user:update` at system context, in addition to `local/etsis:syncsections`.
3. Custom services must add `local_etsis_hide_contact`.

The etSIS side needs no new flag beyond section synchronization.

Migration `20261228000001_AddSisMoodleContactPrivacy` adds:

- the `moodle_hide_restricted_contact` setting, default on;
- `sis_moodle_contact_privacy`, a ULID-keyed table with one row per linked person, holding the decision, its version and whether Moodle applied it.

It stores no contact details, and its rollback refuses to drop them.

## Reviewed background grade intake

Connector 0.7.0-alpha adds an explicitly enabled, read-only course-total export. The SIS collects one approved linked enrollment per server step, notifies the requester and requires a separate reviewed SIS grade decision. Existing independent correction approval still applies. Follow [Moodle grade intake](moodle-grade-intake.md) for enablement, service capabilities, source availability, cancellation, privacy and retained evidence. Assignment-detail import, automatic conversion and native institutional acceptance remain separate work.
