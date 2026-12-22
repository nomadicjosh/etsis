<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One person summary for the workspace. */
final readonly class WorkspacePersonQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
