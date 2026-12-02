<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'cod' => require __DIR__ . '/pell-return-cod-labels.php',
    'cod_open' => trans('Reconcile original return with accepted COD records'),
    'cod_current' => trans('Original return has current verified COD reconciliation; bank outcomes remain separate.'),
    'cod_stale' => trans('Changed federal or financial records require renewed COD reconciliation.'),
    'cod_pending' => trans('Original return awaits separate COD reconciliation.'),
    'cod_on' => trans('Last recorded COD reconciliation date'),
    'cod_notes_restricted' => trans('Private federal reconciliation notes need additional read access.'),
    'bank' => require __DIR__ . '/pell-return-bank-labels.php',
    'original_timezone' => trans('Original payment timezone for actual dates'),
    'title' => trans('Pell recipient payments'),
    'intro' => trans('Record an actual institution-managed payment to the qualified student recipient. ' .
        'First initiate the approved EFT, actually mail the check, provide immediate check pickup, or obtain ' .
        'the signed physical-cash receipt. This screen records those facts; it does not send money.'),
    'new_payment' => trans('Record an actual recipient payment'),
    'paid_revision_pending' => trans('A revised paid award awaits cash and federal reconciliation. ' .
        'Further recipient payments and reissues are unavailable while that revision is pending. ' .
        'Record actual outcomes, restorations and program returns as required.'),
    'empty' => trans('No recipient payments recorded for this award.'),
    'refresh' => trans('Reload current recipient payments'),
    'period' => trans('Actual paid Pell payment period'),
    'amount' => trans('Actual recipient payment amount in USD'),
    'counterpart' => trans('Actual approved institutional cash asset'),
    'more_counterparts' => trans('More cash asset choices'),
    'no_counterparts' => trans('Configure the approved USD institutional cash asset in the general ledger first.'),
    'method' => trans('Actual recipient payment method'),
    'methods' => ['eft' => trans('EFT actually initiated to the designated account'),
        'check_mailed' => trans('Recipient check actually mailed'),
        'check_pickup' => trans('Recipient notified of immediate check pickup'),
        'cash' => trans('Physical cash paid with signed receipt')],
    'reference' => trans('Private institution-wide payment allocation reference'),
    'reference_help' => trans(
        'Use the unique reference for this actual recipient allocation, not a shared batch reference. ' .
        'Do not enter bank account numbers or other credentials.'
    ),
    'requirements_reference' => trans('Private actual recipient-payment requirements evidence'),
    'allocate' => trans('Amount of this payment allocated to this cash lot in USD'),
    'allocation_help' => trans('Allocate the exact payment across the actual outstanding lots. ' .
        'Zero leaves a lot unpaid; its original date and deadline stay in force.'),
    'flags' => [
        'scope_qualified' => trans('I verified the ordinary student-payable scope, without an unreviewed hold, ' .
            'withdrawal, late disbursement or other special cash circumstance.'),
        'recipient_qualified' => trans(
            'I verified the actual eligible student recipient and all required recipient authorizations.'
        ),
        'method_qualified' => trans(
            'I verified the actual designated account or recipient check, immediate pickup notice, ' .
            'or signed physical-cash receipt required for this method.'
        ),
        'funding_qualified' => trans('I verified the actual approved funding source and cash method.'),
        'actual_payment_qualified' => trans(
            'I verified this exact payment was actually initiated or made today in the institution timezone.'
        ),
        'duplicate_qualified' => trans(
            'I verified the complete actual payment inventory and this unique allocation has not already been recorded.'
        ),
        'qualified' => trans(
            'I authorize recording this exact actual recipient payment and balanced accounting entry.'
        ),
    ],
    'reason' => trans('Private staff reason for recording this recipient payment'),
    'review' => trans('Review actual recipient payment'),
    'confirm' => trans('Confirm actual recipient payment record'),
    'confirm_help' => trans(
        'Review the actual recipient payment, source inventory, exact lot allocations and retained deadlines.'
    ),
    'edit' => trans('Edit payment and review again'),
    'uncertain' => trans(
        'The result is uncertain. Retry this exact confirmation to recover its original receipt before another action.'
    ),
    'retry' => trans('Retry exact recipient-payment confirmation'),
    'check_saved' => trans('Check current recipient-payment records'),
    'receipt' => trans('Accepted recipient-payment receipt'),
    'saved' => trans('Actual recipient payment and balanced journal recorded'),
    'another' => trans('Back to current recipient payments'),
    'before_outstanding' => trans('Title IV cash outstanding before this payment'),
    'after_outstanding' => trans('Title IV cash outstanding after this payment'),
    'issued_on' => trans('Original actual issue date'),
    'received_on' => trans('Actual receipt date'),
    'failed_on' => trans('Actual failure or return date'),
    'pickup_due_on' => trans('Immediate-pickup check follow-up due date'),
    'unclaimed_due_on' => trans('Original unclaimed-check return deadline'),
    'retry_due_on' => trans('Failed-payment attempt or program-return deadline'),
    'statuses' => ['issued' => trans('Issued; actual receipt not yet confirmed'),
        'program_return_bank_reconciliation' => trans('G5 bank failure or recovered funds require reconciliation'),
        'reissued' => trans('Original failed payment reissued'),
        'unclaimed_pending_return' => trans('Unclaimed check cancelled; actual program return pending'),
        'program_returned_pending_cod' => trans('Pell program return initiated; COD reconciliation pending'),
        'program_returned_cod_reconciled' => trans(
            'Pell return has verified COD reconciliation; verify bank outcomes ' .
            'separately'
        ),
        'received' => trans('Actual receipt confirmed'),
        'restored_pending_resolution' => trans('Funds restored to institution; resolution pending'),
        'reconciliation_required' => trans('Failed delivery requires reconciliation')],
    'reconcile' => trans('Further cash and Pell credits are blocked until this known failure is reconciled. ' .
        'Keep the actual bank, student and federal records separate; do not enter an ordinary reversal to erase it.'),
    'history' => trans('Protected recipient-payment history'),
    'outcome_title' => trans('Record an actual payment outcome'),
    'outcome_help' => trans(
        'Record independently verified delivery or failure. This action preserves the original payment ' .
        'and does not create a bank transfer, another cash entry or a federal program return.'
    ),
    'outcome_kind' => trans('Actual payment outcome'),
    'outcomes' => ['void_check' => trans('Actual unclaimed check cancelled'),
        'return_bank_settled' => trans('Actual G5 bank settlement confirmed'),
        'return_bank_failed' => trans('Actual G5 bank failure recorded'),
        'return_bank_recovered' => trans('Failed G5 funds actually available'),
        'return_bank_retry' => trans('Actual new G5 return initiated'),
        'return_program' => trans('Actual Pell program return initiated'),
        'reconcile_cod' => trans('Original program-return COD reconciliation'),
        'link_reissue' => trans('Actual recipient reissue linked'),
        'restore' => trans('Actual bank funds restored'), 'pay' => trans(
            'Actual recipient payment issued'
        ), 'received' => trans('Actual recipient receipt confirmed'),
        'failed' => trans('Actual EFT rejection or check return'), 'mailed' => trans('Pickup check actually mailed')],
    'outcome_on' => trans('Actual outcome date in institution timezone'),
    'outcome_reference' => trans('Private actual outcome evidence reference'),
    'outcome_reason' => trans('Private staff reason for this payment outcome'),
    'outcome_qualified' => trans(
        'I verified this exact actual outcome and date against independent institution payment evidence.'
    ),
    'outcome_review' => trans('Review actual payment outcome'),
    'outcome_confirm' => trans('Confirm actual payment outcome'),
    'outcome_retry' => trans('Retry exact payment-outcome confirmation'),
    'outcome_saved' => trans('Actual payment outcome recorded; original payment retained'),
    'restored_minor' => trans('Actual funds restored to institution'),
    'reissued_minor' => trans('Restored funds actually reissued'),
    'reissue_title' => trans('Record an actual recipient reissue'),
    'reissue_record' => trans('Actual recipient reissue'),
    'reissue_intro' => trans('Record only a new payment actually initiated or made from settled restored funds. ' .
        'Verify the original failure, remaining restored allocations, recipient requirements and deadlines. ' .
        'The original payment and bank restoration stay retained; this screen does not send money.'),
    'reissue_amount' => trans('Actual recipient reissue amount in USD'),
    'reissue_original' => trans('Original failed recipient payment'),
    'reissue_on' => trans('Actual reissue date in original institution timezone'),
    'reissue_reason' => trans('Private staff reason for recording this recipient reissue'),
    'reissue_review' => trans('Review actual recipient reissue'),
    'reissue_confirm' => trans('Confirm actual recipient reissue'),
    'reissue_retry' => trans('Retry exact recipient-reissue confirmation'),
    'reissue_edit' => trans('Edit reissue and review again'),
    'reissue_saved' => trans('Actual recipient reissue and balanced journal recorded'),
    'reissue_receipt' => trans('Accepted recipient-reissue receipt'),
    'reissue_help' => trans('Allocate only the still-available restored amounts from this original payment. ' .
        'Other cash lots remain visible in the complete inventory but cannot fund this reissue. ' .
        'Original dates and deadlines remain in force.'),
    'reissue_original_lot' => trans('Original restored allocation for current review'),
    'reissue_candidate' => trans('Verify the amount currently owed from this original allocation. ' .
        'Restored funds alone do not establish a current obligation. Enter zero when none is owed; ' .
        'keep the actual original date and deadline.'),
    'reissue_flags' => [
        'predecessor_qualified' => trans('I verified the exact original failed payment and complete attempt history.'),
        'settlement_qualified' => trans(
            'I verified these funds were actually restored and remain available for reissue.'
        ),
        'allocation_qualified' => trans(
            'I verified the original restored allocations have not already been disposed of.'
        ),
        'deadline_qualified' => trans(
            'I verified this actual attempt meets the applicable retry and original check deadlines.'
        ),
        'qualified' => trans('I authorize this exact actual reissue and its linked original-payment disposition.'),
    ],
    'void_title' => trans('Record an actual unclaimed-check cancellation'),
    'void_intro' => trans(
        'Record an actually voided or effectively stopped, never-cleared check and the institution decision ' .
        'to return its unclaimed funds. This restores book cash; it does not record an incoming bank transfer, ' .
        'initiate a stop request or establish a G5 return or COD adjustment.'
    ),
    'void_amount' => trans('Entire original check amount in USD'),
    'void_asset' => trans('Original cash asset restored by check cancellation'),
    'void_reference' => trans('Private institution-wide check cancellation allocation reference'),
    'void_reference_help' => trans('Use the unique actual cancellation allocation, not a shared batch reference.'),
    'void_on' => trans('Actual effective check cancellation date in original institution timezone'),
    'unclaimed_on' => trans('Actual date this check was independently verified unclaimed'),
    'voided_on' => trans('Actual effective check cancellation date'),
    'void_method' => trans('Actual check cancellation method'),
    'void_methods' => ['void_unpicked' => trans('Unpicked check actually voided in institution custody'),
        'bank_stop' => trans('Bank stop actually confirmed effective for an uncleared check')],
    'void_policy_known' => trans('An earlier applicable return deadline is independently confirmed'),
    'void_policy_on' => trans('Actual earlier return deadline under applicable institutional policy'),
    'void_policy_unknown' => trans('No separate earlier policy deadline is recorded'),
    'void_requirements' => trans('Private actual custody, clearing, cancellation and return-decision evidence'),
    'void_reason' => trans('Private reason for recording the actual unclaimed-check cancellation'),
    'void_review' => trans('Review actual unclaimed-check cancellation'),
    'void_confirm' => trans('Confirm actual unclaimed-check cancellation'),
    'void_retry' => trans('Retry exact check-cancellation confirmation'),
    'void_edit' => trans('Edit check cancellation and review again'),
    'void_saved' => trans('Actual check cancellation and balanced book-cash restoration recorded'),
    'void_receipt' => trans('Accepted actual check-cancellation receipt'),
    'voided_minor' => trans('Original check amount actually cancelled'),
    'void_allocations' => trans('Exact original check allocations'),
    'void_allocation_help' => trans(
        'Allocate the entire actual cancelled check to its original lots. Separately qualify what is now owed ' .
        'after actual allowable charges, retaining the original lot creation dates and deadlines.'
    ),
    'void_allocation' => trans('Original check allocation actually cancelled in USD'),
    'void_pending' => trans(
        'The unclaimed check is cancelled and its book cash is restored. Complete the actual program return ' .
        'and separate downward COD reconciliation. The original check ceiling and any earlier pickup or ' .
        'applicable policy deadline remain retained.'
    ),
    'void_flags' => [
        'scope_qualified' => trans('I verified the ordinary unclaimed-check scope and original recipient ownership.'),
        'unclaimed_qualified' => trans('I verified that this entire original check remains unclaimed or uncashed.'),
        'never_settled_qualified' => trans('I verified the complete clearing inventory: this check never settled.'),
        'stop_qualified' => trans('The original check is actually voided in custody or its bank stop is effective.'),
        'funds_qualified' => trans('I verified that the entire original amount remains available in its cash asset.'),
        'allocation_qualified' => trans('I verified this unique cancellation and all original check allocations.'),
        'timing_qualified' => trans('I verified original dates and all earlier applicable return deadlines.'),
        'return_qualified' => trans('I verified the actual institution decision to return these unclaimed funds.'),
        'qualified' => trans('I authorize this exact cancellation and balanced book-cash restoration.'),
    ],
    'program_title' => trans('Record an actual Pell program return'),
    'program_intro' => trans(
        'Record a G5 return actually initiated for the correct school, Pell program and award year. ' .
        'Allocate only unused restored original funds and genuine Pell credits. This records the cash return ' .
        'and credit reduction; it does not send money or establish COD acceptance.'
    ),
    'program_amount' => trans('Actual Pell program return amount in USD'),
    'program_asset' => trans('Actual institutional cash asset used for the G5 return'),
    'program_reference' => trans('Private institution-wide G5 return allocation reference'),
    'program_reference_help' => trans('Use the unique actual student allocation within the G5 return. ' .
        'Keep shared transfer tracking separate; do not enter bank credentials or account numbers.'),
    'program_transfer' => trans('Private actual G5 transfer tracking reference'),
    'program_grant' => trans('Private actual school and Pell award-year grant reference'),
    'program_on' => trans('Actual G5 return initiation date in original institution timezone'),
    'program_settled_known' => trans('The actual bank settlement date is independently confirmed'),
    'program_settled_on' => trans('Actual confirmed bank settlement date'),
    'program_settled_unknown' => trans('Bank settlement is not yet confirmed'),
    'program_requirements' => trans('Private actual Pell program-return requirements evidence'),
    'program_allocate' => trans('Restored original cash allocated to this return in USD'),
    'program_credit' => trans('Genuine original Pell account credit'),
    'program_credit_amount' => trans('Amount of this original Pell credit to reduce in USD'),
    'program_credit_available' => trans('Original Pell credit still available for reduction'),
    'program_reason' => trans('Private staff reason for recording this Pell program return'),
    'program_review' => trans('Review actual Pell program return'),
    'program_confirm' => trans('Confirm actual Pell program return'),
    'program_retry' => trans('Retry exact Pell program-return confirmation'),
    'program_edit' => trans('Edit program return and review again'),
    'program_saved' => trans('Actual Pell credit reduction and G5 return accounting recorded'),
    'program_receipt' => trans('Accepted Pell program-return receipt'),
    'program_reduced_minor' => trans('Pell credits reduced for program returns'),
    'program_gross' => trans('Original gross Pell credits to student accounts'),
    'program_net' => trans('Current net Pell credits after program returns'),
    'program_after_title_iv' => trans('Net Title IV credits after this program return'),
    'program_pending' => trans('The original G5 initiation and local Pell credit reduction are retained. ' .
        'Verify bank outcomes and reconcile the separate downward COD adjustment. Remaining genuinely owed cash ' .
        'can be reviewed separately; new Pell credits remain blocked.'),
    'program_due' => trans('Retained program-return deadline'),
    'program_timeliness' => trans('Actual return timing'),
    'program_timing' => ['within_window' => trans('Actual initiation within the retained window'),
        'late' => trans('Actual initiation after the retained deadline; preserve the late fact')],
    'program_no_credit' => trans('No remaining genuine Pell credit is available. Reconcile other programs separately.'),
    'program_flags' => [
        'scope_qualified' => trans('I verified the ordinary unclaimed-credit-balance scope, without an unreviewed ' .
            'withdrawal, school-liability decision or other special return circumstance.'),
        'program_year_qualified' => trans(
            'I verified the actual G5 return belongs to this school, Pell program and award year.'
        ),
        'source_qualified' => trans(
            'I verified these exact genuine Pell credits, distinct from other Title IV programs.'
        ),
        'funds_qualified' => trans(
            'I verified these original restored funds were available at the actual return date and remain ' .
            'unallocated.'
        ),
        'actual_return_qualified' => trans(
            'I verified this G5 return was actually initiated, not planned or netted with another ' .
            'drawdown.'
        ),
        'allocation_qualified' => trans(
            'I verified the complete bank inventory, unique actual allocation and exact original cash and ' .
            'credit amounts.'
        ),
        'timing_qualified' => trans(
            'I verified the actual initiation and known settlement dates, retaining any late return ' .
            'explicitly.'
        ),
        'cod_qualified' => trans(
            'I verified that a separate downward COD adjustment remains necessary; this record does not ' .
            'prove federal acceptance.'
        ),
        'qualified' => trans('I authorize this exact actual program return and source-bound Pell credit reduction.'),
    ],
    'restore_title' => trans('Record actually restored bank funds'),
    'restore_intro' => trans('Record only funds actually restored from this failed recipient payment. ' .
        'Verify the actual bank settlement, original allocations and current cash inventory. ' .
        'This records incoming funds; recipient reissue and federal program return remain separate decisions.'),
    'restore_amount' => trans('Actual restored bank amount in USD'),
    'restore_on' => trans('Actual bank restoration date in original institution timezone'),
    'restore_asset' => trans('Actual institutional asset receiving the funds'),
    'restore_reference' => trans('Private institution-wide bank restoration allocation reference'),
    'restore_reference_help' => trans(
        'Use the unique actual incoming bank allocation, not its shared batch reference. ' .
        'Keep bank credentials and account numbers out of this field.'
    ),
    'restore_requirements' => trans('Private settled bank restoration evidence'),
    'restore_allocations' => trans('Exact restored allocations from the original payment'),
    'restore_allocation' => trans('Actual bank funds restored from this original lot in USD'),
    'restore_reinstated' => trans('Restored amount currently owed again from this lot in USD'),
    'restore_allocation_help' => trans('Allocate the complete incoming amount to the original payment lots. ' .
        'Separately identify the amount currently owed again after actual allowable charges; ' .
        'the original creation dates and deadlines stay retained.'),
    'restore_reason' => trans('Private reason for recording the actual bank restoration'),
    'restore_review' => trans('Review actual bank restoration'),
    'restore_confirm' => trans('Confirm actual bank restoration'),
    'restore_retry' => trans('Retry exact bank-restoration confirmation'),
    'restore_edit' => trans('Edit restoration and review again'),
    'restore_saved' => trans('Actual bank funds and balanced restoration journal recorded'),
    'restore_receipt' => trans('Accepted bank-restoration receipt'),
    'restore_before' => trans('Title IV cash owed before the bank restoration'),
    'restore_after' => trans('Title IV cash owed after the bank restoration'),
    'restore_flags' => [
        'scope_qualified' => trans('I verified this restoration belongs to the original failed recipient payment.'),
        'bank_settled_qualified' => trans(
            'I verified these exact funds were actually restored and available to the institution.'
        ),
        'ownership_qualified' => trans(
            'I verified the institution, original recipient, account and cash asset ownership.'
        ),
        'allocation_qualified' => trans(
            'I verified the exact original restored allocations and amounts currently owed again.'
        ),
        'duplicate_qualified' => trans(
            'I reconciled the complete bank inventory and this unique incoming allocation is unrecorded.'
        ),
        'qualified' => trans('I authorize this exact incoming restoration and paired accounting entry.'),
    ],
];
