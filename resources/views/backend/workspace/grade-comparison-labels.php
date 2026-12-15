<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'find' => trans('Find a saved comparison policy'),
    'check' => trans('Check saved comparison policy'),
    'reference' => trans('Comparison publication reference'),
    'reference_help' => trans('Keep this reference to verify the publication after closing the drawer.'),
    'reference_invalid' => trans('Enter the full 26-character publication reference.'),
    'checking' => trans('Checking the original comparison policy…'),
    'missing' => trans('This publication could not be verified. Check the reference and try again.'),
    'resume' => trans('Return to policy draft'),
    'tool' => trans('Comparison policy'),
    'open' => trans('Publish institutional grade comparison policy'),
    'title' => trans('Institutional grade comparison policy'),
    'role' => trans('Reviewed policy publication'),
    'guidance' => trans(
        'This policy applies to sections using institutional inheritance. '
        . 'Explicit section overrides and posted grades keep their recorded rules. '
        . 'Publishing does not post grades or change running averages.'
    ),
    'rounding' => trans('Rounding rule'),
    'none' => trans('No rounding'),
    'half_up' => trans('Half up'),
    'half_even' => trans('Half even'),
    'floor' => trans('Round down'),
    'ceiling' => trans('Round up'),
    'places' => trans('Decimal places'),
    'cap' => trans('Cap comparison at 100%'),
    'uncapped' => trans('No comparison cap'),
    'reason' => trans('Reason for policy publication'),
    'review' => trans('Review institutional policy'),
    'publish' => trans('Publish comparison policy'),
    'revise' => trans('Revise policy'),
    'refresh_source' => trans('Refresh policy source'),
    'replace' => trans('Replace draft with current policy'),
    'back' => trans('Back to students'),
    'source' => trans('Current publication: {version}'),
    'version' => trans('Version {version}'),
    'default' => trans('Built-in default'),
    'proposed' => trans('Proposed policy'),
    'expiry' => trans('This review expires after twenty minutes. Changed source rules require a new review.'),
    'loading' => trans('Loading protected comparison policy…'),
    'retry_read' => trans('Retry policy read'),
    'read_failed' => trans('The current comparison policy could not be read. Retry this read separately.'),
    'retry_review' => trans('Retry policy review'),
    'review_failed' => trans('The policy review could not be read. Retry the same instruction or revise it.'),
    'changed' => trans('The policy source or review changed. Refresh its source and review again.'),
    'reloaded' => trans('Current policy source refreshed. Your unfinished rules and reason have been retained.'),
    'invalid' => trans('Enter a clear publication reason of at most 1,000 characters and valid comparison rules.'),
    'pending' => trans('Resolve the original policy publication before changing or leaving this workflow.'),
    'published' => trans('Institutional comparison policy published.'),
    'receipt' => trans(
        'Original publication: version {version}. This receipt confirms the original instruction. '
        . 'Later publications may already exist. Read the current policy separately.'
    ),
    'show_receipt' => trans('Show original publication receipt'),
    'current' => trans('Open current policy'),
];
