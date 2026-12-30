# Reviewed imports

**Import data** uses one mapping, reconciliation and confirmation workflow for courses, academic programs and catalog reference lists. Imports create working definitions/reference entries or explicitly link existing identities. The separate [update mode](#update-records-from-this-source) changes only working definitions and reference names that the same source imported before; imports never change published definitions or publish academic requirements. All actual imports run on the server after a reviewed request is queued. The same screen also provides [create-only people intake](#import-people) and [student history import](#import-students). All examples use fictional data.

## Choose and map a file

1. Choose **Courses**, **Academic programs**, or a list under **Catalog reference lists** as the import destination. Changing the destination clears the selected file, mappings and row choices so an earlier review cannot be confirmed against another destination.
2. Choose a stable **Source name**. Source names are lowercase and contain up to eighty letters, digits, dots, underscores or hyphens. Keep the same source name for later imports from that source.
3. Upload a UTF-8 CSV with distinct column headers: up to 2 MB, forty columns and 5,000 data records. Comma, semicolon and tab delimiters are available. **Sample CSV** downloads the example for the selected destination.
4. Choose **Match fields**. Course imports require four distinct source columns: **External ID**, **Course code**, **Course title** and **Credits**. Program imports require three: **External ID**, **Program code** and **Program title**. Reference imports also require three distinct columns: **External ID**, the reference **code**, and its **name**. Only course imports have a credit field. Mapping shows a source example for each selected column; unrelated source columns can be left out.

An external ID is a stable source-system identity, not a student/person institutional ID. Its original letter case is preserved. Duplicate IDs within a file, or existing source IDs differing only by case, require resolution. Mappings are independent for every destination, including each reference category. The same source/external ID can identify a course, a program, a subject and a department without linking those entities together.

Course credits accept exact thousandths, such as `3`, `3.5` or `3.125`, without floating-point rounding. Program codes are normalized to uppercase and follow the ordinary program editor's format: up to eighty letters, digits, dots, underscores or hyphens. Program descriptions are optional plain text up to 10,000 characters; literal markup is text, not executable HTML.

## Set up reference lists first

Import **Subjects**, **Departments**, **Academic levels**, **Course levels**, **Degrees & awards**, **Instructional methods**, **Campuses & sites**, **Schools & colleges**, and **Fields of study** through the same three-step mapper. Select one destination per file; use the [reference CSV example](../public/assets/examples/catalog-references.csv), replacing its fictional values with the codes and names for that destination. No particular institutional values, such as Undergraduate or Graduate, are assumed.

Reference codes are normalized to uppercase and accept up to forty letters, digits or `. _ / -`. Names accept up to 191 printable characters. There are no course-credit, description or dependent-code mapping controls for a reference list. Once processed, new entries are active and immediately available to the ordinary catalog selectors and subsequent course/program imports. Reference imports do not create courses, classifications on courses, publications or Moodle mappings.

An existing active entry with the same code/name needs an explicit **Link subject**, **Link department**, or equivalent decision. A different name or an inactive entry is a conflict: imports never rename, overwrite or reactivate an existing entry. Authorized catalog staff may deliberately edit it separately and review again. A previously accepted source ID remains a prior import even if staff later edit or retire its entry; repeating the file does not restore old values.

After the server job completes, **Review subjects**, **Review departments**, or the corresponding action opens the existing reference editor for staff who also have catalog-maintenance permission. Then use **Import another file** for the next dependency or switch to courses/programs. Importing references first avoids unresolved dependency codes in subsequent files.

## Optional details and dependencies

Expand **Add course details & classifications** for a course, or **Add program details** for a program. Map only the fields you intend to supply.

| Destination | Optional fields |
| --- | --- |
| Courses | Optional course number; subject, department, academic level and course level codes. |
| Programs | Program description; department, academic level, award, school/college, field of study and campus/site codes. |

Course number is optional text up to 32 printable characters, for example `001A`. It preserves leading zeros, suffixes and case; the full code remains required. An unmapped number does not participate in matching and cannot clear the existing value. A mapped value, including an explicit blank, must match before an existing course can be linked. Different numbers are a conflict requiring a separate catalog edit or exclusion. Mapping the number never changes an earlier accepted source receipt or a published/student definition. The importer does not infer numbers from full codes.

Each nonblank reference code must resolve to exactly one active entry in its own library. Codes are trimmed and normalized to uppercase; readable names appear in the review. The importer never guesses a subject from a course code, turns a school into a campus, creates missing references silently or assumes Undergraduate/Graduate exist in every installation. Optional destinations may deliberately share a source column.

A blank or unmapped reference remains unspecified for a new definition. When linking an existing record, only supplied reference codes must agree; omissions never clear its current assignments. An unmapped program description does not clear or replace the existing description. If description is mapped, its trimmed value—including an explicit blank—must match before linking. Descriptions/classifications on a conflicting existing program require a separate authorized catalog edit.

Missing, ambiguous or retired dependencies appear as actionable row conflicts. Authorized catalog staff can open the existing **Catalog setup** drawers directly from the review, including subjects, departments/levels, schools/fields, campuses/sites and awards where applicable. Closing a drawer preserves the file, mapping and choices. Choose **Review choices** afterward. Import permission does not itself grant catalog-maintenance authority.

Use the [course reference example](../public/assets/examples/courses-classifications.csv) or [program example](../public/assets/examples/programs.csv). The program example deliberately has blank reference codes so it does not assume any institution's libraries are already configured.

## Review, link and confirm

1. Choose **Review import**. The summary separates new definitions, matches needing approval, approved links, prior imports, excluded rows and conflicts. Reviewing creates no catalog record, source mapping or business event. A ready review stages a private encrypted source artifact for confirmation.
2. A matching existing record requires its explicit **Link course**, **Link program**, **Link subject**, or corresponding reference action. Linking records only the source identity. Its title, description, credits, classifications, activity, publications and student references remain unchanged. Several matches are a conflict rather than an automatic guess.
3. Choose **Leave out** for unwanted/conflicting rows. **Include** or **Undo link** changes the working choice. Existing data is never overwritten by a changed source row.
4. Choose **Review choices** after changing a link or exclusion. The current ready review is required for confirmation. Search, review filters and twenty-five-row pages keep a large file manageable; the first five original source rows are available separately.
5. Choose **Queue catalog import**. Confirmation queues the reviewed source and returns immediately; it creates no catalog records. Follow **Import activity** or the notification bell. The browser can close safely. Each server batch commits its catalog changes, source mappings, encrypted operation receipt and progress together. Earlier completed batches remain if a later batch stops.

New courses are inactive drafts. New programs have a working program definition and their explicitly reviewed references. The optional mapped campus is the primary/contextual campus; maintain additional offering sites through the ordinary program editor. Linking an existing program preserves its additional affiliations. Programs use the ordinary catalog model: their reference can appear in program choice/directory lists, as a manually created program does. Import does not publish an academic-year program revision, create degree requirements, assign application forms, matriculate anyone or move a student's cohort. Complete the normal [program publication](program-publication.md) and application-form setup before using a new program in an intake workflow. There is no separate importer-owned program activation state.

After completion, **Review course drafts** or **Review program details** opens the normal catalog workspace. **Import another file** starts a fresh working selection.

## Source identities, history and retries

A previously imported source row with the same original semantic content is skipped, even if its catalog record was edited later. A source ID that now identifies different content is a conflict, not an update instruction. An accepted queue confirmation returns the original job and its current status after expiry or later catalog changes, without queuing another copy. Current import authority and the original signed-in owner still must match. The protected submission binds its destination, file, mappings and choices; confirmation submits only that proof. Earlier catalog operation receipts remain intact. A program review cannot be reused as a course review.

Unconfirmed reviews expire after twenty minutes. Each server batch checks its current catalog plan against the originally approved row hashes, locks selected catalog identities and dependencies in stable order, and rejects changed matches, classification labels/assignments, new code/source collisions and unauthorized requests. Final checks verify newly written/linked records, source mappings and requested dependencies again after required audits. Changed created definitions, missing mappings, authority loss, expiry or audit failure roll back the current batch and its progress together. Existing previously imported catalog facts are not silently repaired.

Working program/course/reference setup and source reconciliation are ordinary authorized CRUD, not new academic events. Publications remain separate consequential decisions in the single protected journal. Imported drafts and source links do not rewrite earlier course/program publications, student program bindings, grades or financial records. Course fingerprints, mapping identities, proof purpose and accepted-result contracts retain their existing meanings through the shared catalog-import implementation.

`CatalogImportRow`, `CatalogCsvMapper`, the League CSV adapter and `MappedImportService` serve all catalog destinations. A server-owned enum selects allowed tables and identity fields; browser input cannot name a table or column. The existing course mappings remain in `sis_import_mappings`; program mappings use `sis_program_import_mappings` with a ULID, source/external identity, content hash and program foreign key. Both reuse the existing encrypted `sis_catalog_operations` receipts. These are reconciliation/operation support, not parallel domain event journals.

Migration `20261120000012_CreateSisProgramImportMappings` adds only the empty program-mapping table. It copies no current records into history, changes no existing mapping/receipt, seeds no classifications and grants no permissions. Its DDL compiles for the framework's MySQL, PostgreSQL, SQLite, SQL Server and Oracle dialects; the original installation evidence below predates the PostgreSQL conversion. Current import queue qualification is described separately below.

## Access, privacy and limits

Preview and confirmation require `sis:import:manage`. Reference setup independently requires `sis:catalog:manage`; access to the ordinary program editor keeps its own catalog permission. These actions use the existing CSRF-protected `/sis/imports/preview/` and `/sis/imports/commit/` routes, private/no-store responses and suppressed debug collectors. The explicit `target` is `course`, `program`, `subject`, or one of the eight classification kind values (`department`, `academic_level`, `course_level`, `award`, `instructional_method`, `campus`, `school`, `field_of_study`). Existing course requests that omit it still mean courses. Null or arbitrary destinations are rejected.

The CSV and preview stay only in browser page memory while reviewing. A ready review also stores an encrypted server artifact containing the source and approved row hashes. Jobs and notices contain reference IDs, destination, status and counts, never plaintext source values, credentials or email bodies. Audit entries contain actor/action/record metadata. Source values render as escaped text; neither source nor proofs use browser storage or logs. Reviewed [student-account opening-position conversion](student-ledger-opening-positions.md) is implemented through its own controlled reconciliation workflow; it is not a catalog CSV destination. Broad student/academic legacy conversion and other financial conversion remain separate work. Any future file importer must use bounded server processing with its domain-specific review rather than add synchronous import endpoints.

The program-mapping migration was applied to the configured `nomadicjosh_sis` DDEV database on November 20, 2026. The new table was empty and its program foreign key was verified. Existing program/core-detail, course-mapping and catalog-operation checksums remained unchanged, as did all twenty journal events, stream-head/receipt checksums and the sixteen/zero role/user grant counts. Focused acceptance passed 29 PHP tests (240 assertions), real-provider private/CSRF/authorization checks and three single-worker browser scenarios covering both import destinations, dependency setup, mapping/link confirmation, escaped content, no browser storage, narrow-screen reflow and automated WCAG checks.

Reference imports use `sis_subject_import_mappings` with a subject foreign key and `sis_class_import_mappings` with a classification foreign key and destination-kind scope. Both use ULIDs and indexed unique source identities. They reuse the existing encrypted catalog operation receipts, transaction boundary and required metadata auditing. Reference setup remains ordinary CRUD; imports append no fabricated historical business events. The migration creates empty mapping tables and converts or removes no existing data.

The reference-mapping migration `20261120000015_CreateSisReferenceImportMappings` was applied to `nomadicjosh_sis` on November 20, 2026. Both mapping tables were empty afterward, with their subject/classification foreign keys present. Checksums for eleven existing catalog, reconciliation, journal, stream-head and operation tables were unchanged; all twenty recorded events were preserved. Focused verification passed 36 PHP tests (399 assertions), real-provider routing/private-response/authorization checks covering all nine reference destinations, and seventeen distinct browser scenarios across the new and existing import/editor flows. Reference browser checks include explicit links, CSRF requests, no browser storage, accessible narrow-screen review and destination controls surviving navigation. SQLite execution and five-dialect DDL compilation are covered; native engines beyond the configured MariaDB remain release qualification work.

## Import people

If the **Queue import** reply is interrupted, the reviewed file and column mapping stay locked. **Check saved import** opens the original job through a private read, including when processing has already finished. If acceptance is still uncertain, retry the original confirmation with the same review.

Open **Import data → Import people**. This action requires both `sis:import:manage` and `sis:person:manage`. Download **Sample people CSV**, choose comma, semicolon or tab, provide a creation reason, and choose **Read columns**. Map three distinct columns to **Given name**, **Family name** and **Email**, then choose **Review people**. Review pages contain at most twenty-five people; the complete bounded file is validated before queuing.

Names must be printable text up to 191 characters. Every person requires a valid email up to 191 characters. Email comparison ignores case. Repeated emails within the file and emails already used by any account block submission. The importer never automatically links or merges people based on an email or name. Resolve an existing person through their ordinary record; remove that row from new-person intake.

**Queue import** creates a server job. Each accepted row uses the ordinary person/account creation workflow: one canonical person, one linked basic sign-in account, a private password-setup notice awaiting delivery, and genuine protected creation history. It creates no student, employment or faculty capability, enrollments, imported historical facts or elevated grants. Names and creation reasons remain subject to their normal protected history/receipt controls. The queue does not send password email directly; the existing account-setup sender handles private delivery separately.

A fictional intake passed in SQLite, PostgreSQL and MariaDB. Admissions used the imported Person for a new application, verified admission and matriculation, and registered one billed course. The original account, profile history and pending setup notice stayed in place. Resubmitting the completed import left the later enrollment and charge intact. This exercise begins with a new-person intake. Earlier institutional student, academic and financial records still require separate source reconciliation.

## Update records from this source

**Import mode** offers **Add new records** (the default, described above) and **Update records from this source**. Changing the mode clears the selected file and review, like changing the destination. Update mode is bound into the review and its confirmation proof.

In update mode a row is considered only when this source name and external ID were accepted before. Rows the source never imported are listed as **Left out** and are never created. Rows whose source content is unchanged are listed as previously imported. For the rest, the review shows each changed field before and after, for example *Title or name: History → History and Archives*.

- **Catalog references** (subjects and the eight classification lists) can be renamed. A retired reference is a conflict; imports never reactivate it.
- **Courses and programs** change only while they are working definitions. A course that is active or has any published version, and a program with any academic-year publication, is a conflict: change it in the catalog editor and publish a new version, so recorded student history keeps the published version it used. Course title, credits and a mapped course number, and program title and a mapped description, can change. Other working details, such as a course description, are kept.
- **Codes are never changed by import.** A different code is a conflict, because saved queries and reports use codes. Classification changes are also conflicts; use the catalog editor.
- A link choice is refused in update mode.

Confirmation rechecks the reviewed plan under row locks, applies the changes with the source mapping's new content hash, audits each record as `<destination>.import_updated`, and verifies the written values before the batch commits. Catalog working definitions and references remain ordinary audited CRUD; update mode appends no history events. Import activity counts updates together with links (**Linked or updated**).

People and students have their own update rules: see [Import students](#import-students). People intake itself stays create-only, because a people row has no source identity to match.

## Import students

**Import data → Import students** is phase 1 of history import: it brings over who the students are, their program and start term from another system. It needs `sis:import:manage`, `sis:person:manage` and `sis:registration:manage`. [Past grades and transfer credit](#import-course-history) and [opening balances](#import-opening-balances) are phases 2 and 3.

1. Enter a stable **Source name**, choose **Import mode**, the CSV, its delimiter and a reason, and choose **Read columns**. **Sample students CSV** shows the layout, which follows the eduTrac `person`, `stal` and `sacp` exports.
2. Map the required fields: **Source ID** (the other system's student ID), **Given name**, **Family name**, **Email**, **Program code** and **Start term code**. **Institutional ID**, **Status** and **End term code** are optional. Status accepts `active`, `inactive`, `withdrawn` and `graduated`, or the eduTrac letters `A`, `I`, `W` and `G`, in any letter case. An active student cannot have an end term.
3. Choose **Review students**. Program and term codes are matched without regard to letter case and must each name exactly one existing program and term; unknown codes are conflicts. Import programs and terms first.

**People.** A row whose email no account uses creates a new person through the ordinary [people intake](#import-people) path: one canonical person and a linked sign-in account awaiting private password setup. A supplied institutional ID needs `sis:person:assign-id`, as in ordinary person creation. An email that an existing account uses is a conflict that shows that person's name and institutional ID. Choose **Link this person** to attach the record to that person, or **Leave out**. People are never merged or linked automatically, and no second person is created. A person who is already a student, or already named by another open imported record, is a conflict: add further programs from the student record.

**One program per row.** Two rows for the same person (same email, any letter case) are a conflict. A student is one record per person; import one program and add others from the student record after verification.

**Unverified records.** Confirmation creates an *imported student record* in the state **unverified**. No student, student program or catalog assignment exists yet, so the record is excluded from everything that reads students:

- registration eligibility, holds and seat decisions
- enrollment load, academic standing, degree audit and degree progress
- term census enrollment and the 1098-T figures
- Report Studio, student directories and every other reporting count

**Imported students** (`sis:student:read`) lists the records in pages of twenty-five by state (unverified, verified, rejected) and, from **Show this import**, for one import job. Opening the list is audited; directory-restricted people are marked.

- **Verify** (with `sis:registration:manage`) needs a reason. It creates the student and its first program with the same current-state rows matriculation uses, binds the catalog year derived from the program and start term when one exists, and records an attributed verification fact. Active students start active; inactive students start inactive with the program open; withdrawn and graduated students start inactive with the program closed. No graduation, credential or standing is inferred. Later decisions on the student see its earlier history as unknown, as for other pre-history students.
- **Verify these records** verifies up to one hundred unverified records of one import. The reviewer confirms the count they saw; if the import changed, nothing is verified.
- **Reject** needs a reason. The record is kept, marked rejected; the person stays.

Verification and rejection check the record's version, so a stale screen cannot decide a changed record. Repeating a decision after a lost reply returns without recording it twice.

**Verify these records as they're imported.** At the import step, staff who also hold `sis:student:read` can tick this box when they have already checked the source. Every new record is then verified while the import runs, by the confirming staff member with the import reason, through the same verification as above. The import and the verification are still separate facts in the record's history. Update mode never verifies. Without the box, records wait for the later verification.

**Update records from this source** changes only unverified records that this source imported before. Each changed program, start term, status or end term is recorded as a correction that keeps the original import fact. Given and family name changes go through the ordinary attributed profile change (they also need the account editing duty). An email or institutional ID change is a conflict. A verified record is refused: change the student from the student record. A rejected record cannot be updated.

**Provenance, not fabrication.** The import records its own facts in the single protected event journal, in the `imported_student_record` stream: `StudentRecordWasImported` (source, the other system's ID, job, person, whether the person was created, and the imported program, start term, status and end term), `ImportedStudentRecordWasCorrected` (before and after), `ImportedStudentRecordWasVerified` (student and program created) and `ImportedStudentRecordWasRejected`. Each carries the confirming staff member, the reason and the time it was recorded, which is when it happened in etsis. Nothing is backdated, and no admission, matriculation or graduation event is created. The end term and status are kept as imported facts; they are not turned into withdrawal or conferral decisions. `sis_student_imports` holds each record's current state for paging and locking; every change to it is written in the same transaction as its event.

**Messy source files.** A UTF-8 byte-order mark is ignored. Files that are not UTF-8, such as Windows-1252 exports with curly quotes, are refused with a message to save them as UTF-8. Values are trimmed. Names and IDs that begin with `=`, `+`, `-` or `@` are refused, because spreadsheets would run them as formulas when staff later export them; the same rule now applies to people intake and catalog codes and titles. Duplicate source IDs, including IDs that differ only by letter case, are conflicts. Fix rows marked **Correct in the file** in the source, or leave them out.

Processing runs on the server in batches of ten students, with the same job, notice and recovery behavior as other imports. A queued job records the job ID on every imported record. Confirming the same review again returns the original job.

Migration `20261229000005_CreateSisStudentImports` adds the empty `sis_student_imports` table (ULID keys, unique source and lower-case external ID, foreign keys to people, programs and terms). It compiles for the MySQL, PostgreSQL, SQLite, SQL Server and Oracle dialects, can run twice, and refuses to roll back because the records' history is in the event journal. It was applied to the configured DDEV database on December 29, 2026.

### Testing with a messy legacy export

`tests/Support/MessyLegacyExport.php` generates fictional eduTrac-shaped exports for students, people and programs, with `example.test` addresses: a byte-order mark, Windows-1252 curly quotes, trailing spaces, mixed-case codes, duplicate source IDs (including case-only differences), blank required fields, unknown program and term codes, a date where a term code belongs, an existing person, one person with two programs, withdrawn and graduated statuses, very long names, spreadsheet formulas, and comma, semicolon and tab delimiters. `StudentImportTest` and `CatalogImportUpdateTest` run the student, people and catalog importers against it. It also generates eduTrac `stac`-shaped course history and transfer credit files: lower-case codes, decimal-comma credits, `W` and `I` grades, a repeat in a later term, unknown grades and courses, a future term, case-only duplicate IDs, an unverified student, earned credits that disagree with the grade, a formula, a blank term, the same course twice in one term, transfer rows with no internal equivalent, a failing transfer grade and an unknown institution code. `CourseHistoryImportTest` runs the course history importer against them.

## Import course history

**Import data → Import course history** is phase 2 of history import: past course grades and transfer credit for students who already exist. It needs `sis:import:manage` and `sis:student:read`. Choose the **Destination**: **Past course grades** or **Transfer credit**, one file each.

1. Enter the **Source name** used for the student import, choose the mode, the CSV, its delimiter and a reason, and choose **Read columns**.
2. Map the fields. Both destinations need **Source row ID**, **Term code**, **Course code**, **Credits attempted** and **Grade**, and either **Student source ID** (the ID used by the student import from the same source) or **Institutional ID**. **Program code** picks the program when an institutional ID names a student with several. Past grades may add **Credits earned**, which is checked rather than imported, and **Section code**, which is ignored. Transfer credit also needs **Institution** and **Course at the institution**, and may add **Institution code**, **Course title at the institution**, **Grade at the institution** and **Completion date** (the term end date when missing).
3. Choose **Review course history**.

**What is checked.** Every row names one existing student, one ended term, one catalog course and a grade in the student's program grading scale. Grades are never guessed. Credits accept a dot or comma and up to three decimals. Conflicts that stop the import: a student the source never imported, an imported student still unverified or rejected, a term that has not ended (current and future work goes through registration), an unknown or ambiguous course, an unknown grade, a failing transfer grade, an unknown institution code, a duplicate source row ID, two rows with the same student, course and term, and, in add mode, a row this source already imported. Transfer work without an internal equivalent needs a course in this catalog, such as a general elective; a row without one is corrected in the file.

**Held rows.** A row that imports but deserves a person's look is marked **Import, held for review**: credits earned that disagree with the grade's rules, or a course the student already has in the same term. Held rows are never verified as part of the import.

**Unverified until verified.** Imported rows count nowhere until staff verify them: not in GPA, standing, degree progress, transcripts, prerequisites or reports. Imported coursework never creates registrations, seats, charges, waitlist or Moodle enrollments, or census rows.

**Imported course history** (`sis:student:read`) lists rows by state, with **Imported from** the source and row ID, and opening the list is audited.

- **Review student** shows one student's unverified rows, with credits and a GPA estimate before and after verifying. The estimate uses institutional grades only and ignores repeat rules; the transcript applies the policy. **Confirm verification** (with `sis:gradebook:amend`, and `sis:transfer:manage` for transfer rows) needs a reason and the count of rows the reviewer saw.
- **Show this import** offers **Verify these students' rows** for up to one hundred students of one import at once, with the same count check.
- **Reject** needs a reason. The row is kept, marked rejected.

**Verify these records as they're imported.** Staff who hold the verify duties can tick this box at the import step. Rows that pass every check are verified while the import runs, by the confirming staff member with the import reason. Held rows stay unverified. Update mode never verifies.

**What verification writes.** A past grade becomes institutional academic credit with a code of its own, *imported academic credit*: the term, the current catalog course code and title, the attempted credits, and earned credits and quality points derived from the grade. Repeats are handled by the repeat policy like any other attempt. Transfer credit becomes ordinary transfer credit whose source is the import, with the institution, the course and grade at the institution, and no equivalency rule. Both are attributed to the student's program and queue an [academic standing check](academic-standing.md). Students and transcripts show the coursework normally; staff see where it came from.

**After verification.** Correct an imported grade or its credits from **Imported course history → Correct** (`sis:gradebook:amend` and `sis:gradebook:closed`); the original imported fact stays in the history. Correct imported transfer credit from the student's transfer credit record, like any other award. **Update records from this source** refuses verified rows and changes only unverified ones, keeping the original import fact.

**Events and replay.** Importing, correcting, verifying and rejecting are events in the one protected journal (`imported_course_history`), recorded when staff confirm them, with the actor and reason, under expected-version concurrency and idempotent by source and row ID. Verification adds an `imported_academic_credit` or `transfer_credit` stream. Nothing is backdated, and no registration or grade-posting event is made up. The current rows are rebuilt from those events and checked against them.

Processing runs on the server in batches of twenty-five rows. Migration `20261229000006_CreateSisCourseHistoryImports` adds `sis_course_history_imports`, `sis_imported_course_credits` and `sis_imported_transfer_awards` and adds imported awards to the transfer source view. `20261229000007_AddSisImportedTransferReceipts` rebuilds the transfer correction receipt table, copying and counting every receipt, so imported awards keep correction receipts too. Both support every PDO driver, refuse to roll back, and were applied to the configured DDEV database on December 29, 2026.

## Import opening balances

**Import data → Import opening balances** is phase 3 of history import: each student's balance brought forward from another system. One row is one student's balance for one term. It needs `sis:import:manage`, `sis:student:read` and `sis:finance:read`.

1. Enter the **Source name** used for the student import, the mode, the **File currency** (one currency per file), the CSV, its delimiter and a reason.
2. When the currency has active accounting, enter the **Opening balance account code**: an asset or equity account in that currency, such as opening balance equity, that takes the other side of each balance. Leave it blank when accounting is not set up yet.
3. Enter the **Control totals** from the older system's closing worksheet: **Total owed** (the sum of positive balances), **Total credit** (the sum of credit balances, entered as a positive amount) and the **Worksheet reference**. Choose **Read columns**.
4. Map **Source row ID**, **Term code**, **Currency**, **Balance** and **Balance as of**, either **Student source ID** or **Institutional ID**, and optionally **Memo**. Choose **Review opening balances**.

**What is checked.** A positive balance is owed and a negative one is a credit, written with a leading minus or in parentheses. A currency symbol is allowed; a dot or comma decimal is accepted up to the currency's decimals, and thousands separators are refused rather than guessed. The as-of date cannot be in the future. Conflicts that stop the import: a student the source never imported, an imported student still unverified (verify the imported student first) or rejected, an unknown term, a row in another currency than the file, a student account for that term in another currency, a duplicate source row ID, two rows for the same student and term, and, in add mode, a row this source already imported. A balance of zero is allowed: it is recorded and verified, and nothing is posted.

**Control totals.** The import is refused unless the file's owed total and credit total each match the worksheet exactly. Both are checked, because equal net totals can hide offsetting errors.

**Held rows.** A row for a student and term that already has an unverified or verified imported opening balance, from any source, is marked **Import, held for review** and is never verified as part of the import.

**Unverified until verified.** An imported balance is on no student account, statement, report, 1098-T or journal until finance staff verify it.

**Imported opening balances** (`sis:student:read` and `sis:finance:read`) lists rows by state, and opening the list is audited.

- **Review student** shows one student's unverified balances beside the student's current account balances. **Confirm verification** (`sis:finance:post`) needs a reason and the count of rows the reviewer saw.
- **Show this import** offers **Verify these students' balances** for up to one hundred students of one import at once, with the same count check.
- **Reject** needs a reason. The row is kept, marked rejected.

**Verify these balances as they're imported.** Staff who hold `sis:finance:post` can tick this box at the import step. Balances that pass every check are verified while the import runs, by the confirming staff member with the import reason. Held rows stay unverified. Update mode never verifies.

**What verification writes.** One entry on the student's account for that term, opening the account if needed: a charge for an amount owed, or a credit for a credit balance. It is dated at verification, and the as-of date is kept with it. The entry carries the verifier, source, row ID, job and import row. No earlier charges, payments or journals are recreated. Staff see **Brought forward from** the source with the row and as-of date; students see **Balance brought forward**, with no source, row or internal IDs. When the currency has active accounting, the same transaction posts one journal: receivables against the opening balance account. Without accounting, the entry joins the later [opening-position conversion](student-ledger-opening-positions.md) like any other recorded balance. While that conversion is in progress, opening balance imports and verification are refused.

**Due dates and 1098-T.** There is no due-date column: the system has no past-due or late-fee rules to apply it to, so the older system's due dates stay with that system. Balances brought forward are excluded from 1098-T figures, as neither qualified charges nor money received in the year.

**After verification.** Change a verified balance on the student account: reverse the entry, or credit a brought-forward charge. **Correct amount** is not offered because the entry was not recorded by staff. **Update records from this source** refuses verified rows and changes only unverified ones, keeping the original import fact.

**Events and replay.** Importing, correcting, verifying and rejecting are events in the one protected journal (`imported_opening_balance`), recorded when staff confirm them, with the actor and reason, under expected-version concurrency and idempotent by source and row ID. The posted entry is an ordinary `student_account` event whose `balance_forward` source names the verification event, and the ledger checks one against the other before placing any journal. Nothing is backdated.

Processing runs on the server in batches of twenty-five rows. Migration `20261229000008_CreateSisOpeningBalanceImports` adds `sis_opening_balance_imports`. It supports every PDO driver, refuses to roll back, and was applied to the configured DDEV database on December 29, 2026.

### Opening balances in the messy legacy export

The fictional export adds a balance file: owed amounts with a dollar sign, a credit in parentheses, a zero balance, a decimal comma, a thousands separator, an unknown and an unverified student, duplicate row IDs differing only in case, a future as-of date, an unknown currency, a second currency, the same student and term twice, a spreadsheet formula in the memo, and a minus inside parentheses.

## Server processing, progress and notifications

If an activity page fails to load, **Refresh** retries the same page. A reply for another page or another selected job clears the view. An empty page is shown only after its requested position is verified. Returning from **View progress** restores the page where you selected the job.

If a catalog queue confirmation is interrupted, the file, mappings and row choices stay locked. **Check saved import** reads the original job and verifies its destination and record count. If it is still awaiting confirmation, use **Retry original import confirmation** to submit the same review.

All supported imports use the same durable queue. The worker revalidates the submitting account's current sign-in access and required permissions; it never borrows a browser session. One pass processes up to 100 catalog records or ten people, inside a transaction that also advances the cursor. A lost process rolls back that current batch. A two-minute lease lets a later worker resume from the last committed cursor; independent workers cannot both commit the same cursor. Processing must finish within one day of submission.

**Import activity → View progress** shows queued/processing/completed/needs-attention status and processed, created, linked, prior-import and excluded counts. Use **Refresh** for the current server result. Completed or stopped jobs create one persistent personal **Import updates** notification. The bell checks unread import notices once a minute while the workspace is visible. Open **Import updates** to view all retained notices, page through them, or permanently delete them. Close and reopen the section to reload the list. Deleting a notice removes its database row; a completed retry does not recreate it. Job results and domain receipts remain separate from disposable notifications.

If a job stops, its first **processed** data records have been committed; none after that cursor were imported. The failed batch has no partial domain writes. Review the displayed reason, correct the remaining source records and submit a new reviewed file containing only the unprocessed data. This is especially important for people, where repeating already created emails blocks intake. Full-file rollback is not promised. Source changes are never silently approved by a worker.

Encrypted source artifacts are deleted on completion, when a job stops, or when an abandoned review expires and the worker next cleans it up. Minimal job metadata and encrypted domain operation receipts remain for reconciliation and original retries. Notifications contain no person names, email addresses, source rows or correction reasons. All activity/notice reads and mutations enforce the signed-in owner, private/no-store transport and ordinary browser CSRF protection.

## Run the server worker

The same worker also serves [automatic payout statement inventories](processor-reconciliation.md#import-an-automatic-payout-statement). These use fifty provider entries per step and a second retrieval pass. The job's `total` is one statement; its statement drawer shows entry/check progress. Provider I/O runs outside database locks, then its result is fenced by the job lease and accepted atomically with the private inventory checkpoint. Cancelling during that read prevents its late acceptance. The catalog, people and photo batches retain their existing counts and transaction boundaries.

Staff can use **Import activity → Cancel remaining import steps** for an owned queued or running job. Cancellation takes effect at the next transaction boundary; an in-flight step can commit first. Already accepted records and their counts remain, the encrypted queued source is removed, and one private cancellation notice is issued. Original submission retries return the stopped job rather than restarting it. Review a new import for remaining records. Deleting the notice does not delete business records or restore the job.

If the cancellation reply is interrupted, use **Check import progress** to read the same job. A saved cancellation displays the retained processed count. If the job is still queued or running, the refreshed progress view offers cancellation again.

The Codefy `ConsoleCommand` is `sis:imports:run --limit=2` (one through twenty batches). It stops between batches after twenty seconds and prints only status/count metadata. Run it using the server's configured PHP interpreter, with a process memory cap and an outer deadline. The supplied launcher accepts that interpreter path:

```sh
/bin/sh tools/run-import-worker.sh /path/to/server/php
```

The launcher holds a single filesystem worker lock, runs low-priority passes capped at 128 MiB/thirty seconds, and pauses fifteen seconds between passes. Database leases/cursors protect writes independently of that local process lock. Configure one supervised launcher per application deployment; production may instead schedule bounded console passes. Monitor worker availability: a queued job requires a running server worker, regardless of browser state. There is no browser-driven fallback for actual importing.

DDEV installs `.ddev/sis-imports.conf` through `.ddev/web-entrypoint.d/sis-imports.sh`, so its ordinary supervisor starts the launcher in the web container. This development worker was activated without a container restart. Inspect it with `ddev exec supervisorctl status sis-imports`; start/stop it with supervisor when needed. Local DDEV uses the same physical computer, while a hosted deployment runs on its server. The defaults deliberately keep one worker and small sequential batches.

Configure the web server/PHP to accept the bounded request envelope (for example `post_max_size=32M` and a matching request limit). The application allows an eight-MiB decoded review envelope for CSV escaping and explicit row choices, while enforcing the two-MiB source-file limit and 5,000-record limit. Other workspace routes retain their existing smaller request allowance. Background work removes the need to keep a browser request open; it does not remove upload, server memory or institutional validation limits.

Migrations `20261125000013_CreateSisPersonImports` and `20261125000014_CreateSisBackgroundImports` add four empty ULID-keyed receipt/job/artifact/notice tables. They copy or delete no existing records, grant no permissions, and add no parallel event journal. SQLite execution and all five framework DDL dialects are checked. They were applied to the configured PostgreSQL database after a server-enforced read-only snapshot: all original business-table fingerprints and application-role flags matched afterward. The original 235-table/1,101-row database grew to 239 tables/1,103 rows, with only two extra migration-ledger entries. Protected history remained 17 streams/20 events/20 receipts/20 associated references. Native concurrent importer/load qualification on other engines remains release work.


Selected PostgreSQL and SQLite [server import recovery](native-workflow-qualification.md#server-import-recovery) now covers real process interruption, lost replies, committed cursor recovery, competing claims/confirmations and later source/permission conflicts with fictional data. This includes 21-person and 101-course jobs; it does not establish production throughput, other-engine acceptance or full backup restoration.
