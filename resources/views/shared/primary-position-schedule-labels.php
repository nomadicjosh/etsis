<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Scheduled primary-position change'),
    'help' => trans(
        'The current designation stays in place until the chosen institution calendar date. '
        . 'A scheduled change does not alter pay, access rights or earlier time approvals.'
    ),
    'schedule' => trans('Schedule this change for a future date'),
    'date' => trans('Effective date for the scheduled change'),
    'pending' => trans('Pending future change'),
    'ready' => trans('The retained appointment is valid for the planned date.'),
    'changed' => trans('The planned appointment changed or no longer covers that date. HR review is required.'),
    'cancel' => trans('Cancel scheduled change'),
    'cancel_help' => trans('Cancellation keeps the current designation and preserves the earlier scheduling decision.'),
    'refresh' => trans('Refresh primary position'),
    'cancel_review' => trans('Review cancellation of the scheduled change'),
    'cancel_confirm' => trans('Confirm cancellation of the scheduled change'),
    'review' => trans('Review scheduled primary change'),
    'confirm' => trans('Confirm scheduled primary change'),
    'current' => trans('Current designation'),
    'previous' => trans('Earlier pending change'),
    'proposed' => trans('Proposed future designation'),
    'clear' => trans('The primary designation will be explicitly cleared.'),
    'retained' => trans('The pending future change remains in place when you change the current designation.'),
    'saved' => trans('The scheduled primary-position decision was recorded.'),
    'retry' => trans('Retry the same scheduled confirmation'),
    'uncertain' => trans(
        'The result could not be confirmed. Retry the same confirmation to retrieve its original receipt.'
    ),
    'stale' => trans('This review is no longer current. Refresh the designation, then review the change again.'),
    'draft_changed' => trans('The draft changed while reviewing. Review the current details again.'),
    'history_scheduled' => trans('Future change scheduled'),
    'history_cancelled' => trans('Future change cancelled'),
];
