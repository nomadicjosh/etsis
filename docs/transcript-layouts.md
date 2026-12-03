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

## GPA calculation context

During preparation, read **GPA calculation context** beside the academic totals. The summary uses all posted GPA-eligible attempts under their retained grading policies. Identical republications of one scale can share a verified context. Different policies retain separate summaries; an unsupported combined GPA is **Undetermined**. An eligible record without historical policy context stays visible with its grade, but does not acquire an invented GPA basis. No eligible grades means **Not applicable**; a genuine zero remains 0.000.

When needed, classic and institution-designed academic documents label each affected grade’s context and show its separate GPA/eligible-credit total. The paper size and design supply presentation, without converting grades, changing source eligibility or creating repeat exclusions. CEU documents remain separate and have no GPA. See [retained grading verification](academic-input-verification.md#retained-grading-contexts-in-transcripts) for scope and remaining institution-selected calculation-policy work.

A later grading setup change does not recalculate an earlier record or regenerate prepared originals. New work/corrections can change a refreshed review and require a new preparation for delivery. The original accessible HTML/PDF and completed operation receipt remain available under current authority.
