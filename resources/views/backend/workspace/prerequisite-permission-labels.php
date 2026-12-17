<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'receipt_reference' => trans('Prerequisite decision reference'),
    'receipt_check' => trans('Check saved prerequisite decision'),
    'receipt_find' => trans('Find a saved prerequisite decision'),
    'receipt_title' => trans('Original prerequisite decision'),
    'receipt_help' => trans(
        'This receipt preserves the original decision. It does not establish current permission to register.'
    ),
    'receipt_current' => trans('Read current prerequisite exception'),
    'receipt_compare' => trans('Compare current prerequisite exception'),
    'receipt_current_title' => trans('Current prerequisite exception'),
    'receipt_unknown' => trans('No saved prerequisite decision matches that reference.'),
    'receipt_failed' => trans('The saved prerequisite decision could not be checked. Try checking again.'),
    'title' => trans('Prerequisite exceptions'),
    'single' => trans('Prerequisite exception'),
    'eyebrow' => trans('REGISTRAR'),
    'intro' => trans(
        'Approve registration despite a prerequisite gap for this program pursuit and one section. '
        . 'Holds, seats, timetable rules and co-requisites still apply. No grades or credits are awarded.'
    ),
    'scope' => trans(
        'This exception applies only to this pursuit, section and published course definition. '
        . 'A later revocation does not remove an already accepted registration.'
    ),
    'search_label' => trans('Find a section, course or term'),
    'search' => trans('Search sections'),
    'empty' => trans('No sections match.'),
    'previous' => trans('Previous sections'),
    'more' => trans('More sections'),
    'none' => trans('No prerequisite exception'),
    'approved' => trans('Approved until {expiry}'),
    'inactive_approval' => trans(
        'The recorded approval no longer applies to registration. It lists an expiry of {expiry}.'
    ),
    'expiry' => trans('Expires at'),
    'reason' => trans('Reason'),
    'date_help' => trans(
        'Time is shown in your browser\'s time zone: {zone}. '
        . 'Choose a future time no later than the end of the section\'s term.'
    ),
    'invalid_expiry' => trans('Choose a valid expiry date and time in your browser\'s time zone.'),
    'approve' => trans('Review approval'),
    'renew' => trans('Review renewal'),
    'revoke' => trans('Review revocation'),
    'confirm' => trans('Confirm exception'),
    'before' => trans('Before'),
    'after' => trans('After'),
    'review_title' => trans('Review exception'),
    'review_help' => trans(
        'Only the prerequisite requirement is excepted. Every other registration check still applies.'
    ),
    'back_edit' => trans('Back to edit'),
    'readonly' => trans('Exceptions can be changed only for the current primary active program pursuit.'),
    'history' => trans('History'),
    'change' => trans('Change section'),
    'history_title' => trans('Exception history'),
    'history_empty' => trans('No exception decisions recorded.'),
    'back' => trans('Back to exception'),
    'previous_history' => trans('Previous decisions'),
    'more_history' => trans('More decisions'),
    'loading' => trans('Loading prerequisite exception details…'),
    'retry' => trans('Retry exception read'),
    'read_failed' => trans('Exception details could not be read. Your unfinished reason and expiry have been kept.'),
    'refresh' => trans('Refresh exception source'),
    'fresh' => trans(
        'Refresh the current exception source before reviewing again. Your unfinished draft has been kept.'
    ),
    'refreshed' => trans(
        'Current exception source refreshed. Check your unfinished reason and expiry before a new review.'
    ),
    'limit' => trans('Narrow the section search or return to the first history page to continue.'),
    'accepted_approval' => trans('Original decision acknowledged: approval saved at version {version}.'),
    'accepted_revocation' => trans('Original decision acknowledged: revocation saved at version {version}.'),
    'current' => trans('Current exception'),
    'history_version' => trans('Decision version {version}'),
];
