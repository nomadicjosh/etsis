<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'need_title' => trans('Term financial-need review'),
    'need_enable' => trans('Include a term financial-need review'),
    'need_help' => trans(
        'Planning calculation only. Review eligibility and applicable program limits separately; '
        . 'this does not authorize an award or calculate Pell.'
    ),
    'need_scope' => trans(
        'Qualify this USD term budget for the selected funding program and actual period. '
        . 'The full annual SAI is used; negative SAI becomes zero. '
        . 'Clearing this option withdraws the current need review while preserving history.'
    ),
    'funding_program' => trans('Funding program being reviewed'),
    'fseog' => trans('FSEOG'),
    'fws' => trans('Federal Work-Study'),
    'direct_subsidized' => trans('Direct Subsidized Loan'),
    'program' => trans('Academic program'),
    'pursuit' => trans('Program pursuit'),
    'isir_source' => trans('Reviewed ISIR for this award year'),
    'need_choose' => trans('Choose an option'),
    'load_pursuits' => trans('Load program pursuits'),
    'load_isir' => trans('Load matched ISIR records'),
    'more_pursuits' => trans('More program pursuits'),
    'more_isir' => trans('More matched ISIR records'),
    'no_pursuits' => trans('No program pursuit is available on this page.'),
    'no_isir' => trans('No current matched ISIR is available for this person and award year on this page.'),
    'reviewed_source' => trans('Intake reviewed'),
    'review_needed' => trans('Review needed'),
    'transaction' => trans('Transaction'),
    'unavailable' => trans('Unavailable'),
    'coa_reference' => trans('Private program and period cost-qualification reference'),
    'assistance_reference' => trans('Private complete assistance-review reference'),
    'assistance_help' => trans(
        'List every applicable known assistance amount, including estimated Pell and institutional awards '
        . 'where applicable. Use the approved review to resolve exclusions and program-specific treatment. '
        . 'This list is documented staff input and is not collected automatically from all aid sources. '
        . 'An empty list explicitly records no applicable assistance.'
    ),
    'assistance_entry' => trans('Other assistance entry'),
    'assistance_label' => trans('Non-sensitive assistance label'),
    'assistance_amount' => trans('Applicable assistance amount (USD)'),
    'add_assistance' => trans('Add assistance entry'),
    'remove_assistance' => trans('Remove assistance entry'),
    'need_attest' => trans(
        'I qualified these costs for the funding program and period '
        . 'and reviewed all applicable assistance and exclusions.'
    ),
    'reviewed_on' => trans('Reviewed on'),
    'coa_minor' => trans('Reviewed term cost of attendance'),
    'sai_minor' => trans('Original annual Student Aid Index'),
    'effective_sai_minor' => trans('SAI used in this calculation'),
    'assistance_minor' => trans('Documented other assistance'),
    'remaining_need_minor' => trans('Calculated remaining need (planning)'),
    'remaining_coa_minor' => trans('Remaining cost room (planning)'),
    'assistance_above_cost_minor' => trans('Assistance above reviewed costs'),
    'need_changed' => trans(
        'The ISIR or related casework changed. '
        . 'Reassess this need review before using it for further planning.'
    ),
    'need_restricted' => trans(
        'ISIR read authority is required to view or revise this budget’s need review. '
        . 'The cost estimate remains available.'
    ),
    'title' => trans('Cost of attendance'),
    'presets' => trans('Standard term budgets'),
    'help' => trans(
        'Planning estimates of educational costs. These estimates are separate from billed charges and aid offers.',
    ),
    'scope_help' => trans(
        'Use a separate standard budget for each term, award year and group of students with comparable costs.',
    ),
    'student_help' => trans(
        'Review the term and student circumstances before assigning a standard budget. ' .
        'Document individual adjustments in the approved system.',
    ),
    'no_tax' => trans(
        'Keep sensitive documents and tax information in the approved system. ' .
        'Enter only a non-sensitive reference and private reason.',
    ),
    'empty' => trans('No attendance budgets have been recorded.'),
    'create' => trans('Publish standard budget'),
    'assign' => trans('Assign a term budget'),
    'adjust' => trans('Revise cost estimate'),
    'edit' => trans('Publish a new revision'),
    'withdraw' => trans('Withdraw estimate'),
    'withdraw_help' => trans('Withdraw the current estimate while retaining its original amounts and history.'),
    'active' => trans('Available'),
    'inactive' => trans('Retired or withdrawn'),
    'availability' => trans('Available for new use'),
    'name' => trans('Standard budget name'),
    'year' => trans('Award-year start'),
    'term' => trans('Term'),
    'period' => trans('Retained term dates'),
    'currency' => trans('Currency'),
    'choose' => trans('Choose a publication'),
    'choose_term' => trans('Choose a term'),
    'next' => trans('More'),
    'view' => trans('View budget'),
    'back_workspace' => trans('Back to workspace'),
    'back_account' => trans('Back to account'),
    'back_budgets' => trans('Back to attendance budgets'),
    'back_standard' => trans('Back to standard budgets'),
    'back_budget' => trans('Back to budget'),
    'review' => trans('Review attendance budget'),
    'receipt_find' => trans('Find recorded budget decision'),
    'receipt_reference' => trans('Budget decision reference'),
    'receipt_reading' => trans('Checking the recorded budget decision…'),
    'receipt_missing' => trans('Check the budget and reference or try again. The decision could not be verified.'),
    'receipt_title' => trans('Original budget decision'),
    'receipt_current' => trans('Current budget details'),
    'receipt_help' => trans('Save the reference in the protected case record. Confirm to create a receipt.'),
    'receipt_history' => trans('This is the estimate at the time. Check the current budget above for changes.'),
    'reload_budget' => trans('Reload recorded budget'),
    'recorded' => trans('The budget decision was recorded. Reload the current budget to verify its history.'),
    'confirm' => trans('Confirm attendance budget'),
    'reason' => trans('Private staff reason'),
    'reference' => trans('Individual adjustment evidence reference'),
    'reference_help' => trans(
        'Required when costs differ from the selected publication. ' .
        'Student views omit this reference and staff reasons.',
    ),
    'source' => trans('Retained standard publication'),
    'history' => trans('Budget revisions'),
    'total' => trans('Estimated educational costs'),
    'precision' => trans('Use the selected currency’s decimal precision.'),
    'invalid_amount' => trans('Enter a non-negative amount within the component limit.'),
    'denied' => trans('This attendance budget is no longer available to your account.'),
    'owner_loading' => trans('Reading attendance budgets…'),
    'owner_loaded' => trans('Attendance budgets loaded.'),
    'owner_failed' => trans('The attendance budget could not be read. Retry the same request or go back.'),
    'owner_retry' => trans('Retry budget read'),
    'owner_keep' => trans('Keep the last loaded budget view'),
    'owner_refresh' => trans('Refresh this budget view'),
    'owner_previous' => trans('Previous page'),
    'owner_limit' => trans('The page limit was reached. Return to an earlier page.'),
    'owner_missing' => trans('That budget is no longer on this page.'),
    'owner_denied' => trans('This attendance budget is no longer available to your account.'),
    'more' => trans('More budgets'),
    'revision' => trans('Revision'),
    'first_revision' => trans('First recorded estimate. There is no earlier revision to compare.'),
    'changes' => trans('Changes from the previous revision'),
    'earlier_amount' => trans('Previous amount'),
    'revised_amount' => trans('Revised amount'),
    'no_cost_changes' => trans('No estimated amounts changed.'),
    'restored' => trans('This revision restored the estimate.'),
    'withdrawn' => trans('This revision withdrew the estimate.'),
    'tuition' => trans('Tuition'),
    'fees' => trans('Required fees'),
    'books' => trans('Books, materials, supplies and equipment'),
    'housing' => trans('Housing'),
    'food' => trans('Food'),
    'transportation' => trans('Transportation'),
    'personal' => trans('Personal expenses'),
    'dependent_care' => trans('Dependent care'),
    'disability' => trans('Disability-related expenses'),
    'loan_fees' => trans('Loan fees'),
    'licensing' => trans('Professional licensing or certification'),
];
