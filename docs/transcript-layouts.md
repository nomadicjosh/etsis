# Institutional transcript layouts

Open **Transcript requests → Transcript layouts** in the staff workspace. Staff need transcript management access to open that workspace and the independent **`sis:transcript:layouts`** permission to use the designer. The permission is defined by the migration; it grants no roles or accounts access automatically. Document preparation still requires the existing transcript and student permissions.

Choose **Create a layout**, enter a unique `institution-` code and a name, and select its purpose, paper size and copy type. For example, `institution-arts-ug` can apply to undergraduate academic transcripts, while a separate layout serves graduate or continuing education records. The layout code is a presentation identifier, separate from course and program codes.

The designer supports Letter/A4 paper, controlled typefaces, readable text sizes, an accessible accent color, header alignment, table spacing, margins, an additional heading, explanatory notes and footer text. Drag sections into order or use their **Move up / Move down** buttons. The preview contains fictional records; no student lookup is needed to design a layout. White cards, keyboard controls and a narrow-screen drawer support the same workflow on smaller screens.

## Academic levels, copy types and defaults

Select academic levels using the search and add buttons. An empty selection means all levels. Levels are matched to the **retained academic-level identity in the student's published program definition**. Editing today's program or classification does not relabel an earlier program publication. If earlier records lack a retained level, use a general layout or review the original program sources; the system does not guess from a program name or its current working configuration.

Each layout applies to official copies, unofficial copies, or both. Mark **Use as a default** to select it automatically for matching new documents. A default for a particular academic level takes priority over a general default. Two defaults cannot compete at the same specificity for overlapping purposes, copy types and levels. Other matching layouts remain selectable. The built-in Classic/Modern and CEU layouts remain available as fallbacks.

Academic and CEU transcripts have separate purposes. Academic copies exclude CEU awards. CEU copies contain earned CEUs and their verified completion dates; they exclude academic credits, GPA, academic standing and conferred academic credentials. Presentation settings cannot convert CEUs into degree credit.

## Review, publish and revise

Enter a publication reason, choose **Review layout**, inspect the fictional preview, then **Publish reviewed layout**. A review lasts twenty minutes and belongs to its staff member and exact proposal. Changes to the draft or reason require another review. Changes to relevant reference data, competing layouts or permissions can also require a fresh review. Keep the drawer open until publication returns its receipt.

A working draft stays in drawer memory and is lost when the drawer closes or the page reloads. Publication records an attributed, reasoned version in the protected historical journal. **Open layout → Revise layout** creates another reviewed version; its code stays fixed. **Publication history** retains earlier settings and reasons. **Back to record** returns to the published layout without reopening it from the directory.

Clear **Available for new documents** and review/publish to retire a layout. Earlier versions and issued documents remain available. Reactivating a layout requires valid current references and another reviewed publication. The normal bounded workflow supports sixty-four active layouts and sixty-four publications per layout; a new code can carry a later design when a stream reaches that limit. Lists and academic-level searches are paged; no partial transcript or silently truncated history is generated.

## Import and export

**Export JSON definition** downloads presentation settings. **Import JSON definition** opens a new draft, including settings from another installation. Use a unique code and select valid local academic levels before publishing. Cross-installation level identities must be replaced with local selections; matching names alone do not establish identity.

Definitions are validated JSON, limited to 32 KiB, with a fixed set of fields and controlled style choices. Notes and headings are plain text and are escaped when rendered. This interface does not upload executable PHP/PHTML, arbitrary HTML/CSS templates, images, remote resources or filesystem paths. Trusted developer-maintained registered layouts remain a separate extension mechanism.

## Prepare official documents and view unofficial copies

The registrar's **Review preparation** uses the available layouts for the student's retained level and the official copy type. Choose a layout, preview, acknowledge the academic record and release checks, and prepare normally. Layouts supply presentation only; fees, release requirements, reviewed academic sources and delivery decisions keep their existing authority.

Issued documents retain their exact presentation definition and publication reference, along with encrypted original HTML and PDF bytes. Later layout revisions, retirement or code changes do not regenerate an issued document. A new preparation uses a fresh review. Delivery remains a separately recorded action.

Students can use **Transcripts → View unofficial record → Print or download**. The CEU record has its own action. Staff can use the same actions from a student's **View transcript** drawer. Select an available unofficial layout, then open the printable HTML copy or download its PDF. The configured matching default is selected initially. Every request verifies the signed-in owner or current student-read authority, and the output is private and not cached. Unofficial copies are visibly marked, have no official transcript fee or release-check gate, and create no official issuance or delivery event. Request an official transcript when a recipient requires one.

## Program pursuit copies

In an academic **Review preparation**, use **Academic work to include** to choose **All academic work** or one specific program pursuit. Closed pursuits remain available. The same selector appears in owner/staff **Print or download**. Choices use explicitly current program and entry-term labels; the reviewed document separately identifies whether its labels came from retained sources. Nothing is selected automatically from an academic-level restriction.

A pursuit-specific copy includes only work whose verified original attribution names that pursuit, including a genuinely attributed receiving transfer award. Degree-audit reuse approvals do not duplicate a course onto another pursuit's transcript. The selected program/cohort supplies the header, layout/profile availability and academic standing; conferred credentials are limited to that pursuit. Recorded credit quantities and grades remain unchanged, and an optional calculation profile applies only to the included work. A pursuit with no matching work is explicitly empty. CEU copies keep their separate purpose and do not accept this academic filter.

Changing the pursuit starts a new review, clears the acknowledgement and resets the layout/calculation choices for the newly selected context. In the unofficial chooser it reloads the available layouts/profiles and clears the old download links while loading. The selection remains only in the open interface and private request, never browser storage.

The system verifies the complete available academic inventory and original ownership under one bounded allowance before filtering. Missing attribution on visible earlier work stops a pursuit-specific copy with a records-office instruction; it never silently omits that work or assigns it to today's program. Use the existing [attribution workbench](academic-input-verification.md#which-pursuit-can-use-the-work) to record or correct the original pursuit from institutional evidence. Early-drop rows remain absent from the document, with restricted history preserved. Damaged or over-limit sources produce no partial output.

New official artifacts freeze the selected pursuit and source digest beside the original HTML/PDF. A later primary-program change does not switch that choice. An attribution correction changes the current scoped record and refuses stale preparation/delivery, while original bytes and the exact accepted preparation retry remain available. Earlier whole-record artifacts remain whole-record artifacts. Every selection still requires current owner or staff authority, CSRF for staff mutations and the usual independent release review. No new grant, event type, schema migration or academic/financial write is introduced by choosing a copy.

This is an explicit original-pursuit boundary. Grouping several pursuits into an academic career/level, institution-approved omitted-record policies and wider calculation/release acceptance remain open. The system does not infer a career from a current program classification.

## GPA calculation context

During preparation, read **GPA calculation context** beside the academic totals. With no calculation profile selected, the summary uses all posted GPA-eligible attempts under their retained grading policies. Identical republications of one scale can share a verified context. Different policies retain separate summaries; an unsupported combined GPA is **Undetermined**. An eligible record without historical policy context stays visible with its grade, but does not acquire an invented GPA basis. No eligible grades means **Not applicable**; a genuine zero remains 0.000.

When needed, classic and institution-designed academic documents label each affected grade’s context and show its separate GPA/eligible-credit total. The paper size and design supply presentation, without converting grades, changing source eligibility or creating repeat exclusions. CEU documents remain separate and have no GPA. See [retained grading verification](academic-input-verification.md#retained-grading-contexts-in-transcripts) for the verification boundary.

A later grading setup change does not recalculate an earlier record or regenerate prepared originals. New work/corrections can change a refreshed review and require a new preparation for delivery. The original accessible HTML/PDF and completed operation receipt remain available under current authority.

## Explicit calculation profiles

Staff with the independent transcript-policy duty can publish calculation profiles from **Transcript requests → Calculation policies**. Each profile explicitly chooses repeat credits (all or highest earned), repeat GPA (all, highest grade or latest attempt), transfer GPA (exclude or include eligible transfers), and attempt ordering (academic period or actual completion). Publication remains a separately reviewed, attributed decision. The profile does not edit a grade, awarded quantity, enrollment, charge or degree-audit policy.

In **Review preparation**, select an available profile to apply those choices to this academic document. The initial blank choice preserves the posted-attempt summary; the application never guesses an institutional default. Changing the profile or layout obtains a new review and clears the acknowledgement. Read the applied profile/version, rules, per-record credit/GPA treatment, recorded earned credits and separate earned credits under the profile before previewing and confirming. For example, two passing three-credit attempts retain six recorded earned credits, while a highest-earned repeat policy can calculate three earned credits under that profile.

Repeat matching uses the retained course identity. Highest-grade and latest-attempt choices need enough verified grading and ordering evidence to identify the result. Missing chronology, unresolved ties or historical grading context stays **Undetermined** with an explanation; it is never replaced by zero or inferred from today's setup. Transfer inclusion still requires a GPA-eligible retained grade. Different grading contexts remain separate without scale conversion, and an unsupported combined GPA stays undetermined.

Optional academic-level restrictions decide whether a profile is available for the retained transcript-program level: the primary program on a whole-record copy, or the deliberately selected pursuit on a pursuit-specific copy. They use the same historical identity boundary as layouts and do **not** themselves filter coursework by level, career or pursuit. The profile applies to the academic work included by the separate selector above. Grouped career/level transcript selection and broader institutional calculation rules remain unfinished; do not use a level restriction as a substitute for them. Academic calculation profiles are unavailable on CEU copies.

Official preparation freezes the selected profile, its exact protected publication/version and the calculation evidence beside the original encrypted HTML/PDF. Later publication changes invalidate unaccepted reviews. They do not rewrite issued artifacts, alter an accepted preparation retry or substitute today's rules during original-document verification and delivery. Retirement prevents new selection while preserving the original retained choice. Earlier documents without a profile retain their original meaning.

Owners and authorized staff can select the same available profiles in **View unofficial record → Print or download**, independently of the layout. The printable HTML and PDF explain the applied rules. These private reads create no official issuance, delivery or academic event. Every selected publication and academic source is verified within the shared bounded read; inconsistent or over-limit evidence produces no partial output. The [connected browser qualification](student-browser-qualification.md#explicit-transcript-calculation-and-retained-originals) covers owner selection through registrar preparation and later delivery.
