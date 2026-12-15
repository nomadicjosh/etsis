<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'receipt_reference' => trans('Agreement decision reference'),
    'receipt_find' => trans('Find agreement receipt'),
    'receipt_title' => trans('Original agreement decision'),
    'receipt_check' => trans('Check saved agreement decision'),
    'receipt_help' => trans('Save this reference to check your decision later from Enrollment agreements.'),
    'receipt_template_help' => trans('Save this reference to check later from Agreement publications.'),
    'receipt_reading' => trans('Checking the recorded agreement decision…'),
    'receipt_missing' => trans('The agreement decision could not be confirmed. Check the reference or try again.'),
    'receipt_history' => trans('This is the original decision. Open the agreement for its current status and copies.'),
    'receipt_published' => trans('Agreement publication recorded'),
    'receipt_current' => trans('Open current agreement'),
    'title' => trans('Enrollment agreements'),
    'open' => trans('View enrollment agreements'),
    'intro' => trans('Review the exact assigned terms, choose whether to sign, and retain your original copy.'),
    'no_student' => trans('Enrollment agreements appear here after the institution creates your student record.'),
    'decide' => trans('Review agreement and respond'),
    'deadline_passed' => trans('Signing deadline passed'),
    'signed_copy' => trans('View agreement and signed copies'),
    'review_record' => trans('View recorded agreement'),
    'refresh_list' => trans('Refresh agreements'),
    'sign_by' => trans('Sign by'),
    'templates' => trans('Agreement publications'),
    'new' => trans('Publish enrollment agreement terms'),
    'edit' => trans('Revise agreement publication'),
    'assign' => trans('Assign enrollment agreement'),
    'replace' => trans('Assign replacement agreement'),
    'replacement_term' => trans('Replacement term: {term}. This is the original agreement’s term.'),
    'view_original_agreement' => trans('View original withdrawn agreement'),
    'view_recorded_replacement' => trans('View recorded replacement agreement'),
    'back_withdrawn' => trans('Back to withdrawn agreement'),
    'back_replacement' => trans('Back to replacement agreement'),
    'withdraw' => trans('Withdraw agreement assignment'),
    'withdraw_help' => trans(
        'Withdrawal releases this assignment for follow-up. Earlier signatures and copies remain '
        . 'recorded. It does not cancel enrollment or resolve contractual consequences.'
    ),
    'replace_help' => trans(
        'Choose a current publication for a new assignment. The withdrawn agreement and its '
        . 'original signature stay separate.'
    ),
    'sign' => trans('Sign enrollment agreement'),
    'decline' => trans('Decline agreement'),
    'decline_help' => trans(
        'Declining records your decision. Contact the institution about alternatives; this action '
        . 'does not withdraw you from school.'
    ),
    'pending' => trans('Awaiting your decision'),
    'signed' => trans('Electronically signed'),
    'assigned' => trans('Assigned'),
    'history' => trans('Recorded agreement decisions'),
    'declined' => trans('Declined'),
    'withdrawn' => trans('Assignment withdrawn'),
    'back' => trans('Back'),
    'next' => trans('Next agreement page'),
    'previous' => trans('Previous agreement page'),
    'bound' => trans('Fifty pages reached. Return to start a fresh discovery.'),
    'empty' => trans('No enrollment agreements on this page.'),
    'empty_templates' => trans('No agreement publications on this page.'),
    'view' => trans('Read agreement'),
    'loading' => trans('Reading enrollment agreement…'),
    'retry' => trans('Retry agreement read'),
    'failed' => trans('This agreement could not be read. Retry before making another decision.'),
    'refresh' => trans('Refresh agreement context'),
    'review' => trans('Review agreement decision'),
    'confirm' => trans('Confirm agreement decision'),
    'saved' => trans('Agreement decision recorded.'),
    'recorded_read_failed' => trans(
        'Your decision was recorded. Retry reading the current agreement. This will not submit the decision again.'
    ),
    'review_title' => trans('Review the exact terms and decision'),
    'reason' => trans('Private reason for this agreement decision'),
    'publication_title' => trans('Agreement title'),
    'publication_version' => trans('Published version {version}'),
    'publication_available' => trans('Available for new assignments.'),
    'publication_retired' => trans('Retired for new assignments. Existing agreements are unchanged.'),
    'no_available_publications' => trans('No published agreements are available for new assignments.'),
    'body' => trans('Exact agreement terms'),
    'consent' => trans('Electronic records consent and access requirements'),
    'paper' => trans('Paper-copy, alternative-signing and consent-withdrawal instructions'),
    'active' => trans('Available for new assignments'),
    'publication_help' => trans(
        'Publish institution-approved terms and complete electronic-record disclosures. Later '
        . 'publications never replace an assigned or signed copy. Use plain text; markup is '
        . 'displayed as text.'
    ),
    'template' => trans('Published agreement'),
    'term' => trans('Agreement term'),
    'choose' => trans('Choose an option'),
    'more_named_choices' => trans('Load more choices for {field}'),
    'retry_named_choices' => trans('Retry choices for {field}'),
    'deadline' => trans('Signing deadline (optional)'),
    'name' => trans('Type your name as your electronic signature'),
    'consented' => trans('I consent to electronic records and signatures under the displayed disclosures'),
    'intended' => trans('I intend my typed name to sign these exact enrollment terms'),
    'copy_acknowledged' => trans('I can access and retain a copy of these terms and the signed record'),
    'decline_confirm' => trans('I confirm that I want to decline this agreement'),
    'html' => trans('Save accessible HTML copy'),
    'pdf' => trans('Save PDF copy'),
    'unsigned' => trans('These terms have not been signed.'),
    'retained_signature' => trans('The original electronic signature remains recorded.'),
    'deadline_help' => trans(
        'After the signing deadline, contact the institution for a new assignment or alternative '
        . 'signing.'
    ),
    'changed' => trans('The agreement context changed. Refresh before another review; your working fields remain.'),
];
