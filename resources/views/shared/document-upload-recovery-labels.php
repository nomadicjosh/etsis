<?php

declare(strict_types=1);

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
];
