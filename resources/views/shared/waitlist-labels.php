<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'denied' => trans('Access to this waitlist changed. Reopen the task from your authorized records.'),
    'loading_review' => trans('Reviewing the selected waitlist change…'),
    'review_failed' => trans('The waitlist review could not be loaded. Your draft is retained. Review it again.'),
    'refresh' => trans('Review waitlist change again'),
    'stale' => trans('The waitlist review changed or expired. Review the current request before confirming again.'),
    'uncertain' => trans(
        'The outcome is not confirmed. Retry this same confirmation to recover its original result '
        . 'before starting another waitlist change.',
    ),
    'title' => trans('Your waitlist requests'),
    'options' => trans('Waitlist options'),
    'plan_options' => trans('Waitlist options for {section}'),
    'explanation' => trans(
        'Places are ordered by accepted server decisions. Joining records interest without enrollment or charges. '
        . 'Registration requires your turn, an available seat and the normal eligibility-and-fee confirmation. '
        . 'Existing places keep their priority when new requests are disabled.'
    ),
    'loading' => trans('Loading your requests…'),
    'read_failed' => trans('Your waitlist requests could not be read. Retry this same page.'),
    'retry_read' => trans('Retry request page'),
    'refresh_requests' => trans('Refresh your requests'),
    'empty' => trans('You have no recorded waitlist requests.'),
    'previous' => trans('Previous request page'),
    'more' => trans('Next request page'),
    'page_limit' => trans('The request page limit was reached. Return to registration or contact the registrar.'),
    'first' => trans('Start from newest waitlist requests'),
    'view_request' => trans('View request details'),
    'staff_find_change' => trans('Find a saved waitlist change'),
    'staff_lookup_help' => trans(
        'Enter the reference from a join or withdrawal you recorded for this student. '
        . 'Look up a staff removal from the section waitlist.'
    ),
    'staff_back' => trans('Back to student record'),
    'find_saved_change' => trans('Find your saved waitlist change'),
    'back_to_saved_lookup' => trans('Back to waitlist receipt lookup'),
    'change_reference' => trans('Waitlist change reference'),
    'change_reference_help' => trans(
        'Keep this reference to look up the confirmation if the tab closes. '
        . 'A reference alone does not mean the change was saved.'
    ),
    'invalid_change_reference' => trans('Enter a valid 26-character waitlist change reference.'),
    'missing_saved_change' => trans('No saved waitlist change matches this reference for your account.'),
    'saved_change_read_failed' => trans(
        'The saved waitlist change could not be read. Check the same reference to retry.'
    ),
    'check_saved_change' => trans('Check saved waitlist change'),
    'checking_saved_change' => trans('Reading the original waitlist confirmation…'),
    'saved_change_uncertain' => trans(
        'The saved waitlist change could not be verified yet. Check again or retry the original request.'
    ),
    'compare_saved_request' => trans('Check current status of this request'),
    'current_request_status' => trans('Current status of this waitlist request'),
    'current_request_verified' => trans('Current request status verified.'),
    'current_request_failed' => trans('The current request status could not be checked. Try again from this receipt.'),
    'view_request_from_change' => trans('View the request from this confirmation'),
    'back_to_saved_change' => trans('Back to saved waitlist change'),
    'open_saved_request' => trans('Open the saved waitlist request'),
    'back_requests' => trans('Back to your waitlist requests'),
    'return_older' => trans(
        'The original request is not on this page. Open the saved request directly or use Next request page.'
    ),
    'return_not_listed' => trans('The original request is not listed on this page.'),
    'request_heading' => trans('Waitlist request details'),
    'outcome_unavailable' => trans('This waitlist outcome is unavailable to you.'),
    'outcome_removed' => trans('This request was removed. Any later request is a separate record.'),
    'request_loading' => trans('Loading the selected waitlist request…'),
    'request_failed' => trans('This waitlist request could not be read. Retry this same request.'),
    'retry_request' => trans('Retry waitlist request read'),
    'refresh_request' => trans('Refresh this request'),
    'request_missing' => trans(
        'The selected request is not on this page. Start from the newest requests to look again.'
    ),
    'request_changed' => trans('This request is no longer the active request for this section. Return to its record.'),
    'requested_at' => trans('Accepted onto the waitlist'),
    'status_at' => trans('Outcome recorded'),
    'current_labels' => trans('Course and section labels are current.'),
    'historical_completion' => trans(
        'This request was completed by registration. Its enrollment status may have changed since then.'
    ),
    'view_enrollment' => trans('View resulting enrollment'),
    'back_request' => trans('Back to waitlist request'),
    'waiting' => trans('Waiting · current place {rank}'),
    'cancelled' => trans('Withdrawn from waitlist'),
    'removed' => trans('Removed by registrar review'),
    'registered' => trans('Completed by registration'),
    'back' => trans('Back to registration'),
    'back_schedule' => trans('Back to schedule review'),
    'back_registration' => trans('Back to registration review'),
    'checking' => trans('Checking your waitlist request…'),
    'options_failed' => trans(
        'Waitlist options could not be read. Retry this same section; your credit draft is retained.'
    ),
    'retry_options' => trans('Retry waitlist options'),
    'place' => trans('Current place {rank} of {count}. {seats} seats currently available.'),
    'enabled' => trans('Waitlisting is allowed for this section. {count} requests are waiting.'),
    'disabled' => trans('New waitlist requests are disabled for this section. {count} requests are waiting.'),
    'join' => trans('Join section waitlist'),
    'withdraw' => trans('Withdraw waitlist request'),
    'full' => trans('This section’s waitlist has reached its request limit. Refresh later or contact the registrar.'),
    'history_capacity' => trans(
        'This waitlist is closed to new requests. Existing requests keep their place. Contact the registrar for help.'
    ),
    'available' => trans('A seat is available. Use the normal registration review to check eligibility and fees.'),
    'section_inactive' => trans(
        'This course or section is inactive. Existing waitlist requests can still be withdrawn.'
    ),
    'section_staff_only' => trans('This section requires staff assistance. Contact the registration office.'),
    'section_window_closed' => trans(
        'Self-service registration is closed for this term. Contact the registration office.'
    ),
    'section_unverified' => trans('Registration availability could not be verified. Refresh or contact the registrar.'),
    'student_inactive' => trans('This student record is inactive. Existing waitlist requests can still be withdrawn.'),
    'student_enrolled' => trans('An active enrollment already exists for this section.'),
    'student_prior_enrollment' => trans('An earlier enrollment in this section requires registrar review.'),
    'student_unverified' => trans(
        'Student activity or enrollment could not be verified. Refresh or contact the registrar.'
    ),
    'seat_waiting' => trans('All seats are currently taken. Refresh to check whether a seat has opened.'),
    'seat_earlier_priority' => trans(
        'An earlier request has priority for registration. Refresh for your current place and available seats.'
    ),
    'register' => trans('Review registration and fees'),
    'refresh_options' => trans('Refresh waitlist'),
    'review_join' => trans('Review waitlist request'),
    'review_withdraw' => trans('Review waitlist withdrawal'),
    'join_effect' => trans(
        'Your place will be assigned when confirmation is accepted. '
        . 'A browser click or this preview does not reserve a place.'
    ),
    'withdraw_effect' => trans('This closes the selected waiting request and preserves its history.'),
    'confirm' => trans('Confirm waitlist change'),
    'revise' => trans('Back to waitlist'),
    'pending' => trans('Resolve the original waitlist confirmation before changing or leaving this workflow.'),
    'saved' => trans('Waitlist change recorded.'),
    'current' => trans('View current waitlist'),
    'original' => trans(
        'This is the original result. View the current waitlist to check your current place and options.'
    ),
    'requested' => trans('Waitlist request accepted'),
    'reference' => trans('Reference: '),
    'credits' => trans('Academic credits for this registration'),
    'return_failed' => trans('The waitlist change was saved. View the current waitlist to refresh your options.'),
    'expired' => trans('Seat offer expired'),
    'offer_open' => trans('A seat is held for you. Register before the offer deadline to keep it.'),
    'offer_lapsed' => trans('Your seat offer deadline has passed. The seat passes to the next request.'),
    'offer_deadline' => trans('Register by'),
    'offer_deadline_end' => trans('Register by the end of'),
    'accept_offer' => trans('Accept seat offer: review registration and fees'),
    'decline_offer' => trans('Decline seat offer'),
    'review_decline' => trans('Review declining this seat offer'),
    'decline_effect' => trans(
        'This declines the held seat and closes your waiting request. The seat is offered to the next request. '
        . 'Its history is preserved.'
    ),
    'priority_group' => trans('Your priority group: {label}'),
    'everyone_else' => trans('Everyone else'),
    'lottery_pending' => trans('This waitlist’s lottery draws at'),
    'lottery_drawn' => trans('This waitlist’s lottery was drawn. Places follow the recorded draw.'),
    'place_lottery' => trans(
        '{count} requests are waiting. Your place is decided by the lottery draw. {seats} seats currently available.'
    ),
    'lottery_wait' => trans(
        'Nobody registers from this waitlist until the lottery is drawn. Refresh after the draw time.'
    ),
    'seats_held' => trans(
        'Every open seat is held for a student with an active seat offer. Refresh after those offers end.'
    ),
] + require __DIR__ . '/campus-time-labels.php';
