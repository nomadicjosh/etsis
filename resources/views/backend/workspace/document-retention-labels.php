<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

// Escaped translations remain text in the browser; no HTML insertion is used.
return [
    'reviewed_removal_reason' => trans_html('Reviewed removal reason'),
    'stale_removal' => trans_html(
        'The document or preservation rules changed, or this review expired. Review file removal again.',
    ),
    'uncertain_removal' => trans_html(
        'The removal outcome is not confirmed. Retry this same confirmation to recover its original result.',
    ),
    'applicant_access_ends' => trans_html('Applicant access ends'),
    'retention_ends' => trans_html('Retention ends'),
    'extension_help' => trans_html(
        'Manual extensions also extend applicant access to a shared file.',
    ),
    'settings_heading' => trans_html('ADMISSIONS SETTINGS'),
    'add_category' => trans_html('Add retention category'),
    'category_available' => trans_html('Available for new selections'),
    'back_admissions' => trans_html('Back to Admissions'),
    'cancel_classification' => trans_html('Cancel classification'),
    'categories_help' => trans_html(
        'Categories set future upload defaults. Existing files keep their recorded basis and deadlines.',
    ),
    'category_code' => trans_html('Category code'),
    'category_name' => trans_html('Category name'),
    'choose_category' => trans_html('Choose a retention category'),
    'classification_history' => trans_html('Classification history'),
    'classify_document' => trans_html('Classify document'),
    'configure_retention' => trans_html('Configure document retention'),
    'confirm_change' => trans_html('Confirm retention change'),
    'current_deadline' => trans_html('Current deadline'),
    'current_revision' => trans_html('Current policy revision'),
    'classification_help' => trans_html(
        'Days run from the original upload. A shorter category never reduces the existing deadline.',
    ),
    'default' => trans_html('Default'),
    'upload_default' => trans_html('Default for new uploads'),
    'fallback' => trans_html('Deployment fallback'),
    'uncategorized_fallback' => trans_html('Deployment fallback (uncategorized)'),
    'fallback_days' => trans_html('Deployment fallback days'),
    'discard_changes' => trans_html('Discard retention changes'),
    'document_category' => trans_html('Document category'),
    'retention' => trans_html('Document retention'),
    'load_failed' => trans_html('Document retention could not be loaded.'),
    'earlier_decisions' => trans_html('Earlier decisions'),
    'earlier_policies' => trans_html('Earlier policies'),
    'unknown_basis' => trans_html('Earlier retention basis unknown'),
    'history_empty' => trans_html('Earlier retention decisions were not recorded.'),
    'existing_files_help' => trans_html(
        'Existing file deadlines and holds will not change.',
    ),
    'file_access_help' => trans_html(
        'File access, existing holds and decision evidence stay unchanged.',
    ),
    'finish_changes' => trans_html(
        'Finish or discard retention changes before starting another task.',
    ),
    'upload_policy' => trans_html('Initial upload policy'),
    'loading_retention' => trans_html('Loading document retention…'),
    'loading_history' => trans_html('Loading retention history…'),
    'new_category' => trans_html('New category'),
    'newer_decisions' => trans_html('Newer decisions'),
    'policy_revision' => trans_html('Policy revision'),
    'proposed_deadline' => trans_html('Proposed deadline'),
    'classification_reason' => trans_html('Reason for classification'),
    'policy_reason' => trans_html('Reason for policy change'),
    'refresh_policy' => trans_html('Refresh retention policy'),
    'remove_category' => trans_html('Remove unsaved category'),
    'retain_through' => trans_html('Retain through'),
    'retained_policy' => trans_html('Retained policy'),
    'retained_decisions' => trans_html('Retained retention decisions'),
    'access_unavailable' => trans_html('Retention access is no longer available.'),
    'retention_category' => trans_html('Retention category'),
    'saved' => trans_html('Retention change saved.'),
    'retention_days' => trans_html('Retention days from upload'),
    'history_loaded' => trans_html('Retention history loaded.'),
    'review_heading' => trans_html('Retention review'),
    'retired' => trans_html('Retired'),
    'retry_retention' => trans_html('Retry document retention'),
    'review_classification' => trans_html('Review document classification'),
    'review_policy' => trans_html('Review institutional retention'),
    'review_ready' => trans_html('Review ready. Confirm or revise this change.'),
    'review_change' => trans_html('Review retention change'),
    'reviewing' => trans_html('Reviewing retention change…'),
    'revise_change' => trans_html('Revise retention change'),
    'staff_classification' => trans_html('Staff classification'),
    'category_limit' => trans_html(
        'The 25-category limit is reached. Existing identities must be retained.',
    ),
    'request_incomplete' => trans_html(
        'The request did not finish. Your review is still available.',
    ),
    'unavailable_account' => trans_html('Unavailable account'),
    'untitled_category' => trans_html('Untitled category'),
    'upload_help' => trans_html(
        'Upload availability and scanner approval remain deployment controls.',
    ),
    'days_from_upload' => trans_html('days from upload'),
];
