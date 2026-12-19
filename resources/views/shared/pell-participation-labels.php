<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Pell grants'),
    'intro' => trans(
        'Pell is optional. While it is off, Pell awards, cash, overpayments, settings and federal exchanges '
        . 'are unavailable. Institutional aid, ISIR, eligibility, SAP and costs of attendance are not affected.'
    ),
    'on' => trans('Pell is on.'),
    'off' => trans('Pell is off.'),
    'recorded' => trans(
        'Pell awards, payments, overpayments or federal exchanges are recorded, so Pell stays on.'
    ),
    'lasting' => trans(
        'Once Pell awards, payments, overpayments or federal exchanges are recorded, Pell cannot be turned off.'
    ),
    'reason' => trans('Reason for the change'),
    'turn_on' => trans('Turn on Pell'),
    'turn_off' => trans('Turn off Pell'),
    'confirm_on' => trans('Confirm: turn on Pell'),
    'confirm_off' => trans('Confirm: turn off Pell'),
    'cancel' => trans('Cancel'),
    'review_title' => trans('Review the change'),
    'saved' => trans('The Pell setting was saved.'),
    'history' => trans('Recent changes'),
    'no_history' => trans('No changes have been recorded.'),
    'turned_on' => trans('Turned on'),
    'turned_off' => trans('Turned off'),
    'changed_by' => trans('Changed by {name}'),
    'unknown_actor' => trans('an unavailable account'),
    'refresh' => trans('Refresh'),
    'loading' => trans('Loading the Pell setting.'),
    'denied' => trans('You do not have access to the Pell setting.'),
    'stale' => trans('The Pell setting changed. Refresh it and try again.'),
    'failed' => trans('The Pell setting could not be loaded or saved. Try again.'),
    'uncertain' => trans('The result is unknown. Refresh to see whether the change was saved.'),
];
