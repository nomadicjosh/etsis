<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'pa_title' => trans('Pell award authorization'),
    'pa_exchange' => trans('Pell federal exchange'),
    'pa_post' => trans('Credit approved Pell to student account'),
    'pa_cash' => trans('Pell recipient payments'),
    'pa_cash_issued' => trans('Recipient payment issued; actual receipt not yet confirmed'),
    'pa_cash_received' => trans('Recipient payment receipt confirmed'),
    'pa_cash_reconciliation_required' => trans('Recipient payment requires reconciliation'),
    'pa_cash_restored_pending_resolution' => trans('Recipient funds restored to institution; resolution pending'),
    'pa_cash_restored' => trans('Actual funds restored to institution'),
    'pa_cash_reissued' => trans('Original failed recipient payment reissued'),
    'pa_cash_reissued_amount' => trans('Restored funds actually reissued'),
    'pa_cash_reissue_record' => trans('Actual recipient reissue'),
    'pa_cash_unclaimed_pending_return' => trans('Unclaimed check cancelled; actual program return pending'),
    'pa_cash_voided' => trans('Original check amount actually cancelled'),
    'pa_cash_unclaimed_on' => trans('Actual unclaimed-check determination'),
    'pa_cash_voided_on' => trans('Actual effective check cancellation'),
    'pa_cash_program_returned_pending_cod' => trans('Pell program return initiated; COD reconciliation pending'),
    'pa_cash_program_returned_cod_reconciled' => trans(
        'Pell return has verified COD reconciliation; bank outcomes remain ' .
        'separate'
    ),
    'pa_cash_cod_current' => trans('The original return has current verified COD reconciliation.'),
    'pa_cash_cod_stale' => trans('Changed records require renewed COD reconciliation.'),
    'pa_cash_cod_on' => trans('Last recorded COD reconciliation date'),
    'pa_cash_program_reduced' => trans('Pell credits reduced for program returns'),
    'pa_cash_program_return_bank_reconciliation' => trans('Program return requires bank reconciliation'),
    'pa_bank_current_attempt_minor' => trans('Program return initiated without a recorded bank failure'),
    'pa_bank_settled_minor' => trans('Bank-confirmed settlement on current attempts'),
    'pa_bank_failed_unrecovered_minor' => trans('Failed program return awaiting actual fund recovery'),
    'pa_bank_held_minor' => trans('Recovered funds awaiting an actual program-return retry'),
    'pa_cash_program_net' => trans('Current net Pell credits after program returns'),
    'pa_cash_program_on' => trans('Actual program return initiated'),
    'pa_cash_program_settled_on' => trans('Bank settlement confirmed'),
    'pa_cash_program_unknown' => trans('Bank settlement is not yet confirmed'),
    'pa_cash_program_pending' => trans('The separate downward COD adjustment still requires reconciliation.'),
    'pa_cash_changed' => trans('Pell payment records changed. Reload this award to view current amounts together.'),
    'pa_cash_reload' => trans('Reload current Pell award'),
    'pa_cash_issued_on' => trans('Original issue date'),
    'pa_cash_received_on' => trans('Actual receipt date'),
    'pa_cash_help' => trans(
        'These actual recipient payments are separate from the Pell credits on your student account.'
    ),
    'pa_not_configured' => trans(
        'An authorized administrator must configure approved Pell participation and routing for this ' .
        'award year before a new authorization can be reviewed.'
    ),
    'pa_review' => trans('Review Pell authorization'),
    'pa_confirm' => trans('Confirm Pell authorization'),
    'pa_help' => trans(
        'An authorization reserves an unpaid Pell amount. Disbursement, account credit, ' .
        'required notices and federal acceptance are separate steps. Contact financial aid ' .
        'about your actual payment schedule.',
    ),
    'pa_load' => trans('Load Pell award'),
    'pa_empty' => trans('No Pell award authorization has been recorded for this year.'),
    'pa_authorized' => trans('Authorized unpaid Pell award'),
    'pa_paid_revision_pending' => trans('Revised paid Pell award awaiting cash and federal reconciliation'),
    'pa_paid_revision' => trans('Revise a recorded paid Pell award'),
    'pa_paid_allocation_pending' => trans('Revised Pell allocation awaiting financial and federal clearance'),
    'pa_paid_allocation' => trans('Approve the revised paid Pell allocation'),
    'pa_allocation_approved' => trans('Recorded revised allocation; payment clearance pending'),
    'pa_allocation_effective' => trans('Recorded allocation effective date'),
    'pa_allocation_period' => trans('Revised period allocation'),
    'pa_retained_period' => trans('Retained period approval'),
    'pa_revision_target' => trans('Recorded revised target; reconciliation pending'),
    'pa_revision_effective' => trans('Recorded revision effective date'),
    'pa_partially_disbursed' => trans('Pell partly credited to student accounts'),
    'pa_disbursed' => trans('Approved Pell credited to student accounts'),
    'pa_paid' => trans('Pell credited to student accounts'),
    'pa_paid_blocked' => trans(
        'Actual Pell account credits are retained. Use the qualified financial correction and ' .
        'reconciliation workflow before changing this authorization.'
    ),
    'pa_cancelled' => trans('Authorization cancelled; original amounts retained below'),
    'pa_reserved' => trans('Current reserved amount'),
    'pa_current' => trans('The selected unpaid authorization still matches its reviewed sources.'),
    'pa_stale' => trans(
        'Refresh eligibility and financial sources before further funding decisions. Earlier ' .
        'authorization remains retained.',
    ),
    'pa_federal_blocked' => trans(
        'A retained federal file controls this authorization. Complete its custody or reconciliation ' .
        'review before changing the amounts.',
    ),
    'pa_reference' => trans('Private institutional authorization reference'),
    'pa_school' => trans('Approved attended-school routing and participation'),
    'pa_authorize' => trans('Authorize or amend unpaid Pell periods'),
    'pa_cancel' => trans('Cancel this unpaid authorization'),
    'pa_cancel_help' => trans(
        'Release this unpaid reservation and retain its original authorization. Verify that no ' .
        'external payment or submission requires separate reconciliation.',
    ),
    'pa_authorize_help' => trans(
        'Select the actual unpaid periods, review their exact ceilings and verify institutional ' .
        'participation and funding authority. This replaces the current unpaid reservation; ' .
        'omitted periods are released. Required institution routing must be configured by an ' .
        'authorized administrator.',
    ),
    'pa_ceiling' => trans('Reviewed additional-payment ceiling'),
    'pa_refresh' => trans(
        'This period needs a current clear eligibility and unpaid payment-limit review before ' .
        'authorization.',
    ),
    'pa_include' => trans('Include this payment period'),
    'pa_amount' => trans('Amount to authorize in USD'),
    'pa_select_error' => trans('Select one to six actual reviewed unpaid payment periods.'),
    'pa_scope_qualified' => trans(
        'I verified the actual planned periods, program and approved institution participation ' .
        'scope.',
    ),
    'pa_funding_qualified' => trans(
        'I verified institutional funding authority for these exact unpaid amounts and the ' .
        'remaining applicable requirements.',
    ),
    'pa_duplicate_qualified' => trans(
        'I reconciled existing awards and payments; this reservation will not duplicate another ' .
        'institutional authorization or external disbursement.',
    ),
    'pa_qualified' => trans(
        'I authorize the exact reviewed unpaid Pell reservation under current institutional ' .
        'duties.',
    ),
    'pa_cancel_qualified' => trans(
        'I verified this unpaid reservation can be released and authorize its cancellation with ' .
        'retained history.',
    ),
    'rec_title' => trans('Pell payment evidence reconciliation'),
    'rec_start' => trans('Reconcile external Pell payment evidence'),
    'rec_help' => trans(
        'For this financial no-award term, verify every actual settled disbursement and completed return ' .
        'allocation with the aid and business offices. Enter a distinct external identity, settled cash ' .
        'evidence and accepted COD reference for each. Only completed matched observations count. ' .
        'Keep documents in the approved private records system.',
    ),
    'rec_boundary' => trans(
        'A reviewed net position does not determine student liability, move funds, submit COD changes, ' .
        'post the general ledger or establish federal closeout. Follow applicable federal and institutional ' .
        'procedures for the actual case. Unrecorded changes require a new review.',
    ),
    'rec_net_zero' => trans('Reviewed evidence has a zero net position; no pending work reported'),
    'rec_follow_up' => trans('Payment evidence requires follow-up'),
    'rec_dated' => trans('Dated evidence review; verify subsequent activity before relying on this position.'),
    'rec_reviewed_on' => trans('Payment evidence reviewed on'),
    'rec_gross' => trans('Observed completed disbursements (USD)'),
    'rec_returned' => trans('Observed completed return allocations (USD)'),
    'rec_net' => trans('Observed net position (USD)'),
    'rec_reference' => trans('Private complete-term payment evidence reference'),
    'rec_pending' => trans('Is any payment, cash or COD work still pending?'),
    'rec_pending_yes' => trans('Yes, follow-up remains'),
    'rec_pending_no' => trans('No pending work found in the complete review'),
    'rec_pending_reference' => trans('Private pending-work reference'),
    'rec_none' => trans('I verified that this term has no completed disbursement or return observations to record.'),
    'rec_qualified' => trans(
        'I am qualified and authorized to reconcile this term. I verified complete actual payment evidence, ' .
        'settled cash and accepted COD records with the responsible offices, including documented allocations ' .
        'of any bulk return. I reported pending work. A zero net position does not decide ' .
        'liability or federal closeout.',
    ),
    'rec_observation' => trans('Payment observation'),
    'rec_kind' => trans('Observation type'),
    'rec_payment' => trans('Completed disbursement'),
    'rec_return' => trans('Completed return allocation'),
    'rec_parent' => trans('Actual disbursement for this return allocation'),
    'rec_date' => trans('Actual completion date'),
    'rec_amount' => trans('Actual amount (USD)'),
    'rec_source_reference' => trans('Private distinct payment or return-allocation identity'),
    'rec_evidence_reference' => trans('Private settled cash evidence reference'),
    'rec_cod_reference' => trans('Private accepted COD reference'),
    'rec_void' => trans('Void this mistaken observation; retain its original evidence'),
    'rec_void_reason' => trans('Private observation correction reason'),
    'rec_voided' => trans('Original observation voided'),
    'rec_correct' => trans('Create linked correction'),
    'rec_replaces' => trans('Replaces observation'),
    'rec_add' => trans('Add completed observation'),
    'rec_remove' => trans('Remove unsaved observation'),
    'rec_limit' => trans('At most twenty observations, including retained voids, can be reviewed in this workflow.'),
    'rec_remove_current' => trans('Remove the current payment evidence reconciliation; retain its history'),
    'school_title' => trans('Institutional Pell correction review'),
    'school_start' => trans('Review a school-error Pell correction'),
    'school_withdraw' => trans('Withdraw the institutional correction review'),
    'school_help' => trans(
        'Use only when a qualified review confirms that the institution failed to follow Pell procedures ' .
        'and caused this overpayment. Verify complete current coordinated annual calculations and today’s ' .
        'payment evidence with the aid and business offices. Other responsibility grounds require a separate workflow.',
    ),
    'school_boundary' => trans(
        'This recorded school-error finding creates no student Title IV debt, federal collection referral, ' .
        'eligibility restriction or transcript hold. It moves no funds and submits nothing to COD. ' .
        'Completion records reviewed external evidence for this term, not federal award-year closeout.',
    ),
    'school_action_required' => trans('School correction requires follow-up'),
    'school_completion_recorded' => trans('School correction completion evidence recorded'),
    'school_reviewed_on' => trans('School correction reviewed on'),
    'school_discovered_on' => trans('Actual school-error overpayment discovery date'),
    'school_reference' => trans('Private institutional-error determination reference'),
    'school_overpayment' => trans('Reviewed school-responsible overpayment (USD)'),
    'school_remaining' => trans('Observed amount still requiring correction (USD)'),
    'school_completed' => trans('Institutional correction stage'),
    'school_pending_choice' => trans('Follow-up remains; completion is not attested'),
    'school_complete_choice' => trans('Record actual external correction completion'),
    'school_completed_on' => trans('Actual cash and COD correction completion date'),
    'school_completion_reference' => trans('Private complete cash and COD correction reference'),
    'school_error_qualified' => trans(
        'I confirmed with the responsible offices that the institution’s failure to follow applicable Pell ' .
        'procedures caused the reviewed overpayment under 34 CFR 690.79(a)(2). I verified this specific ' .
        'student, term, annual calculation and complete payment evidence; I did not infer ' .
        'responsibility from a balance.',
    ),
    'school_completion_qualified' => trans(
        'I verified actual completed restoration and accepted COD correction for the full school-error amount, ' .
        'including matched allocations and any other required case actions. No cash, COD or payment work ' .
        'remains pending in this reviewed term. This is not institutional federal award-year closeout.',
    ),
    'school_qualified' => trans(
        'I am authorized and qualified to record this institutional correction review. I verified the actual ' .
        'cause, applicable requirements and evidence with the responsible offices. This action creates no ' .
        'student Title IV debt, federal collection referral or adverse student action.',
    ),
    'school_withdraw_help' => trans(
        'Withdraw a mistaken institutional correction review with a private reason. Original findings and ' .
        'completion evidence remain in history. The annual calculations and payment observations are retained.',
    ),
    'school_withdraw_qualified' => trans(
        'I am authorized to withdraw this institutional correction review. I verified the reason and ' .
        'understand that its original evidence remains historical; withdrawal does not move ' .
        'money or create a student debt.',
    ),
    'school_reset' => trans(
        'A new payment evidence review or calculation removes the current institutional correction review. ' .
        'Its earlier findings remain in history; reassess responsibility and completion against the new evidence.',
    ),
    'ov_title' => trans('Annual Pell overpayment assessment'),
    'on_title' => trans('Written notice and objection evidence'),
    'rp_title' => trans('Repayment agreements and settled receipt evidence'),
    'rp_repayment_plan' => trans('Record an actual repayment agreement'),
    'rp_repayment_receipt' => trans('Record settled student repayment evidence'),
    'rp_repayment_review' => trans('Review actual agreement performance'),
    'rp_void_pell_plan' => trans('Void this agreement record; retain its evidence'),
    'rp_void_pell_receipt' => trans('Void this receipt record; retain its evidence'),
    'rp_help' => trans(
        'Record an actual institution-held agreement and independently verified settled student cash. ' .
        'These records do not collect money, return federal funds or establish current Title IV eligibility.'
    ),
    'rp_principal_minor' => trans('Actual agreed outstanding principal (USD)'),
    'rp_amount_minor' => trans('Actual settled student repayment allocation (USD)'),
    'rp_resolution_start' => trans('Verified original resolution-period start'),
    'rp_resolve_by' => trans('Actual required resolution date'),
    'rp_due_on' => trans('Actual installment due date'),
    'rp_installment_amount' => trans('Actual installment amount (USD)'),
    'rp_add' => trans('Add an actual installment'),
    'rp_remove' => trans('Remove this unsaved installment'),
    'rp_schedule' => trans('Retained actual installment schedule'),
    'rp_agreement_recorded' => trans('Actual agreement recorded; current performance requires review'),
    'rp_performing' => trans('Qualified external review records satisfactory performance'),
    'rp_not_performing' => trans('Qualified external review records unsatisfactory performance'),
    'rp_ended' => trans('External agreement ending recorded'),
    'rp_voided' => trans('Record voided; earlier facts retained'),
    'rp_outcome' => trans('Actual external performance determination'),
    'rp_scope_qualified' => trans(
        'I verified that the institution holds this debt and permits this agreement under the actual applicable ' .
        'Pell procedure. School liability, transferred debts and special cases requiring ' .
        'another procedure are excluded.'
    ),
    'rp_agreement_qualified' => trans(
        'The student and authorized institution actually agreed to these exact terms. I verified the original ' .
        'resolution period and applicable two-year limit; this record does not create student consent.'
    ),
    'rp_balance_qualified' => trans(
        'I verified the complete actual outstanding student principal after all repayments, returns and corrections. ' .
        'The principal contains no added fee or interest, and no receipt is counted twice.'
    ),
    'rp_settled_qualified' => trans(
        'I verified an actual settled student repayment and its distinct allocation to this agreement. ' .
        'It is not planned cash, an assumed federal return or institutional restitution.'
    ),
    'rp_source_reference' => trans('Private distinct student repayment allocation reference'),
    'rp_cash_reference' => trans('Private actual settled cash evidence reference'),
    'rp_replaces_id' => trans('Original voided receipt being corrected'),
    'rp_new_receipt' => trans('New actual receipt; no prior receipt is being corrected'),
    'rp_received' => trans('Net settled receipts observed under this agreement (USD)'),
    'rp_receipt' => trans('Settled student receipt evidence recorded'),
    'on_help' => trans(
        'Record actual actions from the approved external process. Keep the notice and supplied information ' .
        'in the authorized private evidence system. An assessment does not establish notice delivery.'
    ),
    'on_boundary' => trans(
        'These dated records do not send a notice, change an amount or determine eligibility, ' .
        'repayment arrangements, reporting or collection. Follow the original notice and contact the financial aid ' .
        'office for instructions and time-sensitive obligations.'
    ),
    'on_notice' => trans('Record an externally sent repayment notice'),
    'on_delivery' => trans('Record delivery evidence'),
    'on_objection' => trans('Record a received objection'),
    'on_consider' => trans('Record consideration of this objection'),
    'on_void_notice' => trans('Void this notice record; retain its evidence'),
    'on_on' => trans('Actual action date'),
    'on_reference' => trans('Private approved evidence reference'),
    'on_dispatch_reference' => trans('Private distinct notice dispatch reference'),
    'on_channel' => trans('Actual written notice channel'),
    'on_paper' => trans('Paper'),
    'on_electronic' => trans('Electronic'),
    'on_content_qualified' => trans(
        'I verified the retained written notice requests repayment of the exact reviewed amount, ' .
        'explains the Title IV eligibility consequence and applicable satisfactory arrangements, ' .
        'and supplies the approved objection and response instructions. I independently checked any applicable ' .
        'reporting, special-case and time-sensitive obligations.'
    ),
    'on_information_qualified' => trans(
        'I considered all information supplied for this objection and retained the supported decision ' .
        'and rationale in the approved private evidence system.'
    ),
    'on_qualified' => trans(
        'I am authorized and qualified to record this actual external action and its evidence. ' .
        'This record does not authorize collection, alter eligibility or establish federal acceptance.'
    ),
    'on_delivery_outcome' => trans('Actual delivery evidence outcome'),
    'on_delivered' => trans('Evidence of delivery recorded'),
    'on_failed' => trans('Evidence of failed delivery recorded'),
    'on_unknown' => trans('Delivery remains unconfirmed'),
    'on_consider_outcome' => trans('Supported objection determination'),
    'on_warranted' => trans('Objection warranted; assessment correction requires separate review'),
    'on_unwarranted' => trans('Objection considered and found unwarranted'),
    'on_pending' => trans('Objection awaiting consideration'),
    'on_sent' => trans('Written notice sending evidence recorded'),
    'on_basis_current' => trans('The original notice basis matches the current recorded assessment and sources.'),
    'on_basis_review' => trans(
        'Review the original notice basis and subsequent changes. These retained facts ' .
        'do not establish the current amount or a current eligibility determination.'
    ),
    'on_voided' => trans('Notice record voided; original evidence retained'),
    'on_notice_number' => trans('Notice'),
    'on_objection_number' => trans('Objection'),
    'on_sent_on' => trans('Actual notice sending date'),
    'on_received_on' => trans('Actual objection receipt date'),
    'on_considered_on' => trans('Actual consideration date'),
    'on_amount' => trans('Amount in the original notice (USD)'),
    'ov_load' => trans('Load annual assessment'),
    'ov_new' => trans('Review an annual student-responsibility assessment'),
    'ov_withdraw' => trans('Withdraw this annual assessment'),
    'ov_empty' => trans('No annual Pell overpayment assessment has been recorded.'),
    'ov_help' => trans(
        'Review the complete original overpayment for this student and award year across all institutional ' .
        'periods and program pursuits. This scope supports student-data corrections resulting in genuine ' .
        'financial no-award calculations. Mixed, excluded or incomplete periods need separate qualified handling.',
    ),
    'ov_boundary' => trans(
        'This is a dated assessment, not a repayment notice or payment request. It creates no charge, ' .
        'collection referral, eligibility restriction, hold or transfer and submits nothing federally. ' .
        'The aid office must complete applicable notice, objection, repayment and reporting procedures separately.',
    ),
    'ov_current' => trans(
        'The assessment matches the current recorded evidence. Verify unrecorded external changes separately.'
    ),
    'ov_stale' => trans(
        'The evidence changed or needs renewal. The original assessment remains dated; contact the aid office.'
    ),
    'ov_withdrawn' => trans('Annual assessment withdrawn; original findings retained in history'),
    'ov_repayment_review' => trans('Aid office repayment review required'),
    'ov_small_original' => trans('Reviewed original overpayment below the student small-overpayment threshold'),
    'ov_no_balance' => trans('No remaining amount in the reviewed payment evidence'),
    'ov_original' => trans('Complete original overpayment (USD)'),
    'ov_returned' => trans('Completed matched returns (USD)'),
    'ov_remaining' => trans('Remaining observed amount (USD)'),
    'ov_review_amount' => trans('Amount requiring repayment review (USD)'),
    'ov_reference' => trans('Private complete initial overpayment assessment reference'),
    'ov_threshold' => trans(
        'The less-than-$25 exception concerns the complete original overpayment. A remaining balance of ' .
        'a larger overpayment is not waived because it is below $25. Never split periods ' .
        'or omit payments to meet the threshold.',
    ),
    'ov_complete_qualified' => trans(
        'I verified every applicable period and program pursuit at this institution for this award year. ' .
        'All original disbursements and completed returns are represented in the coordinated calculations ' .
        'and today’s complete payment reviews; no applicable or conflicting evidence is omitted.',
    ),
    'ov_initial_qualified' => trans(
        'This is the complete original overpayment, not a remaining fragment or allocation of another ' .
        'overpayment. I verified the original amount and all completed repayments before ' .
        'considering the small-original exception.',
    ),
    'ov_responsibility_qualified' => trans(
        'I verified that corrected student data caused this overpayment and that the institution is not ' .
        'responsible. School procedural error, interim disbursements, withdrawal, failure to begin attendance ' .
        'and other special grounds are outside this assessment; I did not infer responsibility from a balance.',
    ),
    'ov_qualified' => trans(
        'I am qualified and authorized to record this assessment. I verified the valid annual inputs, ' .
        'applicable rules and actual evidence with the responsible offices. Notice, objections and any ' .
        'required federal actions remain separate and must not be delayed by this workflow’s limits.',
    ),
    'ov_withdraw_help' => trans(
        'Withdraw a mistaken annual assessment with a private reason. Original findings and evidence remain in history.'
    ),
    'ov_withdraw_qualified' => trans(
        'I am authorized to withdraw this assessment and verified the reason. Withdrawal moves no funds ' .
        'and retains the original findings.'
    ),
    'title' => trans('Federal aid eligibility'),
    'help' => trans(
        'Review general eligibility evidence for one program pursuit, award year and term. ' .
        'Keep sensitive documents in the approved records system; enter only a private ' .
        'reference.',
    ),
    'owner_help' => trans(
        'See the aid office’s recorded general eligibility reviews. Contact the office about ' .
        'outstanding steps and program-specific aid decisions.',
    ),
    'boundary' => trans(
        'This review records eligibility and optional calculation bases. It does not offer aid, ' .
        'complete federal packaging or authorize a payment.',
    ),
    'new' => trans('Start eligibility review'),
    'revise' => trans('Record new review'),
    'void' => trans('Void mistaken review'),
    'void_help' => trans(
        'Withdraw a mistaken review with an explanation. The original evidence and earlier ' .
        'outcomes remain available.',
    ),
    'back_record' => trans('Back to record'),
    'back_progress' => trans('Back to degree progress'),
    'back_list' => trans('Back to eligibility reviews'),
    'back_current' => trans('Back to current review'),
    'back_review' => trans('Back to review'),
    'empty' => trans('No general eligibility review has been recorded.'),
    'next' => trans('Next page'),
    'more' => trans('Load more choices'),
    'view' => trans('View review'),
    'choose' => trans('Choose an option'),
    'year' => trans('Award year'),
    'pursuit' => trans('Program pursuit'),
    'term' => trans('Covered term'),
    'isir' => trans('Matched ISIR application'),
    'load' => trans('Load review evidence'),
    'evidence' => trans('Review evidence'),
    'existing' => trans(
        'A review already exists for this pursuit, award year and term. Open it to record the' .
        ' next review.',
    ),
    'refresh' => trans('Another review was recorded. Return to the current review and refresh before continuing.'),
    'open_existing' => trans('Open existing review'),
    'source_isir' => trans('ISIR transaction'),
    'source_sap' => trans('SAP outcome'),
    'sap_current' => trans('Recorded SAP evidence is current'),
    'sap_changed' => trans('Recorded SAP evidence needs reassessment'),
    'plan_active' => trans('Required academic plan is active and agreed'),
    'plan_inactive' => trans('Required academic plan is not active and agreed'),
    'one_period' => trans('Approved recovery within one payment period; an academic plan is not required'),
    'ready' => trans('Coordination complete'),
    'not_ready' => trans('Coordination needs attention'),
    'missing_sap' => trans('No SAP outcome is recorded for this pursuit.'),
    'notice_pending' => trans('SAP notice follow-up required'),
    'notice_done' => trans('SAP notice delivery or acknowledgment recorded'),
    'current' => trans('Recorded sources are current'),
    'changed' => trans(
        'Source evidence has changed or needs review. Earlier outcomes remain as recorded; ' .
        'record a new review before relying on them.',
    ),
    'historical' => trans('Earlier recorded review. Use the current review for today’s status.'),
    'finding' => trans('Finding'),
    'date' => trans('Actual evidence review date'),
    'reference' => trans('Private evidence reference'),
    'reference_help' => trans(
        'Use a file or case reference. Do not enter Social Security numbers, tax information,' .
        ' immigration documents or document contents.',
    ),
    'unknown' => trans('Not yet reviewed'),
    'satisfied' => trans('Requirement satisfied'),
    'not_satisfied' => trans('Requirement not satisfied'),
    'documented_exception' => trans('Applicable exception documented'),
    'exception_help' => trans(
        'An exception must be permitted by the applicable rule and supported by a qualified ' .
        'review. This finding cannot bypass the current ISIR, SAP, notice or pursuit checks.',
    ),
    'outcome' => trans('General review outcome'),
    'clear' => trans('General review clear'),
    'follow_up' => trans('Follow-up required'),
    'voided' => trans('Review voided'),
    'reviewed_on' => trans('Review recorded on'),
    'action_on' => trans('Latest action on'),
    'message' => trans('Message visible to the student'),
    'reason' => trans('Private staff reason'),
    'qualified' => trans(
        'I am authorized and qualified to review these requirements. I verified the ' .
        'applicable rules, evidence, program, term and recorded sources; the student message ' .
        'contains no restricted information.',
    ),
    'review' => trans('Review eligibility action'),
    'confirm' => trans('Confirm eligibility action'),
    'revise_draft' => trans('Revise draft'),
    'confirm_help' => trans(
        'Check this exact proposal before confirming. Confirmation records an attributed ' .
        'outcome and retains the evidence shown here.',
    ),
    'uncertain' => trans(
        'The confirmation reply was not received. Retry this exact confirmation or check the ' .
        'saved review before starting another action.',
    ),
    'retry' => trans('Retry confirmation'),
    'check_saved' => trans('Check saved review'),
    'denied' => trans(
        'This review is unavailable. Your access or the record may have changed. Return to ' .
        'the record and try again.',
    ),
    'history' => trans('Earlier review actions'),
    'history_version' => trans('Review version'),
    'rule_edition' => trans('Reviewed rule edition'),
    'blockers' => trans('Items requiring follow-up'),
    'block_pursuit' => trans('The program pursuit must be active.'),
    'block_isir' => trans('The current ISIR review and coordination must be complete.'),
    'block_sap' => trans(
        'A current qualifying SAP outcome must cover this term, with required notice and any ' .
        'active agreed plan.',
    ),
    'version' => trans('Version'),
    'view_version' => trans('View version'),
    'active' => trans('Active'),
    'closed' => trans('Closed'),
    'pending' => trans('Pending review'),
    'reviewed' => trans('Reviewed'),
    'needs_followup' => trans('Needs follow-up'),
    'excluded' => trans('Excluded'),
    'satisfactory' => trans('Satisfactory'),
    'warning' => trans('One-period warning'),
    'ineligible' => trans('Ineligible'),
    'probation' => trans('Probation'),
    'plan' => trans('Academic plan'),
    'plan_pending' => trans('Plan agreement pending'),
    'plan_completed' => trans('Plan completed'),
    'checks' => \Domain\Aid\ValueObject\EligibilityRules::catalog(2026)['requirements'],
    'pell' => trans('Pell-specific review'),
    'include_pell' => trans('Include a Pell-specific evidence review'),
    'remove_pell' => trans('Remove the current Pell review and retain its earlier history'),
    'calculations_pending' => trans(
        'Annual award and payment calculations ' .
        'remain unavailable until their year-specific rules are qualified. An evidence review authorizes no payment.'
    ),
    'pell_help' => trans(
        'Review all seven Pell findings for this same pursuit, year and term. Verify current external ' .
        'COD and institutional evidence through the approved process. These findings do not calculate an award.',
    ),
    'pell_clear' => trans('Pell review clear'),
    'pell_follow_up' => trans('Pell follow-up required'),
    'pell_voided' => trans('Pell review voided'),
    'pell_absent' => trans('No Pell review recorded in this version'),
    'pell_outcome' => trans('Pell review outcome'),
    'pell_leu' => trans('Actual COD lifetime use (%)'),
    'pell_leu_help' => trans(
        'Enter the current COD percentage with up to three decimals, such as 599.999. ' .
        'Leave blank only when lifetime use has not been reviewed. At 600% or more, ' .
        'the Pell review cannot clear. This is separate from remaining annual eligibility.',
    ),
    'pell_qualified' => trans(
        'I qualified the Pell-specific findings against the current complete rules and external evidence, ' .
        'including the applicable program pathway, ISIR indicators and SAI restriction, Pell cost basis, ' .
        'non-federal grants or scholarships, current COD lifetime use and annual coordination.',
    ),
    'pell_checks' => \Domain\Aid\ValueObject\PellReview::catalog(2026)['requirements'],
    'include_pell_costs' => trans('Include an annual Pell cost calculation'),
    'remove_pell_costs' => trans('Remove the annual Pell cost calculation and retain its history'),
    'pell_cost_title' => trans('Annual Pell cost basis (USD)'),
    'pell_cost_rules_on' => trans('Cost rules reviewed'),
    'pell_cost_rules_sources' => trans('Retained cost rule sources'),
    'pell_cost_help' => trans(
        'Enter qualified full-time costs for the covered term, separately from the student’s bill or actual ' .
        'part-time costs. Choose the qualified proration method and enter the institution’s actual ' .
        'academic-year definition; an award year is a different period.',
    ),
    'pell_cost_method' => trans('Annual cost proration method'),
    'total_lesser_fraction' => trans('Total costs using the lesser hours or weeks fraction'),
    'separate_hours_weeks' => trans('Separate academic and living cost proration'),
    'pell_separate_help' => trans(
        'The hours group uses academic-year credits divided by full-time covered-term credits. The weeks ' .
        'group uses academic-year instructional weeks divided by covered-term instructional weeks. ' .
        'The exact group results are added before any display rounding.'
    ),
    'pell_separate_components' => trans(
        'Tuition, fees, books and loan fees use hours. Housing, food, transportation, personal expenses, ' .
        'dependent care and disability expenses use weeks. For any licensing amount, independently qualify ' .
        'its actual association with hours or weeks. Do not assume a basis when that association is unresolved.'
    ),
    'pell_separate_hours' => trans('Costs associated with credit hours'),
    'pell_separate_weeks' => trans('Costs associated with instructional weeks'),
    'pell_separate_licensing' => trans('Qualified licensing cost association'),
    'pell_separate_qualified' => trans(
        'I verified the separate hours and weeks associations of every included component, including the ' .
        'actual basis of any licensing cost, against the approved cost evidence.'
    ),
    'pell_cost_scope' => trans('Supported cost circumstances'),
    'ordinary_at_least_half_time' => trans('Ordinary attendance, at least half time'),
    'ordinary_less_than_half_time' => trans('Ordinary attendance, less than half time'),
    'pell_lth_title' => trans('Less-than-half-time housing and food allowance'),
    'pell_lth_help' => trans(
        'Use the qualified full-time cost basis with only the components allowed for this attendance scope. ' .
        'Miscellaneous personal expenses must be zero. Housing and food must be zero unless you deliberately ' .
        'include the permitted allowance. The supported periods are whole standard semesters or quarters.'
    ),
    'pell_lth_include_living' => trans('Include the institution-approved housing and food allowance'),
    'pell_lth_excluded' => trans('Housing and food are excluded from this cost basis.'),
    'pell_lth_total_semesters' => trans('Prior allowance semesters, all schools'),
    'pell_lth_total_quarters' => trans('Additional prior allowance quarters, all schools'),
    'pell_lth_consecutive_semesters' => trans('Consecutive prior allowance semesters at this school'),
    'pell_lth_consecutive_quarters' => trans('Additional consecutive prior allowance quarters at this school'),
    'pell_lth_observed_on' => trans('Actual allowance-history review date'),
    'pell_lth_reference' => trans('Private complete allowance-history reference'),
    'pell_lth_history_help' => trans(
        'Enter complete prior use before this covered term, including known institutional decisions. ' .
        'Do not count a period twice. The limit is three semester-equivalent periods in total and two ' .
        'consecutive semester-equivalent periods at this school. A quarter is two thirds of a semester. ' .
        'Unknown, partial-period or unresolved history needs separate resolution before inclusion.'
    ),
    'pell_lth_qualified' => trans(
        'I verified complete prior housing and food allowance use at all schools and consecutive use at ' .
        'this school, including intervening attendance and known local decisions. These counts exclude ' .
        'the covered term, contain no duplicate or unresolved periods, and use the supported equivalence.'
    ),
    'pell_lth_total_equivalent' => trans('Semester-equivalent total including this term'),
    'pell_lth_consecutive_equivalent' => trans('Semester-equivalent consecutive use including this term'),
    'pell_lth_known_prior' => trans('Known institutional prior use, semester equivalents'),
    'pell_lth_future' => trans('Other recorded future inclusions, semester equivalents'),
    'pell_lth_sources' => trans('Inspect retained institutional allowance decisions'),
    'pell_cost_limits' => trans(
        'This stage supports semester/quarter credit programs with ordinary housing and food allowances. ' .
        'Use the separate less-than-half-time controls where that annual scope is installed. ' .
        'Clock-hour, correspondence, prison education, military housing and other ' .
        'special cost rules need a separately qualified workflow. Do not use this calculation for them.',
    ),
    'pell_cost_calendar' => trans('Academic-year credit unit'),
    'semester' => trans('Semester credits'),
    'quarter' => trans('Quarter credits'),
    'pell_cost_year_hours' => trans('Credit hours in the academic year'),
    'pell_cost_period_hours' => trans('Full-time credit hours in the covered term'),
    'pell_cost_year_weeks' => trans('Instructional weeks in the academic year'),
    'pell_cost_period_weeks' => trans('Instructional weeks in the covered term'),
    'pell_cost_reference' => trans('Private annual-cost qualification reference'),
    'pell_cost_qualified' => trans(
        'I verified the supported circumstances, actual academic-year definition, full-time term costs, ' .
        'allowable components, reasonable living allowances and any individual adjustments through the ' .
        'institution’s approved process. These costs apply to this pursuit, award year and covered term.',
    ),
    'pell_cost_source' => trans('Qualified full-time term costs'),
    'pell_cost_multiplier' => trans('Exact annual multiplier'),
    'pell_cost_exact' => trans('Exact annual amount in USD cents'),
    'pell_cost_display' => trans(
        'This is a full-time annual cost basis, not a bill or aid award. The display rounds once to the ' .
        'nearest cent; exact fractions remain retained for later qualified calculations.',
    ),
    'pell_cost_restricted' => trans('Annual cost details require cost and finance read authority.'),
    'pell_cost_amount_error' => trans('Enter a non-negative USD amount with at most two decimal places.'),
    'cost_components' => array_intersect_key(
        require __DIR__ . '/attendance-cost-labels.php',
        array_flip(\Domain\Aid\ValueObject\AttendanceCosts::COMPONENTS)
    ),
    'include_scheduled' => trans('Include a Pell Scheduled Award calculation'),
    'remove_scheduled' => trans('Remove the Scheduled Award calculation and retain its history'),
    'scheduled_title' => trans('Full-time Pell Scheduled Award calculation'),
    'scheduled_boundary' => trans(
        'This full-time, full-year basis is before enrollment, payment-period, annual-use and lifetime ' .
        'payment limits. It is not an aid offer, payment authorization or the amount remaining for this year.',
    ),
    'scheduled_qualified' => trans(
        'I reviewed the actual ISIR indicators, applicable published year amounts, qualified annual costs ' .
        'and clear general/Pell findings. I understand that this Scheduled Award calculation does not ' .
        'complete packaging or authorize funds.',
    ),
    'scheduled_source' => trans('Recorded ISIR calculation source'),
    'scheduled_missing' => trans(
        'This retained ISIR has no Pell calculation indicators. Use an authentic later transaction with ' .
        'the reviewed fields; do not guess indicators or replace an earlier recorded transaction.',
    ),
    'scheduled_remove_costs' => trans(
        'Removing annual costs also removes their dependent Pell calculations from the new version.'
    ),
    'scheduled_maximum' => trans('Maximum Pell basis'),
    'scheduled_minimum' => trans('Minimum Pell basis'),
    'scheduled_calculated' => trans('SAI-calculated basis'),
    'scheduled_special' => trans('Recorded special-rule or grandfathered basis'),
    'scheduled_coa_limited' => trans('Capped at the exact qualified annual cost basis'),
    'scheduled_year_maximum' => trans('Published year maximum'),
    'scheduled_year_minimum' => trans('Published year minimum'),
    'scheduled_sai' => trans('Recorded SAI'),
    'scheduled_eligible' => trans('Pell eligibility indicator'),
    'scheduled_max_flag' => trans('Maximum Pell indicator'),
    'scheduled_min_flag' => trans('Minimum Pell indicator'),
    'scheduled_iasg' => trans('IASG indicator'),
    'scheduled_cfh' => trans('CFH indicator'),
    'scheduled_version' => trans('OBBBA source version'),
    'scheduled_blank' => trans('Recorded blank'),
    'include_pell_term' => trans('Include a Pell Formula 1 term calculation'),
    'remove_term_calculation' => trans('Remove the Pell term calculation and retain its history'),
    'pell_term_title' => trans('Pell Formula 1 term calculation'),
    'pell_term_boundary' => trans(
        'These annual and term formula bases are before remaining annual-use and lifetime limits. ' .
        'They are not an aid offer, available funds or a payment authorization. Cent displays are previews; ' .
        'later payments require a consistent rounding policy and cumulative limit checks.',
    ),
    'pell_term_help' => trans(
        'Use reviewed eligible credits for this pursuit and term, rather than copying a general load category. ' .
        'This stage covers ordinary at-least-half-time attendance in traditional, nonoverlapping semester ' .
        'or quarter programs with at least 30 instructional weeks from fall through spring. Summer, ' .
        'crossover, alternate division, nontraditional cohorts, subscription and other formulas need separate review.',
    ),
    'pell_term_scope' => trans('Supported term circumstances'),
    'traditional_formula_one' => trans('Traditional Formula 1, ordinary attendance at least half time'),
    'pell_term_role' => trans('Covered term in the traditional calendar'),
    'pell_term_fall' => trans('Fall'),
    'pell_term_winter' => trans('Winter quarter'),
    'pell_term_spring' => trans('Spring'),
    'pell_term_fall_spring_weeks' => trans('Actual instructional weeks from fall through spring'),
    'pell_term_full_time' => trans('Minimum eligible credits for full-time Pell enrollment'),
    'pell_term_enrolled' => trans('Reviewed eligible credits for this term'),
    'pell_term_evidence_on' => trans('Enrollment evidence date'),
    'pell_term_reference' => trans('Private term and enrollment qualification reference'),
    'pell_term_qualified' => trans(
        'I verified the actual Formula 1 program/calendar, consistent formula selection for this award year, ' .
        'nonoverlapping terms, full-time minimum, eligible credits and applicable enrollment/recalculation ' .
        'policy through the approved process. The reference identifies this term’s evidence and qualification. ' .
        'General registration totals do not alone prove Pell eligibility or attendance.',
    ),
    'pell_term_remove_scheduled' => trans(
        'Removing the Scheduled Award also removes its term calculation from the new version.'
    ),
    'pell_term_annual' => trans('Annual basis at the reviewed enrollment intensity (USD)'),
    'pell_term_amount' => trans('Covered-term formula basis (USD)'),
    'pell_term_intensity' => trans('Rounded Pell enrollment intensity'),
    'pell_term_divisor' => trans('Traditional-calendar term divisor'),
    'pell_term_exact' => trans('Exact term basis in USD cents'),
    'include_pell_payment' => trans('Include a Pell payment-limit review'),
    'remove_payment_review' => trans('Remove the Pell payment-limit review and retain its history'),
    'pell_payment_title' => trans('Pell payment-limit review'),
    'pell_payment_amount' => trans('Reviewed additional-payment ceiling (USD)'),
    'pell_payment_boundary' => trans(
        'This calculation uses the dated evidence reviewed by staff. It does not reserve funds, make an aid ' .
        'offer or authorize a payment. Later disbursement requires fresh complete eligibility and usage checks.',
    ),
    'pell_payment_help' => trans(
        'Use the same-day COD check identified in the current lifetime finding for actual award-year use ' .
        'across all schools. Keep the full reported precision. The aggregate option requires unchanged, fully ' .
        'paid prior bases. The recorded-prior option uses each selected review’s own basis and settled net ' .
        'payments. Resolve overpayments, pending returns/corrections and unreported disbursements first.',
    ),
    'pell_payment_scope' => trans('Supported payment review circumstances'),
    'settled_constant_formula_one' => trans('Reconciled payment history with an unchanged Formula 1 basis'),
    'pell_payment_annual_limit' => trans('Qualified award-year limit'),
    'pell_payment_limit_100' => trans('100% of the Scheduled Award'),
    'pell_payment_limit_150' => trans('150% with separately qualified Year-Round Pell eligibility'),
    'pell_payment_annual_used' => trans('Actual award-year eligibility used across all schools (%)'),
    'pell_payment_year_round_qualified' => trans(
        'I separately verified the applicable Year-Round Pell eligibility and complete coordination ' .
        'supporting the 150% award-year limit.',
    ),
    'pell_payment_rounding' => trans('Applicable institutional cumulative rounding policy'),
    'pell_payment_cents' => trans('Cumulative half-up to cents, with downward limit caps'),
    'pell_payment_whole_dollars' => trans('Cumulative half-up to whole dollars, with downward limit caps'),
    'pell_payment_previous_periods' => trans('Number of preceding comparable paid periods in this program'),
    'pell_payment_previous_paid' => trans('Actual net payments for those preceding periods (USD)'),
    'pell_payment_current_paid' => trans('Actual net payments already made for this term (USD)'),
    'pell_payment_reference' => trans('Private payment history qualification reference'),
    'pell_payment_policy_reference' => trans('Applicable written rounding-policy reference'),
    'pell_payment_qualified' => trans(
        'I reconciled the actual payment history, applicable prior bases and institutional rounding policy. ' .
        'The same-day COD/NSLDS review includes all schools and the payments entered here, with no unresolved ' .
        'adjustments or pending/unreported disbursements. This is a calculation review, not funding approval.',
    ),
    'pell_payment_remove_term' => trans(
        'Removing the term calculation also removes its payment-limit review from the new version.'
    ),
    'pell_payment_prior_target' => trans('Prior cumulative rounded target'),
    'pell_payment_cumulative_target' => trans('Cumulative rounded target including this term'),
    'pell_payment_rounded_term' => trans('Reconciled rounded term amount'),
    'pell_payment_binding' => trans('Limiting basis'),
    'pell_payment_bind_term' => trans('Unpaid rounded term amount'),
    'pell_payment_bind_annual' => trans('Reported award-year usage'),
    'pell_payment_bind_lifetime' => trans('Reported lifetime usage'),
    'pell_payment_bind_sequence' => trans('Exact dollar ceiling for the reviewed program sequence'),
    'pell_payment_exact' => trans('Inspect exact remaining limits in USD cents'),
    'pell_payment_exact_annual' => trans('Remaining from award-year percentage'),
    'pell_payment_exact_lifetime' => trans('Remaining from lifetime percentage'),
    'pell_payment_exact_sequence' => trans('Remaining from the reviewed sequence dollar ceiling'),
    'reviewed_formula_one_terms' => trans('Use recorded prior term reviews and reconciled net payments'),
    'pell_prior_help' => trans(
        'Select every applicable earlier term review for this pursuit and award year, using its current ' .
        'accepted version. Enter actual settled net payments and an approved evidence reference for each. ' .
        'Changed bases and settled reductions reset cumulative rounding; unpaid earlier amounts remain ' .
        'with their original term. Resolve overpayments, pending corrections and federal reporting first.',
    ),
    'pell_prior_load' => trans('Load prior term reviews'),
    'pell_prior_more' => trans('Load more prior term reviews'),
    'pell_prior_empty' => trans('No matching prior term reviews on this page.'),
    'pell_prior_add' => trans('Add prior term'),
    'pell_prior_remove' => trans('Remove selected prior term'),
    'pell_prior_selection' => trans('Prior accepted term review'),
    'pell_prior_paid' => trans('Settled net payment for this prior term (USD)'),
    'pell_prior_reference' => trans('Private evidence reference for this prior payment'),
    'pell_prior_none' => trans(
        'I verified that there are no earlier Pell payment periods in this program to reconcile.'
    ),
    'pell_prior_saved' => trans('Retained selection'),
    'pell_prior_title' => trans('Recorded prior term sources'),
    'pell_prior_chain' => trans('Earlier terms in the current rounding sequence'),
    'pell_prior_resets' => trans('Rounding sequence resets after changed bases or settled differences'),
    'recalculate_pell' => trans('Recalculate the recorded Pell term'),
    'pell_recalculated_on' => trans('Pell calculation revised on'),
    'recalculation_isir' => trans('Reviewed ISIR for the Pell recalculation'),
    'recalculation_basis' => trans('Preceding recorded case version'),
    'recalculation_help' => trans(
        'Recalculate the Scheduled Award and term basis using a reviewed ISIR and this recorded term’s ' .
        'original eligibility, SAP, costs and enrollment evidence. The original review date and facts stay ' .
        'retained. This clears the outdated payment-limit review and current payment ' .
        'reconciliation. Review every affected award-year period ' .
        'separately; this action does not resolve overpayments or authorize funding.',
    ),
    'recalculation_qualified' => trans(
        'I verified the valid annual ISIR inputs and applicable recalculation requirements. The retained ' .
        'eligibility, costs and term enrollment evidence remain appropriate for this calculation. I ' .
        'understand that any payment ceiling and current payment reconciliation are removed; ' .
        'other affected periods need review.',
    ),
    'recalculation_saved' => trans(
        'This Pell calculation was revised using retained term evidence. The original eligibility review ' .
        'was not refreshed. Complete a fresh eligibility and payment-limit review before funding.',
    ),
    'year_recalculation' => trans('Coordinate Pell award-year recalculation'),
    'year_load' => trans('Load award-year cases'),
    'year_reload' => trans('Reload award-year inventory'),
    'year_open_case' => trans('Open recorded case'),
    'year_period_count' => trans('Recorded terms in the coordinated review'),
    'year_reference' => trans('Private complete-period inventory reference'),
    'year_review' => trans('Review all Pell term recalculations'),
    'year_confirm' => trans('Confirm all Pell term recalculations'),
    'year_retained_evidence' => trans('Inspect retained eligibility, SAP and cost evidence'),
    'year_previous_term' => trans('Previously displayed term basis (USD)'),
    'year_included' => trans('Included in this recalculation'),
    'year_excluded_voided' => trans('Excluded: voided case; verify that no applicable period is missing'),
    'year_excluded_no_pell' => trans('Excluded: no recorded Pell review; verify actual applicability'),
    'year_blocked' => trans('Blocked: resolve the incomplete or unsupported Pell case first'),
    'year_no_cases' => trans('No supported recorded Pell terms are available for this year.'),
    'pell_no_award' => trans('No Pell award in the revised annual calculation'),
    'pell_award_supported' => trans('Annual inputs support the reviewed award calculation'),
    'scheduled_no_award' => trans('No Scheduled Award is supported by these reviewed annual inputs.'),
    'annual_sai_ceiling' => trans('The ordinary SAI reaches twice the published maximum Pell amount.'),
    'annual_below_minimum' => trans(
        'The calculated amount is below the published minimum before rounding, with no maximum or minimum indicator.'
    ),
    'pell_no_award_help' => trans(
        'The revised annual inputs support no Pell award in this reviewed financial scope. Original ' .
        'eligibility findings remain historical facts. Reconcile any actual payments separately; this ' .
        'result does not calculate a debt, issue a return or authorize funding.',
    ),
    'year_current' => trans(
        'The saved coordinated calculations match this recorded inventory, ISIR and calculation rules. ' .
        'This does not verify unrecorded external changes or refresh eligibility for funding.',
    ),
    'year_needs_review' => trans(
        'No coordinated review currently matches all recorded cases, annual ISIR inputs and calculation ' .
        'rules. Resolve any blockers, review complete actual period evidence, and confirm together.',
    ),
    'year_help' => trans(
        'Review every applicable Pell period at this institution for the selected student and award year, ' .
        'across their program pursuits. All supported recorded Pell cases participate together. A missing ' .
        'case or search result does not prove that no applicable period exists. Resolve missing evidence ' .
        'and unsupported cases first. This preserves original eligibility, SAP, costs and enrollment ' .
        'evidence and clears outdated payment ceilings and current payment reconciliations; ' .
        'it does not authorize funding or process returns.',
    ),
    'year_complete' => trans(
        'I reviewed every applicable Pell payment period at this institution for this award year. All ' .
        'applicable periods are represented by supported recorded cases in this inventory; excluded cases ' .
        'are outside this recalculation. The private reference documents this complete review.',
    ),
    'year_qualified' => trans(
        'I verified the valid annual ISIR inputs and the applicable recalculation requirements for every ' .
        'included term. Their retained eligibility, costs and enrollment evidence remain appropriate. I ' .
        'understand that the original eligibility is not refreshed and payment ceilings and ' .
        'current payment reconciliations are removed.',
    ),
    'year_confirm_help' => trans(
        'Inspect every revised result and its retained evidence. Confirmation saves all included terms ' .
        'together; a changed case, inventory, source or permission stops the entire recalculation.',
    ),
    'year_saved' => trans(
        'All included term recalculations were recorded together. Their original eligibility was not ' .
        'refreshed. Review actual settled payments and fresh eligibility before any funding decision.',
    ),
];
