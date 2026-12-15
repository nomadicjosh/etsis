<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'Check recorded end date' => trans(
        'Check recorded end date',
    ),
    'Check recorded note' => trans(
        'Check recorded note',
    ),
    'Checking the original hold request…' => trans(
        'Checking the original hold request…',
    ),
    'The original hold request could not be verified. Check again or retry the original request.' => trans(
        'The original hold request could not be verified. Check again or retry the original request.',
    ),
    'scheduled' => trans('scheduled'),
    'active' => trans('active'),
    'ended' => trans('ended'),
    'Save restriction end date' => trans('Save restriction end date'),
    'Save staff note' => trans('Save staff note'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Resolve the original hold request before changing or leaving this task.' => trans('Resolve the original hold request before changing or leaving this task.'),
    'Refresh hold source' => trans('Refresh hold source'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Reading the current hold and preparing a private request…' => trans('Reading the current hold and preparing a private request…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The hold source changed. Refresh it and check your retained draft before saving.' => trans('The hold source changed. Refresh it and check your retained draft before saving.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The hold source could not be read. Retry the read; your draft is retained.' => trans('The hold source could not be read. Retry the read; your draft is retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The original hold request was accepted. Its acknowledgement is retained.' => trans('The original hold request was accepted. Its acknowledgement is retained.'),
    'Read current hold' => trans('Read current hold'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The request was accepted. Read the current hold again.' => trans('The request was accepted. Read the current hold again.'),
    'HOLD DECISION' => trans('HOLD DECISION'),
    'Back to restriction' => trans('Back to restriction'),
    'Current hold facts' => trans('Current hold facts'),
    'Current hold state: {state}' => trans('Current hold state: {state}'),
    'Owning office' => trans('Owning office'),
    'Not assigned' => trans('Not assigned'),
    'Severity' => trans('Severity'),
    'Starts' => trans('Starts'),
    'Ends' => trans('Ends'),
    'Open-ended' => trans('Open-ended'),
    'Staff registration' => trans('Staff registration'),
    'Blocked when active' => trans('Blocked when active'),
    'Not blocked by this hold' => trans('Not blocked by this hold'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Dates follow {timezone}. An end date includes the whole day.' => trans('Dates follow {timezone}. An end date includes the whole day.'),
    'Acknowledged hold request' => trans('Acknowledged hold request'),
    'Hold end date saved.' => trans('Hold end date saved.'),
    'Staff note saved.' => trans('Staff note saved.'),
    'Accepted request: {reference}' => trans('Accepted request: {reference}'),
    'Accepted end date: {date}' => trans('Accepted end date: {date}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This acknowledgement applies to the original request. Current hold facts are read separately.' => trans('This acknowledgement applies to the original request. Current hold facts are read separately.'),
    'Retry current hold read' => trans('Retry current hold read'),
    'Reading the current hold…' => trans('Reading the current hold…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The current end date differs from the original accepted end date. The acknowledgement does not replace later decisions.' => trans('The current end date differs from the original accepted end date. The acknowledgement does not replace later decisions.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current routing and hold facts may include later authorized decisions. Retrying the accepted request does not overwrite them.' => trans('Current routing and hold facts may include later authorized decisions. Retrying the accepted request does not overwrite them.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The request was accepted, but current hold facts could not be read. Retry only this read; the acknowledgement is retained.' => trans('The request was accepted, but current hold facts could not be read. Retry only this read; the acknowledgement is retained.'),
    'Ends on' => trans('Ends on'),
    'Reason for ending the hold' => trans('Reason for ending the hold'),
    'Staff note' => trans('Staff note'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Explain why the hold is ending. The date is inclusive and may only shorten the current period. Earlier decisions and notes remain in history.' => trans('Explain why the hold is ending. The date is inclusive and may only shorten the current period. Earlier decisions and notes remain in history.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Notes are private, append-only and attributed to your account. They do not clear a hold or change registration eligibility.' => trans('Notes are private, append-only and attributed to your account. They do not clear a hold or change registration eligibility.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This hold cannot be ended from this source. The unfinished date and reason are retained for inspection.' => trans('This hold cannot be ended from this source. The unfinished date and reason are retained for inspection.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Enter up to ten thousand characters without control characters.' => trans('Enter up to ten thousand characters without control characters.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Choose an end date on or after the start and earlier than any current end date.' => trans('Choose an end date on or after the start and earlier than any current end date.'),
];
