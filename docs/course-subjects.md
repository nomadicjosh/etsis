# Course subjects

For department, academic-level and course-level setup, see [Departments & levels](course-classifications.md). These classifications are independent of the subject and course code.

Subjects classify courses independently of their full course codes. `MATH.101` does not automatically create or select a MATH subject. Departments, academic levels and course levels use their own separate reference libraries.

Apply **`20261110000003_CreateSisCourseSubjects`** through the normal migration runner after the existing course/section reference migrations. It creates three ULID-keyed tables, without changing recorded events or assigning guessed subjects to existing courses:

- `sis_subjects`: current codes, names and active/retired status.
- `sis_course_subjects`: the explicit draft subject assignment for a course.
- `sis_course_version_subjects`: immutable, reconstructible subject values for retained course versions. It is a reference projection, not another journal.

## Staff workflow

1. Open **Academic catalog → Subjects**, then **Add subject**. Enter a unique code and name. Codes are normalized to uppercase and accept up to 40 letters, digits, periods, underscores, slashes or hyphens. Names support up to 191 Unicode characters.
2. Search the library or page through 50 subjects at a time. Editing requires the current revision. Clear **Active subject** to retire a subject; there is no deletion action. Retirement prevents new course assignments and preserves existing uses.
3. Open a course and choose **Course subject → Choose subject**. Select an active subject. This saves a draft classification; it changes no earlier publication or student record. **Clear draft subject** removes only the draft assignment.
4. Choose **Review course publication**. Inspect the subject alongside the course's other reviewed facts, then explicitly confirm publication. A subject edit or reassignment during an unconfirmed review requires a fresh review.
5. Select the published course definition through the existing empty-section binding or offering-plan workflow. New student attempts retain that course version. Staff do not duplicate a subject field on each enrollment or credit award.

A retired subject can remain on an already assigned course and be preserved in an explicitly reviewed publication. Editing its name does not change earlier publications. Clones and CSV imports do not infer a subject from the course code. [Reviewed course imports](course-publication.md#reviewed-course-imports) can explicitly map a subject-code column to an active library entry and assign it to a new inactive draft. Missing or retired codes require correction or exclusion. Existing course subjects are never overwritten by an import. Review the draft subject before publishing.

## Historical and security behavior

The single current `CourseDefinition` includes a nullable `subject`. An assigned subject retains exactly its ULID, code and name once per course publication. Null is explicitly unspecified; the application never parses a code or queries today's subject library to invent an earlier classification.

Course reviews use one current proof format, with confirmation-time attribution, 20-minute expiry, expected versions and exact retries. Older open alpha reviews require refresh. Publication locks its course and assigned subject while comparing reviewed facts. Existing sections do not silently switch course publications after a subject rename or reassignment. No `CourseDefinitionV2` or `CourseDefinitionV3` wrappers remain.

Subject setup and draft assignment use catalog-authorized CRUD with optimistic revisions, permission rechecks after locks and required metadata audit. Audit failure rolls back the reference change. They do not create artificial historical events. Actual reviewed publication remains authoritative in the single protected journal. Subject projections are verified against the retained definition when publication/binding commands use them; general operational rebuild tooling remains separate work.

The portal displays the retained subject on bound course offerings. Report Studio's sections and academic-credit datasets expose **Retained subject code** and **Retained subject name**. These join the retained version projection, never today's subject assignment. Unbound records and explicit nulls have no inferred subject labels. Existing student/source permissions still apply.

The reference routes are POST `/sis/catalog/subjects/`, POST `/sis/catalog/subjects/save/`, and GET/POST `/sis/courses/{id}/subject/`. All require `sis:catalog:manage`; browser mutations retain framework CSRF protection, private/no-store responses and debug suppression. Text is escaped, searches/pages are bounded, and the editor uses native labels and keyboard controls without browser storage.

Course review proofs are bounded at 512 KiB. Course-definition events may use the existing 256 KiB batch ceiling to accommodate the documented Unicode text limits; other event types retain their 64 KiB per-event limit. Event bytes, encryption and canonicalization remain unchanged.

Fictional checks cover subject renames and retirement, stale revisions/publication reviews, immutable course references, retained portal/report labels, permissions, audit rollback and strict historical snapshot validation. Migration definitions compile through the framework's five supported database compilers; SQLite fixtures exercise execution. This is not live-server certification. No working database or DDEV service was used as a fixture.


## Recover unfinished subject setup and course assignments

**Academic catalog → Subjects** keeps a failed search's exact query and page cursor in the open drawer. Retry that read locally, or enter a different search; an older response cannot replace the newer search. Pages contain at most 50 subjects. After 50 successive pages, narrow the search. Retired subjects remain visible and editable but cannot be chosen as new course assignments.

Subject editors preserve code and name text, including unfinished blanks and raw zero, and the active/retired choice after a refused or unknown save. **Compare current subject settings** reads an existing subject by its identity, so a later rename does not hide it. For an interrupted creation, comparison reads the exact originally submitted normalized code. No library scan or save retry is automatic. The current row may belong to another staff operation; its existence does not prove which earlier request created it.

Comparison shows **Current saved subject settings** alongside **Your unfinished subject draft**. Choose **Use current source and keep my subject draft** to adopt the current identity/revision and retain the proposal, or **Replace subject draft with current settings** to discard the proposal explicitly. If the exact code has no current subject, source adoption allows a fresh creation. Required fields and the existing unique-code/revision checks still apply. A received save result is checked before it is shown as saved.

**Course subject → Choose subject** retains its chosen identity if a save reply is lost. Clearing an assignment retains an explicit empty proposal. Another choice, clear or publication is blocked until the uncertain or refused save has been compared. Source adoption lets staff explicitly save the retained proposal; replacement selects today's assignment. An acknowledged assignment save followed by an unavailable current read retries only that read. Neither a later read nor matching current values manufacture a receipt for an unknown ordinary save. Reference edits made in the chooser require a current assignment comparison when returning.

**Review course publication** opens the existing reviewed publication workflow only after the displayed assignment is current. Returning reads settings afresh. Subject drafts do not amend a selected section, an existing enrollment, academic credit or charge. A renamed/retired subject or an explicitly unspecified subject can be retained in a separate reviewed course publication; earlier published definitions retain their original subject identities and labels.

The recovery reads use POST `/sis/catalog/subjects/current/` with exactly one of `id` or `code`, plus the existing course-subject read. They require the current catalog duty and framework browser CSRF; responses remain private/no-store with debug collectors suppressed. In-flight saves lock drawer/navigation exits. Closing or leaving the workflow retires delayed reads; denied access clears its private draft, and expired login uses the existing login redirect. Drafts stay in page memory. Malformed identities, revisions, status values, page order/cursors and reference types fail closed.

The [connected qualification](student-browser-qualification.md#course-subject-setup-and-assignment-recovery-completion-bundle) covers actual successful saves with discarded replies, competing reference/assignment edits, retained student facts and genuine duty loss. Broader organizational rules, native-driver contention/replay, institutional retention and independent accessibility/privacy acceptance remain separate gates. Pell remains separate.
