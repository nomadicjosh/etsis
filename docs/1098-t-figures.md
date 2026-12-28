# 1098-T figures

The SIS works out the yearly amounts for Form 1098-T, Tuition Statement, from the postings recorded on student accounts. It produces a file for the institution's filer and a printable student copy. **Filing with the IRS stays with the institution.** The SIS does not submit anything through FIRE or IRIS. It also does not deliver forms electronically, because electronic delivery needs the student's consent.

The rules below follow the [IRS Instructions for Forms 1098-E and 1098-T](https://www.irs.gov/instructions/i1098et) (2026 revision). Check each year's instructions before filing.

## Open the figures

In **Students**, choose **1098-T figures**. This needs all three permissions `sis:student:read`, `sis:finance:read` and `sis:finance:tax-forms`, the same as the [1098-T request queue](student-tax-form-requests.md#office-review).

1. Enter the **Tax year** and choose **Show figures**. The list has 25 students per page. It includes every student who had a posting recorded or reversed in that calendar year.
2. Each row shows boxes 1 and 4 to 9 and whether a form is needed. The row also warns when no permanent address is recorded and when the student has postings in a currency other than US dollars. Those other-currency postings are left out.
3. **Details** shows how the amounts were worked out and lists every posting of the year, up to 400 lines. The amounts always include all postings.

Staff cannot open, print or change their own figures. Another staff member must review them. The list marks your own row.

Every list, details view, copy and download is audited.

## Which charges count

Charges recorded as tuition count as qualified tuition and related expenses. So do course (section) fees, term fees and per-credit fees. Charge credits on those charges reduce them.

A **manual charge** counts only after staff mark it as a qualified tuition or fee:

1. In **Details**, open **Change whether this charge qualifies** on the charge.
2. Give a reason, then choose **Mark as qualified tuition or fee** or **Mark as not qualified**.

Only tuition and fees required for enrollment qualify. Housing, parking, fines and transcript fees do not.

Each decision is recorded separately, with the staff member, the time and an encrypted reason. A later decision is added after the earlier ones and never replaces them. Two people working from the same version cannot both save: the second must reload. The posting itself is never changed.

A correction of a charge, and a credit on a charge, follow the decision made for the original charge.

## How the boxes are worked out

### Box 1: payments received for qualified tuition and related expenses

The IRS asks for payments received from any source during the year, less refunds made during the same year that relate to those payments. Box 1 is not reduced by scholarships in box 5. It may not be more than the qualified charges.

The SIS does not record which charge a payment was meant for. It therefore uses one allocation rule for every student:

- **Payments** of every kind count, including card, cash, check, loans, scholarships and grants, less refunds.
- Payments cover **qualified charges first**.
- **Covered** is the lower of net payments and qualified charges at a moment in time.
- **Box 1** is how much covered grew during the year: covered at the end of the year less covered at the start.

So a payment counts in the year it is received, but only once there is a qualified charge for it to cover. This includes charges billed in an earlier year. A payment made before its charge is billed counts in the year the charge is billed. A refund in the same year reduces box 1. A refund that takes covered below its starting level is reported in box 4 instead.

Example: a student is billed $1,200 of qualified tuition and pays $500 by card. A $300 scholarship is posted the same year. Box 1 is $800 and box 5 is $300. If the student also had a $400 parking fine, nothing changes, because the fine is not qualified.

The working in **Details** shows these numbers:

- qualified charges billed before and by the end of the year
- net payments before and by the end of the year
- the covered amount at the start and the end of the year

### Box 4: adjustments made for a prior year

Box 4 is the amount by which covered fell during the year. This happens when qualified charges billed in an earlier year are reduced or credited, or when payments are refunded. The IRS describes box 4 as reductions of amounts reported for a prior year.

### Box 5: scholarships or grants

Box 5 is the total of payments recorded this year with the payment method **Scholarship** or **Grant**, less reversals of those payments made in the same year.

Aid postings from the aid module are not counted yet. This includes Pell and institutional awards, which post without a payment method. Pell is optional and nothing here depends on it. Until these postings are classified, staff must check box 5 against the aid office's records.

### Box 6: adjustments to scholarships or grants for a prior year

Box 6 is the total of reversals made this year of scholarship or grant payments recorded in an earlier year.

### Box 7: amounts for an academic period beginning January to March of next year

Box 7 is checked when two things are true:

- Box 1 has an amount.
- A qualified charge posted this year (and not reversed this year) belongs to a term that starts from January 1 to March 31 of the next year.

### Box 8: at least half-time

The IRS lets the institution use its own half-time standard, provided it meets the Department of Education's. The SIS has no built-in half-time flag. In **Filer details**, list the **load band codes that are at least half-time**.

Box 8 is checked when the student has a recorded load determination with one of those bands, for a term starting in the tax year.

### Box 9: graduate student

In **Filer details**, list the **academic level codes that are graduate**. Box 9 is checked when the student has a program at one of those levels that began by the end of the tax year.

### Staff answers and exceptions

Under **Exceptions and answers for this year**, staff can:

- answer box 8 or box 9 when the records cannot, or choose **Use the records** again
- record one of the IRS exceptions, which removes the student from the filer file:
  - a nonresident alien who did not ask for a form
  - courses with no academic credit only
  - a formal billing arrangement with an employer or government agency
  - qualified charges waived or paid entirely by scholarships

Each change needs a reason. It is recorded with the staff member and time, after any earlier answers, and checked against the version being changed.

The SIS does not apply the scholarship-only exception by itself. Staff record it.

### Calendar year and currency

The tax year runs from January 1 to December 31 in the institution's time zone, using the application time zone. Only US dollar postings count.

## Filer details

Choose **Filer details**. The filer's name comes from **Institution settings**. Enter:

- the employer identification number
- an information contact phone number for an office, not the main number
- the mailing address
- the half-time load bands and graduate levels

Saving needs the same three permissions and is audited.

The details are stored encrypted. The screen shows only the last four digits of the employer identification number; leave it blank to keep the saved number. Forms print the whole number, because the IRS does not allow the filer's number to be truncated.

## Student copy (Copy B)

For a student who needs a form, choose **Student copy (Copy B)** in **Details**. You can also open it from a paper-copy request in the 1098-T request queue, with **Open the student copy to print**.

The copy shows:

- the filer's details
- the student's name, account number and permanent address
- boxes 1 and 4 to 9
- the student's taxpayer identification number, truncated to its last four digits, as allowed for payee statements

**Print** prints only the copy. Record **Paper copy mailed** in the request queue after mailing it.

There is no student copy online. Electronic delivery needs the student's consent under the IRS rules, and the SIS does not collect that consent yet.

The student's address is the current recorded address, in this order: home, mailing, billing, other, campus. The IRS asks for the permanent address. If none is recorded, the copy says **No permanent address recorded**. The SIS never guesses an address.

## Filer file

The filer file needs the separate `sis:person:ssn:read` permission as well, because it carries the whole taxpayer identification number.

1. Choose **Download filer file**.
2. Give a reason. It may not contain a nine-digit number.
3. Confirm that you will give the file only to the institution's filer or tax vendor.

The SIS records each download with the staff member, the time, the number of forms and the encrypted reason. The download is also audited. The file is built in memory, sent with `Cache-Control: private, no-store`, and never written to disk or logs. Store it securely, and delete it once the filing is done.

The file is comma-separated, UTF-8, with every value quoted. Values that start with `=`, `+`, `-` or `@` are prefixed with `'` so spreadsheets do not run them as formulas. It has one row for each student who needs a form and is not excluded. Students are in ID order.

| Column | Meaning |
| --- | --- |
| `tax_year` | Calendar tax year |
| `filer_name`, `filer_ein`, `filer_address_line1`, `filer_address_line2`, `filer_city`, `filer_region`, `filer_postal_code`, `filer_country`, `filer_phone` | Filer details. The EIN is 9 digits with no dash. |
| `account_number` | The student's institutional ID |
| `student_tin` | The whole taxpayer identification number, 9 digits; empty when none is recorded |
| `student_first_name`, `student_last_name` | Recorded legal name |
| `student_address`, `student_city`, `student_region`, `student_postal_code`, `student_country` | Permanent address; address lines are joined with commas |
| `box1`, `box4`, `box5`, `box6` | Dollars and cents, for example `800.00` |
| `box7`, `box8`, `box9` | `X` when checked |
| `address_missing`, `tin_missing` | `yes` when the address or number is missing |

The IRS accepts 1098-T information through FIRE or IRIS. IRIS accepts uploaded CSV files only on its own form-specific templates, downloaded from the IRIS dashboard. The current [Publication 5717](https://www.irs.gov/pub/irs-pdf/p5717.pdf) allows up to 250 records in each file; see also [E-file information returns with IRIS](https://www.irs.gov/filing/e-file-information-returns-with-iris). The SIS file is not an IRIS template. The filer or tax vendor maps its columns to the template they use. Do not file the same returns through both FIRE and IRIS.

## Records and permissions

Migration `20261228000002_CreateSisTaxFormFigures` creates four tables:

- charge decisions
- yearly staff answers and exceptions
- filer-file downloads
- filer details

Rolling it back is refused, so recorded decisions are never lost.

Reasons and filer details are encrypted. Recorded postings are never changed. The figures are worked out again from the postings each time.

Known limits:

- aid-module postings are not yet in box 5
- half-time and graduate status depend on the configured band and level codes
- corrected forms for an earlier year must be prepared from that year's figures, because the SIS keeps no copy of what was filed
