<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'loading' => trans('Loading recorded progress reviews.'),
    'denied' => trans('These recorded progress details are not available to you.'),
    'failed' => trans('Could not load this recorded progress view.'),
    'retry' => trans('Retry recorded progress read'),
    'back' => trans('Back to recorded reviews'),
    'previous' => trans('Previous recorded reviews'),
    'limit' => trans('This view can show up to 50 pages of recorded reviews.'),
    'find' => trans('Find recorded progress review'),
    'check' => trans('Check saved progress review'),
    'reference' => trans('Recorded progress reference'),
    'keep_reference' => trans('Keep this reference to find the saved review without paging through older reviews.'),
    'invalid_reference' => trans('Enter a valid 26-character recorded progress reference.'),
    'not_found' => trans('No recorded review was found for this reference.'),
    'lookup_failed' => trans('The recorded review could not be read. Check the same reference again.'),
    'check_failed' => trans('The saved review could not be verified. Check again or retry the original request.'),
    'missing' => trans('That recorded review is no longer on this page.'),
    'compare' => trans('Compare with current degree progress'),
    'comparison' => trans('Course-group placement comparison'),
    'comparison_loading' => trans('Loading current degree progress.'),
    'comparison_failed' => trans('Current degree progress could not be loaded. Try the comparison again.'),
    'comparison_unavailable' => trans('Current degree progress needs review before placement can be compared.'),
    'comparison_saved' => trans('Saved review · {date}'),
    'comparison_current' => trans('Current degree progress'),
    'comparison_feasible' => trans('A complete course-group placement was found.'),
    'comparison_infeasible' => trans('A complete course-group placement was not found.'),
    'comparison_count' => trans('Academic records checked: {count}'),
];
