<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'denied' => trans('Access to this waitlist changed. Reopen the task from your authorized records.'),
    'loading_review' => trans('Reviewing the selected waitlist change…'),
    'review_failed' => trans('The waitlist review could not be loaded. Your draft is retained. Review it again.'),
    'refresh' => trans('Review waitlist change again'),
    'stale' => trans('The waitlist review changed or expired. Review the current request before confirming again.'),
    'uncertain' => trans(
        'The outcome is not confirmed. Retry this same confirmation to recover its original result '
        . 'before starting another waitlist change.',
    ),
];
