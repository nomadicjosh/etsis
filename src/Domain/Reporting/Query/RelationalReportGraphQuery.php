<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;

/** Describes the related records reachable from a dataset. */
final readonly class RelationalReportGraphQuery implements Query
{
    public function __construct(
        public string $dataset,
        public array $aliases,
    ) {
    }
}
