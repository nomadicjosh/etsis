<?php

use function Codefy\Framework\Helpers\trans;

return [
    'saving' => trans('Saving the reviewed transfer decision…'),
    'changed' => trans('The transfer award or review changed. Revise the decision using its current record.'),
    'uncertain' => trans('The result is uncertain. Retry the original confirmation before changing this decision.'),
    'retry' => trans('Retry original confirmation'),
    'denied' => trans('This transfer record is no longer available to you. Private review details have been cleared.'),
    'loading' => trans('Refreshing the current transfer award…'),
    'refresh_failed' => trans(
        'The current award could not be loaded. Your reviewed entries are preserved; try revising again.'
    ),
    'check' => trans('Check saved correction'),
    'read_failed' => trans('The original receipt could not be loaded. Retry the original confirmation or check again.'),
    'reference' => trans('Original confirmation reference'),
    'current' => trans('Review current award'),
    'state_changed' => trans(
        'The award status no longer supports this action. Open the current award to choose its next task.'
    ),
];
