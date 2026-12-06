<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    'title' => trans_html('My advisees'),
    'intro' => trans_html(
        'Current dated assignments provide access to program and degree progress. '
        . 'Advisors with check-in permission can record follow-up. Academic changes belong with the registrar.'
    ),
    'student_help' => trans_html('Your academic advisors are shown with each program\'s degree progress.'),
    'student_link' => trans_html('My program and advisors'),
    'find' => trans_html('Find an advisee by name, ID or program'),
    'search' => trans_html('Search'),
    'refresh' => trans_html('Refresh advisees'),
    'retry_list' => trans_html('Retry advisee read'),
    'previous' => trans_html('Previous advisees'),
    'more' => trans_html('More advisees'),
    'pages' => trans_html('Advisee pages'),
    'limit' => trans_html('Narrow your search to review further advisees.'),
    'empty' => trans_html('No current advisees match this search.'),
    'loading' => trans_html('Loading current advisees…'),
    'list_failed' => trans_html('The advisee list could not be read. Retry this read or search again.'),
    'open' => trans_html('Program and degree progress'),
    'selected' => trans_html('Selected advisee'),
    'back' => trans_html('Back to advisees'),
    'refresh_review' => trans_html('Refresh advising review'),
    'degree' => trans_html('Degree progress'),
    'standing' => trans_html('Academic standing'),
    'reviewing' => trans_html('Reviewing recorded degree progress…'),
    'standing_loading' => trans_html('Loading recorded academic standing…'),
    'progress_failed' => trans_html(
        'This advising review is unavailable. Retry degree progress or contact the registrar.'
    ),
    'standing_failed' => trans_html('Standing information is unavailable. Retry standing or contact the registrar.'),
    'retry_progress' => trans_html('Retry degree progress'),
    'retry_standing' => trans_html('Retry academic standing'),
    'denied' => trans_html(
        'Current advising access is unavailable. The advisee list and selected private details have been cleared. '
        . 'Refresh advisees to check your current assignments.'
    ),
    'availability_loading' => trans_html('Checking your availability access…'),
    'availability_failed' => trans_html('Availability access could not be checked. Retry this read when ready.'),
    'retry_availability' => trans_html('Retry availability access'),
    'availability' => trans_html('My advising availability'),
    'mine' => trans_html('Manage my availability'),
    'load_failed' => trans_html('Enrollment load is unavailable. Reopen this advising review to try again.'),
];
