<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'request' => trans('Request official transcript'),
    'cancel' => trans('Cancel request'),
    'refresh' => trans('Refresh transcript requests'),
    'cancel_retry' => trans('Check cancellation status'),
    'saving' => trans('Checking and saving your transcript request…'),
    'failed' => trans('Transcript requests are unavailable. Your delivery choices are retained.'),
    'refresh_required' => trans('Refresh transcript requests before trying again. Your delivery choices are retained.'),
];
