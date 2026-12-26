<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    'profile_pages' => trans_html('Profile request pages'),
    'older_requests' => trans_html('Older requests'),
    'newer_requests' => trans_html('Newer requests'),
    'finished_page' => trans_html('Finished requests, page {page}'),
    'refreshed' => trans_html('Requests refreshed.'),
    'unsent_updates' => trans_html('Unsent profile request drafts'),
    'unsent_help' => trans_html(
        'These drafts have no editor in this list. Check active and finished requests using the reference. '
        . 'Each draft stays with its original request.'
    ),
    'discard_draft' => trans_html('Discard unsent draft'),
    'discard_confirm' => trans_html('Discard this unsent draft? You cannot recover it after discarding it.'),
    'discarded' => trans_html('Unsent draft discarded. Saved profile details and requests are unchanged.'),
    'choose_outcome' => trans_html('Choose an outcome after reviewing the account change'),
    'application_pages' => trans_html('Application pages'),
    'older' => trans_html('Older applications'),
    'newer' => trans_html('Newer applications'),
    'page_retained' => trans_html('Your current application list and unfinished changes are still here.'),
    'page_loaded' => trans_html('Application page'),
    'page_invalid' => trans_html('The application list could not be verified. Refresh status and try again.'),
    'application_denied' => trans_html(
        'We cleared this page because we could not verify the applicant. Sign in again to continue.'
    ),
    'contact_title' => trans_html('Contact update requests'),
    'contact_failed' => trans_html('Contact details could not be loaded. Open the requested editor again.'),
    'contact_requests' => [
        'contact' => trans_html('Contact information requests'),
        'addresses' => trans_html('Address update requests'),
        'emergency_contacts' => trans_html('Emergency contact requests'),
    ],
    'photo' => trans_html('Profile photo'),
    'photo_requests' => trans_html('Profile photo requests'),
    'open_photo' => trans_html('Open profile photo'),
    'photo_help' => trans_html(
        'Use the private photo editor to review or change a photo. Keep images and links out of messages. '
        . 'If editing is unavailable, explain what needs correction in your reply.',
    ),
    'staff_photo_help' => trans_html(
        'Review the current photo separately. Closing a request leaves the photo unchanged.',
    ),
    'list_failed' => trans_html('Profile requests could not be loaded. Try again.'),
    'request_changed' => trans_html('This request changed. Refresh requests and review its current status.'),
    'reference' => trans_html('Profile request reference'),
    'receipt_check' => trans_html('Check saved profile request action'),
    'receipt_find' => trans_html('Find my profile request receipts'),
    'receipt_keep' => trans_html('Keep this reference to check your action after closing this page.'),
    'receipt_missing' => trans_html('No matching profile request receipt could be verified.'),
    'receipt_help' => trans_html('Your original actions are shown with the current status of this request.'),
    'receipt_current' => trans_html('Current request status'),
    'receipt_statuses' => [
        'requested' => trans_html('Update requested'),
        'responded' => trans_html('Ready for staff review'),
        'closed' => trans_html('Closed'),
        'cancelled' => trans_html('Cancelled'),
    ],
    'receipt_loading' => trans_html('Checking saved profile request actions…'),
    'receipt_refresh' => trans_html('Your action was saved. Refresh the list to see the current request.'),
    'receipt_actions' => [
        'request' => trans_html('Update requested'),
        'ask' => trans_html('Your request was sent'),
        'respond' => trans_html('Response recorded'),
        'close' => trans_html('Request closed'),
        'cancel' => trans_html('Request cancelled'),
    ],
    'ask_open' => trans_html('Ask the office to correct a record'),
    'ask_area' => trans_html('Record to correct'),
    'ask_message' => trans_html('What needs correcting?'),
    'ask_help' => trans_html(
        'Describe the correction in up to 1,000 characters. Staff review your request and reply here. '
        . 'Sending it does not change your record, your application or your sign-in access.',
    ),
    'ask_send' => trans_html('Send correction request'),
    'ask_close' => trans_html('Close without sending'),
    'ask_sent' => trans_html('Your correction request was sent for staff review.'),
    'ask_exists' => trans_html(
        'There is already an open request for this record. Refresh requests and add to that one, '
        . 'or wait for the office to reply.',
    ),
    'asked_on' => trans_html('Asked'),
    'you_asked' => trans_html('Your request'),
    'owner_asked' => trans_html('Request from the person'),
    'review_queue' => trans_html('Profile requests to review'),
    'review_queue_help' => trans_html(
        'People who replied to a request or asked for a correction. Open a person to read the request and reply. '
        . 'This list shows no request wording.',
    ),
    'review_empty' => trans_html('No profile requests are waiting for review.'),
    'review_failed' => trans_html('The review list could not be loaded. Try again.'),
    'review_older' => trans_html('Older requests to review'),
    'review_first' => trans_html('Newest requests to review'),
    'review_open' => trans_html('Open profile requests'),
    'review_origin' => [
        'owner' => trans_html('Asked by the person'),
        'staff' => trans_html('Person replied'),
    ],
    'review_account_changed' => trans_html('Account link changed'),
    'review_loaded' => trans_html('Review list loaded.'),
    'review_retry' => trans_html('Try loading the review list again'),
    'identity' => trans_html('Recorded identity'),
    'email' => trans_html('Sign-in email address'),
    'ask_email' => trans_html('New sign-in email address'),
    'ask_email_help' => trans_html(
        'Enter the address you want to sign in with. Staff confirm the request with you before changing anything. '
        . 'After a change, you verify the new address from your account.',
    ),
    'requested_email' => trans_html('Requested sign-in email'),
    'email_warning' => trans_html(
        'Confirm this request with the person through contact details already on file before changing the '
        . 'sign-in email. A request sent from a signed-in session does not prove who sent it. Make the change in '
        . 'the sign-in account, then close this request.',
    ),
    'email_in_use' => trans_html(
        'Another sign-in account already uses this address. It cannot be used without resolving that account first.',
    ),
    'open_account' => trans_html('Open sign-in account'),
    'email_own' => trans_html(
        'Enter a different address. This one is already your sign-in email, or it is not a valid address.',
    ),
    'identity_requests' => trans_html('Identity correction requests'),
    'request_identity' => trans_html('Request an identity correction'),
    'review_identity' => trans_html('Review recorded identity'),
    'private_cleared' => trans_html('Private request details cleared. Refresh after access is restored.'),
    'current_identity' => trans_html('Current recorded identity'),
    'identity_loading' => trans_html('Loading recorded identity…'),
    'identity_failed' => trans_html('Recorded identity could not be loaded. Retry this review.'),
    'names_draft' => trans_html('Save or discard your name changes before leaving this editor.'),
    'close_identity' => trans_html('Close identity review'),
    'refresh_identity' => trans_html('Refresh recorded identity'),
    'edit_names' => trans_html('Edit person names'),
    'given_name' => trans_html('Given name'),
    'family_name' => trans_html('Family name'),
    'institutional_id' => trans_html('Institutional ID'),
    'save_profile' => trans_html('Save person profile'),
    'profile_saved' => trans_html('Person profile saved.'),
    'directory' => trans_html('Restrict public directory disclosure'),
    'back_person' => trans_html('Back to person'),
    'profile_help' => trans_html(
        'Names stay connected across person, student, employment and sign-in records. '
        . 'Directory restriction does not prevent authorized staff from doing their work.',
    ),
    'save_names' => trans_html('Save person names'),
    'reason' => trans_html('Reason for profile correction'),
    'reason_help' => trans_html(
        'Kept in restricted profile history. The resolution note is the message shown to the owner.',
    ),
    'cancel_names' => trans_html('Back to identity review'),
    'names_saved' => trans_html('Person names saved. Review the details before resolving the request.'),
    'owner_help' => trans_html(
        'Review your current names and institutional ID, then explain the correction in your reply. '
        . 'Sending a reply does not change identity details, sign-in access or an admissions decision.',
    ),
    'staff_help' => trans_html(
        'Review the current identity and the owner response. Apply verified name corrections with the person editor, '
        . 'then record a separate request outcome. Institutional ID changes use the existing identifier workflow.',
    ),
    'current_help' => trans_html(
        'These are current identity details. Earlier academic records, issued documents and this request '
        . 'retain their separate histories.',
    ),
    'application_help' => trans_html(
        'Identity follow-up belongs to your person record and can apply across applications. '
        . 'Review requested corrections here without changing your application draft.',
    ),
];
