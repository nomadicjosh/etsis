<?php

declare(strict_types=1);

namespace Domain\Access\Query;

use Codefy\QueryBus\Query;
use Domain\Access\Enum\DefinitionKind;
use Domain\Shared\ValueObject\EntityId;

final readonly class AccessDefinitionsQuery implements Query
{
    public function __construct(
        public DefinitionKind $kind,
        public ?EntityId $after,
        public int $limit,
    ) {
    }
}
