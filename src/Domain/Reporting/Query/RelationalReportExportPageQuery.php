<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads a reviewed report page for export through the audited read. */
final readonly class RelationalReportExportPageQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public int $offset,
        public string $revision,
    ) {
    }
}
