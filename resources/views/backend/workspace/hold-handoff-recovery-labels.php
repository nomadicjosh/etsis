<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'Decision reference: {reference}. Use it in hold history to check whether this handoff was recorded.' => trans(
        'Decision reference: {reference}. Use it in hold history to check whether this handoff was recorded.',
    ),
    'Check recorded handoff' => trans('Check recorded handoff'),
    'Checking the original office handoff…' => trans('Checking the original office handoff…'),
    'Could not verify this handoff. Check again or retry the original request.' => trans(
        'Could not verify this handoff. Check again or retry the original request.',
    ),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Resolve the original office handoff before changing or leaving this workflow.' => trans('Resolve the original office handoff before changing or leaving this workflow.'),
    'Refresh handoff review' => trans('Refresh handoff review'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Checking the hold, office access and protected handoff details…' => trans('Checking the hold, office access and protected handoff details…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The handoff details changed. Refresh the source and review the current office access.' => trans('The handoff details changed. Refresh the source and review the current office access.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The office handoff review could not be read. Refresh the source to try again; your draft is retained.' => trans('The office handoff review could not be read. Refresh the source to try again; your draft is retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The original office handoff was saved. Its acknowledgement is retained.' => trans('The original office handoff was saved. Its acknowledgement is retained.'),
    'Read current hold routing' => trans('Read current hold routing'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The handoff was accepted. Read current routing again.' => trans('The handoff was accepted. Read current routing again.'),
    'Hand off this hold' => trans('Hand off this hold'),
    'OFFICE RESPONSIBILITY' => trans('OFFICE RESPONSIBILITY'),
    'Back to restriction' => trans('Back to restriction'),
    'Acknowledged office handoff' => trans('Acknowledged office handoff'),
    'Office handoff recorded.' => trans('Office handoff recorded.'),
    '{from} → {to}' => trans('{from} → {to}'),
    'Acknowledged decision: {reference}' => trans('Acknowledged decision: {reference}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This is the original accepted handoff result. Current office routing is read separately.' => trans('This is the original accepted handoff result. Current office routing is read separately.'),
    'Restriction' => trans('Restriction'),
    'Severity' => trans('Severity'),
    'Starts' => trans('Starts'),
    'Ends' => trans('Ends'),
    'Open-ended' => trans('Open-ended'),
    'Staff registration' => trans('Staff registration'),
    'Blocked when active' => trans('Blocked when active'),
    'Not blocked by this hold' => trans('Not blocked by this hold'),
    'Retry handoff source read' => trans('Retry handoff source read'),
    'Resume handoff draft' => trans('Resume handoff draft'),
    'Reading current hold routing and eligible offices…' => trans('Reading current hold routing and eligible offices…'),
    'Current owning office: {name}' => trans('Current owning office: {name}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current routing is to the acknowledged receiving office.' => trans('Current routing is to the acknowledged receiving office.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Routing has changed since this handoff was accepted. The acknowledgement remains the original result.' => trans('Routing has changed since this handoff was accepted. The acknowledgement remains the original result.'),
    'Start another handoff' => trans('Start another handoff'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current routing checked. Your receiving office and reason are retained.' => trans('Current routing checked. Your receiving office and reason are retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The handoff source could not be read. Retry this read; your draft and any acknowledgement are retained.' => trans('The handoff source could not be read. Retry this read; your draft and any acknowledgement are retained.'),
    'Choose a receiving office' => trans('Choose a receiving office'),
    'Earlier receiving office is no longer available' => trans('Earlier receiving office is no longer available'),
    'Review office handoff' => trans('Review office handoff'),
    'Receiving office' => trans('Receiving office'),
    'Reason for the handoff' => trans('Reason for the handoff'),
    'Refresh handoff source' => trans('Refresh handoff source'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Choose a different active office available under your current authority. Your reason is retained.' => trans('Choose a different active office available under your current authority. Your reason is retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Enter a reason of up to ten thousand characters without control characters.' => trans('Enter a reason of up to ten thousand characters without control characters.'),
    'Current office: {name}' => trans('Current office: {name}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Choose a receiving office you are authorized to work with and explain the handoff. Hold dates and registration effects remain in force.' => trans('Choose a receiving office you are authorized to work with and explain the handoff. Hold dates and registration effects remain in force.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'No other active office is available within your current access.' => trans('No other active office is available within your current access.'),
    'Confirm office handoff' => trans('Confirm office handoff'),
    'Change handoff' => trans('Change handoff'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'I approve the receiving office’s access to this hold, its notes and its history.' => trans('I approve the receiving office’s access to this hold, its notes and its history.'),
    'Office handoff comparison' => trans('Office handoff comparison'),
    'Current office' => trans('Current office'),
    'Reason' => trans('Reason'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This review includes {count} internal staff notes and expires in {minutes} minutes.' => trans('This review includes {count} internal staff notes and expires in {minutes} minutes.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The receiving office’s authorized delegates will be able to read this hold, its existing notes and its history. Earlier offices and decisions remain in history.' => trans('The receiving office’s authorized delegates will be able to read this hold, its existing notes and its history. Earlier offices and decisions remain in history.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current follow-up: {name} · {date}. Confirming clears the individual assignment and date for the receiving office to plan its work.' => trans('Current follow-up: {name} · {date}. Confirming clears the individual assignment and date for the receiving office to plan its work.'),
    'Unassigned' => trans('Unassigned'),
    'No date set' => trans('No date set'),
];
