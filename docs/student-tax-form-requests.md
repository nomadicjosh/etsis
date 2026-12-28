# Private 1098-T requests

In **Student accounts**, choose **1098-T requests** under your student record. Enter the tax year shown on the form. Choose **Request a paper copy** or **Request a correction review**. You can use this page even if you have no current term bill.

Verify your mailing address with Student Accounts through the institution’s approved channel. Keep tax identification numbers, tax forms and address details out of messages. The portal asks only for a year and the type of help you need.

## Check a request

**Back to requests** shows your current list. Use **Next requests** for older entries and **Previous requests** to return. **Reload requests** starts at the first page. Returning from a cancellation checks the original page and focuses the request if it is still there. You can cancel an open request. Each student can have one open request per type and year. If a confirmation is interrupted, **Check saved request** reads the reference and compares the saved action with the original request. It makes no submission. **Retry original request** repeats the captured submission if you still need it.

### Find a confirmation by reference

Keep the **1098-T request reference** private. After reopening Student accounts, choose **Find a saved 1098-T request**. Enter the reference to see the year, request type, time and current status. A later cancellation or office outcome remains visible with the request.

In the office queue, **Find an outcome I recorded** verifies a completed action by the signed-in staff member, including after the request leaves the open queue. The receipt omits names and institutional IDs. Only the original staff member with current access can retrieve it. If the office cannot verify the result, check with Student Accounts before repeating any external work.


- **Paper copy mailed** means the office recorded that it mailed a copy. Allow for postal delivery.
- **Review completed** means the office finished its review. Contact Student Accounts for the result.
- If asked to contact Student Accounts, use the institution’s published office contact details.

Submitting a request does not establish eligibility, change a filing or give consent for electronic delivery. The office works out the amounts separately with [1098-T figures](1098-t-figures.md). Electronic delivery remains a separate institutional process subject to the [IRS instructions for Forms 1098-E and 1098-T](https://www.irs.gov/instructions/i1098et).

## Office review

In **Students**, open **1098-T requests** and select **Review request**. Check the current directory privacy notice and match the institutional ID and tax year in the authorized office system. Apply the institution’s identity verification and release procedures. No addresses, forms or tax numbers are displayed here.

**Back to requests** checks the same office queue page and restores focus to the reviewed request if it is still open. A completed outcome can leave the page empty. Choose **Previous requests** to return to earlier entries.

The queue verifies ownership after audit, including the request that determines whether another page exists. A request whose student account was relinked cannot create a continuation for an otherwise verified page.

If a request or queue page changes while access is being checked, reload it before proceeding. After a lost or mismatched confirmation, the saved outcome must identify the same original request time, student, year and request type.

For a paper-copy request, **Open the student copy to print** opens the [student copy](1098-t-figures.md#student-copy-copy-b) for the request's year. Confirm a mailing only after it has been sent to the verified address. Record a completed review only after the office has finished it. If the student needs to contact the office, choose **Close and ask student to contact the office**. This records a portal status. It sends no message. Reload if the student cancelled or another staff member closed the request.

The office needs all three permissions `sis:student:read`, `sis:finance:read` and `sis:finance:tax-forms`. Migration `20261215000001` creates the last permission without assigning it to a role. Staff cannot process their own requests. Requests stay bound to the initiating account, person and student. A changed account link requires independent office review. Reassigning an account does not transfer these records.

The database retains encrypted request and outcome details with the original actor and timestamps. The queue uses internal identifiers and open or closed state for filtering. Reads and changes are audited. Include this correspondence in the institution’s retention and protected recovery procedures.
