<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'title' => trans('Application withdrawal'),
    'toggle' => trans('Withdrawal'),
    'for_application' => trans('Withdrawal for {application}'),
    'unsaved' => trans('Leave the unfinished withdrawal form?'),
    'request' => trans('Request withdrawal'),
    'direct' => trans('Withdraw application'),
    'cancel' => trans('Cancel request'),
    'approve' => trans('Approve withdrawal'),
    'decline' => trans('Close request'),
    'pending' => trans('Awaiting staff review'),
    'approved' => trans('Withdrawal approved'),
    'declined' => trans('Request closed'),
    'cancelled' => trans('Request cancelled'),
    'withdrawn' => trans('Application withdrawn'),
    'reference' => trans('Withdrawal confirmation reference'),
    'lookup' => trans('Find a saved withdrawal confirmation'),
    'check' => trans('Check saved withdrawal confirmation'),
    'checking' => trans('Checking the saved withdrawal confirmation…'),
    'not_found' => trans('The confirmation could not be verified. Check the reference or try again.'),
    'original' => trans('Original withdrawal confirmation'),
    'current_request' => trans('Current status of this withdrawal request'),
    'original_help' => trans('This was the result at confirmation. Check the current application for later changes.'),
    'loading' => trans('Loading withdrawal requests…'),
    'load_error' => trans('Could not load withdrawal requests. Refresh this panel to try again.'),
    'refresh' => trans('Refresh withdrawal requests'),
    'refresh_error' => trans(
        'Current withdrawal requests are unavailable. Your draft is retained; refresh before reviewing again.'
    ),
    'refreshed' => trans('Requests refreshed. Review current details before confirming another action.'),
    'unavailable' => trans('The selected request or action is no longer available. Review the current requests.'),
    'scope' => trans(
        'This concerns this application only. Your person account and any existing student '
        . 'or employment records remain intact.'
    ),
    'application_status' => trans('Current application status: {status}'),
    'staff_only' => trans('Contact admissions if you would like to withdraw this application.'),
    'direct_policy' => trans('Institutional policy allows you to withdraw directly after review and confirmation.'),
    'request_policy' => trans(
        'Admissions staff must approve your request. The application stays open while they review it.'
    ),
    'pending_office' => trans('A withdrawal request is awaiting review. Contact admissions for help with this request.'),
    'pending_elsewhere' => trans(
        'A withdrawal request is awaiting review. Open the page containing the pending request to act on it.'
    ),
    'pending_help' => trans(
        'A withdrawal request is awaiting review. Matriculation and offer responses are paused until it is resolved.'
    ),
    'response' => trans('Response'),
    'empty' => trans('No withdrawal requests on this page.'),
    'pages' => trans('Withdrawal request pages'),
    'latest' => trans('Latest requests'),
    'earlier' => trans('Earlier requests'),
    'response_label' => trans('Response to applicant'),
    'reason' => trans('Reason for withdrawal'),
    'staff_help' => trans(
        'This response is visible to the applicant. '
        . 'Closing a request leaves the application’s current status unchanged.'
    ),
    'cancel_help' => trans('Cancel the pending request. This does not restore a previously withdrawn application.'),
    'request_help' => trans('Submitting this request does not withdraw the application until staff approve it.'),
    'direct_help' => trans(
        'Confirmation withdraws this application. Admissions must review any later request to return it to review.'
    ),
    'review' => trans('Review'),
    'reviewing' => trans('Preparing your review…'),
    'comparison' => trans('Review before confirming'),
    'applicant_request' => trans('Applicant request: {reason}'),
    'revise' => trans('Revise'),
    'confirm' => trans('Confirm'),
    'ready' => trans('Review ready. Confirm to save.'),
    'review_error' => trans('Review could not be completed. Check the details and try again.'),
    'updated' => trans('Application request updated.'),
    'queue_refresh' => trans('Refresh requests'),
    'queue_error' => trans('Could not load requests. Choose Refresh requests to try again.'),
    'open' => trans('Review application'),
    'queue_status' => trans('Application status: {status}'),
    'first' => trans('First page'),
    'next' => trans('Next requests'),
    'queue_count' => trans('{count} pending requests on this page.'),
    'queue_empty' => trans('No pending withdrawal requests.'),
];
