<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Domain\Import\Enum\CatalogImportTarget;

/** Analyzes a mapped catalog CSV and previews its plan; nothing is recorded. */
final readonly class PreviewMappedImportQuery implements Query
{
    public function __construct(
        public string $source,
        #[\SensitiveParameter] public string $csv,
        public array $mapping,
        public string $delimiter,
        public array $choices,
        public CatalogImportTarget $target,
        public string $mode = 'add',
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), ['csv' => '[redacted]']);
    }
}
