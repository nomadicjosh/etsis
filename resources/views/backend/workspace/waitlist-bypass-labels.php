<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'enrollment_history' => trans('Review this bypass in enrollment history'),
    'back_receipt' => trans('Back to saved waitlist bypass'),
    'receipt_find' => trans('Find a saved waitlist bypass'),
    'receipt_reference' => trans('Waitlist bypass reference'),
    'receipt_check' => trans('Check saved waitlist bypass'),
    'receipt_loading' => trans('Checking the saved waitlist bypass…'),
    'receipt_missing' => trans('No saved waitlist bypass matches that reference.'),
    'receipt_failed' => trans('The saved waitlist bypass could not be checked. Try checking again.'),
    'receipt_saved' => trans('Original waitlist bypass verified.'),
    'title' => trans('Waitlist priority bypass'),
    'open' => trans('Review priority bypass'),
    'reason_label' => trans('Institutional reason for this bypass'),
    'review' => trans('Review bypass and registration'),
    'confirm' => trans('Confirm bypass and register'),
    'revise' => trans('Revise reason'),
    'refresh' => trans('Refresh bypass review'),
    'back_queue' => trans('Back to queue'),
    'success' => trans('Registration completed with the reviewed waitlist bypass.'),
    'help' => trans(
        'Register this later request ahead of earlier waiting requests for a documented institutional reason. '
        . 'Earlier requests keep their places. Normal registration eligibility, capacity and charges still apply.',
    ),
    'review_help' => trans(
        'Check the selected student, section, charges and reason. This review expires after twenty minutes '
        . 'and reserves no seat. A changed queue, registration source or price requires a fresh review.',
    ),
    'student' => trans('Student (current)'),
    'section' => trans('Section'),
    'course' => trans('Course'),
    'credits' => trans('Academic credits'),
    'earlier' => trans('Earlier waiting requests'),
    'charges' => trans('Registration charges'),
    'new_charge' => trans('New charge'),
    'not_due' => trans('Already assessed; no new charge'),
    'seats' => trans('Available seats'),
    'total' => trans('Total new charges'),
    'reason' => trans('Reason'),
    'checks' => trans('Registration checks'),
    'priority_notice' => trans('This review explicitly requests an exception to waitlist priority.'),
    'blocked' => trans('Resolve the listed registration, seat or pricing issues, then refresh this review.'),
    'loading_review' => trans('Checking this waitlist request, registration eligibility and charges…'),
    'review_failed' => trans('The bypass review could not be read. Refresh this same reason and request to try again.'),
    'fresh' => trans(
        'The queue or registration details changed. Refresh this bypass review and compare the current effects.'
    ),
    'pending' => trans('Resolve the original bypass registration before changing or leaving this workflow.'),
    'original_result' => trans(
        'This is the original accepted registration result. Later drops and queue changes remain separate facts. '
        . 'Back to queue reads the current requests; it does not repeat the registration.'
    ),
    'unavailable' => trans('Unavailable'),
    'history' => trans('Bypass decision history'),
    'refresh_history' => trans('Refresh bypass history'),
    'loading_history' => trans('Loading recorded bypass decisions…'),
    'empty_history' => trans('No waitlist bypass decisions are recorded for this section.'),
    'history_help' => trans(
        'Recorded reasons and registration references remain unchanged after later queue changes or drops. '
        . 'Student names and institutional IDs below are current. '
        . 'Access to this history does not grant profile access.',
    ),
    'recorded_at' => trans('Recorded decision time'),
    'actor' => trans('Recorded by'),
    'actor_unknown' => trans('Unavailable account'),
    'enrollment' => trans('Accepted registration reference'),
    'older' => trans('Older bypass decisions'),
    'newer' => trans('Newer bypass decisions'),
];
