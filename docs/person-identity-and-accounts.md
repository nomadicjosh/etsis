# One person, one campus identity

`Person` is the parent identity. Every new person receives one linked sign-in account. Applications, student records, program pursuits, employment and faculty assignments attach to that identity; becoming a student or employee does not replace it. A staff member can study, and a graduate can later teach while keeping the original student history. Security roles grant access independently of those business records.

`sis_persons.id` is the stable ULID used by connected records. The assigned institutional ID is a separate staff-editable identifier, generated when omitted. Changing it preserves the person identity and resolves through connected records without rewriting earlier academic events or issued documents. `users` remains the credential/account child rather than a second independent person directory. A guardian relationship between two people is distinct from this model's parent/child terminology.

## Correct an institutional ID

Open **People**, select the person, then choose **More → Change institutional ID**. This action requires both person management and ID assignment. Review the current ID. Enter the replacement, keeping any leading zeros, or select **Generate a new institutional ID**. Supply the verified correction reason and choose **Save ID**. Leaving the field blank cannot generate an ID. New person creation retains its own automatic assignment process.

Keep the **Institutional ID revision**. If the response is lost, use **Check saved change** to verify the original choice and reason without another write. An exact retry of a successful generation returns the same assignment. Reopen the person to see the current ID. A later correction may have replaced the earlier assignment.

After closing the drawer or tab, return to the editor and expand **Find my saved change**. Enter the institutional ID revision. The receipt gives the date and revision without exposing an earlier ID or correction reason. Unchanged IDs and initial creation do not produce correction receipts. Verification requires the original editor and both current permissions.

## Creating accounts

The portal offers **Login** and **Apply**. Login accepts an email address and password, normalizing email case and surrounding spaces; internal usernames are not login credentials. Ambiguous active case-variant email rows are refused for private staff resolution. A new prospect uses Apply with their given name, family name, email address and password. The system generates a random internal username; neither public form displays or asks for one. Apply creates the person and basic sign-in account together before continuing the private application; it does not create a student record or grant staff access. Staff accounts are created by an administrator and use the private password-setup workflow. An accepted applicant becomes a student through the existing reviewed matriculation workflow, retaining the same person and account.

### Institutional public signup policy

Deployment operators configure public account creation in `config/registration.php`. The default remains open signup with no domain restriction:

```php
return [
    'enabled' => true,
    'email_domains' => [],
];
```

Set `enabled` to the boolean `false` when accounts should be created by authorized staff. The public registration page and direct account-creation submissions then show **Apply information**, with a sign-in link and instructions to contact the institution. The Login page omits its new-prospect Apply invitation. Existing accounts can still sign in and continue applications; staff creation and private password setup retain their existing permissions and workflows. Maintenance mode continues enforcing its separate super-only sign-in policy.

To limit new public accounts to selected email domains, leave signup enabled and list each exact domain:

```php
return [
    'enabled' => true,
    'email_domains' => ['institution.example', 'alumni.institution.example'],
];
```

The account form explains accepted domains before collecting details. Domain comparison ignores case; each domain is an exact match. Subdomains must be listed separately. `institution.example.evil.invalid` and a similar suffix do not qualify. Use ASCII DNS names, including explicit Punycode names where needed, without `@`, protocols, IP addresses or wildcards. Configuration trims and lowercases names, rejects duplicate normalized domains and permits at most twenty names of up to 189 bytes each. This fits the existing 191-character account-email field. An empty list allows any email accepted by ordinary account validation. Names, email and password requirements still apply. The server allocates a bounded internal username and ignores caller-supplied usernames, roles, person/account IDs, uploaded fields and query credentials.

Use real booleans and a list of domain strings. Explicit nulls, strings instead of booleans, unknown keys and invalid domain definitions stop public signup with a private temporary-unavailability response. They do not silently restore open signup or prevent existing sign-in. These are deployment settings, not an administrator drawer or a browser preference; deploy consistent configuration to every serving process and reload any retained configuration before testing changes. No existing account, person, event, role or email is converted or disabled.

This policy controls eligibility to submit a public signup. It does not verify control of a mailbox, establish institutional identity, match or adopt an existing person, grant a role, create a student, or approve an application. The existing one-person/account transaction remains authoritative. Optional [current-email verification before owner application submission](email-verification.md) is available separately. Existing-account/email matching and private staff review are the agreed institutional identity boundary, as confirmed by the user on 2026-12-02; signup never attaches someone to a person based on matching names or supplied IDs.

### Signup responses and return paths

`GET /register/` and `POST /create/` both read the current signup policy. Closing signup returns HTTP 403; a disallowed or malformed email under a restricted policy returns HTTP 422; unavailable/invalid policy returns HTTP 503 with a five-second `Retry-After`. The existing request limiter can still return its own HTTP 429/503 response before the controller. CSRF rejection remains earlier than account creation. No rejected policy request performs password validation/hashing or writes identity/history facts.

HTML responses offer the configured **Login** route; email-policy and temporary failures also offer **Return to Apply**. These links preserve only valid public program/term ULIDs from the application choice. Throttled/busy registration responses preserve those same hints. Arbitrary return URLs, names, email addresses, passwords and other posted fields never enter those links, error bodies or browser storage. Returning is an ordinary GET and never resubmits the account form. Closed signup does not present a link back to the same unavailable form.

JSON responses contain a translated `error` and fixed `code`: `public_registration_closed`, `registration_email_domain`, `registration_values` or `public_registration_unavailable`. Responses remain private/no-store, vary by Accept, suppress debug collection and disclose no submitted account values, configuration or internal exception. The accessible policy page uses Bootstrap icons and the existing account appearance; accepted-domain guidance and closed-signup sign-in work across Harbor, Quad and Horizon.

Fictional checks cover exact/suffix/subdomain cases, malformed settings, privacy, allowed and rejected signup through actual providers/routes, CSRF, existing sign-in and authenticated continuation, canonical person/basic-role creation and unchanged rejected identity/history facts. A fresh SQLite installation exercises the real setup, migration, registration and initial-super workflow. Browser checks cover keyboard navigation, phone/enlarged-text reflow and all bundled themes. This does not extend prior native installation evidence to populated native signup-policy, production load or multi-node qualification.

### Public registration request limits

`POST /create/` uses the dedicated `registration.throttle` middleware. Configure `throttle.registration.max_attempts` and `throttle.registration.ttl` in `config/throttle.php`; the defaults allow five attempts per server-reported peer address within ten minutes. Attempts must be 1–10,000 and the interval 1–86,400 seconds. The existing top-level throttle settings and counter continue to govern sign-in separately. Requests admitted to the counter count whether account creation succeeds or fails; CSRF checks run earlier. A registration limit does not consume or reset the sign-in allowance.

The guard reuses Codefy's cache-backed limiter and PSR-6 cache pool, with a separate registration identifier. An HMAC of the normalized peer address uses the existing application crypto key; an unkeyed IPv4 digest can otherwise be enumerated. Counter storage contains no raw peer, key, email, password or form answers. Forwarding headers supplied by the caller cannot select another counter. Equivalent IPv6 spellings and IPv4-mapped IPv6 representations share their corresponding counter, and missing/invalid peer addresses share a limited fallback. CSRF validation and the canonical-person/account transaction remain required.

Counter read/increment/save runs under a nonblocking deployment-local file lock. At most **256 stable empty lock stripes** are created under `storage/framework/security/registration-locks`, with directory mode 0700 and file mode 0600. Different peers may share a stripe; a busy stripe returns HTTP 503 with a five-second retry instead of waiting or running account creation. Unsafe lock files, unavailable storage, rejected cache writes, invalid settings or a missing application identifier key also stop before account creation with the same private response. The lock is released on every counter outcome and before account creation, validation, password hashing or the account transaction. No historical domain event is created for an attempt or guard failure.

When limited, browsers receive a readable HTTP 429 page; JSON clients receive an approved error object and numeric `retry_after`. Guard failures receive HTTP 503. Both responses include `Retry-After`, remain private/no-store, suppress debug collection and omit submitted values and internal errors. Browser pages offer **Login** using the configured sign-in route and **Return to Apply**. These are ordinary same-origin GET links; neither resubmits the account form. No form values or drafts are placed in browser storage. The shared campus appearance, Bootstrap icons, visible keyboard focus and narrow/enlarged-text layouts also apply to these responses.

Set peer-address handling at the trusted web-server/proxy boundary. Shared campus networks can legitimately have many applicants behind one address, so tune the registration settings for the installation. Each serving process must use the **same persistent counter cache, application key and lock directory**. The default file-backed deployment is covered by separate-process checks; process-local/in-memory caches do not provide a shared allowance. Multiple nodes need both shared counter storage and a shared locking mechanism whose cross-node behavior is verified; separate local lock directories do not serialize a shared remote cache. Cross-node/network-filesystem qualification remains open.

Lock files are reusable coordination objects, not queued requests: **do not unlink, rotate or prune them while any serving process is active**. Deleting a held lock can let another process lock a different inode. Use the maintenance workflow to stop all participating serving processes before moving or removing this namespace, and verify private storage permissions before reopening. This lock namespace is separate from scheduler and maintenance control files. Disposable counters still follow the cache's expiration/cleanup behavior; preserve its shared backend and operational cleanup. Rolling out keyed identifiers or rotating the application key starts a fresh registration allowance; old disposable buckets expire normally. It does not change accounts, sign-in counters or authoritative history. The supported single-host deployment now also enforces normalized-email and global budgets across serving processes. Independent real-world identity verification, cross-node deployment qualification and institutional load/custody acceptance remain operational responsibilities.

### Prospect Apply and existing identity matching

Public Apply uses the canonical person/account transaction. Valid new details create exactly one basic account and its protected person history. A current normalized email match leaves the existing person, credentials, sign-in state, roles and private setup grant unchanged. The public completion message and Login redirect are the same for creation and a match. Use the existing password or contact the institution for private review; public Apply cannot adopt, enable or replace a staff-created account. A genuine unique-constraint race is treated as a match only after rollback and a current matching lookup.

The availability/domain policy is checked again inside the transaction and after the required creation audit. A newly closed, changed or unavailable policy rolls back the entire new account/person decision. Names and email are normalized before validation; password whitespace is retained. Only the allowed POST fields supply identity facts. Malformed types, invalid Unicode, control characters, excessive lengths and missing required details get a private HTTP 422 response with Login and Return to Apply links. Error bodies and return URLs contain no entered values or password; returning does not resubmit the form.

Public Apply does not send mail or establish mailbox ownership. The separately configured current-email verification remains required before owner application submission where enabled. The ordinary application form, fee/offer decisions and reviewed matriculation keep their existing independent controls.

Public Apply adds `identity_max_attempts` (default 3 per normalized email) and `global_max_attempts` (default 250 across all peers), using the same default 600-second window as the peer limit (default 5). These live in `config/throttle.php`; invalid limits fail closed. Operators should tune them for genuine admissions traffic and shared campus networks. Every attempt that reaches the guard consumes applicable budgets before password hashing, even when later validation or policy refuses creation. A later busy/failed scope can conservatively consume an earlier counter without creating an account. The public response does not disclose which budget refused it. Existing sign-in counters remain separate.

Email and peer counters use separate keyed HMAC identifiers. Neither email addresses, peer addresses nor credentials are stored in counter keys or payloads. Each counter uses the existing protected reusable lock stripes, one at a time; account creation never holds a counter lock. Concurrent fictional workers verify the peer, normalized-email and global ceilings over the same persistent filesystem cache. These are disposable operational budgets, never authoritative identity history.

### Staff-created accounts

In **People → Add a person**, staff enter a name and required email, plus an optional assigned institutional ID. Supplying an assigned identifier also requires `sis:person:assign-id`; leaving it blank generates one. One transaction creates the linked person, basic account, protected history and queued initial-password invitation. Staff do not choose a password for this flow. Duplicate email is rejected with instructions to find the existing person; the system never adopts another account by matching an email. Duplicate submissions using the same operation return the original person. An audit or projection failure rolls back the whole creation.

## Expired workspace sign-ins

When a workspace request finds that sign-in has ended, it returns a private HTTP 401 response. The workspace opens the configured sign-in page as a normal browser navigation, including when the failed request was a form submission or download. It does not forward private form values, save them in browser storage or automatically replay the request after sign-in. A signed-in person who lacks permission still receives HTTP 403 and stays in the workspace with their form values intact.

Workspace cookie/session checks run before CSRF validation, so expiry does not become a misleading permission or expired-form message. CSRF remains required for authenticated mutations. Public sign-in/password-setup flows and the separately authenticated Moodle server channel keep their existing boundaries; this behavior does not extend a sign-in deadline or establish a new session.

## Initial password setup

Configure an HTTPS `APP_BASE_URL` and the existing mail settings, including `SIS_MAIL_ENABLED`, `SIS_MAIL_FROM` and the configured SMTP transport. The application can queue invitations while delivery is disabled. When delivery is enabled, the scheduler sends at most ten queued notices per minute. Configure the normal Codefy scheduler in your environment. A manual bounded batch is:

```sh
php codex sis:accounts:send-setup --apply
```

Without `--apply`, the command only describes its usage. This command sends real mail when run against a configured institution; use fictional addresses and an injected transport in automated tests.

Invitations expire after 48 hours and can set the password once. The URL carries its token in a fragment; the setup page removes that fragment immediately and submits the token in the CSRF-protected form body. It uses private/no-store responses, no browser storage and no automatic sign-in. A token hash locates the record; an encrypted authenticated grant binds it to the exact person, account, credentials and expiry. A changed account email or password invalidates an older invitation.

The invitation's wording is written when it is sent, so it uses the [institution name](campus-portal.md#name-the-institution) current at that moment: the subject reads "Set up your Fictional Harbor College password" and a new account's message says "A Fictional Harbor College account has been created for you" and "contact Fictional Harbor College". Without a name, invitations keep the general campus wording. The sealed notice holds only the recipient, which invitation it is (new account or new link) and the private link; delivery refuses a notice whose link is not a single HTTPS setup link for the stored token. Invitations queued before this change carry their finished text and are sent as written, with only the subject naming the institution.

The temporary `sis_account_setup` table stores encrypted notice content until delivery, consumption or an examined expiry. Successful and uncertain deliveries clear that content. An uncertain or interrupted delivery is not blindly resent. **People → person → More → Account setup** provides status and **Send a new setup link**, with a one-minute cooldown. Reissuing requires person-management and existing account-edit authority, including the super-account safeguard. A new link invalidates the old one. This is initial account activation, not a general forgotten-password feature. [Bounded expired-notice cleanup](account-setup-retention.md) runs independently of email delivery, with a default 24-hour grace after link expiry. It preserves the setup row for status/reissue and all person/account/history facts. Wider setup-row and backup disposition remains institutional retention work.

The initial form, correction/error response and completion page use translated text and the shared campus button style. The private fragment is removed immediately and retained only in memory for correcting a failed form; submitted passwords are not echoed. The [connected password/session browser checks](student-browser-qualification.md#real-password-setup-and-browser-sessions) exercise actual setup, email sign-in, owner registration/billing, missing CSRF, consumed-link refusal and narrow-screen accessibility. The invitation is fictional and no mail provider is contacted.

If setup finishes and the response is lost, reopen the setup page and choose **Continue to sign in**. The saved password can sign in to the same account without the setup token. The connected test interrupts the success response after the password is saved and verifies one credential change.

## Disabling and restoring sign-in

In **People → person → More → Manage sign-in account**, an authorized administrator can disable or enable another person's sign-in, with a required reason. Staff need `sis:person:manage` and `admin:edit:user`; only a super administrator may change a super account. Administrators cannot disable themselves, and a change cannot remove the final active access administrator. Assign another administrator first. A disabled super account still receives super-account editing protection, but does not count as an active administrator.

Disabling blocks new password sign-ins and rejects existing etSIS sign-in cookies on subsequent requests. Both disabling and enabling rotate the account token, so old cookies and initial-password invitations cannot become valid again. Restoring access retains the current password. For an account still awaiting initial password setup, enable sign-in and issue a new setup link through the existing Account setup screen. Queued invalid notices are cleared without delivery when examined by the bounded worker.

The person, linked student/employment records, roles, academic standing and historical facts remain intact. This is sign-in access control, not academic suspension, withdrawal or an employment decision. Bound direct-Moodle-launch sessions become invalid at their next session check; independent Moodle password or institutional SSO access is not automatically disabled by this control.

Each actual decision appends `UserSignInWasChanged` to the existing User stream in `sis_history_events`, with trusted actor/time, encrypted reason, expected version and actor-bound operation identity. The read model, event, operation receipt and required audit commit together. A stale competing decision fails. Retrying an earlier successful disable after a later enable returns successfully without disabling the account again. Account maintenance loads fresh, bounded history; ordinary password/cookie authorization uses indexed read models without replaying every person's stream. List pages show whether an account is linked; the account editor shows its actual enabled/disabled state.

The shared operation-reference endpoint requires workspace access rather than an unrelated finance-posting duty. Its opaque ID grants no authority; account maintenance still requires both account/person duties above. A real registrar browser without finance-posting access now exercises disable/enable, old-cookie rejection and the original-disable retry after restoration. The same checks confirm that logout ends only its own browser envelope and leaves a separate sign-in valid. These selected local password journeys do not qualify production TLS/proxy handling or external institutional SSO.

The additive `20261114000006_CreateSisUserSignInStatus` migration adds `users.sign_in_enabled`, initially enabled for existing accounts to preserve their prior behavior. It creates no invented access decisions, deletes no records and rewrites no recorded events. The projection remains reconstructible from the original User history plus subsequent access decisions.

## Protected profile history

New profiles retain their creation in the existing `sis_history_events` journal. Names, directory privacy, institutional ID, identity revision and the account relationship belong to the person stream. Credentials and account email retain the established User stream. Coordinated writers commit their projections, both affected streams and required audit together. There is no second authoritative event table.

The person-directory setting is separate from a student's [explicit directory-information request or rescission](student-directory-privacy.md#record-your-online-choice). Its default value and staff profile corrections do not create or remove that election. Actual online choices have their own person-keyed stream in the same protected journal; the staff student notice combines them with existing FERPA-coded records. Rescinding an online choice preserves a separately recorded registrar restriction. Staff handling of externally received requests and full disclosure-context coverage remain unfinished.

Existing recorded User events are unchanged. For an older person without a profile stream, the first accepted edit records an explicit observation of the current profile, with earlier history marked unknown, followed by the actual change. The observation is recorded now; it is not an invented past creation event. Profile edits use a locked current record, expected revision, bounded replay and actor-bound retry identity. A retried older successful edit returns its original outcome without overwriting later changes. Altered projections are rejected rather than silently accepted as new historical facts.

## Reviewing profile changes

Open **People → person → More → Profile history** to review person-profile, ordinary-contact, emergency-contact and education changes without leaving the connected workspace. This is a read-only change summary, not an export of personal values or a general event-store browser. Each entry shows the category, changed field names, recording/effective times and the recorder's current account name. Original account attribution remains in protected history; a missing display name is shown as unavailable rather than guessed. Prior names, addresses, phone numbers, emergency-contact details, private reasons, operation identifiers, credentials and raw event payloads are excluded.

Reviewers need **both** `sis:person:manage` and `sis:audit:read`. Ownership alone grants no history-review access, and a super account still requires a super administrator. Permission and signed-in identity are checked before and after reading. The ordinary owner/staff contact editors keep their existing permissions; access to these summaries grants no editing or credential authority.

Each page must match the selected person, requested offset and retained history boundary. A response for another person or page clears the displayed history. So does loss of either required duty while the drawer is open.

Entries appear newest first in pages of twenty. **Load older changes** retains the review's original upper boundary, even if another staff member edits the person meanwhile. **Refresh history** begins a fresh review. The page loads only when requested, preserves loaded entries if a later page fails, and ignores a delayed response after staff leave the history screen. Recorder names are current labels, not an assertion about an editor's name at the time of the original change.

An explicit observation says that existing details were first recorded when tracking began; it does not assert when those details originally became valid. Profiles with no recorded history stay explicitly unknown. Newly created people show genuine creation evidence. The review does not synthesize earlier events or use current values to reconstruct an invented past.

The review verifies the selected person's protected stream, attribution and current core identity using shared `ProfileHistory` checks. Replay is limited to 2,000 events; summaries and actor-name lookups are bounded to each twenty-entry response. Reading or paging writes no event, receipt, audit row or projection. There is no new schema, event type or parallel event table. Student academic, financial and employment decisions and User credential/sign-in decisions retain their separate domain histories.

## Social Security numbers

Authorized staff can [record or correct an SSN](person-ssns.md) from the person’s More person actions menu. Saved values show only the last four digits. Full replacements require two hidden entries, a reason and explicit review/confirmation; there is no full-number reveal. Independent viewing/correction duties protect the separate private stream in the existing journal.

## Contact changes

The portal personal-information form and **People → Contact information** save preferred name, phone and mailing address through the same Person-domain workflow. The encrypted `sis_portal_contacts` table remains the current read model; its original name does not make these details student-only. A signed-in prospect, student or employee edits their own person contact information in the portal. Staff privileges never override this owner-only portal boundary. The separate staff workspace requires `sis:person:manage` for reads and edits, without requiring or granting password/sign-in-email administration. Only a super administrator can use that staff workflow for a super account.

Contact creation and changes append to the same `person_profile` stream as names, privacy and institutional IDs, in `sis_history_events`. They preserve their own contact revision and the shared person stream order. An exact retry returns successfully without overwriting later values. A different edit against an old revision is rejected. Saving unchanged values writes no event or audit; clearing a field is a real change and retains its previous value in protected history.

Existing contacts are read without adding historical events. Their first actual change records an explicit current observation before the change. It does not assert when the earlier address became valid or invent prior changes. Earlier core person events retain their original payloads and bytes. There is no data conversion or additional event table.

Contact projection, attributed history and required audit commit together under the person lock. Staff mutations also serialize access-role changes before taking that lock, and recheck current person-management authority and super-account protection before returning success. Portal ownership is rechecked after waiting and after writes. Staff and owner edits share contact revisions; one cannot silently overwrite the other. Reads and subsequent writes reject a modified or missing tracked projection. Replay is bounded and performs no email delivery or academic/financial side effects. A write that would cross the replay limit is rejected before commit, so it cannot make the next normal profile read exceed that limit. Lists and searches do not replay every person's contact history.

The staff contact form loads details only when opened. It stays in the person workspace, keeps entered values on a rejected save, supports explicit clearing and preserves phone leading zeros. The current sign-in email/password and security grants use their separate existing controls. Dated address setup and mailing-source selection use the shared workflow below.

If another edit lands before your portal save, choose **Compare saved contact information**. A failed comparison leaves your draft in place. **Keep my edits** preserves fields you changed and takes saved values for the others. **Use saved values** discards the draft. Neither choice saves anything. If dated addresses now control your mailing address, the saved address stays read-only whichever choice you make. The comparison reads contact fields for your own person record, and clears the editor if access cannot be verified.

The connected profile journey verifies a staff edit followed by a stale owner save, an interrupted comparison and a fresh owner save. The newer staff name and the owner's intended phone change coexist under the same person. An unrelated account cannot read the comparison, and neither the comparison nor the contact save changes enrollment, credit or charges.

## Dated addresses

The editor verifies the selected person on each read, including comparisons and refreshes after a save. It clears the editor if the returned address book belongs to another person.

Owners open **Portal → Personal information → Manage addresses**; authorized staff open **People → Contact information → Manage addresses**. One shared editor supports up to ten entries with mailing, home, billing, campus or other purposes. Enter street/postal lines and country, plus optional locality, region and postal code. Postal codes remain text, preserving leading zeros and international formats. Country labels use the installed internationalization support; no address data is sent to a provider.

Each entry has a required **From date** and optional **Through date**. The through date is inclusive. Two entries with the same purpose cannot cover the same day; different purposes may overlap. Past, current and future intervals can coexist in the book. For a move on September 1, end the current mailing entry on August 31 and start its replacement on September 1. The current mailing display changes with the application date (`app.timezone`) without a scheduled mutation or additional event.

Existing freeform mailing text remains editable until a dated mailing entry is deliberately saved. Home/billing/campus entries alone do not replace that text. The address editor shows earlier text and offers an explicit copy into street/postal lines; staff still supply the country and dates. No migration guesses those fields or creates earlier address history.

If a save is refused because the address book changed, **Compare saved addresses** keeps the draft on screen and identifies entries both users changed. You can keep independent edits while taking saved values for conflicting entries, use the saved book, or go back to edit the draft and compare again. An entry removed by someone else is not silently restored, and date and overlap rules are checked when you explicitly save. Neither comparing nor adopting saves anything. Temporary read failures preserve the draft, while loss of access clears the private editor.

Saving the first dated mailing entry makes the address book the mailing source immediately. Include a mailing entry covering today if the earlier address should continue until a future move. That save retires the old freeform mailing field through an attributed contact change, preserves its previous value in protected history, and updates the contact/address projections together. Later phone/name edits do not keep copying that retired address. The contact form shows the applicable mailing address read-only and directs changes to **Manage addresses**. If no mailing entry applies today, it shows an empty mailing address; clearing the book does not revive retired text.

Unsaved preferred-name and phone edits remain in the surrounding contact form when addresses are saved. The form advances its contact revision only if those saved fields still match its baseline. If another editor changed them, a later contact save is rejected rather than silently overwriting that work. Rejected address saves retain entered fields, and native labels, keyboard controls, visible errors, status and narrow-screen layouts are shared by the portal and staff workspace.

Address decisions append `PersonAddressesWereRecorded` to the existing `person_profile` stream in `sis_history_events`. The encrypted `sis_person_addresses` table is a reconstructible current projection bound to the person and revision. Expected versions, actor-bound retries, person/role locks, trusted recording time and required audit commit atomically with any retirement of earlier mailing text. An earlier successful retry leaves subsequent addresses intact. Missing, untracked, altered or swapped address projections are rejected. First-time observations of older profile/contact values say explicitly that earlier history is unknown.

The additive `20261114000007_CreateSisPersonAddresses` migration starts empty and preserves all existing rows and event bytes. Entries use ULIDs and a person-owned projection; student, staff and faculty roles share it. Replay retains the existing 2,000-event limit. Individual field/entry limits and a 55,000-byte encoded list limit keep accepted facts within the protected journal's event ceiling. Removing entries changes the current book and preserves earlier facts under institutional retention rules. Existing issued academic documents and financial postings are not rewritten, and raw address/history values are not ordinary Report Studio sources. Full operational rebuild, retention and address-as-of-recording-date tooling remain separate work.

## Emergency contacts

The editor verifies the selected person before showing any emergency contacts, including when comparing drafts or refreshing after a save.

Owners open **Portal → Personal information → Manage emergency contacts**. Authorized staff open **People → Contact information → Emergency contacts**. Both use the same editor and person-owned list, with up to five contacts in priority order. Each contact has a required name and phone, plus an optional relationship and email. Add, remove, move earlier/later and save in place; rejected saves retain entered values. Saving ordinary contact information in the staff workspace also preserves an open emergency-contact draft.

If the list cannot be opened, **Retry emergency contact read** repeats the same private read. If someone saved a newer list before your save, **Compare saved emergency contacts** shows it in its saved priority order while keeping your draft in the editor. Choose **Keep my draft list** to continue editing your proposed replacement or **Use the saved list** to discard the draft. The editor never merges or reorders the two lists, and neither choice saves a change. A temporary read failure leaves the draft available to retry. Lost access clears the private editor.

These are minimal external contact details. Listing someone does not create a campus person/account, grant guardian access or send a message. Institution members who separately register still follow the normal canonical-person/account workflow. The contact list does not replace verified guardian relationships or legal access rules.

The ordered list and each accepted revision are retained in the existing person stream in `sis_history_events`. Adding, changing, reordering or clearing a list records a fact; an unchanged save writes nothing. Existing person, ordinary-contact and User events keep their original payloads. Old successful retries leave later choices intact, and competing stale edits fail. The new encrypted `sis_person_emergency_contacts` projection is one row per person and contains no independent academic truth. A missing, altered or untracked projection is rejected rather than invented as earlier history. The additive `20261114000005_CreateSisPersonEmergencyContacts` migration begins empty and converts no existing facts.

`PersonProfileAccess` is shared by ordinary/emergency contact workflows: portal ownership remains mandatory, staff need person-management permission, and super records require a super administrator through staff routes. Person locks, trusted actor/time, expected revisions, shared replay limits, encrypted payloads, required audit and atomic rollback remain in force. Lists and general portal overviews do not eagerly load emergency contacts. Raw event streams and emergency contact details are not ordinary Report Studio sources.

## Institutions attended and education corrections

Educational background belongs to the person, including before matriculation. It stays with the same identity if a student later becomes staff or returns for another program. It is self-reported background, separate from accepted transfer awards, GPA calculations, prerequisites and degree progress.

Applicants open **Start your application → Educational background → Institutions attended**. The same editor is available in **My campus → Personal information**. Staff use **People → open person → Educational background**; admissions can also open the list inside an application's existing review without leaving it. Nothing is loaded until the editor is opened, and a new application being edited on the same screen stays intact.

### Supply and maintain background

Add up to twenty institution entries. Each needs a name; school/FICE/CEEB code, attendance dates, field of study, qualification, conferral date and reported GPA are optional. Leave unknown dates blank. An institution may appear more than once for distinct attendance periods. Entries have stable internal keys; a school's readable code is not the person's primary key or a foreign-key identity.

For a reported GPA, supply its original maximum as well. A 7.5 out of 10 remains on that scale; etSIS neither assumes 4.0 nor converts it. Future attendance/award policy is not inferred from missing dates. Dates must be valid and an attendance end or conferral date cannot precede a supplied attendance start. A conferral date needs the name of the qualification awarded.

Cards show the institution name when collapsed. Open a card to edit, move it earlier/later or remove it from the current list, then choose **Save background**. The first entry can be saved without a separate reason; later revisions require **Reason for update**. Saving an unchanged list appends nothing. Removing an entry clears its current display but retains its protected recorded history.

### Review and request changes

Staff need `sis:person:manage` to read or maintain background through the workspace. **Mark reviewed** and **Request changes** additionally require `sis:admissions:manage`. The existing super-account protection still applies. Portal reads and writes remain owner-only even when that owner has staff permissions.

Open **Review entry**, enter a **Message to applicant**, then mark the entry reviewed or request changes. That message is visible to the applicant; use it for a specific correction or next step, not confidential internal commentary. Save any pending detail edits before reviewing. Review always uses the currently loaded revision and stops if another person changes it first.

The applicant sees **Changes requested** and the message in the same institution card. They correct the details, explain the update and save. The changed entry returns to **Not yet reviewed**, while unchanged entries keep their existing reviews. Staff then review the revised entry. Earlier details, feedback and decisions remain in protected history. An old retry cannot restore an earlier request or overwrite later answers.

**Reviewed** means that staff reviewed the supplied background; it does not verify a credential, award credit, satisfy degree requirements or approve an application. Background review does not add a hidden admissions requirement or block existing decisions/registration. Institutions should communicate requested changes through their existing admissions process; this workflow does not yet send automatic email, collect documents or assign a case. Contact/address/emergency and education follow-up uses [Profile update requests](#profile-update-requests). Further profile/application fact corrections remain on the roadmap.

### Recover an interrupted education save or review

The owner and staff editors verify the selected person before showing institutions or feedback. After a save, the editor waits for the acknowledged revision for that same person. A save that changes no facts returns the existing revision. If a read returns an earlier revision, use **Check saved education action** to verify the original receipt and reload the current background. Confirmation and receipt lookup both recheck the protected evidence after their required audits.

If a reply is lost, choose **Check saved education action**. The check verifies the exact submitted details or review, original revision and reason without another save. The editor then loads the current background. **Retry original request** remains available if the outcome cannot be verified. The editor keeps the original submission in memory and locks other edits and reviews while the outcome is uncertain.

Keep the **Education revision** shown after a save. To check an earlier action after closing the editor, open **Institutions attended**, choose **Find my education receipt** and enter that revision. Each accepted change has its own revision. The receipt shows the original action and recording time. It does not return institutions, GPA, private reasons or feedback. The revision alone is insufficient to verify a lost reply during editing, since someone else could have saved a different change first.

The owner, staff and admissions review paths check the original actor and current access. Staff review receipts still require admissions authority. A read verifies the protected person history and current education projection before returning an original receipt. An unchanged submission produces no new revision. Checking an older action does not restore earlier details or review feedback.

A definite validation refusal keeps the draft available for correction. After a revision conflict, **Compare saved educational background** reads the current list without discarding the draft. Keeping independent edits preserves the reason and takes the saved order and review feedback. If the same institution's details changed in both versions, the saved entry takes precedence so attendance dates and GPA scales are never mixed. Entries removed by another editor are not silently restored. Choose the saved list to discard the draft, or go back to edit and compare again. Comparing or adopting does not submit a save or review. A failed read leaves the draft available to retry.

An access refusal clears the affected education form and its navigation guard. Reopen after authority is restored. A delayed save cannot refill a closed drawer or start a new private background read from that closed context. Recovery and drafts remain in page memory, without browser storage.

The [connected education bundle](student-browser-qualification.md#education-correction-review-and-student-entry-bundle) exercises background beside an unfinished application, selective review reset, separate owner reply/staff closure, required offer acceptance, matriculation and registration. Background review alone still grants no admission, transfer award, earned credit or charge. Institution-specific evidence verification, retention and broader application corrections remain separate decisions.

### Protected history and setup

The API uses owner-only `GET`/`POST /portal/api/education/`, staff `GET`/`POST /sis/ui/people/{person}/education/`, and staff `POST /sis/ui/people/{person}/education/review/`. Browser writes require framework CSRF. Detail commands contain `entries`, `version` and `reason`; review commands contain `entry_key`, `review_status`, `version` and `reason`. Review fields are server-managed and cannot be submitted as ordinary detail fields. Staff authority and the actor are checked again after the person lock and before completion.

Migration **20261117000001** adds `sis_person_education`, an encrypted, versioned, one-row-per-person projection with ULID keys. New attributed `PersonEducationWasRecorded` events share the existing person-profile stream and authoritative `sis_history_events` journal. Profile observation, education events, receipts, projection and audit commit together. Existing events are untouched, and no earlier education history is fabricated. A missing or altered projection stops the read/write; it is not silently accepted or repaired. The shared profile-history screen reports value-free education change summaries under its existing audit permission.

The projection can be reconstructed from recorded education events, subject to the existing bounded replay and institution-owned key/backup/retention requirements. This does not add general operational rebuild or erasure tooling. Names, dates, GPA and feedback stay encrypted in the projection and journal, are redacted from debugging and are not new Report Studio fields or browser-storage values. All five framework SQL dialects compile the additive schema; SQLite fixtures and the configured MariaDB installation are exercised directly.

## Profile update requests

Staff open **People → Contact information → Profile update requests**. Choose **Request a profile update**, select **Contact information**, **Dated addresses**, **Emergency contacts**, **Educational background**, **Profile photo** or **Recorded identity**, and enter instructions visible to the account owner. Each person can have one active request per area. Requests stay attached to the canonical person through their applicant, student or employment capabilities; a prospect does not need a student record to respond. Actual educational-background corrections and their separate per-institution review continue through the education editor above; a request records follow-up only.

Signed-in applicants can open **Contact information requests**, **Address update requests** or **Emergency contact requests** on the application page. Open the requested editor, save any changes, then send a separate reply. The application stays open and unsent. If a save response is interrupted, check the original change before starting another edit. Opening a request does not load the student dashboard.

The portal sends the person associated with the open page as a check against the signed-in account. Contact, address and emergency-contact saves require `person_id`. The server rejects a mismatch even when the account has staff permissions. The `X-Profile-Person` header on reads and follow-up requests provides the same check. Neither value grants access to another person.

Owners open **Portal → Personal information → Requested updates**. **Open contact information**, **Open dated addresses**, **Open emergency contacts**, [**Open profile photo**](profile-photos.md#respond-to-a-photo-request) or **Open educational background** takes them to the existing editor. They save actual changes there, then enter **Update for staff** and choose **Send update for review**. They may instead explain why the current details are already correct. Sending this response does not itself change profile values or claim an edit occurred. The panel shows **Ready for staff review** until staff resolve it.

Staff review the current details, choose **Close after reviewing details** or **Cancel this request**, and provide a resolution note. All instructions, owner replies and resolution notes are visible to the owner; confidential internal commentary belongs elsewhere. Staff may close an open request without an owner response when the issue is already resolved, with an explicit note. Closing records follow-up, not verification of identity, educational credentials or academic eligibility. Further corrections use a new request after the earlier one is closed/cancelled. No request creates an admissions requirement, hold, financial charge or access grant.

If a request closes in another tab or the current list has no editor for your unsent reply, check **Unsent profile request drafts**. Compare the reference with the active or finished request. A replacement request starts with a blank reply. **Discard unsent draft** asks for confirmation and clears only that message in this tab. Returning to a still-editable request restores the draft.

**Refresh requests** preserves unfinished replies and the staff request draft. Stale changes retain the entered message for deliberate refresh/review. Accepted original retries return their earlier result after later progress without reopening, overwriting or cancelling a replacement request. Contact drafts survive request actions; opening the existing address editor retains its existing contact-revision coordination. **Finished requests** shows earlier instructions, responses and resolution notes ten at a time. Use **Older requests** and **Newer requests** to move between pages. Refresh checks the current page. After a failed read, choose the same direction to retry from the last verified page. Refreshing the list does not submit a form automatically. New or changed requests appear on the personal-information page; this workflow does not deliver email, push or SMS notices.

Each page is checked against the selected person, owner or staff view, topic, request status and cursor. If those checks fail, the page clears private details. If the account link changes while staff are drafting a closure, the note stays available for review. Staff must explicitly choose cancellation before submitting it.

### Recover an interrupted profile update

Contact information, dated addresses and emergency contacts retain the exact submitted instruction through both saving and reloading the current record. If a response is lost or unavailable, the editor locks its fields, additions, removals and ordering controls and offers **Retry original request**. Use **Check saved change** first. It verifies the original submission and reloads the current record, including any later corrections. If the check cannot confirm a save, the original instruction stays locked for another check or an exact retry. Drafts and recovery instructions stay in current-page memory, without local or session storage.

Profile request creation, owner replies and staff resolution each have an original receipt. While the outcome is uncertain, request fields, paging and list changes stay locked. Use **Check saved profile request action** to verify the exact submission without sending it again. If the save succeeded and only the list failed to reload, this check refreshes the list without another write. If a change was refused, refresh and review the current request before editing your retained draft.

For a stale contact, address or emergency contact edit, reload the current personal information page or reopen the staff editor before saving against newer facts.

Saving dated mailing information preserves an unsaved phone/preferred-name draft in the separate contact form and makes the derived mailing text read-only. Contact-version coordination still checks the earlier baseline: it cannot silently incorporate an intervening staff contact change. Returning from a request to an already open address/emergency editor focuses its existing draft without adding an entry. Access denial clears the affected private form/request details; delayed replies cannot repopulate a closed drawer. Restored staff authority requires reopening or refreshing the affected work.

Follow-up messages and closure remain working records, separate from actual protected profile changes. These actions do not change sign-in email, roles, the canonical Person or Student, registration, academic credit or account charges. See the [connected profile qualification](student-browser-qualification.md#profile-follow-up-and-canonical-contact-bundle) for the actual owner/staff continuation, stale-write and original-receipt checks. Identity and education editors retain their separate contracts below and above.

### Check a saved contact change

Contact details, dated addresses and emergency contacts each verify the selected revision after the required audit. If protected evidence changes during a save, the save rolls back. If evidence changes while checking an earlier receipt, the lookup refuses it and the later saved revision is preserved.

Keep the revision number and editor name together. After leaving the page, reopen **Contact information**, **Address book** or **Emergency contacts** for the same person. Expand **Find my saved change**, enter the revision and press Enter. The result shows the original save time. It leaves unsaved work in place and omits the earlier private details.

Each editor counts revisions independently. Only the original signer with current access can verify a change. A revision can exist without a matching receipt, for example when dated addresses automatically replace the old mailing text. Saving unchanged details creates no new revision. A missing receipt alone cannot establish that a save failed.

### Find a profile request receipt

The direct confirmation and recovered receipt identify the same person, owner or staff view, profile area, action, request, status and version. A mismatch clears the panel and its drafts without showing success or sending a second write. An empty receipt lookup keeps the uncertain action available for verification. The service adds the authorized context on read and leaves stored receipts intact.

Keep the **Profile request reference** on the request or confirmation. After leaving the page, open **Find my profile request receipts** in the same profile request panel. Enter the reference to see your original dates and actions alongside the current status of that exact request. Use **Finished requests** for the full current outcome.

The owner sees only their own response. Authorized staff see only the instructions and outcomes that they personally recorded. An education or identity panel checks only its own area. A replacement account cannot recover a former owner's reply. A staff cancellation of a request tied to an earlier account remains verifiable by the staff member who cancelled it.

The private POST endpoints `/portal/api/profile-update-requests/receipts/` and `/sis/ui/people/{id}/update-requests/receipts/` use the existing protected working record. They return no private messages, actor identifiers or intent hashes. An unavailable receipt does not prove that a write failed.

### Identity correction follow-up

Open **People → Contact information → Profile update requests**, choose **Recorded identity**, and send specific owner-visible instructions. Admissions staff with person-management authority can also open **an application → Identity correction requests**. This is an on-demand identity-only list; it does not require or change the admission decision, and a prospect does not need a student record.

The owner can use **My campus → Personal information → Requested updates**, or open **Start your application → Identity correction requests** beside a new application draft. Choose **Review recorded identity** to see the current given name, family name and institutional ID. The panel verifies the canonical profile and contains no account email, password, roles, internal person/account IDs or raw history. **Close identity review** returns focus to the request. Enter **Update for staff**, then **Send update for review**. A reply can request a spelling correction or explain why the current information is correct; it does not change identity details or submit/change an application. Existing self-service contact/preferred-name editors remain separate.

Authorized staff inspect the current identity and reply in the same request. **Edit person names** opens the existing canonical name editor inline. Enter **Reason for profile correction** (1–1,000 characters) and save a verified correction with **Save person names**, or use **Back to identity review** to discard the name draft. Required fields, current revision, account/super-user safeguards, atomic person/account updates and protected profile/account history use the existing write path. The directory privacy choice is preserved. Institutional ID corrections continue through the existing identifier workflow; this follow-up adds no identifier or credential write. Saved names reload in the current identity panel. The reason is retained with the encrypted person and linked-account events, bound to the exact correction intent; it is excluded from ordinary owner responses and the value-free profile-history summary. Earlier events keep their original reason context, including unknown earlier reasons. Earlier academic events and issued documents retain their histories.

The same required reason applies to **People → Edit person profile**, including directory-privacy corrections. `POST /sis/ui/people/{id}/profile/` now requires `reason` alongside the existing names/privacy/revision fields. Missing, empty, malformed or over-limit reasons are rejected before a change. Confirmation rechecks person-management authority, saved facts and the profile history position after the required audit; person/account/history/audit changes roll back together on failure. Exact accepted retries keep their original result after later changes, while changing the submitted reason creates a different intent and cannot reuse an earlier accepted revision. This updates the current alpha contract without a second profile model or a historical event rewrite.

Name edits and request resolution are separate actions. Review the saved/current details, then choose **Close after reviewing details** or **Cancel this request** and save an owner-visible resolution note. An unchanged record can be closed with an explanation. Closure records follow-up, not legal identity verification or admission/academic approval. Saved identity changes do not automatically close the request. Replies, contact fields and application answers stay in place during identity review/editing. A rejected save retains the name draft; stale source revisions are rejected by the canonical editor. Save or discard an unfinished name edit before refreshing/closing its identity review, switching request lists or resolving a request. Closing the name editor deliberately discards only that name draft.

Before displaying the recorded identity, the panel matches the person and the owner or staff channel against the open follow-up. The private response includes those two fields alongside the three displayed values. They are checked again when staff save a correction. A response from another person or channel clears the review and drafts without confirming a save or resolving the request.

Identity reads use the existing person-management and owner boundaries, including canonical-account routing, super-record protection, protected-profile verification, required audit and a final actor/source check. The private endpoints are `GET /portal/api/profile-update-requests/identity/` and `GET /sis/ui/people/{id}/update-requests/identity/`. The owner endpoint cannot select another person through a query or staff permission. Names/identifiers render as text; failed reads can retry locally. Access denial clears private request/identity/name fields and drafts, and detached or superseded responses cannot restore them. The interface uses shared translated semantic labels, keyboard controls and Bootstrap styling without private browser storage.

The existing encrypted working-request model now allows the `identity` area, retaining its one-active-request-per-person/area limit and original retry rules. No migration or earlier-request conversion is needed. Replies and outcomes create no profile facts. Actual corrections use the existing single journal and account/profile projections; no second person, new academic fact, report, notification delivery or access grant is introduced. Other application/profile facts and institution-specific identity matching/evidence requirements remain roadmap work.

### Recover an interrupted identity correction

Both **Edit person names** and **Edit person profile** retain the original names, directory setting, profile revision and correction reason while saving and reading the current identity. If either response is lost, keep the **Revision to check** and use **Check saved change**. A match reloads current details without sending the correction again. An inconclusive check keeps the draft locked and leaves **Retry original request** available. Review the current identity before resolving any separate follow-up request.

After leaving the page, reopen the same person's editor. Expand **Find my saved change** and enter the saved **Person profile revision**. Verification requires the original editor's sign-in and current authority over both the person and linked account. It returns the time and revision without displaying historical names, reasons or directory choices. A later correction leaves the earlier receipt intact. Other profile activity can advance the revision without creating a staff correction receipt.

A definite validation or stale-revision refusal keeps the name/reason draft available. **Back to identity review** explicitly discards that name draft and reloads current identity; **Edit person names** then opens a fresh profile revision. No automatic rebase occurs. A denied profile write or subsequent identity read clears the whole private follow-up and its drafts. Late profile reads and saves cannot refill a closed drawer or begin another identity read there. Drafts and retry instructions stay in page memory.

Actual canonical name changes require both `sis:person:manage` and the linked account's update authority (`admin:edit:user` for another account, `admin:profile` for the signed-in owner's account), plus existing super-account safeguards. A working request never grants those duties. Person and User name histories change atomically; sign-in email, username and enabled state retain their existing values. Owner replies and staff closure do not apply names or verify legal identity.

An earlier prepared transcript retains its original names and PDF/HTML bytes. A name correction invalidates an unfinished preparation against the earlier identity, while a fresh review/preparation uses current names. An accepted earlier preparation remains exactly retryable. See the [connected identity and retained-transcript bundle](student-browser-qualification.md#identity-follow-up-and-retained-transcript-bundle) for actual registration, independent duty revocation, stale drafts, old-receipt preservation and artifact checks. Wider institutional identity/evidence matching, retention and independent recovery/acceptance remain open.

### Education follow-up beside an application

Staff can also open **People → Educational background** or the education panel inside an application review. **Education update requests** opens a bounded education-only list on demand. **Request an education update** opens the existing request composer with **Educational background** selected; staff enter owner-visible instructions and explicitly send the request. Save or clear education/review feedback before starting the request. A saved **Changes requested** education review and a follow-up request remain separate actions; neither automatically sends the other. One active education request covers the person's background list, so identify the institution and desired correction in the instructions.

Applicants use **Portal → Applications → Educational background → Education update requests** to read and reply beside their unfinished application. The same requests remain available under **Personal information → Requested updates**. **Open educational background** opens or focuses the existing editor without reloading an already open draft. Save the actual corrected background first, then reply to staff. Editing education does not submit a reply; replying does not save education or submit the application. Refreshing requests preserves unsent replies and instructions. Staff can review the corrected entries separately, then close or cancel the follow-up with an owner-visible note. Closing the request does not mark an entry reviewed, verify credentials, approve admission or award credit.

The education-only lists apply an allowlisted `area=education` filter before the existing ten-row owner/staff and cursor limit. Finished requests use the same filter and paging. Unknown areas are rejected; an area never grants person access or bypasses the pinned owner account. Private request details and unsent request drafts are cleared after an access-denied refresh/write; delayed replies cannot restore cleared details. Earlier profile requests and their accepted receipts remain unchanged. The new area reuses existing encrypted request storage and existing person education events, with no migration, report, automatic message or invented academic fact.

### Ask the office to correct a record

Some facts cannot be changed in the owner's own editors: the recorded given and family names, the institutional ID, and a profile photo the institution manages. An applicant, student or employee can ask the office to review them. Open **My campus → Personal information → Requested updates**, or **Start your application → Identity correction requests** or **Profile photo requests**, and choose **Ask the office to correct a record**. Choose **Recorded identity** or **Profile photo**, describe the correction in up to 1,000 characters and choose **Send correction request**. Contact information, dated addresses, emergency contacts and educational background are edited directly in their own editors, so they do not offer this request.

To move sign-in to a different email address, choose **Sign-in email address**, enter the **New sign-in email address** and say why in the message. The address is checked for format and normalized as sign-in compares it (case and surrounding spaces). Your current sign-in address is refused; any other well-formed address is accepted the same way, so the request never tells a signed-in account whether another account already uses an address. The request shows **Requested sign-in email** with the address you entered. It does not change your sign-in email or verify the new address.

The request appears as **Ready for staff review** with **Your request** and its reference. Sending it changes no name, identifier, photo, application or sign-in access. Each area can have one open request at a time, whether staff or the owner raised it: if one is already open, the page says so and keeps the unsent text. Refresh requests to see the office's reply under **Finished requests** once staff close or cancel it.

Staff with `sis:person:manage` open **People → Profile requests to review**. The list shows people who replied to a staff request or asked for a correction, newest first, ten at a time: the person's name, institutional ID, the area, who started it and when it became ready. It contains no request wording and leaves out people the reader may not manage, such as super administrators for other staff. **Open profile requests** opens the person's contact information with the request panel, where the owner's request reads **Request from the person**. Staff review the current details, use **Edit person names** or the photo editor where a correction is verified, then choose **Close after reviewing details** or **Cancel this request** with an owner-visible note. The correction itself keeps its required reason and protected history; closing the request records follow-up only.

A sign-in email request shows the **Requested sign-in email**, a warning to confirm the request with the person through contact details already on file, and, when another sign-in account already uses that address in any letter case, that it cannot be used until that account is resolved. A request sent from a signed-in session does not prove who sent it: someone using another person's open session could ask to move the account to their own address. **Open sign-in account** opens the existing account editor, where **Change sign-in email** makes the change with its own authority checks and history. That editor now refuses an address another account already uses, compared without letter case as sign-in compares it, before anything is recorded. After a change, the new address is unverified until the owner verifies it, and Next steps asks for that when the institution requires a verified email. When live mail is enabled, the current address is told that a change was requested, and both addresses are told when it is made; see [Account security notices](#account-security-notices).

### Request authority and private storage

Staff need the existing `sis:person:manage` duty and the existing super-account safeguards. Owners can see/respond only through their linked account; staff permissions do not select someone else through owner endpoints. Requests pin the original owner account, and instructions are not transferred to a replacement account link. Staff can cancel an obsolete request before creating another. Account changes, profile facts and their actual event histories retain their separate authorization and meaning.

Migration `20261120000019_CreateSisProfileUpdateRequests` adds one ULID-keyed working-request table. Instructions, responses, outcome notes, actors, UTC times and at most three accepted action receipts are protected in one encrypted envelope; indexed metadata is checked against that envelope. Messages are limited to 1,000 Unicode characters and envelopes to 32 KiB. Explicit UTC parsing preserves times across the server's daylight-saving gaps. One person lock serializes mutations, with staff role locks acquired first, current authority rechecks, expected request versions and required metadata audit in the same transaction. Read pages also require private access evidence. Actual profile edits remain in the existing person stream in `sis_history_events`; requests do not append invented observations or duplicate profile values into another authoritative journal.

Owner routes are `GET /portal/api/profile-update-requests/`, `POST /portal/api/profile-update-requests/` (an owner's own request: `request_id`, `area` of `identity`, `photo` or `email`, `message`, and `requested_email` for `email`) and `POST /portal/api/profile-update-requests/{requestId}/respond/`. The staff review worklist is `GET /sis/ui/profile-review-requests/` with an optional `before` reference; it returns routing details only and records a `person.profile_review_queue_read` audit. Owner requests record `person.profile_update_asked`. Requests saved before owners could raise them restore as staff-raised, and requests saved before sign-in email requests restore without a proposed address. The proposed address is sealed in the same encrypted envelope as the message; it never appears in indexed columns, audit entries or the worklist, and only the owner and staff who may manage the person read it. Staff listings add `requested_email_in_use`; owner listings never include it. Migration `20261226000001_AddSisProfileRequestReviewIndex` adds a portable `status`/`id` index for the worklist and changes no rows. Staff routes are `GET`/`POST /sis/ui/people/{person}/update-requests/` and `POST /sis/ui/people/{person}/update-requests/{requestId}/resolve/`. Paging uses `finished` and optional `after`; responses omit account/actor identities and retry internals. Browser mutations retain framework CSRF, responses are private/no-store and debug collectors are suppressed. Plain-text DOM rendering preserves literal markup; private drafts remain in current-page memory. Request content is excluded from ordinary reporting and queued jobs. Retention/disposition still requires institutional policy; migration rollback refuses to discard these records.

Verification passed **50 PHP tests / 305 assertions** and **8 browser checks**, including actual route/provider/CSRF tests, owner/staff/super boundaries, prospect access, stale/accepted retries, duplicate active requests, audit/permission rollback, encrypted metadata/ciphertext failures, ten-row paging, maximum Unicode messages, UTC daylight-saving handling, accessible narrow-screen flows and preservation of existing address/contact drafts. The migration compiles across all five framework SQL dialects. Native MariaDB applied it in under one second with no profile/event conversion: all ten inspected event/support/profile/audit checksums remained unchanged, the new request table was empty and the journal retained its twenty events.

## Account security notices

When the institution enables live mail, the system emails the account in these cases:

| What happened | Who is told |
|---|---|
| The owner asks the office to move their sign-in to a new email address | The current sign-in address. The message says nothing has changed yet and shows the requested address masked, for example `m…@example.edu`. |
| A sign-in email is changed, by staff or in the account's own profile | The old address, with the new address masked, and the new address, saying it now signs in to a campus account. |
| A password is changed, by the owner or by staff | The account's sign-in address. |
| The account signs in from a browser it has not used before (see [New-browser sign-ins](#new-browser-sign-ins)) | The account's sign-in address, with the browser and system family, such as "Firefox on Windows", and the time in the campus time zone, named in full. |
| Staff turn the account's sign-in off or back on | The account's sign-in address. A notice is sent when sign-in is turned off too: the owner still owns the mailbox and should know why they can no longer sign in. |
| Staff add or remove a Google or Microsoft sign-in link, including the link a [reviewed ownership correction](institutional-sign-in.md#correct-a-wrong-person-reservation) removes from the wrong account | The sign-in address of the account that gained or lost the link. It names only the provider, never the provider account. |

The last three rows are on by default; an administrator can turn each group off in [Institution settings](campus-portal.md#security-notices). Email and password notices are always sent while live mail is on. A staff password reset is the existing **Change password** action in the account editor, reported as a password change; there is no separate reset action.

Each message tells the reader to contact the campus office using contact details they already trust if they did not expect it, and links only to the portal home page. When the institution has [saved its name](campus-portal.md#name-the-institution), the subject and body use it instead, for example "Your Fictional Harbor College password was changed" and "contact Fictional Harbor College". Messages are written when they are sent, so a notice still waiting uses the current name. It carries no request reference, link that grants access, password or full new address. These are security notices, not campus updates, so they do not depend on the person's campus-update email preference.

Completing a staff-issued first-password setup is not reported: it sets a password rather than changing one. Changes made while live mail was off, and changes from before this feature, are never reported later.

**Delivery.** A notice is staged in the same database transaction as the change it reports, at most once per change, so a refused or rolled-back change sends nothing and an accepted change is never held up by mail. The staged row holds only an encrypted recipient binding; the message is written when it is sent. The scheduler runs `sis:accounts:security-notices --apply --limit=10` every minute while live mail is enabled:

```
php codex sis:accounts:security-notices --apply --limit=10
```

It sends at most twenty notices a run, removes each one once sent and reports only counts. If mail is not ready, nothing is claimed and staged notices wait. If a handoff begins but cannot be confirmed, the notice is kept as uncertain with the time and what happened (the mail service did not confirm the handoff, or sending stopped before it finished). The worker never sends it again on its own, because the original may have arrived; an operator can review it instead. Any notice still staged after thirty days is discarded, whatever its state, including uncertain notices nobody reviewed. The command is paused during maintenance like the other mail workers.

### Review uncertain notices

Administrators with the `admin:security-notices:review` duty open **Uncertain security notices** in the workspace. The system administrator role has it; see [authorization](authorization.md). The list shows 25 notices a page, oldest staged first. Each shows:

- the kind of notice, such as **Password changed**
- the account owner's name
- the address it was written for, masked, for example `a…@example.edu`, and whether that is still the sign-in email
- when it was staged, when delivery became uncertain and what happened
- how many times it was resent, and when it will be discarded

The message itself, the full address and any mail service response are never shown or kept. Reading the list records nothing.

Choose **Resend** or **Dismiss**, give a reason and choose **Review**. The review checks the notice as it is now, then **Confirm resend** or **Confirm dismissal** applies it:

- **Resend** queues the same sealed notice for the next scheduled run; the page never sends mail itself. The original may already have arrived, so the owner could receive it twice. It goes to the address it was written for, even if the sign-in email changed since; the screen says so. A notice that comes back uncertain returns to the list with its count. After three resends it can only be dismissed.
- **Dismiss** removes the notice. It is final.

A notice that cannot be read (its sealed binding no longer matches) can only be dismissed. If the notice changed, was sent or was discarded since the review, the decision is refused and the list refreshes. Reviews expire after twenty minutes and belong to the operator who made them.

If the reply to a confirmation is lost, choose **Retry original request**. It sends the identical decision, which is applied at most once; the same reference cannot be reused for a different decision. Each decision is audited with the operator, and its reason is kept encrypted with the decision for one year, then discarded by the same scheduled command. Owners never see the reason.

### New-browser sign-ins

Every sign-in, by password or through Google or Microsoft, passes through the portal's sign-in landing. There the browser presents its own random token in a `__Host-ETSIS_BROWSER` cookie (Secure, HttpOnly, SameSite=Lax, path `/`, refreshed for 180 days at each sign-in); a browser without one is given a new token. The token is not a session and grants nothing. The server stores only a keyed hash of the token and the account, with when it was first and last seen. It stores no token, IP address, location or user agent; the browser and system family named in a notice is read from the request once and kept only inside the sealed notice.

- The account's first remembered sign-in, whether right after account setup or the first after this feature arrived, is learned without a notice, because there is nothing to compare it with.
- A browser is reported once. Signing in again from it sends nothing.
- A browser unused for 180 days is forgotten and reported again the next time. The notice worker also removes forgotten browsers in bounded batches.
- At most twenty browsers are remembered per account; the least recently used is forgotten first.
- Because the hash includes the account, a token copied to another account is new there.
- Clearing cookies or using a private window makes a browser new.
- Recognition never blocks a sign-in. If it fails, including when the application key is missing, the person is signed in without a notice or a new cookie. Sign-ins made to reach the workspace during maintenance skip the landing and are not checked.

The message says "If this was you, no action is needed. If it was not, sign in and change your password, then contact the campus office", and links only to the portal home page. It carries no token or link that grants access.

## Operator profile integrity check

Trusted deployment operators can use `php codex sis:history:verify --person='<sis_persons.id>' --events=500 --json` to compare current identity/privacy/identifier facts, linked account names, contact details, dated addresses, emergency contacts and education with one bounded protected profile replay. The result names components and counts without printing personal values. Earlier untracked profiles and contact facts remain explicit history gaps; the check writes no observation, audit, repair or credential change. Read the [operator limits, outcomes and scope](event-history-foundation.md#selected-person-profile-verification) before using the result. Profile rebuilding, independent checkpoints and retention/disposition remain separate work.

## Employment and time review

Employment retains the same parent person and sign-in account. See the consolidated [Human resources guide](human-resources.md) for job/pay-grade setup, protected employment changes, historical review and weekly time review. Library edits do not rewrite employee or academic facts.

This foundation covers current person creation, names, privacy, identifiers, personal contacts, account writers and employment title/active-status changes. Further role-specific decisions and complete operational projection rebuild/retention tooling remain on the roadmap. Existing academic and financial histories keep their own domain boundaries and exact historical snapshots.

### Staff support observations

**More → Check profile history** connects the existing selected profile verifier to the [shared support panel](event-history-foundation.md#contextual-staff-history-checks). It requires independent history-check and audit duties plus person-management authority, preserves super-account safeguards and runs only on deliberate request with a fixed allowance. Results contain statuses/components/counts and a minimal attributed support reference; profile values and credentials remain hidden. Receipt history follows current canonical routing. This does not replace the detailed profile-change screen, repair data, create accounts or certify a complete archive.

## Import new people

Use **Import data → Import people** for create-only CSV intake. [The import guide](catalog-imports.md#import-people) explains mapping, required email uniqueness, server processing, progress and completion notifications. Both import and person-management permission are required. Every accepted row uses the ordinary protected canonical person/account creation path and awaits private password setup. The import never merges an existing person, creates a second person on a role change, imports historical academic facts or assigns student/employment capabilities.


## Notification preferences

Use **People → person → More → Notification preferences** to manage that person's optional sound, sound choice and keep-visible setting; **Back to record** returns to the person. An authorized person manager may edit another person's choices without changing their own runtime preferences. Students use **Personal information → Notification preferences** in the portal. Both editors save the same person-owned server record; previewing a sound saves nothing. See [the preference and privacy guide](workspace-notifications.md#sound-and-display-preferences). The header bell contains notices, record links and deletion controls.

## Portal-only account roles

Ordinary users, students and parents use the portal. They cannot open administrative workspace pages or workspace APIs, including the backend profile screen; owner profile and account settings remain in the portal. Email/password Login lands these accounts in the portal, and the staff workspace link is absent. The internal username is still generated by the system during prospect Apply.

A person who also works or teaches at the institution keeps the same canonical person/account. A separately authorized staff/faculty or institutional workspace role supplies that access. A student, parent, employee or instructor capability alone does not grant office permissions. See [workspace audience enforcement](authorization.md#workspace-and-portal-audiences).
