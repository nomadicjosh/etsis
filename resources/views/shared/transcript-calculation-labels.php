<?php

use function Codefy\Framework\Helpers\trans;

return [
    'pursuit' => require __DIR__ . '/transcript-pursuit-labels.php',
    'title' => trans('Transcript calculation policies'),
    'intro' => trans(
        'Publish explicit institutional calculation profiles. '
            . 'A publication does not change academic records or earlier documents.'
    ),
    'setup_notice' => trans(
        'New transcript reviews and printable unofficial copies can explicitly select a published profile. '
        . 'Earlier documents retain their original calculation choices.'
    ),
    'version' => trans('Published policy version'),
    'profile' => trans('Calculation profile'),
    'add' => trans('Add calculation profile'),
    'remove' => trans('Remove this profile'),
    'code' => trans('Profile code'),
    'label' => trans('Profile name'),
    'active' => trans('Available for new transcript reviews'),
    'levels' => trans('Allowed transcript-program academic levels'),
    'all_levels' => trans('Every transcript-program academic level'),
    'inactive' => trans('Unavailable for new reviews'),
    'remove_level' => trans('Remove this level'),
    'levels_limit' => trans('Narrow the search to load more academic levels.'),
    'rejected' => trans('Review the current rules and published version before trying again.'),
    'reloaded' => trans('Published version reloaded. Your draft is preserved; review the complete proposal again.'),
    'levels_help' => trans(
        'No selected levels allows every transcript-program level. '
            . 'This controls profile availability; it does not filter coursework.'
    ),
    'level_search' => trans('Search academic levels'),
    'find' => trans('Find levels'),
    'more' => trans('Load more levels'),
    'unknown_level' => trans('Unavailable academic-level reference'),
    'level_reference' => trans('Academic-level reference'),
    'level_selected' => trans('Selected academic levels'),
    'empty' => trans('No calculation profiles have been published.'),
    'credit' => trans('Earned credit for repeated courses'),
    'credit_all' => trans('All eligible earned awards'),
    'credit_highest' => trans('Highest earned credit per course'),
    'gpa' => trans('GPA for repeated courses'),
    'gpa_all' => trans('All eligible attempts'),
    'gpa_highest' => trans('Highest grade per course'),
    'gpa_latest' => trans('Latest eligible attempt per course'),
    'transfer' => trans('Transfer work in GPA'),
    'transfer_exclude' => trans('Exclude transfer work from GPA'),
    'transfer_include' => trans('Include eligible transfer work in GPA'),
    'order' => trans('Ordering for latest attempts'),
    'order_period' => trans('Retained academic period'),
    'order_completion' => trans('Actual completion date'),
    'reason' => trans('Reason for this publication'),
    'review' => trans('Review calculation publication'),
    'before' => trans('Current published profiles'),
    'after' => trans('Proposed complete profiles'),
    'consent' => trans('I reviewed the complete proposed policy and its changes.'),
    'confirm' => trans('Publish calculation policy'),
    'published' => trans('Calculation policy recorded. Review the current published version.'),
    'reload' => trans('Reload published version and keep draft'),
    'changed' => trans(
        'The published policy changed. Reload its version, keep your draft and review the complete proposal again.'
    ),
    'uncertain' => trans('The publication result is uncertain. Retry the unchanged original confirmation.'),
    'retry' => trans('Retry original publication'),
    'denied' => trans('Policy setup is no longer available. Private review details have been cleared.'),
    'maximum' => trans('At most twenty calculation profiles can be published together.'),
    'loading' => trans('Loading calculation-policy setup…'),
    'retry_read' => trans('Retry calculation-policy read'),
    'read_failed' => trans('Calculation-policy setup could not be read. Retry this request.'),
    'retry_review' => trans('Retry calculation publication review'),
    'review_failed' => trans(
        'The calculation publication review could not be read. Retry the same proposal or revise it.'
    ),
    'pending' => trans('Resolve the original calculation publication before changing or leaving this workflow.'),
    'show_receipt' => trans('Show original calculation publication receipt'),
    'current_failed' => trans('The calculation publication was recorded. Read the current policy separately.'),
    'original' => trans(
        'Publication {version} confirms the original proposal. The current policy may include later publications.'
    ),
    'read_current' => trans('Read current calculation policy'),
    'replace' => trans('Replace draft with current publication'),
    'identity_status' => trans('New calculation profile'),
    'retry_id' => trans('Retry adding calculation profile'),
    'id_failed' => trans('The calculation profile could not be added. Retry this request.'),
    'retry_levels' => trans('Retry academic-level lookup'),
    'levels_loading' => trans('Loading academic-level choices…'),
    'levels_failed' => trans('Academic-level choices could not be read. Retry the same lookup or find another level.'),
    'page_limit' => trans('The academic-level page limit was reached. Start a narrower search.'),
    'level_maximum' => trans('Select at most twenty available academic levels per calculation profile.'),
    'invalid_profiles' => trans(
        'Use at most twenty distinct transcript calculation profiles with complete, supported choices.'
    ),
    'reason_required' => trans('Enter a reason for this calculation publication.'),
    'reference' => trans('Original publication reference'),
    'find_receipt' => trans('Find a saved calculation publication'),
    'check_receipt' => trans('Check saved calculation publication'),
    'receipt_unconfirmed' => trans(
        'The saved calculation publication could not be verified. Check the reference and try again.'
    ),
    'saved_publication' => trans('Saved calculation publication'),
    'original_profiles' => trans('Original publication {version}'),
    'current_profiles' => trans('Current publication {version}'),
    'back_draft' => trans('Return to calculation policy setup'),
    'duplicate_code' => trans('Choose a distinct code for each calculation profile.'),
    'choose' => trans('Choose explicitly'),
    'posted' => trans('Posted-attempt summary'),
    'choose_profile' => trans('Transcript calculation profile'),
    'selection_help' => trans(
        'The selected profile applies to the academic coursework included in this copy. '
        . 'Changing it starts a fresh review. Recorded grades and quantities stay unchanged.'
    ),
    'applied' => trans('Applied calculation profile'),
    'earned' => trans('Earned credit under this profile'),
    'recorded_earned' => trans('Recorded earned credits'),
    'selected_gpa' => trans('GPA under this profile'),
    'recorded_help' => trans(
        'Recorded earned credits above sum the posted quantities. '
        . 'The profile total below applies the selected repeat rule without changing those records.'
    ),
    'issues' => trans('Calculation needs review'),
    'undetermined' => trans('Undetermined'),
    'uncertain_gpa' => trans(
        'GPA is undetermined. Review retained grading, repeat ties and attempt dates; '
        . 'no missing history has been inferred.'
    ),
    'credit_treatment' => trans('Credit treatment'),
    'gpa_treatment' => trans('GPA treatment'),
    'reasons' => [
        'included' => trans('Included'),
        'repeat_not_selected' => trans('Repeat not selected'),
        'equivalent_credit_alternative' => trans('Equivalent credit alternative; counted once'),
        'equivalent_gpa_alternative' => trans('Equivalent GPA alternative; counted once'),
        'no_earned_credit' => trans('No earned credit'),
        'audit_excluded' => trans('Audit; no earned credit or GPA'),
        'not_included' => trans('Not included'),
        'in_progress' => trans('In progress'),
        'grade_unknown' => trans('Grade evidence needs review'),
        'grading_policy_unknown' => trans('Grading history not recorded'),
        'grading_policy_differs' => trans('Grading policies differ'),
        'chronology_unknown' => trans('Required attempt dates are unknown'),
        'ordering_policy_unknown' => trans('Attempt ordering is not recorded'),
        'ambiguous_repeat' => trans('Tied attempts have different GPA quantities'),
        'arithmetic_limit' => trans('Calculation exceeds its supported quantity limit'),
        'transfer_excluded' => trans('Transfer excluded from GPA'),
        'grade_excludes_gpa' => trans('Grade excludes GPA'),
        'no_gpa_credits' => trans('No GPA credits'),
        'default_drop_marker' => trans('Withdrawal marker without a GPA grade'),
        'late_drop' => trans('Withdrawn'),
        'removed' => trans('Removed'),
        'voided' => trans('Voided'),
        'undetermined' => trans('Undetermined'),
    ],
];
