<?php

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Transcript calculation policies'),
    'intro' => trans(
        'Publish explicit institutional calculation profiles. '
            . 'A publication does not change academic records or earlier documents.'
    ),
    'setup_notice' => trans(
        'Calculation profiles are setup only. Transcript calculations still use the posted-attempt summary.'
    ),
    'version' => trans('Published policy version'),
    'profile' => trans('Calculation profile'),
    'add' => trans('Add calculation profile'),
    'remove' => trans('Remove this profile'),
    'code' => trans('Profile code'),
    'label' => trans('Profile name'),
    'active' => trans('Available for new transcript reviews'),
    'levels' => trans('Allowed primary-program academic levels'),
    'all_levels' => trans('Every primary-program academic level'),
    'inactive' => trans('Unavailable for new reviews'),
    'remove_level' => trans('Remove this level'),
    'levels_limit' => trans('Narrow the search to load more academic levels.'),
    'rejected' => trans('Review the current rules and published version before trying again.'),
    'reloaded' => trans('Published version reloaded. Your draft is preserved; review the complete proposal again.'),
    'levels_help' => trans(
        'No selected levels allows every primary-program level. '
            . 'This controls profile availability; it does not filter coursework.'
    ),
    'level_search' => trans('Search academic levels'),
    'find' => trans('Find levels'),
    'more' => trans('Load more levels'),
    'unknown_level' => trans('Unavailable academic-level reference'),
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
    'reference' => trans('Original publication reference'),
    'duplicate_code' => trans('Choose a distinct code for each calculation profile.'),
    'choose' => trans('Choose explicitly'),
    'posted' => trans('Posted-attempt summary'),
];
