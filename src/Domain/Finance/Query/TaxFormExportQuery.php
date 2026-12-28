<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;

/** The reasoned filer export of a year's 1098-T forms; recording the export is part of reading it. */
final readonly class TaxFormExportQuery implements Query
{
    public function __construct(
        public int $year,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
