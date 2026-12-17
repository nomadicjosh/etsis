<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    'registered_quantity' => trans_html('Credits at registration: {credits}'),
    'pending' => trans_html('Resolve the original registration change before changing or leaving this workflow.'),
    'refresh' => trans_html('Refresh review'),
    'loading' => trans_html('Checking the current registration, academic and charge details…'),
    'drop_changed' => trans_html('This registration changed. Return to the list and select the current enrollment.'),
    'fresh' => trans_html('The registration details changed. Refresh the review and compare the current effects.'),
    'read_failed' => trans_html('The registration review could not be read. Refresh this same review to try again.'),
    'check' => trans_html('Check saved drop'),
    'checking' => trans_html('Checking the original saved drop result…'),
    'check_failed' => trans_html('The saved result could not be verified. Retry the original request or check again.'),
    'return' => trans_html('Return to registrations'),
    'saved' => trans_html('The original registration change was saved. Its result is retained.'),
    'return_failed' => trans_html('The change was saved. Return to registrations to refresh the current view.'),
    'back' => trans_html('Back to student'),
    'drop_title' => trans_html('Review course drop'),
    'drop_confirm' => trans_html('Confirm course drop'),
    'owner_drop_confirm' => trans_html('Confirm drop / withdrawal'),
    'drop_effects' => trans_html(
        'This does not issue a cash refund or reverse separate institutional fees. '
        . 'Restricted history of the original decision is retained.'
    ),
    'linked' => trans_html('Review linked drops'),
    'change_title' => trans_html('Change section'),
    'change_confirm' => trans_html('Confirm section change'),
    'choose' => trans_html('Choose another section'),
    'search_label' => trans_html('Find a section'),
    'search' => trans_html('Search'),
    'choices' => trans_html('Replacement sections'),
    'retry_choices' => trans_html('Retry replacement sections'),
    'choices_loading' => trans_html('Finding sections of the same course and term…'),
    'choices_failed' => trans_html(
        'Replacement sections could not be read. Retry this search or reopen your registration if it changed.'
    ),
    'choices_empty' => trans_html('No matching sections. Try another search or contact the registrar.'),
    'page_limit' => trans_html('The section page limit was reached. Narrow the search or contact the registrar.'),
    'more' => trans_html('Next sections'),
    'previous' => trans_html('Previous sections'),
    'current' => trans_html('Current section: {section}. Add/drop ends {deadline}.'),
    'intro' => trans_html(
        'Review a replacement before changing anything. '
        . 'Eligibility, seats, published meetings and charges are checked together.'
    ),
    'choice' => trans_html('{section} · Capacity {capacity} · Section fee {fee}'),
    'review_section' => trans_html('Review {section}'),
    'change_credits' => trans_html('Current registration carries {from} academic credits. Proposed replacement carries {to}.'),
    'change_credits_unknown' => trans_html('Current registered credits unavailable. Proposed replacement carries {to}.'),
    'saved_credits' => trans_html('Original registration carried {from} academic credits. Replacement carried {to}.'),
    'saved_original_unknown' => trans_html('Original quantity unavailable. The replacement registered {to} academic credits.'),
    'saved_credits_unknown' => trans_html('This receipt does not record the academic credit quantities.'),
    'change_summary' => trans_html('From {from} to {to}. Effective {effective}.'),
    'credit' => trans_html('Original course-charge credit: {amount}'),
    'charge' => trans_html('Replacement charges: {amount}'),
    'net' => trans_html('Account change: {amount}'),
    'saved_change_charges' => trans_html('Charge outcome at the original section change'),
    'change_no_cash_refund' => trans_html('This section change did not issue a cash refund.'),
    'unknown' => trans_html('Needs review'),
    'schedule_receipt_ready' => trans_html('Saved schedule confirmation.'),
    'staff_batch_find' => trans_html('Find a completed batch'),
    'staff_batch_context' => trans_html('Registration receipt'),
    'staff_batch_reference' => trans_html('Batch reference'),
    'staff_batch_lookup' => trans_html('Check completed batch'),
    'staff_batch_return' => trans_html('Back to registration'),
    'staff_batch_help' => trans_html(
        'Only the staff member who submitted the batch can read it while their registration permission remains active.'
    ),
    'staff_batch_read_failed' => trans_html('The saved batch could not be loaded. Try the same reference again.'),
    'staff_batch_confirm' => trans_html('Confirm group registration'),
    'staff_batch_check' => trans_html('Check batch receipt'),
    'staff_batch_retry' => trans_html('Retry original batch'),
    'staff_batch_saving' => trans_html('Saving the original registration batch…'),
    'staff_batch_checking' => trans_html('Checking the original batch receipt…'),
    'staff_batch_uncertain' => trans_html(
        'The batch outcome is uncertain. Check the receipt or retry the original batch.'
    ),
    'staff_batch_missing' => trans_html('No completed receipt exists yet.'),
    'staff_batch_stale' => trans_html('This batch review is no longer current. Refresh the review before confirming.'),
    'staff_batch_denied' => trans_html(
        'Private batch details were cleared because current access could not be verified.'
    ),
    'staff_batch_history' => trans_html('View enrollment history for {student}'),
    'staff_batch_number' => trans_html('student {number}'),
    'staff_batch_back' => trans_html('Back to saved registration batch'),
    'staff_batch_saved' => trans_html('Saved registration batch.'),
    'staff_batch_review_invalid' => trans_html(
        'The reviewed section or students did not match the selection. Review the group again.'
    ),
    'staff_batch_unverified' => trans_html('The saved batch could not be verified. No enrollment history was opened.'),
    'staff_schedule_find' => trans_html('Find saved schedule'),
    'staff_schedule_missing' => trans_html('No saved schedule matches this student and account.'),
    'staff_schedule_history' => trans_html('View registration history for {section}'),
    'staff_schedule_number' => trans_html('section {number}'),
    'staff_schedule_back' => trans_html('Back to saved schedule'),
    'staff_schedule_another' => trans_html('Plan another schedule'),
    'owner_schedule_find' => trans_html('Find your saved schedule'),
    'schedule_reference' => trans_html('Schedule reference'),
    'schedule_check' => trans_html('Check saved schedule'),
    'schedule_lookup_loading' => trans_html('Reading the original schedule confirmation…'),
    'schedule_lookup_failed' => trans_html('The saved schedule could not be read. Check the same reference to retry.'),
    'schedule_lookup_missing' => trans_html('No saved schedule matches this reference for your account.'),
    'schedule_receipt_status' => trans_html('View saved enrollment status for section {number}'),
    'staff_registration_find' => trans_html('Find saved course registration'),
    'staff_registration_missing' => trans_html('No saved registration matches this student and account.'),
    'staff_registration_saved' => trans_html('Saved course registration'),
    'staff_registration_created' => trans_html('The original confirmation created this enrollment.'),
    'staff_registration_existing' => trans_html('The original confirmation kept this existing enrollment.'),
    'staff_registration_history' => trans_html('View saved enrollment history'),
    'staff_registration_back' => trans_html('Back to saved course registration'),
    'owner_registration_find' => trans_html('Find your saved course registration'),
    'registration_reference' => trans_html('Registration reference'),
    'registration_check' => trans_html('Check saved registration'),
    'registration_check_uncertain' => trans_html(
        'The saved registration could not be verified yet. Check again or retry the original request.'
    ),
    'registration_lookup_loading' => trans_html('Reading the original registration confirmation…'),
    'registration_lookup_failed' => trans_html(
        'The saved registration could not be read. Check the same reference to retry.'
    ),
    'registration_lookup_missing' => trans_html('No saved registration matches this reference for your account.'),
    'registration_receipt_created' => trans_html('The original confirmation registered you for this course.'),
    'registration_receipt_existing' => trans_html('The original confirmation kept an existing registration.'),
    'registration_receipt_status' => trans_html('View saved enrollment status'),
    'owner_change_find' => trans_html('Find your saved section change'),
    'change_reference' => trans_html('Section change reference'),
    'owner_drop_find' => trans_html('Find your saved course drop or withdrawal'),
    'drop_reference' => trans_html('Drop or withdrawal reference'),
    'owner_drop_lookup' => trans_html('Check saved drop or withdrawal'),
    'owner_drop_not_found' => trans_html('No saved drop or withdrawal matches this reference for your account.'),
    'owner_drop_read_failed' => trans_html(
        'The saved drop or withdrawal could not be read. Check the same reference to retry.'
    ),
    'receipt_invalid_reference' => trans_html('Enter a valid 26-character reference.'),
    'receipt_reference_help' => trans_html(
        'Keep this reference to look up the receipt if the page closes during confirmation. '
        . 'A reference by itself does not mean the decision was saved.'
    ),
    'change_reference_help' => trans_html(
        'Keep this reference to look up the receipt if the page closes during confirmation. '
        . 'A reference by itself does not mean the change was saved.'
    ),
    'change_check' => trans_html('Check saved section change'),
    'change_check_uncertain' => trans_html(
        'The saved section change could not be verified yet. Check again or retry the original request.'
    ),
    'change_invalid_reference' => trans_html('Enter a valid 26-character section change reference.'),
    'owner_change_not_found' => trans_html('No saved section change matches this reference for your account.'),
    'owner_change_read_failed' => trans_html(
        'The saved section change could not be read. Check the same reference to retry.'
    ),
    'owner_change_loading' => trans_html('Reading the original section-change confirmation…'),
    'staff_change_find' => trans_html('Find saved section change'),
    'staff_change_not_found' => trans_html(
        'No saved section change matches this reference for this student and account.'
    ),
    'staff_change_read_failed' => trans_html(
        'The saved section change could not be read. Check the same reference to retry.'
    ),
    'staff_change_saved' => trans_html('Section changed'),
    'staff_change_together' => trans_html('The original registration and replacement were saved together.'),
    'staff_change_original_history' => trans_html('View removed enrollment history'),
    'staff_change_replacement_history' => trans_html('View replacement enrollment history'),
    'staff_change_back_receipt' => trans_html('Back to saved section change'),
    'staff_removed' => trans_html('Course removed.'),
    'staff_drop_receipt' => trans_html('Saved course drop'),
    'staff_drop_find' => trans_html('Find saved course drop or withdrawal'),
    'staff_drop_not_found' => trans_html('No saved drop or withdrawal matches this student and account.'),
    'staff_drop_back_receipt' => trans_html('Back to saved course drop'),
    'staff_drop_history' => trans_html('View this enrollment in registration history'),
    'staff_drop_back' => trans_html('Back to student'),
    'audit_withdrawn' => trans_html('Audit withdrawn. The transcript designation is AU/W.'),
    'staff_withdrawn' => trans_html('Course withdrawn with grade {grade}.'),
    'drop_charge_reversed' => trans_html('The original course charge was reversed.'),
    'drop_charge_none' => trans_html('There was no course charge to reverse.'),
    'drop_charge_kept' => trans_html('The withdrawal did not reverse a course charge.'),
    'drop_charge_credit' => trans_html('Registration-charge account credit recorded: {amount}.'),
    'drop_proposal' => trans_html('Tuition credit proposed at withdrawal: {amount}. Finance decides the amount separately.'),
    'drop_no_proposal' => trans_html('No tuition credit was due under the original invoice policy.'),
    'drop_credit_check' => trans_html('Check tuition credit decision'),
    'drop_credit_loading' => trans_html('Checking the tuition credit decision…'),
    'drop_credit_retry' => trans_html('Retry tuition credit check'),
    'drop_credit_failed' => trans_html('The decision could not be checked. The original withdrawal is unchanged.'),
    'drop_credit_pending' => trans_html('Finance has not yet decided this tuition credit.'),
    'drop_credit_approved' => trans_html(
        'Finance approved {amount} in account credit. Check your student account for later adjustments or refunds.'
    ),
    'drop_credit_declined' => trans_html('Finance declined this tuition credit.'),
    'drop_no_cash_refund' => trans_html('This decision did not issue a cash refund.'),
    'change_effects' => trans_html(
        'One confirmation removes the original current registration and academic credit, reverses its course charges, '
        . 'and registers the replacement. Term-wide fees stay in place. Restricted history is retained. '
        . 'Any account credit is reviewed separately for a cash refund.'
    ),
];
