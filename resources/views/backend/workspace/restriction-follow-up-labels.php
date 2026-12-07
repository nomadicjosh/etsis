<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'Follow-up & assignment' => trans('Follow-up & assignment'),
    'OFFICE WORK' => trans('OFFICE WORK'),
    'Back to restriction' => trans('Back to restriction'),
    'Responsible colleague' => trans('Responsible colleague'),
    'Unassigned' => trans('Unassigned'),
    'Selected colleague unavailable' => trans('Selected colleague unavailable'),
    'Follow-up date' => trans('Follow-up date'),
    'No date set' => trans('No date set'),
    'Acknowledged follow-up choice' => trans('Acknowledged follow-up choice'),
    'Office follow-up saved.' => trans('Office follow-up saved.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This acknowledgement applies to the submitted choice. Current office work is read separately.' => trans('This acknowledgement applies to the submitted choice. Current office work is read separately.'),
    'Retry follow-up read' => trans('Retry follow-up read'),
    'Return to follow-up draft' => trans('Return to follow-up draft'),
    'Loading office follow-up…' => trans('Loading office follow-up…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current follow-up checked. Your colleague and date are retained.' => trans('Current follow-up checked. Your colleague and date are retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Office follow-up could not be read. Retry this read; the draft and any acknowledgement are retained.' => trans('Office follow-up could not be read. Retry this read; the draft and any acknowledgement are retained.'),
    'Current office follow-up' => trans('Current office follow-up'),
    'Your unfinished follow-up' => trans('Your unfinished follow-up'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'A current read cannot identify which request changed this work. Adopting a source or choice does not save follow-up.' => trans('A current read cannot identify which request changed this work. Adopting a source or choice does not save follow-up.'),
    'Use current source and keep my follow-up draft' => trans('Use current source and keep my follow-up draft'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current source adopted. Review the colleague and date before saving.' => trans('Current source adopted. Review the colleague and date before saving.'),
    'Use current follow-up choice' => trans('Use current follow-up choice'),
    'Current follow-up loaded. No save was sent.' => trans('Current follow-up loaded. No save was sent.'),
    'Compare current follow-up' => trans('Compare current follow-up'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current office work differs from your source or acknowledged choice. Your draft is retained.' => trans('Current office work differs from your source or acknowledged choice. Your draft is retained.'),
    'Responsible colleague: {name}' => trans('Responsible colleague: {name}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Dates follow the institution calendar. Today is {date}.' => trans('Dates follow the institution calendar. Today is {date}.'),
    'Save follow-up' => trans('Save follow-up'),
    'Clear follow-up' => trans('Clear follow-up'),
    'Leave unassigned' => trans('Leave unassigned'),
    'Assign to me' => trans('Assign to me'),
    'You' => trans('You'),
    'Find colleagues' => trans('Find colleagues'),
    'Find a responsible colleague' => trans('Find a responsible colleague'),
    'Responsible colleague choices' => trans('Responsible colleague choices'),
    'Previous colleague page' => trans('Previous colleague page'),
    'Next colleague page' => trans('Next colleague page'),
    'Retry colleague page' => trans('Retry colleague page'),
    'Choose {name}' => trans('Choose {name}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'No eligible colleague appears on this page. Check another page or refine the search.' => trans('No eligible colleague appears on this page. Check another page or refine the search.'),
    'Loading current office colleagues…' => trans('Loading current office colleagues…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Only current office delegates with hold-management permission are listed. Assignment grants no access.' => trans('Only current office delegates with hold-management permission are listed. Assignment grants no access.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Colleagues could not be read. Retry the same search or page; your colleague and date are retained.' => trans('Colleagues could not be read. Retry the same search or page; your colleague and date are retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Search changed. Find colleagues to read a new page.' => trans('Search changed. Find colleagues to read a new page.'),
    'Choose a valid date or leave it blank.' => trans('Choose a valid date or leave it blank.'),
    'Saving office follow-up…' => trans('Saving office follow-up…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The follow-up save was refused. Compare current follow-up before saving again; your draft is retained.' => trans('The follow-up save was refused. Compare current follow-up before saving again; your draft is retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The follow-up save result is unknown. Compare current follow-up before saving again; your draft is retained.' => trans('The follow-up save result is unknown. Compare current follow-up before saving again; your draft is retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Choose a current office colleague and an optional follow-up date. Assignments never grant access or change registration effects. Clear the date when follow-up is finished.' => trans('Choose a current office colleague and an optional follow-up date. Assignments never grant access or change registration effects. Clear the date when follow-up is finished.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The assigned colleague no longer has current office access. Choose another colleague or leave this work unassigned.' => trans('The assigned colleague no longer has current office access. Choose another colleague or leave this work unassigned.'),
];
