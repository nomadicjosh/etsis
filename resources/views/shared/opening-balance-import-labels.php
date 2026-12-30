<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Import opening balances'),
    'setup' => trans('Opening balance import'),
    'help' => trans(
        'Bring each verified student\'s balance over from another system as one balance brought forward per term. '
        . 'Imported balances stay off student accounts, statements and reports until finance staff verify them. '
        . 'No past charges, payments or journals are recreated. Positive amounts are owed; negative amounts are '
        . 'credits.'
    ),
    'source' => trans('Source name'),
    'source_help' => trans('Use the same source name as the student import from this system.'),
    'mode' => trans('Import mode'),
    'mode_add' => trans('Add new records'),
    'mode_update' => trans('Update records from this source'),
    'mode_help' => trans(
        'Update mode changes only unverified balances this source imported before. A verified balance is changed '
        . 'on the student account by reversing or crediting it.'
    ),
    'currency' => trans('File currency'),
    'currency_help' => trans('One currency per file, such as USD. Every row must use it.'),
    'counterpart' => trans('Opening balance account code'),
    'counterpart_help' => trans(
        'Required when this currency has active accounting: the asset or equity account that receives the other '
        . 'side of each balance, such as opening balance equity. Leave blank when accounting is not set up yet.'
    ),
    'control_totals' => trans('Control totals'),
    'control_help' => trans(
        'Enter the totals from the closing worksheet of the older system. The import stops unless both totals match '
        . 'the file exactly.'
    ),
    'total_owed' => trans('Total owed'),
    'total_owed_help' => trans('The sum of all positive balances, without thousands separators, such as 1309.75.'),
    'total_credit' => trans('Total credit'),
    'total_credit_help' => trans('The sum of all credit balances as a positive amount, such as 250.00.'),
    'worksheet' => trans('Worksheet reference'),
    'worksheet_help' => trans('The closing report or worksheet these totals come from.'),
    'file' => trans('CSV file'),
    'delimiter' => trans('Columns separated by'),
    'comma' => trans('Comma'),
    'semicolon' => trans('Semicolon'),
    'tab' => trans('Tab'),
    'reason' => trans('Reason for this import'),
    'verify_all' => trans('Verify these balances as they\'re imported'),
    'verify_all_help' => trans(
        'Each balance that passes review is posted to the student account as it is imported, with you recorded as '
        . 'the verifier. Balances held for review stay unverified.'
    ),
    'inspect' => trans('Read columns'),
    'large' => trans('Choose a UTF-8 CSV up to 2 MB.'),
    'map' => trans('Match opening balance fields'),
    'choose' => trans('Choose a column'),
    'not_in_file' => trans('Not in this file'),
    'field_external_id' => trans('Source row ID'),
    'field_student_source_id' => trans('Student source ID'),
    'field_institutional_id' => trans('Institutional ID'),
    'field_term_code' => trans('Term code'),
    'field_currency' => trans('Currency'),
    'field_amount' => trans('Balance'),
    'field_as_of' => trans('Balance as of'),
    'field_memo' => trans('Memo'),
    'review' => trans('Review opening balances'),
    'plan' => trans('Opening balance import review'),
    'record' => trans('Row'),
    'student_term' => trans('Student and term'),
    'amount' => trans('Balance'),
    'review_column' => trans('Review'),
    'actions' => trans('Actions'),
    'missing' => trans('Missing'),
    'count' => trans('Showing {from}–{to} of {total} rows.'),
    'pages' => trans('Opening balance pages'),
    'previous' => trans('Previous'),
    'next' => trans('Next'),
    'action_create' => trans('Import'),
    'action_hold' => trans('Import, held for review'),
    'action_update' => trans('Update'),
    'action_skip' => trans('No changes'),
    'action_omitted' => trans('Left out'),
    'action_conflict' => trans('Conflict'),
    'action_invalid' => trans('Correct in the file'),
    'file_owed' => trans('Owed in this file'),
    'file_credit' => trans('Credit in this file'),
    'totals_mismatch' => trans(
        'The file totals do not match the worksheet totals. Correct the file or the totals, then review again.'
    ),
    'leave_out' => trans('Leave out'),
    'include' => trans('Include'),
    'server' => trans(
        'Imports run on the server. You can close this browser after queuing. Imported balances stay unverified '
        . 'until finance staff verify them.'
    ),
    'server_verify' => trans(
        'Imports run on the server. Balances that pass review are posted as brought forward as they are imported.'
    ),
    'resolve' => trans('Correct or leave out the rows with problems, then review again.'),
    'queue' => trans('Queue opening balance import'),
    'check_queue' => trans('Check saved import'),
    'queue_unverified' => trans(
        'The reviewed import could not be verified as queued. You can retry the original confirmation.'
    ),
    'queued_help' => trans('Your import is queued on the server. Check Import activity for progress.'),
    'review_title' => trans('Imported opening balances'),
    'review_help' => trans(
        'Verify each student\'s imported balances to post them as balances brought forward, or reject a row to keep '
        . 'it off the account. Rejected rows are kept.'
    ),
    'loading' => trans('Loading imported opening balances…'),
    'review_failed' => trans('Imported opening balances could not be loaded. Try again.'),
    'review_denied' => trans('Imported opening balances are unavailable for this account.'),
    'review_empty' => trans('There are no imported balances in this list.'),
    'state_filter' => trans('Show'),
    'state_unverified' => trans('Unverified'),
    'state_verified' => trans('Verified'),
    'state_rejected' => trans('Rejected'),
    'name' => trans('Student'),
    'source_row' => trans('Imported from'),
    'term_as_of' => trans('Term and as-of date'),
    'open_student' => trans('Review student'),
    'reject' => trans('Reject'),
    'reject_reason' => trans('Reason for rejecting'),
    'confirm_reject' => trans('Confirm rejection'),
    'rejected_notice' => trans('The balance was rejected and kept.'),
    'this_import' => trans('Show this import'),
    'all_imports' => trans('Show all imports'),
    'job_filter' => trans('Showing one import. Students with unverified balances: {count}.'),
    'bulk_heading' => trans('Verify the balances of {count} students from this import'),
    'bulk_help' => trans(
        'Each balance is posted to its student account as one balance brought forward, dated today, with you '
        . 'recorded as the verifier.'
    ),
    'bulk_verify' => trans('Verify these students\' balances'),
    'bulk_notice' => trans('The balances of {count} students were verified.'),
    'student_title' => trans('Imported opening balances for one student'),
    'student_help' => trans('Compare the imported balances with the student\'s current accounts before verifying.'),
    'current_balances' => trans('Current account balances'),
    'no_accounts' => trans('This student has no accounts yet.'),
    'term' => trans('Term'),
    'as_of' => trans('As of'),
    'memo' => trans('Memo'),
    'balance' => trans('Balance'),
    'student_verify_heading' => trans('Verify {count} imported balances'),
    'verify_posts' => trans(
        'Each non-zero balance is posted as one balance brought forward, dated today. Zero balances are recorded '
        . 'with nothing posted.'
    ),
    'verify_reason' => trans('Reason for verifying'),
    'confirm_verify' => trans('Confirm verification'),
    'verified_notice' => trans('{count} balances were verified.'),
];
