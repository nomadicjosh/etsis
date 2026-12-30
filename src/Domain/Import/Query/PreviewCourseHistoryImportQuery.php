<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;

/** Reviews a course history or transfer credit CSV against students, terms, courses and grade scales; records nothing. */
final readonly class PreviewCourseHistoryImportQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public array $request,
    ) {
    }

    public function __debugInfo(): array
    {
        return ['request' => '[redacted]'];
    }
}
