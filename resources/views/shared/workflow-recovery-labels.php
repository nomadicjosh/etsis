<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'retry' => trans('Retry original request'),
    'uncertain' => trans(
        'The result is uncertain. Your original request is locked. Retry it before changing this workflow.'
    ),
    'profile_failed' => trans('Could not save the profile changes. Your draft is still here.'),
    'confirmation_saving' => trans('Saving the original confirmation…'),
    'review_changed' => trans(
        'This review is no longer current. Revise and review the details before confirming again.'
    ),
    'saved_refresh' => trans('The confirmation was saved. Reopen the application to refresh its status.'),
    'denied' => trans('Private workflow details have been cleared because access is unavailable.'),
];
