<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;

return [
    'credit_archived_receipt_help' => trans(
        'This receipt identifies the original correction. '
        . 'It does not restore the removed attempt or change its charges.'
    ),
    'credit_compare_later' => trans('Compare with a later enrollment'),
    'credit_compare_reference' => trans('Later enrollment reference'),
    'credit_compare_type' => trans('Later enrollment record'),
    'credit_compare_retained' => trans('Retained academic record'),
    'credit_compare_removed' => trans('Another early removal'),
    'credit_compare_removed_heading' => trans('Later removed enrollment credits'),
    'credit_compare_original' => trans('Originally registered for {original} credits.'),
    'credit_compare_version' => trans('Later archive revision {version}'),
    'credit_compare_help' => trans(
        'Use a later registration for this student in the same section. '
        . 'Its credits do not establish what the removed attempt should have earned.'
    ),
    'credit_compare_invalid' => trans('Enter a different 26-character enrollment reference.'),
    'credit_compare_missing' => trans('No verified later enrollment was found for this student and section.'),
    'credit_compare_failed' => trans('The comparison could not be loaded. Try the same reference again.'),
    'credit_compare_loading' => trans('Checking both enrollment records…'),
    'credit_compare_heading' => trans('Later enrollment credits'),
    'credit_compare_registered' => trans(
        'Originally registered for {original} credits. Current quantity is {current}.'
    ),
    'credit_compare_awards' => trans('The award records {attempted} attempted and {completed} completed credits.'),
    'credit_compare_status_time' => trans('Status time (UTC)'),
    'credit_compare_registered_status' => trans('Later enrollment registered'),
    'credit_compare_withdrawn_status' => trans('Later enrollment withdrawn'),
    'credit_compare_reinstated_status' => trans('Later enrollment reinstated'),
    'credit_compare_dropped_status' => trans('Later enrollment removed by early drop'),
    'credit_compare_pursuit' => trans('Program pursuit at registration — {result}'),
    'credit_compare_same_pursuit' => trans('same pursuit'),
    'credit_compare_different_pursuit' => trans('different pursuits'),
    'credit_compare_pursuit_help' => trans(
        'This compares the original registrations. Later changes to the program or use of coursework are separate decisions.'
    ),
    'credit_compare_course' => trans('Course publication at registration — {result}'),
    'credit_compare_section' => trans('Section publication at registration — {result}'),
    'credit_compare_same' => trans('same publication'),
    'credit_compare_different' => trans('different publications'),
    'credit_compare_unknown' => trans('insufficient evidence to compare'),
    'credit_compare_clear' => trans('Clear enrollment comparison'),
    'credit_archive_history' => trans('Archived registered-credit correction history'),
    'credit_archive_page_limit' => trans('Reopen the removed attempt to start a new history read.'),
    'credit_archive_title' => trans('Archived registered credits'),
    'credit_archive_quantities' => trans(
        'Registered credits at removal: {original}. Reviewed archive quantity: {current}.',
    ),
    'credit_archive_removed' => trans('Removed on {date}'),
    'credit_archive_effect' => trans(
        'This correction applies only to the archive. '
        . 'Enrollment, academic awards and account entries stay as recorded.',
    ),
    'credit_archive_lookup' => trans('Enter your archived registered-credit correction reference for this student.'),
    'credit_archive_missing' => trans('No archived registered-credit correction was found for this student.'),
    'credit_back_registration' => trans('Back to registration history'),
    'credit_archive_reference_keep' => trans(
        'Keep the correction reference to find this receipt in Registration history.',
    ),
    'credit_back_archived' => trans('Back to removed attempt history'),
    'policy' => trans('Policy for this determination'),
    'current' => trans('Use the current effective policy'),
    'current_help' => trans('The institution policy applies unless this program has a current override.'),
    'select' => trans('Choose a published policy'),
    'selection_help' => trans(
        'Select a publication only when the institution authorizes its use for this determination. '
        . 'The reason must explain the choice. Registration quantities are verified as of today; '
        . 'this selection does not reconstruct an earlier census or set a default for this pursuit.',
    ),
    'source' => trans('Publication scope'),
    'global' => trans('Institution'),
    'program' => trans('This program'),
    'publication' => trans('Publication {version} · {date}'),
    'threshold' => trans('{label}: from {credits} credits'),
    'pick' => trans('Use publication {version}'),
    'cleared' => trans('No credit bands in this publication. It cannot be selected.'),
    'empty' => trans('No policy publications are available in this scope.'),
    'more' => trans('More publications'),
    'previous' => trans('Previous publications'),
    'close' => trans('Back to determination'),
    'retry' => trans('Retry publication list'),
    'loading' => trans('Loading verified policy publications…'),
    'failed' => trans('Policy publications could not be loaded. Retry or return to the determination.'),
    'selected' => trans('Explicitly selected publication for this determination'),
    'effective' => trans('Current effective policy at determination'),
    'unrecorded' => trans('The selection basis and publication date were not separately recorded.'),
    'record_help' => trans(
        'Record the current term using verified registered credits and the reviewed policy. '
        . 'This action does not backdate a census, replace an earlier determination '
        . 'or change registrations or charges.',
    ),
    'record_region' => trans('Confirm enrollment load determination'),
    'record_heading' => trans('Review this retained determination'),
    'record_summary' => trans('{term} · {date} · {credits} registered credits · {classification}'),
    'record_source' => trans('Policy: {scope} · {count} active registrations'),
    'record_details' => trans('Reviewed policy and registrations'),
    'record_item' => trans('{code} · {title} · {credits} credits'),
    'not_registered' => trans('Not registered'),
    'record_revise' => trans('Back to determination editing'),
    'record_confirm' => trans('Confirm load determination'),
    'credit_region' => trans('Registered-credit correction'),
    'credit_loading' => trans('Loading registered-credit evidence…'),
    'credit_back' => trans('Back to enrollment load'),
    'credit_unknown' => trans('Not recorded'),
    'credit_title' => trans('Correct registered credits'),
    'credit_course' => trans('{code} · {title} · Registration term (current label) {term}'),
    'credit_quantities' => trans(
        'Original registered credits: {original}. Current accepted registered credits: {current}.'
    ),
    'credit_awards' => trans('Awarded attempted credits: {attempted}; completed credits: {completed}.'),
    'credit_warning' => trans(
        'Correct the registered quantity using institutional evidence. Awarded attempted/completed credits, '
        . 'grades, GPA and original charges stay separate. Arrange any required academic or financial correction '
        . 'through its own review. This is not variable-credit registration or a backdated census.'
    ),
    'credit_blocked' => trans(
        'This attempt needs separate registrar resolution. Only verified active registrations without a pending '
        . 'grade correction can be changed here.'
    ),
    'credit_history' => trans('Registered-credit history'),
    'credit_review' => trans('Review registered-credit correction'),
    'credit_amount' => trans('Corrected registered credits'),
    'credit_reason' => trans('Reason and institutional evidence'),
    'credit_acknowledge' => trans(
        'I verified the institutional registration evidence and understand that awards and charges '
        . 'need separate review.'
    ),
    'credit_reload' => trans('Reload registered-credit evidence'),
    'credit_invalid' => trans('Use zero to 999.999 credits with at most three decimals.'),
    'credit_changed' => trans('Your draft changed while reviewing. Review it again.'),
    'credit_comparison' => trans('{code} · {before} → {after} registered credits'),
    'credit_history_comparison' => trans('{before} → {after} registered credits'),
    'credit_effect' => trans(
        'This correction takes effect when confirmed. The review expires after twenty minutes. '
        . 'Earlier load determinations remain unchanged.'
    ),
    'credit_confirm' => trans('Confirm registered-credit correction'),
    'credit_revise' => trans('Revise correction'),
    'credit_saved' => trans(
        'Registered credits corrected. Earlier registration, award and charge facts remain retained.'
    ),
    'credit_refresh' => trans('Refresh enrollment load'),
    'credit_current' => trans('Review current registered credits'),
    'credit_history_help' => trans(
        'Current corrections retain the original quantity. Staff reasons and raw history are excluded here.'
    ),
    'credit_recorded' => trans('Recorded {date}'),
    'credit_empty' => trans('No registered-credit corrections on this history page.'),
    'credit_previous' => trans('Previous credit history page'),
    'credit_more' => trans('More credit history'),
    'credit_back_correction' => trans('Back to correction'),
    'credit_retry_read' => trans('Retry registered-credit read'),
    'credit_retry_review' => trans('Retry registered-credit review'),
    'credit_read_failed' => trans('Registered-credit evidence could not be loaded. Retry or return.'),
    'credit_read_fresh' => trans('This registered-credit page is no longer available. Return and reload the evidence.'),
    'credit_review_failed' => trans('The correction review could not be loaded. Retry or return to your draft.'),
    'credit_history_loading' => trans('Loading retained registered-credit history…'),
    'credit_page_limit' => trans('Return to enrollment load and reopen history to continue with a new bounded read.'),
    'credit_effective' => trans('Effective {date}'),
    'credit_check_receipt' => trans('Check saved registered-credit correction'),
    'credit_find_receipt' => trans('Find saved registered-credit correction'),
    'credit_reference' => trans('Registered-credit correction reference'),
    'credit_reference_value' => trans('Registered-credit correction reference: {reference}'),
    'credit_enrollment_reference' => trans('Enrollment reference: {reference}'),
    'credit_reference_keep' => trans(
        'Keep these references to find the receipt in the same enrollment’s registered credits after closing this tab.'
    ),
    'credit_position' => trans('Original decision position: {position}'),
    'credit_reference_invalid' => trans('Enter a valid 26-character registered-credit correction reference.'),
    'credit_receipt_missing' => trans('No saved correction was found for this reference and enrollment.'),
    'credit_receipt_failed' => trans('The receipt could not be read. Check the same reference again.'),
    'credit_receipt_found' => trans('Original registered-credit correction verified.'),
    'credit_receipt_help' => trans(
        'This result confirms the original correction. Later changes may already exist. '
        . 'Review current registered credits or refresh enrollment load to see current evidence.'
    ),
    'load_title' => trans('Enrollment load'),
    'load_open' => trans('Review enrollment load'),
    'load_records' => trans('Recorded determinations'),
    'load_recorded_terms' => trans('Choose a recorded load term'),
    'load_find_term' => trans('Find a term'),
    'load_search' => trans('Search'),
    'load_no_terms' => trans('No terms match your search.'),
    'load_previous_terms' => trans('Previous terms'),
    'load_more_terms' => trans('More terms'),
    'load_home' => trans('Back to load options'),
    'load_loading' => trans('Loading private enrollment-load evidence…'),
    'load_retry_terms' => trans('Retry enrollment-load terms'),
    'load_retry_review' => trans('Retry current enrollment load'),
    'load_retry_history' => trans('Retry recorded determinations'),
    'load_failed' => trans('Enrollment-load evidence could not be loaded. Retry this request or return.'),
    'load_fresh' => trans(
        'This load context is no longer current. Return and choose an available term or pursuit.'
    ),
    'load_page_limit' => trans('The load page limit was reached. Narrow the term search or reopen load history.'),
    'load_pending' => trans('Resolve the original load determination before changing or leaving this workflow.'),
    'load_review_title' => trans('Enrollment load · {term}'),
    'load_limited' => trans(
        'This review needs a larger historical review by the registrar. No partial total is shown.'
    ),
    'load_needs_review' => trans(
        'Some registration records could not be verified. Ask the registrar to review them before relying '
        . 'on a total.'
    ),
    'load_not_registered' => trans('No active registrations in this term.'),
    'load_explain_band' => trans('How your enrollment load is classified'),
    'load_band_start' => trans('The minimum for {label} is {credits} registered credits.'),
    'load_band_next' => trans(
        'The next band, {label}, starts at {credits} credits. Your current total is {gap} credits below that threshold.'
    ),
    'load_band_highest' => trans('This is the highest band in the current policy.'),
    'load_total' => trans('{credits} registered credits · {classification}'),
    'load_unclassified' => trans('No load classification configured'),
    'load_review_day' => trans('Registrations checked on {date}.'),
    'load_term_past' => trans('This term has ended. This review shows the registrations currently on record.'),
    'load_term_future' => trans('This term has yet to start. The review shows registrations currently on record.'),
    'load_program' => trans(
        '{code} · {title}. All active registrations in this term count, including registrations made '
        . 'before a program change.'
    ),
    'load_notice' => trans(
        'Working review of current registrations, not an official census or financial-aid determination. '
        . 'Credits reflect recorded registrations and any explicit registered-credit corrections. Catalog '
        . 'and award/grade edits do not replace those quantities.'
    ),
    'load_program_policy' => trans('Using this program\'s load policy.'),
    'load_global_policy' => trans('Using the institutional load policy.'),
    'load_item' => trans('{code} · {title} · {credits}'),
    'load_unknown' => trans('Credits need review'),
    'load_credits' => trans('{credits} credits'),
    'load_correct' => trans('Registered credits · {code}'),
    'load_refresh' => trans('Refresh review'),
    'load_change_term' => trans('Change term'),
    'load_term_records' => trans('Recorded determinations for this term'),
    'load_history_title' => trans('Recorded enrollment load · {term}'),
    'load_receipt_reference' => trans('Load determination reference'),
    'load_receipt_value' => trans('Load determination reference: {reference}'),
    'load_receipt_keep' => trans(
        'Keep this reference to find the saved determination under recorded determinations for this term.'
    ),
    'load_receipt_title' => trans('Original load determination · {term}'),
    'load_receipt_find' => trans('Find saved load determination'),
    'load_receipt_check' => trans('Check saved load determination'),
    'load_receipt_back' => trans('Return to recorded determinations'),
    'load_receipt_invalid' => trans('Enter a valid 26-character load determination reference.'),
    'load_receipt_missing' => trans('No saved determination was found for this term and reference.'),
    'load_receipt_failed' => trans('The determination could not be read. Check the same reference again.'),
    'load_receipt_unresolved' => trans(
        'The saved determination could not be verified. Check again or retry the original request.'
    ),
    'load_history_notice' => trans(
        'These are separate retained determinations. Later registration and policy changes do not replace '
        . 'them. They do not reconstruct an earlier census or determine financial-aid eligibility.'
    ),
    'load_compare' => trans('Compare with the working review'),
    'load_compare_current' => trans('Compare with current registration'),
    'load_compare_failed' => trans('The current registration review could not be loaded. Try the comparison again.'),
    'load_compare_unavailable' => trans('Current registration needs review before these totals can be compared.'),
    'load_compare_current_help' => trans('This comparison uses a fresh registration review and leaves the saved determination unchanged.'),
    'load_compare_saved' => trans('Saved for {date} · Active registrations: {count} · Credits: {credits} · {label}'),
    'load_compare_review' => trans('Reviewed on {date} · Active registrations: {count} · Credits: {credits} · {label}'),
    'load_more_credits' => trans('The working review shows {credits} more credits.'),
    'load_fewer_credits' => trans('The working review shows {credits} fewer credits.'),
    'load_same_total' => trans('The credit totals match.'),
    'load_compare_help' => trans(
        'Registration and policy changes can affect the result. This comparison uses the last working review '
        . 'you opened for this term. It leaves the saved determination unchanged.'
    ),
    'load_basis' => trans('Recorded policy and basis'),
    'load_history_program' => trans('{code} · {title}. Policy: {scope}. Basis: accepted registered credits.'),
    'load_sources_private' => trans('Individual registration sources remain in protected academic history.'),
    'load_history_item' => trans('{date} · {credits} credits · {classification}'),
    'load_history_recorded' => trans('Recorded {date} · {count} active registrations'),
    'load_check' => trans('Check retained load history'),
    'load_history_empty' => trans('No load determinations have been recorded for this pursuit and term.'),
    'load_newer' => trans('Newer determinations'),
    'load_older' => trans('Older determinations'),
    'load_history_refresh' => trans('Refresh recorded determinations'),
    'load_change_recorded_term' => trans('Change recorded term'),
    'load_back_review' => trans('Back to current load review'),
    'load_record_review' => trans('Review load determination'),
    'load_record_reason' => trans('Reason for recording load'),
    'load_record_failed' => trans(
        'The load determination review could not be completed. Your reason and policy choice are '
        . 'retained; review again or refresh the evidence.'
    ),
];
