<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'changes' => trans('Reviewed section changes'),
    'recorded' => trans('Recorded {when}'),
    'help' => trans(
        'Review the current section settings below. The original course publication, academic record '
        . 'and financial postings remain unchanged. Current seat and eligibility checks still apply.'
    ),
    'capacity' => trans('Seat capacity'),
    'publication' => trans('Offering publication'),
    'web_registration' => trans('Student self-registration'),
    'fee_minor' => trans('Section fee'),
    'faculty_user_id' => trans('Instructor assignment'),
    'previous' => trans('At registration'),
    'current' => trans('At this review'),
    'enabled' => trans('Enabled'),
    'disabled' => trans('Disabled'),
    'faculty_changed' => trans('The instructor assignment changed. The original assignment remains recorded.'),
    'original_publication' => trans(
        'An original offering publication was not recorded. The original course publication and '
        . 'academic offering facts are required. Operational changes are reviewed separately below.'
    ),
];
