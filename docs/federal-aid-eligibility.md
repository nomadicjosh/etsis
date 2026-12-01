# General federal aid eligibility reviews

**Federal aid eligibility** connects the institution’s actual evidence review to a student’s program pursuit, award year and term. Staff can record **General review clear** or **Follow-up required**, correct a review through a new version, and void a mistaken review without erasing its evidence. An optional Pell-specific evidence review uses the same case and retained sources. The student can read a private summary and earlier outcomes from **Degree progress**.

This milestone completes the general evidence-review case. General and Pell findings do not calculate or authorize a federal award or package Title IV funds, submit data to COD/NSLDS/SAIG, pay a student or establish complete institutional compliance. Those development-roadmap stages remain open. A reviewed ISIR or passing SAP calculation alone is insufficient.

## Permissions and prerequisites

Staff need all four read duties together:

- `sis:aid:eligibility:read` — restricted general review access;
- `sis:student:read` — the student’s record;
- `sis:isir:read` — protected source intake and coordination;
- `sis:aid:sap:read` — the related SAP evidence.

Recording, correcting or voiding additionally requires `sis:aid:eligibility:decide`. The installation adds these two protected permissions without assigning them to ordinary roles. Authorized access administrators grant the appropriate institutional duties; no source permission is implied by the new duties. SQL authority is checked again on reads, reviews, confirmations and accepted retries. Portal owners need their own linked account, rather than staff permissions, and cannot make staff decisions.

Prepare the actual [program pursuit](student-program-assignments.md), [ISIR match and current review](isir-intake.md), [coordinated conflict evidence](isir-cross-year-conflicts.md), and [SAP outcome with notice follow-up](sap-outcomes-and-notices.md). Review the [complete written SAP policy](satisfactory-academic-progress.md) and applicable institutional/federal qualifications separately. A documented external finding cannot waive the automatic source checks.

## Supported award-year and term scope

The initial reviewed rule catalog covers **2026–27**, identified by its starting year `2026`. Its reference edition was reviewed on November 30, 2026. The case model retains the year and rule edition separately, so future reviewed catalogs can be added without changing earlier cases. It deliberately rejects a year with no reviewed catalog. This is not an automatic copy of the previous year’s federal rules.

Select an actual term wholly inside July 1, 2026 through June 30, 2027. For example, a fictional spring term from January 5 through May 20, 2027 is within 2026–27. A crossover term needs a separately qualified future workflow; this case does not split it automatically. The related SAP outcome must cover the full selected term. Creating a review does not create or change terms, registration or enrollment.

## Start and confirm a review

1. Open **Students**, select the student, then **More → Federal aid eligibility**. Choose **Start eligibility review**.
2. Select **Program pursuit**, **Covered term** and **Matched ISIR application**. Choices are private and paged. **Load more choices** continues the relevant list.
3. Choose **Load review evidence**. Read the actual program, ISIR transaction/version and coordination state, SAP outcome/covered dates, notice state and reviewed rule edition. If a case already exists for that pursuit/year/term, choose **Open existing review** and continue from it.
4. For each requirement, choose its **Finding**. A completed finding needs an **Actual evidence review date** and **Private evidence reference**. Use the approved case/file reference, not the document contents.
5. Select **General review outcome**, write **Message visible to the student** and **Private staff reason**, and check the qualification attestation. The student message must contain only appropriate next steps, not private evidence details.
6. Choose **Review eligibility action**. Inspect the exact evidence, findings, outcome and reason. **Revise draft** returns to the form. Changing any input removes the earlier confirmation.
7. Choose **Confirm eligibility action** to record the reviewed outcome. **Back to eligibility reviews** returns to the list; **Back to record** returns to the student.

Opening a drawer, loading evidence and preparing a proposal do not create an eligibility decision. Confirmation records the actual server review date, rather than claiming that the database had the same state on an earlier evidence-review date. Drafts stay in page memory and are not saved in browser storage.

## Record each finding deliberately

| Requirement | What qualified staff establish |
| --- | --- |
| Eligible institution, program and regular-student enrollment | The actual institutional/program eligibility and enrollment qualifications; an active pursuit alone does not establish these external requirements. |
| Educational qualification or eligible pathway | The applicable educational requirement and any permitted documented pathway. |
| Citizenship or eligible-noncitizen requirements | The applicable verified requirement or permitted exception. Keep supporting documents in the approved private system. |
| Identity and applicable SSN matching | The required identity/matching review. Do not enter a full SSN in the reference or student message. |
| Federal aid history and restrictions | Applicable NSLDS/other federal history, default, overpayment and limit restrictions reviewed through the institution’s approved external process. This feature does not fetch NSLDS. |
| Certifications and application requirements | Applicable certifications, application and other required qualifications. |
| Complete SAP and institutional notice qualification | The full applicable policy, source treatment and institution-qualified notice process, beyond the system’s recorded measurements. |
| Other applicable general requirements and special circumstances | Other applicable conditions identified by the qualified reviewer; the list is not a substitute for the complete current authority. |

| Finding | Required entry and effect |
| --- | --- |
| **Not yet reviewed** | No evidence date or reference. Blocks **General review clear**. |
| **Requirement satisfied** | Actual completed review date and private reference. |
| **Requirement not satisfied** | Actual completed review date and private reference. Blocks **General review clear**. |
| **Applicable exception documented** | Actual date and evidence of an exception permitted by the applicable rule. This is not a staff-created waiver and cannot bypass current source checks. |

Keep review dates on or before the actual case-review date. A reference supports up to 200 characters; the student message and private staff reason support up to 1,000 characters each. Do not paste tax information, immigration documents, passwords or document bodies into these fields.

## Understand the outcome

**General review clear** requires every finding to be satisfied or have a documented applicable exception, an active verified pursuit, the current same-person/year reviewed ISIR with complete coordination, and a current qualifying SAP outcome covering the term. Required SAP notice delivery or acknowledgment must be recorded. When the recovery route requires an academic plan, that plan must be active and agreed. Approved recovery within one payment period can qualify as probation without a plan; the covered period and required notice still apply. The qualified reviewer must still establish the full external conditions represented by the findings.

**Follow-up required** allows unresolved findings or source blockers to be recorded for the matched case. It is useful for communicating an actual next step, such as “Contact the aid office about your education record.” It grants no funding. Staff see **Items requiring follow-up**. Students see the outcome and the deliberately written student message, without private findings/references, staff reasons or raw source positions.

The **Recorded sources are current** message means the retained source positions and current program/term definitions still match. It is not a guarantee that an unreported external fact has not changed. If evidence changes, **Source evidence has changed or needs review** calls for a new review before reliance. Reading the old review does not change its outcome or create a new event. A missing or damaged required history stops verification instead of being treated as a clear review.

## Correct, void and recover a lost reply

Use **Record new review** on the current case to record a correction or changed evidence for the same pursuit/year/term. Load the current sources, deliberately review the findings again and provide a new reason. A different pursuit or term needs its own case. A concurrent review requires a refresh; an earlier draft must not silently replace it.

Use **Void mistaken review** when the review itself was recorded in error. Enter an appropriate student message and private reason, then review and confirm. The original findings, original review date and sources remain retained, alongside the actual void-action date. Voiding does not withdraw a student, reverse money, alter SAP or delete the ISIR. A later genuine review can follow a void in the same case.

**Earlier review actions** opens a selected retained version. **Back to current review** returns to today’s case. History is paged ten actions at a time; the case supports up to 64 retained actions before an explicit support/archiving design is needed. A technical limit is not permission to discard recorded decisions.

If the confirmation reply is lost, use **Retry confirmation** to resend the exact original reviewed operation, or **Check saved review** before starting another action. An accepted retry returns its original receipt even after later corrections or expiry. A fresh confirmation requires the current authority, expected version, unexpired proof and unchanged evidence; editing or replaying another actor’s proposal is rejected. Do not interpret an error or lost response as proof that nothing was saved.

## Student view

Students open **Degree progress → Federal aid eligibility → View review**. They can read their own program/term/year, outcome, actual dates, staff-provided message, source-current warning and earlier outcome summaries. They cannot edit findings or confirm staff decisions. Another account owner or a staff permission alone cannot bypass portal ownership. Students should contact the aid office about missing evidence and program-specific next steps.

## Developer detail: retained decisions and privacy

The new `aid_eligibility` stream uses `EligibilityReviewWasRecorded` in the existing authoritative protected `sis_history_events` table. It retains the reviewed rule edition, canonical student/person/pursuit binding, program/term definitions, individual findings, minimized source positions, qualification, student message, actor, reason, operation and review hashes. No SSN, SAI, tax document or credential is copied into the case. Original source streams remain authoritative for their own facts.

`sis_aid_eligibility` is a reconstructible routing header, with a unique pursuit/year/term index and student/ID paging index. It is not a parallel event journal. Reads verify the header against protected events and referenced historical source positions. Related-source collection is bounded to forty person cases. Source verification shares a 6,000-event, 8 MiB, four-second allowance; an individual case has a 64-action replay ceiling. These are stop conditions, not partial-success thresholds.

The browser uses private/no-store staff routes under `/sis/aid-eligibility/` and owner reads under `/portal/api/aid-eligibility/`. Mutations retain framework CSRF and suppressed debug collectors. Current SQL roles, person/student/term locks, expected versions, actor/input/source-bound expiring proofs, mandatory audit and final source checks protect atomic event/header acceptance. No external lookup, message, background job, payment, report or second event table is introduced. Required source corruption or final-fence failure aborts acceptance. Independent source/notice/native institutional qualification remains separate from software tests.

## Authority and remaining work

Reviewed against the [2026–27 Federal Student Aid Handbook, Volume 1](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol1), [school-determined requirements](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol1/ch1-school-determined-requirements), [financial-aid history](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol1/ch3-nslds-financial-aid-history) and [34 CFR 668.32](https://www.ecfr.gov/current/title-34/section-668.32). These references inform the review categories; the institution must use the current complete requirements and qualified staff for actual eligibility decisions.

Continue the roadmap with other program-specific eligibility, federal packaging and qualified annual/program-specific cost/need calculations, complete policy/source/notice qualification, federal interfaces and required notifications, loans/work-study, returns/excess cash and institutional acceptance. The general-review result does not satisfy those remaining gates.


## Optional Pell-specific evidence review

In the same review form, choose **Include a Pell-specific evidence review**. This adds seven qualified findings for the same pursuit, award year and term. The initial reviewed Pell catalog covers **2026–27**; a later year needs its own reviewed catalog. The existing eligibility/student/ISIR/SAP duties apply, with eligibility-decide authority for writes. No role receives new access automatically.

Complete each finding with an actual review date and private evidence reference, as for the general review. Keep documents and sensitive details in the institution’s approved system. The SIS records the qualified reviewer’s findings; it does not contact COD, fetch Pell indicators, validate an external document or monitor later outside assistance.

| Pell finding | Qualified external review |
| --- | --- |
| Program and prior credentials | Actual eligible program and undergraduate status, prior degrees and any permitted pathway. Document the applicable teacher-certification, eligible workforce or prison-education conditions where relevant; an ordinary program label proves none of them. |
| ISIR and SAI | Current Pell indicators and applicable maximum/minimum/calculated route, SAI restriction and any permitted special rule. Apply the reviewed year’s complete requirements, including applicable foreign-income treatment. This review does not calculate those indicators. |
| Coursework and enrollment | Eligible coursework, actual enrollment, applicable intensity, calendar and payment-period rules. Current registration load alone does not establish Pell enrollment qualification. |
| Costs and non-federal assistance | Applicable Pell cost basis and allowances, including the annual full-time basis where required, individual circumstances, and the rule concerning non-federal grants or scholarships meeting or exceeding costs. Existing term budget/need totals do not automatically qualify. |
| Lifetime use | Actual current COD lifetime eligibility used, independently of remaining eligibility in the selected award year. |
| Coordination | Prior-school and concurrent awards, remaining annual eligibility, year-round Pell and other applicable limits through the approved external process. |
| Remaining requirements | Applicable deadlines, recalculation obligations and other Pell conditions identified by qualified staff. |

Enter **Actual COD lifetime use (%)** with up to three decimal places. For example, `599.999` remains below `600`; it is not rounded to a whole percentage. Use the actual COD percentage and its evidence date/reference, not an inferred zero from a missing record. **Requirement satisfied** requires a value below 600%; **Requirement not satisfied** requires 600% or above. **Not yet reviewed** requires an empty percentage, date and reference. There is no lifetime-limit exception option. A restored or corrected COD figure requires a new actual review, preserving the earlier recorded value.

Select **Pell review outcome** and check the separate Pell qualification attestation after reviewing the complete evidence. Changes to the draft clear that attestation and any earlier confirmation. **Pell review clear** requires **General review clear**, its current-source/SAP/notice gates, all seven satisfactory or permitted-exception findings, and reviewed lifetime use below 600%. **Pell follow-up required** can retain unresolved or negative findings. A tiny remaining lifetime percentage does not establish an award amount or remaining annual entitlement.

Choose **Review eligibility action**, inspect the exact general and Pell proposal, then **Confirm eligibility action**. A later **Record new review** revisits both sets of findings against current recorded sources. Uncheck the Pell option and explicitly check **Remove the current Pell review and retain its earlier history** to remove it from the new version. Merely omitting the data cannot silently remove a current Pell review. **Void mistaken review** voids the whole case version while retaining its exact original Pell evidence. Earlier actions and exact original confirmation retries remain available.

Students see the Pell outcome or **No Pell review recorded in this version** alongside the general summary and staff-written message. They do not receive the COD percentage, private findings/references, attestation or raw source positions. An earlier absent Pell review remains absent; it is never inferred from a general clear result. The **Recorded sources are current** indicator compares the internal retained sources, program and term only. Recheck external COD, enrollment and assistance evidence before reliance, even when that indicator remains current.

This completes the optional Pell evidence-review workflow. Annual COA qualification/calculation, award formulas, automated limits/assistance monitoring, packaging, actual funding, federal exchanges and institution-led acceptance remain roadmap work.

### Pell authority and retained facts

Sources reviewed November 30, 2026: [student/program eligibility](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch1-student-eligibility-pell-grants), [Pell criteria and calculations](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch2-calculating-pell-grants), [enrollment and cost basis](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch3-pell-grant-enrollment-intensity-and-cost-attendance), [lifetime eligibility](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch8-pell-grant-lifetime-eligibility-used-leu), and [Volume 3 packaging guidance](https://fsapartners.ed.gov/sites/default/files/2026-2027/2026-2027_Federal_Student_Aid_Handbook/_knowledge-center_fsa-handbook_2026-2027_vol3.pdf). Institutions must review complete current authority and qualifications for actual funding.

The genuine optional `pell_review` belongs to the existing `EligibilityReviewWasRecorded` event and `aid_eligibility` stream. New reviews retain the server-selected Pell catalog, seven findings, integer thousandths of a percentage, separate outcome and qualification. Earlier event bytes and absent fields remain unchanged. Explicit removal records a new null value; a void retains the original value. No migration, projection column, event family, parallel journal, grant, report, notice or payment is introduced. The existing locks, expected versions, input/source-bound proofs, bounded replay, atomic audit and final fences protect acceptance and retries.
