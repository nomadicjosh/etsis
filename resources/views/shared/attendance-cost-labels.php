<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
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
