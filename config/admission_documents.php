<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\env;

return [
    'enabled' => env('SIS_ADMISSION_DOCUMENTS_ENABLED', false) === true,
    // Set deliberately under the institution's retention policy before enabling uploads.
    'scanner_reviewed' => env('SIS_ADMISSION_DOCUMENT_SCANNER_REVIEWED', false) === true,
    'retention_days' => (int) env('SIS_ADMISSION_DOCUMENT_RETENTION_DAYS', 0),
    'scanner_binary' => env('SIS_ADMISSION_DOCUMENT_SCANNER', '/usr/bin/clamdscan'),
    // Keep each named destination immutable while its encrypted placement receipts exist.
    // Retain earlier named stores here when selecting a new bucket/prefix for future uploads.
    'storage' => [
        'default' => env('SIS_DOCUMENT_STORAGE', 'local'),
        'stores' => env('SIS_DOCUMENT_S3_BUCKET', '') === '' ? [] : [
            'primary' => [
                'region' => env('SIS_DOCUMENT_S3_REGION', 'us-east-1'),
                'bucket' => env('SIS_DOCUMENT_S3_BUCKET', ''),
                'prefix' => env('SIS_DOCUMENT_S3_PREFIX', 'sis-private-documents'),
                'owner' => env('SIS_DOCUMENT_S3_OWNER', ''),
                'encryption' => env('SIS_DOCUMENT_S3_ENCRYPTION', 'AES256'),
                'kms_key' => env('SIS_DOCUMENT_S3_KMS_KEY', '') ?: null,
            ],
        ],
    ],
];
