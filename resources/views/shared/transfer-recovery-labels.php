<?php

use function Codefy\Framework\Helpers\trans;

return [
    'history_failed' => trans('This transfer history page could not be loaded.'),
    'retry_history' => trans('Retry transfer history page'),
    'before_decision' => trans('Before this decision'),
    'after_decision' => trans('After this decision'),
    'saving' => trans('Saving the reviewed transfer decision…'),
    'changed' => trans('The transfer award or review changed. Revise the decision using its current record.'),
    'uncertain' => trans('The result is uncertain. Retry the original confirmation before changing this decision.'),
    'retry' => trans('Retry original confirmation'),
    'denied' => trans('This transfer record is no longer available to you. Private review details have been cleared.'),
    'loading' => trans('Refreshing the current transfer award…'),
    'refresh_failed' => trans(
        'The current award could not be loaded. Your reviewed entries are preserved; try revising again.'
    ),
    'find' => trans('Find an original transfer correction'),
    'original' => trans('Original transfer correction'),
    'recorded' => trans('Recorded'),
    'prior_help' => trans('This correction may have been superseded. See Current award for the latest values.'),
    'compare' => trans('Compare with the current transfer award'),
    'compare_title' => trans('Latest transfer award facts'),
    'compare_failed' => trans('The current transfer award could not be loaded. Try the comparison again.'),
    'award_status' => trans('Award status'),
    'current_awarded' => trans('Awarded'),
    'amend' => trans('Credits or grade corrected'),
    'void' => trans('Award voided'),
    'reinstate' => trans('Award reinstated'),
    'credits' => trans('Credits'),
    'grade' => trans('Grade'),
    'course_accepted' => trans('Course publication accepted'),
    'course_replaced' => trans('Receiving course replaced'),
    'publication' => trans('Course publication'),
    'dates_recorded' => trans('Source dates corrected'),
    'posting_term_changed' => trans('Posting term corrected'),
    'term' => trans('Posting term'),
    'start' => trans('Source period start'),
    'completed' => trans('External completion date'),
    'unknown' => trans('Unknown'),
    'missing' => trans('This correction could not be verified. Check the reference or try again.'),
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
