<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Academic advisors'),
    'receipt_reference' => trans('Advisor assignment reference'),
    'receipt_check' => trans('Check saved advisor assignment'),
    'receipt_find' => trans('Find saved advisor assignment'),
    'receipt_title' => trans('Saved advisor assignment'),
    'receipt_failed' => trans('Could not read a saved advisor assignment. Check the reference and try again.'),
    'receipt_current' => trans('Read current advisor assignments'),
    'receipt_help' => trans(
        'These are the original relationships and dates. Advisor names are current directory labels.'
    ),
    'context' => trans('Student program'),
    'intro' => trans(
        'Choose one primary advisor at a time, with additional advisors where needed. Dates are '
        . 'inclusive. Active assigned advisors can read this current pursuit\'s program and degree '
        . 'progress.'
    ),
    'help' => trans(
        'End the previous primary assignment before the new one starts. Removing a saved row records a '
        . 'correction; earlier facts stay in history.'
    ),
    'historical' => trans(
        'This is a historical pursuit. Its recorded assignments remain available; new advising changes '
        . 'belong to the current primary pursuit.'
    ),
    'advisor' => trans('Advisor'),
    'primary' => trans('Primary'),
    'additional' => trans('Additional'),
    'through' => trans('through'),
    'open' => trans('open'),
    'type' => trans('Advisor type'),
    'primary_option' => trans('Primary advisor'),
    'additional_option' => trans('Additional advisor'),
    'start' => trans('Starts on'),
    'end' => trans('Ends on'),
    'remove' => trans('Remove assignment'),
    'empty' => trans('No advisor assignments are recorded for this pursuit.'),
    'reason' => trans('Reason for change'),
    'add' => trans('Add advisor'),
    'review' => trans('Review changes'),
    'history' => trans('Assignment history'),
    'back_programs' => trans('Back to programs'),
    'find' => trans('Find a faculty or staff member'),
    'search' => trans('Search'),
    'choose' => trans('Choose advisor'),
    'no_candidates' => trans('No eligible advisors match this search.'),
    'previous_candidates' => trans('Previous advisors'),
    'more_candidates' => trans('More advisors'),
    'back' => trans('Back to assignments'),
    'before' => trans('Before'),
    'after' => trans('After'),
    'no_before' => trans('No recorded assignments.'),
    'clear' => trans('Clear the current assignment list.'),
    'scope' => trans(
        'Only current dated assignments under the student\'s current primary pursuit provide advising '
        . 'access. Earlier academic work and registrar editing rights remain separate.'
    ),
    'keep' => trans('Keep editing'),
    'confirm' => trans('Confirm changes'),
    'decision' => trans('Decision'),
    'no_history' => trans('No advisor history has been recorded for this pursuit.'),
    'previous_history' => trans('Previous history'),
    'more_history' => trans('More history'),
    'refresh' => trans('Refresh advisor assignments'),
    'retry_read' => trans('Retry assignment read'),
    'loading' => trans('Loading current advisor assignments…'),
    'reading' => trans('Loading the selected advising records…'),
    'read_failed' => trans('The advising records could not be read. Retry this read or return to assignments.'),
    'reviewing' => trans('Reviewing the proposed advisor assignments…'),
    'review_failed' => trans(
        'The assignments could not be reviewed. Refresh current assignments, retain your proposal and '
        . 'review again.'
    ),
    'changed' => trans('Your draft changed while the review loaded. Review the current draft again.'),
    'refused' => trans(
        'The reviewed context changed. Keep editing to refresh current assignments and review the '
        . 'retained proposal again.'
    ),
    'refresh_failed' => trans(
        'Current assignments could not be refreshed. Your proposal is retained; refresh before reviewing '
        . 'again.'
    ),
    'current' => trans('Current recorded assignments'),
    'proposed' => trans('Your proposed assignments'),
    'matched' => trans(
        'Current assignments match your proposal. No new assignment decision is needed; discard the '
        . 'remaining draft when ready.'
    ),
    'saving' => trans('Saving the original academic decision…'),
    'retry' => trans('Retry original academic decision'),
    'uncertain' => trans(
        'The result is uncertain. The original reviewed decision is locked. Retry it before revising or '
        . 'selecting new work.'
    ),
    'accepted_read_failed' => trans(
        'The advisor decision was saved, but current assignments could not be read. Retry the original '
        . 'decision to recover the current record.'
    ),
    'saved' => trans('Advisor assignments saved. Review the current record below.'),
    'pending' => trans('Recover the original advisor decision before leaving or changing this workflow.'),
    'denied' => trans('Private academic decision details have been cleared because access is unavailable.'),
    'leave' => trans('Discard the unsaved advisor assignment proposal and leave this workflow?'),
    'discard' => trans('Discard assignment draft'),
    'discard_question' => trans('Discard the unsaved advisor assignment proposal and reason?'),
    'discarded' => trans('The unsaved advisor assignment proposal was discarded.'),
];
