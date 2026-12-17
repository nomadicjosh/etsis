<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;
use function Codefy\Framework\Helpers\trans_html;

return [
    'reinstatement_preserves' => trans(
        'Preserve {award}, with verified CEU completion on {date}. '
        . 'Independent CEU decisions during this withdrawal: {count}. '
        . 'Reinstatement does not re-award CEUs, change their completion date or create academic credit or charges.',
    ),
    'withdrawal_preserves' => trans_html(
        'This academic withdrawal preserves the independently recorded CEUs. Any CEU correction '
        . 'or revocation requires a separate reviewed decision.',
    ),
    'ceu_empty' => trans_html('No earned CEU awards are recorded for this transcript.'),
    'record_course' => trans_html('Course'),
    'record_title' => trans_html('Title'),
    'record_current' => trans('Current term label at preparation'),
    'record_term' => trans_html('Term'),
    'earned_back_records' => trans_html('Back to CEU records'),
    'earned_actor' => trans_html('Recorded by (current name)'),
    'earned_actor_unknown' => trans_html('Staff account name unavailable'),
    'earned_read_only' => trans_html(
        'You can review recorded CEUs. Award and correction actions require the '
        . 'earned-CEU permission.',
    ),
    'earned_date_unknown' => trans_html('Not recorded'),
    'earned_records' => trans_html('Earned CEU records'),
    'earned_find_attempt' => trans_html('Find CEU attempt'),
    'earned_attempt_invalid' => trans_html('Enter a valid 26-character enrollment attempt reference.'),
    'earned_attempt_missing' => trans_html('No matching CEU attempt was found in these records.'),
    'earned_attempt_return' => trans_html('Return to CEU records page'),
    'earned_records_empty' => trans_html('No CEU-bearing attempts appear on this page.'),
    'earned_records_more' => trans_html('More CEU records'),
    'earned_records_previous' => trans_html('Previous CEU records'),
    'earned_removed_records' => trans_html('Removed attempts with CEU history'),
    'earned_current_records' => trans_html('View current CEU records'),
    'earned_removed_empty' => trans_html('No removed attempts with retained CEU decisions appear on this page.'),
    'earned_removed_title' => trans_html('Removed attempt CEU history'),
    'earned_removed_scope' => trans_html(
        'This attempt was removed during add/drop. These are retained decisions, '
        . 'not a current award or transcript entry.'
    ),
    'earned_removed_final' => trans_html('Final CEU outcome before removal'),
    'earned_removed_effective' => trans_html('Effective enrollment removal'),
    'earned_removed_revoked' => trans_html('Award revoked before removal'),
    'earned_return_removed' => trans_html('Return to removed attempt'),
    'ceu_unofficial' => trans_html('Unofficial continuing education record'),
    'ceu_record_help' => trans_html(
        'For personal reference. Request an official CEU transcript from the '
        . 'records office.',
    ),
    'ceu_record' => trans_html('View CEU record'),
    'ceu_transcript' => trans_html('Continuing education transcript'),
    'earned_total' => trans_html('Total earned CEUs'),
    'course_title' => trans_html('Course CEUs'),
    'section_title' => trans_html('Offered CEUs'),
    'back' => trans_html('Back to record'),
    'loading' => trans_html('Loading CEU settings…'),
    'unrecorded' => trans_html('Not recorded in this publication'),
    'none' => trans_html('No CEUs'),
    'quantity' => trans_html('{value} CEUs'),
    'course_value' => trans_html('Course declaration: {value}'),
    'unbound' => trans_html(
        'No course publication is selected. The declaration above comes from the course draft. Select a '
        . 'course publication before publishing this offering.',
    ),
    'draft_inherit' => trans_html('Use the course draft declaration'),
    'inherit' => trans_html('Use the retained course declaration'),
    'fixed' => trans_html('Declare a CEU value'),
    'mode' => trans_html('CEU declaration'),
    'value' => trans_html('Continuing education units (CEUs)'),
    'help' => trans_html(
        'Use up to three decimal places, at most 999.999. CEUs do not convert to academic credits or '
        . 'contact hours.',
    ),
    'publication_help' => trans_html(
        'Save the draft, then publish it. Offered CEUs describe the offering; they do not award earned '
        . 'units. Existing registrations retain their accepted publications.',
    ),
    'save' => trans_html('Save CEU draft'),
    'review' => trans_html('Review publication'),
    'saved' => trans_html('CEU draft saved. Review its publication before using it.'),
    'invalid' => trans_html('Use a CEU value from 0 to 999.999 with up to three decimal places.'),
    'draft_retry_read' => trans('Retry CEU settings read'),
    'draft_read_failed' => trans('CEU settings could not be read. Retry this read or return to your draft.'),
    'draft_compare' => trans('Compare current CEU settings'),
    'draft_return' => trans('Return to CEU draft'),
    'draft_adopt' => trans('Use current source and keep my CEU draft'),
    'draft_replace' => trans('Replace CEU draft with current settings'),
    'draft_current' => trans('Current saved CEU settings'),
    'draft_yours' => trans('Your unfinished CEU draft'),
    'draft_not_entered' => trans('Not entered'),
    'draft_raw' => trans('Entered value, including when inactive: {value}'),
    'draft_scope' => trans(
        'These are working declarations. Earned CEUs, academic credits, charges and accepted '
        . 'publications retain their recorded facts.'
    ),
    'draft_saving' => trans('Wait for the CEU draft save to finish before changing or leaving this workflow.'),
    'draft_uncertain' => trans(
        'The save result is unknown. Compare current CEU settings before saving again or reviewing publication.'
    ),
    'draft_changed' => trans(
        'The CEU save was refused or its source changed. Compare current settings before saving again.'
    ),
    'draft_observed' => trans(
        'This read shows current settings. It does not prove that the earlier interrupted save was accepted.'
    ),
    'draft_verified' => trans('Current source verified. Your unfinished CEU declaration has been retained.'),
    'draft_replaced' => trans('The CEU draft now uses the verified current settings.'),
    'accepted_title' => trans_html('Accepted offered CEUs'),
    'offered_help' => trans_html('Offered CEUs are not earned units.'),

    'earned_title' => trans_html('Earned CEUs'),
    'earned_unknown' => trans_html('No earned CEU decision recorded'),
    'earned_none' => trans_html('No earned CEUs'),
    'earned_loading' => trans_html('Loading earned CEU evidence…'),
    'earned_retry_read' => trans('Retry CEU evidence read'),
    'earned_read_failed' => trans('CEU evidence could not be read. Retry this request or return.'),
    'earned_retry_review' => trans('Retry earned CEU review'),
    'earned_review_failed' => trans('The CEU review could not be read. Retry the same instruction or change it.'),
    'earned_page_limit' => trans('The CEU page limit was reached. Reopen the workflow for further bounded work.'),
    'earned_current_help' => trans(
        'The original CEU decision is confirmed. The values below are current and may include later decisions.',
    ),
    'earned_help' => trans_html(
        'Verify the continuing education completion evidence and date. An academic grade is not '
        . 'required and does not determine earned CEUs. This decision changes neither academic '
        . 'credits, GPA, registration load nor charges.',
    ),
    'earned_unavailable' => trans_html(
        'This attempt needs registrar review: a retained offered CEU declaration, consistent attempt '
        . 'records and no pending grade correction are required. Removed or '
        . 'unknown attempts need separate resolution.',
    ),
    'earned_ceu_completion' => trans_html('Verified CEU completion date'),
    'earned_previous_completion' => trans_html('Previously recorded CEU completion date'),
    'earned_withdrawn' => trans_html(
        'Withdrawn academic attempt. Record CEUs only for independently verified completed continuing '
        . 'education. The CEU completion date belongs to this award; enrollment stays withdrawn and '
        . 'academic earned credit stays zero.',
    ),
    'earned_withdrawn_read_only' => trans_html(
        'Decisions and protected history for withdrawn attempts require both earned-CEU and '
        . 'closed-record permissions.',
    ),
    'earned_mode' => trans_html('Earned CEU decision'),
    'earned_value_mode' => trans_html('Record earned CEUs'),
    'earned_revoke' => trans_html('Revoke the recorded CEU award'),
    'earned_value' => trans_html('Earned continuing education units (CEUs)'),
    'earned_effective' => trans_html('Effective date of this CEU decision'),
    'earned_reason' => trans_html('Reason and institutional completion evidence'),
    'earned_ack' => trans_html(
        'I verified the institutional evidence and the separate academic-credit and billing '
        . 'consequences.',
    ),
    'earned_review' => trans_html('Review earned CEUs'),
    'earned_confirm' => trans_html('Confirm CEU decision'),
    'earned_edit' => trans_html('Change CEU decision'),
    'earned_history' => trans_html('Earned CEU history'),
    'earned_history_loading' => trans_html('Loading earned CEU decisions…'),
    'earned_history_empty' => trans_html('No earned CEU decisions appear on this history page.'),
    'earned_more' => trans_html('Older history'),
    'earned_previous' => trans_html('Previous history page'),
    'earned_return' => trans_html('Return to CEU decision'),
    'earned_reload' => trans_html('Reload current academic evidence'),
    'earned_check_receipt' => trans_html('Check saved CEU decision'),
    'earned_archive_history_next' => trans_html('Next correction history page'),
    'earned_archive_history' => trans_html('Archived CEU correction history'),
    'earned_archive_lookup_help' => trans_html(
        'Enter the correction reference you saved for this student. You can look it up without the award reference.',
    ),
    'earned_archive_lookup_missing' => trans_html('No saved archived CEU correction was found for this student.'),
    'earned_archive_find_receipt' => trans_html('Find saved archived CEU correction'),
    'earned_archive_award_reference' => trans_html('Original CEU award reference'),
    'earned_archive_receipt_found' => trans_html('The archived CEU correction is confirmed.'),
    'earned_archive_correct' => trans_html('Correct archived CEU award'),
    'earned_archive_help' => trans_html(
        'This correction applies to the archived award only. The revocation and early removal remain in effect.',
    ),
    'earned_current' => trans_html('Current archived quantity'),
    'earned_find_archived_decision' => trans_html('Find archived CEU decision by reference'),
    'earned_archived_decision' => trans_html('Archived CEU decision'),
    'earned_archived_decision_missing' => trans_html(
        'No archived CEU decision was found for this attempt and reference.',
    ),
    'earned_find_receipt' => trans_html('Find saved CEU decision'),
    'earned_attempt_reference' => trans_html('Enrollment attempt reference'),
    'earned_receipt_reference' => trans_html('CEU decision reference'),
    'earned_receipt_position' => trans_html('Original decision position'),
    'earned_receipt_keep' => trans_html(
        'Keep these references to find the receipt on this attempt in Earned CEU records. '
        . 'If the attempt was removed, look under Removed attempts with CEU history.'
    ),
    'earned_receipt_back' => trans_html('Return to CEU evidence'),
    'earned_receipt_invalid' => trans_html('Enter a valid 26-character CEU decision reference.'),
    'earned_receipt_missing' => trans_html('No saved CEU decision was found for this reference and attempt.'),
    'earned_receipt_failed' => trans_html('The receipt could not be read. Check the same reference again.'),
    'earned_receipt_found' => trans_html('The original CEU decision is confirmed.'),
    'earned_receipt_original' => trans_html(
        'This is the original acceptance receipt. Any later CEU decisions or removal remain unchanged.'
    ),
    'earned_saved' => trans_html('Earned CEU decision recorded. Earlier decisions remain in protected history.'),
    'earned_before' => trans_html('Previously recorded CEUs'),
    'earned_original_award' => trans_html('CEUs on the original decision'),
    'earned_current_award' => trans_html('Current earned CEUs'),
    'earned_current_completion' => trans_html('Current CEU completion date'),
    'earned_after' => trans_html('Reviewed earned CEUs'),
    'earned_completion' => trans_html('Verified actual completion'),
    'earned_recorded' => trans_html('Recorded at'),
    'earned_effective_at' => trans_html('Effective at'),
    'earned_invalid' => trans_html(
        'Use a CEU value with up to three decimal places within the accepted '
        . 'offered amount.',
    ),
    'earned_no_auto' => trans_html(
        'CEUs are awarded explicitly; a passing grade or an offered value does not automatically '
        . 'award them.',
    ),
];
