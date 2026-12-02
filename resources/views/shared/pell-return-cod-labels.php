<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Reconcile original Pell return with COD'),
    'intro' => trans('Match the original local credit reductions to genuine accepted federal records. ' .
        'This records a school reconciliation, sends no money or file, and does not establish bank settlement.'),
    'back' => trans('Back to recipient payments'),
    'denied' => trans('Access changed. Private reconciliation details have been cleared.'),
    'failure' => trans('The COD return reconciliation could not be completed.'),
    'original_on' => trans('Original program-return initiation date'),
    'original_amount' => trans('Original Pell credit reductions for this return'),
    'deadline' => trans('Retained original return deadline'),
    'on' => trans('Reconciliation decision date'),
    'timezone' => trans('Original institution timezone for this decision date'),
    'bank_settled' => trans('Independently confirmed bank settlement'),
    'bank_pending' => trans('Bank settlement remains separate from COD acceptance.'),
    'choices' => trans('Latest accepted COD reports covering original reductions'),
    'choices_help' => trans('Select every applicable original group. Each checkpoint must cover ' .
        'the exact original reductions and match current net credits. Pending, corrected, unrelated ' .
        'or older reports cannot complete this review.'),
    'no_choices' => trans('No qualifying accepted report is available. Complete the actual ' .
        'reporting or correction workflow first.'),
    'source_kind' => trans('Federal record source'),
    'source_kinds' => [
        'school' => trans('School-submitted report'),
        'web' => trans('Independently qualified COD web response'),
    ],
    'number' => trans('COD disbursement number'),
    'sequence' => trans('Accepted federal disbursement sequence'),
    'disbursed_on' => trans('Original disbursement date'),
    'gross_minor' => trans('Original gross credits'),
    'reduced_minor' => trans('Cumulative genuine credit reductions'),
    'amount_minor' => trans('Current net credits accepted by COD'),
    'return_minor' => trans('Original return covered by this checkpoint'),
    'credit_ids' => trans('Exact original credit group'),
    'file_id' => trans('Accepted federal checkpoint'),
    'select_report' => trans('Select accepted checkpoint'),
    'selection_required' => trans('Select the actual accepted reports covering every original credit allocation.'),
    'changed' => trans('The draft changed during review. Qualify and review the current selections again.'),
    'reference' => trans('Private COD reconciliation evidence reference'),
    'reason' => trans('Private reconciliation reason'),
    'review' => trans('Review original-return COD reconciliation'),
    'confirm' => trans('Confirm original-return COD reconciliation'),
    'edit' => trans('Edit COD reconciliation'),
    'retry' => trans('Retry exact COD reconciliation confirmation'),
    'confirm_help' => trans('Confirm these exact accepted sources and original reductions. All ' .
        'earlier facts remain retained.'),
    'uncertain' => trans('The result is uncertain. Recover this exact confirmation before ' .
        'starting another reconciliation.'),
    'saved' => trans('Original-return COD reconciliation recorded. Bank outcomes remain separate.'),
    'receipt' => trans('Protected decision receipt'),
    'already_current' => trans('This original return already has current verified COD reconciliation.'),
    'flags' => [
        'scope_qualified' => trans('I verified this student, institution, Pell year and original ' .
            'program-return scope.'),
        'source_qualified' => trans('I verified the genuine original credit reductions and paired ' .
            'account and bank records.'),
        'inventory_qualified' => trans('I verified complete current federal records, including external, ' .
            'agency and web activity.'),
        'report_qualified' => trans('I verified the latest actual accepted report and sequence for ' .
            'each original credit group.'),
        'net_qualified' => trans('These accepted records cover the exact reduction events and ' .
            'current genuine net credits.'),
        'bank_separate_qualified' => trans('I kept COD acceptance separate from bank initiation, settlement ' .
            'and failure facts.'),
        'qualified' => trans('I authorize this exact attributed reconciliation while preserving all original facts.'),
    ],
];
