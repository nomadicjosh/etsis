<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Credit approved Pell to student account'),
    'intro' => trans('Review an actual Pell credit against the approved payment period. ' .
        'Required notice, recipient cash payments and federal reporting remain separate responsibilities.'),
    'back' => trans('Back to Pell award'),
    'refresh' => trans('Reload current posting sources'),
    'choose' => trans('Choose an actual reviewed option'),
    'year' => trans('Award year'),
    'posted_on' => trans('Actual account posting date'),
    'timezone' => trans('Institution accounting timezone'),
    'annual' => trans('Complete approved annual Pell amount'),
    'period' => trans('Approved payment period and remaining amount'),
    'load_sources' => trans('Load actual account and cash sources'),
    'amount' => trans('Pell amount to credit in USD'),
    'amount_invalid' => trans('Enter exact USD amounts within the displayed actual limits.'),
    'counterpart' => trans('Approved Pell liability account'),
    'more_counterparts' => trans('More liability account choices'),
    'no_counterparts' => trans(
        'Configure the actual institution-approved USD liability account in the general ledger first.'
    ),
    'account_balance' => trans('Actual student-account balance'),
    'account_reference' => trans('Actual student-account reference'),
    'remaining_period' => trans('Approved period amount remaining after this credit'),
    'review_inventory' => trans('Review individual source classifications and allowable amounts'),
    'cash_help' => trans('Classify every actual account source and independently verify allowable charges. ' .
        'The overall account balance alone cannot determine Title IV cash owed.'),
    'notice' => trans('Actual prior award notice'),
    'notice_date' => trans('Actual notice dispatch date in institution timezone'),
    'precise_known' => trans('The exact prior notice dispatch time is known'),
    'notice_time' => trans('Actual notice dispatch time'),
    'time_format' => trans('HH:MM:SS'),
    'notice_offset' => trans('Recorded UTC offset at notice dispatch'),
    'notice_help' => trans('Use the actual dispatch date and evidence for the complete annual approved award. ' .
        'An unknown exact time stays unknown. If known, enter actual hours, minutes and seconds in HH:MM:SS ' .
        'and the recorded institution-local UTC offset.'),
    'precise_unknown' => trans('Exact time unknown; actual dispatch date retained'),
    'notice_reference' => trans('Private prior notice evidence reference'),
    'notice_qualified' => trans('I verified the actual required notice was dispatched before this disbursement ' .
        'and covers the complete approved annual award.'),
    'funding_reference' => trans('Private approved funding and cash-method reference'),
    'requirements_reference' => trans('Private payment-day requirements review reference'),
    'inventory' => trans('Actual account sources'),
    'types' => ['charge' => trans('Actual charge'), 'payment' => trans('Actual account credit'),
        'refund' => trans('Actual recorded cash payment')],
    'entry_reference' => trans('Account entry reference'),
    'actual_net' => trans('Actual current net amount'),
    'allowable' => trans('Qualified allowable amount in USD'),
    'classification' => trans('Qualified actual funding classification'),
    'title_iv' => trans('Title IV funds'),
    'other' => trans('Other funds'),
    'known_title_iv' => trans('Protected Pell source: Title IV funds'),
    'known_other' => trans('Protected source: other funds'),
    'lots' => trans('Actual remaining credit-balance lots'),
    'lots_help' => trans('Retain each actual remaining obligation and its original creation date. ' .
        'Add an existing unrecorded lot only from independently verified actual cash evidence.'),
    'retained_lot' => trans('Retained original cash lot'),
    'new_lot' => trans('Additional actual existing cash lot'),
    'created_on' => trans('Original credit-balance creation date'),
    'lot_amount' => trans('Actual lot amount still outstanding in USD'),
    'due_on' => trans('Ordinary cash payment due date'),
    'retained_help' => trans('Keep the original date. Reduce the remaining amount only for actual reconciled cash; ' .
        'zero removes a fully discharged lot from the current position while preserving its history.'),
    'add_lot' => trans('Add an actual existing cash lot'),
    'remove_lot' => trans('Remove unsaved lot row'),
    'inventory_limit' => trans('Resolve the bounded cash inventory before adding another lot.'),
    'cash_reference' => trans('Private complete cash-position evidence reference'),
    'cash_qualification' => trans('Independent cash-position qualifications'),
    'cash_flags' => [
        'inventory_qualified' => trans(
            'I verified this is the complete actual payment-period cash and charge inventory.'
        ),
        'classification_qualified' => trans('I verified every actual Title IV and other-fund classification.'),
        'allowability_qualified' => trans('I verified the actual allowable charges and any required authorizations.'),
        'cash_qualified' => trans('I verified actual settled cash payments, reductions and remaining obligations.'),
        'original_creation_qualified' => trans(
            'I verified the genuine original cash-lot dates without resetting deadlines.'
        ),
        'ordinary_deadline_qualified' => trans('I verified the ordinary payment deadline applies, ' .
            'including the institution\'s actual treatment of any permitted subdollar exception.'),
    ],
    'qualifications' => trans('Actual Pell credit qualifications'),
    'flags' => [
        'eligibility_qualified' => trans(
            'I verified actual eligibility and attendance requirements for this disbursement.'
        ),
        'notice_qualified' => trans('I verified all applicable prior notice requirements for this exact award.'),
        'funding_qualified' => trans(
            'I verified approved available funding and the applicable institutional cash method.'
        ),
        'allowability_qualified' => trans('I verified these account charges may receive this actual Pell credit.'),
        'cash_qualified' => trans('I verified the complete actual cash position and resulting payment obligations.'),
        'qualified' => trans('I authorize this exact actual Pell account credit and balanced accounting entry.'),
    ],
    'reason' => trans('Private staff reason for this credit'),
    'review' => trans('Review actual Pell account credit'),
    'confirm_help' => trans(
        'Inspect the exact amount, sources, notice and independent cash deadlines before confirmation.'
    ),
    'confirm' => trans('Confirm actual Pell account credit'),
    'edit' => trans('Edit credit and review again'),
    'uncertain' => trans('The result is uncertain. Retry this exact confirmation to recover its original receipt ' .
        'before starting another credit.'),
    'retry' => trans('Retry exact Pell credit confirmation'),
    'check_saved' => trans('Check current saved Pell amounts'),
    'receipt_help' => trans('Current totals do not prove this operation was accepted. ' .
        'Retry the exact confirmation to recover its original receipt.'),
    'receipt' => trans('Accepted credit receipt'),
    'saved' => trans('Actual Pell credit and balanced journal recorded'),
    'another' => trans('Review another approved Pell credit'),
    'paid' => trans('Pell credited to student accounts'),
    'remaining' => trans('Remaining reserved amount'),
    'cod_due' => trans('COD disbursement reporting due date'),
    'before_title_iv' => trans('Actual Title IV credits before posting'),
    'after_title_iv' => trans('Actual Title IV credits after posting'),
    'allowable_total' => trans('Qualified allowable net charges'),
    'before_outstanding' => trans('Title IV cash outstanding before posting'),
    'after_outstanding' => trans('Title IV cash outstanding after posting'),
    'overdue' => trans('Actually overdue cash amount'),
    'none' => trans('None in this reviewed position'),
    'denied' => trans('Your current authority no longer permits this private Pell workflow.'),
    'changed' => trans('The approved award changed. Reload the current posting sources and review again.'),
    'failure' => trans('The Pell action could not be completed. Review the current information and try again.'),
    'issues' => [
        'fully_credited' => trans('Approved period fully credited'),
        'outside_timing' => trans('Outside the supported ordinary posting dates'),
        'missing_account' => trans('Open the actual student account first'),
        'currency' => trans('This period requires an actual USD account'),
    ],
];
