<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'retry' => trans('Retry original request'),
    'uncertain' => trans(
        'The result is uncertain. Your original request is locked. Retry it before changing this workflow.'
    ),
    'denied' => trans('Private workflow details have been cleared because access is unavailable.'),
];
