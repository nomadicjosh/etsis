<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans;
use function Codefy\Framework\Helpers\trans_html;

return [
    'denied' => trans_html('Application documents are no longer available with your current access.'),
    'retained' => trans_html('Used in an admissions decision. Ordinary file removal is unavailable.'),
    'scan_rejected' => trans_html('This file did not pass the safety scan and is unavailable.'),
    'upload_unavailable' => trans_html(
        'New uploads are unavailable. Contact admissions for document delivery instructions.'
    ),
    'scan_rejected_upload' => trans_html('Choose a replacement file'),
    'scan_rejected_contact' => trans_html('Contact admissions for instructions on providing a replacement.'),
    'loading_list' => trans_html('Loading the document list for this application…'),
    'list_failed' => trans_html('The document list could not be read. Retry this application’s document list.'),
    'refused' => trans_html(
        'The upload was refused. Check the selected file and your current access before trying again.',
    ),
    'reference' => trans_html('Upload reference'),
    'keep_reference' => trans_html('Keep this reference to check the upload after leaving the page.'),
    'check' => trans_html('Check original upload'),
    'find' => trans_html('Find my upload'),
    'find_reference' => trans_html('Saved upload reference'),
    'invalid' => trans_html('Enter the 26-character upload reference.'),
    'checking' => trans_html('Checking this upload…'),
    'failed' => trans_html('The upload could not be checked. Try the same reference again.'),
    'missing' => trans_html('No matching upload could be verified with your current access.'),
    'confirmed' => trans_html('Upload confirmed'),
    'scan' => trans_html('Current scan status'),
    'clear' => trans_html('Clear upload receipt'),
    'retry_upload' => trans_html('Retry original document upload'),
    'uncertain' => trans_html('The upload could not be confirmed. Retry the same file before choosing another.'),
    'retry_inventory' => trans_html('Retry document list'),
    'inventory_failed' => trans_html(
        'The upload was accepted, but the document list could not be read. Retry the list.',
    ),
    'uploaded' => trans_html('Document uploaded. Check its safety scan status in the list.'),
    'absent' => trans_html('The upload was accepted, but the file is no longer visible in your current document list.'),
    // Document panel wording shared by the applicant portal and the admissions workspace.
    'panel' => trans_html('Application documents'),
    'panel_for' => trans_html('Application documents · {label}'),
    'toggle' => trans_html('Documents'),
    'toggle_for' => trans_html('Documents for {label}'),
    'loading_documents' => trans_html('Loading application documents…'),
    'introduction' => trans_html(
        'PDF, JPEG and PNG · up to 5 MiB each. Files stay private and need a background safety scan before download. '
        . 'Admissions reviews the checklist separately.',
    ),
    'wait_request' => trans_html('Wait for the current document request to finish.'),
    'save_or_clear' => trans_html('Save or clear document changes before starting another task.'),
    'request_unfinished' => trans_html('We couldn’t finish this request. Your selections are still here.'),
    'status_quarantined' => trans_html('Waiting for safety scan'),
    'status_scanning' => trans_html('Safety scan in progress'),
    'status_ready' => trans_html('Available'),
    'status_purging' => trans_html('Removal pending'),
    'upload_document' => trans_html('Upload document'),
    'clear_selection' => trans_html('Clear selection'),
    'choose_document' => trans_html('Choose a document'),
    'show_uploaded' => trans_html('Show uploaded file to applicant'),
    'staff_uploads_help' => trans_html('Staff uploads start as staff-only. Records staff control applicant access.'),
    'uploading' => trans_html('Uploading document…'),
    'finish_retention_first' => trans_html('Finish or clear retention changes before uploading.'),
    'size_limit' => trans_html('Choose a document of up to 5 MiB.'),
    'no_longer_available' => trans_html('No longer available — contact admissions'),
    'contact_admissions' => trans_html('Contact admissions'),
    'uploaded_on' => trans_html('Uploaded {time}'),
    'size_kib' => trans_html('{size} KiB'),
    'download' => trans_html('Download'),
    'quarantined_notice' => trans_html('File quarantined for a fresh scan.'),
    'retry_scan' => trans_html('Retry scan'),
    'quarantine' => trans_html('Quarantine for recheck'),
    'shared' => trans_html('Shared with applicant'),
    'staff_only' => trans_html('Staff only'),
    'hold_in_place' => trans_html('Hold in place'),
    // Plain text: escaping would show the ampersand as an entity in the browser.
    'access_retention' => trans('Access & retention'),
    'save_controls' => trans_html('Save controls'),
    'show_to_applicant' => trans_html('Show file to applicant'),
    'keep_hold' => trans_html('Keep under hold'),
    'extend_through' => trans_html('Extend through (optional)'),
    'extend_help' => trans_html('Retention runs through the end of the chosen day in the institution’s time zone.'),
    'upload_or_clear' => trans_html('Upload or clear the selected file first.'),
    'controls_saved' => trans_html('Document controls saved.'),
    'review_removal' => trans_html('Review file removal'),
    'removal_review' => trans_html('File removal review'),
    'removal_reason' => trans_html('Reason for removal'),
    'save_before_removal' => trans_html(
        'Save retention changes and upload or clear selected files before reviewing removal.',
    ),
    'removal_approved' => trans_html('File removal approved. Background cleanup will finish the removal.'),
    'remove_permanently' => trans_html('Permanently remove file'),
    'removal_warning' => trans_html(
        'The expired file will become unavailable immediately. Background cleanup removes its encrypted contents. '
        . 'This cannot be undone.',
    ),
    'discard_changes' => trans_html('Discard changes'),
    'file_controls' => trans_html('File controls'),
    'empty' => trans_html('No documents have been uploaded.'),
    'refreshing' => trans_html('Refreshing documents…'),
    'refresh' => trans_html('Refresh documents'),
];
