<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'reason' => trans('Reason for matriculation'),
    'reason_review' => trans('Reviewed reason'),
    'changed' => trans('The matriculation context changed. Review the application and student setup again.'),
    'again' => trans('Review matriculation again'),
    'denied' => trans('Matriculation information is unavailable with your current access.'),
];
