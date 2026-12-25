<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

/*
 * Shared deadline wording for campus-time.js: midnight at the institution is the end of the previous day there, and
 * the student's own time is added when their device is set to another time zone.
 */
return [
    'midnight_of' => trans('{date} (midnight {zone})'),
    'your_time' => trans('({time} your time)'),
    'end_of_day_at' => trans('{date} ({time})'),
];
