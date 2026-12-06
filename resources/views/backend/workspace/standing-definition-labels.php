<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'library' => trans('Standing definitions'),
    'choose' => trans('Choose standing'),
    'context' => trans('Institution setup'),
    'find' => trans('Find a standing'),
    'search' => trans('Search'),
    'active' => trans('Active'),
    'retired' => trans('Retired'),
    'version' => trans('Definition version {version}'),
    'explain' => trans(
        'Definitions are labels chosen by your institution. They do not set GPA rules, registration holds '
        . 'or student activity. Earlier decisions retain their accepted labels.'
    ),
    'empty' => trans(
        "No standing definitions match. An authorized administrator can add your institution's definitions."
    ),
    'use' => trans('Use standing'),
    'edit' => trans('Edit definition'),
    'add' => trans('Add definition'),
    'policy' => trans('Standing proposal policy'),
    'previous' => trans('Previous definitions'),
    'more' => trans('More definitions'),
    'refresh_list' => trans('Refresh standing definitions'),
    'back' => trans('Back'),
    'edit_title' => trans('Edit standing definition'),
    'add_title' => trans('Add standing definition'),
    'code' => trans('Code'),
    'name' => trans('Name'),
    'available' => trans('Available for new decisions'),
    'retire_help' => trans(
        'Retire a definition instead of deleting it. Existing student standing keeps its original name and dates.'
    ),
    'save' => trans('Save definition'),
    'cancel' => trans('Cancel'),
    'revise' => trans('Keep editing definition'),
    'invalid' => trans(
        'Check the standing code and name, correct the draft and choose Keep editing definition before saving again.'
    ),
    'retry_read' => trans('Retry standing definition read'),
    'loading' => trans('Loading current standing definitions…'),
    'read_failed' => trans('Standing definitions could not be read. Retry this request or return to your draft.'),
    'changed' => trans('The standing definition changed. Compare current values before saving the draft again.'),
    'limit' => trans('The standing definition page limit was reached. Narrow the search or reopen definitions.'),
    'pending' => trans('Resolve the original standing definition save before changing or leaving this workflow.'),
    'compare' => trans('Compare current definition'),
    'draft' => trans('Your unsaved definition'),
    'use_version' => trans('Keep my draft with this current version'),
    'replace_draft' => trans('Replace my draft with current values'),
    'back_draft' => trans('Back to definition draft'),
    'accepted' => trans('Standing definition saved'),
    'original' => trans(
        'This receipt confirms the original save. Later edits may already exist. '
        . 'Read the current definition separately. Accepted student standing keeps its earlier labels and dates.'
    ),
    'current' => trans('Read current standing definition'),
    'edit_current' => trans('Edit current definition'),
    'return_list' => trans('Back to standing definitions'),
];
