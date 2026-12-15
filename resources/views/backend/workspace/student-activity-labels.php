<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'receipt_reference' => trans('Activity decision reference'),
    'receipt_find' => trans('Find activity receipt'),
    'receipt_check' => trans('Check saved activity decision'),
    'receipt_reading' => trans('Checking the recorded activity decision…'),
    'receipt_help' => trans('Save this reference to check the decision later from Activity history.'),
    'receipt_missing' => trans('The activity decision could not be confirmed. Check the reference or try again.'),
    'Unknown' => trans('Unknown'),
    'Active' => trans('Active'),
    'Inactive' => trans('Inactive'),
    'Initial activation at matriculation' => trans('Initial activation at matriculation'),
    'Observed current status' => trans('Observed current status'),
    'Registrar decision' => trans('Registrar decision'),
    'Hiatus' => trans('Hiatus'),
    'Return from hiatus' => trans('Return from hiatus'),
    'Activity history' => trans('Activity history'),
    'Review student activity' => trans('Review student activity'),
    'REGISTRAR DECISION' => trans('REGISTRAR DECISION'),
    'Back to student' => trans('Back to student'),
    'Accepted activity decision' => trans('Accepted activity decision'),
    'Activity decision recorded.' => trans('Activity decision recorded.'),
    'Accepted status' => trans('Accepted status'),
    'Effective date' => trans('Effective date'),
    'Current status at acceptance' => trans('Current status at acceptance'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This is the original accepted result. Current student activity is read separately; a later decision may control today.' => trans('This is the original accepted result. Current student activity is read separately; a later decision may control today.'),
    'Retry activity source' => trans('Retry activity source'),
    'Resume activity draft' => trans('Resume activity draft'),
    'Reading current student activity…' => trans('Reading current student activity…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Student activity changed during this read. Retry the source; your draft is retained.' => trans('Student activity changed during this read. Retry the source; your draft is retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Activity source could not be read. Retry this read; your draft and any accepted result are retained.' => trans('Activity source could not be read. Retry this read; your draft and any accepted result are retained.'),
    'Current student activity' => trans('Current student activity'),
    'Current status' => trans('Current status'),
    'As of' => trans('As of'),
    'Refresh current activity' => trans('Refresh current activity'),
    'Record another activity decision' => trans('Record another activity decision'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The accepted decision and current status are shown separately.' => trans('The accepted decision and current status are shown separately.'),
    'Review activity decision' => trans('Review activity decision'),
    'Active student record' => trans('Active student record'),
    'Reason for this decision' => trans('Reason for this decision'),
    'Choose a valid effective date today or earlier.' => trans('Choose a valid effective date today or earlier.'),
    'Enter a reason of up to 10,000 characters.' => trans('Enter a reason of up to 10,000 characters.'),
    'Today' => trans('Today'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Record when the status takes effect and why. Inactive students cannot add registrations. Existing courses, credits, charges, sign-in and employment stay connected.' => trans('Record when the status takes effect and why. Inactive students cannot add registrations. Existing courses, credits, charges, sign-in and employment stay connected.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Refresh student activity before another review. Your status, date and reason are retained.' => trans('Refresh student activity before another review. Your status, date and reason are retained.'),
    'Refresh student activity source' => trans('Refresh student activity source'),
    '{status} from {date}' => trans('{status} from {date}'),
    'Previously known on that date' => trans('Previously known on that date'),
    'Current status before' => trans('Current status before'),
    'Current status after' => trans('Current status after'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'A later effective decision continues to control today\'s status. This decision changes the earlier period only.' => trans('A later effective decision continues to control today\'s status. This decision changes the earlier period only.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Earlier history before tracking began is unknown. This decision retains its effective date, recording time and protected reason; it does not drop courses or reverse charges.' => trans('Earlier history before tracking began is unknown. This decision retains its effective date, recording time and protected reason; it does not drop courses or reverse charges.'),
    'Confirm activity decision' => trans('Confirm activity decision'),
    'Revise decision' => trans('Revise decision'),
    'Previous activity page' => trans('Previous activity page'),
    'Next activity page' => trans('Next activity page'),
    'Refresh activity page' => trans('Refresh activity page'),
    'Retry activity page' => trans('Retry activity page'),
    'First activity page' => trans('First activity page'),
    'Back to accepted activity decision' => trans('Back to accepted activity decision'),
    'Back to activity draft' => trans('Back to activity draft'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current status is read now. Accepted continuation pages retain their original history cutoff. First activity page starts current discovery. Protected reasons are not included.' => trans('Current status is read now. Accepted continuation pages retain their original history cutoff. First activity page starts current discovery. Protected reasons are not included.'),
    'Reading activity history…' => trans('Reading activity history…'),
    'Current status: {status}' => trans('Current status: {status}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Earlier history is unknown; an observation records the status seen when tracking began.' => trans('Earlier history is unknown; an observation records the status seen when tracking began.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This timeline starts with initial activation at matriculation.' => trans('This timeline starts with initial activation at matriculation.'),
    'Student activity decisions' => trans('Student activity decisions'),
    'Status' => trans('Status'),
    'Recorded' => trans('Recorded'),
    'Source' => trans('Source'),
    'No activity decisions have been recorded yet.' => trans('No activity decisions have been recorded yet.'),
    'Decisions on this page: {count}.' => trans('Decisions on this page: {count}.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    ' This browse reached fifty pages. Start from the first page or contact the records office.' => trans(' This browse reached fifty pages. Start from the first page or contact the records office.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This history cursor is unavailable. Retry it or start from the first page for current discovery.' => trans('This history cursor is unavailable. Retry it or start from the first page for current discovery.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Activity history could not be read. The accepted page remains displayed; retry the same requested page.' => trans('Activity history could not be read. The accepted page remains displayed; retry the same requested page.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Activity history could not be read. Retry the same page; no decision was submitted.' => trans('Activity history could not be read. Retry the same page; no decision was submitted.'),
];
