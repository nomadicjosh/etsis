<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;

/** Previews an unsaved report definition. */
final readonly class PreviewRelationalReportQuery implements Query
{
    public function __construct(
        public array $definition,
        public int $offset,
    ) {
    }
}
