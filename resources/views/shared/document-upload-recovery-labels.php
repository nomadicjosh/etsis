<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\trans_html;

return [
    'refused' => trans_html(
        'The upload was refused. Check the selected file and your current access before trying again.',
    ),
    'retry_upload' => trans_html('Retry original document upload'),
    'uncertain' => trans_html('The upload could not be confirmed. Retry the same file before choosing another.'),
    'retry_inventory' => trans_html('Retry document list'),
    'inventory_failed' => trans_html(
        'The upload was accepted, but the document list could not be read. Retry the list.',
    ),
    'uploaded' => trans_html('Document uploaded. Check its safety scan status in the list.'),
    'absent' => trans_html('The upload was accepted, but the file is no longer visible in your current document list.'),
];
