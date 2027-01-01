<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

/* Sentences use {name} placeholders the portal fills with plain text from the next-steps read. */
return [
    'title' => trans('Next steps'),
    'intro' => trans('What needs your attention, with the most urgent first.'),
    'loading' => trans('Checking your next steps…'),
    'loaded' => trans('Next steps updated.'),
    'refresh' => trans('Refresh next steps'),
    'failed' => trans('We couldn’t check your next steps right now. Try again in a moment.'),
    'empty' => trans('You’re all set for now.'),
    'empty_help' => trans('Nothing needs your attention right now. These pages are still here when you need them:'),
    'more' => trans('{count} more in the pages below.'),
    'go_applications' => trans('Go to Applications'),
    'go_holds' => trans('Go to Grades & academic status'),
    'go_waitlists' => trans('Go to Registration'),
    'go_registration' => trans('Go to Registration'),
    'go_accounts' => trans('Go to Accounts'),
    'go_aid' => trans('Go to Accounts'),
    'go_aid_progress' => trans('Go to Degree progress'),
    'go_agreements' => trans('Go to Enrollment agreements'),
    'go_fees' => trans('Go to Transcripts'),
    'go_apply' => trans('Go to your application'),
    'go_advising' => trans('Go to Degree progress & advising'),
    'go_transcripts' => trans('Go to Transcripts'),
    'go_profile' => trans('Go to Profile'),
    'go_verify_email' => trans('Go to email verification'),
    'due_by' => trans('Due by {date}'),
    'due_on' => trans('Due {date}'),
    'was_due' => trans('Was due {date}'),
    'opens_on' => trans('Opens {date}'),
    'closes_on' => trans('Closes {date}'),
    'closes_end_of' => trans('Closes at the end of {date}'),
    'due_end_of' => trans('Due by the end of {date}'),
    'drawn_on' => trans('Drawn {date}'),
    'starts_on' => trans('Starts {date}'),
    'priority_deadline' => trans('Action required by a deadline'),
    'priority_action' => trans('Action required'),
    'priority_info' => trans('For your information'),
    'area_applications' => trans('applications'),
    'area_holds' => trans('holds'),
    'area_waitlists' => trans('waitlists'),
    'area_registration' => trans('registration'),
    'area_accounts' => trans('your student accounts'),
    'area_aid' => trans('financial aid'),
    'area_agreements' => trans('enrollment agreements'),
    'area_fees' => trans('fees'),
    'area_advising' => trans('advising'),
    'area_transcripts' => trans('transcript requests'),
    'area_profile' => trans('your profile'),
    'unavailable' => trans('We couldn’t check {area} right now.'),
    'unavailable_help' => trans('Your other next steps are still current. Refresh to try again.'),
    'application_unverified' => trans('Your {program} application for {term} is being checked.'),
    'application_offer' => trans('Respond to your admission offer for {program} ({term}).'),
    'application_offer_expired' => trans('The response date for your {program} offer has passed. Contact admissions.'),
    'application_reply' => trans('Admissions has replied to a request about your {program} application.'),
    'application_item' => trans('Send “{item}” for your {program} application ({term}).'),
    'application_request_pending' => trans('Admissions is reviewing your request about your {program} application.'),
    'application_in_review' => trans('Your {program} application for {term} is in review.'),
    'hold_blocks_registration_office' => trans(
        'A hold prevents registration. Contact {office} to resolve it.'
    ),
    'hold_blocks_registration' => trans(
        'A hold prevents registration. Contact the student services office to resolve it.'
    ),
    'waitlist_offer' => trans('A seat is offered in {course} {section}. Accept it before the offer ends.'),
    'waitlist_place' => trans('You are number {rank} on the waitlist for {course} {section}.'),
    'waitlist_lottery' => trans(
        'You are in the waitlist lottery for {course} {section}. Your place is set when the lottery is drawn.'
    ),
    'registration_open' => trans('Registration for {term} is open.'),
    'registration_opens' => trans('Registration for {term} opens soon.'),
    'balance_due' => trans('You have a balance of {amount} due.'),
    'payment_plan_installment' => trans('Pay the {term} payment plan installment of {amount}.'),
    'payment_plan_overdue' => trans(
        'Your {term} payment plan installment of {amount} is overdue. Pay it as soon as you can.'
    ),
    'payment_plan_pending' => trans('Student Accounts is reviewing your payment plan request for {term}.'),
    'payment_plan_declined' => trans(
        'Your payment plan request for {term} was declined. Check your account for other ways to pay.'
    ),
    'payment_resume' => trans('Finish the payment of {amount} you started.'),
    'payment_processing' => trans('Your payment of {amount} is being processed.'),
    'refund_pending' => trans('Student Accounts is reviewing your tuition refund.'),
    'refund_pending_many' => trans('Student Accounts is reviewing {count} of your tuition refunds.'),
    'tax_form_open' => trans('Student Accounts is reviewing your {year} 1098-T request.'),
    'tax_form_contact' => trans('Contact Student Accounts about your {year} 1098-T request.'),
    'aid_offer' => trans('Accept or decline your aid offer “{title}” ({term}).'),
    'aid_offer_expired' => trans(
        'The response date for your aid offer “{title}” ({term}) has passed. Contact the financial aid office.'
    ),
    'sap_notice' => trans('Read your satisfactory academic progress notice.'),
    'sap_notices' => trans('Read your {count} satisfactory academic progress notices.'),
    'agreement_decide' => trans('Review and respond to “{title}” ({term}).'),
    'agreement_deadline_passed' => trans('The signing deadline for “{title}” has passed. Contact the institution.'),
    'fee_application_unpaid' => trans('Pay the application fee for {program}: {amount} remaining.'),
    'fee_transcript_unpaid' => trans('Pay the official transcript fee: {amount} remaining.'),
    'fee_application_ready' => trans(
        'Your application fee for {program} is settled. Finish and submit your application.'
    ),
    'fee_transcript_ready' => trans('Your official transcript fee is settled. Finish your transcript request.'),
    'advising_checkin' => trans('Your advisor asked you to reply to a check-in for {program}.'),
    'advising_appointment' => trans('You have an advising appointment with {advisor} for {program}.'),
    'application_document_rejected' => trans(
        'A document you uploaded for {program} ({term}) did not pass the safety scan. Upload a replacement.'
    ),
    'application_documents_rejected' => trans(
        '{count} documents you uploaded for {program} ({term}) did not pass the safety scan. Upload replacements.'
    ),
    'application_document_rejected_contact' => trans(
        'A document you uploaded for {program} ({term}) did not pass the safety scan. '
        . 'Contact admissions about sending a replacement.'
    ),
    'application_documents_rejected_contact' => trans(
        '{count} documents you uploaded for {program} ({term}) did not pass the safety scan. '
        . 'Contact admissions about sending replacements.'
    ),
    'transcript_ready_pickup' => trans(
        'Your official transcript is prepared. Contact the registrar for pickup instructions.'
    ),
    'transcript_ready_pickup_many' => trans(
        '{count} official transcripts are prepared. Contact the registrar for pickup instructions.'
    ),
    'transcript_ready_mail' => trans('Your official transcript is prepared and will be mailed.'),
    'transcript_ready_mail_many' => trans('{count} official transcripts are prepared and will be mailed.'),
    'transcript_ready_electronic' => trans('Your official transcript is prepared and waiting to be delivered.'),
    'transcript_ready_electronic_many' => trans(
        '{count} official transcripts are prepared and waiting to be delivered.'
    ),
    'transcript_pending' => trans('Your official transcript request is being prepared.'),
    'transcript_pending_many' => trans('{count} official transcript requests are being prepared.'),
    'profile_request' => trans('The office asked you to update your {area}. Reply on your profile.'),
    'profile_area_contact' => trans('contact information'),
    'profile_area_addresses' => trans('dated addresses'),
    'profile_area_emergency_contacts' => trans('emergency contacts'),
    'profile_area_education' => trans('educational background'),
    'profile_area_identity' => trans('recorded identity'),
    'profile_area_photo' => trans('profile photo'),
    'email_verify' => trans('Verify your sign-in email address before you submit an application.'),
    'email_verify_sent' => trans(
        'Open the verification link we emailed you before you submit an application, or request a new one.'
    ),
    'link_applications' => trans('Applications'),
    'link_registration' => trans('Registration'),
    'link_accounts' => trans('Accounts'),
    'link_progress' => trans('Degree progress'),
    'link_advising' => trans('Advising'),
    'link_transcripts' => trans('Transcripts'),
] + require __DIR__ . '/campus-time-labels.php';
