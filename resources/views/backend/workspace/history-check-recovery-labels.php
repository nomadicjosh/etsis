<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Record history check'),
    'person' => trans('Person profile'),
    'student' => trans('Student academic records'),
    'account' => trans('Student account'),
    'verified_title' => trans('Verified within this check'),
    'verified_help' => trans('The selected recorded sources matched their projections at the observed point.'),
    'history_gaps_title' => trans('Earlier history is incomplete'),
    'history_gaps_help' => trans(
        'Available evidence matched, but earlier observations or unrecorded components '
        . 'prevent a complete-history conclusion.'
    ),
    'observed_empty_title' => trans('No current academic records observed'),
    'observed_empty_help' => trans('An empty current observation does not establish a complete archive.'),
    'unverified_title' => trans('Unable to verify'),
    'unverified_help' => trans('A selected component needs an authorized operator review. No repair was attempted.'),
    'changed_title' => trans('Records changed during the check'),
    'changed_help' => trans('This is an incomplete observation. Review the record and deliberately run a new check.'),
    'limited_title' => trans('Check limit reached'),
    'limited_help' => trans(
        'This is an incomplete observation. Ask a trusted operator for a larger bounded command-line review.'
    ),
    'journal' => trans('Protected history'),
    'identity' => trans('Person identity'),
    'account_link' => trans('Account link'),
    'contact' => trans('Contact projection'),
    'addresses' => trans('Address projection'),
    'emergency_contacts' => trans('Emergency-contact projection'),
    'education' => trans('Education projection'),
    'unavailable' => trans('Verification source unavailable'),
    'student_identity' => trans('Student identity'),
    'academic_sources' => trans('Academic sources'),
    'account_identity' => trans('Account identity'),
    'balance' => trans('Balance projection'),
    'postings' => trans('Posting projection'),
    'result' => trans('Current check result'),
    'history' => trans('Previous history checks'),
    'previous_title' => trans('Previous checks'),
    'run' => trans('Run history check'),
    'new_run' => trans('Run a new history check'),
    'running' => trans('Checking selected sources…'),
    'loading' => trans('Loading previous history checks…'),
    'refresh' => trans('Refresh previous checks'),
    'retry' => trans('Retry previous checks read'),
    'previous' => trans('Previous checks page'),
    'older' => trans('Older checks'),
    'back' => trans('Back to record'),
    'empty' => trans('No previous checks for the current record routing on this page.'),
    'read_failed' => trans('Previous checks could not be read. Retry this exact page.'),
    'known_read_failed' => trans(
        'The check was acknowledged. Its result is kept here; retry only the previous-checks read.'
    ),
    'unknown' => trans('The check result is unknown. Read previous checks before starting a new observation.'),
    'observed' => trans(
        'These are recorded observations for the current routing. They do not identify which interrupted '
        . 'request was accepted. A new check is a separate observation.'
    ),
    'refused' => trans('The check could not be completed. Refresh previous checks before another observation.'),
    'outside' => trans('The earlier displayed observation is outside this first page and has been cleared.'),
    'limit' => trans('Return to the first checks page before continuing beyond fifty pages.'),
    'reference' => trans('Support reference: {reference}'),
    'observed_events' => trans('Observed {time} · {events} events checked (maximum {limit}).'),
    'previous_events' => trans('Observed {time} · {events} events checked.'),
    'count' => trans('{label}: {count}.'),
    'position' => trans('Observed stream position: {count}.'),
    'current_records' => trans('Current academic records checked: {count}.'),
    'expected_postings' => trans('Expected postings checked: {count}.'),
    'components' => trans('Components for review: {components}.'),
];
