<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'receipt_reference' => trans('Cohort decision reference'),
    'receipt_check' => trans('Check saved cohort decision'),
    'receipt_reading' => trans('Checking the recorded cohort decision…'),
    'receipt_find' => trans('Find cohort decision receipt'),
    'receipt_help' => trans('Save this reference to check the decision later from Matriculation cohort.'),
    'receipt_missing' => trans('The cohort decision could not be confirmed. Check the reference or try again.'),
    '{year} · revision {revision}' => trans('{year} · revision {revision}'),
    'No cohort assigned' => trans('No cohort assigned'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Changing a cohort preserves earlier assignments and academic work. Degree requirements and specializations stay assigned until separately reviewed.' => trans('Changing a cohort preserves earlier assignments and academic work. Degree requirements and specializations stay assigned until separately reviewed.'),
    'Matriculation cohort' => trans('Matriculation cohort'),
    'STUDENT PROGRAM' => trans('STUDENT PROGRAM'),
    'Back to student programs' => trans('Back to student programs'),
    'Accepted cohort decision' => trans('Accepted cohort decision'),
    'Cohort change recorded.' => trans('Cohort change recorded.'),
    'Accepted cohort' => trans('Accepted cohort'),
    'Retained program' => trans('Retained program'),
    'Effective time' => trans('Effective time'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This is the original accepted decision. The current cohort is read separately and may reflect a later change.' => trans('This is the original accepted decision. The current cohort is read separately and may reflect a later change.'),
    'Program' => trans('Program'),
    'Entry term' => trans('Entry term'),
    'Current cohort' => trans('Current cohort'),
    'Pursuit status' => trans('Pursuit status'),
    'Active' => trans('Active'),
    'Closed' => trans('Closed'),
    'Retry cohort source' => trans('Retry cohort source'),
    'Resume cohort draft' => trans('Resume cohort draft'),
    'Reading current cohort…' => trans('Reading current cohort…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The cohort source could not be read. Retry this read; your selection, reason and any accepted result are retained.' => trans('The cohort source could not be read. Retry this read; your selection, reason and any accepted result are retained.'),
    'Current matriculation cohort' => trans('Current matriculation cohort'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Some earlier cohort decisions were not recorded in protected history. Existing receipts remain available.' => trans('Some earlier cohort decisions were not recorded in protected history. Existing receipts remain available.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The initial cohort was retained with the program assignment.' => trans('The initial cohort was retained with the program assignment.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This pursuit is closed. Its cohort and history remain available.' => trans('This pursuit is closed. Its cohort and history remain available.'),
    'Review cohort change' => trans('Review cohort change'),
    'Refresh cohort' => trans('Refresh cohort'),
    'Cohort history' => trans('Cohort history'),
    'Start another cohort decision' => trans('Start another cohort decision'),
    'Choose a published curriculum' => trans('Choose a published curriculum'),
    'Available cohorts' => trans('Available cohorts'),
    'Review change' => trans('Review change'),
    'Selected: {cohort} · {program}.' => trans('Selected: {cohort} · {program}.'),
    'Choose a curriculum above.' => trans('Choose a curriculum above.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The selected curriculum is already current. Choose another publication or return to the cohort.' => trans('The selected curriculum is already current. Choose another publication or return to the cohort.'),
    'Reason for cohort change' => trans('Reason for cohort change'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Enter a registrar reason of up to 1,000 characters.' => trans('Enter a registrar reason of up to 1,000 characters.'),
    'Choose a published curriculum first.' => trans('Choose a published curriculum first.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Refresh the cohort source before another review. Your selected curriculum and reason are retained.' => trans('Refresh the cohort source before another review. Your selected curriculum and reason are retained.'),
    'Back to cohort' => trans('Back to cohort'),
    'Published curricula' => trans('Published curricula'),
    '{cohort} · {program}' => trans('{cohort} · {program}'),
    ' · Current' => trans(' · Current'),
    'No published curricula on this page.' => trans('No published curricula on this page.'),
    'Confirm cohort change' => trans('Confirm cohort change'),
    'Before' => trans('Before'),
    'After' => trans('After'),
    'Confirm change' => trans('Confirm change'),
    'Revise change' => trans('Revise change'),
    'Protected cohort decisions' => trans('Protected cohort decisions'),
    'Recorded' => trans('Recorded'),
    'Unknown' => trans('Unknown'),
    'Cohort decisions' => trans('Cohort decisions'),
    'No cohort changes on this history page.' => trans('No cohort changes on this history page.'),
    'Earlier cohort receipts' => trans('Earlier cohort receipts'),
    'Academic year' => trans('Academic year'),
    'Revision' => trans('Revision'),
    'Earlier receipts' => trans('Earlier receipts'),
    'No earlier receipts on this page.' => trans('No earlier receipts on this page.'),
    'Back to cohort draft' => trans('Back to cohort draft'),
    'Back to accepted cohort decision' => trans('Back to accepted cohort decision'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Protected decisions retain their original labels. Reasons, actor details and raw events are excluded. Pages cover ten underlying pursuit decisions and can contain no cohort changes. Continuations retain their cutoff; the first page starts current discovery.' => trans('Protected decisions retain their original labels. Reasons, actor details and raw events are excluded. Pages cover ten underlying pursuit decisions and can contain no cohort changes. Continuations retain their cutoff; the first page starts current discovery.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Earlier receipts are separate original records, not reconstructed events. Their calendar labels may reflect current reference data. Modern protected decisions are excluded; a receipt page can be empty and still have a continuation.' => trans('Earlier receipts are separate original records, not reconstructed events. Their calendar labels may reflect current reference data. Modern protected decisions are excluded; a receipt page can be empty and still have a continuation.'),
    'Previous {list} page' => trans('Previous {list} page'),
    'Next {list} page' => trans('Next {list} page'),
    'Refresh {list} page' => trans('Refresh {list} page'),
    'Retry {list} page' => trans('Retry {list} page'),
    'First {list} page' => trans('First {list} page'),
    'Reading {list}…' => trans('Reading {list}…'),
    'This page is ready.' => trans('This page is ready.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    ' This browse reached fifty pages. Start from the first page or contact the records office.' => trans(' This browse reached fifty pages. Start from the first page or contact the records office.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This page is unavailable. Retry the same request or start from the first page. Refresh source before another review.' => trans('This page is unavailable. Retry the same request or start from the first page. Refresh source before another review.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This read failed. The accepted page remains displayed. Retry the same requested page.' => trans('This read failed. The accepted page remains displayed. Retry the same requested page.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This read failed. Retry the same page; no decision was submitted.' => trans('This read failed. Retry the same page; no decision was submitted.'),
];
