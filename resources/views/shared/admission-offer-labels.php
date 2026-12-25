<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Admission offer'),
    'for_application' => trans('Admission offer for {application}'),
    'unsaved' => trans('Leave the unfinished admission offer form?'),
    'offer_status' => trans('Offer {status}'),
    'required' => trans('Applicant acceptance is required before matriculation.'),
    'optional' => trans('Applicant acceptance is optional under this offer’s policy.'),
    'deadline' => trans('Respond by: {date}'),
    'deadline_end' => trans('Respond by the end of {date}'),
    'reference' => trans('Offer confirmation reference'),
    'lookup' => trans('Find a saved offer confirmation'),
    'check' => trans('Check saved offer confirmation'),
    'checking' => trans('Checking the saved offer confirmation…'),
    'not_found' => trans('The offer confirmation could not be verified. Check the reference or try again.'),
    'original' => trans('Original offer confirmation'),
    'current_offer' => trans('Current application offer'),
    'original_help' => trans('Check the current offer above for any later changes.'),
    'recorded_issue' => trans('Offer issued'),
    'recorded_accept' => trans('Offer accepted'),
    'recorded_decline' => trans('Offer declined'),
    'recorded_cancel' => trans('Offer cancelled'),
    'loading' => trans('Loading admission offer…'),
    'load_error' => trans('The offer could not be loaded. Retry this application’s offer.'),
    'retry_read' => trans('Retry admission offer read'),
    'refresh' => trans('Refresh admission offer'),
    'refresh_error' => trans(
        'The current offer is unavailable. Your draft is retained; refresh before reviewing again.'
    ),
    'refreshed' => trans('Offer refreshed. Review the current details before confirming another action.'),
    'replaced_action' => trans('The offer changed. Read the current letter before choosing a new action.'),
    'unavailable_action' => trans('This action is no longer available. The current offer is shown.'),
    'no_offer' => trans('No current offer has been issued.'),
    'not_accepted' => trans('An offer becomes available after the admissions decision.'),
    'entry_review' => trans(
        'Admissions must review the changed intake before this offer can be used. Contact admissions for help.'
    ),
    'withdrawal' => trans(
        'A withdrawal request is awaiting review. Resolve it before issuing or responding to an offer.'
    ),
    'accepted_next' => trans(
        'Your acceptance is recorded. Contact admissions for the next steps toward creating your student record.'
    ),
    'declined_next' => trans('Your decline is recorded. Contact admissions if you want to discuss your options.'),
    'cancelled_next' => trans('Contact admissions to ask about a replacement offer.'),
    'closed' => trans('This offer is no longer open for a response. Contact admissions for help.'),
    'issue' => trans('Issue admission offer'),
    'accept' => trans('Accept offer'),
    'decline' => trans('Decline offer'),
    'cancel' => trans('Cancel offer'),
    'letter_title' => trans('Letter title'),
    'letter' => trans('Offer letter'),
    'response_deadline' => trans('Response deadline'),
    'deadline_help' => trans(
        'The deadline is optional and includes the full day in the institution’s timezone. '
        . 'A replacement keeps the earlier letter and responses in history.'
    ),
    'policy_help' => trans('The review shows the acceptance policy for this offer.'),
    'reason' => trans('Reason'),
    'response_reason' => trans('Documented response and reason'),
    'staff_response' => trans(
        'Record an applicant’s response received outside the portal. '
        . 'History identifies this as a staff-recorded response.'
    ),
    'owner_response' => trans(
        'Review your response before confirming it. This does not withdraw your application or create a student record.'
    ),
    'review' => trans('Review'),
    'reviewing' => trans('Preparing your review…'),
    'comparison' => trans('Review before confirming'),
    'action' => trans('Action: {action}.'),
    'revise' => trans('Revise'),
    'confirm' => trans('Confirm'),
    'ready' => trans('Review ready. Confirm to save.'),
    'review_error' => trans('Review could not be completed. Check the details and try again.'),
    'saved' => trans('Admission offer updated.'),
    'issue_button' => trans('Issue offer'),
    'replace' => trans('Replace offer'),
    'staff_accept' => trans('Record acceptance'),
    'staff_decline' => trans('Record decline'),
    'policy' => trans('Admissions policy'),
];
