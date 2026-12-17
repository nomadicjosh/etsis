<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'finance_resolution' => trans(
        'Finance must resolve the active withdrawal-policy credit before reinstatement. Refresh the review after Finance records the resolution.'
    ),
    'marks_void_attribution' => trans('Void archived mark attribution'),
    'marks_void_reason' => trans('Reason for voiding this attribution'),
    'marks_void_verified' => trans('I verified the evidence for voiding this attribution.'),
    'marks_attribution_reference' => trans('Attribution decision reference {id}'),
    'marks_attribution_receipt_reference' => trans('Attribution decision reference'),
    'marks_attribution_find' => trans('Find an archived attribution decision'),
    'marks_attribution_check' => trans('Check archived attribution decision'),
    'marks_attribute_check_saved' => trans('Check saved archived attribution'),
    'marks_attribution_receipt_failed' => trans('The archived attribution decision could not be verified. Check the reference or try again.'),
    'marks_original_attributed' => trans('Original attribution verified'),
    'marks_original_voided' => trans('Original void verified'),
    'marks_later_attribution' => trans('Original decision verified. Compare the mark again to see the later decision.'),
    'marks_void_recorded' => trans('Attribution voided. Compare the mark again before recording any new attribution.'),
    'marks_attribute' => trans('Attribute archived mark'),
    'marks_attribute_target' => trans('Enrollment reference {id}. This records archival ownership for staff review.'),
    'marks_attribute_evidence' => trans('Private evidence reference'),
    'marks_attribute_reason' => trans('Reason for attribution'),
    'marks_attribute_verified' => trans('I verified evidence that identifies this exact enrollment.'),
    'marks_attribute_save' => trans('Record verified attribution'),
    'marks_attribute_invalid' => trans('Check the evidence and reason, then submit again.'),
    'marks_attribute_retry' => trans('Attribution could not be confirmed. Check the saved decision or retry the same submission.'),
    'marks_compare_attributed' => trans('Comparison complete.'),
    'marks_attributed' => trans('Archived mark attributed to enrollment {id}.'),
    'marks_compare_selected' => trans('Selected enrollment {id}'),
    'marks_compare' => trans('Compare working marks'),
    'marks_compare_active_scope' => trans('Compare the archived mark with the same assignment or class date on this enrollment.'),
    'marks_compare_scope' => trans(
        'Compare the same assignment or class date. Leave both references empty to check only this removed attempt.'
    ),
    'marks_retained_scope' => trans(
        'Enter at least one other enrollment reference to compare the same assignment or class date.'
    ),
    'marks_retained_done' => trans('Comparison complete. Each mark stays with its own enrollment.'),
    'marks_compare_other' => trans('Another removed enrollment reference (optional)'),
    'marks_compare_active' => trans('Current enrollment reference (optional)'),
    'marks_compare_order' => trans('Section order of the latest withdrawal (only if currently withdrawn)'),
    'marks_compare_invalid_order' => trans(
        'Enter the current enrollment reference and the positive section order shown for its latest withdrawal.'
    ),
    'marks_compare_withdrawn' => trans('Withdrawn enrollment {id} · Section order {order}'),
    'marks_compare_invalid' => trans('Enter a different 26-character enrollment reference or leave it empty.'),
    'marks_compare_loading' => trans('Checking the selected attempts…'),
    'marks_compare_failed' => trans('Could not compare these marks. Try again.'),
    'marks_compare_changed' => trans('Check the enrollment references and look up the earlier mark again.'),
    'marks_compare_done' => trans('Comparison complete. The earlier mark remains unassigned.'),
    'marks_compare_removed' => trans('Removed enrollment {id}'),
    'marks_compare_current' => trans('Current enrollment {id}'),
    'marks_compare_empty' => trans('No mark for this assignment or class date on this attempt.'),
    'marks_unassigned_title' => trans('Earlier marks without an enrollment reference'),
    'marks_unassigned_scope' => trans('Search across this student’s attempts in this section.'),
    'marks_unassigned_scores' => trans('Review unassigned scores'),
    'marks_unassigned_attendance' => trans('Review unassigned attendance'),
    'marks_unassigned_help' => trans(
        'The enrollment is unknown. Compare the mark reference and version with independent records. '
        . 'These marks are excluded from grade and attendance calculations.'
    ),
    'marks_unassigned_close' => trans('Close unassigned marks'),
    'marks_unassigned_empty' => trans('No unassigned marks were found for this student and section.'),
    'marks_find' => trans('Find a mark by reference'),
    'marks_kind' => trans('Which records should be checked?'),
    'marks_lookup_reference' => trans('Mark reference'),
    'marks_lookup_invalid' => trans('Enter the full 26-character mark reference.'),
    'marks_lookup_empty' => trans('No matching mark was found in the selected records.'),
    'marks_lookup_result' => trans('One matching mark found. Check its version against your evidence.'),
    'marks_lookup_retry' => trans('Retry mark lookup'),
    'marks_reference' => trans('Mark reference {id}'),
    'marks_scores' => trans('View retained assignment scores'),
    'marks_attendance' => trans('View retained attendance'),
    'marks_withdrawn_note' => trans(
        'These working marks belong to the currently withdrawn enrollment. Reinstating it keeps its marks.'
    ),
    'marks_note' => trans(
        'These working marks belong to the removed enrollment. They do not affect the current gradebook or transcript.'
    ),
    'marks_score_help' => trans('Assignment references and recorded points are shown without current grading rules.'),
    'marks_loading' => trans('Checking retained marks…'),
    'marks_failed' => trans('Could not load these marks. Try the same page again.'),
    'marks_retry' => trans('Retry this page'),
    'marks_empty' => trans('No retained marks were found for this enrollment.'),
    'marks_page' => trans('Page {page} with {count} records'),
    'marks_assignment' => trans('Assignment {id}'),
    'marks_points' => trans('Recorded points: {points}'),
    'marks_ungraded' => trans('No points recorded'),
    'marks_version' => trans('Version {version}'),
    'marks_present' => trans('Present'),
    'marks_absent' => trans('Absent'),
    'marks_late' => trans('Late'),
    'marks_excused' => trans('Excused'),
    'marks_next' => trans('Next page of marks'),
    'marks_previous' => trans('Previous page of marks'),
    'marks_close' => trans('Close retained marks'),
    'archived_credit_find' => trans('Find an archived registered-credit correction by reference'),
    'archived_credit_context' => trans('Registration history'),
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
    'unavailable' => trans('Registration record unavailable'),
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
    'accepted_course_count' => trans('Term registrations counted before acceptance: {count}.'),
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
    'accepted_coursework' => trans(
        'Requirement {number} at acceptance. Qualifying courses: {completed}. Required: {required}.'
    ),
    'accepted_origin_institutional' => trans('Institutional coursework only.'),
    'accepted_origin_transfer' => trans('Transfer coursework only.'),
    'accepted_origin_either' => trans('Institutional or transfer coursework.'),
    'accepted_grade_floor' => trans('Minimum grade points per passing course: {points}.'),
    'accepted_passing' => trans('A passing grade was required.'),
    'accepted_completion_requirement' => trans('Completion dates for requirement {number} at acceptance.'),
    'accepted_completion_met' => trans('Coursework met this requirement.'),
    'accepted_completion_unmet' => trans('Coursework did not meet this requirement.'),
    'accepted_completion_from' => trans('Completed on or after {date}.'),
    'accepted_completion_through' => trans('Completed on or before {date}.'),
    'accepted_recency' => trans('Maximum age before section start: {months} months.'),
    'accepted_recency_bounds' => trans('Section start: {start}. Earliest completion under the age limit: {earliest}.'),
    'accepted_recency_unknown' => trans('No published section start was recorded for this requirement.'),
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
    'history_decision_range' => trans('Registration decisions {first}–{last} of {total}'),
    'history_earlier_decisions' => trans('Earlier registration decisions'),
    'history_later_decisions' => trans('Later registration decisions'),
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
    'charge_compare' => trans('Compare early drop charges'),
    'charge_compare_help' => trans('Check another early drop for the same student and section in registration order.'),
    'charge_compare_reference' => trans('Later removed enrollment reference'),
    'charge_compare_invalid' => trans('Enter a different 26-character enrollment reference.'),
    'charge_compare_heading' => trans('Later course charge decision'),
    'charge_compare_attempt' => trans('Later enrollment reference {reference}'),
    'charge_compare_missing' => trans('No verified later early drop charge decision was found.'),
    'charge_compare_clear' => trans('Clear charge comparison'),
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
