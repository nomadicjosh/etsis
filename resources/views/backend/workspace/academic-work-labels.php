<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'receipt_find' => trans('Find a coursework decision receipt'),
    'group_find' => trans('Find a grouped reuse receipt'),
    'receipt_reference' => trans('Coursework decision reference'),
    'receipt_reading' => trans('Checking the recorded coursework decision…'),
    'receipt_missing' => trans('No matching coursework receipt could be verified.'),
    'receipt_check' => trans('Check saved coursework decision'),
    'receipt_title' => trans('Recorded coursework decision'),
    'receipt_keep' => trans('Keep this reference privately for lookup in Work attribution & reuse.'),
    'receipt_labels' => trans('The course and pursuit labels describe current records.'),
    'receipt_applies' => trans('Current attribution includes this pursuit.'),
    'receipt_excluded' => trans('Current attribution excludes this pursuit.'),
    'receipt_back' => trans('Back to coursework'),
    'receipt_actions' => [
        'attribute' => trans('Original pursuit recorded'),
        'correct_attribution' => trans('Original pursuit corrected'),
        'approve_reuse' => trans('Reuse approved'),
        'revoke_reuse' => trans('Reuse revoked'),
    ],
    'loading' => trans('Loading academic records…'),
    'unavailable' => trans('Academic records are unavailable. Retry the read or return to the preceding task.'),
    'retry' => trans('Try academic read again'),
    'back_requirements' => trans('Back to degree requirements'),
    'back_work' => trans('Back to academic work'),
    'decision_saving' => trans('Saving the original academic decision…'),
    'decision_retry' => trans('Retry original academic decision'),
    'decision_uncertain' => trans(
        'The result is uncertain. The original reviewed decision is locked. '
        . 'Retry it before revising or selecting new work.'
    ),
    'decision_changed' => trans('The reviewed context changed. Revise the retained draft and review it again.'),
    'decision_denied' => trans('Private academic decision details have been cleared because access is unavailable.'),
    'program_refresh' => trans('Refreshing the program decision context…'),
];
