<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A section roster export page; audited like the export it serves. */
final readonly class SectionRosterExportQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public ?string $revision,
        public ?EntityId $after,
        public string $search,
        public string $gradeStatus,
    ) {
    }
}
