<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'window' => trans('Registration window:'),
    'through' => trans('through'),
    'through_end' => trans('through the end of'),
    'course_limit' => trans('Maximum {count} courses.'),
    'published' => trans('Published policy verified.'),
    'earlier' => trans('Earlier setup; no publication recorded.'),
] + require __DIR__ . '/campus-time-labels.php';
