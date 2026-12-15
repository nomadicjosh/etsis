<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'reference' => trans('Answer change reference'),
    'reference_help' => trans('Save this reference to check the original action after leaving this page.'),
    'find' => trans('Find answer change receipt'),
    'check' => trans('Check saved answer change'),
    'checking' => trans('Checking the original answer change…'),
    'missing' => trans('This change could not be confirmed. Check the reference or try again later.'),
    'requested_receipt' => trans('Correction request recorded'),
    'cancelled_receipt' => trans('Correction request closed'),
    'submitted_receipt' => trans('Revised answers submitted'),
    'leave' => trans('Leave the unfinished answer changes?'),
    'open' => trans('Application answers'),
    'loading' => trans('Loading retained answers…'),
    'load_failed' => trans('Could not load the answers. Try Application answers again.'),
    'accepted_reload' => trans('Your changes were saved. Reload Application answers before starting another change.'),
    'retained_form' => trans('Submitted intake: {term}. Earlier answers remain in history. '
        . 'The original form and its conditions are used for revisions.'),
    'unknown_submission' => trans('The original submission was not recorded. These retained answers are available '
        . 'for reading; contact admissions about corrections.'),
    'current' => trans('Current answers'),
    'original' => trans('Original submission'),
    'revision' => trans('Revision {number} · {date}'),
    'version' => trans('Answer version'),
    'corrections' => trans('Corrections requested'),
    'blocked' => trans('Contact admissions to review the correction request for your current account.'),
    'revise' => trans('Revise answers'),
    'request' => trans('Request corrections'),
    'close' => trans('Close request'),
    'pending_withdrawal' => trans('Resolve the pending withdrawal request before changing application answers.'),
    'limit' => trans('This application has reached the online revision limit. '
        . 'Contact admissions to review further corrections.'),
    'staff_required' => trans('Admissions must request corrections before you can revise these answers. '
        . 'Contact admissions if something needs changing.'),
    'instructions' => trans('Instructions for the applicant'),
    'reason' => trans('Reason for this change'),
    'submit_help' => trans('Submit only the corrections you intend. Earlier answers remain available; '
        . 'your person, program and entry term stay the same.'),
    'request_help' => trans('The applicant will see these instructions. Admissions decisions pause '
        . 'until the answers are resubmitted or you close the request.'),
    'close_help' => trans('Closing this request leaves all submitted answers unchanged.'),
    'review' => trans('Review changes'),
    'reviewing' => trans('Preparing your review…'),
    'before_confirm' => trans('Review before confirming'),
    'edit' => trans('Edit changes'),
    'resubmit' => trans('Resubmit answers'),
    'send' => trans('Send request'),
    'saving' => trans('Saving your changes…'),
    'submitted' => trans('Revised answers submitted.'),
    'request_updated' => trans('Correction request updated.'),
    'definite' => trans('The reviewed context changed. Edit the retained changes and review them again.'),
    'review_failed' => trans('Could not prepare the review. Your changes are still shown.'),
    'ready' => trans('Review ready. Confirm to save.'),
    'changed' => trans('Your answers or instructions changed while the review loaded. '
        . 'Review the current changes again.'),
];
