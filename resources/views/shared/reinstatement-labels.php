<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'archived_credit_correct' => trans('Correct archived registered credits'),
    'archived_credit_lookup' => trans('Find a saved correction for removed registered credits'),
    'eyebrow' => trans('REVIEWED REGISTRAR DECISION'),
    'title' => trans('Reinstate withdrawn enrollment'),
    'form' => trans('Withdrawal reinstatement'),
    'reason' => trans('Reason for reinstating this withdrawal'),
    'review' => trans('Review reinstatement'),
    'confirm' => trans('Confirm reinstatement'),
    'check_receipt' => trans('Check saved reinstatement'),
    'find_receipt' => trans('Find saved reinstatement'),
    'receipt_reference' => trans('Reinstatement reference'),
    'receipt_reference_value' => trans('Reinstatement reference: {reference}'),
    'receipt_help' => trans(
        'Keep both references to find the receipt after closing this tab. Find the enrollment in '
        . 'the same student’s registration history, then enter the reinstatement reference.'
    ),
    'checking_receipt' => trans('Checking for the original reinstatement receipt…'),
    'receipt_invalid' => trans('Enter a valid 26-character reinstatement reference.'),
    'receipt_missing' => trans('No saved reinstatement was found for this attempt and reference.'),
    'receipt_failed' => trans('The receipt could not be read. Check the same reference again.'),
    'revise' => trans('Revise reason'),
    'refresh' => trans('Refresh reinstatement review'),
    'back_history' => trans('Back to registration history'),
    'view_history' => trans('View registration history'),
    'view_attempt' => trans('View reinstated attempt history'),
    'back_saved' => trans('Back to saved reinstatement'),
    'loading' => trans('Checking this withdrawn attempt and current reinstatement details…'),
    'read_failed' => trans(
        'This reinstatement review could not be read. Refresh the same attempt and reason to try again.'
    ),
    'fresh' => trans('The reinstatement details changed. Refresh this review and compare the current effects.'),
    'pending' => trans('Resolve the original reinstatement before changing or leaving this workflow.'),
    'saved' => trans('Enrollment reinstated. Original attempt and academic-credit references are preserved.'),
    'original_result' => trans(
        'This is the original accepted reinstatement result. Later withdrawals and academic decisions remain '
        . 'separate facts. View registration history reads the current history without repeating reinstatement.'
    ),
    'enrollment_reference' => trans('Original enrollment reference'),
    'credit_reference' => trans('Academic credit reference'),
    'guidance' => trans(
        'Reinstatement restores this same attempt and its original ungraded academic credit. Earlier withdrawal '
        . 'decisions and issued documents remain retained. Existing tuition, fee, payment and refund postings '
        . 'stay unchanged; this confirmation creates no new account posting.'
    ),
    'restoration' => trans(
        'Withdrawn {when}. Restore {origin} origin with {credits} attempted credits, no final grade and zero '
        . 'earned credit. This takes effect when accepted.'
    ),
    'staff_origin' => trans('staff-registration'),
    'self_origin' => trans('self-registration'),
    'quantity' => trans(
        'Keep {current} registered credits. Accepted corrections: {count}. Originally registered: {original} credits. '
        . 'This quantity is used for current enrollment load; it does not replace the academic attempted or '
        . 'earned credits. Earlier load determinations remain unchanged.'
    ),
    'blocked' => trans(
        'Reinstatement is blocked. Resolve eligibility, timetable, companion-course, waitlist-priority or '
        . 'seat issues, then refresh this review.'
    ),
    'expiry' => trans(
        'This review expires in twenty minutes. Retry the original confirmation after an interrupted response '
        . 'to recover its original result.'
    ),
    'history_title' => trans('Registration history'),
    'history_eyebrow' => trans('RESTRICTED REGISTRAR HISTORY'),
    'history_loading' => trans('Loading record details…'),
    'history_retry' => trans('Retry registration history page'),
    'history_reference' => trans('Enrollment reference'),
    'history_reference_value' => trans('Enrollment reference: {reference}'),
    'history_find' => trans('Find enrollment in history'),
    'history_invalid_reference' => trans('Enter a valid 26-character enrollment reference.'),
    'history_reference_missing' => trans('No recorded decisions match this enrollment reference.'),
    'history_back_results' => trans('Back to history page'),
    'history_closure_policy' => trans('Add/drop deadline at closure: {grace}. {revision}'),
    'history_closure_unknown' => trans('The add/drop deadline at closure is not recorded.'),
    'history_closure_unversioned' => trans('No published policy revision was recorded.'),
    'history_failed' => trans('This registration history page could not be read. Retry the same page.'),
    'history_refresh' => trans('Refresh registration history'),
    'history_next' => trans('Next history page'),
    'history_previous' => trans('Previous history page'),
    'history_limit' => trans('The page limit was reached. Refresh to start again or contact the registrar.'),
    'history_empty' => trans(
        'No recorded enrollment decisions yet. Reading this screen does not create historical events.'
    ),
    'history_help' => trans(
        'Recorded enrollment decisions, including early drops. Section order reflects committed server decisions; '
        . 'it does not describe browser click order. Earlier unrecorded activity may be unavailable.'
    ),
    'back_student' => trans('Back to student'),
    'removed' => trans(
        'Current records removed during add/drop. This restricted history is retained for registrar review.'
    ),
    'unknown_history' => trans(
        'Earlier enrollment decisions are unknown; existing facts were observed at the recorded action.'
    ),
    'accepted_timetable' => trans('Timetable at acceptance: {schedule}.'),
    'selected_credits' => trans('Originally selected academic credits: {credits}'),
    'accepted_window' => trans(
        'Accepted registration window: {opens} through {closes}; maximum {limit} courses. {publication}'
    ),
    'window_version' => trans('Published revision {version}.'),
    'unknown_window' => trans('Earlier publication history is not recorded.'),
    'nested_prerequisites' => trans(
        'Prerequisites at acceptance: the nested rule across {total} requirements was satisfied using '
        . '{records} verified academic records.'
    ),
    'group_prerequisites' => trans(
        'Prerequisites at acceptance: {required} of {total} prerequisite requirements satisfied using '
        . '{records} verified academic records.'
    ),
    'course_prerequisites' => trans(
        'Prerequisites at acceptance: {count} required {courses} matched to {records} verified academic {record}.'
    ),
    'one_course' => trans('course'),
    'many_courses' => trans('courses'),
    'one_record' => trans('record'),
    'many_records' => trans('records'),
    'prerequisite_permission' => trans(
        'Registration accepted with a registrar prerequisite exception. This did not award prerequisite completion '
        . 'or credit.'
    ),
    'no_prerequisites' => trans('No course prerequisites were required at acceptance.'),
    'unknown_prerequisites' => trans('Supporting prerequisite references were not recorded for this earlier decision.'),
    'decisions' => trans('Recorded registration decisions'),
    'decision' => trans('Decision'),
    'order' => trans('Section order'),
    'effective' => trans('Effective'),
    'recorded_column' => trans('Recorded'),
    'unknown' => trans('Unknown'),
    'registered' => trans('Registration accepted'),
    'observed_existing' => trans('Existing enrollment observed'),
    'early_drop' => trans('Early drop'),
    'late_drop' => trans('Late drop / withdrawal'),
    'reinstated' => trans('Withdrawal reinstated'),
    'withdrawal_charge_open' => trans('View charge decision for withdrawal {order}'),
    'withdrawal_charge_evidence' => trans('Charge decision for withdrawal {order}'),
    'withdrawal_charge_missing' => trans('No verified charge receipt is available for this withdrawal.'),
    'withdrawal_charge_effective' => trans('Withdrawal effective {date}'),
    'charge_kept' => trans('This withdrawal did not reverse a course charge.'),
    'withdrawal_charge_credit' => trans('The withdrawal applied an account credit of {amount} to the course charge.'),
    'withdrawal_charge_proposal' => trans(
        'The withdrawal proposed a tuition credit of {amount} for separate review. This is not an issued refund.'
    ),
    'charge_open' => trans('View original course charge decision'),
    'charge_evidence' => trans('Original course charge decision'),
    'charge_loading' => trans('Checking the charge decision for this attempt…'),
    'charge_reversed' => trans('The early drop recorded a reversal of this attempt’s original course charge.'),
    'charge_none' => trans('The early drop found no original course charge to reverse.'),
    'charge_effective' => trans('Drop effective {date}'),
    'charge_no_cash' => trans(
        'This decision did not issue a cash refund and does not show the current account balance.'
    ),
    'charge_missing' => trans('No verified charge receipt is available for this removed attempt.'),
    'charge_failed' => trans('This charge decision could not be read. Retry this attempt.'),
    'charge_retry' => trans('Retry original course charge read'),
    'charge_refresh' => trans('Refresh original course charge decision'),
    'open_new_registration' => trans('Start a new registration for this section'),
    'new_registration_title' => trans('New registration after early drop'),
    'new_registration_section' => trans('Course section'),
    'new_registration_help' => trans(
        'The earlier enrollment stays dropped. Review current eligibility, seats and charges '
        . 'for a separate registration.'
    ),
    'new_registration_reference' => trans('Earlier enrollment reference: {reference}'),
    'new_registration_already' => trans(
        'This student already has an enrollment for this section. No new registration is needed.'
    ),
    'new_registration_edit' => trans('Back to registration setup'),
    'new_registration_back' => trans('Back to the dropped attempt'),
    'open_withdrawal' => trans('Reinstate this withdrawal'),
    'changes' => trans('Reviewed section changes'),
    'recorded' => trans('Recorded {when}'),
    'help' => trans(
        'Review the current section settings below. The original course publication, academic record '
        . 'and financial postings remain unchanged. Current seat and eligibility checks still apply.'
    ),
    'capacity' => trans('Seat capacity'),
    'publication' => trans('Offering publication'),
    'web_registration' => trans('Student self-registration'),
    'fee_minor' => trans('Section fee'),
    'faculty_user_id' => trans('Instructor assignment'),
    'previous' => trans('At registration'),
    'current' => trans('At this review'),
    'enabled' => trans('Enabled'),
    'disabled' => trans('Disabled'),
    'faculty_changed' => trans('The instructor assignment changed. The original assignment remains recorded.'),
    'original_publication' => trans(
        'An original offering publication was not recorded. The original course publication and '
        . 'academic offering facts are required. Operational changes are reviewed separately below.'
    ),
];
