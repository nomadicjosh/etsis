<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'resolve_retry' => trans('Reconcile rejection with accepted retry'),
    'resolve_retry_help' => trans('Select the genuine accepted retry of this rejected school sequence. ' .
        'Verify complete actual COD records and current net credits. This retains the original rejection and ' .
        'does not establish bank settlement, change the award or complete a program return.'),
    'accepted_id' => trans('Genuine accepted retry file'),
    'retry_accepted_amount' => trans('Amount in the accepted retry answering this rejection'),
    'retry_current_id' => trans('Latest accepted report for the original credit group'),
    'retry_current_sequence' => trans('Latest accepted school sequence'),
    'retry_current_amount' => trans('Current net credits matched by the latest accepted report'),
    'retry_current' => trans('Accepted-retry resolution matches current protected records'),
    'retry_stale' => trans('Accepted-retry resolution needs renewed reconciliation against changed records'),
    'retry_flags' => [
        'source_qualified' => trans('I verified the exact original rejected report and genuine current ' .
            'financial sources.'),
        'inventory_qualified' => trans('I verified complete current COD records, including external, ' .
            'agency and web activity.'),
        'retry_qualified' => trans('I verified the accepted retry and original group/sequence, ' .
            'and matched the latest accepted report to current net credits.'),
        'qualified' => trans('I authorize this exact attributed reconciliation while preserving ' .
            'both actual responses.'),
    ],
];
