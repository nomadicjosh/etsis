<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Instructors'),
    'eyebrow' => trans('TEAM TEACHING'),
    'heading' => trans('Instructors for {section}'),
    'loading' => trans('Getting the section instructors…'),
    'read_failed' => trans('The section instructors could not be read. Try again.'),
    'denied' => trans('You do not have access to this section’s instructors.'),
    'retry' => trans('Try again'),
    'back' => trans('Back to the section'),
    'primary' => trans('Primary instructor'),
    'no_primary' => trans('No primary instructor yet.'),
    'primary_help' => trans(
        'The primary instructor is named in the course catalog and timetables. Choose them with Edit catalog '
        . 'record, or make an additional instructor primary below.'
    ),
    'additional' => trans('Additional instructors'),
    'no_additional' => trans('No additional instructors.'),
    'primary_first' => trans('Choose a primary instructor before adding others.'),
    'limit' => trans('This section has the most additional instructors allowed (20).'),
    'add_heading' => trans('Add an instructor'),
    'search_label' => trans('Search faculty by name or ID'),
    'search_help' => trans('Only people with a faculty sign-in account are shown.'),
    'find' => trans('Find faculty'),
    'searching' => trans('Searching faculty…'),
    'search_failed' => trans('Faculty could not be searched. Try again.'),
    'found' => trans('{count} faculty found.'),
    'none_found' => trans('No other faculty match that search.'),
    'results' => trans('Faculty search results'),
    'add' => trans('Add'),
    'add_named' => trans('Add {name} as an instructor'),
    'added' => trans('{name} was added as an instructor.'),
    'remove' => trans('Remove'),
    'remove_named' => trans('Remove {name} as an instructor'),
    'removed' => trans('{name} was removed as an instructor.'),
    'make_primary' => trans('Make primary'),
    'make_primary_named' => trans('Make {name} the primary instructor'),
    'made_primary' => trans(
        '{name} is now the primary instructor. The former primary stays as an additional instructor.'
    ),
    'saving' => trans('Saving…'),
    'save_failed' => trans('The change could not be saved.'),
    'conflict' => trans('Someone else changed these instructors. Review the current list and try again.'),
    'publication' => trans(
        'Every instructor listed here can enter grades now. Moodle teacher access, schedule conflict checks and '
        . 'student registration follow the published offering, so publish and select the section details again '
        . 'after a change. Instructors never appear on transcripts.'
    ),
];
