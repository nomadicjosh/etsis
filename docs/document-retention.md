# Uploaded document retention

Uploaded admissions documents, such as transcripts from other schools, test score reports and identity documents,
are kept for the institution's retention period. After that, the person is listed for staff review. Documents are
removed only when a staff member approves it, and never while a hold applies. The defaults are:

- **Three years** after the latest admissions decision for an applicant who never enrolled.
- **Five years** after the last enrollment for a student.

Each institution can change both periods. Open **Tools → Document retention review** in the staff workspace.

This works like [advising record retention](advising-record-retention.md). It covers the private admissions document
store described in [Admissions workbench](admissions-workbench.md#private-working-documents), whether files are kept
locally or on [Amazon S3](private-s3-documents.md).

## What is covered

| Record | Under this retention |
| --- | --- |
| Uploaded admissions documents (`sis_admission_documents`) and their stored encrypted files, locally or on S3 | Removed on approval |
| Files under a per-file hold, an application (case) hold or a person hold | Always kept |
| Files selected as evidence for a recorded admissions decision | Always kept |
| Files whose own retention date (from their category or an explicit extension) is later than today | Kept until that date |
| Files still being scanned | Kept until the next review |
| Profile photos and issued transcripts | Not covered: they are profile and academic records with their own rules |
| Admissions decisions, enrollments, grades and other event-backed history | Never touched |
| Audit entries | Kept under the audit retention; they hold no file names or contents |

Removal uses the existing reviewed file disposal. Each removed file's name and details are replaced by an encrypted
receipt that records who approved it, when, the reason and the review reference. The document worker
(`sis:admissions:documents`) then deletes the stored file, from local storage or the exact S3 version. A hold placed
after approval still preserves bytes that have not been deleted yet. The system also keeps a **disposition record** for
each decision: how many documents there were, how many were removed, the dates measured from, the periods in force,
who approved it, when, and the reason (encrypted). It holds no file names or contents.

## How the date is worked out

- A person is measured as a **student** when their student record has a counted enrollment: a registration (staff or
  self registered) or a withdrawal after attending. **Last enrollment** is the latest end date of those terms.
  Everyone else is measured as an **applicant who never enrolled**, including someone admitted who never registered.
- **Latest decision** is the date of the newest recorded admissions decision across the person's applications:
  admitted, not admitted, withdrawn or matriculated. It comes from the protected decision history.
- The period starts from the **latest** of the last enrollment, the latest decision and the newest upload. A file
  uploaded after a decision therefore gets the full period too.
- **Past retention** means that start date plus the period (three or five years) is today or earlier (UTC).

A person is never listed while:

- they have an application still waiting for a decision;
- they are enrolled in a term that has not ended;
- a decided application has no recorded decision date (for example, records converted without their decision history).
  Nothing can be measured, so the documents stay;
- none of their documents may be removed, because every file is held, used as decision evidence or still within its own
  retention date.

## The review list

A scheduled task (`sis:documents:retention --apply --limit=100`, hourly) examines a batch of people with retained
documents and continues where it stopped, so everyone is checked in turn. It lists people who are past retention and
have at least one removable document, and removes listings that no longer apply. It never deletes a document and
writes no history. Operators can run it by hand:

~~~sh
php codex sis:documents:retention --apply --limit=100
~~~

Each listed person shows their name, institutional ID, whether they were measured as an applicant or a student, the
latest decision or last enrollment, the newest and oldest upload, the date they became past retention, how many
documents are kept and how many are ready to remove. The list never shows file names or contents. Opening the list is
audited.

## Approve removal or keep longer

Choose **Remove documents** or **Keep longer**, give a reason of up to 500 characters (and, to keep, how many more
years: 1 to 10), then **Review**. The review checks the documents as they are now and covers exactly the files ready to
remove. **Confirm** applies the decision once.

At confirmation the system locks the person and checks everything again. It refuses the decision when:

- the person applied again, enrolled again, uploaded a newer file or a period was lengthened;
- a case, person or file hold was placed, or the set of removable files changed since the review;
- the listing changed or is no longer waiting.

If the reply is lost, **Retry original request** sends the identical decision; it is applied at most once.

Removal removes only the files that were ready to remove. Protected files stay, and the person is listed again only if
something else becomes removable later. **Keep longer** removes the person from the list until the extra years have
passed.

## Holds

This review uses the existing admissions document holds; there is no separate hold list. To keep documents, open the
application's **Documents** panel and use **Document preservation**: an application hold keeps that application's
files, and a person hold keeps every admissions file of that person, including later uploads. A per-file hold under
**File controls** keeps one file. A person hold keeps the person off the list.

**Separation of duties:** as in advising record retention, the staff member who released the person's most recent
person hold, or the most recent application hold on any of their applications, cannot approve removing that person's
documents. **Remove documents** is not offered to them; the screen explains why, and the server refuses it at review and
again at confirmation. Another person must approve the removal. They can still choose **Keep longer**. Per-file holds
record no releasing staff member, so they don't count.

## Permissions

The screen and every decision need workspace entry (`admin:dashboard`), `sis:admissions:manage` and the protected
document retention duty `sis:admissions:documents:retain`, held by the same staff member. That duty already governs
document holds, retention categories and per-file removal, and is granted to no role on installation. No new permission
is added.

## Settings

Both periods are whole numbers of years from 1 to 50. Changing them is audited
(`admissions.document_retention_policy_changed`) and checked against the version you opened. They apply to the next scan
and to every later approval.

## Audit entries

| Action | When |
| --- | --- |
| `admissions.document_retention_read` | The review list was opened |
| `admissions.document_retention_reviewed` | A removal or keep was reviewed |
| `admissions.document_disposal_approved` | One file's removal was approved (one entry per file) |
| `admissions.documents_retention_disposed` | A removal decision was carried out |
| `admissions.documents_retention_kept` | Keeping longer was approved |
| `admissions.document_retention_policy_changed` | A retention period changed |

## Backups and exports

- **Encrypted backups** contain document files as they were when the bundle was captured. Removal does not reach into
  existing backups; they leave when the institution's backup rotation removes them. Set that rotation so backups do not
  outlive the document periods by more than the institution accepts.
- **Restoring a backup** could bring back files removed after the backup was taken. Restores are cold and isolated and
  are never activated automatically. Before promoting a restored copy, run the
  [removed-records check](encrypted-backups.md#check-for-records-removed-after-the-backup): it finds files whose
  removal the live system approved and, with `--apply`, deletes them from the isolated restore only.
- **Exports and reports** never include document files or file names; Report Studio has no document source. A file a
  staff member downloaded is outside the system and is the institution's responsibility.

## Migration

Migration `20261229000004_CreateSisDocumentRetentionReview` adds the periods row (three and five years), the review list
and the decision records. It supports every PDO driver, is safe to run twice and refuses rollback. It deletes and
converts nothing.

## Limits

- Individual per-file removal under **File controls** still follows that file's own retention date. It is a separate,
  deliberate reviewed action and is not held back by these person-level periods.
- A decided application without a recorded decision date keeps its documents until its decision history is recorded.
