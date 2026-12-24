<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'policy_find' => trans('Find a saved waitlist policy decision'),
    'policy_reference' => trans('Waitlist policy decision reference'),
    'policy_check' => trans('Check saved waitlist policy'),
    'policy_receipt_title' => trans('Original waitlist policy decision'),
    'policy_receipt_loading' => trans('Checking the saved waitlist policy…'),
    'policy_receipt_missing' => trans('No saved waitlist policy matches that reference.'),
    'policy_receipt_failed' => trans('The saved waitlist policy could not be checked. Try checking again.'),
    'eyebrow' => trans('SECTION WAITLIST'),
    'queue' => trans('Section waitlist'),
    'queue_loading' => trans('Loading accepted requests…'),
    'queue_retry' => trans('Retry waitlist page'),
    'queue_failed' => trans('This waitlist page could not be read. Retry the same page.'),
    'queue_refresh' => trans('Refresh waitlist'),
    'queue_empty' => trans('No active waitlist requests.'),
    'queue_summary' => trans(
        '{state} · {count} waiting · {seats} available seats. Names and institutional IDs are current.'
    ),
    'explanation' => trans(
        'Places are ordered by accepted server decisions. Joining records interest without enrollment or charges. '
        . 'Registration requires your turn, an available seat and the normal eligibility-and-fee confirmation. '
        . 'Existing places keep their priority when new requests are disabled.'
    ),
    'allowed' => trans('New requests allowed'),
    'disabled' => trans('New requests disabled'),
    'order' => trans('Accepted waitlist order'),
    'place' => trans('Place'),
    'student' => trans('Student (current)'),
    'institutional_id' => trans('Institutional ID (current)'),
    'action' => trans('Action'),
    'register_oldest' => trans('Review registration for oldest request'),
    'waiting_seat' => trans('Waiting for a seat'),
    'earlier_priority' => trans('Earlier requests have priority'),
    'remove' => trans('Review removal'),
    'previous' => trans('Previous waitlist page'),
    'next' => trans('Next waitlist page'),
    'back_section' => trans('Back to section'),
    'back_history' => trans('Back to bypass history'),
    'check_privacy' => trans('Check directory privacy'),
    'back_queue' => trans('Back to queue'),
    'current_queue' => trans('View current waitlist'),
    'page_limit' => trans(
        'The page limit was reached. Refresh to start again or contact the registrar.'
    ),
    'policy' => trans('Waitlist policy'),
    'policy_title' => trans('Section waitlist policy'),
    'policy_loading' => trans('Loading this section’s policy…'),
    'policy_retry' => trans('Retry section policy'),
    'policy_failed' => trans('This section policy could not be read. Retry to continue with your retained draft.'),
    'policy_reload' => trans('Reload section policy'),
    'policy_refresh' => trans('Refresh policy review'),
    'policy_existing' => trans(
        '{count} existing requests. This setting belongs to this section. Other sections keep their own settings.'
    ),
    'availability' => trans('Section availability'),
    'enabled' => trans('Allow waitlisting for this section'),
    'maximum' => trans('Maximum active requests'),
    'policy_decision' => trans('Policy decision'),
    'policy_reason' => trans('Reason for this section policy'),
    'policy_review' => trans('Review waitlist policy'),
    'policy_review_title' => trans('Review section waitlist policy'),
    'policy_confirm' => trans('Confirm waitlist policy'),
    'policy_revise' => trans('Revise policy'),
    'policy_view' => trans('View policy'),
    'policy_saved' => trans('Section waitlist policy recorded.'),
    'current_policy' => trans('Current section policy:'),
    'proposed_policy' => trans('Proposed section policy:'),
    'allow' => trans('Allow'),
    'disable' => trans('Disable new'),
    'policy_summary' => trans(
        '{state} waitlist requests · limit {limit} · first accepted, first served. '
        . 'Existing requests retain their priority.'
    ),
    'policy_original' => trans(
        'This confirms the original policy decision. Later policy and queue changes remain separate facts. '
        . 'View policy reads the current settings without repeating the decision.'
    ),
    'policy_limit' => trans(
        'This policy needs a registrar review before further changes. '
        . 'Existing waiting requests can still be resolved.'
    ),
    'remove_title' => trans('Remove waitlist request'),
    'remove_reason' => trans('Reason for removing this request'),
    'remove_review' => trans('Review waitlist removal'),
    'remove_confirm' => trans('Confirm waitlist change'),
    'remove_revise' => trans('Revise reason'),
    'remove_refresh' => trans('Refresh removal review'),
    'remove_person' => trans('Remove request for {name}'),
    'remove_effect' => trans('This closes the selected waiting request and preserves its history.'),
    'remove_reference' => trans('Waitlist removal reference'),
    'remove_entry_reference' => trans('Original request reference'),
    'remove_reference_help' => trans(
        'Keep this reference to reopen the receipt from this section’s waitlist. '
        . 'It does not prove the removal was saved.'
    ),
    'remove_find' => trans('Find saved waitlist removal'),
    'remove_check' => trans('Check saved waitlist removal'),
    'remove_checking' => trans('Reading the original removal confirmation…'),
    'remove_check_uncertain' => trans(
        'The saved removal could not be verified yet. Check again or retry the original request.'
    ),
    'remove_read_failed' => trans(
        'The saved removal could not be read. Check the same reference to retry.'
    ),
    'remove_not_found' => trans('No saved removal matches this section and account.'),
    'remove_back_lookup' => trans('Back to removal receipt lookup'),
    'remove_saved' => trans('Waitlist change recorded.'),
    'remove_original' => trans(
        'This confirms removal of the original selected request. A later request keeps its own priority and history. '
        . 'View current waitlist reads the current queue without repeating the removal.'
    ),
    'credits' => trans('Academic credits for this registration: {credits}'),
    'expires' => trans('This review expires in twenty minutes.'),
    'pending' => trans('Resolve the original waitlist decision before changing or leaving this workflow.'),
    'review_loading' => trans('Checking the selected waitlist decision and current queue…'),
    'review_failed' => trans('This waitlist review could not be read. Refresh the same decision to try again.'),
    'fresh' => trans('The waitlist details changed. Refresh this review and compare the current effects.'),
    'saved' => trans('The original waitlist decision was saved. Its result is retained.'),
    'history_retry' => trans('Retry bypass history page'),
    'history_failed' => trans('This bypass history page could not be read. Retry the same history page.'),
    'offer_until' => trans('Seat offered until {date}'),
    'offer_lapsed' => trans('Seat offer deadline passed; the next offer run records its expiry'),
    'register_offer' => trans('Review registration for offered seat'),
    'seats_held' => trans('{count} open seats are held by active seat offers.'),
    'allocation' => trans('Seat allocation'),
    'allocation_oldest' => trans('Oldest request may register'),
    'allocation_timed' => trans('Offer open seats with a deadline'),
    'allocation_help' => trans(
        'Timed offers hold each open seat for the next eligible request until its deadline. '
        . 'An expired or declined offer passes the seat to the next request.'
    ),
    'offer_hours' => trans('Seat offer window (hours)'),
    'offer_hours_help' => trans('From 1 through 336 hours. The suggested window is 48 hours.'),
    'policy_summary_timed' => trans(
        '{state} waitlist requests · limit {limit} · first accepted, first offered · {hours}-hour seat offers. '
        . 'Existing requests retain their priority.'
    ),
    'offers_issue' => trans('Send due seat offers now'),
    'offers_issuing' => trans('Recording expired offers and offering open seats…'),
    'offers_issued' => trans('Due seat offers were recorded. The queue shows current offers.'),
    'offers_failed' => trans('Seat offers could not be sent. Refresh the waitlist and try again.'),
];
