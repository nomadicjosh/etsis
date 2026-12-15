<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'Check recorded placement' => trans(
        'Check recorded placement',
    ),
    'Checking the original hold placement…' => trans(
        'Checking the original hold placement…',
    ),
    'The placement could not be verified. Check again or retry the original request.' => trans(
        'The placement could not be verified. Check again or retry the original request.',
    ),
    'active' => trans('active'),
    'scheduled' => trans('scheduled'),
    'ended' => trans('ended'),
    'Back to holds' => trans('Back to holds'),
    'PLACE A HOLD' => trans('PLACE A HOLD'),
    'Back to student' => trans('Back to student'),
    'Place restriction' => trans('Place restriction'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Resolve the original placement before changing or leaving this task.' => trans('Resolve the original placement before changing or leaving this task.'),
    'Refresh placement offices' => trans('Refresh placement offices'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Reading current office access and preparing the placement…' => trans('Reading current office access and preparing the placement…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The placement was refused. Refresh office access and check your retained fields before saving.' => trans('The placement was refused. Refresh office access and check your retained fields before saving.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Placement setup could not be read. Retry this read; all unfinished fields are retained.' => trans('Placement setup could not be read. Retry this read; all unfinished fields are retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The original placement was accepted. Its acknowledgement is retained.' => trans('The original placement was accepted. Its acknowledgement is retained.'),
    'Read current hold' => trans('Read current hold'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The placement was accepted. Read the current hold again.' => trans('The placement was accepted. Read the current hold again.'),
    'Selected person: {name}' => trans('Selected person: {name}'),
    'The person selected in the current record.' => trans('The person selected in the current record.'),
    'Restriction code' => trans('Restriction code'),
    'Owning office' => trans('Owning office'),
    'Severity' => trans('Severity'),
    'Starts' => trans('Starts'),
    'Ends' => trans('Ends'),
    'Open-ended' => trans('Open-ended'),
    'Staff registration' => trans('Staff registration'),
    'Blocked when active' => trans('Blocked when active'),
    'Not blocked by this hold' => trans('Not blocked by this hold'),
    'Acknowledged hold placement' => trans('Acknowledged hold placement'),
    'Hold placed.' => trans('Hold placed.'),
    'Accepted placement: {reference}' => trans('Accepted placement: {reference}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This is the original submitted placement. Current routing and dates are read separately.' => trans('This is the original submitted placement. Current routing and dates are read separately.'),
    'Retry current hold read' => trans('Retry current hold read'),
    'Reading current hold facts…' => trans('Reading current hold facts…'),
    'Current hold facts' => trans('Current hold facts'),
    'Current hold state: {state}' => trans('Current hold state: {state}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current details may include later office or end-date decisions. The original placement will not be applied again.' => trans('Current details may include later office or end-date decisions. The original placement will not be applied again.'),
    'Review current hold' => trans('Review current hold'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The placement was accepted, but current facts could not be read. Retry only the read; the acknowledgement is retained.' => trans('The placement was accepted, but current facts could not be read. Retry only the read; the acknowledgement is retained.'),
    'Choose an owning office' => trans('Choose an owning office'),
    'Earlier office is no longer available' => trans('Earlier office is no longer available'),
    'Severity (99+ blocks student registration)' => trans('Severity (99+ blocks student registration)'),
    'Starts on' => trans('Starts on'),
    'Ends on (optional)' => trans('Ends on (optional)'),
    'Also block staff registration' => trans('Also block staff registration'),
    'Initial staff note' => trans('Initial staff note'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Explain the hold in the private staff note. Dates include the entire end day. Fields stay in this task until it is closed.' => trans('Explain the hold in the private staff note. Dates include the entire end day. Fields stay in this task until it is closed.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'No active owning office is available under your current authority.' => trans('No active owning office is available under your current authority.'),
    'Set up offices' => trans('Set up offices'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Choose an active office available under your current authority.' => trans('Choose an active office available under your current authority.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Enter a restriction code of up to twenty-two characters without control characters.' => trans('Enter a restriction code of up to twenty-two characters without control characters.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Enter a whole-number severity from zero to one thousand.' => trans('Enter a whole-number severity from zero to one thousand.'),
    'Enter a valid start date.' => trans('Enter a valid start date.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Use an end date on or after the start, or leave it blank.' => trans('Use an end date on or after the start, or leave it blank.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Enter up to ten thousand characters without control characters.' => trans('Enter up to ten thousand characters without control characters.'),
    'Find a person for this hold' => trans('Find a person for this hold'),
    'Find a person for a hold' => trans('Find a person for a hold'),
    'Search people' => trans('Search people'),
    'Hold subject matches' => trans('Hold subject matches'),
    'Retry person search' => trans('Retry person search'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Enter two to eighty characters without control characters.' => trans('Enter two to eighty characters without control characters.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Finding people within current hold-management authority…' => trans('Finding people within current hold-management authority…'),
    '{name} · {reference}' => trans('{name} · {reference}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Matches: {count}. Up to twenty-five are shown; narrow the search to find another person.' => trans('Matches: {count}. Up to twenty-five are shown; narrow the search to find another person.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'People could not be read. Retry this exact search; your search text is retained.' => trans('People could not be read. Retry this exact search; your search text is retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Enter at least two characters of a name or institutional ID.' => trans('Enter at least two characters of a name or institutional ID.'),
];
