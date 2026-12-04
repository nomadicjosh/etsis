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
    'opening_reference_missing' => trans(
        'A transfer confirmation reference could not be prepared. Refresh the award setup before continuing.'
    ),
    'opening_fields' => trans('Transfer award details'),
    'receiving_program' => trans('Receiving program pursuit'),
    'programs_loading' => trans('Loading this student’s receiving programs…'),
    'programs_ready' => trans('Choose the active program pursuit that receives this award.'),
    'programs_empty' => trans('No active receiving programs are in this page. Load more when available.'),
    'programs_failed' => trans('Receiving programs could not be loaded. Refresh award setup to try again.'),
    'programs_missing' => trans(
        'The earlier receiving program is not in the loaded active choices. Load more or choose again.'
    ),
    'programs_more' => trans('Load more receiving programs'),
    'program_primary' => trans('Primary'),
    'programs_choose_student' => trans('Choose a student to load active receiving programs.'),
    'opening_refresh' => trans('Refresh award setup'),
    'opening_changed' => trans('The transfer setup changed. Refresh it and review your entries before confirming.'),
    'opening_saving' => trans('Saving the reviewed transfer award…'),
    'opening_saved' => trans('Transfer award recorded. Existing decisions and later corrections retain their history.'),
    'opening_missing_choice' => trans(
        'The earlier publication is not in the loaded choices. Load more or choose a publication.'
    ),
];
