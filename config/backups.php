<?php

declare(strict_types=1);

use function Codefy\Framework\Helpers\env;

return [
    "configuration_file" => env("SIS_BACKUP_CONFIG_FILE", ""),
    // Daily online capture time (HH:MM, scheduler time zone); empty turns scheduled backups off.
    "schedule" => env("SIS_BACKUP_SCHEDULE", ""),
    // Daily retention time (HH:MM); empty leaves retention to the operator.
    "retention_at" => env("SIS_BACKUP_RETENTION_AT", ""),
];
