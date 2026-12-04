<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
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
