<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of one workspace dataset. */
final readonly class WorkspaceRecordsQuery implements Query
{
    public function __construct(
        public string $dataset,
        public string $search,
        public ?EntityId $after = null,
    ) {
    }
}
