<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;

/** Analyzes a people CSV and previews its rows; nothing is recorded. */
final readonly class PreviewPersonImportQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $csv,
        public array $mapping,
        public string $delimiter,
        #[\SensitiveParameter] public string $reason,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), ['csv' => '[redacted]', 'reason' => '[redacted]']);
    }
}
