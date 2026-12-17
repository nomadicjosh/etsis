<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'retry_read' => trans('Retry standing policy read'),
    'loading' => trans('Loading protected standing policy evidence…'),
    'read_failed' => trans('Standing policy evidence could not be loaded. Retry this query and page or return.'),
    'retry_review' => trans('Retry standing policy comparison'),
    'review_loading' => trans('Checking the proposed standing rules and source version…'),
    'review_failed' => trans('The standing policy comparison could not be read. Retry or return to your draft.'),
    'fresh' => trans('The standing proposal policy changed. Refresh its evidence and compare again.'),
    'pending' => trans('Resolve the original standing policy publication before changing or leaving this workflow.'),
    'current' => trans('Review current standing policy'),
    'find_receipt' => trans('Find a saved standing policy publication'),
    'check_receipt' => trans('Check saved standing policy publication'),
    'open_receipt' => trans('Open saved standing publication'),
    'receipt_title' => trans('Saved standing policy publication'),
    'reference' => trans('Standing policy publication reference'),
    'invalid_reference' => trans('Enter a valid standing policy publication reference.'),
    'missing_receipt' => trans('No saved standing policy publication matches this reference.'),
    'original_version' => trans('Original publication {version}'),
    'current_version' => trans('Current publication {version}'),
    'return_failed' => trans('The policy was published. Reopen the standing policy to read current evidence.'),
    'original' => trans(
        'Publication {version} confirms the original instruction. Later policies may already exist. '
        . 'Read current standing policy separately.'
    ),
    'effects' => trans(
        'This review expires after twenty minutes. Publishing rules does not change accepted standing periods, '
        . 'awards, grades, registrations or charges. Each student decision requires its own review.'
    ),
    'invalid' => trans(
        'Complete the standing definitions and increasing GPA floors, target identities and inclusive load bounds '
        . 'before reviewing these rules.'
    ),
    'page_limit' => trans('The standing policy page limit was reached. Narrow the search or reopen the policy.'),
];
