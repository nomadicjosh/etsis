<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Approve the revised paid Pell allocation'),
    'intro' => trans('Choose the actual revised allocation for every recorded period and qualify complete external ' .
        'annual and lifetime use. Original approvals and money remain recorded. Financial and federal clearance ' .
        'are still required before further payment.'),
    'back' => trans('Back to Pell award'),
    'refresh' => trans('Reload actual allocation sources'),
    'pending' => trans('This approval records the allocation. Original credits, returns, ' .
        'cash obligations and deadlines ' .
        'remain unchanged. Resolve excess local credits and required federal changes before further funding.'),
    'effective_on' => trans('Actual effective date of this allocation'),
    'observed_on' => trans('Actual external-use observation date'),
    'observation_help' => trans('Use today’s independently verified complete observations. Enter an explicit zero ' .
        'only when the actual complete inventory establishes zero. Keep references private and exclude credentials.'),
    'annual_scope' => trans('Actual annual-use inventory scope'),
    'annual_scope_value' => trans(
        'Other attended schools or campuses in this award year; this attended school excluded'
    ),
    'lifetime_scope' => trans('Actual lifetime-use inventory scope'),
    'lifetime_scope_value' => trans('All lifetime use except this attended school in this award year'),
    'annual_used' => trans('Qualified annual use at other schools in percent'),
    'lifetime_used' => trans('Qualified lifetime use excluding this school’s current award year in percent'),
    'annual_limit_percent' => trans('Qualified annual eligibility limit'),
    'ordinary' => trans('100 percent annual eligibility'),
    'year_round' => trans('150 percent annual eligibility with year-round qualification'),
    'year_round_qualified' => trans('I independently verified the actual year-round eligibility requirements.'),
    'rounding' => trans('Actual institutional rounding policy'),
    'rounding_help' => trans('The review applies cumulative rounding across matching recorded terms. ' .
        'A whole-dollar target can differ from the displayed cents calculation.'),
    'cents' => trans('Cents'),
    'whole_dollars' => trans('Whole dollars'),
    'choose' => trans('Choose the actual qualified value'),
    'external_reference' => trans('Private complete external-use evidence reference'),
    'amount' => trans('Actual approved amount for this period in USD'),
    'calculated_target_minor' => trans('Revised calculated target'),
    'rounding_target_minor' => trans('Target under the qualified cumulative rounding policy'),
    'approved_minor' => trans('Revised approved allocation'),
    'gross_minor' => trans('Original local credits'),
    'reduced_minor' => trans('Recorded local credit reductions'),
    'net_minor' => trans('Verified local net at approval'),
    'excess_net_minor' => trans('Local net requiring financial disposition'),
    'approved_above_net_minor' => trans('Allocation above local net; separate payment clearance required'),
    'reference' => trans('Private allocation evidence reference'),
    'reason' => trans('Private reason for approving this revised allocation'),
    'review' => trans('Review revised Pell allocation'),
    'confirm' => trans('Confirm revised Pell allocation'),
    'edit' => trans('Edit allocation and review again'),
    'retry' => trans('Retry exact allocation confirmation'),
    'confirm_help' => trans(
        'Review every allocated period, actual external-use scope, effective date and private reason.'
    ),
    'uncertain' => trans(
        'Confirmation is uncertain. Retry the exact allocation operation to recover its original receipt.'
    ),
    'saved' => trans('Revised allocation recorded. Financial and federal clearance remain pending.'),
    'receipt' => trans('Allocation receipt'),
    'recorded' => trans('Previously recorded allocation'),
    'changed' => trans('The allocation draft changed. Qualify and review its current values again.'),
    'denied' => trans('Current permissions no longer allow this allocation. Private details have been cleared.'),
    'failure' => trans('The allocation could not be completed. Reload its actual sources before a fresh review.'),
    'invalid_amount' => trans('Enter a nonnegative USD amount with no more than two decimal places.'),
    'invalid_percent' => trans('Enter an actual percentage from zero to 600 with no more than seven decimal places.'),
    'invalid_annual_percent' => trans(
        'Enter actual annual use from zero to 150 percent with no more than seven decimals.'
    ),
    'flags' => [
        'calculation_qualified' => trans('I verified the complete current recorded revised calculation.'),
        'external_inventory_qualified' => trans('I verified complete actual external annual and lifetime use.'),
        'sources_qualified' => trans(
            'I verified original local credits, exact reductions and the current source positions.'
        ),
        'allocation_qualified' => trans(
            'I verified every period allocation and the combined annual and lifetime limits.'
        ),
        'financial_disposition_qualified' => trans(
            'I identified excess credits, cash obligations and required dispositions.'
        ),
        'federal_followup_qualified' => trans(
            'I identified the actual required award and disbursement reporting changes.'
        ),
        'qualified' => trans('I approve recording these exact allocations, effective date and private reason.'),
    ],
];
