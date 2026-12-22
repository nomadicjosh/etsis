<?php

declare(strict_types=1);

namespace Domain\Access\Query;

use Codefy\QueryBus\Query;
use Domain\Access\Enum\DefinitionKind;
use Domain\Access\Enum\GrantKind;
use Domain\Shared\ValueObject\EntityId;

final readonly class AccessDirectoryQuery implements Query
{
    public function __construct(
        public DefinitionKind $kind,
        public string $search,
        public ?EntityId $after,
        public int $limit,
        public ?GrantKind $grant,
        public ?EntityId $subject,
        public bool $assignedOnly,
    ) {
    }
}
