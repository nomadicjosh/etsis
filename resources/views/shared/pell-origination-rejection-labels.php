<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'resolve_rejection' => trans('Resolve a rejected unpaid origination'),
    'resolve_rejection_help' => trans('Verify the genuine rejection, complete federal inventory and unpaid position. ' .
        'This preserves the response and permits separately authorized corrections or fresh preparation. ' .
        'A new submission needs a new Document ID; never resend the rejected original file.'),
    'rejection_current' => trans('The rejected origination has a current recorded resolution.'),
    'rejection_stale' => trans('Later evidence requires renewed origination reconciliation.'),
    'rejection_level' => trans('Actual rejected record level'),
    'rejection_levels' => [
        'document' => trans('Document'),
        'reporting_school' => trans('Reporting school'),
        'attended_school' => trans('Attended school'),
        'student' => trans('Student'),
        'pell_award' => trans('Pell award'),
    ],
    'rejection_flags' => [
        'source_qualified' => trans('I verified the genuine matched rejection and original retained submission.'),
        'inventory_qualified' => trans('I verified complete current COD records, including external, agency and web ' .
            'activity, with no accepted award or disbursement from this submission.'),
        'unpaid_qualified' => trans('I verified this authorization has no actual paid Pell activity or known ' .
            'external payment requiring a financial correction.'),
        'copies_controlled_qualified' => trans('I control all retained copies and will not resubmit the rejected ' .
            'Document ID. Fresh preparation requires a new Document ID.'),
        'qualified' => trans('I authorize this exact rejection resolution while retaining every original fact.'),
    ],
];
