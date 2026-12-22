<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of a workspace operations context for authorized staff. */
final readonly class OperationsPageQuery implements Query
{
    public function __construct(
        public string $context,
        public EntityId $id,
        public ?EntityId $after,
        public string $search,
        public string $gradeStatus,
    ) {
    }
}
