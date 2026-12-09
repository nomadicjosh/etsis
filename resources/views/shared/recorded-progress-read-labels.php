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
    'missing' => trans('That recorded review is no longer on this page.'),
];
