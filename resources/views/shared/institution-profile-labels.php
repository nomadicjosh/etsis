<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Institution name'),
    'intro' => trans(
        'Name the institution for account emails and the campus portal. Saving sends no message and '
        . 'does not change documents that were already issued.'
    ),
    'name' => trans('Institution name'),
    'help' => trans(
        'Use the name students and staff know, on one line, up to 120 characters. Leave it empty to use '
        . 'general wording such as "campus account".'
    ),
    'save' => trans('Save institution name'),
    'refresh' => trans('Refresh'),
    'loading' => trans('Loading the institution name.'),
    'saved' => trans('The institution name was saved.'),
    'cleared' => trans('The institution name was cleared. Messages use general wording.'),
    'unset' => trans('No institution name is saved. Messages use general wording.'),
    'current' => trans('Saved name: {name}'),
    'updated' => trans('Last saved {time}.'),
    'invalid' => trans('Use a single-line institution name of up to 120 characters.'),
    'stale' => trans('The institution name changed in another window. Review the current name and try again.'),
    'denied' => trans('You do not have access to the institution name.'),
    'failed' => trans('The institution name could not be loaded or saved. Try again.'),
    'uncertain' => trans('We could not confirm whether the name was saved. Refresh before trying again.'),
];
