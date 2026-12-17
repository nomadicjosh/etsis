<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    'title' => trans_html('Your program pursuits'),
    'progress_checkins' => trans_html('Review check-ins for this program'),
    'progress_appointments' => trans_html('Review appointments for this program'),
    'return_progress' => trans_html('Return to degree progress'),
    'intro' => trans_html(
        'Choose a program to review its retained requirements. '
        . 'A progress review does not certify graduation eligibility.'
    ),
    'no_student' => trans_html('Your academic journey is taking shape.'),
    'no_student_help' => trans_html(
        'Degree progress becomes available once you have a student record and a program pursuit.'
    ),
    'empty' => trans_html('No program pursuit is available. Contact the registrar to confirm your program setup.'),
    'loading' => trans_html('Loading your program pursuits…'),
    'refresh' => trans_html('Refresh program pursuits'),
    'retry_list' => trans_html('Retry program pursuit read'),
    'previous' => trans_html('Previous program pursuits'),
    'more' => trans_html('More program pursuits'),
    'return_more' => trans_html(
        'The original pursuit is not on this page. Use More program pursuits to continue looking.',
    ),
    'return_missing' => trans_html('The original pursuit is not listed in Degree progress.'),
    'active' => trans_html('Active pursuit'),
    'closed' => trans_html('Closed pursuit'),
    'term' => trans_html('Entry term'),
    'catalog_unknown' => trans_html('Catalog year not available'),
    'review' => trans_html('Review progress · {program} · {term}'),
    'records' => trans_html('Recorded reviews · {program} · {term}'),
    'list_failed' => trans_html('Your program pursuits could not be read. Retry this read or refresh the list.'),
    'selected' => trans_html('Selected program pursuit'),
    'back' => trans_html('Back to program pursuits'),
    'refresh_review' => trans_html('Refresh program review'),
    'degree' => trans_html('Degree progress'),
    'advisors' => trans_html('Academic advisors'),
    'standing' => trans_html('Academic standing'),
    'reviewing' => trans_html('Reviewing your recorded work…'),
    'advisors_loading' => trans_html('Loading your recorded advisors…'),
    'standing_loading' => trans_html('Loading your recorded academic standing…'),
    'retry_progress' => trans_html('Retry degree progress'),
    'retry_advisors' => trans_html('Retry advisor information'),
    'retry_standing' => trans_html('Retry academic standing'),
    'progress_failed' => trans_html(
        'This degree review is unavailable. Retry degree progress or contact the registrar.'
    ),
    'advisors_failed' => trans_html('Advisor information is unavailable. Retry this read or contact the registrar.'),
    'standing_failed' => trans_html('Standing information is unavailable. Retry this read or contact the registrar.'),
    'view_loading' => trans_html('Loading the selected program record…'),
    'view_failed' => trans_html('The selected program record could not be read. Retry this view when ready.'),
    'retry_view' => trans_html('Retry selected program view'),
    'denied' => trans_html(
        'Current program access is unavailable. Your pursuit choices and selected private details have been cleared. '
        . 'Refresh program pursuits to check your current access.'
    ),
    'load_failed' => trans_html('Enrollment load is unavailable. Reopen this program review to try again.'),
];
