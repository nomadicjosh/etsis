<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'receipt_find' => trans('Find a specialization receipt'),
    'receipt_reading' => trans('Checking the specialization decision…'),
    'receipt_heading' => trans('Recorded specialization decision'),
    'receipt_when' => trans('Decision {version} recorded on {date}.'),
    'receipt_assignment' => trans('{code} — {title} · {name} · Publication {version}'),
    'receipt_note' => trans('Refresh the pursuit to check whether this decision still applies.'),
    'receipt_reference' => trans('Specialization decision reference'),
    'receipt_check' => trans('Check saved specialization decision'),
    'receipt_missing' => trans('No decision could be verified for this reviewer and pursuit.'),
    'receipt_keep' => trans('Keep this reference privately for lookup in Specialization history.'),
    'Major' => trans('Major'),
    'Minor' => trans('Minor'),
    'Concentration' => trans('Concentration'),
    'Track' => trans('Track'),
    'Specialization' => trans('Specialization'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Required-major relationship: not recorded in this publication' => trans('Required-major relationship: not recorded in this publication'),
    'Requires major: {major}' => trans('Requires major: {major}'),
    'Required major: none' => trans('Required major: none'),
    'Student specializations' => trans('Student specializations'),
    'Back to report' => trans('Back to report'),
    'Back to student' => trans('Back to student'),
    'ONE PROGRAM PURSUIT' => trans('ONE PROGRAM PURSUIT'),
    'No specialization decision has been recorded.' => trans('No specialization decision has been recorded.'),
    '{code} · {title} · {year} · revision {revision}' => trans('{code} · {title} · {year} · revision {revision}'),
    'No specializations selected.' => trans('No specializations selected.'),
    'About {code}' => trans('About {code}'),
    'Requirements for {code}' => trans('Requirements for {code}'),
    'Accepted specialization selection' => trans('Accepted specialization selection'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This is the original accepted selection. Current choices are read separately and can reflect a later decision.' => trans('This is the original accepted selection. Current choices are read separately and can reflect a later decision.'),
    'Retry specialization source' => trans('Retry specialization source'),
    'Resume selection draft' => trans('Resume selection draft'),
    'Reading the retained curriculum…' => trans('Reading the retained curriculum…'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The specialization source could not be read. Retry this read; your choices, search, reason and any accepted result are retained.' => trans('The specialization source could not be read. Retry this read; your choices, search, reason and any accepted result are retained.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'The matriculation cohort changed after the recorded selection. Earlier choices remain retained. Review a new selection against this pursuit’s current cohort.' => trans('The matriculation cohort changed after the recorded selection. Earlier choices remain retained. Review a new selection against this pursuit’s current cohort.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This pursuit has no retained program publication. Review its matriculation cohort before selecting specializations. Today’s catalog is not used to invent earlier choices.' => trans('This pursuit has no retained program publication. Review its matriculation cohort before selecting specializations. Today’s catalog is not used to invent earlier choices.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This pursuit is closed. Its recorded selections and history remain available.' => trans('This pursuit is closed. Its recorded selections and history remain available.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Changing selections requires degree-assignment permission and student-record access.' => trans('Changing selections requires degree-assignment permission and student-record access.'),
    'Current specialization selection' => trans('Current specialization selection'),
    'Refresh current selections' => trans('Refresh current selections'),
    'Specialization history' => trans('Specialization history'),
    'Start another selection' => trans('Start another selection'),
    'Specialization selection recorded.' => trans('Specialization selection recorded.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Choose from this pursuit’s retained program publication. Later catalog edits preserve these choices. Degree requirements, credits and charges remain separate.' => trans('Choose from this pursuit’s retained program publication. Later catalog edits preserve these choices. Degree requirements, credits and charges remain separate.'),
    'Recorded selection' => trans('Recorded selection'),
    'Refresh specialization source' => trans('Refresh specialization source'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Your selection draft is retained. Current access or pursuit state does not permit a new review.' => trans('Your selection draft is retained. Current access or pursuit state does not permit a new review.'),
    'Offered specializations' => trans('Offered specializations'),
    'Review specialization selection' => trans('Review specialization selection'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    '{count} selected. Required {minimum}; maximum {maximum}. Selections on other pages are preserved.' => trans('{count} selected. Required {minimum}; maximum {maximum}. Selections on other pages are preserved.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    ' {kind}: {count} selected ({minimum}–{maximum} required/allowed).' => trans(' {kind}: {count} selected ({minimum}–{maximum} required/allowed).'),
    ' Select required majors for: {choices}.' => trans(' Select required majors for: {choices}.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    ' Some draft choices are no longer offered by this retained publication. Explicitly remove unavailable draft choices before reviewing.' => trans(' Some draft choices are no longer offered by this retained publication. Explicitly remove unavailable draft choices before reviewing.'),
    'Remove unavailable draft choices' => trans('Remove unavailable draft choices'),
    'Choices {start}–{end} of {count}' => trans('Choices {start}–{end} of {count}'),
    'No offered choices match this search.' => trans('No offered choices match this search.'),
    'Curriculum type: {kind}. {major}' => trans('Curriculum type: {kind}. {major}'),
    'Not recorded' => trans('Not recorded'),
    'Previous choices' => trans('Previous choices'),
    'More choices' => trans('More choices'),
    'Find an offered specialization' => trans('Find an offered specialization'),
    'Reason for this selection change' => trans('Reason for this selection change'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Use search text of up to 200 characters without control characters.' => trans('Use search text of up to 200 characters without control characters.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Choose offered specializations within the retained limits and enter a reason of up to 1,000 characters. Keep searches within 200 characters.' => trans('Choose offered specializations within the retained limits and enter a reason of up to 1,000 characters. Keep searches within 200 characters.'),
    'Program publication · {year} · revision {revision}' => trans('Program publication · {year} · revision {revision}'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Curriculum types were not required by this earlier publication.' => trans('Curriculum types were not required by this earlier publication.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Type limits, required majors and incompatible choices come from this retained publication.' => trans('Type limits, required majors and incompatible choices come from this retained publication.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'Refresh specialization source before another review. Your choices, search and reason are retained.' => trans('Refresh specialization source before another review. Your choices, search and reason are retained.'),
    'Confirm specialization selection' => trans('Confirm specialization selection'),
    'Before' => trans('Before'),
    'After' => trans('After'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This records curriculum choices and retains earlier decisions. Assigned requirements, credentials, coursework and charges keep their separate decisions.' => trans('This records curriculum choices and retains earlier decisions. Assigned requirements, credentials, coursework and charges keep their separate decisions.'),
    'Revise selection' => trans('Revise selection'),
    'Previous specialization history page' => trans('Previous specialization history page'),
    'Next specialization history page' => trans('Next specialization history page'),
    'Refresh specialization history page' => trans('Refresh specialization history page'),
    'Retry specialization history page' => trans('Retry specialization history page'),
    'First specialization history page' => trans('First specialization history page'),
    'Specialization selection history' => trans('Specialization selection history'),
    'Back to accepted selection' => trans('Back to accepted selection'),
    'Back to specializations' => trans('Back to specializations'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'These choices and labels are retained as recorded. Protected reasons and actors are excluded. Continuations retain their original cutoff; first-page discovery reads current history. Requirements assignments share this timeline.' => trans('These choices and labels are retained as recorded. Protected reasons and actors are excluded. Continuations retain their original cutoff; first-page discovery reads current history. Requirements assignments share this timeline.'),
    'Reading specialization history…' => trans('Reading specialization history…'),
    'Decision {version}' => trans('Decision {version}'),
    'Requirements assigned · {choice}' => trans('Requirements assigned · {choice}'),
    '{name} · Publication {version}' => trans('{name} · Publication {version}'),
    'Effective time' => trans('Effective time'),
    'Unknown' => trans('Unknown'),
    'Recorded' => trans('Recorded'),
    'No specialization decisions have been recorded.' => trans('No specialization decisions have been recorded.'),
    'Decisions on this page: {count}.' => trans('Decisions on this page: {count}.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    ' This browse reached fifty pages. Start from the first page or contact the records office.' => trans(' This browse reached fifty pages. Start from the first page or contact the records office.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'This history cursor is unavailable. Retry it or start from the first page.' => trans('This history cursor is unavailable. Retry it or start from the first page.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'History could not be read. The accepted page remains displayed; retry the same requested page.' => trans('History could not be read. The accepted page remains displayed; retry the same requested page.'),
    // phpcs:ignore Generic.Files.LineLength -- Keep the translated message together.
    'History could not be read. Retry this page; no selection was submitted.' => trans('History could not be read. Retry this page; no selection was submitted.'),
];
