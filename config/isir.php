<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\env;

return [
    // Enable only after institutional approval of inbox custody and federal-data access safeguards.
    'enabled' => (bool) env('ISIR_INTAKE_ENABLED', false),
    'school_code' => env('ISIR_SCHOOL_CODE', ''),
    'inbox' => env('ISIR_PRIVATE_INBOX', ''),
];
