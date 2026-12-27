# Student degree progress review

Open **Students → the student → Student programs → Degree requirements → Degree progress**. This on-demand review brings the general degree minimums and proposed course-group placement into one workspace. Select a published degree for the pursuit first if none is assigned.

All comparisons use the same verified current-work set, selected publication and applicable approved exceptions within one student lock and read transaction. This is a current review, not a saved evaluation, complete degree audit, academic-standing determination or graduation decision.

## Readable degree audit

Every degree progress review now opens with a readable degree audit for the student portal, advisors and the staff
workspace. It is built on the server from the same evaluated review, and it never searches, places or recalculates
anything:

- **Overall progress** shows requirements met (course groups plus general minimums) and earned credits against the
  required total, with credits still in progress.
- **What you still need** lists each unmet minimum, each incomplete group with its credit or course shortfall, and
  the required named courses that have no usable work yet. When a group's own courses could meet it but they are also
  needed by another group, the audit says so instead of guessing which group should win.
- **Course groups** are separate cards with a status badge (Completed, In progress, Not started or Needs review). The
  badge always has an icon and text, never color alone. Each card lists the courses that apply with term, grade,
  credits and a row status such as "3 credits completed", "In progress", "Applied to *another group*", "Fulfills
  *required course*", "Waived", "Still needed" or "Does not count". Completed groups use the established placement.
  Before a complete placement exists, rows come from the engine's named-course review and saved-rule checks, so a
  course is shown as counting toward the group but is not claimed as placed.
- A **Show courses** filter (All, Completed, Not completed) and collapsible groups keep long audits manageable. Both
  work by keyboard and announce their state. On narrow screens each course row becomes a stacked card.
- **Courses not applied anywhere** and **Substitutions, waivers and exceptions** close the audit.

### Why each course counts or does not

Every course row carries a plain-language explanation under its status, on screen, in print and in the PDF (inside the
existing status cell, so the PDF keeps its six columns). Each incomplete group card also repeats its own **Still
needed** sentence: the credit or course shortfall when the engine proved it, "the registrar needs to review this group"
when the placement could not be settled, or the shared-course note when another group needs the same courses.

Explanations are derived from the same evaluation as the rest of the audit: the established placement, each named
course's per-attempt match status and the saved-rule checks. No second evaluation runs, and nothing is recorded. The
report carries a code and its values (for example `grade_below_minimum` with the grade and grade points); the browser
and PDF turn it into translated text.

| Explanation | When it appears |
| --- | --- |
| Counts toward this group (*n* credits) | The course is applied in the established placement. |
| Counts in place of / as *course* | An approved substitution or accepted course version applies it to a required course. |
| Waived | A pursuit-scoped waiver removes the required course. A waiver earns no credit. |
| Not graded yet | In-progress work that counts if completed with the required grade. |
| Can count toward this group | Before a placement is settled, matching completed work. It is not claimed as placed. |
| Counts toward *another group* instead | The course is applied elsewhere and not in this group. When the row's status already reads **Applied to** *that group*, the sentence is left out so the group is named once (on screen, in print and in every PDF); the explanation itself is still kept in the data. |
| Not needed here | A matching completed course that the settled placement did not need. |
| Required and not completed yet | A required named course with no usable work. |
| Grade below the minimum | The recorded grade points are below the group's or requirement card's floor. Both values come from the retained grading publication; nothing is converted. When the grading publication was not retained, only the general sentence is shown. |
| Not a passing grade / no credit / audited / dropped / voided | The attempt's recorded outcome cannot satisfy a requirement. |
| Source or time rule | The group's credit-origin, transfer-institution, completion-window, pursuit-start or age rule excludes it, named specifically where supported. |
| Reserved for another requirement | An approved route or placement preference reserves it. |
| Needs registrar review | Unknown or differing course versions, grading scales, completion facts, conflicting approvals or saved-rule facts the engine cannot decide. The audit never guesses. |
| Not on the list for any course group | Shown only in **Courses not applied anywhere**. |

A course that does not match a group's list or rule is not shown under that group. **Courses not applied anywhere**
appears only when a placement is established; each row gives its explanation, naming the group it refers to (for
example "General education: Not needed here"). Explanations are student-safe: no record, person or evidence
identifiers, and another student's audit stays refused.

#### Explanations in saved reviews

From December 24, 2026, a newly saved progress review and a newly recorded graduation eligibility evaluation keep the
readable audit, with its per-course explanations and per-group still-needed sentences, exactly as it was when saved.
The saved review shows it under each component, marked **Saved review · as it was then**, with the review date
instead of today's date. Print is available; **Download PDF** is not offered there, because a download produces
today's audit. Later grades, courses, corrections and catalog or degree publications never change it, and it is never
rebuilt with a later engine or report builder. Explanation codes that a later version does not recognize show the
general "needs registrar review" sentence.

In-progress courses are not listed individually in a saved review, because an ungraded registration can later be
removed by an early drop and removed coursework must not reappear through a saved review. Each group says how many
in-progress courses it had at that review. Completed, graded courses are listed with their explanations.

Reviews and evaluations saved before that date are unchanged and say **Explanations were not recorded for this saved
review**; open the current degree audit for course-by-course explanations. They are never given explanations
afterwards. If an audit is too large to keep (over 192 KiB), the review is still saved and says that explanations were
not kept because the audit was too large.

The frozen audit is stored beside the protected snapshot, in the same `DegreeProgressWasRecorded` event (optional
field `explanations`) or graduation eligibility details, never inside the snapshot. Snapshot fingerprints, which link
graduation eligibility to a saved review and to conferral, are therefore unchanged. The block has format version 1,
records the snapshot fingerprint it was built from and a digest of its content; history verification rejects a block
whose binding or digest does not match. Controlled reproduction re-evaluates the frozen result as before; it does not
rebuild the frozen audit, because report wording and codes may evolve while the saved block stays authoritative.

**Print** prints only the audit. **Download PDF** produces an unofficial, transcript-like document with the institution
(the configured transcript issuer name), the student's name and ID, the program and catalog version, the date, and the
same sections. The student route (`/portal/api/students/{student}/programs/{assignment}/degree-audit/pdf/`) reuses the
owner-verified portal read. The staff route (`/sis/students/{student}/programs/{assignment}/degree-requirements/audit/pdf/`)
reuses the same authorized, audited preview as the staff screen. Both responses are private and `no-store`, and
neither records an event. Advisors download the same unofficial PDF from
`/portal/api/advising/students/{student}/programs/{pursuit}/progress/pdf/`, which repeats the advisor checks and the
existing audited progress read.

Staff specialization progress and each component of combined progress show the same readable audit for that
component.

#### Specialization and combined progress PDFs

Every PDF carries a footer on each page with **Unofficial**, the document title, the student's name and ID and the
generation time in the institution's time zone. When a document holds more than one curriculum component, page one
adds a **Summary by component** table (component, requirements met and overall status: Completed, In progress, Not
started or Needs review) and each component starts its own titled section on a new page. A component is Completed only
when an established placement meets every counted requirement.

- **Staff combined progress.** **Combined curriculum progress** offers **Download combined PDF**
  (`GET /sis/students/{student}/programs/{assignment}/degree-requirements/combined/pdf/`, file
  `unofficial-combined-degree-audit.pdf`). It reruns the same authorized, audited combined read as the screen, so the
  degree and each selected specialization appear exactly as the screen shows them. A component opened from the
  combined review keeps **Print** but no separate PDF; the combined PDF covers it.
- **Staff specialization progress.** **Specialization progress review** offers **Download PDF**
  (`GET /sis/students/{student}/programs/{assignment}/specializations/{specialization}/requirements/progress/pdf/`, file
  `unofficial-specialization-audit.pdf`), titled **Specialization audit** with the specialization and its **Parent
  program**. It reuses the same authorized, audited independent specialization read.
- **Students and advisors.** When a pursuit has selected specializations, the portal and advising progress screens
  show the combined overview. It now offers **Download combined PDF**, which uses the existing owner or advisor PDF
  route; that document already held every component and now opens with the summary. Each component drilldown keeps
  **Download PDF** for the same whole-pursuit file. Neither surface has a separate specialization-only view, so there is
  no specialization-only PDF for them.

All of these responses are private and `no-store`, are sent as attachments with a non-identifying file name, run
through the query bus with the same permission checks as their screens, and record no event; the reads keep the audit
entry their screens already record. Saved degree progress records are unchanged.

### Degree audit tests

Degree audit tests are staff-only. There is no student or advisor what-if screen: the portal has no test route, and the
only test endpoint is `POST /sis/degree-audits/{id}/test/`, which requires `sis:catalog:manage` and `sis:student:read`.
Every way in opens the same test workspace:

- **Programs → *program* → Degree audit requirements → Test *year* audit** (one button per academic year; each year's
  requirements are a separate saved audit with its own published versions).
- **Programs → *program* → Degree audit requirements → Edit *year* requirements → Test with a student**, which can test
  unsaved editor settings.
- **Programs → *program* → Degree audit requirements → Published requirements → Test version *n* with a student**.
- The same three paths under a program's specializations test specialization audits, alone or combined with the degree.

The result now opens with the readable audit, titled **Test degree audit** and marked **Test audit — not a student
record**, with the tested academic year and its working draft or published version, and whether approved exceptions
were applied. **What the student would still need** replaces the student wording. **Download PDF** posts the same test
inputs to `POST /sis/degree-audits/{id}/test/pdf/`, which reruns the same authorized runtime test and returns a PDF
marked as a test on every page. Like the screen, it saves no result and records no event. A combined test offers one
PDF covering every component.

The report holds only course labels, terms, grades and credits; it has no person, record or source identifiers. The
detailed calculation that follows it, under "How this review was calculated", is unchanged.

## General minimums

The review compares four effective thresholds with the retained calculations:

| Minimum | Facts used |
| --- | --- |
| Total earned credits | Eligible institutional and transfer awards after the retained repeat-credit policy. Group sharing and waivers create no additional earned credit. |
| Resident credits | Institutional-origin earned-credit bounds from that same award calculation. A tied institutional/transfer award remains a range instead of choosing whichever origin would satisfy the minimum. Additional residency exclusions are outside this check. |
| Cumulative GPA | Institutional work only. Transfers are excluded **before** applying the retained repeat-GPA policy. |
| Overall GPA | The retained repeat-GPA and transfer-GPA choices, including only accepted transfer grades explicitly eligible for GPA when inclusion is selected. |
| Final credits earned here | Present only when the degree publishes it. Institutional credits completed after the most recent counted transfer credit, by actual completion date. Same-day work and tied repeat awards give a range; a missing date that affects the order needs review. See [final credits earned at the institution](degree-audit-builder.md#final-credits-earned-at-the-institution). |

These scopes follow the [degree-audit specification](degree-audit-plan.md). They do not substitute a new policy for the student's selected publication. An unknown overall transfer-GPA choice can prevent overall GPA while a supported institutional-only GPA remains available. Unknown transfer grades can also prevent a complete earned-credit total without erasing independently known cumulative GPA.

GPA uses retained attempted credits and weighted quality points. It requires the applicable grading-publication context; matching display maxima or today's 4.0 default never establishes compatibility. A positive GPA denominator with zero quality points is a defined GPA of zero. No eligible GPA credits means GPA is not yet established. Missing/conflicting inputs remain unavailable, with no partial GPA or substituted zero.

GPA is compared at the supported three-decimal threshold precision without rounding upward. For example, 2.999999 does not meet a 3.000 minimum.

## Understanding the cards

- **Minimum met:** the supported known value meets the effective threshold. For a resident-credit range, its lower bound must meet the minimum.
- **Below minimum:** the supported known value is below the threshold. For a resident-credit range, even its upper bound is below the minimum.
- **Needs review:** required facts are unavailable or a resident-credit interval spans the threshold. A required GPA with no denominator instead displays **GPA not yet established** and explains why.
- **No minimum required:** the threshold is blank or zero. This creates no extra condition requiring a GPA denominator and never displays an undefined GPA as zero.

An approved reduction shows the effective minimum and the original **published minimum** from the selected version. A later draft or publication cannot replace those displayed facts. Minimum exceptions remain specific to the approved degree version and pursuit; publishing another degree does not silently copy an exception.

For an exact earned-credit shortfall, the card subtracts earned credits from the effective minimum. A recorded review or graduation evaluation uses the figures captured for that review. Missing totals and ranges do not produce an exact shortfall. Pending grades do not predict future earned credit.

When the institutional credit range crosses the residency minimum, the comparison explains why the result needs review. If even the upper bound falls short, it shows the smallest possible shortfall. An unavailable range identifies missing evidence. Staff, students and readers of saved reviews see these explanations from the same reported values.

The earned credit, cumulative GPA and overall GPA cards link to contributing work when the review has an exact total and supporting records. A tied repeat can show multiple records for one contribution. Use the return button to restore your previous work filter and page. These controls use the open review.

For each GPA with verified inputs, compare GPA credits with quality points. The cumulative GPA uses institutional attempts. The overall GPA follows the retained transfer rules. A review with no GPA credits explains why the GPA is unavailable. A recorded review keeps the original figures after a grade correction.

When a residency minimum and recorded work are present, **Review coursework for residency** opens the local work table and focuses its heading. Compare **Credit origin** with **Credit treatment**. An institutional attempt can be pending or excluded by repeat rules. Missing origin stays in review. **Return to the residency minimum** moves focus back without reloading or losing the current page. The minimum retains the range when tied attempts leave the contribution unresolved.

In **Credit/GPA treatment and pending work**, use **Filter recorded work** to inspect pending grades, unused completed work, proposed placements and alternatives, other outcomes or credit origin. Each available choice shows its count. The table separates attempted credits, recorded earned credits and proposed placement. A change starts on the first page of matching work. Returning from the residency minimum retains the selected filter and page within the same review. Filtering uses the records already loaded and leaves the minimums unchanged.

Minimum checks are independent components. A known cumulative GPA can be displayed alongside an unavailable overall GPA or earned-credit total. Supported [shared-course shortages](student-course-placement.md#shared-course-shortages) now identify competing groups directly in this same review; the detailed group view reuses those explanations without another input request. There is no aggregate “eligible to graduate” result. Meeting these minimums does not establish course-group, specialization, residency-policy or final award completion.

## Why calculations need review

When the retained GPA rule selects the latest eligible attempt, **Credit/GPA treatment and pending work** and the staff contribution cards identify the date used to compare each competing attempt. **Affected coursework** distinguishes an absent period start from a known completion date. An original section publication keeps its own start even if the schedule later changes. Under completion ordering, an attributed completion correction can change the comparison. An unrelated posting date or grade correction cannot supply a missing date.

Staff degree/specialization reviews, temporary audit results and owner-only portal progress share a **Why calculations need review** section. It separates earned-credit, cumulative-GPA and overall-GPA blockers: missing retained calculation choices, unknown grade definitions, unknown or differing grading publications, missing repeat-ordering choices/dates, ambiguous repeat weights and numeric limits. A missing actual completion date and a missing source-period start have different guidance under the retained ordering choice. No current default, local posting-term label or correction timestamp fills a historical gap.

Expand **Affected coursework** to inspect only records explicitly marked with that blocker. Twenty-record pages show captured course/term labels, recorded grade evidence and completion dates, with keyboard controls and focused paging status. Other records whose contribution is merely undetermined are not blamed for the missing total. Policy-wide and numeric-limit issues can appear without identifying individual coursework. Known pending grades remain distinct from unavailable grade evidence.

The shared presenter filters the captured response only: no extra query, replay, allocation search, external service, browser storage or academic decision. Portal issue metadata is restricted to known scopes/codes (at most 24 entries); identities, reasons, actors and raw history remain excluded. Unknown metadata fails closed. Component reviews retain their own policies and independent results. The section does not supply partial totals, change academic facts, establish grading conversion, resolve missing history or determine graduation eligibility.

An earlier transfer without grade evidence requires registrar review even if its recorded
earned credits and quality points are zero. It is not included in **awaiting grade** counts.
Independent staff component reviews keep otherwise known cumulative GPA while withholding
unavailable totals and definitive placements. A combined review with unresolved component
inputs stays unavailable, including in the owner portal, and cannot be recorded as a complete
combined observation. Use the attributed transfer-award correction workflow to resolve genuine
evidence; do not invent a grade or overwrite earlier academic facts. A later current calculation
does not replace an earlier recorded review. Ordinary historical readers return its original
accepted summary; controlled reproduction reports a difference if the current calculation no
longer matches, without changing that observation or any credential decision.

## Next steps for this review

Expand **Next steps for this review** for local guidance based on the same captured result. It points to earlier-history checks, changed matriculation context, unavailable minimum checks, known shortfalls, course-group placement, pending grades and unused completed work when those conditions are present. An unavailable or limited review offers a controlled-review path without interpreting partial academic facts.

Student progress guidance stays inside etsis by project direction. The guide does not load more records, call an AI service, recalculate totals, recommend specific courses or save decisions. Catalog-authoring AI permissions do not authorize sending this review to a provider. Returning from contribution or placement views reuses the same guidance and snapshot; **Refresh degree progress** obtains a new result. Even when displayed minimums and group placements are satisfied, the guide directs staff to verify remaining institutional requirements with the registrar rather than declaring graduation eligibility.

### Dockable local guide

In the staff **Degree progress review**, choose **Open degree progress guide** for contextual explanations and links to the detail already captured in that review. Topics cover next steps, credits/GPA, course placement, unused/pending work and what the review can confirm. This is local guidance, not an AI conversation: it makes no provider calls, discovers no additional records and saves no academic decisions.

**Move guide left/right** changes both the visible position and reading order. Narrow screens stack the guide before or after the review. Topic selection and movement work with the keyboard; **Escape** inside the guide closes it and returns focus to its launcher. Escape elsewhere retains the existing close-review behavior. The inline **Next steps for this review** and the guide reuse the same list, without duplicate guidance.

Detail links reuse the captured contribution and course-group results. Returning to degree progress restores the guide's topic, position and focus. **Refresh degree progress** requests a new authorized review and starts with the guide closed; closing the review removes the guide. Its state stays in the open review's memory, with no browser storage, persistent cache or new endpoints. No migration or permission grant is added. The guide does not declare graduation eligibility or treat a verification/search limit as an academic failure.

The guide is shared with the student portal. Staff access still uses the existing student/program scope; portal access strictly verifies ownership, including when the account also has staff privileges. Guidance for other workflows remains on the roadmap.

## Inspecting the same result

**Inspect credit and GPA contributions** shows each current record's earned-credit, cumulative-GPA and overall-GPA treatment. Transfer exclusion in the cumulative column describes the institutional-only scope; it does not claim that the institution's overall transfer policy excludes transfers. Contribution cards page 20 records at a time.

## Unused and pending work

**Review unused and pending work** opens the same contribution workspace with local filters:

- **All work:** every current record in the captured review.
- **Unused completed:** completed passing records not used in the proposed complete course-group plan. A different valid plan may use different courses. This is not a decision that these courses are unnecessary, excluded from a degree or excluded from earned credits/GPA.
- **Awaiting grades:** known ungraded institutional attempts with no completed award or quality points. The summary totals their recorded attempted credits across all posting terms, including repeated attempts; it does not predict future earned credits, repeat-policy winners, GPA or current-term enrollment load.
- **Placed or alternatives:** records supporting proposed group placements, with tied evidence alternatives identified. An alternative is not a uniquely chosen award, and group placement does not create another overall credit/GPA contribution.
- **Other outcomes:** non-passing work, late drops, voided transfer awards, unavailable grade evidence and records without a completed earned award. These are not silently relabeled pending or unused completed courses.

Unused/placed filters are unavailable unless the combined group search found a complete supported plan. Infeasible, interrupted, unsupported and needs-review outcomes return no speculative placements or unused-course count. Independently known pending-grade facts remain inspectable. Zero-credit passing completions can still be completed work; count labels refer to academic records rather than deduplicated course identities or credit awards.

When the review spans several posting terms, **Posting term** narrows the local work list. It does not change the degree minimums, calculated GPA, original all-term pending summary or group search. Each card identifies whether its posting-term label was retained; missing labels are not replaced from today's calendar. Filters, term changes and paging reuse the same captured read and reset paging when their scope changes. No additional request or event replay is performed.

Known ungraded attempts remain distinct from recorded grades whose retained definitions are unavailable, and from unexplained quality points. Such unknown evidence does not enter the pending total. A numeric limit leaves that total unavailable rather than returning a partial amount or zero. Failed input verification still returns no partial work review.

The workspace retains keyboard access, pressed-state filter labels, focus after filter/term changes, narrow-screen reflow and escaped course/group labels. No work is stored in browser storage or used to authorize a later academic mutation.

## Recorded grades and supporting coursework

The contribution review now includes each accepted record's grade code, per-course grade points and recorded earned-credit amount, separately from overall credit/GPA treatment. Unknown definitions and pending institutional grades stay distinct; known zero-point grades do not become unknown. Unretained posting-term labels are withheld instead of borrowed from today's calendar. No grading maximum or completion date is guessed.

Within **Inspect course-group placement**, each proposed placement has a [Supporting coursework](student-course-placement.md#supporting-coursework) drilldown with its recorded grades, terms, source and completion-date evidence. The owner portal offers the same view under **Course-group details**, and its work table includes recorded grades and award credits. Tied alternatives remain separate choices for inspection; multi-award pools retain their own twenty-record pages. These inspections perform no new read/replay, policy calculation or write. Temporary draft/published audit tests reuse the same evidence.

Portal evidence links use only positions in that response's curated work array. They are neither database identities nor inputs accepted by any command, and they are never persisted. Mapping rejects missing/duplicate records, invalid evidence options and more than 20,000 supporting references over at most 200 work records. Grade/scale IDs, raw work/stream IDs, reasons, actors and raw rule expressions remain private. Ownership is checked before and after the canonical read; staff use their existing authorized workspace. Earlier captured reviews remain unchanged when a fresh review includes a later grade correction. Issued documents and authoritative history are unaffected.

Recorded grades marked **Unchanged grading re-publication verified** retain their original publication. The review has verified the entire earlier/later definition within that same scale identity; it has not converted the grade or substituted today's grading policy. Changed score bands, points, credit/GPA flags, different scale identities and unknown references remain review issues. See [grading re-publication safeguards](grading-scale-setup.md#unchanged-re-publications-in-degree-reviews).

## Applied requirement checklist

When course-group placement is complete, **Inspect course-group placement → Inspect group …** shows [actual group quantities and per-card coverage](student-course-placement.md#applied-requirement-checklist). Card totals use only their eligible awards, not the whole group's credit total. Overlapping cards and shared groups do not create extra earned credits or GPA. Waived course obligations remain separate from actual completed work. Unknown or incomplete plans display no applied checklist or substituted zeros.

The student portal offers the same group quantities and a **Requirement checklist** on demand. Opening it or paging its twenty-item list uses the captured review, with no extra request. Student responses contain numeric coverage and requirement kinds; internal rule/work/course identities, saved predicates, approval reasons and actors remain withheld. The checklist is an explanation of a proposed plan, not a retained audit or graduation decision.

## Inspecting group placement and refreshing

**Inspect course-group placement** opens the [existing placement review](student-course-placement.md) from this same captured result. Staff can inspect group quantities, retained named-course lists, waivers, approved substitutions, grade floors, repeat/sharing treatment and equivalent evidence alternatives. Returning to degree progress does not rerun the read.

Each group's [Named-course review](student-course-placement.md#named-course-review) now connects its retained named requirements to matching attempts, including pending and insufficient-grade work, while keeping course options and waivers separate. The student portal exposes the same inspection with private response-local evidence links. Matching eligibility remains distinct from a complete proposed placement.

The placement review also [explains clear shortfalls](student-course-placement.md#understanding-shortfalls) in eligible credits, distinct-course quantities and named/choose evidence. These optimistic evidence bounds do not assign partial placements or declare groups complete. Missing/conflicting inputs remain needs-review outcomes.

When a saved rule cannot establish whether potentially eligible work matches, a
missing recorded pursuit start or sending institution also appears in the review
guidance. Confirmed exclusions, such as a recorded sending institution outside
the published list, still support a known shortfall.

A course that the saved rule definitively excludes requires no grade comparison
for that card. A potential match with an unresolved grade scale stays in review.
Saved reviews retain the calculation used at acceptance for later verification.

In the student portal, open **Course-group details → Saved course rule checks** for the
selected group. Each entry identifies the recorded course and requirement number, with the posting
term and grade when retained. The result shows a match, an exclusion, or missing course information.
The check uses the publication attached to that attempt. Two attempts at the same course can have
different results. Grade, credit, repeat and placement checks still apply independently.
Filter the list by requirement, course match or both. Choose **Missing information** to find checks that need registrar review. Each check shows recorded grade points and credit origin when known, with any retained card minimum and origin restriction. **Clear course check filters** restores the full list. Paging and filtering use the opened review. Saved rule definitions and internal identities stay private.

**Refresh degree progress** requests a fresh review after registration, grade or approval changes. A grade correction changes refreshed current calculations; it does not mutate a previously returned snapshot. The snapshots are not retained audit evidence and must not be reused for a later command as if the student were still locked.

### Review a missing or different course publication

In the student portal, open **Degree progress guide → What should I review next?**. The guide
distinguishes an unavailable course publication from a recorded publication that differs from
the selected requirement. Ask the registrar to review the retained evidence for the affected work.

When that evidence identifies a missing publication, authorized staff can open the student's
transcript, select **Review final grade** for the affected work, then choose **Review course
publication**. Select the verified publication, enter the reason and supporting evidence, and
confirm the reviewed acceptance. A new progress review uses the accepted reference. The earlier
grade, enrollment, and financial decisions remain recorded. If the evidence cannot establish
the earlier publication, the work remains unresolved.

In **Named-course review**, expand the matching attempts. Each approved attempt distinguishes a substitute course from an accepted publication of the same course. The comparison uses the actual course references retained with the work and requirement. An approval can apply even when a grade or other requirement still prevents placement.

When the work already identifies a different publication of the same course, authorized staff
can open **Degree requirements → Student exceptions → Approve an exception → Accept course
publication** for the selected pursuit. Choose the curriculum course and the exact publication
recorded for the student. Document the evidence, review the exception and approve it. If the
confirmation is lost, use **Retry original request** to recover the decision.

Refresh degree progress to check placement. The exception applies to this pursuit and leaves
the recorded work and charges unchanged. The placement identifies a reviewed publication
acceptance for the same course. A placement using a different course is shown as an approved
alternative. To withdraw an acceptance, choose **Review revocation**, enter
the reason, then prepare and confirm the revocation. If no other approval covers the publication,
the next progress review flags the difference again.

Earlier unknown history and a changed matriculation cohort have explicit notices. The review checks available surviving sources, not absolute completeness of the historical archive. Missing historical equivalence, unsupported group rules and incomplete search results remain visible. A group search limit can leave independent minimum comparisons available, while returning no speculative group placement.

### Review a missing completion date

When a course group requires work completed during a specified window, the progress guide can
show **Review actual completion dates**. Ask the registrar to verify when the work was completed.
The retained course-group rule uses that date. A posting term alone cannot establish it.

With verified evidence, authorized staff can open the student's transcript, choose **Review final
grade** for the affected work, then **Review academic dates**. Enter the completion date and reason,
review the change, and confirm. Refresh degree progress to evaluate the retained window again.
The review continues to use the original grade and awarded credits, and the staff reason stays
private.

## Find sections for a missing named course

In an active owned pursuit, **Course-group details → Named-course review** offers **Plan registration for …** and **Find sections for …** for an unwaived named course with no matching recorded attempt. The first opens the signed-in registration planner filtered to that exact course. The second opens public course discovery. Similar course codes do not supply substitute results. Course options remain choices; neither link instructs the student to take every named option. Closed pursuits and waived courses receive neither link.

When a plan is infeasible and every matching attempt is nonpassing or below the applicable grade minimum, the original course links are also available. This includes an approved substitute below a card minimum. The student sees a reminder to check grade and repeat rules with an advisor. An unresolved grade, pending attempt or eligible match suppresses this additional guidance. A corrected qualifying grade removes the prompt on refresh. This does not approve a repeat or change earned credit.

An **Approved alternative** appears beside its named requirement with the label from the approved
publication. Before taking that course in the selected active pursuit, students can plan registration
or find sections for the alternative directly. Registration uses the selected current section.
Refreshed degree progress checks the publication attached to the resulting attempt. Revoking the
approval removes the alternative from current guidance and preserves existing enrollments.

The public URL contains only the public course reference, without student, pursuit, academic-record or approval identities. Search and paging retain that course filter; **Show all courses** clears it explicitly. An unavailable offering produces an explanatory empty result. **Review & register** carries the exact selected section into registration, where **Show all sections** clears that filter. Current offerings and their academic definitions remain separate from the retained curriculum's qualification rules.

In the registration planner, the exact course remains selected during term and text searches, paging and retries. **Show all courses** clears only the exact course filter and keeps sections already added to the schedule. The link and catalog requests carry no student or pursuit identity. Choose an owned pursuit explicitly when more than one is available, then use the existing registration or schedule review for eligibility, meetings and charges.

The registration form loads owned active pursuits in twenty-record pages. A sole fully loaded choice may be selected automatically; multiple choices require an explicit **Program pursuit for this registration** selection. Changing it invalidates the previous review. Eligibility and prerequisites use the selected pursuit, and accepted coursework is attributed to that pursuit. Registration preserves the existing [primary-program term-account billing policy](tuition-invoicing.md); selecting another academic pursuit does not switch fee rules. Confirm only after reviewing current eligibility, timetable and actual proposed charges.

Refreshing progress after registration shows the recorded attempt as awaiting a final grade and removes its missing-course discovery link. Registration does not award earned credit, establish a passing grade or certify that today's offering will satisfy every retained requirement. These navigation links create no academic decision; actual registration continues through the protected review and atomic confirmation workflow. A fresh attempt to register an existing enrollment cannot change its pursuit attribution.

## Consistency, bounds and privacy

The workflow verifies owner or `sis:student:read` access and the student-program scope before collection and before returning. Selected requirements, approved exceptions, academic inputs and required chronology share the existing 400-page/2,000-event replay allowance. Academic input discovery remains capped at 200 distinct sources; placement preparation/search retain their existing fixed bounds. The two GPA scopes use the same already-resolved attempts, so they add no second academic discovery or chronology replay.

A read failure or preparation/replay limit returns no partial minimum cards, contribution records or group plan. A corrupt/mismatched source produces a safe registrar-review error after the read transaction aborts. Requests cannot supply alternate minimums, GPA scopes, selected policies or larger work budgets.

Browser requests retain CSRF protection, private/no-store responses and debug suppression. Early-drop references are checked internally and omitted from current counts, contribution records and returned placement evidence. Raw events, actors, reasons and internal source references are not returned. Drilldowns use memory in the open review, with no browser storage or persistent result cache.

Private POST endpoint: `/sis/students/{student}/programs/{assignment}/degree-requirements/progress/`.

No migration, stored policy/event conversion, new event table, academic write or retained evaluation is introduced. Full historical equivalence/chronology coverage, specialization/exclusion rules, controlled retained evaluations and graduation decisions remain on the [roadmap](development-roadmap.md).

## Student portal

**My campus → Degree progress** (`/portal/student/progress/`) offers the signed-in student's own program pursuits, including closed pursuits and any separately recorded additional pursuits. A combined dual-degree program can remain within one pursuit. Program/entry-term labels distinguish choices. Choices use indexed 20-record pages without academic replay; selecting a pursuit requests one bounded review through the same canonical `DegreeProgressService` used by staff. The portal does not implement a second GPA, repeat or placement calculation.

The student view shows retained degree/year/version context, general minimum comparisons, approved minimum reductions, group quantities and a complete proposed placement when available. Unknown GPA or missing evidence remains unavailable, not zero. Read/search limits do not produce partial totals or a speculative group plan. Earlier-history and changed-cohort notices remain visible. These are current, non-retained reviews of available sources; closed-pursuit access does not turn them into historical graduation results.

The shared dockable guide opens group details and locally paged academic-work treatment from the captured result. Contribution rows show retained course/term labels, academic state and independent credit/cumulative-GPA/overall-GPA treatment. They omit internal identities, approval reasons, actors, raw rules, event payloads and alternative-source references. Staff reasons and raw requirement grammar never enter the student response. The view does not certify degree completion or permit academic changes.

The Grades screen links here for GPA rather than adding raw transcript rows in JavaScript. The removed calculation could ignore retained repeat and transfer policies. Grades and assignment-score views otherwise retain their existing workflows.

Private, CSRF-protected POST routes:

- `/portal/api/students/{student}/degree-programs/` — owner-scoped pursuit choices, with an optional ULID cursor.
- `/portal/api/students/{student}/programs/{assignment}/degree-progress/` — one owner-scoped review. Requests cannot override requirements, policy or replay budgets.

Ownership and assignment scope are verified before and after the read. Broad staff/super authority does not bypass portal ownership; staff review other students through the authorized workspace. Routes retain private/no-store responses and debug suppression. No provider call, browser storage, academic write, new grant or migration is introduced.

## Return from advising to degree progress

After opening a program review, choose **Review check-ins for this program** or **Review appointments for this program**. Each opens the existing advising panel for the selected pursuit. **Return to degree progress** puts keyboard focus back on the shortcut. You can revisit an unfinished response or appointment change without discarding the draft. Switching programs still checks for unsaved work.

## Recover owned pursuits and private program views

Each page must match the student and requested cursor. A continuation must point to the last pursuit returned. The portal checks the student, pursuit and active or closed status before showing advisors or standing. A degree report carries a SHA-256 digest of the requested student and pursuit so the browser can match the report without adding either raw identifier to it. The server verifies ownership independently. A mismatch clears the whole selection, including any other panels still loading. Choose **Refresh program pursuits** to start again.

**Degree progress** loads the signed-in student's pursuit choices before requesting any academic review. **More program pursuits** appends another twenty-row page; the browser keeps a window of at most five loaded pages, with **Previous program pursuits** for earlier choices. **Refresh program pursuits** starts a fresh list. Failed list reads expose **Retry program pursuit read** for the exact uncommitted cursor. Earlier choices stay disabled until that read recovers. A return from a selected program reloads its source page and restores focus to its Review button, or Refresh if the pursuit no longer appears; repeated failed returns retain that focus target.

From a verified standing record, **Open Degree progress** focuses the original pursuit's Review button. If it is on an older page, continue with **More program pursuits**. No academic review opens until you select it. If the pursuit is no longer listed, the portal does not substitute another pursuit.

Select **Review progress** for one exact owned pursuit. Degree progress, advisor information and standing load independently, with a separate retry for each temporary failure. A slow advisor or standing read does not delay the degree review. Unknown requirements, incomplete inputs and work limits retain their existing explicit outcomes. A read-only degree refresh preserves that same pursuit's unfinished advising response or appointment proposal. **Refresh program review** replaces the complete selected context and honors its leave guard.

Opening **Graduation & credentials**, **Recorded reviews**, another pursuit or the program chooser first checks the active advising workflow. Unsaved wording requires deliberate discard. An uncertain response, booking or cancellation and its required current read must recover through the original request before the context can change. Accepted replies and original IDs remain with their existing working workflow. Graduation and recorded-review readers replace the prior advising panels rather than leaving those controls attached to a different view.

Temporary graduation or recorded-view failure offers **Retry selected program view** for that same student and pursuit. The existing private readers still distinguish a current credential, retained graduation evaluation and recorded degree observation; opening them creates no new decision or calculation. Current and historically meaningful facts retain their original source contracts. Earlier reader callbacks cannot deny or alter a replacement read, and an obsolete dependent load callback cannot clear a newer degree result.

Denied ownership or malformed bounded context clears all pursuit choices and selected private details, including advising controls and dependent readers. Refresh checks current access again. Closed, detached, replaced and exited controls cannot restore details or start another request. Each owner request retains the session's canonical student and selected pursuit, framework CSRF, private/no-store transport and debug suppression. No draft, proof or academic result enters browser storage.

The [owned-pursuit completion qualification](student-browser-qualification.md#owned-pursuit-navigation-and-private-academic-views-completion-bundle) connects genuine charged registration, booking, owner follow-up/cancellation and private read recovery to retained degree observations and credential history after later protected decisions. Actual doubled text, 320-pixel reflow and keyboard recovery are checked across campus themes. The canonical degree engine, protected writers, original receipt contracts and single journal are unchanged. Wider academic policy, retention/disposition and independent institutional acceptance remain open; Pell remains separate.

## Assigned specialization review

Staff can open **Students → a student → Student programs → Specializations → Requirements for … → Review specialization progress** after assigning published requirements. This full-width review compares current verified work with that exact specialization publication. It uses the same `DegreeProgressService` and evaluator as degree progress and runtime authoring trials; it does not run a second GPA or placement algorithm.

The heading names the specialization and retained publication. General credit/GPA minimums, course-group placement and per-record contribution explanations are available. **Inspect course-group placement** and **Inspect credit and GPA contributions** use the captured result without collecting work again. **Refresh specialization review** explicitly requests a fresh comparison; **Back to specialization requirements** returns to the assigned requirements. A grade correction affects a refreshed comparison while the earlier returned result stays unchanged.

This is an **independent component comparison**. It includes approvals for that exact specialization assignment and pursuit-wide course waivers. It does not decide whether a course may also satisfy the degree or another specialization. Credits/GPA displayed here are not added to the degree's totals. The interface explains these limits and does not declare combined curriculum completion or graduation eligibility. The ordinary degree review continues to apply its existing approved exceptions. Use the [combined curriculum review](#combined-curriculum-progress) for the published program sharing policy and joint placement. Reviewed component exclusions apply in the combined review.

Student-read staff (`sis:student:read`) may run this review without catalog-management or degree-assignment authority. The student-program scope and original staff actor are checked before collection, after waiting for the lock and before returning. This staff endpoint does not add student-portal access. Closed pursuits remain readable. A changed cohort shows the earlier retained requirements with an explicit notice to review the student's specialization setup. Removing a choice removes its current assignment; a pending screen then reports that requirements need assignment rather than falling back to a degree or newer specialization publication.

Selection/status history, retained requirements/groups/courses, academic work and chronology consume one shared 400-page/2,000-event allowance. Inconsistent history or exhausted preparation limits return no partial minimums, records or placements. The existing bounded group-search outcomes retain their own distinctions. Requests cannot choose an alternate requirements version, policy, exception set or larger read allowance. The endpoint is private, CSRF-protected and suppresses debug collection:

`POST /sis/students/{student}/programs/{assignment}/specializations/{specialization}/requirements/progress/`

The review writes no academic event, audit result, receipt or projection, makes no external-provider calls and uses no browser storage. No database migration or permission grant is needed. Fictional integration checks cover retained publications, corrections, missing/removed assignments, cohort changes, closed pursuits, current authority/actor checks, shared limits, corrupt projections and unchanged records. Actual provider/router checks cover private responses and CSRF; browser checks cover keyboard refresh, captured drilldowns and narrow-screen accessibility.

## Combined curriculum progress

From **Students → a student → Student programs → Degree requirements**, choose **Combined curriculum progress**. This on-demand staff review checks one pursuit's selected degree and all selected specializations together. It does not run on directory or record page load. Select degree requirements first, record the specialization choices against the retained program publication, then assign an exact requirements publication to each selected specialization.

The program's published component-sharing choice governs the joint search. **One component** reserves an actual course for one component, while allowing that component's own published group-sharing policy where applicable. **Multiple components** permits intentional overlap without overriding either component's internal group restriction. A course group reused by a degree and specialization remains two separate curriculum occurrences, even when both reference the same library identity; each retains its own selected publication, grade floor and policy context. The search can backtrack to reserve a sufficiently graded course for a more restrictive component.

The summary identifies the retained sharing rule and whether a complete combined course-group placement was found. **Inspect degree component** and **Inspect specialization … component** open their minimum checks, group placement and contribution detail from the captured result. Those drilldowns make no additional academic requests. **Back to combined progress** preserves that result. **Refresh combined review** explicitly obtains a new authorized comparison; a grade correction changes a refreshed review without changing the earlier returned array. If no joint plan exists, component screens show no independently feasible partial placement as a completed requirement.

**Shared-course shortages** names supported groups that compete for the same eligible work under the retained sharing policies. It explains minimum credit/course contribution shortages and links directly to each affected captured group. Returning restores the joint review without another request. These are requirement uses, not extra earned credits/GPA or a recommended number of new courses. The bounded analyzer is shared with the existing [placement explanations](student-course-placement.md#degree-and-specialization-shortages); the absence of an explanation does not establish feasibility.

Each component is prepared under its own retained grading and repeat policies. The service collects academic work once; the degree component still provides the ordinary degree-wide credit/GPA comparison. Specialization comparisons do not create additional earned credits or quality points, and their displayed figures must not be added to the degree's figures. General minimum checks remain distinct from structural group feasibility. No combined result declares graduation eligibility or complete historical-archive coverage.

Existing degree substitutions, course-publication approvals, group placement preferences and minimum reductions remain scoped to the selected degree and its approved references. A course waiver for this student-program pursuit removes that required course across the degree and specialization groups without creating credit, GPA points or a group-quantity reduction. Specialization substitutions, publication acceptances, group placements and minimum reductions use the same approval service with exact assignment scope. [Reviewed course routing](student-degree-exceptions.md#specialization-exceptions-and-course-routing) excludes the course from other components without changing earned totals. A changed routing context requires registrar review before another combined placement.

All components must agree with the pursuit's retained program publication and academic year. A changed cohort, an unversioned/mismatched program reference, an earlier program publication without a recorded sharing rule, an unassigned selected specialization or unresolved component inputs stops the combined review with an actionable notice. Today's settings and newer publications never fill historical gaps. Closed pursuits remain readable as current comparisons, not retrospective graduation decisions. An optional program with no selected specialization may be reviewed as degree-only; a required specialization selection is never inferred.

The service holds one student lock and shares the existing 400-page/2,000-event allowance across degree/exception/choice history, retained definitions, academic inputs and required chronology. Preparation keeps the existing numeric, evidence and rule-check limits; the combined normalized problem allows at most 25 group occurrences, 200 course resources, 5,000 eligible choices and 20,000 evidence/card references. Search uses one fixed shared step budget. Read/preparation/search limits or corrupt evidence return no partial component results. Unsupported component inputs produce a review notice, not an academic failure. When verified work simply cannot satisfy the joint group constraints, known minimum comparisons remain available alongside empty proposed placements.

The group and progress evaluators now prepare evidence once and finish the review from the joint result. Temporary group-occurrence aliases exist only inside the normalized search; returned component details restore the actual library identities and retained publication references. Preparations are request-local, mask debugging/JSON output and create no persistent cache. The complete joint plan and each restored component plan are validated against the eligible captured choices before presentation.

Private, CSRF-protected staff endpoint:

`POST /sis/students/{student}/programs/{assignment}/degree-requirements/combined/`

It requires `sis:student:read`, verifies the pursuit belongs to the student and rechecks the original actor/current authority after waiting and before returning. Catalog-authoring and assignment permission alone grant no read access. The endpoint suppresses debug collection, returns private/no-store responses and accepts no client-selected definitions, sharing overrides, academic inputs or larger allowances. No student-portal combined endpoint is added. Raw event envelopes, protected reasons and actors are omitted; browser detail stays in the open review's memory without browser storage or provider calls.

No migration, event append, receipt, stored result or projection change is introduced. Fictional checks cover sharing/no-sharing feasibility, reused groups and distinct grade floors, one inventory collection, pursuit-wide waivers, retained policy after later publications, corrections, missing assignments, changed cohorts, closed pursuits, stale actor/permission boundaries, corrupt projections, bounded failure and unchanged academic/financial history. Actual provider/router checks cover CSRF/private responses, and browser checks cover captured navigation, literal text, keyboard access and narrow-screen accessibility.

### Student portal degree and specialization progress

**Student services → Degree progress** uses the same verified curriculum input boundary and joint evaluator. A pursuit with selected specializations shows **Your degree and specializations**, then a card for each component. **Review …** opens its captured minimums, group details and work explanations; **Back to degree and specializations** returns without another request. **Refresh progress** collects a new review explicitly. No current or final audit result is saved.

When a joint review has a supported shared-course shortage, the same explanation offers **Inspect …** buttons that open and focus the affected course-group details. These links use positions within the captured response and perform no extra academic request.

Shortage explanations examine progressively larger subsets of connected groups. A notice explains when the 512-comparison limit leaves combinations unchecked. Saved reviews retain the calculation used at acceptance. Earlier reviews still reproduce their original four-group limit for these additional checks. **Shared coursework review** can appear without a numeric shortage when the joint search found no complete placement but these explanation bounds did not identify its cause. Ask the registrar to review the retained rules; this does not mean requirements are complete or prescribe extra courses. See [shared-course shortages](student-course-placement.md#shared-course-shortages).

The portal verifies the signed-in owner before and after the read; staff permissions do not select another person's student record through this service. Each component passes through the existing student response projection, withholding internal requirement/work/course/approval identities, routing fingerprints, protected reasons and raw rule grammar. Course labels, explanations and response-local evidence links remain accessible. Credits/GPA figures are never added across component cards. Pursuits without selected/required specializations retain the familiar degree-only screen. A required missing specialization or unresolved routing/curriculum context prompts a registrar review instead of presenting partial completion.


### Individual group shortages in the portal

Within **Course-group details**, **What current work can support** explains known group credit/course shortages using the captured review. Open **Requirement availability** for a locally paged comparison of each retained card. The [availability guide](student-course-placement.md#student-group-and-requirement-availability) explains the counts, credit bounds, waiver treatment and limits. These views also work within a selected specialization; they do not repeat academic reads or save an audit. Unavailable inputs remain unknown, and feasible plans use their applied checklist for card completion.

The authoring test screen can now [compare exact assigned publications with approved exceptions](degree-audit-builder.md#test-with-current-approved-exceptions) through an explicit opt-in. It delegates to this same reader rather than implementing separate exception or GPA rules. Single-component tests remain independent; combined tests require all assigned components and retain published program sharing and course routing. All tests remain transient, with no retained evaluation or graduation decision.


## Major and minor components

[Program-owned major/minor roles](program-publication.md#majors-minors-and-curriculum-component-types) now carry through the same selected component publications, exceptions, sharing rules and combined allocation. Staff and owner cards name the retained role; they never look up today's draft to label an earlier selection. A required major must be selected under the retained type limits before a combined review can proceed, including the owner degree-only shortcut. Independent component inspection remains explicitly independent. No new credit, GPA algorithm, retained evaluation or credential decision is introduced. Earlier unknown types stay unknown.


## Retained curriculum ownership

Combined curriculum cards and staff component drilldowns show the responsible department and its school/college from the component's exact retained program publication. An English major and History minor can therefore show different departments within the same broad degree. A later reference rename or departmental move does not change those assigned labels. Explicit unassigned ownership remains distinct from **Not recorded in this publication** for earlier publications. Students receive codes and titles without internal organization identifiers. These are academic responsibility labels; they grant no staff access and change no credits, GPA, placement or sharing rules. See [organization setup and publication](program-publication.md#departments-and-curriculum-ownership).

For [jointly owned components](program-publication.md#joint-department-ownership), the same captured cards also show **Additional responsible departments**, including each department's own retained college. They reuse the existing private progress response and local drilldowns. A newly published empty list displays **none**; an earlier publication lacking the list displays **not recorded in this publication**. A later draft edit cannot replace those labels. Student views omit internal department/school identifiers, perform no additional organization fetch and store no curriculum data in the browser. Joint owners do not create additional components or change academic calculations.


### Retained program department ownership

The degree card and its local drilldown also show the program's primary and joint departments, including each department's own college, from the exact program publication retained with the assigned requirements. Staff single-component reviews carry the same program context. These owners are separate from the displayed major/minor owners and from the program's administrative school/college. Current organization edits cannot replace the assigned labels. Students receive codes/titles without internal organization IDs; no additional organization query or browser storage is used. New explicit empty lists mean **none**. Earlier publications and frozen progress reviews retain absent ownership fields, preserving their original meaning and reproduction hashes. See [whole-program setup](program-publication.md#whole-program-joint-department-ownership).

### Retained required-major relationships

Combined cards show **Requires major: …** from each selected component's exact retained program publication. Staff component inspection uses the same retained relationship. A linked concentration, track or specialization must be selected together with its required major under the retained overall/type limits before the joint review proceeds. Choosing or evaluating the linked component does not assign missing requirements automatically. Current reference renames or changes do not relabel earlier selections or assignments. The student's private response exposes required-major codes/titles without their internal identifiers. Explicit independent relationships remain distinct from earlier unrecorded relationships. Course allocation, sharing, credits, GPA and credential authority retain their existing rules. See [required-major setup](program-publication.md#required-major-relationships).

### Incompatible curriculum choices

The program's [published incompatible pairs](program-publication.md#incompatible-curriculum-choices) apply beside overall/type limits and required-major relationships. In the registrar's selection editor, both choices stay checked when a pair conflicts; the explanation identifies the pair and review remains disabled until one is removed. The server enforces the same retained rules during selection and combined progress verification. A later draft or publication cannot invalidate the student's earlier accepted combination. Earlier missing policies remain unrecorded rather than acquiring today's exclusions.

The public program catalog explains code/title pairs from its separately chosen publication. It does not choose a major or determine which version applies to a student. These restrictions concern curriculum combinations, not institutional/transfer credit eligibility or allocation sharing. Existing degree requirements, exceptions, academic work and credential decisions remain independent.

## Coursework origin and completion eligibility

In **Named-course review**, expand a matching attempt to compare its actual completion date with the group's inclusive window, required pursuit start or earliest completion under an age rule. The review uses the retained dates for that calculation. A missing completion date stays unavailable even if a posting term is known. **Saved course rule checks** also shows these dates for the selected work.

Group cards and **Inspect group** now show the selected publication's credit-origin rule and optional inclusive completion window. The student portal displays the same policy without internal publication/record identifiers or staff reasons. Both institutional and transfer work are allowed by default. A group-specific exclusion does not remove earned credit from the independent overall total or prevent the record from meeting another eligible group.

**Named-course review**, academic-work requirement matches and saved-rule allocation distinguish a different credit origin, completion before/after the permitted dates, an unavailable recorded origin and an unknown actual completion date. An approved substitute is checked using its actual supporting award/attempt. Grade/publication compatibility, approved component routing, sharing and repeat treatment continue to apply separately. These origin/date rules create no grade, credit, waiver or graduation decision.

In **Academic work → Check requirement matches**, expand **Named requirement
checks** to see why the same work may qualify for one card and be excluded from
another. For groups with card-level origin or grade rules, the list shows each
card’s published position, credit origin, grade floor and result for the actual
work, including approved alternatives. The list shows up to ten cards per
match. Open **Degree progress** for the complete placement review.

When otherwise eligible work needs an actual date that is missing, the result requires review and returns no partial placement or numeric shortfall based on guessed dates. The local guide points staff/students toward registrar verification. Staff use the existing [reasoned completion-date workflow](academic-completion-dates.md) or [transfer academic details](transfer-academic-periods.md), then refresh progress. The correction retains the earlier fact; an already captured review stays a snapshot until deliberately refreshed. Known work outside the window is excluded from that group and may lead to a supported shortfall rather than a missing-evidence claim.

Only the retained group definition governs the review. Later working edits and publications do not alter an earlier student selection. The dates are fixed calendar boundaries, not rolling expiration or an inference from a term/catalog/event date. Temporary authoring tests share these rules and leave academic facts, assignments, charges and history unchanged. Full retained evaluations and graduation decisions remain separate roadmap work.

### Course-age requirements

A group may also retain a [maximum course age at pursuit start](degree-audit-builder.md#course-age-at-the-recorded-pursuit-start). Staff and student cards display the month limit, recorded pursuit start and inclusive earliest completion date. For a **2026-08-10** pursuit start and **60-month** limit, **2021-08-10** qualifies; an earlier completion does not qualify for that group. Shorter destination months use their last valid day. The rule does not expire work based on today's date and leaves overall credit/GPA treatment separate.

If the actual completion date or recorded pursuit start is missing, otherwise eligible work needs registrar review; no date is inferred from terms, catalogs, posting times or anticipated completion. The local guide identifies the missing evidence. Staff use the existing actual-completion correction or degree-requirements selection/review workflow, then refresh progress. Temporary tests use the same actual reference. A known age exclusion can support a shortage, while missing evidence prevents a partial plan. Pending and known failed work retain their own explanations.

The degree and selected curriculum components use the same recorded pursuit start. Later group drafts/publications leave already selected requirements unchanged. A recorded progress observation retains its earlier date context and result after later corrections; deliberately refreshed progress/new observations remain separate facts. This is not graduation eligibility or an automatic credential decision.


### Completion since pursuit start

A published group may [require actual completion on or after the recorded pursuit start](degree-audit-builder.md#completion-on-or-after-pursuit-start). Staff and student group cards show that rule and the inclusive start date. With a **2026-08-10** start, work actually completed on **2026-08-09** is excluded from this group; completion on the start date qualifies if the other retained rules are met. Degree and selected component requirements use one verified program-pursuit start. A later component assignment does not create a new reference date.

Known earlier completion can support a group shortage. Missing actual completion or a missing recorded start instead needs registrar review, with no guessed date or partial plan. The local guide directs staff to the existing evidence review and an explicit progress refresh. Posting terms and current program status do not substitute for those facts. Transfer work uses its actual retained completion date too; this switch does not establish graduated-program receiving-transfer eligibility.

Excluded work retains its awarded credit, grade and independent earned-credit/GPA treatment and may satisfy another eligible group. Named courses, approved substitutes and saved-rule matches share this rule, including temporary tests. Older absent or explicitly disabled rules leave this restriction off. A later group publication cannot replace the student's selected requirements.

A recorded progress review freezes the original rule, recorded start, actual completion evidence and result. Reproduction uses that frozen basis after a real completion correction; an original accepted confirmation retry still returns its earlier receipt. A correction invalidates an unaccepted review even when placement would still succeed. Fresh progress and new recorded reviews remain separate observations. This is a group eligibility rule, not a residency or graduation decision.


## Recorded progress reviews

Open **Student programs → selected pursuit → Degree requirements → Recorded progress reviews**. Staff with the independent **`sis:degree-audit:record`** duty and student-read access can choose **Record a new progress review**, enter a reason, review the captured summary and explicitly confirm. Reading progress, assigning requirements and authoring curricula do not grant this new duty; administrators must assign it deliberately. An unmet minimum or an infeasible placement can be recorded honestly. Recording a review does not certify graduation eligibility, award a credential, change academic credit or alter financial accounts.

The capture uses the exact assigned degree and selected component publications together, including applicable approved adjustments, course routing and published sharing rules. Complete the required curriculum selections and resolve unsupported/inconsistent placement inputs first. A changed cohort or missing required component prevents recording. The existing calculation/replay limits apply; a capture over **256 KiB** cannot be recorded, while ordinary current progress remains a separate reader. Available-source history gaps and unknown minimum/GPA results remain explicit rather than becoming a claim of complete historical coverage.

**Revise recorded review** preserves the entered reason. Current source changes, a different staff actor, revoked duty, expiry or changes during the required audit invalidate confirmation. The twenty-minute proof binds the reviewed source fingerprint, reason, student, pursuit, operation and actor. A failed confirmation leaves no partial event or index row. If a response is interrupted, **Retry original request** resends the same operation, revision, normalized reason and proof. Revision, Escape, close and return navigation remain locked until the original outcome and its actual retained-record read succeed; a failed follow-up read cannot unlock a replacement command. A definite command refusal permits **Revise recorded review** with the reason preserved. An already accepted operation returns its original receipt even after later academic changes or expiry. Deliberately revising starts a new review. Browser drafts and proofs stay in memory and delayed responses cannot replace a revised or closed screen.

**Check saved progress review** is available after an interrupted confirmation or follow-up read.
It reads the exact accepted observation without submitting the proof again. If the saved review
cannot be verified, the original retry remains available. It does not run a fresh degree evaluation.

Staff can keep the **Recorded progress reference** shown before confirmation. The same reference is
visible on the saved summary for authorized staff and student owners. In **Recorded progress
reviews**, choose **Find recorded progress review** and enter the reference under the original
pursuit. This opens the exact saved review without paging, including after closing the tab. A failed
read leaves the reference available for retry. Returning to the list reloads the originating page
and focuses the lookup. The existing read authority applies, and the lookup never exposes reasons,
proofs, or hidden historical coursework.

After recording, open the dated review from **Recorded progress reviews**. Students use **Portal → Degree progress → Recorded reviews · program · term** for their own pursuits. The same retained summary shows component labels and requirement versions, minimum comparisons, GPA results and group coverage counts as observed on the review date. It identifies unknown earlier history. The recorded date follows the institution's clock, with its original timezone preserved in protected event context; recording timestamps remain separately available. The listing uses five-row pages and displays actual recording times, not inferred submission or graduation dates.

Choose **Compare with current degree progress** on the saved review. It checks the same pursuit and displays the placement outcome and academic-record count for the saved and current calculations. If current progress needs review, the saved result remains visible. Retry a temporary failure from the same review. Changed registration, grades or requirements can affect the current calculation.

If a page or saved review does not load, **Retry recorded progress read** retries that exact page or review. **Back to recorded reviews** checks access again, reloads the page you came from and returns keyboard focus to the review you opened. Use **Previous recorded reviews** to step back one page or **First page** to start over. If the review is no longer on the reloaded page, the screen explains the change. The screen verifies the selected student and pursuit on both reads, the cursor on the list, and the reference on the saved review. Lost access or a mismatch clears the private details.

The connected degree-exception test records six reviews through the application, interrupts a continuation and a saved-review read, and verifies that the student can retry both, return to the same row and move back to the newer page. An unrelated account is refused, and the review reads leave academic and financial facts unchanged.

Opening a saved review verifies its original operation receipt and protected observation after the access audit. The list also verifies the sixth review before offering a continuation. If the receipt, observation, or selected student's identity cannot be verified, the read stops without showing a saved result.

The ordinary staff and owner readers intentionally withhold source/publication identities, private reasons and raw requirement grammar. Reviews saved since explanations were kept show completed courses in the [frozen readable audit](#explanations-in-saved-reviews) but never list in-progress registrations, so early-removed coursework cannot reappear through another reader. The underlying protected snapshot retains the full evaluated basis for controlled reproduction. A later grade, completion-date correction, early drop, exception or curriculum selection does not rewrite the recorded observation. Open **Degree progress** or **Combined curriculum progress** separately for a fresh current calculation; recording never automatically replaces an earlier review.

Each accepted observation is one **`DegreeProgressWasRecorded`** event in its own immutable record stream within the existing **`sis_history_events`** journal. The ULID-keyed `sis_degree_progress_records` table is only a bounded routing/index projection; it contains no copied snapshot or competing degree authority. Selected reads authenticate the original event, reason/intent context and projection before returning a minimized summary, and audit access with a final actor/scope check. The internal reproduction method evaluates frozen inputs/components through the shared engine and immutable publication readers without changing the accepted record or running external effects. Ordinary reads do not recompute history using today's data. Operational rebuild/cutover and future-engine reproduction acceptance remain separate work.

Migration **`20261121000016_CreateSisRecordedDegreeProgress`** creates the portable index and protected duty with no automatic role/user grants. It converts no current rows or earlier events and fabricates no past reviews. Full final evaluation policy, remaining chronology/equivalence rules, full operational reproduction from historical inputs and institutional acceptance remain open. Supported reviewed graduation eligibility and credential decisions use the separate [graduation workflow](graduation-and-credentials.md).


### What remains in a saved review

Each retained summary, in a recorded progress review and in a recorded graduation evaluation, starts with **What remains**. It lists, in plain language, every general minimum the review found below its required value (with the observed amount and the shortfall), every minimum the recorded evidence could not confirm, every course group with a proven credit or course shortfall, and every course group whose average GPA is below its minimum with no eligible grade high enough to reach it. When no complete placement was established and no specific shortage could be shown, it says so instead of guessing. If nothing is missing it says that no unmet requirement was found.

The list is derived only from that review's frozen result at read time. It reads no current records, recalculates nothing, records nothing and contains no coursework, identities, rule grammar, reasons or actors. Later catalog, degree, group or grading publications do not change it: a saved review keeps the publications it was evaluated against, and controlled reproduction still compares against the original result.

### Check a saved review's history

Authorized support staff can open a saved review and choose **Check recorded progress history**. This requires student read, degree-progress recording, history verification and audit-read permissions together. The button is absent from owner/advisor-only and ordinary read-only views. See the [operator and privacy boundaries](event-history-foundation.md#selected-recorded-progress-checks).

The check compares the accepted observation with its protected event and support projection; it does not recompute degree progress, change the saved review, reevaluate today's catalog or award a credential. It distinguishes a verified observation from missing/corrupt data, concurrent changes and an exhausted allowance. Earlier protected reviews keep their original meaning after later grades, course corrections or pursuit closure.

**Back to record** returns to that exact saved review and checks read access again. The summary regains keyboard focus, and **Back to recorded reviews** remains available. A support result is an observation at the stated time, not a continuing guarantee; only a minimized restricted support receipt and access audit are saved. No individual historical coursework or private staff reason appears in the support result.

## Sending-institution eligibility

Students can identify credit transferred from another program at the same institution in **Credit/GPA treatment and pending work**, supporting work, repeat evidence and named-course review. The label explains why it adds no residency credit. A named-course restriction can exclude this work without implying an unlisted outside institution. Live source labels and repeat dates are display details. Recorded calculations remain reproducible without those annotations.

A published course group may list permitted sending institutions for transfer work. Staff and student group cards show the retained codes and names. A list restricts transfer placement in that group; institutional work follows the separate origin rule. An empty or absent list imposes no sending-institution restriction. Named courses, saved eligibility rules and approved substitutes all use the same check.

A known unlisted sending institution explains an exclusion and can produce a group shortfall. The credit remains awarded and continues to participate in independent degree-wide totals under the selected policies. Missing retained transfer-source evidence produces **needs review** with no speculative partial plan. The progress guide directs the student to registrar review; today's institution directory and equivalency labels cannot supply missing historical evidence. No transfer correction is inferred or written during a progress check.

The rule applies consistently in selected degree/component progress and temporary student tests. Recorded reviews capture the exact verified input and publication basis, reproduce from that basis, and keep their original labels after later catalog changes. Private student summaries expose only selected institution codes and names; internal institution IDs and raw award history stay private. This feature adds no report or dataset.


## Expiration at the review date

A published course group can require work completed within a stated number of calendar months of the progress review. Group cards show **Maximum age at review**, the actual review date and its inclusive earliest completion date. This is separate from an age limit measured at the program-pursuit start; both can apply. The date is captured once after the student lock, using the configured application clock, and shared across the degree and selected components. Temporary tests use the same dated rule without assigning requirements or saving an academic decision.

A known expired completion is explained as ineligible for that group. It can still qualify elsewhere and remains awarded credit under the selected overall credit/GPA policies. Missing completion evidence or a required review date produces **needs review** without a partial plan. The guide directs actual-completion questions to the registrar and missing review-date context to a deliberate refreshed review. Pending work and known grade failures keep their existing handling when date evidence is missing.

A fresh review can change as the calendar advances. For example, a completion on **2025-08-10** meets a 12-month rule reviewed on **2026-08-10**, then expires for that group in a new review on **2026-08-11**. This does not reverse the award. No graduation or credential decision is made.

An explicitly recorded review freezes its date, effective component rules, source facts and result in the protected existing journal. Replay uses that frozen date, and the snapshot rejects a required evaluation date that differs from its recorded as-of date. Accepted retries and ordinary historical reads keep the original receipt and minimized summary after clock advances. Student and recorded summaries expose only the two validated date fields, not extra evaluation inputs or raw event history. No new report, dataset or background job is added.


## Requirement-card credit origins

A group can mix institutional and transfer work while reserving particular requirement cards for one source. Group cards and recorded summaries identify the affected requirement number and show **Institutional work only**, **Transfer work only** or **Institutional or transfer work**. For example, a 9-credit group can include a 3-credit institutional card and accept eligible transfer work for the remaining credits. See [the setup example](degree-audit-builder.md#institutional-and-transfer-contributions-within-a-group).

Origin is taken from the verified academic record. A course title, current department or sending institution label cannot turn a transfer award into institutional work. Named courses, approved replacements and saved-rule candidates all follow the target card's source rule and the group's other eligibility rules. A work match can be a candidate for the group because one card permits it while another card requires a different source. The allocator then checks each card's actual contributions; an excluded card cannot borrow credit from the wrong source. If no card permits that origin, the named-work review explains the exclusion.

A known shortfall does not remove the award or change independent degree-wide credit/GPA policy. Overlapping cards do not duplicate overall credits. Repeat selection and cross-group/component sharing retain their published policies, including distinct evidence for tied attempts and exact source contributions when all eligible attempts are counted. A temporary test changes no student requirements, academic records or money.

Recorded reviews retain the actual group/card definitions, verified work and result in the existing protected basis. They reproduce after later institutional work is posted, and original receipts/summaries remain available. Owner summaries expose only response-local requirement numbers and allowlisted origin values; internal rule IDs, saved-rule grammar and supporting record identities remain private. Existing publications/records without a card-origin field keep their original interpretation. No new report, dataset or graduation decision is added.


## Group GPA minimums

A group with a [GPA minimum](degree-audit-builder.md#group-gpa-minimum) shows the required average, and once a complete placement exists, the average of the placed courses with its quality points and GPA credits. When the average is below the minimum, the card says whether current coursework can still reach it or why the registrar needs to review it. Students and staff see the same explanation. Averages keep three decimals and are never rounded up; the student portal and saved summaries receive only the numbers and a fixed reason code, never the attempts behind them.

## Credit limits and course order

A group with a [pass/fail or transfer credit limit](degree-audit-builder.md#passfail-and-transfer-credit-limits) shows each limit and how much placed credit of that kind counts. Credit over a limit stays earned and can count elsewhere, and the card says so. A limit raised by an approved exception shows the published value it replaced. Before a complete placement exists, the card shows how much eligible credit of that kind the student has and how much can count.

A group with a [required course sequence](degree-audit-builder.md#required-course-sequences) shows each order with retained course codes and titles, and whether it is met, not followed, waived, needs review, or applies once the second course is completed. When the recorded terms can't show the order, the card asks the student to contact the registrar. The student portal and saved summaries receive only these numbers, fixed status codes and retained course labels, never other attempts, internal IDs or other students' work.

## Requirement-card grade minima

In **Named-course review**, an approved substitute can appear alongside a failed eligibility check. For example, the review can recognize the approval and explain that the retained grade falls below the card’s minimum. A verified correction can make the same attempt eligible in a fresh review. An earlier saved review retains its result.

A course group can require different passing grades for different requirement cards. Staff and student progress identify these as **Requirement N: Per-course minimum X grade points** alongside any institutional/transfer restriction. The group-wide grade floor also applies. For example, a 9-credit group may accept passing 2.0 work generally while a separate 3-credit card requires 3.0. Lower-grade work stays available for other eligible cards; overlapping cards do not multiply the group's credit.

The evaluator uses each attempt's retained grade points and verified grading publication, independently of overall GPA inclusion. Transfer work excluded from GPA can still need a comparable grade for a card. No current letter-to-point conversion, GPA average, weighted quality points or catalog credit amount replaces the recorded award. Highest-eligible tied attempts retain distinct grade/card eligibility; all-eligible repeat calculations sum only the credit actually qualifying for each card. A known low grade is an exclusion; unavailable or incompatible grading evidence requires review without a partial plan. A blank or zero card floor still requires passing work.

The same gates apply to named courses, substitutions, saved-rule matches, selected major/minor components and temporary student tests. Temporary tests do not assign requirements or post academic decisions. Publishing a card retains its exact point value in the existing protected publication. Explicit recorded progress reviews retain the original rules and graded inputs: a later reasoned grade correction changes fresh progress, while the earlier review, reproduced calculation and accepted confirmation receipt remain intact. Private student explanations expose requirement ordinals and point values, without internal card IDs, raw rule grammar or other students' evidence.

## Graduation decisions

Use [Graduation & credentials](graduation-and-credentials.md) from the student’s program record for eligibility review, individual or group conferral, corrections and revocation. A progress result or recorded progress review never confers a credential by itself. Students can read their own credentials from Degree progress in the portal. In credential decision history, **View recorded evaluation** opens the selected original graduation eligibility summary, including retained component versions, minimums and course-group placement. Later corrections and current progress do not rewrite it. This separately audited graduation reader reuses the recorded-summary renderer; it does not fetch or recalculate current academic work.

## Exceptions in a saved review

**Why approved coursework still needed review or did not qualify** groups unsuccessful checks by approval type and reason in saved progress and graduation evaluations. A check compares one attempt carrying a substitution or publication approval with one named requirement. One attempt can appear more than once. Only actual placements count toward the placement totals. If a later grade correction resolves a shortfall, review current progress separately. The earlier evaluation keeps its original reasons.

A group can require three credits even when a registrar waives its only named course. The
waiver removes that course obligation. It grants no credits and leaves the quantity requirement
in place. For example, a passing institutional course still cannot fill a transfer-only card.

Open **Course-group details** to compare the published minimum with an approved reduction.
A degree and a specialization can use the same group publication with different reductions.
Read the comparison under the component it belongs to.

Open **Recorded reviews** for the amounts at the time of a decision. A complete recorded
placement includes a **Recorded requirement checklist** for each group with saved coverage.
It shows the credits or courses that counted on each card and any courses waived.
For an incomplete placement with verified shortfall evidence, **Recorded requirement availability**
shows what the eligible work could support at that review, including the remaining course or
credit shortfall. The saved figures remain the same after a later correction. Each group shows how many
named courses were waived, how many placements used approved substitute courses, and how many
used an approved publication of the same course. An approval considered but never placed does
not count toward either placement total. A waived course can
appear in multiple groups, so adding the counts does not give the number of approvals.
The summary does not identify individual courses or give the registrar's private reasons.

The original [graduation evaluation](graduation-and-credentials.md#recover-the-original-evaluation-without-paging)
keeps the same evidence after revocation. Current progress reflects the later decision.
Readers use the stored requirements and effective minimums without changing the saved observation.

## Restore a recorded degree-progress view

Use the internal **record** ULID from the accepted observation, not the student or pursuit ULID.

```sh
php codex sis:projections:degree-progress-record --record=RECORD_ULID --json
```

Inspection writes nothing. If it reports `needs_reconciliation`, preserve the affected database, drain web, worker, and administrative writers, and run the same command with `--apply` during stable maintenance. Inspect again for `ready`, then have an authorized registrar reopen the saved observation through the normal degree-progress workflow.

The repair verifies the protected observation and its original operation receipt. It restores only the index row used to find that saved observation, including its original recording date and snapshot fingerprint. It does not run a new audit, apply current requirements, change academic credit, or overwrite a later observation. A missing or damaged receipt, conflicting student or pursuit route, or changed maintenance window stops the repair. A `ready` result confirms the saved record's index, not that the current audit or every historical audit input can be reproduced. If the evidence does not verify, use the [emergency recovery runbook](emergency-history-recovery.md).

On isolated PostgreSQL, the degree-progress and enrollment-load recovery cases passed 2 tests with 36 assertions. The progress case covered server-enforced read-only inspection, conflicting ownership and missing receipt refusal, rollback after a maintenance-window change, exact index restoration, and reopening and retrying the original observation without changing a later one.
