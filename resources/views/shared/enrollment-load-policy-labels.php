<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Enrollment load policy'),
    'setup' => trans('Institution setup'),
    'institution' => trans('Institution policy'),
    'institution_policy' => trans('Institution policy'),
    'programs' => trans('Program policies'),
    'programs_title' => trans('Program load policies'),
    'find_program' => trans('Find a program'),
    'search' => trans('Search'),
    'programs_empty' => trans('No programs match.'),
    'previous_programs' => trans('Previous programs'),
    'more_programs' => trans('More programs'),
    'loading' => trans('Loading protected load-policy evidence…'),
    'retry_read' => trans('Retry load-policy read'),
    'read_failed' => trans('Load-policy evidence could not be loaded. Retry this scope and page or return.'),
    'fresh' => trans('The load policy changed or this page is unavailable. Reload policy evidence and compare again.'),
    'page_limit' => trans(
        'The policy page limit was reached. Refine the program search or reopen the policy workspace.'
    ),
    'intro' => trans(
        'Define your institution\'s credit bands. Start at zero; each next minimum ends the previous '
        . 'band. Published changes apply to working reviews and do not rewrite earlier academic decisions.'
    ),
    'enabled' => trans('Classify enrollment load'),
    'override' => trans('Use separate program bands'),
    'fallback' => trans('Institution fallback bands'),
    'no_bands' => trans('No separate credit bands'),
    'bounded_band' => trans('{label}: {min} to under {max} credits'),
    'last_band' => trans('{label}: {min} or more credits'),
    'band' => trans('Band {number}'),
    'code' => trans('Code'),
    'name' => trans('Name'),
    'minimum' => trans('Minimum credits'),
    'reason' => trans('Reason for change'),
    'add' => trans('Add band'),
    'remove' => trans('Remove band'),
    'review' => trans('Review policy'),
    'review_title' => trans('Review load policy'),
    'before' => trans('Current bands'),
    'after' => trans('Proposed bands'),
    'version' => trans('Publication {version}'),
    'unpublished' => trans('No policy publication in this scope yet.'),
    'reload' => trans('Reload policy evidence'),
    'invalid' => trans('Use zero to 1000 credits with at most three decimal places.'),
    'invalid_bands' => trans(
        'Use one to twelve uniquely coded bands with increasing minimums from zero, up to 1000 credits.'
    ),
    'revise' => trans('Back to editing'),
    'publish' => trans('Publish policy'),
    'clear' => trans('Stop assigning a load classification.'),
    'inherit' => trans('Use the institution\'s policy.'),
    'effect' => trans('Use these credit bands for working reviews.'),
    'review_help' => trans(
        'This review expires after twenty minutes. Existing determinations, academic awards and charges '
        . 'remain separate facts.'
    ),
    'retry_review' => trans('Retry load-policy review'),
    'review_loading' => trans('Checking the reviewed policy scope, bands and fallback…'),
    'review_failed' => trans('The policy comparison could not be read. Retry this draft or return to editing.'),
    'pending' => trans('Resolve the original policy publication before changing or leaving this workflow.'),
    'saved' => trans('The original load-policy publication was accepted.'),
    'original' => trans(
        'Publication {version} confirms the original instruction. Later policies may already exist. Read '
        . 'current policy evidence separately.'
    ),
    'current' => trans('Review current policy'),
    'find_receipt' => trans('Find a saved load policy publication'),
    'check_receipt' => trans('Check saved load policy publication'),
    'open_receipt' => trans('Open saved publication'),
    'receipt_title' => trans('Saved load policy publication'),
    'reference' => trans('Publication reference'),
    'reference_value' => trans('Publication reference {reference}'),
    'invalid_reference' => trans('Enter a valid publication reference.'),
    'missing_receipt' => trans('No saved publication matches this reference in the selected scope.'),
    'original_version' => trans('Original publication {version}'),
    'current_version' => trans('Current publication {version}'),
    'unclassified' => trans('Enrollment load classification is disabled.'),
    'inherited' => trans('Uses the institution’s load policy.'),
    'return_failed' => trans('The original policy was published. Reopen this scope to read current evidence.'),
    'history' => trans('Publication history'),
    'history_title' => trans('Load policy history'),
    'history_help' => trans(
        'These are retained publications in the selected scope. Later changes do not replace earlier '
        . 'bands or reasons.'
    ),
    'history_empty' => trans('No published policy yet.'),
    'previous_history' => trans('Previous policy publications'),
    'more_history' => trans('More policy publications'),
    'refresh_history' => trans('Refresh policy publications'),
    'back' => trans('Back'),
];
