<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;

/** Reviews a student CSV against programs, terms, people and earlier records from its source; records nothing. */
final readonly class PreviewStudentImportQuery implements Query
{
    /** @param array<string,mixed> $request source, csv, mapping, delimiter, reason, mode and choices */
    public function __construct(
        #[\SensitiveParameter] public array $request,
    ) {
    }

    public function __debugInfo(): array
    {
        return ['request' => '[redacted]'];
    }
}
