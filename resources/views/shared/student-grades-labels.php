<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    'title' => trans_html('Grades and coursework'),
    'no_student' => trans_html('Your academic story starts here.'),
    'no_student_help' => trans_html('Grades and academic status will appear after you have a student record.'),
    'refresh' => trans_html('Refresh grades and coursework'),
    'context_loading' => trans_html('Loading your current grade and coursework access…'),
    'context_failed' => trans_html('Your grade access could not be refreshed. Retry the current overview.'),
    'retry_context' => trans_html('Retry grade overview'),
    'active' => trans_html('Active'),
    'inactive' => trans_html('Inactive'),
    'entry_term' => trans_html('Entry term'),
    'gpa_help' => trans_html('GPA depends on your program’s retained grading, repeat and transfer policies. '),
    'progress' => trans_html('Review degree progress'),
    'restrictions' => trans_html(
        'Your record has current restrictions. Contact the relevant campus office before registration.'
    ),
    'no_restrictions' => trans_html('No current restrictions are listed on your record.'),
    'record_loading' => trans_html('Loading your unofficial academic record…'),
    'record_failed' => trans_html('Your academic record could not be read. Retry this record when ready.'),
    'retry_record' => trans_html('Retry academic record'),
    'record_term' => trans_html('Term'),
    'current_term_label' => trans_html('Current label'),
    'record_row' => trans_html('Record row {number}'),
    'record_details' => trans_html('View current grade details'),
    'record_title' => trans_html('Your unofficial academic record'),
    'record_empty' => trans_html('No academic work is recorded yet.'),
    'record_return_missing' => trans_html('That academic attempt is not listed in your current record.'),
    'course' => trans_html('Course'),
    'course_title' => trans_html('Title'),
    'attempted' => trans_html('Attempted credits'),
    'earned_credits' => trans_html('Earned credits'),
    'grade' => trans_html('Grade'),
    'no_mark' => trans_html('No mark recorded'),
    'not_graded' => trans_html('Not yet graded'),
    'unknown' => trans_html('Not recorded'),
    'older_choices' => trans_html('Older coursework'),
    'newer_choices' => trans_html('Newer coursework'),
    'latest_choices' => trans_html('Return to latest coursework'),
    'loading_choices' => trans_html('Loading coursework…'),
    'choices_page' => trans_html('Coursework, page {page}.'),
    'empty_choices' => trans_html('No coursework remains on this page. Refresh grades and coursework.'),
    'changed_choices' => trans_html('Your registrations changed. Refresh grades and coursework before continuing.'),
    'failed_choices' => trans_html('Could not load coursework. Try the same page again.'),
    'coursework' => trans_html('A closer look at your coursework'),
    'scores_back_timetable' => trans_html('Back to My timetable'),
    'scores_open_grades' => trans_html('Open Grades & academic status'),
    'scores_refresh_section' => trans_html('Refresh assignment scores'),
    'scores_section_denied' => trans_html('Assignment scores are unavailable for this enrollment.'),
    'scores_button' => trans_html('{course} · {section}: assignment scores'),
    'scores_title' => trans_html('{course} — assignment scores'),
    'scores_neutral' => trans_html('Assignment scores'),
    'scores_loading' => trans_html('Loading the selected course’s assignment scores…'),
    'scores_changed' => trans_html(
        'The registration may have changed. Return to your current courses to select an active enrollment.'
    ),
    'scores_failed' => trans_html('Assignment scores could not be read. Retry this course when ready.'),
    'retry_scores' => trans_html('Retry assignment scores'),
    'scores_empty' => trans_html('Nothing graded yet.'),
    'scores_empty_help' => trans_html('Assignment scores will appear when your instructor records them.'),
    'scores_table' => trans_html('Your assignment scores'),
    'assignment' => trans_html('Assignment'),
    'earned' => trans_html('Earned'),
    'possible' => trans_html('Possible'),
    'calculation' => trans_html('Calculation'),
    'bonus_only' => trans_html('Bonus only'),
    'denied' => trans_html(
        'Private grade and coursework details have been cleared because access or the current record could not be '
        . 'verified. Refresh grades and coursework to check your current access.'
    ),
];
