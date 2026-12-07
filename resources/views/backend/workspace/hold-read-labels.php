<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'Hold history' => trans('Hold history'),
    'Hold details' => trans('Hold details'),
    'Back to restriction' => trans('Back to restriction'),
    'Back to student' => trans('Back to student'),
    'Back to holds' => trans('Back to holds'),
    'RETAINED DECISIONS' => trans('RETAINED DECISIONS'),
    'RESTRICTION & STAFF NOTES' => trans('RESTRICTION & STAFF NOTES'),
    'Retry hold details' => trans('Retry hold details'),
    'Reading current hold details…' => trans('Reading current hold details…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Hold details could not be read. Retry this read; no hold decision was submitted.' => trans('Hold details could not be read. Retry this read; no hold decision was submitted.'),
    'Previous history page' => trans('Previous history page'),
    'Next history page' => trans('Next history page'),
    'Refresh history page' => trans('Refresh history page'),
    'Retry history page' => trans('Retry history page'),
    'First history page' => trans('First history page'),
    'History pages' => trans('History pages'),
    'Previous note page' => trans('Previous note page'),
    'Next note page' => trans('Next note page'),
    'Refresh note page' => trans('Refresh note page'),
    'Retry note page' => trans('Retry note page'),
    'First note page' => trans('First note page'),
    'Note pages' => trans('Note pages'),
    'Reading this private page…' => trans('Reading this private page…'),
    'Records on this page: {count}.{more}' => trans('Records on this page: {count}.{more}'),
    ' More are available.' => trans(' More are available.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    ' This browse reached fifty pages. Start from the first page or contact the records office.' => trans(' This browse reached fifty pages. Start from the first page or contact the records office.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This page or cursor is unavailable. Retry it or start from the first page for current discovery.' => trans('This page or cursor is unavailable. Retry it or start from the first page for current discovery.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This page could not be read. The accepted page remains displayed. Retry the same requested page.' => trans('This page could not be read. The accepted page remains displayed. Retry the same requested page.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This private page could not be read. Retry the same page; no record was changed.' => trans('This private page could not be read. Retry the same page; no record was changed.'),
    'Status' => trans('Status'),
    'Severity' => trans('Severity'),
    'Starts' => trans('Starts'),
    'Ends' => trans('Ends'),
    'Open-ended' => trans('Open-ended'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Dates follow {timezone}. End dates include the entire day. A restriction ending today remains active today.' => trans('Dates follow {timezone}. End dates include the entire day. A restriction ending today remains active today.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'When active: student registration {student}; staff registration {staff}.' => trans('When active: student registration {student}; staff registration {staff}.'),
    'blocked' => trans('blocked'),
    'not blocked' => trans('not blocked'),
    'Owning office: {office}' => trans('Owning office: {office}'),
    'Not assigned' => trans('Not assigned'),
    'Hold tasks' => trans('Hold tasks'),
    'Review hold history' => trans('Review hold history'),
    'View restriction audit' => trans('View restriction audit'),
    'Hand off' => trans('Hand off'),
    'Hand off to another office' => trans('Hand off to another office'),
    'Assigned to' => trans('Assigned to'),
    'Colleague name unavailable' => trans('Colleague name unavailable'),
    'Unassigned' => trans('Unassigned'),
    'Follow-up date' => trans('Follow-up date'),
    'No date set' => trans('No date set'),
    'Follow-up & assignment' => trans('Follow-up & assignment'),
    'Set owning office' => trans('Set owning office'),
    'End date' => trans('End date'),
    'Set or shorten end date' => trans('Set or shorten end date'),
    'Add staff note' => trans('Add staff note'),
    'More' => trans('More'),
    'More hold actions' => trans('More hold actions'),
    'Internal staff notes' => trans('Internal staff notes'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Staff-only content. Timestamps below use your browser’s local timezone.' => trans('Staff-only content. Timestamps below use your browser’s local timezone.'),
    'Refresh hold details' => trans('Refresh hold details'),
    '{actor} · {time}' => trans('{actor} · {time}'),
    'Staff account …{reference}' => trans('Staff account …{reference}'),
    'No staff notes have been recorded.' => trans('No staff notes have been recorded.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Earlier decisions remain unchanged. An observed record describes the setup found at that time; it does not identify when or by whom an older hold was placed.' => trans('Earlier decisions remain unchanged. An observed record describes the setup found at that time; it does not identify when or by whom an older hold was placed.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Accepted continuation pages retain their committed history cutoff. First history page starts current discovery.' => trans('Accepted continuation pages retain their committed history cutoff. First history page starts current discovery.'),
    'Decision' => trans('Decision'),
    'Effective' => trans('Effective'),
    'Office' => trans('Office'),
    'Recorded' => trans('Recorded'),
    'Existing record observed' => trans('Existing record observed'),
    'Hold placed' => trans('Hold placed'),
    'End date changed' => trans('End date changed'),
    'Office handoff' => trans('Office handoff'),
    'Not recorded' => trans('Not recorded'),
    '—' => trans('—'),
    'Open' => trans('Open'),
    '{from} → {to}' => trans('{from} → {to}'),
    'Retained hold decisions' => trans('Retained hold decisions'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'No changes for this hold on this page. Other holds share the person\'s history; use Next history page if available.' => trans('No changes for this hold on this page. Other holds share the person\'s history; use Next history page if available.'),
];
