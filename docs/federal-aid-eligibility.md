# General federal aid eligibility reviews

**Federal aid eligibility** connects the institution’s actual evidence review to a student’s program pursuit, award year and term. Staff can record **General review clear** or **Follow-up required**, correct a review through a new version, and void a mistaken review without erasing its evidence. An optional Pell-specific evidence review uses the same case and retained sources. The student can read a private summary and earlier outcomes from **Degree progress**.

This workflow records general/Pell evidence and optional cost, Scheduled Award, traditional Formula 1 term and payment-limit calculations. It does not authorize or offer federal aid, complete packaging, submit data to COD/NSLDS/SAIG, pay a student or establish complete institutional compliance. Those development-roadmap stages remain open. A reviewed ISIR or passing SAP calculation alone is insufficient.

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

This completes the optional Pell evidence-review workflow. A supported annual Pell cost calculation is available below. Other annual/program-specific cost rules, payment-period formulas, automated limits/assistance monitoring, packaging, actual funding, federal exchanges and institution-led acceptance remain roadmap work.

### Pell authority and retained facts

Sources reviewed November 30, 2026: [student/program eligibility](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch1-student-eligibility-pell-grants), [Pell criteria and calculations](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch2-calculating-pell-grants), [enrollment and cost basis](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch3-pell-grant-enrollment-intensity-and-cost-attendance), [lifetime eligibility](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch8-pell-grant-lifetime-eligibility-used-leu), and [Volume 3 packaging guidance](https://fsapartners.ed.gov/sites/default/files/2026-2027/2026-2027_Federal_Student_Aid_Handbook/_knowledge-center_fsa-handbook_2026-2027_vol3.pdf). Institutions must review complete current authority and qualifications for actual funding.

The genuine optional `pell_review` belongs to the existing `EligibilityReviewWasRecorded` event and `aid_eligibility` stream. New reviews retain the server-selected Pell catalog, seven findings, integer thousandths of a percentage, separate outcome and qualification. Earlier event bytes and absent fields remain unchanged. Explicit removal records a new null value; a void retains the original value. No migration, projection column, event family, parallel journal, grant, report, notice or payment is introduced. The existing locks, expected versions, input/source-bound proofs, bounded replay, atomic audit and final fences protect acceptance and retries.


## Annual Pell cost calculation

The optional annual calculation belongs to the same **pursuit, award year and covered term** as the Pell review. It retains qualified full-time source costs and the institution’s actual academic-year definition, calculates an annual cost basis, and preserves later corrections/removal. It creates no bill, financial-need review, aid package, disbursement or federal submission.

### Supported circumstances and duties

This stage supports USD costs for ordinary semester/quarter credit attendance at least half time, using the **total costs multiplied by the lesser hours/weeks fraction** method. It does not support less-than-half-time, clock-hour, correspondence, prison-education, military-housing, approved reduced-week academic years or other special cost rules. Separate academic/living-expense proration is another method and is not implemented here. Qualified staff must establish the actual program/calendar, enrollment circumstances, allowable components, reasonable amounts, individual adjustments and external evidence. The SIS does not derive these from the term bill, ordinary budget, ISIR or registration load.

In addition to all existing eligibility duties, reading the detailed calculation requires **sis:aid:costs:read** and **sis:finance:read**. Creating, changing, removing or voiding a review containing annual costs also requires **sis:aid:costs:assign**. Those duties protect original accepted retries too, including a retry that removed the whole Pell review. General/Pell evidence remains readable without cost details; editing a current case containing costs requires the additional authority. No grant or new permission is added.

### Enter and review the actual inputs

1. Open the eligibility review and select **Include a Pell-specific evidence review → Include an annual Pell cost calculation**.
2. Select **Supported cost circumstances** and **Academic-year credit unit**. Enter **Credit hours in the academic year**, **Full-time credit hours in the covered term**, **Instructional weeks in the academic year** and **Instructional weeks in the covered term**. Use the approved academic-year definition for this program, not an award-year date range or counted calendar weeks.
3. Enter **Qualified full-time term costs** for every displayed component, in USD. Use zero only when a component does not apply. These are the qualified full-time costs for the covered term, even if the student attends part time; do not annualize the student’s smaller actual part-time costs. Food needs a positive ordinary allowance. Housing may be zero where the reviewed ordinary living arrangement justifies it, including an appropriate parent-home allowance treatment. Special housing rules remain outside this stage.
4. Enter **Private annual-cost qualification reference**. Keep document contents, medical/dependent details, tax information and narrative evidence in the approved private system. Check the separate annual-cost qualification after reviewing the inputs and applicable conditions. No amounts or academic-year defaults are seeded from an assumed institutional policy.
5. Reconfirm the Pell qualification, write the student message and private staff reason, then choose **Review eligibility action**. Inspect the source costs, year/term counts, exact multiplier and annual amount before **Confirm eligibility action**. Changing source data clears the cost/Pell attestations and earlier confirmation.

Credit hours accept up to three decimal places and are stored as integer thousandths. Supported academic years require at least 24 semester or 36 quarter credits and 30 instructional weeks. The full-time standard-term cost basis requires at least 12 credits. Academic-year hours are bounded at 600 and weeks at 104 as implementation limits, not policy approvals. Term weeks must be positive and no greater than 21 for semesters or 13 for quarters, and cannot exceed the calendar span’s conservative upper bound. Short summer terms still require actual qualification. No date arithmetic invents instructional weeks.

Each source component is bounded at 99,999,999 cents and source/annual totals at 999,999,999 cents. The annual ceiling is checked against the exact result before display rounding. The ordinary term budget and non-Pell term-need review keep their own costs and meanings.

### Understand the calculation

| Step | Retained calculation |
| --- | --- |
| Full-time source total | Sum of the explicitly reviewed term components |
| Hours fraction | Academic-year credit hours divided by full-time term credit hours |
| Weeks fraction | Academic-year instructional weeks divided by term instructional weeks |
| Exact multiplier | Lesser of those fractions; a tie is retained explicitly |
| Exact annual cost | Full-time source total multiplied by that exact fraction |
| Display amount | Exact annual cost rounded once to the nearest USD cent, half up, for review display |

For a fictional $10,500 source period with 18 full-time semester credits and 20 instructional weeks, a reviewed 24-credit/30-week academic year gives fractions 24/18 and 30/20. The lesser is 4/3, giving **$14,000** annual costs. This is neither a term invoice nor an annual Pell award. The review retains exact rational cents; a repeating fraction is not rounded before multiplication. Subsequent qualified packaging must use the exact retained basis and its applicable award/currency rounding rules, rather than treating the display convention as a federal disbursement rule.

### Corrections, removal and student results

Use **Record new review** to reconsider costs with current internal sources and fresh qualifications. To remove only the annual calculation, clear its inclusion option, explicitly select **Remove the annual Pell cost calculation and retain its history**, then review and confirm. Removing the whole Pell review also preserves the earlier costs and requires cost-assignment authority. **Void mistaken review** retains the original cost inputs/result. Earlier versions and unchanged-operation retries preserve their original evidence; no earlier missing calculation is inferred.

Students can open the review and earlier versions to see the **Annual Pell cost basis (USD)** amount and explanation. They receive no component costs, counts, qualification reference, staff reason or exact internal fractions. A voided/earlier version keeps its surrounding case status. The internal source-current warning covers recorded program/term/ISIR/SAP context; it does not monitor changes in external costs, enrollment circumstances or outside assistance. Reconsider those through the approved process before relying on an earlier calculation.

### Authority and remaining scope

Sources reviewed November 30, 2026: [academic-year definitions and calendar rules](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol3/ch1-academic-years-academic-calendars-payment-periods-and-disbursements), [cost allowances and institutional responsibilities](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol3/ch2-cost-attendance-budget), and [Pell full-time/full-year costs and proration methods](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch3-pell-grant-enrollment-intensity-and-cost-attendance). The reviewed rule edition covers 2026–27 only. A computed amount does not validate every external qualification or complete institutional/federal acceptance. Remaining cost categories/scopes, alternate proration, other funding programs, complete packaging, award formulas/limits, federal interfaces and actual funding remain roadmap work.

The genuine optional `pell_review.cost_review` uses the existing protected eligibility event and journal. It retains USD component amounts, actual count definitions, qualification/reference, method/edition, limiting basis, exact rational multiplier/result and display convention. Owner output is curated. Earlier absent fields and event bytes remain unchanged. Existing expected versions, locks, actor/input/source-bound proofs, required audits and final authority/source checks apply; no migration, projection column, parallel journal, report or notification is added.


## Pell Scheduled Award calculation

A **Scheduled Award** is the full-time, full-academic-year basis. It is separate from the annual award adjusted for enrollment intensity, a payment-period amount, remaining annual/lifetime eligibility, an institutional aid offer and any actual disbursement. This stage connects a reviewed ISIR, a clear general/Pell case and its exact qualified annual cost basis to an attributed calculation and private student result. It does not complete packaging or authorize funds.

### Prepare an actual source

The 2026–27 private server intake now retains six specifically reviewed non-tax fields: Pell eligibility, maximum/minimum Pell, IASG, CFH and OBBBA version indicators. A recorded blank is an actual observed value; an earlier absent field means it was not retained. Both states remain distinct. The calculator requires an eligible transaction and updated OBBBA format, a numeric retained SAI, current matching/intake/coordination and the existing SAP/notice/general/Pell checks. These are approved FAFSA data; no AGI, tax-filing data or tax-derived income/allowance values are added.

An earlier transaction without these fields cannot support the calculation. Use an authentic later transaction that contains them. Reimporting a differently minimized record under the same UUID/transaction number is refused rather than replacing unknown history. Do not fabricate a later transaction or manually guess indicators. 2027–28 intake keeps its existing limited field set; no 2027–28 calculation catalog is inferred.

### Review and confirm

1. Open the student’s eligibility case, load current evidence and complete clear general/Pell reviews. Include and qualify the supported **annual Pell cost calculation**.
2. Select **Include a Pell Scheduled Award calculation**. Read **Recorded ISIR calculation source**: the actual SAI and retained indicators. These fields are supplied by the server and cannot be edited in this form.
3. Check the separate Scheduled Award qualification after reviewing the actual source, published year amounts, annual costs and clear findings. Complete the general, Pell and annual-cost qualifications as applicable. Data changes clear the relevant attestations and earlier confirmation.
4. Choose **Review eligibility action**. Inspect the calculation route, published maximum/minimum, cost cap, source and displayed amount, then **Confirm eligibility action**.

Existing eligibility duties apply together with cost-read, finance-read and cost-assign authority, as for annual costs. No new role grants are added. Staff lacking cost-read authority receive neither the annual cost detail nor the Scheduled Award source/result. Current duties, owner/person binding, expected version, expiring source/input-bound proof, mandatory audit and final source/authority checks protect acceptance and unchanged-operation retries.

### Calculation and limits

The reviewed **2026–27** catalog uses the actual published **$7,395 maximum** and **$740 minimum**, rather than the handbook’s fictional illustration amounts. It retains the rule edition with each result.

| Route or check | Result |
| --- | --- |
| Source admission | Recorded Pell eligibility must be Y, OBBBA version must be 1 and SAI must be present. Missing, older-format or ineligible sources stop the calculation. |
| Ordinary SAI ceiling | SAI at or above $14,790 blocks an ordinary calculation. A retained eligible IASG/CFH special-rule or grandfathered indicator follows its applicable maximum route. Qualified staff must still establish the complete underlying conditions. |
| Maximum | A maximum indicator, nonpositive SAI or supported eligible special/grandfathered indicator supplies the maximum basis. Negative SAI never increases it above the published maximum. |
| Calculated | Subtract nonnegative SAI from the maximum. Compare that result with the minimum **before** rounding; if sufficient, round to the nearest $5. |
| Minimum | If the calculated route is insufficient, an actual minimum indicator can supply the published minimum. Without support, refuse a Scheduled Award calculation rather than inventing a zero award. |
| Cost cap | Cap the selected basis at the exact retained annual COA fraction, without using its rounded display or rounding the cost cap to $5. |
| Display | Retain exact rational cents and round once to cents for display only. This is not a payment rounding instruction. |

For fictional SAI **1,004** and sufficient qualified annual costs, **7,395 − 1,004 = 6,391**, rounded to a Scheduled Award basis of **$6,390**. SAI **6,656** yields **$739**, which fails the $740 threshold even though $739 would round to $740; a genuine minimum indicator is then needed for the minimum route. A lower exact annual cost caps the result without five-dollar rounding.

This amount is **before enrollment, payment-period, annual-use and lifetime payment limits**. A student near 600% lifetime use may still have a full Scheduled Award basis while being allowed only a much smaller actual payment. The existing reviewed lifetime finding must qualify; this stage does not calculate a payment from it. The student message and result explanation must preserve this distinction.

### Corrections, removal, history and privacy

Use **Record new review** to reconsider the calculation with current sources and new qualifications. Clear its inclusion option and explicitly select **Remove the Scheduled Award calculation and retain its history** to remove it while retaining annual costs. Explicitly removing annual costs or the whole Pell review also removes the dependent calculation from the new version, preserving the original. A case void retains the original source, rule edition and result. Earlier source/result versions and exact accepted retries remain available after later changes or expiry, subject to current authority.

Students see only their own displayed Scheduled Award basis and its explanation, alongside the case status, message and annual-cost result. They receive no SAI, raw indicators, calculation route, rule internals, exact fraction or staff reason. A source or current rule-edition change calls for another review without rewriting the earlier calculation. The internal source-current flag does not certify unreported outside costs or aid. No notices, aid offers, money, reports or federal exchanges are generated.

### Sources and retained implementation

Reviewed November 30, 2026 against [GEN-26-01 and its February confirmation](https://fsapartners.ed.gov/knowledge-center/library/dear-colleague-letters/2026-01-30/2026-27-federal-pell-grant-maximum-and-minimum-award-amounts), [2026–27 Handbook Scheduled Award rules](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch2-calculating-pell-grants), the [SAI/Pell eligibility guide](https://fsapartners.ed.gov/knowledge-center/library/guides-worksheets/2025-06-13/2026-27-student-aid-index-sai-and-pell-grant-eligibility-guide-updated-aug-25-2025), [Volume 4A record layout](https://fsapartners.ed.gov/sites/default/files/2025-05/202627FAFSASpecificationsGuideVolume4ARecordLayouts.pdf), and [federal-data classification guidance](https://fsapartners.ed.gov/knowledge-center/library/electronic-announcements/2023-05-12/access-and-use-federal-tax-information-fti-federal-student-aid-programs-beginning-2024-25-fafsa-processing-cycle-updated-september-17-2025). Complete institutional qualification and federal operational acceptance remain separate.

The genuine optional `pell_review.scheduled_review` remains in the existing protected eligibility event/stream. It freezes the published rules, minimized source SAI/indicators, qualification and exact/visible result. Historical reads compare those inputs against the actual referenced ISIR state, independently of later corrections. Earlier absent fields and protected event bytes remain unchanged. No schema, projection column, permission, parallel event store or dependency install is introduced. Broader period calculations, remaining payment limits, complete packaging/assistance monitoring, loan/work-study and federal exchanges/returns remain open.

## Traditional Formula 1 term calculations

After qualifying the Scheduled Award, staff can include a **Pell Formula 1 term calculation** in the same eligibility case. This stage records the reviewed enrollment evidence and calculates annual and covered-term formula bases. Both amounts are **before remaining annual-use and lifetime payment limits**. They are not available funds, an aid offer, COD reporting totals, payment authorization or an actual disbursement. A changed enrollment intensity can produce different annual bases in different term reviews; do not sum those annual bases or treat one as the year’s actual paid total.

### Qualify the supported program and evidence

The reviewed 2026–27 scope is ordinary attendance at least half time in traditional nonoverlapping semester or quarter credit programs, with at least 30 instructional weeks from fall through spring and a full-time minimum of at least 12 credits. This stage covers fall/spring semesters and fall/winter/spring quarters wholly within the selected award year. Summer, crossover, alternate term division, subscription programs, nontraditional cohorts, trimesters, nonstandard terms, other formulas and special cost circumstances need separate support. A lower-than-half-time input stops this supported calculation; it is not an ineligibility decision.

The institution must qualify the actual program/calendar, consistent formula selection across its award-year payment periods, eligible coursework, full-time minimum and applicable enrollment/recalculation policy. General registered credits and an institutional load category do not establish those facts or prove attendance. In this stage, enter the reviewed numbers and an approved-system reference; etSIS retains the evidence and attestation but does not inspect that external system or derive federal enrollment from registrations. Do not change credit numbers to fit the supported scope.

1. Open **Students → More → Federal aid eligibility**, load current evidence and complete clear general/Pell findings, qualified annual costs and the Scheduled Award calculation.
2. Select **Include a Pell Formula 1 term calculation**. Choose **Supported term circumstances** and **Covered term in the traditional calendar**.
3. Enter **Actual instructional weeks from fall through spring**, **Minimum eligible credits for full-time Pell enrollment**, **Reviewed eligible credits for this term**, **Enrollment evidence date** and **Private term and enrollment qualification reference**. Enter actual reviewed values; the form supplies no assumed credit minimum or calendar total. The evidence date identifies when that reviewed enrollment evidence was established, which may precede a future term. It cannot be future-dated relative to the review or later than the covered term’s end.
4. Check the separate term qualification after completing the approved review. Complete the other applicable qualifications, student message and private reason. Data changes clear the calculation attestations and confirmation.
5. Choose **Review eligibility action**. Inspect the evidence, enrollment intensity, annual basis, term divisor and exact/displayed term basis, then **Confirm eligibility action**.

Credit inputs accept up to three decimals, retained as integer thousandths. The implementation bounds each at 600 credits and the full-time minimum cannot exceed the qualified full-time cost source’s credits. Fall-through-spring weeks are bounded at 30–42 for semesters and 30–39 for quarters, and cannot be less than the covered cost term’s instructional weeks. Those bounds do not independently establish federal program qualification.

### Read the exact result

| Quantity | Calculation or meaning |
| --- | --- |
| Enrollment intensity | Reviewed eligible credits divided by the actual full-time minimum; round to a whole percentage and cap at 100%. The raw ratio must still be at least half time for this scope. |
| Annual formula basis | Multiply the exact retained Scheduled Award by that rounded percentage. |
| Covered-term formula basis | Divide the exact annual basis by two for semesters or three for quarters. |
| Retained precision | Preserve exact rational cents through both multiplications/divisions, including an exact COA-limited Scheduled Award. Never calculate from either displayed amount. |
| Display | Round each displayed basis once half-up to cents. These previews do not select an institutional disbursement-rounding policy. |

For a fictional qualified **$7,395** Scheduled Award, **7 eligible credits / 12 full-time credits** produces **58%** intensity, a **$4,289.10** annual basis and **$2,144.55** semester basis. At **9/12**, the exact semester basis is **277,312.5 cents**, displayed as **$2,773.13**. Do not independently round repeated term previews and authorize their sum: later payment processing must reconcile cumulative cents, remaining annual eligibility, actual COD lifetime use, other schools’ relevant aid and the institution’s consistent rounding policy. A near-exhausted lifetime percentage does not reduce this formula basis.

### Correct, remove and protect the evidence

**Record new review** retains the original calculation while accepting new qualified evidence. To remove only the term calculation, clear its inclusion option and explicitly select **Remove the Pell term calculation and retain its history**, then review/confirm. Explicitly removing its Scheduled Award, annual costs or whole Pell review also removes the dependent term calculation from the new version while retaining earlier evidence. A void retains the original source and result. Accepted retries return their original outcome after later changes or expiry, subject to current authority.

The existing independent eligibility, cost-read, finance-read and cost-assignment duties apply, including corrections, removals, voids and original retries. Staff lacking cost/finance read receive neither term details nor the underlying cost/Scheduled Award details. Students see only their own annual and term displayed bases, the payment-limit explanation and surrounding case status/message, including earlier versions. They receive no credit counts, dates, qualification references, staff reasons, exact fractions or raw ISIR values.

These deliberately reviewed external enrollment inputs are frozen facts, not a live enrollment feed. **Recorded sources are current** covers the existing internal program/term/person/ISIR/SAP positions and reviewed calculation editions; it cannot detect unrecorded changes in external enrollment, outside aid or costs. Reconsider the calculation through a new qualified review when those circumstances change.

The genuine optional `pell_review.term_review` remains inside the same protected eligibility event/stream. Earlier absent fields, events and original receipts remain unchanged. The server retains its rule edition, actual evidence, explicit qualification and exact result; historical reads reproduce the original basis. Existing expected versions, locks, expiring input/source-bound proofs, mandatory audit, final source/authority fences and original retry protection apply. No schema, projection column, event family, parallel journal, grant or dependency is added. No funds, report, notice or federal exchange is generated.

Reviewed November 30, 2026 against [2026–27 enrollment-intensity guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch3-pell-grant-enrollment-intensity-and-cost-attendance), [Formula 1 and rounding guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch4-calculating-annual-awards-using-pell-grant-formulas) and [academic-calendar/payment-period definitions](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol3/ch1-academic-years-academic-calendars-payment-periods-and-disbursements). These software checks do not establish institutional or federal operational acceptance. The optional payment-limit review below adds bounded usage/cumulative-rounding calculations; broader scopes, complete packaging, actual funding and federal integration remain open.

## Award-year catalog maintenance

Each award year requires explicit review of amounts, thresholds, eligibility rules, formulas, source layouts and indicator meanings. Update the supported catalogs and tests against the actual federal publications; reuse unchanged calculation logic and change it where the applicable rules require. Record-layout and processing guidance can also receive revisions within a year. Do not enable another year by copying this year’s values or assuming unchanged offsets.

The installed Pell calculation catalogs currently cover **2026–27 only**. The [2027–28 FAFSA specifications](https://fsapartners.ed.gov/knowledge-center/library/guides-worksheets/2026-05-05/2027-28-fafsa-specifications-guide-november-2026-update) are already available, but intake support and calculation approval are separate. [FSA’s 2027–28 EDExpress release guidance](https://fsapartners.ed.gov/sites/default/files/2026-09/EDExpress2728R1CoverLetter.pdf#page=5) states that its award amounts remain subject to congressional appropriations. Qualify the authoritative applicable amounts and complete rules before enabling etSIS calculations for that year. No future amounts are inferred here.

Adding a reviewed year or revising a current catalog must preserve each earlier student review’s retained rule edition, source observations, inputs and result. An explicit later correction is a separate fact. There is no automatic activation, scheduled federal lookup or silent recalculation of historical records.

## Pell payment-limit reviews

The optional **Pell payment-limit review** uses the qualified term basis, actual reported award-year/lifetime use and reconciled payment history to calculate a **Reviewed additional-payment ceiling (USD)**. This is a dated calculation, not available funds, a reservation, an aid offer or authorization to pay. It creates no payment, account credit, journal, COD submission or notification. Complete packaging and current funding acceptance remain separate work.

### Supported reconciliation scope

The reviewed 2026–27 workflow extends the existing traditional Formula 1 scope. Preceding paid periods in this program must have the **same Scheduled Award, enrollment intensity and exact term basis**, with full payments matching the selected cumulative rounding policy. The current term may already have partial payments. Actual award-year use must include all schools, including the payments entered here, and correspond to the same-day COD check identified by the current lifetime finding. Resolve pending/unreported disbursements, returns, adjustments and other-school coordination before qualifying this scope.

Changed term intensity, period-specific cost bases and settled reductions can use the [recorded-prior reconciliation](#reconcile-recorded-prior-pell-terms) below when genuine prior reviews are available. Other rounding methods, unresolved adjustments, summer/crossover and unsupported term scopes remain outside these calculations. Do not alter a prior paid amount or usage percentage to fit the calculation. These entries observe reviewed external evidence now; they neither manufacture earlier payment events nor create payment receipts inside etSIS.

### Review the actual inputs

1. Complete clear general/Pell findings and qualified annual costs, Scheduled Award and term calculations. Refresh the Pell lifetime finding and **Actual COD lifetime use (%)** with the actual percentage, source reference and today’s finding date. An ISIR lifetime flag is insufficient.
2. Select **Include a Pell payment-limit review → Supported payment review circumstances**.
3. Choose **Qualified award-year limit**: ordinary 100% or 150% with separately qualified Year-Round Pell eligibility. The 150% option requires its own attestation; selecting it does not establish eligibility. The underlying term calculator’s half-time scope is an implementation boundary, not a general Year-Round Pell enrollment requirement.
4. Enter **Actual award-year eligibility used across all schools (%)** from the same COD review. Preserve the full reported percentage, up to seven decimal places here; do not round or derive it from a different school’s dollar award. Retain the actual three-decimal lifetime percentage in its existing field.
5. Select the applicable written **institutional cumulative rounding policy**: half-up to cents or half-up to whole dollars, both with downward limit caps. Enter its policy reference. This records which approved policy applies; it does not publish an institutional policy or establish institution-wide consistency automatically.
6. Enter the **number of preceding comparable paid periods in this program**, their actual net paid amount, any actual net payment already made for the current term and the private payment-history qualification reference. Enter an actual zero where appropriate; the form assumes none of these values. Prior payments must exactly reconcile to the selected policy’s cumulative target. The term role bounds preceding periods: none before fall; at most one before winter; at most one/two before spring for semesters/quarters.
7. Check the payment-history qualification after the complete review and the other applicable general/Pell/cost/Scheduled Award/term qualifications. Choose **Review eligibility action**, inspect the retained evidence, rounding targets, limiting basis and ceiling, then **Confirm eligibility action**. Changing inputs clears the calculation qualifications and earlier confirmation.

Dollar inputs accept cents and are bounded at 99,999,999 cents each; the whole-dollar policy requires actual amounts divisible by one dollar. An exhausted selected annual limit can produce a zero ceiling. A lifetime percentage at or above 600% already blocks the upstream clear Pell/Scheduled Award/term route. Known excess usage or unreconciled amounts must be investigated rather than hidden in a successful calculation.

### Exact limits and cumulative rounding

| Step | Retained calculation |
| --- | --- |
| Prior cumulative target | Round the exact unchanged term basis times the number of preceding paid periods using the selected policy. Require actual preceding payments to match. |
| Current cumulative target | Round the same basis times the number of periods including this term. Subtract the prior target to get this term’s reconciled rounded amount. |
| Unpaid term amount | Subtract payments already made for this term, without going below zero. Amounts above the rounded term target require separate correction. |
| Award-year percentage room | Multiply the exact Scheduled Award by the unused share of the qualified 100%/150% limit. |
| Lifetime room | Multiply the exact Scheduled Award by 600% minus the actual COD lifetime percentage. |
| Reviewed-sequence dollar room | Apply the exact 100%/150% Scheduled Award dollar ceiling for this unchanged program sequence minus its entered preceding/current payments, bounded at zero. This also protects against an upward cumulative target near the exact annual ceiling. |
| Additional ceiling | Take the least of these four remaining limits, then truncate to cents or whole dollars under the selected policy. A limit must never round upward. |

The reported usage percentages already include actual payments. Do **not** subtract the entered payments again from those percentage-derived rooms; current-term and reviewed-sequence dollar checks have their separate purpose. Do not divide total remaining annual/lifetime room by the number of remaining terms. Exact rational cents remain retained throughout, including an exact COA-limited Scheduled Award; rounded displays do not become calculation inputs.

For a fictional **$7,025** unchanged annual basis at full-time intensity, the cumulative whole-dollar semester policy yields **$3,513 then $3,512**. For quarters, cumulative cent amounts are **$2,341.67, $2,341.66, $2,341.67**. Those sequences describe this supported policy, not every permitted institutional method.

With an exact **$7,395** Scheduled Award and actual **599.999% LEU**, remaining lifetime room is **7.395 cents**. The additional ceiling can be at most **$0.07** under the cent policy, or **$0.00** under whole dollars, regardless of a much larger term basis. At **125%** award-year use under a qualified **150%** limit and **575%** lifetime use, both percentage-derived rooms are **$1,848.75** before comparison with the unpaid term and reviewed-sequence dollar limits.

### History, privacy and freshness

Use **Record new review** for a reasoned correction with new actual usage/history evidence and fresh qualifications. To remove only this review, clear its inclusion option and explicitly choose **Remove the Pell payment-limit review and retain its history**, then review/confirm. Explicit removal of the term, Scheduled Award, costs or whole Pell review also removes the dependent current payment review while retaining the original. A void retains its original calculation. Original accepted retries remain available after later corrections, voids or expiry, subject to current authority.

The existing independent eligibility, cost-read, finance-read and cost-assignment duties protect details, writes, removals, voids and retries, including a retry whose accepted result removed the entire Pell review. Students receive only their own displayed ceiling/currency, dated case status/message and explanation. They receive no annual/lifetime percentages, actual payment history, private references, limiting factors or exact fractions. A zero ceiling is a calculation result, not an independent general-eligibility decision.

The usage review must be dated the day of fresh acceptance under the application clock. On a later day, the saved case is flagged for review without rewriting its facts. **Recorded sources are current** still cannot certify that COD, outside payments or enrollment stayed unchanged even within that day. No live provider lookup, fund reservation or cross-institution concurrency guarantee is implied. Future funding must obtain fresh complete evidence and enforce its own atomic reservation/payment boundary.

The genuine optional `pell_review.payment_review` remains in the existing protected eligibility event/stream. Its rule edition, explicit inputs, qualifications, cumulative targets, exact remaining limits, limiting factors and integer ceiling reproduce the original review. Earlier absent fields and protected event bytes remain unchanged. Existing expected versions, locks, expiring input/source-bound proofs, mandatory audit, final source/authority checks and original receipts remain atomic. No schema, projection column, event family, new grant, parallel journal or dependency is introduced.

Reviewed November 30, 2026 against [2026–27 fractions and cumulative rounding](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch4-calculating-annual-awards-using-pell-grant-formulas), [Year-Round Pell](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch5-summer-terms-crossover-payment-periods-and-year-round-pell), [transfer and remaining annual eligibility](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch6-transfer-students-and-remaining-eligibility), and [current COD lifetime usage and downward caps](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch8-pell-grant-lifetime-eligibility-used-leu). The next section adds bounded recorded-prior reconciliation. Full-year recalculation orchestration, broader scopes, actual payment reservations and federal disbursement, COD/NSLDS/SAIG integration, complete packaging, returns and institutional operational acceptance remain open.

## Reconcile recorded prior Pell terms

The same payment-limit review can use **Use recorded prior term reviews and reconciled net payments**. This scope links genuine earlier eligibility cases to separately reviewed, settled net payment observations. It supports different enrollment intensities, different period-specific COA-limited Scheduled Awards and settled reductions within the existing 2026–27 traditional Formula 1 scope. The result remains a dated **Reviewed additional-payment ceiling (USD)**; this step creates no fund reservation, disbursement, refund or federal reporting transaction.

The existing unchanged-basis option remains available for qualified external history whose original term bases were not recorded in etSIS. Use that option only when its unchanged-basis and full cumulative payment conditions are actually met. Missing historical reviews do not establish that no earlier payment periods existed. Neither option reconstructs missing earlier decisions from current rows.

### Select actual prior reviews and payment observations

1. Complete the current clear general/Pell case, qualified costs, Scheduled Award and term calculation. Keep the same-day COD lifetime finding, actual all-school annual usage, selected 100%/150% limit, rounding policy and separate qualifications described above.
2. Under **Supported payment review circumstances**, choose **Use recorded prior term reviews and reconciled net payments**, then **Load prior term reviews**. Continue with **Load more prior term reviews** when available, even if a page has no matching reviews. The list shows case summaries and accepted versions; loading it does not select or update a source.
3. Choose **Add prior term** for each applicable earlier period, select its actual **Prior accepted term review**, and enter **Settled net payment for this prior term (USD)** and **Private evidence reference for this prior payment**. A reviewed zero must be entered explicitly. Include all applicable earlier periods in this program, including periods with settled reductions or zero payments. At most two prior periods fit the supported fall/winter/spring calendar.
4. If there truly are no earlier Pell payment periods in this program to reconcile, explicitly check **I verified that there are no earlier Pell payment periods in this program to reconcile.** An empty search result alone does not justify that statement. If earlier periods lack the required genuine sources, resolve that missing evidence instead of selecting an empty list.
5. Enter the actual payment already made for the current term, private overall history reference and written rounding-policy reference. Complete the independent qualifications, then **Review eligibility action**. Inspect every selected case/version, its net payment, the rounding sequence and all limiting amounts before **Confirm eligibility action**.

Sources must be clear, nonvoid prior cases for the same student, person, pursuit, award year and calendar, with their own qualified Scheduled Award and term calculation. Their roles and dates must be strictly earlier, ordered and nonoverlapping. Duplicate cases/periods/roles, the current case and cross-program or cross-year selections are rejected. The server derives the count and total from selected sources; the aggregate count/payment fields do not apply to this scope. Amount precision, bounds and whole-dollar policy checks remain unchanged.

A new review requires each selected case’s current accepted version. If it changes while the form is open or during confirmation, acceptance stops. Reload the choices and explicitly select the intended current version after reviewing the correction; loading choices never silently replaces a retained selection. A reasoned correction creates a new review and preserves the original source selection.

### Preserve the annual recalculation boundary

Each selected prior Scheduled Award must use the same retained ISIR calculation inputs and published Scheduled Award rules as the current review. Term-specific costs and intensity may differ. A material SAI/Pell-indicator or annual rule change cannot be reconciled by combining obsolete prior annual inputs with a new current basis. The applicable full-year recalculations must first be genuinely established for the affected periods. Use the [recorded-term recalculation action](#recalculate-a-recorded-pell-term) when its retained evidence remains appropriate. Mixed obsolete annual inputs are still blocked. The [award-year coordinator](#coordinate-recorded-pell-terms-for-an-award-year) handles a bounded complete inventory of supported recorded cases; it cannot infer missing SAP/eligibility positions or support every external circumstance. Do not change review dates, overwrite earlier facts or substitute today’s SAP decision to force acceptance.

### Calculate from each term’s own basis

| Check | Treatment in the recorded-prior scope |
| --- | --- |
| Original term basis | Reproduce each selected case’s exact Scheduled Award, intensity, divisor and term amount from its protected source. Displayed dollar amounts are never inputs. |
| Compatible rounding sequence | Continue cumulative half-up rounding only across consecutive selected terms with matching exact bases and calculation editions whose actual net payments match the policy’s cumulative period targets. |
| Changed basis or settled reduction | Start a new rounding sequence. An unpaid amount from an earlier period stays with that period and cannot increase the current term’s ceiling. |
| Prior payment above its cumulative target | Reject the reconciliation. Restarting a sequence cannot hide excessive prior round-ups; resolve the overpayment or unsupported policy first. |
| Reviewed program-sequence limit | Sum each prior net payment divided by that prior term’s own exact Scheduled Award, add current paid/current Scheduled Award, then apply the unused share of the qualified 100%/150% limit to the current exact Scheduled Award. |
| Other remaining limits | Independently calculate unused all-school annual percentage and lifetime percentage against the current exact Scheduled Award, and subtract current paid from the reconciled current-term target. Use the least remaining limit and truncate downward to the selected payment unit. |

For example, with the same fictional **$7,025** full-time semester basis, a fully paid first term of **$3,512.50** leaves the second cumulative target at **$3,512.50** under cents. If the first term’s settled net payment was instead **$3,000**, the second starts its own **$3,512.50** rounding sequence; the missing **$512.50** is not added to the second term. Annual/lifetime and program-sequence limits may further reduce the ceiling. When Scheduled Awards differ because of qualified term-specific costs, each prior payment consumes a percentage of its own Scheduled Award rather than dollars subtracted from the current Scheduled Award. Reported all-school usage already includes payments and is not reduced by them a second time.

### Protect linked history and private results

Each saved source retains its case/version, original event identifier and definition hash, minimized exact basis, covered period, observed net payment and private reference. Historical reads independently verify the original selected versions even after a prior case is corrected or voided. Current-source status flags changed prior heads without rewriting an earlier result. Original accepted retries return their original operation subject to current authority. Shared bounded replay, expected versions, expiring source-bound proofs, mandatory audit and the final source/authority check prevent partial acceptance if a prior review changes during confirmation.

Loading prior metadata requires independent current cost/finance read authority, a mandatory audit and an authority recheck before response. Existing eligibility/cost/finance duties protect detailed reads and writes. Students continue to receive only their own displayed ceiling/currency and dated case outcome/message; source identifiers, payment observations, private references, reset counters and exact fractions stay restricted. The same-day usage requirement and later-day review indicator remain in force and do not prove live external freshness.

Both scopes remain within the same protected eligibility model and authoritative journal. Earlier absent fields and protected event bytes remain unchanged. No schema, migration, projection column, event family or parallel payment ledger is added. This is evidence reconciliation; unsettled returns/corrections, full-year recalculation orchestration, broader calendars, funding/reservations and complete federal packaging remain separate work.

Reviewed November 30, 2026 against [Formula 1 fractions and cumulative rounding](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch4-calculating-annual-awards-using-pell-grant-formulas), [remaining eligibility across different Scheduled Awards](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch6-transfer-students-and-remaining-eligibility), [initial calculations, recalculations and overawards](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch7-initial-calculations-recalculations-and-overawards), and [lifetime limits](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch8-pell-grant-lifetime-eligibility-used-leu). Institutional policy and operational qualification remain required; no future award-year amounts or calculations are inferred.

## Recalculate a recorded Pell term

Use **Recalculate the recorded Pell term** to revise a genuine retained term’s Scheduled Award and Formula 1 basis after reviewing its valid annual ISIR inputs. This action addresses past periods without replacing their recorded SAP position with today’s decision. It retains the original eligibility review, costs, enrollment evidence and calculations in history, records the later calculation date, and clears the outdated payment-limit review from the new version. It creates no payment, refund, return or funding authorization.

The action requires a clear, nonvoid recorded general/Pell review with qualified annual costs, a Scheduled Award and a supported term calculation. Current independent eligibility, student, ISIR, SAP, cost-read, finance-read and cost-assignment duties apply. Missing or inappropriate original evidence requires its own correction; this action cannot manufacture a historical eligibility or SAP decision. It supports only the installed 2026–27 calculation catalogs and existing ordinary at-least-half-time traditional Formula 1 scope.

### Review and confirm the revised calculation

1. Open **Students → More → Federal aid eligibility → View review** for the actual term. Select **Recalculate the recorded Pell term** on its current version. Historical and voided versions do not offer this action.
2. Inspect the retained period and term evidence. Choose **Reviewed ISIR for the Pell recalculation** deliberately; there is no assumed selection. More choices can be loaded when available. The chosen application must currently be reviewed, intake-ready, matched to the same canonical person and award year, with actual supported Pell indicators and SAI.
3. Enter **Private staff reason**. Complete the separate qualification only after checking that the annual inputs are valid, the retained eligibility/cost/enrollment evidence remains appropriate for the calculation, and the affected periods have been identified. The qualification explicitly acknowledges removal of the payment ceiling and separate review of other affected periods. Changing the source or reason clears the qualification and confirmation.
4. Choose **Review eligibility action**. Inspect the preceding case version, new ISIR transaction/version, later calculation date, original eligibility/SAP evidence, exact retained costs and revised Scheduled Award/term bases. The original general review date remains visible.
5. Choose **Confirm eligibility action**. A stale case or changed source requires another review. If the confirmation reply is uncertain, use **Retry confirmation** or inspect the saved case; the original operation is not repeated as another calculation.

### Understand what the new version means

| Recorded information | Treatment |
| --- | --- |
| Original eligibility and SAP | Preserve their actual findings, dates, source positions, qualifications and student message. This action does not refresh eligibility or assert that the earlier SAP outcome is today’s position. |
| Original costs and enrollment | Preserve the exact cost review and term input evidence. Recalculate from the retained rational amounts rather than displayed dollars; no current registration or catalog row supplies replacement evidence. |
| Revised annual calculation | Retain the new reviewed ISIR position, minimized actual SAI/Pell inputs, qualified recalculation date, current published Scheduled Award/term rules and exact reproduced results. |
| Earlier case identity | Link the immediately preceding accepted version, original event identifier and definition hash. Replay checks that no unrelated eligibility, cost or enrollment fact changed. |
| Payment-limit review | Remove it from the new version because its basis changed. The earlier ceiling remains available with its original historical version. No settled payment is changed or assumed. |
| Student view | Show only the revised displayed amounts, calculation date and curated original outcome/message. Private ISIR/source identifiers, references, SAI, staff reasons and exact fractions remain restricted. |

The case explains that **the original eligibility review was not refreshed**. Its source-current indicator stays false for a retained-evidence recalculation. A new qualified general/Pell and payment-limit review is required before a later supported funding workflow can rely on fresh eligibility and usage. Do not interpret the original clear outcome as a new eligibility certification or the revised term basis as a payment ceiling.

For a fictional full-time semester with a retained **$7,395** Scheduled Award, a valid later SAI of **1,000** and no maximum/minimum/special flag selects **$6,395**, before the exact retained COA cap. Its term basis is **$3,197.50**. The original Scheduled Award, term calculation, eligibility date and SAP evidence remain readable. If an earlier actual payment exceeds the recalculated policy target, the later recorded-prior payment review stops until that excess has been separately reconciled; this action does not process its return.

### Review every affected period and preserve history

An amount-changing SAI or Pell-indicator correction can require recalculation for the entire award year. Review and genuinely recalculate each affected recorded period; completing one term does not establish year-wide completion. Once applicable prior calculations use matching annual inputs/rules, explicitly load and select their new accepted versions in a later recorded-prior payment review and enter actual settled net payments. Missing prior sources, other ineligibility routes, changed original eligibility/cost/enrollment facts, unresolved overpayments and broader scopes still require separate work. Supported financial no-award recalculation is described below. The [coordinator below](#coordinate-recorded-pell-terms-for-an-award-year) supplies atomic review for a bounded complete inventory of supported recorded cases. The [2026–27 recalculation guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch7-initial-calculations-recalculations-and-overawards) is the reviewed federal basis for this boundary.

Reasoned repeated recalculations link the actual immediately preceding version. Voids retain the recalculation evidence; an ordinary fresh review establishes a new current review without relabeling earlier facts. Historical reads independently verify both the original eligibility ISIR/SAP and the later calculation ISIR at their recorded versions after later source changes. Original accepted retries preserve their receipt, subject to current duties. Expected versions, expiring actor/input/source-bound proofs, person/student/term locks, mandatory audit and final source/financial-authority checks protect atomic acceptance.

The recalculation remains inside the same protected eligibility event and authoritative journal. No schema, migration, projection column, parallel event table, permission grant, dependency, report, notice or federal exchange is introduced. The next section adds bounded institution-wide award-year coordination for supported recorded cases. Complete packaging, broader scopes, fund reservations, operational funding acceptance and future award-year qualification remain open.

## Coordinate recorded Pell terms for an award year

**Coordinate Pell award-year recalculation** reviews one student’s recorded cases at this institution across their program pursuits and saves all included term recalculations together. It uses the recorded-term recalculation above: preserve original eligibility, SAP, costs and enrollment evidence, revise exact Scheduled Award/Formula 1 bases using the valid reviewed annual ISIR, retain original calculations and clear outdated payment ceilings. It creates no award offer, available funds, payment, refund, return or federal submission.

An amount-changing SAI/Pell-indicator correction can require the entire award year to be recalculated under the [reviewed 2026–27 guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch7-initial-calculations-recalculations-and-overawards). The software inventories recorded cases; staff must establish actual applicable-period completeness from an approved source. A missing case or empty search result cannot prove there was no applicable period. Complete coordination here is a qualified, dated calculation review within this institution’s supported recorded scope, not a certification of all federal obligations or other institutions’ work.

### Inspect the whole recorded inventory

1. Open **Students → More → Federal aid eligibility → Coordinate Pell award-year recalculation**. Choose the supported **Award year** and **Load award-year cases**.
2. Inspect every listed program, term, accepted version, status and displayed basis. Use **Open recorded case** to inspect its original evidence/history. **Reload award-year inventory** discards the working selection and loads current recorded positions deliberately.
3. Resolve every blocker before proceeding. All included cases participate; there is no checkbox to omit a supported Pell term. Verify that excluded cases truly are outside the recalculation and that no applicable period is missing. If an excluded or missing case actually represents an applicable Pell period, establish its genuine supported review first.

| Inventory status | Meaning and required treatment |
| --- | --- |
| Included in this recalculation | A clear, nonvoid recorded general/Pell case with qualified costs, Scheduled Award and supported term basis, and room for another retained version. All such cases are recalculated together. |
| Excluded: voided case | Its withdrawal remains a historical fact. Staff must verify that a replacement or applicable payment period is not missing. |
| Excluded: no recorded Pell review | The absence of a Pell review is explicit; it does not establish actual non-applicability. Review against complete institutional period evidence. |
| Blocked | A nonvoid Pell case is incomplete, unsupported, uncleared or at its stream limit. Resolve it before the entire batch can proceed. |

The supported inventory contains at most **20 recorded cases**, with **one to six included terms**. Querying a twenty-first case stops the workflow before partial replay. Included periods must be distinct and nonoverlapping, with no repeated term role within the same pursuit. Existing ordinary at-least-half-time traditional semester/quarter Formula 1 and 2026–27 catalog limits still apply. Shared replay also has event, byte and time bounds; exhausted bounds stop the whole review rather than truncate it. Larger inventories, overlapping periods, summer/crossover and broader program/formula scopes need separate support.

### Qualify, review and confirm every term together

1. Deliberately select **Reviewed ISIR for the Pell recalculation**. It must currently be reviewed, intake-ready and matched to the same canonical person and award year, with actual supported SAI/Pell inputs. The same valid annual source is used across included terms while each retains its own exact costs and enrollment evidence.
2. Enter **Private complete-period inventory reference** for the actual approved completeness review and **Private staff reason**.
3. Complete both separate qualifications: the inventory represents every actual applicable Pell payment period at this institution, and the valid annual inputs and retained evidence are appropriate for every included term. Neither qualification is assumed. Changing the source, reference or reason clears both qualifications and the confirmation.
4. Choose **Review all Pell term recalculations**. Inspect each term’s preceding version, previously displayed term basis, revised Scheduled Award and exact/displayed term basis. Expand **Inspect retained eligibility, SAP and cost evidence** to review original evidence. Do not add the displayed annual-at-current-intensity bases into a purported annual payment total.
5. Choose **Confirm all Pell term recalculations**. Every included case saves in one transaction, or none saves. Case changes, new/changed excluded cases, a changed ISIR, expired review or revoked authority stop acceptance. Reload and review the current inventory after a conflict; entered working text remains available until the deliberate reload.

An uncertain confirmation reply offers **Retry confirmation** and **Check saved review**. Retry uses the original operation and returns its original accepted term receipts after later source changes, corrections, voids or expiry, subject to current authority. It never silently reruns a subset. The success view links to each saved case; its original eligibility date remains unchanged and its later calculation date is visible. Original payment ceilings remain accessible only with their original historical versions.

### Read the coordinated status and history

The worklist distinguishes a saved coordinated calculation that still matches recorded positions from a review that needs attention. A matching status requires the same complete recorded inventory, each included case still at its coordinated accepted version, matching retained group/ISIR positions, current annual ISIR and current Scheduled Award/term rule editions. New cases, changed excluded cases, another term correction/void, a later source transaction or changed calculation rules invalidate that status without rewriting earlier facts. The status cannot detect unrecorded external changes or refresh original eligibility, attendance, usage or funding acceptance.

Each term’s protected recalculation fact retains the same qualified inventory reference, original case/version/event/hash positions, included case identities and shared operation identity. The actual term events keep distinct deterministic operation receipts and expected versions in the sole authoritative journal. There is no parallel group event table or monetary ledger. Historical reads verify original member positions, identities/year and actual included membership independently of later case heads. Replay never performs another recalculation action or payment.

Existing current eligibility/student/ISIR/SAP and independent cost/finance duties protect the worklist, detailed proposals, confirmation and original retries. Worklist reads require an audit and renewed authority before response; browser mutations retain CSRF protection. Expected versions, source-bound expiring proofs, person/student/term locks, mandatory audit and final source/inventory/authority checks protect atomic acceptance. Responses stay private/no-store with debug collectors suppressed. Students see only their own curated outcomes, revised displayed amounts and calculation dates; they receive no inventory, cross-case identities, completeness reference, private reason, SAI or raw source positions.

After coordination, use a fresh applicable eligibility/payment review with actual settled net payments and explicitly selected current prior versions. The next section adds two supported financial no-award outcomes. Overpayments, changed or missing original evidence, other ineligibility routes, unresolved adjustments/returns, broader calendars, packaging, reservations, actual funding and other-school/federal coordination remain separate work. This milestone adds no schema, migration, projection column, event family, permission grant, dependency, report, notification or external exchange, and enables no future award year.

## Record a supported financial no-award result

The existing **Recalculate the recorded Pell term** and **Coordinate Pell award-year recalculation** actions can now record a genuine financial result of **No Pell award in the revised annual calculation**. The later, reviewed ISIR must supply actual current-format processing indicators and numeric SAI. An absent field, unknown processing version, unresolved intake or unexplained blank eligibility flag remains a blocker; none is converted into zero.

This extends retained-evidence recalculation only. Original general/Pell findings, eligibility/SAP positions, review date, costs, enrollment evidence and student message remain historical facts. Exact Scheduled Award and term results become zero under the supported annual-input finding, and an outdated current payment ceiling is removed while its original version remains readable. The result does not create a new general-eligibility decision, change enrolled credits, determine an overpayment amount, create a debt, issue a refund/return or authorize funding.

### Supported annual financial findings

| Actual retained inputs | Result within this reviewed scope |
| --- | --- |
| Observed blank Pell eligibility flag, current processing version, numeric ordinary SAI at least twice the published maximum, and no qualifying IASG/CFH special-rule indicator | Record the ordinary SAI-ceiling no-award finding. For the reviewed 2026–27 $7,395 maximum, that threshold is 14,790. |
| Observed blank eligibility flag and current version, no maximum/minimum or qualifying special-rule indicator, and maximum minus nonnegative SAI below the published minimum before rounding | Record the below-minimum no-award finding. With the reviewed $740 minimum, SAI 6,656 produces $739 before rounding; it cannot be rounded into eligibility. |
| Eligible `Y` with valid supported award inputs | Keep the existing maximum, calculated, minimum or special award route and exact COA cap. A later genuine correction can restore an award from a recorded no-award result. |
| Blank flag without one of the supported financial findings, missing numeric SAI/indicators, unknown version, special-rule ambiguity or contradictory eligible `Y` inputs | Stop and resolve the source or reassess original eligibility evidence. The software does not invent a financial explanation or record a successful zero. |

The two zero routes use the actual observed blank flag as corroboration of the financial finding. Blank alone is insufficient. The ordinary ceiling and minimum comparison follow the [2026–27 Pell calculation guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch2-calculating-pell-grants); the minimum comparison occurs before nearest-$5 rounding, and qualifying special rules need their own supported positive route. The recorded catalog is dated December 1, 2026. No future award-year amounts, flags or rules are inferred.

### Inspect and retain the result

1. Review the authentic later ISIR through the existing restricted intake workflow. Do not replace a previously recorded transaction with different values or edit a flag to obtain a desired result. Resolve intake, identity and source issues before recalculation.
2. Use the existing individual or complete award-year action and its qualifications. Verify that retained original eligibility/cost/enrollment evidence remains appropriate; otherwise correct that evidence separately. A coordinated review must still include every supported applicable term, including an already recorded no-award term.
3. Inspect **No Pell award in the revised annual calculation**, the private financial reason, later calculation date, annual rule edition and exact zero bases before confirmation. The zero is retained as rational `0/1`, not a rounded positive amount. Enrollment intensity and original eligible-credit inputs remain unchanged.
4. Confirm through the same protected action. Historical reads preserve original positive amounts, evidence and payment observations. Students see only their own curated no-award result, zero displayed amounts, dates and the payment-reconciliation explanation; private SAI, reason, source positions, rule details and references remain restricted.

A later genuine eligible source can be reviewed and recalculated through the same workflow. The revised positive bases are a new version; the no-award version stays readable. Original accepted operations retain their receipts after later source changes, corrections, voids or expiry, subject to current authority. No replay reruns intake, posts a payment or changes earlier evidence.

### Reconcile actual payments separately

The warning calls for separate review of actual payments. The application does not assume that a prior payment was zero or infer an owed amount from a retained calculation. Earlier payment-limit reviews can contain dated payment observations; removing the current ceiling preserves those observations in their original history and does not move money.

A zero Scheduled Award cannot produce an additional-payment ceiling or enter the positive-basis prior-term percentage calculation. Prior-term choices identify and disable such current sources; direct submissions are also rejected. Do not omit an actual earlier period or attest that none existed to bypass that boundary. Resolve its actual payment/return circumstances separately. Under the [reviewed recalculation and overaward guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol7/ch7-initial-calculations-recalculations-and-overawards), resolving actual excess payments remains a distinct requirement; this milestone supplies neither that operational workflow nor federal reporting.

The genuine annual outcome, reviewed catalog and reason remain in the existing protected recalculation fact with its actual ISIR and prior case/version/event/hash. Historical validation reproduces the retained rule snapshot rather than silently enriching earlier events. Earlier absent annual-outcome fields and all protected event bytes remain unchanged. Coordinated source-current status also compares a retained annual-outcome edition when present; it still does not refresh original eligibility or prove external freshness.

Existing independent duties, ownership, CSRF, private/no-store responses, expected versions, expiring actor/input/source proofs, mandatory audits, bounded replay, locks and final source/authority checks remain in force. No schema, migration, projection column, event family, permission grant, parallel journal, dependency, money, report, notification or external exchange is introduced. Broader ineligibility grounds, original-evidence corrections, actual overpayment/return resolution, other scopes, packaging and funding remain open.

## Reconcile completed external Pell payment evidence

For a supported **2026–27 financial no-award term**, open **Students → More → Federal aid eligibility → View review → Reconcile external Pell payment evidence**. This records a dated, qualified review of actual external observations. It does not make disbursements, return cash, submit COD changes, determine student liability, post a journal or establish federal closeout.

The [2026–27 reconciliation guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol4/ch5-reconciliation-pell-grant-and-campus-based-programs) treats cash and accepted COD records as separate evidence to reconcile. Review the actual case with the aid and business offices. [Overpayment handling](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol4/ch3-overawards-and-overpayments) and [returning Title IV funds](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol4/ch4-returning-title-iv-funds) have additional requirements; a calculation difference or this evidence result is not a student debt or a federal resolution decision. Other permitted cash dispositions, rejected or outstanding COD adjustments, and operational case resolution remain outside this bounded workflow.

1. Verify that the current term has a genuine retained no-award recalculation with exact zero Scheduled Award and term bases. The reviewed annual ISIR and calculation rule editions must still match; recalculate first if they changed. This does not replace historical SAP or refresh the original eligibility decision.
2. Review complete actual evidence for this student, award year and term with the responsible offices. Do not copy a payment from another period or invent a historical payment event from a current balance. Keep documents and identifiers in the approved private records system; enter bounded references here.
3. **Add completed observation** for each actual settled disbursement or completed return allocation. Each has a ULID observation identity, actual completion date, positive USD amount, distinct external payment/allocation identity, settled cash evidence reference and accepted COD reference. Planned, rejected, in-flight or unmatched activity belongs in pending work and is not counted as completed.
4. Link every completed return allocation to its actual disbursement. Allocations cannot predate or collectively exceed that disbursement. For a bulk cash return, the private evidence must document this student/term's actual matched allocation; never repeat the full bulk receipt amount for every payment. One active external identity of each type can be counted only once within the case. Staff must verify allocation identity and completeness across the actual records; this is not automatic federal or cross-case deduplication.
5. Choose explicitly whether any cash, payment or COD work remains pending and supply its private reference when applicable. If there are no observations, explicitly verify that the complete review found none; an empty search is insufficient. Supply a complete-term evidence reference, private action reason and separate qualification.
6. Review the completed disbursement total, completed return total and exact net position before confirmation. **Follow-up required** means a positive observed net or reported pending work remains. **Reviewed evidence has a zero net position; no pending work reported** means only that the reviewed observations net to zero and staff reported no pending work. Neither status determines liability, verifies unrecorded later activity or declares the institution's federal award year closed.

At most twenty observations, including retained voids, are supported per case. Disbursement dates must be within the award year and no later than the review date. Completed returns may be observed after the award year, but cannot predate the linked disbursement or be future dated. These bounds do not calculate or extend federal deadlines. Escalate unsupported volume or circumstances through the approved institutional process; do not discard observations to fit the limit.

### Correct observations and retain earlier evidence

Accepted observation amounts, dates, types, parent links and external references are immutable. **Void this mistaken observation** requires a private correction reason. **Create linked correction** retains and voids the original and creates a distinct replacement linked to its original ULID. Accepted originals cannot be deleted, unvoided or silently edited; only unsaved new rows can be removed. Correct related return links when correcting their disbursement. Earlier versions retain their original amounts, actor, action reason and evidence; the review is recorded now, rather than backdated to the external completion date.

Each new review requires an explicit pending-work choice and fresh complete-evidence reference/qualification. Students see only their curated status, review date and dated-evidence explanation, without observed payment/return totals, observation identities, COD/cash references, correction reasons or source details. Detailed staff access and writes require the existing eligibility and independent cost/finance duties. Responses remain private/no-store, browser mutations retain CSRF protection, and no raw observations enter ordinary reports or browser storage.

The fact is retained in the **existing protected eligibility event and stream**, bound to its immediately preceding case/version/event/hash with its reviewed rule edition and exact totals. Replay reproduces the result and checks immutable observation transitions. Earlier absent fields and protected bytes stay unchanged. No payment journal, parallel event table, schema change, new permission grant or federal exchange is added. Expected versions, expiring review proofs, locks, required audit and final source/authority fences protect acceptance. Original accepted retries retain their receipts after later changes or expiry, subject to current duties.

A later individual or coordinated recalculation clears the current reconciliation because its calculation basis was reassessed; its historical version remains readable. A normal eligibility review must explicitly remove the current reconciliation, or explicitly remove its parent Pell/cost/calculation evidence. A payment-only evidence review preserves an otherwise matching coordinated calculation status; that status concerns the recorded calculation inventory, not cash or federal closeout. Broader payment scopes, current operational resolution, student liability, federal reporting and actual funding remain open. Calculations for **2027–28 remain disabled until their annual catalog is reviewed and implemented**.

## Review an institutional-error Pell correction

For a supported **2026–27 financial no-award term**, **Review a school-error Pell correction** records a qualified institutional responsibility decision and, separately, reviewed external completion. It requires current coordinated annual calculations, today's complete payment evidence review and actual completed disbursements. It creates no student charge, collection referral, eligibility restriction, transcript hold, journal entry or cash transfer, and submits nothing to COD or NSLDS.

Under [34 CFR 690.79(a)(2)](https://www.ecfr.gov/current/title-34/section-690.79), an institution is responsible when its failure to follow the applicable procedures caused a Pell overpayment and must restore that amount. The [2026–27 Handbook](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol4/ch3-overawards-and-overpayments) distinguishes this from a student's Title IV debt and applies school responsibility even below $25. A later ISIR correction, no-award calculation or positive payment balance alone does not establish institutional error. Unknown responsibility, student-responsible overpayments, interim-disbursement cases and other grounds need their own qualified process; do not select school error to bypass those distinctions.

Recording, withdrawing, replacing or clearing this review additionally requires **finance-posting authority** (`sis:finance:post`), alongside existing eligibility and independent cost/finance duties. This includes individual/coordinated recalculation, payment evidence updates, normal eligibility replacement and case voids that affect a recorded institutional correction. Authorized financial readers can inspect its details without receiving mutation authority. No permission is granted automatically.

1. Coordinate every applicable annual calculation through the supported award-year review. Confirm actual complete period evidence, including appropriate treatment of excluded cases. Changed annual sources or a changed calculation inventory require renewed coordination.
2. Review the complete actual payment evidence today. Its distinct disbursements and completed matched return allocations remain the authority for the displayed amounts. Record pending cash, payment or COD work honestly; do not enter a planned return as completed.
3. Open **Review a school-error Pell correction**. Enter the actual overpayment discovery date and a private reference to the qualified institutional-error determination. Verify with the responsible aid and business offices that the institution's procedural failure caused this specific term's overpayment. Record documents privately in the approved records system, not in the reference field.
4. Choose **Follow-up remains; completion is not attested**, or **Record actual external correction completion**. There is no assumed stage. The first choice retains **School correction requires follow-up**, even when the observed net is already zero; it records no completion date/reference or completion qualification.
5. For completion, every observed dollar must have a completed matched return allocation, the observed net must be exactly zero and no payment, cash or COD work may remain pending. Supply the actual cash/COD completion date and private complete-case reference, then separately qualify completed restoration, accepted COD correction and other required term-case actions. The date cannot predate discovery or the latest active completion observation, or be in the future. This workflow currently supports the recorded matched-return route; other permitted cash dispositions require separately qualified handling, not fabricated return observations.
6. Supply the private staff reason and overall authorized qualification. Review the frozen school-responsible amount, observed completed returns, remaining amount and stage before confirmation. Because the retained term calculation is genuinely zero, those amounts derive from the verified active observations rather than a user-entered debt amount. A school-responsible cent is not waived by a student small-overpayment threshold.

**School correction completion evidence recorded** means a qualified reviewer recorded the specified completed external evidence for this term. It neither independently verifies a federal system response nor declares federal case acceptance, institutional award-year closeout, a fresh eligibility decision or a new payment authorization. Actual restoration and accepted reporting happen through the institution's approved external process. This application records the evidence and decision; it performs no transfer, collection, ledger posting or federal submission.

[34 CFR 668.14(b)(33)](https://www.ecfr.gov/current/title-34/section-668.14) also restricts adverse student action for balances resulting from institutional Title IV administration error. Responsible offices must review any existing related charges, holds, transcript restrictions or collection activity through their authorized procedures before attesting completion. This workflow creates none and does not silently change unrelated existing records. A statement about this school-error review does not resolve independent eligibility issues or other debts.

### Retain responsibility and completion history

Each review freezes the actual discovery date, private cause/reference, separate qualifications, completion details when applicable, reviewed rule edition, exact derived amounts and immediately preceding case/version/event/hash in the existing protected eligibility stream. Original calculations, payment observations, general/Pell findings, SAP, review dates and student messages remain unchanged. A reasoned reassessment retains the prior finding. **Withdraw the institutional correction review** removes only its current review with an authorized reason; original responsibility and completion evidence remain readable in history, and the payment and annual calculation facts stay intact. Withdrawal may correct a mistaken finding even when its current annual/payment evidence needs renewal; it never manufactures a new completed finding from stale evidence.

A new payment evidence review or individual/coordinated calculation clears the current institutional correction because its source basis was reassessed. A normal eligibility review must explicitly remove the payment reconciliation or its parent evidence; the dependent institutional review remains historical. Reassess cause and completion against the new evidence. The added finance-posting check also protects these removals and their original accepted retries. Correction-only versions preserve an otherwise matching coordinated calculation status; that status concerns the recorded calculation inventory, not external operational completion.

Students receive only a curated stage, review date and dated-evidence explanation; private cause, discovery date, amounts, qualifications, references and source positions remain restricted. Existing ownership checks, private/no-store, CSRF, suppressed debug collectors, expected versions, expiring actor/source/input proofs, required audit, locks, bounded replay and final source/authority fences apply. A changed draft invalidates confirmation and qualifications. An uncertain confirmation retries the exact original operation. An original accepted receipt survives later changes, voids and expiry subject to current authority. Denied access clears private form content.

No schema, migration, projection column, event family, permission grant, parallel journal, report, provider call or notification is introduced. Earlier absent fields and original event bytes remain intact. Student-responsible debt/notice/objection/referral workflows, interim disbursements, other overpayment grounds, other cash dispositions, broader payment scopes, live federal interfaces, funding and **2027–28 calculation qualification** remain open.

## Assess a complete original student-responsible overpayment

**Federal aid eligibility → Annual Pell overpayment assessment** records one dated assessment for a student and award year across their institutional program pursuits and periods. The supported **2026–27** route concerns corrected student data that produces genuine financial no-award calculations. It records a qualified finding and exact amount requiring further repayment review; it creates no account charge, notice, referral, eligibility restriction, hold, transfer or federal submission. Required operational procedures must continue through the institution's approved process and must not wait for unsupported software circumstances.

[34 CFR 690.79](https://www.ecfr.gov/current/title-34/section-690.79) distinguishes school responsibility and the exception for an original overpayment below $25 that is not a remaining balance. The assessment therefore totals complete original disbursements across supported periods, rather than testing each term or the remaining amount separately. A $30 original overpayment with $29.99 returned still has a $0.01 amount requiring repayment review. Exactly $25 is not below $25. A complete original $24.99 overpayment can use the supported small-original finding only after its completeness and non-fragment status are explicitly verified. Do not divide a larger overpayment, omit a period or label an existing remaining balance as a new original overpayment.

The [2026–27 Handbook overpayment guidance](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol4/ch3-overawards-and-overpayments) also requires appropriate student notice and consideration of objections, with further repayment/reporting action where applicable. This milestone does not complete those procedures or establish federal acceptance. An assessment, withdrawal, zero/small-original result or stale-source indicator is not authorization to disburse aid; independent eligibility and federal-history review remain required.

### Prepare and review the annual evidence

Staff need existing general eligibility, student, ISIR, SAP and cost/finance read duties. Recording, reassessing or withdrawing additionally requires eligibility-decision, cost-assignment and finance-posting authority. Students can read only curated statuses for their own student identity; finance-read access does not grant mutation authority. No new permission or automatic grant is introduced.

1. Coordinate all applicable annual Pell calculations and review actual complete institutional period evidence. The current recorded inventory must match the shared coordinated annual inputs and rules. Every recorded case in this bounded assessment inventory must be a supported, nonvoid, clear Pell term with a genuine financial no-award result. Mixed, excluded, overlapping, incomplete or unsupported cases require separately qualified handling; do not create false Pell findings merely to fit this scope.
2. Complete each term's actual payment evidence review today. Include all original disbursements and completed matched return allocations, including deliberately verified empty periods. Pending cash/COD/payment work blocks this assessment. A current institutional-error finding also blocks student-responsibility assessment; resolve the actual responsibility with the responsible offices rather than automatically converting it.
3. Open **Annual Pell overpayment assessment**, choose the year, then **Review an annual student-responsibility assessment**. Inspect every retained program/period and the complete original, returned, remaining and review amounts. Active observation ULIDs and private external identities must be distinct across cases; duplicates are rejected, including repeated identities padded with whitespace. A bulk receipt requires distinct genuine matched allocations, not repeated full amounts.
4. Supply a private approved-system evidence reference and private action reason. Separately qualify complete institutional coverage, the complete original overpayment rather than a fragment, the independently verified student-data cause with no institutional responsibility, and the overall authorized rule/evidence review. A corrected ISIR or observed balance alone never establishes responsibility. School error, interim disbursements, withdrawal, failure to begin attendance and other special grounds are outside this route.
5. Review and confirm. **Aid office repayment review required** retains the exact remaining amount requiring further review. **Reviewed original overpayment below the student small-overpayment threshold** applies the supported original-amount exception, not a remaining-balance waiver. **No remaining amount in the reviewed payment evidence** requires actual completed returns of the observed original amount. An assessment requires an actual positive original overpayment; absence of data cannot establish a zero.

The source inventory is bounded to twenty routing rows and one to six supported included terms, with at most twenty observations per term. Source replay and the assessment stream also have explicit byte/event/time limits; the assessment stream supports at most sixty-four actions. A limit stops acceptance, not evidence retention or an institution's obligations. Escalate unsupported cases through the approved process instead of omitting evidence.

### Preserve the assessment and its sources

One derived ULID assessment identity per student/year has its own `pell_overpayment` stream in the **existing authoritative journal**. The new `sis_pell_overpayments` table is a reconstructible routing header containing only identity, year, version, event/hash and status; it contains no amounts, references or second event history. Migration `20261201000001` adds that header and indexes. The migration supports all configured PDO schema dialects, with no fabricated baseline, data reset or new grant.

Each genuine assessment freezes the actual source case/version/event/hash inventory, minimized active observation identities/amounts, historical program/period labels, reviewed rules, explicit qualifications, reference and exact result. Replay checks its own amounts and verifies its original sources against the actual protected eligibility history. Original term calculations, payment facts, institutional findings, balances and journals remain unchanged. A reasoned reassessment appends a new version; **Withdraw this annual assessment** retains the original finding and evidence and can correct a mistaken assessment when sources are stale.

Changed cases, cash observations, annual inputs, institutional responsibility, rules or a later review date make the current-source indicator stale without rewriting earlier findings. It concerns recorded evidence and cannot prove external freshness or resolve a debt. The original accepted operation retains its receipt after later sources, withdrawal or expiry, subject to current duties. Fresh acceptance requires expected versions, unexpired actor/input/source proofs, the same current owner/person scope, locks, mandatory audit and final source/authority checks; failures roll back the new event, receipt and header together.

Students receive only the year, dated curated stage and retained history. Original/remaining amounts, source rows/positions, private cause/reference, actor and staff reason stay restricted. Responses remain private/no-store, browser mutations retain CSRF, debug collectors are suppressed and no raw assessment or evidence enters reporting, browser storage, queued jobs or logs. Explicit required qualifiers are never inferred from empty fields.

Formal repayment notices, actual delivery, objections and their consideration, repayment arrangements, collection/referral and NSLDS/COD reporting remain separate work. So do other responsibility grounds, mixed/partial/excluded inventories, institutional cash reuse, live federal acceptance, funding and **2027–28 calculation qualification**.

## Record written Pell notice and objection evidence

From **Annual Pell overpayment assessment**, authorized staff can record an actual externally sent written repayment notice, delivery evidence, received objections and reasoned consideration. This supports the existing **2026–27 student-data-correction assessment** scope. It retains evidence of the approved external process; actual sending, repayment arrangements, financial postings, eligibility decisions and federal reporting/referral remain separate actions.

[34 CFR 690.79(b)](https://www.ecfr.gov/current/title-34/section-690.79) requires prompt written repayment notice with the applicable Title IV eligibility explanation and consideration of information supplied with an objection. The [2026–27 Handbook](https://fsapartners.ed.gov/knowledge-center/fsa-handbook/2026-2027/vol4/ch3-overawards-and-overpayments) distinguishes reporting from collection referral and includes special instructions for grants paid to an ineligible student, including immediate NSLDS reporting and a 30-day repayment/referral procedure. Qualified staff must determine and perform the applicable process externally. This feature sets no universal deadline, starts no timer, assumes no delivery and does not postpone those duties. A general satisfactory-arrangements statement cannot replace applicable special-case instructions.

1. Review the complete current annual assessment and today's payment evidence. A new notice requires an unwithdrawn **Aid office repayment review required** result, current annual sources/rules and a positive exact remaining amount. Small-original and fully returned results cannot become repayment notices. Select **Record an externally sent repayment notice** after the real written notice was sent through the approved process.
2. Enter the actual sending date, paper/electronic channel, private notice evidence reference and distinct dispatch reference. The notice must concern the retained assessment and exact displayed amount. Separately qualify the written content and authorized external action, with a private reason. Verify the repayment request, applicable eligibility explanation, objection/response instructions and special reporting/timing requirements. Keep original messages and supporting material in the authorized private evidence system; enter references rather than message bodies or documents.
3. Review and confirm. The notice freezes the preceding assessment version/event/hash, amount, sending evidence and reviewed procedure edition. Sending alone leaves delivery unconfirmed. **Record delivery evidence** separately retains an actual date, private evidence and delivered/failed/unconfirmed outcome. Later observations append rather than replace earlier facts; none changes a federal deadline or eligibility status.
4. **Record a received objection** retains an actual objection received on or after the notice's sending date. Each objection has its own identity/date/reference. Earlier objections and unsupported circumstances require qualified external handling. **Record consideration of this objection** selects that exact objection and retains the actual decision date/reference and warranted/unwarranted finding. Separately attest that all supplied information was considered and the rationale retained. Later reconsideration appends; original decisions remain in history.
5. A warranted objection requires separate assessment/source correction. It does not automatically reduce an amount, close a debt, grant eligibility or establish accepted reporting. **Void this notice record; retain its evidence** corrects a mistaken record with an attributed reason/date; it does not recall a letter or notify its recipient. Follow-up evidence remains recordable after assessment staleness, withdrawal or notice-record voiding. Reassessment preserves all earlier notices. A new notice on the same assessment requires the earlier notice record to be voided and cannot bypass an outstanding warranted finding. Duplicate dispatch identities are rejected even after voiding.

The notice's original basis is distinguished from today's assessment/sources. An old date, changed-source warning or record void is not a current amount or eligibility decision. Original-operation retries remain exact after later sources, expiry or withdrawal, subject to current financial duties. Changed drafts invalidate proofs/qualifications; uncertain confirmations retry the frozen operation; access denial clears private content.

Existing eligibility/student/ISIR/SAP/cost/finance duties protect reads. Every action and retry additionally requires eligibility-decision, cost-assignment and finance-posting authority. Owners see only their own dated channel, delivery observations, objection statuses and retained history. Amounts, sources, references, actors, qualifications and staff reasons stay private. This owner view is neither formal notice nor delivery; students must follow the original notice and contact financial aid for instructions.

Genuine actions extend the existing protected assessment stream with a bounded `notices` list. Earlier absent fields and original protected bytes stay unchanged. Immutable notice facts and append-only delivery/objection/consideration/void actions are verified against actual prior assessment history. Bounds are eight notices and twenty actions per notice, within the existing sixty-four-action/byte/time replay limits. Limits never authorize discarding facts or delaying obligations. Current owner/actor scope, expected versions, expiring input/source-bound proofs, locks, mandatory audit and final source/authority/head checks protect atomic event/receipt/header changes. Historical follow-up does not require obsolete sources to become current. No migration, projection column, grant, event family, parallel journal, queued message or external transmission is added.

Actual generation/delivery services, broader circumstances, repayment arrangements/receipts, eligibility decisions, reporting/referral and institutional procedural acceptance remain open.
