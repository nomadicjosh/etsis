<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

// Escaped translations remain text in the browser; no HTML insertion is used.
return [
    'decision_reference' => trans_html('Hold decision reference'),
    'find_receipt' => trans_html('Find my hold decision'),
    'clear_receipt' => trans_html('Clear hold receipt'),
    'invalid_reference' => trans_html('Enter the 26-character hold decision reference.'),
    'checking_receipt' => trans_html('Checking the hold decision…'),
    'missing_receipt' => trans_html('No matching hold decision was verified for this application and account.'),
    'receipt_failed' => trans_html('The receipt could not be checked. Try the same reference again.'),
    'placed_receipt' => trans_html('Hold placement recorded'),
    'released_receipt' => trans_html('Hold release recorded'),
    'original_hold' => trans_html('Original hold reference'),
    'compare_receipt' => trans_html('Check current hold status'),
    'receipt_hold_active' => trans_html('The original hold is still active.'),
    'receipt_hold_released' => trans_html('The original hold was released.'),
    'receipt_other_hold' => trans_html('A different hold is active in this scope'),
    'receipt_no_hold' => trans_html('No hold is currently active in this scope.'),
    'receipt_comparison_failed' => trans_html('Current hold status could not be checked. Try again from this receipt.'),
    'receipt_help' => trans_html('This receipt shows the original decision. Refresh documents to check current holds.'),
    'scope_help' => trans_html(
        'Holds do not share files, extend applicant access, or restore removed files.',
    ),
    'unavailable_account' => trans_html('Unavailable account'),
    'preservation' => trans_html('Document preservation'),
    'holds_help' => trans_html(
        'Holds protect existing and future admissions files from removal.',
    ),
    'finish_change' => trans_html(
        'Finish or cancel the document hold change first.',
    ),
    'scope_application' => trans_html('This application'),
    'scope_person' => trans_html('All applications for this person'),
    'review_heading' => trans_html('Document hold review'),
    'review_change' => trans_html('Review hold change'),
    'cancel_change' => trans_html('Cancel hold change'),
    'hold_reason' => trans_html('Reason for hold'),
    'release_reason' => trans_html('Reason for release'),
    'reviewing' => trans_html('Reviewing document hold…'),
    'place_confirmation' => trans_html(
        'Confirm this hold. File holds and decision evidence remain separate.',
    ),
    'release_confirmation' => trans_html(
        'Release this scope’s hold. Other holds, deadlines and decision evidence still apply.',
    ),
    'confirm_hold' => trans_html('Confirm hold'),
    'confirm_release' => trans_html('Confirm release'),
    'saving' => trans_html('Saving document hold…'),
    'saved' => trans_html('Document hold change saved.'),
    'revise_change' => trans_html('Revise hold change'),
    'review_ready' => trans_html('Review ready. Confirm or revise this change.'),
    'active' => trans_html('Hold active'),
    'inactive' => trans_html('No active hold'),
    'release_application' => trans_html('Release application hold'),
    'place_application' => trans_html('Place application hold'),
    'release_person' => trans_html('Release person hold'),
    'place_person' => trans_html('Place person hold'),
    'history' => trans_html('Hold history'),
    'released' => trans_html('Hold released'),
    'history_empty' => trans_html('No document hold decisions recorded.'),
    'loading_history' => trans_html('Loading hold history…'),
    'history_loaded' => trans_html('Hold history loaded.'),
    'newer_history' => trans_html('Newer holds'),
    'earlier_history' => trans_html('Earlier holds'),
    'protected_file' => trans_html(
        'A case or person hold protects this file from removal.',
    ),
    'retry_confirmation' => trans_html('Retry original hold confirmation'),
    'retry_documents' => trans_html('Retry reading current documents'),
    'confirmation_unknown' => trans_html('Confirmation is uncertain. Retry the original hold confirmation.'),
    'confirmation_recorded' => trans_html(
        'The hold decision was recorded. Retry reading current documents without resubmitting.',
    ),
    'refresh_context' => trans_html('Refresh hold context'),
    'refresh_required' => trans_html(
        'The hold could not be confirmed. Refresh its context before reviewing again.',
    ),
    'refresh_failed' => trans_html('The hold context could not be read. Your reason is still here.'),
    'scope_changed' => trans_html(
        'This hold changed. Cancel this draft and refresh documents before starting another decision.',
    ),
    'context_ready' => trans_html('Hold context refreshed. Review your reason again.'),
    'retry_history' => trans_html('Retry hold history read'),
    'history_failed' => trans_html('This hold history page could not be read. Retry the same page.'),
    'history_bound' => trans_html('Fifty pages reached. Close and reopen hold history to start again.'),
    'documents_read_failed' => trans_html('Application documents could not be read.'),
];
