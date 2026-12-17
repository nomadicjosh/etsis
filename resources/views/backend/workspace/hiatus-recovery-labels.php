<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'audit_removed' => trans('Audit removed. The original course charge was reversed if present.'),
    'audit_withdrawn' => trans('Withdrawn audit · AU/W · no academic credit or GPA contribution · course charge kept'),
    'course_history' => trans('View enrollment history for {course} · {term}'),
    'back_case' => trans('Back to saved hiatus'),
    'change_details' => trans('Change details'),
    'change_return' => trans('Change return details'),
    'confirm_hiatus' => trans('Confirm hiatus plan'),
    'confirm_return' => trans('Confirm return decision'),
    'check_case' => trans('Check saved case'),
    'check_return' => trans('Check saved return'),
    'view_return' => trans('View recorded return'),
    'case_missing' => trans('No saved case exists yet. Keep this review to retry or refresh its details.'),
    'return_missing' => trans('No saved return exists yet. Keep this review to retry or refresh its details.'),
];
