<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'review_earlier' => trans('Review earlier coursework'),
    'assignment_reference' => trans('Program assignment or change reference'),
    'assignment_find' => trans('Find assignment or change receipt'),
    'assignment_check' => trans('Check saved assignment or change'),
    'assignment_help' => trans('Save this reference to find your decision later under Student programs.'),
    'assignment_recorded' => trans('Additional program assigned'),
    'change_recorded' => trans('Program replacement recorded'),
    'assignment_original' => trans('This is the original decision. Return to the student to check current programs.'),
    'assignment_previous' => trans('The new program became primary and the former pursuit closed at that time.'),
    'assignment_back' => trans('Back to student'),
    'receipt_reference' => trans('Program decision reference'),
    'receipt_find' => trans('Find program decision receipt'),
    'receipt_check' => trans('Check saved program decision'),
    'receipt_reading' => trans('Checking the recorded program decision…'),
    'receipt_help' => trans('Save this reference for the corresponding status or primary-program history.'),
    'change_recorded' => trans('This decision opened the new pursuit and closed the former pursuit.'),
    'receipt_missing' => trans('The program decision could not be confirmed. Check the reference or try again.'),
    'Active' => trans('Active'),
    'Closed' => trans('Closed'),
    'Unknown' => trans('Unknown'),
    'Initial primary program' => trans('Initial primary program'),
    'Observed existing state' => trans('Observed existing state'),
    'Primary-program selection' => trans('Primary-program selection'),
    'Program assignment' => trans('Program assignment'),
    'Program replacement' => trans('Program replacement'),
    'Program status decision' => trans('Program status decision'),
    'Catalog cohort decision' => trans('Catalog cohort decision'),
    'Primary-program history' => trans('Primary-program history'),
    'Program status history' => trans('Program status history'),
    'REGISTRAR DECISION' => trans('REGISTRAR DECISION'),
    'Back to student' => trans('Back to student'),
    'Accepted program decision' => trans('Accepted program decision'),
    'Program decision recorded.' => trans('Program decision recorded.'),
    'Accepted primary program' => trans('Accepted primary program'),
    'Effective time' => trans('Effective time'),
    'Accepted status' => trans('Accepted status'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This is the original accepted result. Current pursuit status and primary selection are read separately; later decisions may differ.' => trans('This is the original accepted result. Current pursuit status and primary selection are read separately; later decisions may differ.'),
    'Retry program source' => trans('Retry program source'),
    'Resume program draft' => trans('Resume program draft'),
    'Reading current program decisions…' => trans('Reading current program decisions…'),
    'Compare current program decision' => trans('Compare current program decision'),
    'The current program decision could not be read. Try the same comparison again.' => trans(
        'The current program decision could not be read. Try the same comparison again.'
    ),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Program decisions changed during this read. Retry the source; your reason is retained.' => trans('Program decisions changed during this read. Retry the source; your reason is retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Program source could not be read. Retry this read; your reason and any accepted result are retained.' => trans('Program source could not be read. Retry this read; your reason and any accepted result are retained.'),
    'Selected pursuit' => trans('Selected pursuit'),
    'Current pursuit status' => trans('Current pursuit status'),
    'Current primary program' => trans('Current primary program'),
    'This pursuit is primary' => trans('This pursuit is primary'),
    'This pursuit is not primary' => trans('This pursuit is not primary'),
    'As of' => trans('As of'),
    'Current program decisions' => trans('Current program decisions'),
    'Refresh current program decisions' => trans('Refresh current program decisions'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The accepted decision and current program decisions are shown separately.' => trans('The accepted decision and current program decisions are shown separately.'),
    'Review primary selection' => trans('Review primary selection'),
    'Review program status' => trans('Review program status'),
    'Reason for this program decision' => trans('Reason for this program decision'),
    'Enter a reason of up to 10,000 characters.' => trans('Enter a reason of up to 10,000 characters.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Requested decision: make this active pursuit primary.' => trans('Requested decision: make this active pursuit primary.'),
    'Requested decision: close this pursuit.' => trans('Requested decision: close this pursuit.'),
    'Requested decision: reopen this pursuit.' => trans('Requested decision: reopen this pursuit.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This decision preserves the person, original institutional entry term, other pursuits, coursework, degree requirements and charges. Closing a pursuit does not record graduation or withdraw courses.' => trans('This decision preserves the person, original institutional entry term, other pursuits, coursework, degree requirements and charges. Closing a pursuit does not record graduation or withdraw courses.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Refresh the program source before another review. Your selected pursuit, intended action and reason are retained.' => trans('Refresh the program source before another review. Your selected pursuit, intended action and reason are retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The requested action is unavailable in the current state. A primary pursuit must remain active. Review current decisions or return to the student.' => trans('The requested action is unavailable in the current state. A primary pursuit must remain active. Review current decisions or return to the student.'),
    'Refresh program source' => trans('Refresh program source'),
    'Before' => trans('Before'),
    'After' => trans('After'),
    'Effective date' => trans('Effective date'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Earlier history before tracking began is unknown. This decision retains its recording time and protected reason.' => trans('Earlier history before tracking began is unknown. This decision retains its recording time and protected reason.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The existing recorded history is retained with this decision.' => trans('The existing recorded history is retained with this decision.'),
    'Confirm primary selection' => trans('Confirm primary selection'),
    'Confirm program status' => trans('Confirm program status'),
    'Revise decision' => trans('Revise decision'),
    'Previous program history page' => trans('Previous program history page'),
    'Next program history page' => trans('Next program history page'),
    'Refresh program history page' => trans('Refresh program history page'),
    'Retry program history page' => trans('Retry program history page'),
    'First program history page' => trans('First program history page'),
    'Back to accepted program decision' => trans('Back to accepted program decision'),
    'Back to program draft' => trans('Back to program draft'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Current decisions are read now. Continuation pages retain their original history cutoff. First program history page starts current discovery. Protected reasons are not included.' => trans('Current decisions are read now. Continuation pages retain their original history cutoff. First program history page starts current discovery. Protected reasons are not included.'),
    'Reading program history…' => trans('Reading program history…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Earlier history is unknown; the observation records the state seen when tracking began.' => trans('Earlier history is unknown; the observation records the state seen when tracking began.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This timeline includes the recorded initial decision.' => trans('This timeline includes the recorded initial decision.'),
    'Retained assignment: {program} · {term}' => trans('Retained assignment: {program} · {term}'),
    'Retained cohort: {year}, revision {revision}.' => trans('Retained cohort: {year}, revision {revision}.'),
    'Source' => trans('Source'),
    'Program' => trans('Program'),
    'Status or catalog' => trans('Status or catalog'),
    'Recorded' => trans('Recorded'),
    'Catalog {year}, revision {revision} · {program}' => trans('Catalog {year}, revision {revision} · {program}'),
    'No program decisions have been recorded yet.' => trans('No program decisions have been recorded yet.'),
    'Decisions on this page: {count}.' => trans('Decisions on this page: {count}.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    ' This browse reached fifty pages. Start from the first page or contact the records office.' => trans(' This browse reached fifty pages. Start from the first page or contact the records office.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This history cursor is unavailable. Retry it or start from the first page for current discovery.' => trans('This history cursor is unavailable. Retry it or start from the first page for current discovery.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Program history could not be read. The accepted page remains displayed; retry the same requested page.' => trans('Program history could not be read. The accepted page remains displayed; retry the same requested page.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Program history could not be read. Retry the same page; no decision was submitted.' => trans('Program history could not be read. Retry the same page; no decision was submitted.'),
];
