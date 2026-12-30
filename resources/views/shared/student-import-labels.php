<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Import students'),
    'setup' => trans('Student history import'),
    'help' => trans(
        'Bring students over from another system. Each row creates an imported record that stays unverified, '
        . 'and outside registration, load, standing, degree progress, census, 1098-T and reporting, until staff '
        . 'verify it. New people get a linked account awaiting private password setup. An existing email is a '
        . 'conflict until you link that person or leave the row out; people are never merged automatically.'
    ),
    'source' => trans('Source name'),
    'source_help' => trans('Use the same source name every time you import from this system. Names use lowercase.'),
    'mode' => trans('Import mode'),
    'mode_add' => trans('Add new records'),
    'mode_update' => trans('Update records from this source'),
    'mode_help' => trans(
        'Update mode changes only unverified records this source imported before. Other rows are listed and '
        . 'left out. Email and institutional ID changes are conflicts.'
    ),
    'file' => trans('CSV file'),
    'delimiter' => trans('Columns separated by'),
    'comma' => trans('Comma'),
    'semicolon' => trans('Semicolon'),
    'tab' => trans('Tab'),
    'reason' => trans('Reason for this import'),
    'verify_all' => trans('Verify these records as they\'re imported'),
    'verify_all_help' => trans(
        'Use this when you have checked the source. Records that pass every check become students when the import '
        . 'runs, with your name and the import reason. Records with a problem stay unverified for review. New '
        . 'records only; update mode never verifies.'
    ),
    'sample' => trans('Sample students CSV'),
    'inspect' => trans('Read columns'),
    'large' => trans('Choose a UTF-8 CSV up to 2 MB.'),
    'map' => trans('Match student fields'),
    'choose' => trans('Choose a column'),
    'not_in_file' => trans('Not in this file'),
    'field_external_id' => trans('Source ID'),
    'field_given_name' => trans('Given name'),
    'field_family_name' => trans('Family name'),
    'field_email' => trans('Email'),
    'field_program_code' => trans('Program code'),
    'field_start_term_code' => trans('Start term code'),
    'field_institutional_id' => trans('Institutional ID (optional)'),
    'field_status' => trans('Status (optional)'),
    'field_end_term_code' => trans('End term code (optional)'),
    'field_name' => trans('Name'),
    'fact_program_id' => trans('Program'),
    'fact_start_term_id' => trans('Start term'),
    'fact_status' => trans('Status'),
    'fact_end_term_id' => trans('End term'),
    'review' => trans('Review students'),
    'plan' => trans('Student import review'),
    'record' => trans('Row'),
    'name' => trans('Name'),
    'program_term' => trans('Program, start term and status'),
    'review_column' => trans('Review'),
    'actions' => trans('Actions'),
    'missing' => trans('Missing'),
    'count' => trans('Showing {from}–{to} of {total} rows.'),
    'pages' => trans('Student import pages'),
    'previous' => trans('Previous'),
    'next' => trans('Next'),
    'action_create' => trans('New person and record'),
    'action_link' => trans('Link existing person'),
    'action_update' => trans('Update'),
    'action_skip' => trans('No changes'),
    'action_omitted' => trans('Left out'),
    'action_conflict' => trans('Conflict'),
    'action_invalid' => trans('Correct in the file'),
    'existing_person' => trans('Existing person: {name} · {id}'),
    'changes' => trans('Changes from the source:'),
    'change_line' => trans('{field}: {before} → {after}'),
    'not_specified' => trans('Not specified'),
    'link' => trans('Link this person'),
    'undo_link' => trans('Undo link'),
    'leave_out' => trans('Leave out'),
    'include' => trans('Include'),
    'status_active' => trans('Active'),
    'status_inactive' => trans('Inactive'),
    'status_withdrawn' => trans('Withdrawn'),
    'status_graduated' => trans('Graduated'),
    'server' => trans(
        'Imports run on the server. You can close this browser after queuing. A private notification appears '
        . 'when processing finishes.'
    ),
    'correct' => trans('Resolve or leave out the highlighted rows, then review again.'),
    'queue' => trans('Queue student import'),
    'check_queue' => trans('Check saved import'),
    'queue_unverified' => trans(
        'The reviewed import could not be verified as queued. You can retry the original confirmation.'
    ),
    'queued_help' => trans('Your import is queued on the server. Check Import activity for progress.'),
    'review_title' => trans('Imported students'),
    'review_help' => trans(
        'Verify each imported record against the source system before it becomes a student. Verification '
        . 'and rejection are recorded with your reason; rejected records are kept.'
    ),
    'loading' => trans('Loading imported students…'),
    'review_failed' => trans('Imported students could not be loaded. Try again.'),
    'review_denied' => trans('Imported students are unavailable for this account.'),
    'review_empty' => trans('There are no imported records in this list.'),
    'state_filter' => trans('Show'),
    'state_unverified' => trans('Unverified'),
    'state_verified' => trans('Verified'),
    'state_rejected' => trans('Rejected'),
    'terms' => trans('Start and end terms'),
    'restricted' => trans('Directory restricted'),
    'verify' => trans('Verify'),
    'reject' => trans('Reject'),
    'verify_reason' => trans('Reason for verifying'),
    'reject_reason' => trans('Reason for rejecting'),
    'confirm_verify' => trans('Confirm verification'),
    'confirm_reject' => trans('Confirm rejection'),
    'verified_notice' => trans('The record was verified and the student created.'),
    'rejected_notice' => trans('The record was rejected and kept.'),
    'this_import' => trans('Show this import'),
    'all_imports' => trans('Show all imports'),
    'job_filter' => trans('Showing one import. Unverified records in it: {count}.'),
    'bulk_heading' => trans('Verify {count} records from this import'),
    'bulk_help' => trans(
        'Verifies up to 100 unverified records of this import at once. If the import changes before you '
        . 'confirm, nothing is verified.'
    ),
    'bulk_verify' => trans('Verify these records'),
    'bulk_notice' => trans('{count} records were verified.'),
];
