# Enrollment agreements and electronic signatures

Enrollment agreements connect an institution's published plain-text terms to an existing student and term. The signed-in owner can read, decline or electronically sign those exact terms and save a copy. Publication, assignment, consent, signature, decline and withdrawal remain separate recorded decisions. Signing creates no registration, charge or registration restriction.

## Prepare access and approved terms

Apply migration `20261207000000_CreateSisEnrollmentAgreements` through the configured migration runner. It adds ULID agreement headers, encrypted document storage and three independent permissions; it grants none to existing roles or users. Staff also need `sis:student:read` and the normal workspace entry duties.

| Permission | Allows |
| --- | --- |
| `sis:agreements:read` | Read publications, assigned terms, decisions and copies. |
| `sis:agreements:publish` | Publish or revise terms and retire them from future assignment, with agreement read access. |
| `sis:agreements:manage` | Assign, withdraw and explicitly replace an assignment, with agreement read access. |

Open a student's **Enrollment agreements** task, then **Agreement publications**. Enter the title, exact terms, electronic-record consent/access requirements, paper-copy/alternative-signing/consent-withdrawal instructions and private reason. Review the complete text before confirmation. Mark **Available for new assignments** to permit assignment. Clear it in a separately reviewed publication to retire future use. Later publication changes retain all earlier versions and never change assigned terms.

An institution must approve the actual agreement wording, disclosure scope, identity assurance, alternative process and retention policy for its jurisdiction. The built-in signature records authenticated consent and typed-name intent; it does not provide a certificate-backed digital signature or establish legal compliance by itself. The US [E-SIGN record/consent provisions](https://uscode.house.gov/us/usc/119-124/t15/s7001/) illustrate why access, retainable records and specific consumer disclosures matter when applicable. Approve paper and accessibility accommodations through the institution's separate process.

### Retire a publication

Clear **Available for new assignments** and review the publication. The review and saved publication list identify it as retired. The assignment form excludes retired publications and explains when none are available. Even an assignment reviewed before retirement cannot be confirmed afterward. If the retirement response is lost, retry that original publication command.

Retirement does not withdraw or otherwise change an existing agreement. It leaves earlier signed copies intact and is separate from institution-wide or campus-wide enablement.

## Assign the exact publication

Choose **Assign enrollment agreement**, an available publication and the student's actual term. An optional signing deadline uses the application clock's calendar date and includes that date. Add a private reason, review and confirm. The assignment freezes the publication/version, recipient identity, term label, disclosures and deadline; changes to today's publication or name do not rewrite that original record.

Lists read twenty records at a time. Previous/next pages and additional publication/term choices are bounded to fifty pages per discovery. Return to start a new discovery when the bound is reached. Unavailable initial reads offer **Retry agreement read**; private access loss clears the work.

### Recover assignment choices

If published agreements or terms cannot load, use that field's **Retry choices** action. A retry repeats the same page and preserves the other selection and draft. A failed later page does not remove choices from earlier verified pages. **Load more choices** requests the next page explicitly. A malformed, repeated or denied result clears the private view.

The term chooser checks that even an empty reply matches its requested page. Publication and student agreement lists verify the next record against protected history before offering a continuation.

## Carry revised terms into a later term

Revise a publication to create a new version, then select that published version and the later term when assigning the agreement. The selection, review and assigned record identify the version. The new term has a separate unsigned assignment and requires its own signature. Publishing a new version alone does not replace an existing assignment.

The signed HTML and PDF for the earlier term remain exact retained originals after the later term is signed. Site and institution controls, signature-based registration holds, guardian co-signature and institution-led records retention remain separate.

## Read, sign, decline and keep a copy

**My campus → Enrollment agreements** opens a private list of the signed-in student's assignments. Use **Review agreement and respond** for a pending agreement within its deadline, **View agreement and signed copies** for a recorded signature, or **View recorded agreement** for other retained records. A passed deadline is shown separately from the recorded status. It does not turn a pending agreement into a decline or remove its terms. The institution must arrange an alternative or a new assignment.

The list uses the current linked student identity, not the full campus profile, and does not load grades, balances, contact details or private staff notes. A linked applicant without a student record sees a separate explanation. Exact page retries stay local. Leaving a record rereads the same list page and restores focus to the selected agreement if it is still there. **Refresh agreements** starts a fresh discovery.

The record displays its original terms, disclosures, status and curated recorded decisions. **Save accessible HTML copy** and **Save PDF copy** are available before signing and clearly identify unsigned copies.

To sign, choose **Sign enrollment agreement**, type a name, and independently confirm electronic-record consent, intent to sign these exact terms, and access to a retainable copy. Review the displayed terms and signature, then confirm. Only the current linked owner can make this decision; staff cannot sign as a proxy. The owner may instead choose **Decline agreement**, explicitly attest that choice, review and confirm. Declining changes neither enrollment nor the student's balance. After the deadline, the institution must arrange an alternative or a new assignment.

Signing atomically retains the original HTML/PDF bytes, their hashes and sizes, the actual owner, consent attestations and recorded time. Copies are encrypted in the database, read under current authorization and checked against the recorded hashes. A later publication or assignment withdrawal cannot change those original signed files. The HTML is the accessible reading copy; automated checks do not certify PDF accessibility.

## Withdraw and explicitly replace

The replacement form displays the original term as fixed. The replacement's **View original withdrawn agreement** opens only its recorded predecessor for that student and term. It is read-only and preserves access to the predecessor's copies under existing authorization. **Back to replacement agreement** rereads the replacement and restores keyboard focus without carrying over the old signature or consent.

Authorized staff can **Withdraw agreement assignment** with a reviewed reason. The original signature, copies and decisions remain available. This releases the assignment for institutional follow-up; it does not cancel enrollment, void a legal contract or settle contractual consequences.

To replace an assignment in the same term, open the withdrawn record and choose **Assign replacement agreement**. Review a current publication for the same student and term and confirm a new, initially unsigned assignment. Its explicit replacement reference preserves the earlier record separately. No signature transfers to the replacement, and no paper signature is inferred.

Each withdrawn agreement can have only one direct replacement. If another staff member confirms while your replacement form is open, use **Refresh agreement context** after the stale review or confirmation is refused. Refresh opens the recorded replacement without resubmitting your draft. You can also reopen the withdrawn agreement and choose **View recorded replacement agreement**. The withdrawn record no longer offers another assignment once it has a replacement. The link checks the exact student, term and predecessor, and **Back to withdrawn agreement** restores focus to the link. An interrupted read can be retried without submitting another decision. Retrying the original accepted confirmation still returns its own receipt. If that replacement is later withdrawn, start from that record to continue the chain. Earlier decisions and copies remain unchanged.

## Recover a confirmation or read

Working text, review proofs and validated receipts stay in page memory. If acceptance is unknown, **Retry original request** resends the same operation and proof. If the decision was recorded but the required current read fails, **Retry agreement read** only reloads the current agreement or publication. It does not submit the decision again. Fields, fresh review, context refresh and drawer/modal exits stay protected while recovery is pending. The current record may include a later independent decision. A read that predates the accepted receipt cannot replace it.

A definite refusal requires **Refresh agreement context** before a new review. An unavailable refresh retains the exact working fields; a successful refresh permits a fresh review against current sources. A changed publication, identity, deadline, expected version or independent duty can refuse confirmation. Closing or superseding a read makes its later reply inert. Loss of owner/staff read access clears private text and controls.

Agreement and publication lists verify the requested cursor and the order of the returned references. A continuation that repeats an earlier agreement clears the list instead of offering actions or opening terms from the invalid page.

## Preservation and implementation

Both aggregate types, `enrollment_agreement_template` and `student_enrollment_agreement`, use the sole protected `sis_history_events` journal, expected versions, operation receipts, bounded replay, current source checks and mandatory audit. Headers are verified against that journal. `sis_agreement_documents` holds durable encrypted original artifacts, rather than a second event store or disposable cache. Preserve these documents and encryption keys with the database backup and institution-approved retention controls; do not delete them as rebuildable caches.

Rendering reuses [Dompdf](https://github.com/dompdf/dompdf), with remote access, PHP, JavaScript and allowed resource protocols disabled and a fonts-only filesystem root. Plain text is escaped. Documents are limited to one MiB each and stored in bounded encrypted parts. Private routes retain framework CSRF, owner/duty checks, no-store responses and suppressed debug collection. Ordinary readers receive curated decisions, never raw event streams or private staff reasons.

The connected fictional journeys cover publication, assignment, owner signing/decline, retained copies, recovery, withdrawal, separate replacement and genuine charged registration under the same canonical person/student. See [qualification evidence](student-browser-qualification.md#enrollment-agreements-signatures-and-original-copies). Native contention/reconstruction/restore, institution-selected terms and retention, live identity assurance and independent assistive-technology acceptance remain separate release gates. Pell is independent of this workflow.

## Native interruption and contention acceptance

Confirmations acquire the selected student and person locks before loading the latest agreement and receipt. On SQLite, PostgreSQL and MariaDB, two concurrent confirmations of the same signature return one original result and retain one original HTML/PDF set. The cases also verify that if the first process is terminated before commit, the surviving process can complete the signature.

The [selected PostgreSQL qualification](native-workflow-qualification.md#enrollment-agreement-and-directory-privacy-recovery) now exercises publication, assignment and actual signed HTML/PDF through terminated uncommitted transactions and lost accepted replies. Duplicate signature confirmations, signature/decline competition and first-worker commit/process-loss alternatives preserve one valid outcome and one original document set. Later publication, withdrawal, explicit unsigned replacement and expired original retries retain the actual canonical student's charged registration, credits and account facts. The same definitions cover bounded SQLite retry behavior. Broader institution-selected terms/retention, load, complete reconstruction/restore and independent accessibility acceptance remain separate gates.

## Find an agreement receipt

Keep the agreement decision reference shown at review. After a lost confirmation reply, **Check saved agreement decision** checks the original instruction and reads the current record. After you leave, use **Find agreement receipt** on the student’s **Enrollment agreements** page. Publishers can find their publications under **Agreement publications**.

The student who signed or declined can check that original action after withdrawal. Staff can check their own assignments, withdrawals and publications with the corresponding current permissions. The receipt shows the title, version, original action and time. Choose **Open current agreement** to verify the original action against that agreement’s history and retrieve retained copies. The history must account for the current version, status and retained signature before the reader shows the terms or copy links. From a withdrawn agreement, **View recorded replacement agreement** opens the verified replacement for the same student and term. Return to the withdrawn agreement to retrieve its original copies. A receipt lookup never signs, withdraws or reassigns terms.
