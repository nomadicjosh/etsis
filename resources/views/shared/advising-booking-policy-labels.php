<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    'title' => trans_html('Appointment booking policy'),
    'intro' => trans_html(
        'Configure institution-wide limits for new advising appointment times. '
        . 'Existing appointments and original retries retain their accepted rules.'
    ),
    'maximum_active' => trans_html('Maximum active appointments per program pursuit'),
    'notice_minutes' => trans_html('Minimum advance notice in minutes'),
    'horizon_days' => trans_html('Booking horizon in calendar days'),
    'student_class_mode' => trans_html('Published student class overlaps'),
    'advisor_teaching_mode' => trans_html('Published advisor teaching overlaps'),
    'class_allow' => trans_html('Allow overlaps'),
    'class_block' => trans_html('Block overlaps'),
    'class_help' => trans_html(
        'When blocked, new advising times must avoid published meetings for the student’s active classes. '
        . 'Classes without a published schedule cannot be checked. Existing appointments remain unchanged.'
    ),
    'teaching_help' => trans_html(
        'When blocked, new advising times must avoid the advisor’s published teaching meetings. '
        . 'Existing appointments remain unchanged.'
    ),
    'ranges' => trans_html(
        'Use 1–20 active appointments, 0–43,200 notice minutes and a 1–366-day horizon. '
        . 'Notice must be shorter than the horizon.'
    ),
    'reason' => trans_html('Reason for this policy change'),
    'review' => trans_html('Review booking policy'),
    'confirm' => trans_html('Confirm policy change'),
    'keep' => trans_html('Keep editing'),
    'refresh' => trans_html('Refresh current policy'),
    'defaults' => trans_html('Use default values'),
    'default_info' => trans_html('Default booking limits apply until your institution saves a policy.'),
    'history' => trans_html('Booking policy history'),
    'back' => trans_html('Back to booking policy'),
    'before' => trans_html('Current rules'),
    'after' => trans_html('Proposed rules'),
    'revision' => trans_html('Policy revision'),
    'saved' => trans_html('Your policy change was accepted. Current rules are shown below.'),
    'retry' => trans_html('Retry original request'),
    'find_receipt' => trans_html('Find a saved booking policy change'),
    'reference' => trans_html('Booking policy reference'),
    'check_receipt' => trans_html('Check saved booking policy change'),
    'loading_receipt' => trans_html('Checking the saved booking policy change…'),
    'saved_receipt' => trans_html('Saved booking policy change'),
    'original_rules' => trans_html('Original rules'),
    'receipt_failed' => trans_html('The saved policy change could not be verified. Check the reference and retry.'),
    'loading' => trans_html('Loading current appointment booking policy…'),
    'reviewing' => trans_html('Reviewing the current booking-policy draft…'),
    'saving' => trans_html('Saving the original reviewed booking-policy change…'),
    'pending' => trans_html('Recover the original booking-policy change before leaving or changing this workflow.'),
    'uncertain' => trans_html('The policy result is uncertain. Your original reviewed confirmation is locked. '
        . 'Check the saved change or retry the original request before making changes.'),
    'current_failed' => trans_html('The policy change was accepted, but current rules could not be loaded. '
        . 'Check the saved change or retry the original request to read the current policy.'),
    'refused' => trans_html('This policy change was refused or its source changed. Your draft is retained. '
        . 'Use Keep editing to load current rules, then review again before confirming.'),
    'load_failed' => trans_html('Current booking policy could not be loaded. Your previous view and draft '
        . 'are retained. Refresh or use Keep editing to try again.'),
    'review_failed' => trans_html('The policy draft could not be reviewed. Your values and reason are retained. '
        . 'Correct the draft and review again.'),
    'review_changed' => trans_html('Current policy changed. Your draft is retained. Refresh current policy '
        . 'before reviewing again.'),
    'retained' => trans_html('Current rules are loaded. Your unsaved values and reason are retained for comparison.'),
    'loading_history' => trans_html('Loading private booking-policy history…'),
    'refresh_history' => trans_html('Refresh booking policy history'),
    'history_failed' => trans_html('Booking-policy history could not be loaded. Your previous page and draft '
        . 'are retained. Refresh history or return to the policy to try again.'),
    'leave' => trans_html('Leave this unfinished booking-policy change? Your unsent draft will be discarded. '
        . 'Accepted policies and appointments stay saved.'),
    'changed' => trans_html('Your draft changed while the review loaded. Review the current draft again.'),
    'empty' => trans_html('No recorded booking policy changes on this page.'),
    'more' => trans_html('Older policy changes'),
    'previous' => trans_html('Newer policy changes'),
    'failure' => trans_html('Unable to complete the policy action. Your draft remains available.'),
    'denied' => trans_html('Booking policy access is unavailable. Reopen after your access is restored.'),
];
