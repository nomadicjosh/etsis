<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Course-group placement'),
    'eyebrow' => trans('RETAINED REQUIREMENTS & APPROVALS'),
    'loading' => trans('Reading current course placement…'),
    'failed' => trans(
        'Course placement could not be verified. Retry this read or return; no earlier or partial result is displayed.'
    ),
    'retry' => trans('Retry course placement read'),
    'back' => trans('Back to previous screen'),
    'position_changed' => trans(
        'Current work no longer reaches the earlier page. The last available page is displayed.'
    ),
];
