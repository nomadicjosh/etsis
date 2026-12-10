<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'receipt_find' => trans('Find saved certification'),
    'receipt_check' => trans('Check saved certification'),
    'receipt_reference' => trans('Class certification reference'),
    'receipt_failed' => trans('Could not read a saved certification. Check the reference and try again.'),

    'title' => trans('Class grade certification'),
    'roster' => trans('Class final grades'),
    'student' => trans('Student (current identity)'),
    'institutional_id' => trans('Institutional ID (current)'),
    'course' => trans('Recorded course'),
    'registration' => trans('Registration'),
    'grade' => trans('Final grade'),
    'attempted' => trans('Attempted credits'),
    'completed' => trans('Earned credits'),
    'readiness' => trans('Readiness'),
    'not_recorded' => trans('Not recorded'),
    'staff' => trans('Staff registered'),
    'self' => trans('Self registered'),
    'withdrawn' => trans('Withdrawn'),
    'missing' => trans('Missing'),
    'unrecorded' => trans('Retained history is missing'),
    'pending_grade' => trans('Grade correction pending'),
    'grade_needed' => trans('Final grade needed'),
    'posted' => trans('Posted'),
    'scope' => trans(
        'Includes current standard enrollments and withdrawals, up to fifty. '
        . 'Auditors, early drops and cancelled registrations are excluded. Certification retains this review; '
        . 'later grade corrections remain available. Names and institutional IDs shown here are current values.'
    ),
    'form' => trans('Certify class grades'),
    'reason' => trans('Certification reason'),
    'acknowledgement' => trans(
        'I acknowledge that earlier course, offering or grading history is incomplete. '
        . 'This certification covers the recorded facts shown here.'
    ),
    'review' => trans('Review certification'),
    'ready' => trans('Every covered student has a retained final grade.'),
    'blocked' => trans(
        'Certification is blocked. Resolve missing grades, unrecorded history or pending corrections. '
        . 'An empty class cannot be certified.'
    ),
    'matches' => trans('Certification {version} matches the current recorded grades and roster.'),
    'previous' => trans(
        'The previous certification remains retained. Current grades or the roster have changed, '
        . 'or readiness is incomplete.'
    ),
    'refresh' => trans('Refresh readiness'),
    'history' => trans('Certification history'),
    'back_section' => trans('Back to section'),
    'loading' => trans('Loading protected class certification evidence…'),
    'retry_read' => trans('Retry certification read'),
    'read_failed' => trans('Class certification evidence could not be read. Retry this request or return.'),
    'retry_review' => trans('Retry certification review'),
    'review_loading' => trans('Checking the current class grades and certification instruction…'),
    'review_failed' => trans('The certification review could not be read. Retry the same instruction or revise it.'),
    'changed' => trans('Class certification evidence changed or is incomplete. Refresh readiness and review again.'),
    'pending' => trans('Resolve the original class certification before changing or leaving this workflow.'),
    'review_title' => trans('Review class grade certification'),
    'review_reason' => trans('Reason: {reason}'),
    'gaps_confirmed' => trans('Earlier-history gaps acknowledged.'),
    'expiry' => trans('This review expires after twenty minutes. Changed grades or roster require a new review.'),
    'revise' => trans('Revise certification'),
    'confirm' => trans('Confirm certification'),
    'recorded' => trans('Class grade certification recorded.'),
    'show_receipt' => trans('Show original certification receipt'),
    'return_failed' => trans('The certification was recorded. Open its history or refresh readiness separately.'),
    'original' => trans(
        'Certification {version} confirms the original instruction. Later grades or certifications may already exist. '
        . 'Read current readiness separately.'
    ),
    'history_title' => trans('Class grade certification history'),
    'history_help' => trans(
        'Each certification is a retained review. Later roster or grade changes do not rewrite it. '
        . 'Archived roster details require student-record and audit access.'
    ),
    'certification' => trans('Certification {version}'),
    'metadata' => trans('{date} · {count} students'),
    'open_roster' => trans('Open retained roster'),
    'empty' => trans('No class certifications have been recorded.'),
    'previous_page' => trans('Previous page'),
    'next_page' => trans('Next page'),
    'refresh_history' => trans('Refresh certification history page'),
    'back_readiness' => trans('Back to readiness'),
    'detail_title' => trans('{section} · Certification {version}'),
    'observed' => trans('Observed {date}. Reason: {reason}'),
    'detail_help' => trans(
        'Grades, credit quantities and course labels are retained from the reviewed record. '
        . 'Student names and institutional IDs are current values; this roster may include later early drops.'
    ),
    'back_history' => trans('Back to certification history'),
    'limit' => trans(
        'The certification history page limit was reached. Reopen certification for further bounded work.'
    ),
];
