<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Import course history'),
    'setup' => trans('Course history import'),
    'help' => trans(
        'Bring past course grades and transfer credit over from another system for verified students. Imported rows '
        . 'stay unverified, and outside GPA, standing, degree progress, transcripts and prerequisites, until staff '
        . 'verify them. Imported coursework is never a registration: no seats, charges or Moodle enrollments. Each '
        . 'row needs a course in this catalog; use a general elective course for transfer work without an equivalent.'
    ),
    'target' => trans('Destination'),
    'target_help' => trans('Import past grades and transfer credit as separate files.'),
    'target_course_history' => trans('Past course grades'),
    'target_transfer_history' => trans('Transfer credit'),
    'source' => trans('Source name'),
    'source_help' => trans('Use the same source name as the student import from this system.'),
    'mode' => trans('Import mode'),
    'mode_add' => trans('Add new records'),
    'mode_update' => trans('Update records from this source'),
    'mode_help' => trans(
        'Update mode changes only unverified rows this source imported before. Verified rows are corrected from the '
        . 'student\'s academic record instead.'
    ),
    'file' => trans('CSV file'),
    'delimiter' => trans('Columns separated by'),
    'comma' => trans('Comma'),
    'semicolon' => trans('Semicolon'),
    'tab' => trans('Tab'),
    'reason' => trans('Reason for this import'),
    'verify_all' => trans('Verify these records as they\'re imported'),
    'verify_all_help' => trans(
        'Use this when you have checked the source. Rows that pass every check are verified when the import runs, '
        . 'with your name and the import reason. Rows held for a possible problem stay unverified for review.'
    ),
    'inspect' => trans('Read columns'),
    'large' => trans('Choose a UTF-8 CSV up to 2 MB.'),
    'map' => trans('Match course history fields'),
    'choose' => trans('Choose a column'),
    'not_in_file' => trans('Not in this file'),
    'field_external_id' => trans('Source row ID'),
    'field_student_source_id' => trans('Student source ID'),
    'field_institutional_id' => trans('Institutional ID'),
    'field_program_code' => trans('Program code (optional)'),
    'field_term_code' => trans('Term code'),
    'field_course_code' => trans('Course code'),
    'field_credits' => trans('Credits attempted'),
    'field_credits_earned' => trans('Credits earned (optional, checked)'),
    'field_grade' => trans('Grade'),
    'field_section_code' => trans('Section code (optional, not imported)'),
    'field_institution_name' => trans('Institution'),
    'field_institution_code' => trans('Institution code (optional)'),
    'field_external_course_code' => trans('Course at the institution'),
    'field_external_course_title' => trans('Course title at the institution (optional)'),
    'field_recorded_grade' => trans('Grade at the institution (optional)'),
    'field_completed_on' => trans('Completion date (optional)'),
    'review' => trans('Review course history'),
    'plan' => trans('Course history import review'),
    'record' => trans('Row'),
    'student_term_course' => trans('Student, term and course'),
    'grade_credits' => trans('Grade and credits'),
    'review_column' => trans('Review'),
    'actions' => trans('Actions'),
    'missing' => trans('Missing'),
    'count' => trans('Showing {from}–{to} of {total} rows.'),
    'pages' => trans('Course history pages'),
    'previous' => trans('Previous'),
    'next' => trans('Next'),
    'action_create' => trans('Import'),
    'action_hold' => trans('Import, held for review'),
    'action_update' => trans('Update'),
    'action_skip' => trans('No changes'),
    'action_omitted' => trans('Left out'),
    'action_conflict' => trans('Conflict'),
    'action_invalid' => trans('Correct in the file'),
    'leave_out' => trans('Leave out'),
    'include' => trans('Include'),
    'server' => trans(
        'Imports run on the server. You can close this browser after queuing. A private notification appears '
        . 'when processing finishes.'
    ),
    'server_verify' => trans(
        'Imports run on the server. Rows that passed every check are verified as they are imported; held rows stay '
        . 'unverified.'
    ),
    'resolve' => trans('Resolve or leave out the highlighted rows, then review again.'),
    'queue' => trans('Queue course history import'),
    'check_queue' => trans('Check saved import'),
    'queue_unverified' => trans(
        'The reviewed import could not be verified as queued. You can retry the original confirmation.'
    ),
    'queued_help' => trans('Your import is queued on the server. Check Import activity for progress.'),
    'review_title' => trans('Imported course history'),
    'review_help' => trans(
        'Imported from another system. Verify each student\'s rows against the source before they count. '
        . 'Verification and rejection are recorded with your reason; rejected rows are kept.'
    ),
    'loading' => trans('Loading imported course history…'),
    'review_failed' => trans('Imported course history could not be loaded. Try again.'),
    'review_denied' => trans('Imported course history is unavailable for this account.'),
    'review_empty' => trans('There are no imported rows in this list.'),
    'state_filter' => trans('Show'),
    'state_unverified' => trans('Unverified'),
    'state_verified' => trans('Verified'),
    'state_rejected' => trans('Rejected'),
    'kind_course' => trans('Imported grade'),
    'kind_transfer' => trans('Imported transfer credit'),
    'name' => trans('Student'),
    'source_row' => trans('Imported from'),
    'term_course' => trans('Term and course'),
    'open_student' => trans('Review student'),
    'reject' => trans('Reject'),
    'correct' => trans('Correct'),
    'reject_reason' => trans('Reason for rejecting'),
    'confirm_reject' => trans('Confirm rejection'),
    'rejected_notice' => trans('The row was rejected and kept.'),
    'this_import' => trans('Show this import'),
    'all_imports' => trans('Show all imports'),
    'job_filter' => trans('Showing one import. Students with unverified rows: {count}.'),
    'bulk_heading' => trans('Verify the rows of {count} students from this import'),
    'bulk_help' => trans(
        'Verifies every unverified row of up to 100 students of this import at once. If the import changes before '
        . 'you confirm, nothing is verified.'
    ),
    'bulk_verify' => trans('Verify these students\' rows'),
    'bulk_notice' => trans('The rows of {count} students were verified.'),
    'student_title' => trans('Imported coursework for one student'),
    'student_help' => trans('Compare these rows with the source transcript before verifying them.'),
    'rows_pending' => trans('Unverified rows'),
    'gpa_before' => trans('Institutional GPA now'),
    'gpa_after' => trans('Estimated GPA after verifying'),
    'gpa_estimate' => trans(
        'An estimate from institutional grades only, before repeat rules. The transcript applies the grading policy.'
    ),
    'none' => trans('None'),
    'term' => trans('Term'),
    'course' => trans('Course'),
    'grade' => trans('Grade'),
    'attempted' => trans('Credits attempted'),
    'earned' => trans('Credits earned'),
    'student_verify_heading' => trans('Verify {count} rows for this student'),
    'verify_reason' => trans('Reason for verifying'),
    'confirm_verify' => trans('Confirm verification'),
    'verified_notice' => trans('{count} rows were verified.'),
    'correct_title' => trans('Correct imported coursework'),
    'correct_help' => trans(
        'Correcting {course} keeps the original imported fact ({grade}, {credits} credits) in the history.'
    ),
    'correct_reason' => trans('Reason for the correction'),
    'confirm_correct' => trans('Confirm correction'),
    'corrected_notice' => trans('The imported coursework was corrected. The original is kept.'),
];
