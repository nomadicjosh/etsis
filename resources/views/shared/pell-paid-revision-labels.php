<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Revise a recorded paid Pell award'),
    'intro' => trans('Record targets from the complete current annual recalculation. Original funded approvals, ' .
        'credits and notices remain recorded. Cash and federal reconciliation are required before further funding.'),
    'back' => trans('Back to Pell award'),
    'refresh' => trans('Reload revised calculation and local money'),
    'previous_approved_minor' => trans('Previously approved amount'),
    'target_minor' => trans('Revised calculated target'),
    'gross_minor' => trans('Original local credits'),
    'reduced_minor' => trans('Recorded local credit reductions'),
    'net_minor' => trans('Local net verified for this review'),
    'excess_local_net_minor' => trans('Local net above the revised target'),
    'target_above_local_net_minor' => trans('Target above local net; separate clearance required'),
    'pending' => trans('Cash and federal follow-up remain pending. Recording a target sends no money, changes no ' .
        'prior credit and makes no student debt or bank settlement decision.'),
    'recorded' => trans('Previously recorded revision'),
    'already_recorded' => trans('This calculated revision is already recorded. Continue its separate cash and ' .
        'federal follow-up; record another revision when the actual calculation changes.'),
    'effective_on' => trans('Actual effective date of this revised calculation'),
    'reference' => trans('Private revised-calculation evidence reference'),
    'reason' => trans('Private reason for this paid-award revision'),
    'review' => trans('Review paid-award revision'),
    'confirm' => trans('Confirm paid-award revision'),
    'edit' => trans('Edit revision and review again'),
    'retry' => trans('Retry exact revision confirmation'),
    'confirm_help' => trans('Review the exact revised targets, verified local amounts, effective date and reason.'),
    'uncertain' => trans('Confirmation is uncertain. Retry the exact operation to recover its original receipt.'),
    'saved' => trans('Revised targets recorded. Complete the remaining cash and federal reconciliation.'),
    'receipt' => trans('Revision receipt'),
    'changed' => trans('The revision draft changed. Qualify and review its current values again.'),
    'denied' => trans('Current permissions no longer allow this private revision. Private details have been cleared.'),
    'failure' => trans('The revision could not be completed. Reload its actual sources before a fresh review.'),
    'flags' => [
        'calculation_qualified' => trans(
            'I verified the complete recorded annual recalculation and its actual source.'
        ),
        'inventory_qualified' => trans(
            'I verified every original authorized period and the complete local inventory.'
        ),
        'financial_qualified' => trans(
            'I verified genuine original credits, exact reductions and the current local net.'
        ),
        'cash_obligations_qualified' => trans(
            'I identified the remaining cash obligations and their original deadlines.'
        ),
        'federal_followup_qualified' => trans(
            'I identified the required federal follow-up and actual reporting sources.'
        ),
        'no_new_funds_qualified' => trans(
            'I verified that further funding requires its separate financial clearance.'
        ),
        'qualified' => trans('I authorize recording these exact revised targets, effective date and private reason.'),
    ],
];
