# Campus portal

[Full-page publishing and website menus](website-publishing-and-menus.md) now connect the Vihzhuo designer to reviewed approval/scheduling, public revision checks and a professional nested navigation builder. News retains its separate existing content workflow. Website authors use `vihzhuo:manage`; full-page/menu publishing additionally uses `sis:portal:publish`.

The portal uses Bootstrap 5, local assets, and Vihzhuo native PHP blocks. It reads the existing academic and event-sourced financial services. No demonstration students, balances, or news are installed in the institution database.

Signed-in pages share the [notification bell, recent action feedback and optional sound choices](workspace-notifications.md#student-and-applicant-portal) with the staff workspace. Choose **Message**, **Warm success**, **Bird**, **Piano** or **Short tone** and test it; sound defaults off. Display and sound preferences are saved with the canonical person on the server and follow that person's sign-in between browsers. Open the person drawer or **Personal information → Notification preferences** to change them. Temporary action feedback clears when leaving or reloading the page; saved personal notices and shared announcements use their own read and deletion rules.

The same bell includes [Campus announcements](campus-announcements.md): explicitly approved campus news, its publication window and per-account read state. Opening an announcement automatically marks only the displayed revision read; there is no separate read-button step. **Back to notifications** returns to the originating list page. Revised and reapproved wording can appear unread again. Reading remains separate from formal policy acknowledgement, and deleting a personal announcement notice leaves the shared news intact.

## Public campus events

See the consolidated [public campus event workflow](public-campus-events.md) for publishing, the calendar, Vihzhuo blocks, permissions and cancellation behavior.

## Routes and setup

- `/portal/` — public welcome page; `/` uses this as its fallback when Vihzhuo has no matching homepage.
- `/portal/courses/` — public course sections, term filters, keyword search, seats, credits, and section fees. Human codes such as `26/FA` and `MATH.101` remain display/search values; record links use ULIDs.
- `/portal/news/` — explicitly public, published news, with individual article pages and older-news navigation.
- `/portal/events/` — explicitly published public campus events, with institution-timezone week/month views, day selection, search and daily pages. Forms and links work without JavaScript; AJAX enhances the same server-rendered calendar.
- `/portal/apply/` — program selection, paged program search, entry term and review before submission. Signed-in applicants can reopen their own submitted answers on demand, including staff-assisted applications, without losing a new application being edited. Existing application forms and conditional rules are reused.
- `/portal/student/` — signed-in overview, applications, personal information, grades/status, degree progress, registration, transcripts, accounts, and campus updates.
- `/login/` and `/register/` — matching campus account screens, retaining configured authentication and CSRF protection. An allowlisted application continuation returns applicants to the application page. Without a continuation, staff land in the staff workspace and students and prospects land in My campus.

Apply the new `20261107000000_CreateCampusPortalTables.php` migration through the existing migration workflow before opening the portal. It adds audiences, encrypted contact information, transcript requests, and checkout checkpoints. It also adds the protected `sis:transcript:manage` permission. No live migration is run by the tests or by rendering a page.

Set `PORTAL_THEME` in the environment; Campus Harbor is the default. Administrators name the institution on screen (see [Name the institution](#name-the-institution)); until a name is saved, an explicit `PORTAL_NAME` is used instead. Keep the existing application encryption key: contacts, transcript recipients, application answers, and payment checkpoints depend on it. Personal information belongs to the canonical person record; sign-in credentials remain attached through its owner account. Assigned institutional IDs continue to resolve from the person identity table.

## Name the institution

Open **Institution settings** in the staff workspace (under Tools) to set the name students and staff know, on one line and up to 120 characters. It requires the protected `admin:institution:configure` duty, which the system `admin` role and super administrators hold; see [Authorization](authorization.md). Saving records who changed it and when in the audit trail, sends no message, and refuses a save made against an older version.

The saved name appears in:

- the campus portal header and page titles, in place of `PORTAL_NAME`;
- [account security notices](person-identity-and-accounts.md#account-security-notices) and campus update emails, for example "your Fictional Harbor College account";
- [account setup invitations](person-identity-and-accounts.md#initial-password-setup), for example "Set up your Fictional Harbor College password".

Leave the field empty to clear it. Until a name is saved, an explicitly configured `PORTAL_NAME` stands in, except the product default `etsis`; with neither, emails keep general wording such as "your campus account" and the portal shows `PORTAL_NAME` as before. The name is plain text: line breaks, tabs and other control or invisible formatting characters are refused, and pages escape it.

Documents already issued, such as transcripts, receipts and saved reviews, keep what they were issued with. The staff workspace keeps its product title.

### Security notices

The same screen chooses which optional [account security notices](person-identity-and-accounts.md#account-security-notices) are sent while live mail is on. Both are on by default:

- **Tell owners about sign-ins from a new browser**: see [New-browser sign-ins](person-identity-and-accounts.md#new-browser-sign-ins).
- **Tell owners when staff change how they can sign in**: staff turning sign-in off or on, and adding or removing Google or Microsoft sign-in links.

Choose **Save security notices**. It needs the same `admin:institution:configure` duty as the name, because both decide what the institution tells account owners. The save is audited as `institution.security_notices_updated` and refused against an older version. Turning a switch off stops new notices of that kind; notices already staged are still sent. Email and password change notices cannot be turned off here.

### Moodle privacy

The same screen has **Hide contact details of people with a directory restriction**, which is on by default. When it is on, people with a current [directory restriction](student-directory-privacy.md#disclosure-outside-the-office) still appear by name in their own Moodle courses. Their email is hidden from other participants, and their phone numbers and profile picture are removed from their Moodle account. The Moodle background step applies this, usually within an hour; see [contact privacy](optional-moodle-integration.md#contact-privacy-for-directory-restricted-people) for setup. Choose **Save Moodle privacy**. It needs the same `admin:institution:configure` duty, is audited as `institution.moodle_privacy_updated` and is refused against an older version. Turning it off stops new changes in Moodle but restores nothing already removed.

### Enrollment verification letter switch

The same screen has **Let students print enrollment verification letters**, which is on by default, and an optional **Note printed on each letter**. The note is one paragraph of plain text up to 500 characters, for example how an insurer or landlord can confirm a letter with the registrar; line breaks become spaces. Choose **Save enrollment verification**. It needs the same `admin:institution:configure` duty, is audited as `institution.enrollment_verification_updated` and is refused against an older version. When letters are off, students are told to contact the registrar instead. See [Enrollment verification letters](#enrollment-verification-letters) for what a letter says.

## Find the right application program

Open **Search all academic programs** to look up a program by code or title. Choose **Show more programs** to continue through a long list. If the page fails or repeats a program, **Retry program search** uses the same query and page. Editing the search cancels that retry. The selected program, entry term and unsent answers stay in place while searching. Changing the selected intake with unfinished answers requires confirmation.

## Continue from the public course catalog

Choose **View registration options** to open the selected section and term. If sign-in is needed, password login and institutional sign-in carry the public selection through the portal landing page. A credential retry retains the selection. The portal accepts only canonical section, course and term identifiers for this route. It ignores outside return addresses and private enrollment or student references. Registration checks access, availability, eligibility and fees for the signed-in student before confirmation.

When the initial term list reaches 100 records, open **Search all academic terms** in the application, catalog or registration screen. Enter part of a term code and choose **Find terms**. Each page contains up to 20 matches. Choose a result to update the term picker, then submit the form separately. An interrupted page leaves the current selection in place. Searching and selecting a term leave enrollment and billing unchanged.

## Private student workspace reads

Each workspace starts with the records it uses. The server derives the person from the signed-in account and checks that the account and person still match before returning the result. An optional `X-Profile-Person` header binds a refresh to the original person. It cannot grant access.

| Workspace | GET endpoint | Initial data |
| --- | --- | --- |
| Home | `/portal/api/me/` | Institutional identity, student references and preferred name. |
| Home next steps | `/portal/api/next-steps/` | Person reference, institution time zone, whether a student record exists, and up to ten prioritized next-step items with the count of the rest. |
| Personal information | `/portal/api/profile-context/` | Institutional identity, student references and current contact details. |
| Campus updates | `/portal/api/campus-news/` | Current person reference, announcement references, titles, excerpts and the next page boundary. |
| Degree progress and advising | `/portal/api/student-links/` | Student references for the signed-in person. Assigned advisees require separate access. |
| Grades | `/portal/api/grade-context/` | Person reference, student program and entry term, active indicator, restriction codes and dates, and current coursework choices. |
| Registration | `/portal/api/registration-context/` | Person reference, student and program references, and the registration rows with attempt, section, course, basis, status and CEU details. |
| Transcripts | `/portal/api/transcript-context/` | Record identity, student and program references, the first page of official requests and a new request reference. |

The alpha `/portal/api/me/` response no longer bundles contact addresses, applications, course registrations, grades, restrictions, transcript requests, balances or articles. For applications and accounts use `/portal/api/applications/` and `/portal/api/accounts/context/`. Personal information and applicant follow-up verify a contact save through `/portal/api/contact/{person}/`.

Home displays the latest three campus update titles. The updates page shows up to 24 summaries at a time. Both recheck publication, audience and the original person through `/portal/api/campus-news/{code}/` before displaying an article. A withdrawn item disappears when opened. A temporary page failure keeps the earlier summaries and retries the same boundary.

Registration returns up to 100 rows per student and a continuation reference. The CSRF-protected
`POST /portal/api/registered-sections/` takes the signed-in person reference and either a student
with an optional page boundary or an exact enrollment reference. Unknown and unowned enrollment
references return the same empty result. A missing page boundary requires a refresh.

The student list is bounded at 20. Grades filters to active registration statuses before selecting up to 100 choices per student per page.
**Older coursework**, **Newer coursework** and **Return to latest coursework** use the private,
CSRF-protected `POST /portal/api/coursework-choices/` with the signed-in person, student and page
boundary. If the boundary enrollment is no longer active, use **Refresh grades and coursework**.
Each score read checks the selected enrollment. Dropping and registering again creates a different attempt, so an earlier tab cannot show the replacement attempt’s scores. The unofficial academic record, including earlier attempts, loads separately.

The Grades and Registration score dialogs verify the section and selected enrollment in each
response. Grades also checks the student reference. Both use the same limited assignment and
calculation fields. They omit institutional IDs, assignment and category keys, score versions
and internal policy references. The timetable link resolves current access for the section
and its GET response omits student and enrollment references.

A temporary failure can be retried from the affected grades, registration, advising or progress page. Denied reads clear the affected private view. A missing recovery receipt requires a separate ownership check before the browser offers another attempt.

## Next steps on My campus

The **Next steps** list at the top of My campus shows what needs attention, most urgent first. Each item links to the page that resolves it. `GET /portal/api/next-steps/` builds the list from the signed-in person's own records. It reuses the owner reads those pages already use and does not apply its own eligibility rules.

| Area | Shown when | Priority |
| --- | --- | --- |
| Applications (up to three submitted or accepted) | An admission offer is awaiting a response, a requested checklist item is still pending, a file the applicant uploaded failed the safety scan, Admissions has replied to a request or is still reviewing one, or the application is in review | A response date or checklist due date makes it an action with a deadline. Replies and review status are information only. Files that failed the scan are counted into one action per application and never named; a failed file stops counting once the applicant uploads a newer file. When uploads are turned off, the step says to contact admissions instead. |
| Holds | An active hold blocks registration | Action required. The list says only that a hold prevents registration and names the hold's recorded current office to contact (student services when no office is recorded). Hold codes, notes and dates stay out; codes remain on the Grades page. |
| Waitlists | A seat offer is open, the student is waiting for a section's lottery to be drawn, or the student holds an active waiting place | An open offer is an action with a deadline. A lottery shows its draw time as information; until the draw the waiting place is not yet decided, so no place number is shown. A waiting place is information only. |
| Registration | A published self-service window for a current or upcoming term is open, or opens within 60 days | Information only, with the closing or opening time |
| Accounts | A student account balance is due (one total per currency); a payment plan installment is not yet covered; a payment plan request is under review or was declined; an account payment the student started has not finished; a tuition refund awaits the finance office's decision; or a 1098-T request awaits Student Accounts or asks the student to contact the office | A balance is an action. The next uncovered installment of each active plan is an action with its calendar due date (**Was due …** once overdue) and its amount, beside the balance rather than instead of it. A declined plan request is an action only while the account can still request a plan; the office's note stays on Accounts. A checkout the student can return to is an action (**Finish the payment of $123.45 you started**); a bank payment the processor is still completing is information. Refunds awaiting a decision are counted into one information item; approved refunds are already credits on the balance and declined ones need no step. A 1098-T request awaiting the office is information. An outcome that asks the student to contact Student Accounts (marked "contact", or a completed correction review) is an action only for the newest request for that tax year and for 60 days after it was resolved. |
| Financial aid (up to three offers for each of up to three student records) | An institutional aid package is offered and awaits the student's accept or decline, or satisfactory academic progress (SAP) notices have been neither delivered nor acknowledged | An offer with a response date is an action with that deadline, and links to Accounts, where **Institutional financial aid** opens it. An offer whose response date has passed asks the student to contact the financial aid office, because acceptance is then refused. SAP notices are one action with their count and link to Degree progress, where the SAP notice is read and acknowledged. Pell is not included |
| Fees | An application or official transcript fee the person prepared is still unpaid, or is paid or waived but its application or transcript request has not been submitted (first page of ten fees) | Action required. An unpaid fee shows the amount remaining. The link opens that fee on Transcripts, or resumes the application. A fee already applied to its request is finished and never listed. |
| Enrollment agreements | An agreement is awaiting a decision or its deadline has passed | A signing deadline makes it an action with a deadline |
| Transcripts (the newest 50 requests) | An official transcript request is still being prepared, or is prepared and not yet delivered | A transcript prepared for registrar pickup is an action: contact the registrar for pickup instructions, as the request page says. A prepared transcript to be mailed, an earlier electronic request and a request still being prepared are information. Requests of each kind are counted into one item. Delivered and cancelled requests are left out. |
| Advising (up to three active program pursuits for each of up to three student records) | An advisor's check-in awaits the student's reply, or an advising appointment is scheduled in the future | A check-in due date makes it an action with a deadline; without one it is an action. An appointment is information, with its start time and the advisor's name. The link opens Degree progress, where appointments and check-ins are managed. |
| Profile | The office asked the person to update part of their profile and is waiting for their reply (up to three areas), or the sign-in email is not verified and the institution requires verification before applications are submitted | Action required. A request names only its area, such as **emergency contacts**; the office's instructions stay on the Profile page. A reply already sent waits on the office and is left out. The email step links to the email verification page and is not shown when verification is not required. |

Lottery draws and appointment starts are moments, not deadlines: a draw at midnight reads **Drawn Aug 15, 2026, 12:00 AM Pacific Daylight Time**, never as the end of the previous day.

Deadlines are listed first, soonest first, followed by other actions and then information. The list shows up to ten items, then the number of others. Each item prints its priority as text. Times are shown in the institution's time zone, and due dates as calendar dates. Zones are named in full, such as Pacific Daylight Time, because an abbreviation such as CST means different zones in different countries; a zone recorded only as an offset reads as GMT-07:00. A deadline or closing time at exactly midnight in the institution's time zone is shown as the end of the previous day with the zone named (for example **Closes at the end of Aug 30, 2026 (midnight Pacific Daylight Time)**) rather than as 12:00 AM. When the student's device is set to a different time zone, each timed deadline also shows the same moment in the student's own time (for example **(Aug 31, 2026, 4:00 PM Japan Standard Time your time)**), because midnight at the institution is a different moment for a student studying elsewhere. Calendar due dates have no time of day and are not converted. The waitlist offer deadline and lottery draw time, and the registration window in the registration review, follow the same rules (shared in `public/assets/js/campus-time.js`; labels in `resources/views/shared/campus-time-labels.php`). Registration and application items name the term by its academic-calendar name (such as **Fall 2026**); a term without a recorded name shows its code. If one area cannot be verified, for example because its history is unavailable or over its read budget, that area shows "We couldn't check … right now" and the other areas still show. An ownership refusal stops the whole read. **Refresh next steps** re-reads the list and announces the result in a polite live region. When nothing needs attention, the list says "You're all set for now" and links to the main pages.

A deadline saved as the last second of a day (11:59:59 PM, as date-only deadlines such as an admission offer's response date are saved) reads as the end of that day with its time and zone, for example **Due by the end of Aug 12, 2026 (11:59 PM Pacific Daylight Time)**.

Recorded moments use the same rule. When an enrollment took effect, when a standing decision was recorded, when a transcript was prepared or delivered, when a waitlist request was made or changed, and when an admissions update, withdrawal request, change request or document upload was recorded are shown in the institution's time zone, named, with the student's own time added when their device is set to another zone. They have no midnight wording, because they happened at an exact time. Each portal and staff workspace page gives the institution's zone (the application's `app.timezone`) and these labels in a `campus-time-config` element read by `campus-time.js`; a payload that names its own zone, such as a waitlist offer, takes precedence.

The read records nothing: no journal events, audit entries, observations or projection changes. Responses contain codes, plain display values (program, term, course and section codes, checklist labels the applicant can already see, amounts, agreement titles, the program a fee was prepared for, the advisor's name, the profile area a request concerns, counts of files or transcript requests) and dates. They never include reasons, private notes, restriction codes, other people's records or internal identifiers beyond the person reference.

The advising items come from owner-only summaries (`AdvisingAppointmentService::ownerUpcoming` and `AdvisingCheckInService::ownerAwaitingReply`). Unlike the full appointment and check-in lists, which record an `advising.*_read` audit entry because they show messages and notes, these summaries record nothing: they return only what the owner's own list already shows them (a start time and advisor name, or a due date). The waitlist owner read now includes a waiting request's section lottery draw time, as the owner's waitlist view already did.

The profile items read the bounded owner page of profile update requests directly (`ProfileUpdateRequestRepository::page`), because the full request list replays the profile history and records a `person.profile_requests_read` audit entry to show instructions and replies. The email step uses the owner's verification status, the same read as the email verification page. Failed scans come from the applicant's own document list for each application already in the list, and transcript requests from the owner's request list (`CampusService::ownerTranscripts`). None of these records anything. Next-step links stay on the person's own portal pages; the only other allowed link is exactly `/portal/verify-email/`.

The account items use cheap reads first and limit the costlier ones. Plan steps check each account's plan and request records (plain rows) and open the owner's plan view, which replays that bill and account, for at most three accounts that have an active plan or an undecided or declined request, newest first. Payment steps check for an unfinished payment row the owner started before using the owner's payment status read, again for at most three accounts. Refund steps read the pending refund records on the person's own bills directly (at most 21), because the owner refund list replays each bill. 1098-T steps read the newest ten request records for each of up to three student records directly, because the owner request page records a `tax_form.request_read` audit entry for each request it shows. None of these records anything, and payment steps never include payment references, processor details or card and bank details. When several account sources cannot be checked, the list shows one "We couldn't check your student accounts right now" item.

The financial aid items read the bounded list of offered packages (`AidRepository::offeredPackages`) and open each with the owner's package view, which records no audit entry, so the title, term and response date match what **Institutional financial aid** shows. The SAP count comes straight from the SAP notice projection (`SapOutcomeRepository::pendingNoticeCount`), because the owner's SAP list records a `sap_outcome.list_read` audit entry. Voided outcomes are not counted.

Academic standing, enrollment, graduation, transcript, admissions and registration notices are not repeated here: each has its own unread **Updates** inbox and count. Graduation is evaluated by staff, so there is no student graduation application to track.

These are not included yet:

- **Advising messages, notes and the advisor's written next step**: they stay on Degree progress; the list gives only the time, the advisor's name and the program.
- **Degree progress**: a full audit took about 11 ms (20 ms at most) for one small fictional pursuit, compared with about 1 ms for the whole list. The cost grows with each pursuit and its history, so the list links to Degree progress instead of calculating it.

## Enrollment verification letters

On **Transcripts**, a student can print a letter confirming their registered credits and enrollment status for a term, for an insurer, employer or landlord. They choose a term (newest first, as in **Enrollment load**) and choose **Create letter**. The letter states:

- the institution's saved name, or **Office of the Registrar** when none is saved;
- the student's recorded name and institutional ID;
- the current primary program;
- the term with its dates, the number of courses and the registered credits;
- the enrollment status from the institution's published [load bands](enrollment-load.md) for that program, or **Not classified by the institution** when no band applies;
- when the registrations were checked, and the institution's note.

It never shows a date of birth, Social Security number, grades, balances or the course list. **Print letter** uses the browser's print dialog, which can also save a PDF; the rest of the page is left off the paper.

The letter uses the same working review as the student's own **Enrollment load** (`EnrollmentLoadService::review`): every registration still active in the term, counted under the primary program's policy. A term with no active registrations is refused with an explanation. If the registrations need a registrar's check (for example, incomplete history), the student is told to contact the registrar, and no partial total is printed. The letter is not an official load determination and is not stored. Creating it records a `student.enrollment_verification_issued` audit entry on the student record, in addition to the load review's own entry; no journal event is added.

The routes are `GET /portal/api/enrollment-verification/` (whether letters are offered, and the note), `POST /portal/api/students/{student}/enrollment-verification/terms/` and `POST /portal/api/students/{student}/enrollment-verification/`. They serve only the signed-in owner of the student record, use the framework CSRF check and answer `private, no-store`.

There is no reference number for a third party to look a letter up, and no staff queue, because the letter is a read the student prints at once, not a request the office acts on. A third party confirms it with the registrar, using the institution's note.

### Service requests students can make

Students can already make these requests, each with an office queue:

- **Official transcripts**, with optional fees: [Optional application and transcript fees](#optional-application-and-transcript-fees) and [transcript worklists](transcript-worklists.md).
- **1098-T tuition statements**: [Student tax form requests](student-tax-form-requests.md).
- **Profile update replies**: the office asks and the person answers from Next steps.
- **Record corrections**, including a legal name change: **Ask the office to correct a record → Recorded identity** ([Ask the office to correct a record](person-identity-and-accounts.md#ask-the-office-to-correct-a-record)). Staff change the name with a reason, and the earlier name is kept in the history.
- **Application changes and withdrawal**: [Applicant withdrawal requests](admissions-workbench.md#applicant-withdrawal-requests) and [correction requests](admissions-workbench.md#applicant-program-and-entry-term-correction-requests).
- **Enrollment verification letters**: self-service, above.

Contact details, addresses and emergency contacts are self-service. These are left out for now:

- **Uploading a document with a name change request**: the request carries a message only, and the office checks evidence by its own process. Institution-specific evidence requirements remain roadmap work.
- **A student graduation application**: graduation is evaluated by staff.
- **Third-party lookup codes for verification letters**.

## Degree progress

**Degree progress** is an on-demand, owner-only view of retained program requirements and verified work. Pursuit choices are paged; selecting one reuses the staff calculation engine, with a separate minimized student response and the same local guide. Unknown/limited results remain explicit. The Grades screen links to this policy-based review instead of calculating GPA from transcript rows in the browser. See [scope, privacy and limits](student-degree-progress.md#student-portal).

## Vihzhuo themes and native blocks

The themes in `public/themes` are:

| Theme | Character |
| --- | --- |
| `campus-harbor` | Warm paper, blue accents, academic serif typography, illustrated courtyard |
| `campus-quad` | Heritage green and gold, arched illustration, formal program cards |
| `campus-horizon` | Plum accents, contemporary headings, softer shapes |

Quad and Horizon inherit Harbor's page structure while supplying their own CSS. Harbor inherits the existing Bootstrap Business blocks, so the existing theme and registered `resources/blocks` remain available. Theme assets use clean `/themes/{theme}/...` URLs. `public/.htaccess` maps these internally to each theme's physical `public/` directory; `public/` is not part of the generated URL. The application `WebsiteTheme` resolves the actual owning theme before emitting that URL, so child-theme overrides and inherited parent assets both work. DDEV uses Apache; another web server needs the equivalent static-file mapping.

Use **Page builder** in the staff workspace or open `/admin/manager`. Creating a page with the **Campus portal — complete page** layout offers a starter in the editor when the page has no content. It contains six native blocks: welcome, pathways, live course offerings, public news, programs, and application invitation. The welcome copy and live-section headings have block settings. Existing pages are never overwritten. Save through the builder to persist the starter; choose `/` as the page route to use it as the institution homepage. `/portal/` remains the application-provided welcome route.

The native blocks are registered in `CampusBlocksServiceProvider` and live in `resources/blocks/campus-*`. They render through Vihzhuo's real block renderer in both public and editor modes. Live blocks read public academic/news data only. They never embed a student's record in editable CMS content. Page caching is disabled because the layout can include a signed-in state and CSRF token. Configure trusted staff with `vihzhuo:manage` for the page builder.

## News and transcript operations

In **Campus content**, create a news draft and choose **Signed-in campus** or **Public website**. The [news editor and publication workflow](#news-editor-and-publication) below cover author handoff, publisher review, scheduling and archiving. Editing an approved or archived item creates a new draft before it can appear again. Content without an explicit audience record remains campus-only.

Students can request an official transcript for [pickup in a sealed envelope or by mail](service-fees.md#official-transcript-delivery). Requests are idempotent; mailing addresses are encrypted. **Transcript requests** is a permission-controlled registrar queue. Its lifecycle is pending → ready → fulfilled. Only the requesting owner can cancel a pending request. Marking a request fulfilled records that staff completed delivery through the institution's approved process; this portal does not automatically email an academic record. The unofficial transcript can be printed separately.

## Optional bill payment

Checkout is disabled by default. The Pay bill action explains that the institution must configure a payment provider. The included adapter uses the official `stripe/stripe-php` package with hosted card checkout; card data never reaches this application. Another provider can implement the domain `PaymentGateway` port.

Configure named connections and per-purpose/currency assignments through **Student accounts → Payment gateways**, with an HTTPS `APP_BASE_URL` and the deployment-owned `PORTAL_PAYMENTS_ENABLED` switch. Credentials and live/test mode are configured on the connection, rather than in `.env`. Student-account checkout requires its published GL mapping and a usable accounting period. See [Payment connections and clearing accounts](payment-gateways.md) for duties, setup, key rotation, test isolation and settlement boundaries, and [Balance-limited online payments](payment-capture.md) for the required server worker and activity/recovery workflow.

Register the HTTPS endpoint `/portal/payments/webhook/` for `checkout.session.completed`, `checkout.session.async_payment_succeeded` and `checkout.session.expired` in the same Stripe account/mode as the API key. Follow Stripe's [manual-capture guidance](https://docs.stripe.com/payments/place-a-hold-on-a-payment-method) and [webhook signature guidance](https://docs.stripe.com/webhooks/signature). Keep the server clock accurate for timestamp validation.

The server determines the account balance and currency, verifies ownership, and reuses an active checkout for retries. Its payment identity supplies fixed provider idempotency keys. The URL checkpoint is encrypted. Provider calls run outside database transactions, with bounded connection/request timeouts. Hosted card checkout authorizes funds; the worker separately verifies the actual provider state, reserves the amount still owed and captures that amount or cancels. Conflicting balance reductions wait for verification. Received funds are retained in protected history before atomic account/GL posting. Duplicate notifications cannot post a second payment. Returning from checkout only displays a status message and never credits an account. Disabling new checkouts still allows earlier live attempts to reconcile using their retained connection and authenticated same-connection key rotation. **Payment activity** shows unresolved authorizations, received-but-unposted funds and completed payments, with a server-verification action.

The webhook reads its raw signed body before constructing the router's legacy scalar JSON parser. It uses signature authentication rather than a browser CSRF token. All other browser mutations retain the normal framework CSRF pipeline and the typed `_workspace_json` form transport. Unexpected/transient webhook failures return a generic retry response without recording payloads or upstream error details in logs. Configure provider retry monitoring and institutional reconciliation before accepting live payments. Automated Stripe refunds/disputes and transcript-email delivery are outside this adapter's scope; financial corrections use the existing staff finance workflows.

## Optional application and transcript fees

[Service fee policies and workflows](service-fees.md) connect hosted payment and reasoned staff waivers to application submission and official transcript requests. Both fees default to zero. Prospects can pay through their sign-in/person account before matriculation; service fees stay separate from student-account bill payments. Server-confirmed receipts govern clearance. Unofficial academic/CEU records remain free, and fee payment does not automatically release or deliver an official transcript.

## Privacy and validation

Portal reads/writes require the signed-in owner, including when that person also holds staff permissions. Registrar processing uses its dedicated permission. Private records are never placed in browser storage. Responses are private/no-store, with CSRF, escaped rendering, focus indicators, semantic labels, accessible errors, reduced motion, and keyboard-scrollable tables. Debug collectors are suppressed on portal, root, admin, and account-entry routes.

Tests use fictional records, an in-memory database, an injected payment gateway, and locally signed fictional Stripe events. They do not access a live student database or charge a card. Schema compilation covers the framework's MySQL, PostgreSQL, SQLite, SQL Server, and Oracle dialects; execution tests use SQLite. Playwright uses one browser worker against an isolated PHP fixture and runs axe checks for WCAG 2.2 AA on public themes and student flows. Configure `ETSIS_TEST_PHP` to the project's PHP interpreter before running the browser tests. Tests and static analysis should run sequentially with memory limits; no DDEV startup is needed.

Staff operations, catalog editing, registration, grading, billing, transfer credit and campaign delivery are described in [backend-workspace.md](backend-workspace.md). They remain in the staff workspace at `/admin/`; the student portal continues to enforce owner-only access.


## Course drops

Registration changes show a fresh review before confirmation. During the inclusive drop/add grace period, the course’s enrollment/academic credit is removed and its original course charge reversed. Payments and other charges determine any remaining credit or balance. Cash refunds require a separate institutional review. After grace, the course remains with the term’s configured grade (for example D or W), zero earned credits and its original charge; GPA follows the catalog grade configuration. The default late marker is W outside GPA.

Confirmations are bound to the reviewed enrollment/version, institutional date and policy. **Check saved drop** recovers an interrupted response without another mutation. An old retry cannot drop a newly added enrollment. Portal review, confirmation and receipt recovery all require the signed-in student owner; staff privileges do not bypass portal ownership. The new term policy/receipt migration must be applied before using this flow; it has not been applied to an institutional database during development.


## News editor and publication

News uses self-hosted **Tiptap / ProseMirror**, with the editor packages under the [MIT license](https://github.com/ueberdosis/tiptap/blob/main/LICENSE.md). Its toolbar provides headings, bold, italic, underline, lists, quotes, links, undo/redo and clear formatting. Controls have accessible names, keyboard access and visible focus. The editor loads only when needed and keeps unfinished content in page memory. Saving a draft does not publish it. Text pages and website links retain their appropriate existing fields; Vihzhuo remains the full-page designer.

The editor uses pinned `@tiptap/core`, `@tiptap/pm` and `@tiptap/starter-kit` **3.35.0**. Only headings 2/3, ordinary text marks, lists, quotes, links and bounded undo/redo are enabled. Code blocks, horizontal rules, media and collaboration are not enabled. Link actions reject executable schemes and credentials; editor paste is sanitized before parsing, and server sanitization remains authoritative for every save/read. Rich drafts survive a content-type round trip when the intervening plain text is unchanged. Empty or oversized drafts stay editable with accessible errors; a failed editor load blocks saving, preserves the original content/format and offers **Retry news editor**. Closing/replacing the form destroys the editor and cancels late mounting.

On 2026-11-20 this replaced Quill 2.0.3 following review of [its unpatched HTML-export advisory](https://github.com/advisories/GHSA-v3m3-f69x-jf25). Existing news remains stored as sanitized HTML or explicitly literal plain text, so no database conversion or automatic republication is performed. Original publication decisions and rendered-content protections stay intact. Tiptap is an editing dependency, not a security boundary: keep package advisories and the sanitizers under review.

`npm run build:assets` uses the pinned local esbuild tool to produce `public/assets/vendor/tiptap.js`, plus `tiptap.LICENSES.txt` containing complete notices for the packages in that bundle. It also removes the four obsolete served Quill files. All editor code is local and loaded only for news authoring; no CDN, cloud editor, subscription, analytics or external student-data service is configured. Changes to the editor entry or lockfile require rebuilding and committing the generated assets. The browser build does not require a Node service in production.

`DOMPurify` is distributed under its [Apache-2.0 option](https://github.com/cure53/DOMPurify/blob/main/LICENSE), and the server uses the MIT-licensed [Symfony HTML Sanitizer](https://symfony.com/packages/html-sanitizer). License notices ship with the built local assets. No editor subscription, CDN or remote editing service is required. The server allows only editorial text formatting and links; scripts, event handlers, arbitrary styling, forms, embedded media and tracking images are removed. Rich text is checked again when read and rendered safely in the workspace, article pages and private campus updates. News cards use plain-text excerpts; full formatted updates open on request. New saves are bounded to 60,000 bytes of text and formatting to fit portable text storage without truncation. Oversize drafts return an editable field error. Earlier plain-text records keep literal text, including any angle brackets, until deliberately edited into rich text.

### Assign author and publisher duties

- `sis:portal:manage` lets authors create and maintain their own drafts and request review. `sis:portal:admin` additionally permits editing other authors' content.
- `sis:portal:publish`, together with content-management access, permits reviewing submitted drafts, approving publication, returning a note to the author and archiving approved content. Publishers can find other authors' content in the existing Campus content directory; this does not itself permit rewriting someone else's wording.
- Assign both author and publisher duties to one person when direct publication of their own drafts is appropriate. Assign them separately when a review handoff is wanted. The new protected publishing permission is not automatically granted to roles or users.

Authors save a draft and choose **Request review → Confirm review request**. It stays hidden while awaiting review. A publisher opens the same record and chooses **Review publication** or **Return to author**. Returning requires a note visible in the author's editor. Saving revised wording resets it to draft, so the changed content needs a fresh review. A publisher may review their own saved draft directly. Archived content must first be saved as a new draft.

### Choose when news is visible

Publication review offers **Start publishing** and **Stop publishing**. Leave the start blank to publish immediately and the end blank for ongoing visibility. The picker labels the browser's time zone, sends an explicit UTC instant and displays the reviewed local times. A selected start or end must still be in the future at confirmation; the end must follow the start. Changing either field disables confirmation until **Review schedule** succeeds. A delayed response cannot approve subsequently changed fields.

After **Confirm publication**, an item becomes visible at its start and disappears at its end. These checks apply to public and signed-in news lists, direct article URLs, authenticated content lookup and the native news blocks in all three campus themes. They use the same server clock and query rule. No open browser tab, scheduled publishing worker or academic replay is needed. Before or after the window, direct public URLs return the ordinary unavailable-article page. **Review archive → Confirm archive** removes approved content immediately while retaining its wording.

### Storage and verification

This is audited operational CRUD. It does not add academic events or another event store. Post revisions protect wording, audience and visibility; actor/instruction-bound reviews expire after twenty minutes. Publication, minimal operation receipts and required audit commit atomically, with final source, authority and expiry checks. Repeating an accepted confirmation returns its original result without replacing later edits. Private routes retain framework CSRF, no-store responses and debug suppression. Browser drafts and proofs use no persistent browser storage.

Migration `20261120000014_AddSisContentPublicationWorkflow` adds nullable window/feedback fields, an explicit plain/rich content format, a visibility-query index, minimal operation receipts and the independent publishing permission. Earlier wording, publication state and audience remain intact, and no approval is inferred. The configured MariaDB database was upgraded to migration 14 with all 20 existing events and event/stream/operation checksums unchanged; content remains empty and role/user grants remain 16/0. Fictional tests cover author/publisher separation, return notes, stale reviews, timed lists/direct URLs, original retries, sanitized markup, unchanged event history and atomic failure. Native provider checks render Vihzhuo blocks in all three themes. Schema/compiler checks cover the framework's five database dialects; live multi-engine transaction/load qualification remains separate work. [Vihzhuo page approval and website menus](website-publishing-and-menus.md) are now implemented separately; broader theme/block qualification remains open.
